<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingSplitShare;
use App\Models\Payment;
use App\Models\SavedCard;
use App\Services\Beam\BeamException;
use App\Services\BeamPaymentService;
use App\Services\PaymentNotAvailableException;
use App\Support\PaymentQuote;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * ออก QR / ลิงก์จ่ายผ่าน Beam แล้วให้ client ตามสถานะเอง
 *
 * เมื่อจ่ายสำเร็จ ผู้ที่ยืนยันการจองคือ webhook ไม่ใช่ endpoint พวกนี้ — client แค่
 * "เห็น" ผลลัพธ์ผ่าน status() หรือผ่าน broadcast PaymentConfirmed ที่มีอยู่แล้ว
 */
class BeamPaymentController extends Controller
{
    use ApiResponse;

    public function __construct(
        private BeamPaymentService $beamPayments,
    ) {}

    /**
     * POST /payments/beam/charge
     */
    public function charge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'booking_ref' => ['required', 'string', 'exists:bookings,booking_ref'],
            'purpose' => ['required', 'in:full,deposit,split,installment,installment_due,balance,split_share,extra'],
            'payment_method_type' => ['nullable', 'string', 'max:40'],
            'installment_count' => ['nullable', 'integer', 'min:2', 'max:'.PaymentQuote::MAX_INSTALLMENT_COUNT],
            // แถวปลายทางของ purpose ที่ชี้เฉพาะเจาะจง: ส่วนแบ่งของเพื่อน หรือ งวดที่ 2+
            'share_id' => ['nullable', 'integer'],
            'installment_id' => ['nullable', 'integer'],
            'device_type' => ['nullable', 'in:IOS,ANDROID,ios,android'],
            // บัตรในแอป (CARD_TOKEN): บัตรที่บันทึกไว้ หรือ token ที่แอปเพิ่งได้จาก Beam
            // (ลูกค้าไม่ได้ติ๊กบันทึก) อย่างใดอย่างหนึ่ง + CVV ที่กรอกทุกครั้ง
            'saved_card_id' => ['nullable', 'integer'],
            'card_token_id' => ['nullable', 'string', 'max:200'],
            'security_code' => ['nullable', 'string', 'regex:/^\d{3,4}$/'],
        ]);

        if (! $this->beamPayments->enabled()) {
            return $this->error('ระบบชำระเงินอัตโนมัติยังไม่เปิดใช้งาน กรุณาโอนและแนบสลิปตามปกติ', 503);
        }

        $booking = Booking::where('booking_ref', $validated['booking_ref'])
            ->with(['schedule', 'seats'])
            ->firstOrFail();

        if (! $booking->isAccessibleByUser($request->user()->id)) {
            return $this->error('คุณไม่มีสิทธิ์ชำระเงินสำหรับการจองนี้', 403);
        }

        $purpose = $validated['purpose'];

        if ($purpose === Payment::PURPOSE_SPLIT_SHARE && ! $this->canPayShare($booking, $validated['share_id'] ?? null)) {
            return $this->error('ไม่พบส่วนแบ่งที่ต้องชำระในการจองนี้', 422);
        }

        $purposeId = match ($purpose) {
            Payment::PURPOSE_SPLIT_SHARE => $validated['share_id'] ?? null,
            Payment::PURPOSE_INSTALLMENT_DUE => $validated['installment_id'] ?? null,
            default => null,
        };

        $card = null;
        if (($validated['payment_method_type'] ?? null) === Payment::METHOD_CARD_TOKEN) {
            $card = $this->resolveCard($request, $validated);
            if (is_string($card)) {
                return $this->error($card, 422);
            }
        }

        try {
            $methodType = $validated['payment_method_type'] ?? 'QR_PROMPT_PAY';
            $opts = [
                'installment_count' => $validated['installment_count'] ?? null,
                'purpose_id' => $purposeId,
                'device_type' => $validated['device_type'] ?? null,
                'user_id' => $request->user()->id,
                'card_token_id' => $card['token'] ?? null,
                'security_code' => $validated['security_code'] ?? null,
            ];

            // QR ที่ยังไม่หมดอายุใช้ใบเดิม — ออกใบใหม่ทุกครั้งที่กดทำให้มี QR ที่จ่ายได้
            // พร้อมกันหลายใบ ลูกค้าที่บันทึกรูปใบแรกไว้จึงจ่ายซ้ำได้โดยไม่รู้ตัว
            $payment = $methodType === 'QR_PROMPT_PAY'
                ? $this->beamPayments->ensureCharge($booking, $purpose, $methodType, $opts)
                : $this->beamPayments->startCharge($booking, $purpose, $methodType, $opts);

            ($card['saved'] ?? null)?->forceFill(['last_used_at' => now()])->save();
        } catch (PaymentNotAvailableException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (BeamException $e) {
            Log::error('Beam charge could not be created', [
                'booking_ref' => $booking->booking_ref,
                'purpose' => $purpose,
                'error' => $e->getMessage(),
            ]);

            // ตัดบัตรแล้วไม่ได้คำตอบ — ห้ามชวนให้โอนแทน เงินอาจถูกตัดไปแล้ว
            if ($card !== null && $e->outcomeUnknown()) {
                return $this->error('ยังไม่ได้รับผลการตัดบัตรจากธนาคาร กรุณารอสักครู่แล้วตรวจสอบการจองอีกครั้ง อย่าเพิ่งจ่ายซ้ำ', 502);
            }

            // เกตเวย์มีปัญหา ไม่ใช่ลูกค้า — บอกให้ไปทางโอนเอง+แนบสลิปแทน
            return $this->error('ระบบชำระเงินขัดข้องชั่วคราว กรุณาโอนและแนบสลิปแทน', 502);
        }

        return $this->success($payment->toClientArray(), 'สร้างรายการชำระเงินสำเร็จ', 201);
    }

    /**
     * GET /payments/beam/{payment}[?sync=1]
     *
     * ไว้ให้ client poll เผื่อ websocket หลุด — ตัว settle ทำโดย webhook เท่านั้น
     *
     * ตอบเฉพาะสถานะของ "ใบชำระเงินใบนี้" ไม่แนบสถานะการจองมาด้วย เพราะเคยมีบั๊กที่
     * client เห็น booking.status = confirmed แล้วสรุปเองว่าจ่ายแล้ว — ทั้งที่ยอดคงเหลือ
     * งวดที่ 2+ และส่วนแบ่งกลุ่ม จ่ายบนการจองที่ confirmed อยู่ก่อนหน้าเสมอ
     *
     * sync=1 คือ "ลูกค้าบอกว่าจ่ายไปแล้ว และกำลังนั่งดูหน้าจอรออยู่" — ถามไปที่ Beam
     * ตรงๆ แทนที่จะรอ webhook หรือรอ ReconcileBeamChargesJob ที่แตะแถวนี้ก็ต่อเมื่อ
     * ค้างมาแล้ว 10 นาที ซึ่งนานเกินกว่าที่ใครจะนั่งรอหน้าจอไหว
     */
    public function status(Request $request, Payment $payment): JsonResponse
    {
        $userId = $request->user()->id;
        $allowed = match (true) {
            $payment->isStay() => $payment->stayBooking?->user_id === $userId,
            $payment->isVanHire() => $payment->vanHire?->user_id === $userId,
            default => (bool) $payment->booking?->isAccessibleByUser($userId),
        };

        if (! $allowed) {
            return $this->error('คุณไม่มีสิทธิ์ดูรายการชำระเงินนี้', 403);
        }

        if ($request->boolean('sync')) {
            $payment = $this->beamPayments->syncForWatcher($payment);
        }

        return $this->success($payment->toClientArray());
    }

    /**
     * บัตรที่จะตัด — คืนข้อความ error ถ้าใช้ไม่ได้
     *
     * @param  array<string, mixed>  $validated
     * @return array{token: string, saved: SavedCard|null}|string
     */
    private function resolveCard(Request $request, array $validated): array|string
    {
        if (blank($validated['security_code'] ?? null)) {
            return 'กรุณากรอกรหัส CVV 3–4 หลักหลังบัตร';
        }

        if (filled($validated['saved_card_id'] ?? null)) {
            $saved = SavedCard::whereKey($validated['saved_card_id'])
                ->where('user_id', $request->user()->id)
                ->first();

            if (! $saved) {
                return 'ไม่พบบัตรที่เลือก';
            }

            if ($saved->isExpired()) {
                return 'บัตรใบนี้หมดอายุแล้ว กรุณาใช้บัตรใบอื่น';
            }

            return ['token' => $saved->card_token, 'saved' => $saved];
        }

        if (filled($validated['card_token_id'] ?? null)) {
            return ['token' => (string) $validated['card_token_id'], 'saved' => null];
        }

        return 'กรุณาเลือกบัตร';
    }

    private function canPayShare(Booking $booking, ?int $shareId): bool
    {
        return $shareId !== null
            && BookingSplitShare::whereKey($shareId)->where('booking_id', $booking->id)->exists();
    }
}
