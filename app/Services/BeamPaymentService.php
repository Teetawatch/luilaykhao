<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingSplitShare;
use App\Models\InstallmentPayment;
use App\Models\Payment;
use App\Models\SmartNotification;
use App\Models\StayBooking;
use App\Models\User;
use App\Models\VanHire;
use App\Services\Beam\BeamClient;
use App\Services\Beam\BeamException;
use App\Support\AfterCommit;
use App\Support\PaymentGateway;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * ตัวกลางระหว่างการจอง (ทริป และใบจองที่พัก) กับ Beam
 *
 * สองหน้าที่เท่านั้น:
 *   startCharge()  ออก QR/ลิงก์จ่าย/หน้าชำระเงินของ Beam หนึ่งใบ แล้วจดไว้ในตาราง
 *                  payments ว่ารออยู่
 *   settle()       เงินเข้าแล้ว — ทำให้เกิดผลเหมือนกับตอนลูกค้าอัปสลิปเป๊ะๆ
 *
 * ยอดมาจาก PaymentQuote/ตารางต้นทางเสมอ ไม่เคยเชื่อยอดที่ client หรือ Beam ส่งมา
 * (Beam บอกได้แค่ว่า "charge ใบนี้จ่ายแล้ว" ไม่ใช่ว่า "ควรจ่ายเท่าไร")
 */
class BeamPaymentService
{
    /** purpose ที่เกิดบนการจองที่ยัง pending — ที่นั่งยังไม่ยืนยัน. */
    private const PENDING_BOOKING_PURPOSES = [
        Payment::PURPOSE_FULL,
        Payment::PURPOSE_DEPOSIT,
        Payment::PURPOSE_SPLIT,
        Payment::PURPOSE_INSTALLMENT,
    ];

    /** เงินเข้ามาซ้ำกับยอดที่ชำระไปแล้ว — ต้องมีคนคืนลูกค้า. */
    public const FAILURE_DUPLICATE = 'duplicate_payment';

    /** ยิงตัดบัตรไปแล้วแต่ไม่ได้คำตอบ — อาจตัดสำเร็จหรือไม่ก็ได้. */
    private const FAILURE_CREATE_UNKNOWN = 'create_unknown';

    /** ห้ามตัดบัตรซ้ำนานเท่านี้หลังใบที่ไม่รู้ผล (webhook มาถึงในไม่กี่วินาที). */
    private const CARD_UNKNOWN_MINUTES = 3;

    private const UNAPPLIED_MESSAGE = 'ได้รับเงินของคุณแล้ว ระบบกำลังยืนยันการจอง กรุณารอสักครู่แล้วดึงหน้าจอใหม่ อย่าเพิ่งจ่ายซ้ำ';

    private const CARD_BUSY_MESSAGE = 'กำลังรอผลการตัดบัตรครั้งก่อน กรุณารอสักครู่แล้วดึงหน้าจอใหม่ อย่าเพิ่งจ่ายซ้ำ';

    /** บรรทัดรายการบนหน้าชำระเงินของ Beam — ลูกค้าต้องรู้ว่ากำลังจ่ายก้อนไหน. */
    private const PURPOSE_LABELS = [
        Payment::PURPOSE_FULL => 'ชำระเต็มจำนวน',
        Payment::PURPOSE_DEPOSIT => 'ค่ามัดจำ',
        Payment::PURPOSE_SPLIT => 'ส่วนของผู้จอง (แบ่งจ่าย)',
        Payment::PURPOSE_INSTALLMENT => 'ผ่อนชำระ งวดแรก',
        Payment::PURPOSE_INSTALLMENT_DUE => 'ค่างวด',
        Payment::PURPOSE_BALANCE => 'ยอดคงเหลือ',
        Payment::PURPOSE_SPLIT_SHARE => 'ส่วนแบ่งค่าทริป',
        Payment::PURPOSE_EXTRA => 'ยอดเพิ่มเติม',
        Payment::PURPOSE_STAY => 'ค่าที่พัก',
        Payment::PURPOSE_VAN_HIRE => 'ค่าเหมารถตู้',
    ];

    /** สถานะลิงก์ที่แปลว่า "จบแล้ว ไม่มีเงินเข้า" — ปิดแถวได้. */
    private const DEAD_LINK_STATUSES = ['EXPIRED', 'DISABLED'];

    public function __construct(
        private BeamClient $beam,
        private BookingSettlementService $settlement,
        private InstallmentPaymentService $installmentPaymentService,
        private BalancePaymentService $balancePaymentService,
        private SplitPaymentService $splitPaymentService,
        private ExtraPaymentService $extraPaymentService,
        private StayBookingService $stayBookings,
    ) {}

    /** ใช้ Beam อยู่ไหม — ต้องทั้งเปิดสวิตช์ และมี credential ครบ. */
    public function enabled(): bool
    {
        return PaymentGateway::isBeam();
    }

    /**
     * ช่องทางที่ค่าทริปรับ — รายการใน config + บัตรในแอปเมื่อมี publishable key
     * (ที่พัก/เหมารถตู้ยังไม่รับ CARD_TOKEN — ใช้หน้าชำระเงินของ Beam ตามเดิม)
     */
    private function acceptsMethod(string $methodType): bool
    {
        if ($methodType === Payment::METHOD_CARD_TOKEN) {
            return PaymentGateway::cardTokens();
        }

        return in_array($methodType, (array) config('payment.beam.methods'), true);
    }

    /**
     * ออกใบชำระเงินหนึ่งใบ
     *
     * @param  array{installment_count?: int|null, purpose_id?: int|null, device_type?: string|null, user_id?: int|null, back_url?: string|null, card_token_id?: string|null, security_code?: string|null}  $opts
     *
     * @throws PaymentNotAvailableException รอบนี้จ่ายแบบนี้ไม่ได้ (422)
     * @throws BeamException Beam ล่ม/ตอบ error — ผู้เรียกควรตกกลับไปทางโอนเอง
     */
    public function startCharge(Booking $booking, string $purpose, string $methodType, array $opts = []): Payment
    {
        if (! $this->acceptsMethod($methodType)) {
            throw new PaymentNotAvailableException('ยังไม่รองรับช่องทางการชำระเงินนี้');
        }

        if ($methodType === Payment::METHOD_CARD_TOKEN
            && (blank($opts['card_token_id'] ?? null) || blank($opts['security_code'] ?? null))) {
            throw new PaymentNotAvailableException('กรุณาเลือกบัตรและกรอกรหัส CVV');
        }

        self::refuseWhileUnapplied('booking_id', $booking->id);

        try {
            $this->retireOpenCheckouts($booking, $purpose, $opts['purpose_id'] ?? null);

            return $methodType === Payment::METHOD_CARD_TOKEN
                ? $this->startCardCharge($booking, $purpose, $opts)
                : $this->createTripCharge($booking, $purpose, $methodType, $opts);
        } catch (SettlementFailedException) {
            // ใบก่อนเพิ่งรู้ว่าจ่ายแล้วแต่ลงไม่สำเร็จ — ห้ามชวนให้จ่ายใบใหม่
            throw new PaymentNotAvailableException(self::UNAPPLIED_MESSAGE);
        }
    }

    /**
     * ตัดบัตรในแอป — บัตรถูกตัดทันทีที่ยิง ไม่มี "ออกใบไว้ก่อน" แบบ QR
     *
     * กดซ้ำ/เน็ตหลุดแล้วกดใหม่ = ตัดเงินสองรอบจริง จึงกันสองชั้น: lock กันสองคำขอ
     * พร้อมกัน แล้วดูใบก่อนหน้าว่าจบหรือยังก่อนยิงใบใหม่
     *
     * @param  array<string, mixed>  $opts
     *
     * @throws PaymentNotAvailableException|BeamException
     */
    private function startCardCharge(Booking $booking, string $purpose, array $opts): Payment
    {
        $purposeId = $opts['purpose_id'] ?? null;
        $lock = Cache::lock("beam-card:{$booking->id}:{$purpose}:".($purposeId ?? 0), 60);

        if (! $lock->get()) {
            throw new PaymentNotAvailableException(self::CARD_BUSY_MESSAGE);
        }

        try {
            return $this->unfinishedCardCharge($booking, $purpose, $purposeId)
                ?? $this->createTripCharge($booking->refresh(), $purpose, Payment::METHOD_CARD_TOKEN, $opts);
        } finally {
            $lock->release();
        }
    }

    /**
     * ใบตัดบัตรก่อนหน้าที่ยังไม่รู้ผล — คืนใบนั้นแทนการตัดซ้ำ, null = ตัดใบใหม่ได้
     *
     * @throws PaymentNotAvailableException ยิงไปแล้วแต่ไม่รู้ว่าถึงธนาคารไหม — ห้ามตัดซ้ำตอนนี้
     */
    private function unfinishedCardCharge(Booking $booking, string $purpose, ?int $purposeId): ?Payment
    {
        $last = Payment::where('booking_id', $booking->id)
            ->where('purpose', $purpose)
            ->where('purpose_id', $purposeId)
            ->where('payment_method_type', Payment::METHOD_CARD_TOKEN)
            ->latest('id')
            ->first();

        if (! $last) {
            return null;
        }

        if (! $last->provider_charge_id) {
            $unknown = $last->status === Payment::STATUS_PENDING
                || $last->failure_code === self::FAILURE_CREATE_UNKNOWN;

            if ($unknown && $last->created_at?->gt(now()->subMinutes(self::CARD_UNKNOWN_MINUTES))) {
                throw new PaymentNotAvailableException(self::CARD_BUSY_MESSAGE);
            }

            return null;
        }

        if ($last->status !== Payment::STATUS_PENDING) {
            return null;
        }

        try {
            $status = $this->syncFromProvider($last);
        } catch (BeamException) {
            $status = Payment::STATUS_PENDING;
        }

        return match ($status) {
            Payment::STATUS_SUCCEEDED => $last->fresh(),
            // รอยืนยัน 3-D Secure ที่ลูกค้าปิดทิ้งไป — ยังไม่มีเงินเคลื่อน ให้ลองใหม่ได้
            Payment::STATUS_PENDING => $last->redirectUrl() ? null : $last->fresh(),
            default => null,
        };
    }

    /**
     * ปิดหน้าชำระเงินของ Beam ใบเก่าที่ยังเปิดอยู่ ก่อนออกใบใหม่ของยอดก้อนเดียวกัน
     *
     * ลูกค้ากดออกใบใหม่แปลว่าทิ้งใบเก่าแล้ว แต่ลิงก์เก่ายังจ่ายได้จนหมดอายุ — เปิดค้าง
     * ไว้สองแท็บก็จ่ายซ้ำได้ ปิดไม่ได้มักแปลว่าเพิ่งถูกจ่าย: ถามสถานะเพื่อ settle ให้จบ
     * แล้ว amountFor() ของใบใหม่จะตอบเองว่า "ชำระไปแล้ว"
     */
    private function retireOpenCheckouts(Booking $booking, string $purpose, ?int $purposeId): void
    {
        $open = Payment::where('booking_id', $booking->id)
            ->where('purpose', $purpose)
            ->where('purpose_id', $purposeId)
            ->where('payment_method_type', Payment::METHOD_CHECKOUT)
            ->where('status', Payment::STATUS_PENDING)
            ->whereNotNull('provider_link_id')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->limit(3)
            ->get();

        foreach ($open as $old) {
            try {
                $this->beam->disablePaymentLink($old->provider_link_id);
                $old->update(['status' => Payment::STATUS_EXPIRED]);
            } catch (BeamException) {
                try {
                    $this->syncFromProvider($old);
                } catch (BeamException) {
                    // ถามไม่ได้ด้วย — ปล่อยไว้ ถ้าถูกจ่ายซ้ำจริง settle จะแจ้งทีมงานเอง
                }
            }
        }

        if ($open->isNotEmpty()) {
            $booking->refresh();
        }
    }

    /**
     * @param  array<string, mixed>  $opts
     *
     * @throws PaymentNotAvailableException|BeamException
     */
    private function createTripCharge(Booking $booking, string $purpose, string $methodType, array $opts): Payment
    {
        $amount = $this->amountFor($booking, $purpose, $opts);

        if ($amount <= 0) {
            throw new PaymentNotAvailableException('การจองนี้ไม่มียอดที่ต้องชำระ');
        }

        // เขียนเจตนาลงฐานข้อมูลตั้งแต่ตอนออก QR ไม่ใช่ตอนเงินเข้า เพราะ webhook ไม่มี
        // ทางรู้ว่าลูกค้าเลือกผ่อนกี่งวด — ข้อมูลนั้นอยู่แค่ในคำขอที่ออก QR เท่านั้น
        if (in_array($purpose, self::PENDING_BOOKING_PURPOSES, true)) {
            DB::transaction(function () use ($booking, $purpose, $opts) {
                // เงินของใบก่อนอาจเพิ่งเข้าระหว่างนี้ — เขียนแผนทับใบที่ยืนยันแล้วไม่ได้
                if (Booking::whereKey($booking->id)->lockForUpdate()->value('status') !== 'pending') {
                    throw new PaymentNotAvailableException('การจองนี้ชำระเงินไปแล้ว หรือถูกยกเลิกไปแล้ว');
                }

                $this->settlement->record($booking, $purpose, [
                    'installment_count' => $opts['installment_count'] ?? null,
                    'payment_method' => 'beam',
                ]);
            });
        }

        $expiresAt = $this->expiryFor($booking, $purpose, $methodType);

        // จดแถวก่อนยิง Beam เพื่อให้ได้ id ไปทำ reference_id ที่ไม่มีวันซ้ำ — และเพื่อ
        // ให้มีร่องรอยไว้ตามต่อ แม้ Beam จะตอบกลับมาไม่ถึง (timeout กลางทาง)
        $payment = Payment::create([
            'booking_id' => $booking->id,
            'purpose' => $purpose,
            'purpose_id' => $opts['purpose_id'] ?? null,
            'provider' => 'beam',
            'reference_id' => 'tmp-'.uniqid('', true),
            'amount' => $amount,
            'currency' => 'THB',
            'status' => Payment::STATUS_PENDING,
            'payment_method_type' => $methodType,
            'user_id' => $opts['user_id'] ?? $booking->user_id,
            'expires_at' => $expiresAt,
        ]);

        $payment->update(['reference_id' => $booking->booking_ref.'-'.$payment->id]);

        return $this->sendToBeam($payment, $this->tripItem($booking), $expiresAt, $opts);
    }

    /**
     * ออกใบชำระค่าที่พัก — จ่ายก้อนเดียวเต็มจำนวนเสมอ ยอดคือ total_amount ของใบจอง
     *
     * กดซ้ำด้วยช่องทางเดิมระหว่างที่ใบเดิมยังใช้ได้ = ได้ใบเดิมคืน ไม่ใช่ QR ใบที่สองที่
     * ค้างรอ reconcile ไล่ตามเปล่าๆ (ใบหน้าชำระเงินออกใหม่เสมอ เพราะ back_url อาจต่างกัน)
     *
     * @param  array{device_type?: string|null, user_id?: int|null, back_url?: string|null}  $opts
     *
     * @throws PaymentNotAvailableException|BeamException
     */
    public function startStayCharge(StayBooking $stayBooking, string $methodType, array $opts = []): Payment
    {
        if (! in_array($methodType, (array) config('payment.beam.methods'), true)) {
            throw new PaymentNotAvailableException('ยังไม่รองรับช่องทางการชำระเงินนี้');
        }

        self::refuseWhileUnapplied('stay_booking_id', $stayBooking->id);

        if (! $stayBooking->canPay()) {
            throw new PaymentNotAvailableException(
                $stayBooking->status === StayBooking::STATUS_AWAITING_PAYMENT
                    ? 'เลยเวลาชำระเงินแล้ว ห้องถูกปล่อยให้คนอื่น กรุณาจองใหม่'
                    : 'ใบจองนี้ไม่ได้รอชำระเงิน'
            );
        }

        $amount = round((float) $stayBooking->total_amount, 2);

        if ($amount <= 0) {
            throw new PaymentNotAvailableException('ใบจองนี้ไม่มียอดที่ต้องชำระ');
        }

        if ($methodType !== Payment::METHOD_CHECKOUT) {
            $existing = Payment::where('stay_booking_id', $stayBooking->id)
                ->where('payment_method_type', $methodType)
                ->where('status', Payment::STATUS_PENDING)
                ->where('expires_at', '>', now()->addMinute())
                ->latest('id')
                ->first();

            if ($existing && abs((float) $existing->amount - $amount) < 0.01) {
                return $existing;
            }
        }

        $expiresAt = $this->stayExpiry($stayBooking, $methodType);

        $payment = Payment::create([
            'stay_booking_id' => $stayBooking->id,
            'purpose' => Payment::PURPOSE_STAY,
            'provider' => 'beam',
            'reference_id' => 'tmp-'.uniqid('', true),
            'amount' => $amount,
            'currency' => 'THB',
            'status' => Payment::STATUS_PENDING,
            'payment_method_type' => $methodType,
            'user_id' => $opts['user_id'] ?? $stayBooking->user_id,
            'expires_at' => $expiresAt,
        ]);

        $payment->update(['reference_id' => $stayBooking->ref.'-'.$payment->id]);

        $stayBooking->loadMissing('stay');

        return $this->sendToBeam($payment, [
            'title' => (string) ($stayBooking->stay?->name ?: 'ที่พักลุยเลเขา'),
            'ref' => $stayBooking->ref,
            'product_id' => 'stay-'.$stayBooking->stay_id,
        ], $expiresAt, $opts);
    }

    /**
     * ออกใบชำระค่าเหมารถตู้ — ยอดเต็มจาก van_hires.total_amount เสมอ QR หมดก่อนเส้นตายจ่าย
     *
     * @param  array{device_type?: string|null, user_id?: int|null, back_url?: string|null}  $opts
     *
     * @throws PaymentNotAvailableException|BeamException
     */
    public function startVanHireCharge(VanHire $hire, string $methodType, array $opts = []): Payment
    {
        if (! in_array($methodType, (array) config('payment.beam.methods'), true)) {
            throw new PaymentNotAvailableException('ยังไม่รองรับช่องทางการชำระเงินนี้');
        }

        self::refuseWhileUnapplied('van_hire_id', $hire->id);

        if (! $hire->canPay()) {
            throw new PaymentNotAvailableException(
                $hire->status === VanHire::STATUS_AWAITING_PAYMENT
                    ? 'เลยเวลาชำระเงินแล้ว กรุณาส่งคำขอใหม่'
                    : 'ใบนี้ไม่ได้รอชำระเงิน'
            );
        }

        $amount = round((float) $hire->total_amount, 2);
        if ($amount <= 0) {
            throw new PaymentNotAvailableException('ใบนี้ไม่มียอดที่ต้องชำระ');
        }

        if ($methodType !== Payment::METHOD_CHECKOUT) {
            $existing = Payment::where('van_hire_id', $hire->id)
                ->where('payment_method_type', $methodType)
                ->where('status', Payment::STATUS_PENDING)
                ->where('expires_at', '>', now()->addMinute())
                ->latest('id')
                ->first();

            if ($existing && abs((float) $existing->amount - $amount) < 0.01) {
                return $existing;
            }
        }

        $ttl = max(1, (int) ($methodType === Payment::METHOD_CHECKOUT
            ? config('payment.beam.checkout.ttl_minutes')
            : config('payment.beam.qr_ttl_minutes')));
        $expiresAt = now()->addMinutes($ttl);
        if ($hire->payment_due_at && $expiresAt->gt($hire->payment_due_at->copy()->subMinute())) {
            $expiresAt = $hire->payment_due_at->copy()->subMinute();
        }

        $payment = Payment::create([
            'van_hire_id' => $hire->id,
            'purpose' => Payment::PURPOSE_VAN_HIRE,
            'provider' => 'beam',
            'reference_id' => 'tmp-'.uniqid('', true),
            'amount' => $amount,
            'currency' => 'THB',
            'status' => Payment::STATUS_PENDING,
            'payment_method_type' => $methodType,
            'user_id' => $opts['user_id'] ?? $hire->user_id,
            'expires_at' => $expiresAt,
        ]);

        $payment->update(['reference_id' => $hire->ref.'-'.$payment->id]);

        return $this->sendToBeam($payment, [
            'title' => 'เหมารถตู้ '.$hire->vehicle_label.' '.$hire->days.' วัน',
            'ref' => $hire->ref,
            'product_id' => 'van-hire-'.$hire->van_hire_package_id,
        ], $expiresAt, $opts);
    }

    /**
     * ยิงคำขอไป Beam แล้วจดผลลงแถว — ขั้นที่ค่าทริปกับค่าที่พักเหมือนกันทุกอย่าง
     *
     * @param  array{title: string, ref: string, product_id: string}  $item  บรรทัดรายการบนหน้าชำระเงินของ Beam
     * @param  array{device_type?: string|null, back_url?: string|null}  $opts
     *
     * @throws BeamException
     */
    private function sendToBeam(Payment $payment, array $item, Carbon $expiresAt, array $opts): Payment
    {
        $methodType = (string) $payment->payment_method_type;

        try {
            $response = $payment->isCheckout()
                ? $this->createCheckoutLink($payment, $item, $expiresAt, $opts['back_url'] ?? null)
                : $this->beam->createCharge($this->chargePayload($payment, $methodType, $expiresAt, $opts));
        } catch (BeamException $e) {
            $payment->update([
                'status' => Payment::STATUS_FAILED,
                // บัตรที่ยิงไปแล้วไม่ได้คำตอบ (timeout) อาจถูกตัดเงินไปแล้วก็ได้ — แยกไว้
                // ไม่ให้ลูกค้ากดตัดซ้ำทันที ส่วน webhook ที่ตามมายังหาใบนี้เจอจาก reference_id
                'failure_code' => $methodType === Payment::METHOD_CARD_TOKEN && $e->outcomeUnknown()
                    ? self::FAILURE_CREATE_UNKNOWN
                    : 'create_failed',
                'raw_response' => ['error' => $e->getMessage(), 'body' => $e->body],
            ]);

            throw $e;
        }

        if ($payment->isCheckout()) {
            // charge จริงยังไม่เกิด — Beam สร้างให้ตอนลูกค้ากดจ่ายบนหน้าของเขา
            $payment->update([
                'provider_link_id' => $response['id'] ?? $response['paymentLinkId'] ?? null,
                'raw_response' => $response,
                'expires_at' => $this->resolveExpiry($response['expiresAt'] ?? null, $expiresAt),
            ]);
        } else {
            $payment->update([
                'provider_charge_id' => $response['chargeId'] ?? null,
                'raw_response' => $response,
                'expires_at' => $this->resolveExpiry(data_get($response, 'encodedImage.expiry'), $expiresAt),
            ]);
        }

        return $payment->fresh();
    }

    /**
     * คืนใบที่ยังใช้ได้อยู่ ถ้าไม่มีค่อยออกใบใหม่
     *
     * สำหรับหน้าที่สร้าง charge ตอน "โหลดหน้า" (ลิงก์สาธารณะใน Blade) — ลูกค้ากด
     * refresh สามครั้งต้องไม่กลายเป็น charge สามใบค้างอยู่ที่ Beam ให้ reconcile
     * ไล่ตามเปล่าๆ และ QR ในแอป/เว็บที่ลูกค้ากดซ้ำก็ต้องเป็นใบเดิม — สองใบที่จ่ายได้
     * พร้อมกันคือการจ่ายซ้ำที่รอเกิดขึ้น
     *
     * ตัดใบที่เหลืออายุไม่ถึงนาทีทิ้ง — ยื่น QR ที่กำลังจะหมดอายุให้ลูกค้าคือการหลอกกัน
     *
     * @param  array{installment_count?: int|null, purpose_id?: int|null, device_type?: string|null, user_id?: int|null}  $opts
     *
     * @throws PaymentNotAvailableException|BeamException
     */
    public function ensureCharge(Booking $booking, string $purpose, string $methodType, array $opts = []): Payment
    {
        self::refuseWhileUnapplied('booking_id', $booking->id);

        $existing = Payment::where('booking_id', $booking->id)
            ->where('purpose', $purpose)
            ->where('purpose_id', $opts['purpose_id'] ?? null)
            ->where('payment_method_type', $methodType)
            ->where('status', Payment::STATUS_PENDING)
            ->where('expires_at', '>', now()->addMinute())
            ->latest('id')
            ->first();

        // ยอดเปลี่ยนไปแล้ว (เช่น แอดมินเพิ่มของระหว่างที่ QR เดิมยังไม่หมดอายุ) —
        // ใบเดิมคือยอดเก่า ต้องออกใบใหม่ ไม่งั้นลูกค้าจ่ายไม่ครบโดยไม่รู้ตัว
        if ($existing && abs((float) $existing->amount - $this->amountFor($booking, $purpose, $opts)) >= 0.01) {
            $existing = null;
        }

        if ($existing) {
            // ใช้ QR ใบเดิมซ้ำ — แต่ระหว่างนั้นลูกค้าอาจกดดูแผนอื่น (ออก QR มัดจำ) ซึ่ง
            // เขียนแผนนั้นทับลงใบจองไปแล้ว ต้องเขียนแผนของ QR ที่โชว์อยู่กลับคืน
            $this->syncRecordedPlan($booking, $purpose, $opts);

            return $existing;
        }

        return $this->startCharge($booking, $purpose, $methodType, $opts);
    }

    /**
     * ให้แผนที่บันทึกในใบจองตรงกับก้อนเงินนี้ — เต็มหรือมัดจำ
     *
     * startCharge() เขียนแผนลงใบจองตั้งแต่ตอนออก QR แต่ QR หลายใบของใบจองเดียว
     * (เต็ม + มัดจำ) ใช้จ่ายได้พร้อมกัน ใบที่ออกทีหลังจึงเขียนทับแผนของใบก่อน ถ้าลูกค้า
     * จ่ายใบก่อน ใบจองจะขึ้น "มัดจำ" ทั้งที่จ่ายเต็มแล้ว (เคสจริง 2026-11-07)
     *
     * ผ่อน/แบ่งจ่ายซ่อมได้เฉพาะตอนนำ QR ใบเดิมกลับมาโชว์ ($opts มาจากคำขอนั้น) —
     * ตอนเงินเข้าไม่รู้จำนวนงวดแล้ว จึงไม่แตะ
     *
     * @param  array{installment_count?: int|null}|null  $opts  null = เรียกตอนเงินเข้า
     */
    private function syncRecordedPlan(Booking $booking, string $purpose, ?array $opts = null): void
    {
        $booking->refresh();
        $count = $opts['installment_count'] ?? null;

        $mismatch = match ($purpose) {
            Payment::PURPOSE_FULL => $booking->payment_type !== 'full',
            Payment::PURPOSE_DEPOSIT => $booking->payment_type !== 'deposit'
                || $booking->splitShares()->exists(),
            Payment::PURPOSE_INSTALLMENT => $opts !== null
                && ($booking->payment_type !== 'installment'
                    || ($count !== null && (int) $booking->installment_count !== (int) $count)),
            Payment::PURPOSE_SPLIT => $opts !== null && ! $booking->splitShares()->exists(),
            default => false,
        };

        if (! $mismatch) {
            return;
        }

        Log::info('Beam: booking plan re-synced to the charge being paid', [
            'booking_ref' => $booking->booking_ref,
            'recorded' => $booking->payment_type,
            'purpose' => $purpose,
        ]);

        DB::transaction(fn () => $this->settlement->record($booking, $purpose, [
            'installment_count' => $count,
            'payment_method' => 'beam',
        ]));
    }

    /**
     * เงินเข้าแล้ว — ยืนยันตามชนิดของการจ่าย
     *
     * idempotent: ยิงซ้ำกี่ครั้งก็ทำงานครั้งเดียว เพราะ Beam retry ถึง 10 ครั้ง
     * และ reconcile ก็อาจมาถึงพร้อมกับ webhook ได้
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws SettlementFailedException เงินเข้าแล้วแต่ลงใบจองไม่สำเร็จ — ลองใหม่ได้
     */
    public function settle(Payment $payment, array $payload = []): void
    {
        $this->rememberCharge($payment, $payload);

        try {
            // "เงินเข้าแล้ว" กับ "ใบจองยืนยันแล้ว" ต้องจริงพร้อมกันหรือไม่จริงเลย — เดิมจด
            // succeeded ก่อนแล้วค่อยลงใบจอง พอขั้นหลังพังตรงกลาง ทุกทางที่มาลองใหม่
            // เห็นว่า "จ่ายแล้ว" จึงข้ามไป ลูกค้าเสียเงินแต่ที่นั่งไม่ถูกยืนยัน
            $settled = DB::transaction(fn (): bool => $this->claimAndApply($payment->id, $payload), 3);
        } catch (\Throwable $e) {
            $this->rememberUnapplied($payment, $payload, $e);

            return;
        }

        if (! $settled) {
            Log::info('Beam settle skipped — already settled', ['payment_id' => $payment->id]);
        }
    }

    /**
     * ต้องเรียกใน transaction เท่านั้น — false = มีคนลงให้ไปแล้ว
     *
     * lock แถว payment กันก้อนเดียวกันเข้าสองทาง (webhook + reconcile) ส่วน lock ใบจอง
     * กันเงินสองก้อนของใบเดียว (QR + บัตร) เข้าพร้อมกัน ก้อนที่สองจึงเห็นว่าจ่ายไปแล้ว
     *
     * @param  array<string, mixed>  $payload
     */
    private function claimAndApply(int $paymentId, array $payload): bool
    {
        $payment = Payment::whereKey($paymentId)->lockForUpdate()->first();

        if (! $payment || $payment->isSettled()) {
            return false;
        }

        $payment->update([
            'status' => Payment::STATUS_SUCCEEDED,
            'succeeded_at' => now(),
            // บัตรใบแรกที่ถูกปฏิเสธ / รอบก่อนที่ลงไม่สำเร็จ ไม่ใช่เรื่องของใบที่จ่ายผ่านแล้ว
            'failure_code' => null,
            'raw_webhook' => $payload ?: $payment->raw_webhook,
        ]);

        if ($payment->isStay()) {
            $this->settleStay($payment);

            return true;
        }

        if ($payment->isVanHire()) {
            $this->settleVanHire($payment);

            return true;
        }

        $booking = Booking::whereKey($payment->booking_id)->lockForUpdate()->first();

        if (! $booking) {
            Log::error('Beam settle has no booking', ['payment_id' => $payment->id]);

            return true;
        }

        $booking->load(['schedule', 'seats']);

        // เงินเข้าหลังที่นั่งถูกคืนไปแล้ว — ห้ามยืนยันย้อนหลัง (ที่นั่งอาจมีคนอื่นจองไปแล้ว)
        // ต้องมีคนไปคืนเงินให้ลูกค้าแทน
        if (in_array($booking->status, ['cancelled', 'refunded'], true)) {
            $this->flagOrphanPayment($payment, $booking);

            return true;
        }

        $this->applyToBooking($payment, $booking);

        return true;
    }

    /**
     * เงินเข้าแล้วแต่ลงใบจองไม่ได้ — จดไว้ให้ลองใหม่ บอกทีมงานครั้งเดียว แล้วโยนต่อ
     * ให้ webhook ตอบ 500 (Beam จะยิงซ้ำ)
     *
     * แถวกลับเป็น pending เสมอ แม้เดิมจะถูกปิดเป็น expired/failed ไปแล้ว เพราะ
     * ReconcileBeamChargesJob ไล่เฉพาะ pending
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws SettlementFailedException
     */
    private function rememberUnapplied(Payment $payment, array $payload, \Throwable $e): void
    {
        Log::error('Beam payment could not be applied — will retry', [
            'payment_id' => $payment->id,
            'error' => $e->getMessage(),
        ]);

        try {
            $firstTime = Payment::whereKey($payment->id)
                ->where('status', '!=', Payment::STATUS_SUCCEEDED)
                ->where(fn ($q) => $q->whereNull('failure_code')
                    ->orWhere('failure_code', '!=', Payment::FAILURE_UNAPPLIED))
                ->update([
                    'status' => Payment::STATUS_PENDING,
                    'failure_code' => Payment::FAILURE_UNAPPLIED,
                ]) > 0;

            $fresh = $payment->refresh();

            // อีกเส้นทางลงให้สำเร็จไปแล้วระหว่างนี้ — ไม่มีอะไรต้องลองใหม่
            if ($fresh->isSettled()) {
                report($e);

                return;
            }

            if ($firstTime) {
                $this->alertUnapplied($fresh);
            }
        } catch (\Throwable $inner) {
            // ฐานข้อมูลเองล่ม — แถวยังเป็น pending เดิมอยู่แล้ว การลองใหม่ยังเกิด
            report($inner);
        }

        throw new SettlementFailedException('ได้รับเงินแล้วแต่บันทึกลงใบจองไม่สำเร็จ', 0, $e);
    }

    private function alertUnapplied(Payment $payment): void
    {
        $ref = (string) ($payment->booking?->booking_ref ?? $payment->stayBooking?->ref ?? $payment->vanHire?->ref ?? $payment->reference_id);
        $amount = number_format((float) $payment->amount, 2);

        try {
            User::role(['admin', 'operator'])->each(fn (User $admin) => SmartNotification::send(
                $admin->id,
                'payment_apply_failed',
                'เงินเข้าแล้วแต่ใบจองยังไม่ยืนยัน',
                "{$ref} มีเงิน {$amount} บาทเข้ามาผ่าน Beam แต่บันทึกลงใบจองไม่สำเร็จ ระบบกำลังลองใหม่ทุก 5 นาที ถ้ายังไม่ยืนยัน กรุณาตรวจสอบ",
                ['booking_ref' => $ref, 'route' => match (true) {
                    $payment->isStay() => 'admin.stay-bookings',
                    $payment->isVanHire() => 'admin.van_hires',
                    default => 'admin.bookings',
                }],
            ));
        } catch (\Throwable $e) {
            Log::warning('alertUnapplied notification failed — '.$e->getMessage());
        }
    }

    /**
     * เงินก้อนก่อนเข้ามาแล้วและกำลังลองลงใบจองอยู่ — ห้ามออกใบใหม่หรือรับสลิปซ้ำ
     *
     * @param  'booking_id'|'stay_booking_id'|'van_hire_id'  $column
     *
     * @throws PaymentNotAvailableException
     */
    public static function refuseWhileUnapplied(string $column, int $id): void
    {
        if (Payment::where($column, $id)->unapplied()->exists()) {
            throw new PaymentNotAvailableException(self::UNAPPLIED_MESSAGE);
        }
    }

    private function applyToBooking(Payment $payment, Booking $booking): void
    {
        match ($payment->purpose) {
            Payment::PURPOSE_FULL,
            Payment::PURPOSE_DEPOSIT,
            Payment::PURPOSE_SPLIT,
            Payment::PURPOSE_INSTALLMENT => $this->settleInitialPayment($payment, $booking),
            Payment::PURPOSE_INSTALLMENT_DUE => $this->settleInstallmentDue($payment, $booking),
            Payment::PURPOSE_BALANCE => $this->settleBalance($payment, $booking),
            Payment::PURPOSE_SPLIT_SHARE => $this->settleSplitShare($payment, $booking),
            Payment::PURPOSE_EXTRA => $this->settleExtra($payment, $booking),
            default => Log::error('Beam settle got an unknown purpose', [
                'payment_id' => $payment->id,
                'purpose' => $payment->purpose,
            ]),
        };
    }

    /**
     * charge ล้มเหลว — ปล่อยที่นั่งไว้ตามเดิม ให้ลูกค้ากดออก QR ใหม่ได้
     *
     * @param  array<string, mixed>  $payload
     */
    public function markFailed(Payment $payment, array $payload = []): void
    {
        // บัตรใบแรกถูกปฏิเสธแล้วข่าวมาทีหลังได้ — ใบที่เงินเข้าแล้วห้ามถูกทับเป็นล้มเหลว
        if ($payment->isSettled() || $payment->isUnapplied()) {
            return;
        }

        // บนหน้าชำระเงินของ Beam บัตรโดนปฏิเสธหนึ่งใบไม่ได้ปิดลิงก์ — ลูกค้าลองบัตรอื่น
        // หรือเปลี่ยนไปจ่าย e-Wallet ต่อในหน้าเดิมได้ ถ้าปิดแถวตรงนี้ หน้าจอเราจะขึ้น
        // "ไม่สำเร็จ" ทั้งที่เขากำลังจ่ายใบที่สองอยู่ จดเหตุผลไว้อย่างเดียว
        if ($payment->isCheckout()) {
            $payment->update(['failure_code' => $payload['failureCode'] ?? $payment->failure_code]);

            return;
        }

        $payment->update([
            'status' => Payment::STATUS_FAILED,
            'failure_code' => $payload['failureCode'] ?? null,
            'raw_webhook' => $payload ?: $payment->raw_webhook,
        ]);
    }

    /**
     * ถาม Beam ให้ "คนที่นั่งดูหน้าจอรอผลอยู่ตอนนี้"
     *
     * ตาข่ายที่มีอยู่คือ ReconcileBeamChargesJob ซึ่งแตะใบหนึ่งก็ต่อเมื่อค้างมาแล้ว 10
     * นาที — เป็นเวลาที่พอสำหรับกันการจองหลุด แต่ไม่มีใครนั่งจ้องหน้าจอรอได้นานขนาดนั้น
     * ตัวนี้จึงเป็นทางลัดสำหรับหน้าจอที่ลูกค้าบอกแล้วว่า "จ่ายไปแล้วนะ"
     *
     * lock 5 วินาที/ใบ คือตัวคุมจังหวะ: หน้าจอ poll ทุก 2-3 วินาที เปิดซ้อนกันหลายแท็บ
     * ได้ และหน้า return ก็ไม่ต้องล็อกอิน ถ้าไม่คุมไว้ ใบเดียวจะยิงหา Beam ได้เป็นสิบ
     * ครั้งต่อนาที รอบที่ชนกันไม่เสียหายอะไร — ได้สถานะจากฐานข้อมูลไปตามปกติ
     *
     * ไม่ปล่อย lock ทิ้งเมื่อทำเสร็จ ให้มันหมดอายุเองตามเวลา เพราะตัว lock คือคาบเวลา
     * ไม่ใช่การกันเข้าพร้อมกัน
     */
    public function syncForWatcher(Payment $payment): Payment
    {
        $providerId = $payment->isCheckout() ? $payment->provider_link_id : $payment->provider_charge_id;

        if ($payment->status !== Payment::STATUS_PENDING || ! $providerId) {
            return $payment;
        }

        if (! Cache::lock('beam-sync:'.$payment->id, 5)->get()) {
            return $payment;
        }

        try {
            $this->syncFromProvider($payment);

            return $payment->refresh();
        } catch (BeamException|SettlementFailedException $e) {
            // ถามไม่ได้ (หรือเงินเข้าแล้วแต่ลงใบจองไม่สำเร็จ) รอบนี้ไม่ใช่เรื่องที่ต้องทำให้ลูกค้าเห็น error — poll รอบหน้ายังมี
            // และ webhook + ReconcileBeamChargesJob ยังเป็นตาข่ายรับอยู่ข้างหลังเสมอ
            Log::warning('Beam watcher sync could not read the charge', [
                'payment_id' => $payment->id,
                'error' => $e->getMessage(),
            ]);

            return $payment->refresh();
        }
    }

    /**
     * ถาม Beam ตรงๆ ว่า charge ใบนี้จบยังไง — ใช้ตอน reconcile เมื่อ webhook ไม่มา
     */
    public function syncFromProvider(Payment $payment): string
    {
        if ($payment->isSettled()) {
            return Payment::STATUS_SUCCEEDED;
        }

        if ($payment->isCheckout()) {
            return $this->syncCheckoutFromProvider($payment);
        }

        if (! $payment->provider_charge_id) {
            // ยิงไม่ถึง Beam ตั้งแต่แรก ไม่มีอะไรให้ถาม
            $payment->update(['status' => Payment::STATUS_EXPIRED]);

            return Payment::STATUS_EXPIRED;
        }

        $charge = $this->beam->getCharge($payment->provider_charge_id);
        $status = strtoupper((string) ($charge['status'] ?? ''));

        if ($status === 'SUCCEEDED') {
            $this->settle($payment, $charge);

            return Payment::STATUS_SUCCEEDED;
        }

        if ($status === 'FAILED') {
            $this->markFailed($payment, $charge);

            return Payment::STATUS_FAILED;
        }

        // ยังค้างอยู่จริงๆ — ถ้า QR หมดอายุแล้วก็ปิดแถวทิ้ง ลูกค้าออกใบใหม่ได้
        if ($payment->isExpired() && ! $payment->isUnapplied()) {
            $payment->update(['status' => Payment::STATUS_EXPIRED, 'raw_webhook' => $charge]);

            return Payment::STATUS_EXPIRED;
        }

        return Payment::STATUS_PENDING;
    }

    /**
     * ใบที่ส่งไปหน้าชำระเงินของ Beam — ถามที่ตัวลิงก์ ไม่ใช่ที่ charge
     *
     * ลิงก์หนึ่งมีได้หลาย charge (บัตรใบแรกถูกปฏิเสธ ใบที่สองผ่าน) และ PAID ของลิงก์คือ
     * สัญญาณเดียวที่บอกว่ามีใบไหนสักใบผ่านแล้ว
     */
    private function syncCheckoutFromProvider(Payment $payment): string
    {
        if (! $payment->provider_link_id) {
            $payment->update(['status' => Payment::STATUS_EXPIRED]);

            return Payment::STATUS_EXPIRED;
        }

        $link = $this->beam->getPaymentLink($payment->provider_link_id);
        $status = strtoupper((string) ($link['status'] ?? ''));

        if ($status === 'PAID') {
            $this->settle($payment, $link);

            return Payment::STATUS_SUCCEEDED;
        }

        // จ่ายแล้วแต่ถูกคืนเงินไปก่อนที่เราจะรู้ — ห้ามยืนยันที่นั่งด้วยเงินที่ไม่อยู่แล้ว
        if (in_array($status, ['VOIDED', 'REFUNDED'], true)) {
            $payment->update([
                'status' => Payment::STATUS_FAILED,
                'failure_code' => strtolower($status),
                'raw_webhook' => $link,
            ]);

            return Payment::STATUS_FAILED;
        }

        // เงินเข้าแล้ว (รอลงใบจองใหม่) — สถานะลิงก์ที่ยังไม่ทันเปลี่ยนไม่ใช่เหตุให้ปิดแถว
        if ($payment->isUnapplied()) {
            return Payment::STATUS_PENDING;
        }

        if (in_array($status, self::DEAD_LINK_STATUSES, true)) {
            $payment->update(['status' => Payment::STATUS_EXPIRED, 'raw_webhook' => $link]);

            return Payment::STATUS_EXPIRED;
        }

        if (! $payment->isExpired()) {
            return Payment::STATUS_PENDING;
        }

        // เลยเวลาของเราแล้วแต่ลิงก์ยังเปิดอยู่ (Beam ยังไม่ทันตัด) — ปิดเองก่อนปิดแถว
        // ไม่งั้นลูกค้าที่ยังค้างหน้าบัตรไว้จะจ่ายเข้าที่นั่งที่ถูกคืนไปแล้วได้
        try {
            $this->beam->disablePaymentLink($payment->provider_link_id);
        } catch (BeamException) {
            // ปิดไม่ได้มักแปลว่าเพิ่งถูกจ่ายไปพอดี — ถามอีกรอบแทนการเดา
            $latest = $this->beam->getPaymentLink($payment->provider_link_id);

            if (strtoupper((string) ($latest['status'] ?? '')) === 'PAID') {
                $this->settle($payment, $latest);

                return Payment::STATUS_SUCCEEDED;
            }
        }

        $payment->update(['status' => Payment::STATUS_EXPIRED, 'raw_webhook' => $link]);

        return Payment::STATUS_EXPIRED;
    }

    /**
     * จด chargeId ของเงินที่เข้ามา — ใบที่จ่ายผ่านหน้าชำระเงินของ Beam ตอนออกมีแค่ id ของ
     * ลิงก์ และบัตรที่ยิงไปแล้วไม่ได้คำตอบ (timeout) ก็ยังไม่มี id เลย ทั้งคู่ต้องใช้ id
     * นี้ตอนคืนเงินและตอนถามสถานะซ้ำ
     *
     * ทำนอกตัวกัน settle ซ้ำ เพราะ payment_link.paid อาจมาถึงก่อน charge.succeeded
     * (ใบถูก settle ไปแล้ว แต่ข้อมูลชิ้นนี้ยังต้องเก็บ)
     *
     * @param  array<string, mixed>  $payload
     */
    private function rememberCharge(Payment $payment, array $payload): void
    {
        if (empty($payload['chargeId']) || $payment->provider_charge_id) {
            return;
        }

        $payment->update([
            'provider_charge_id' => $payload['chargeId'],
            'raw_webhook' => $payload,
        ]);
    }

    // ── settle helpers ───────────────────────────────────────────────

    /**
     * การจ่ายครั้งแรกของการจอง (เต็ม/มัดจำ/แบ่งจ่าย/งวดแรก) — ที่นั่งยืนยันตรงนี้
     *
     * record() ถูกเรียกไปแล้วตอนออก QR แถวงวด/ส่วนแบ่งจึงมีอยู่แล้ว เหลือแค่ยืนยัน
     */
    private function settleInitialPayment(Payment $payment, Booking $booking): void
    {
        if ($booking->status !== 'pending') {
            $this->flagDuplicatePayment($payment, $booking);

            return;
        }

        // เงินเข้าก้อนไหน ใบจองต้องเป็นแผนนั้น — ไม่ใช่แผนของ QR ใบล่าสุดที่ลูกค้ากดดู
        $this->syncRecordedPlan($booking, $payment->purpose);
        $booking = $booking->fresh(['schedule', 'seats']);

        $this->settlement->confirm(
            $booking,
            $payment->purpose,
            $this->paymentMethodLabel($payment),
            $payment->reference_id,
            (float) $payment->amount,
        );

        AfterCommit::run(fn () => $this->settlement->announce($booking, $payment->purpose));
    }

    private function settleInstallmentDue(Payment $payment, Booking $booking): void
    {
        $installment = InstallmentPayment::where('booking_id', $booking->id)
            ->whereKey($payment->purpose_id)
            ->first();

        if (! $installment || $installment->status === 'paid') {
            $this->flagDuplicatePayment($payment, $booking);

            return;
        }

        $this->installmentPaymentService->recordPayment(
            $booking,
            $installment,
            $this->paymentMethodLabel($payment),
        );
    }

    private function settleBalance(Payment $payment, Booking $booking): void
    {
        if (! $this->balancePaymentService->hasOutstandingBalance($booking)) {
            $this->flagDuplicatePayment($payment, $booking);

            return;
        }

        $this->balancePaymentService->recordPayment($booking, $this->paymentMethodLabel($payment));
    }

    /**
     * ลงยอดตามที่ออก QR ไว้ ไม่ใช่ยอดค้าง ณ ตอนเงินเข้า — ระหว่างนั้นแอดมินอาจแก้
     * ยอดอีกรอบ แต่เงินที่เข้ามาจริงคือยอดบน QR (ส่วนต่างที่เหลือจะโผล่เป็นยอดค้างใหม่)
     */
    private function settleExtra(Payment $payment, Booking $booking): void
    {
        // ไม่มียอดค้างแล้ว = ก้อนนี้จ่ายซ้ำ ถ้าลงไปเฉยๆ ใบจองจะเกินยอดโดยไม่มีใครรู้
        if ($booking->load('installmentPayments')->extraDueAmount() <= 0) {
            $this->flagDuplicatePayment($payment, $booking);

            return;
        }

        $this->extraPaymentService->recordPayment(
            $booking,
            $this->paymentMethodLabel($payment),
            (float) $payment->amount,
        );
    }

    private function settleSplitShare(Payment $payment, Booking $booking): void
    {
        $share = BookingSplitShare::find($payment->purpose_id);

        if (! $share || $share->isPaid()) {
            $this->flagDuplicatePayment($payment, $booking);

            return;
        }

        $this->splitPaymentService->payShare($share, $this->paymentMethodLabel($payment));
    }

    /**
     * เงินค่าที่พักเข้าแล้ว — ยืนยันใบจองแบบเดียวกับตอนสลิปผ่าน OCR
     *
     * ใบที่หมดเวลา/ถูกยกเลิกไปแล้ว ห้ามยืนยันย้อนหลัง (ห้องอาจขายให้คนอื่นไปแล้ว) และใบที่
     * ยืนยันไปแล้วด้วยเงินก้อนอื่น (โอน+สลิป) แปลว่าลูกค้าจ่ายซ้ำ — ทั้งสองกรณีต้องมีคน
     * คืนเงิน
     */
    private function settleStay(Payment $payment): void
    {
        $stayBooking = StayBooking::whereKey($payment->stay_booking_id)->lockForUpdate()->first();

        if (! $stayBooking) {
            Log::error('Beam settle has no stay booking', ['payment_id' => $payment->id]);

            return;
        }

        if (in_array($stayBooking->status, [StayBooking::STATUS_AWAITING_PAYMENT, StayBooking::STATUS_PAYMENT_REVIEW], true)) {
            $this->stayBookings->confirmPayment($stayBooking, null, [
                'payment_method' => $this->paymentMethodLabel($payment),
                'payment_ref' => $payment->reference_id,
                'paid_amount' => $payment->amount,
            ]);

            return;
        }

        $alreadyThisPayment = in_array($stayBooking->status, [StayBooking::STATUS_CONFIRMED, StayBooking::STATUS_COMPLETED], true)
            && $stayBooking->payment_ref === $payment->reference_id;

        if ($alreadyThisPayment) {
            return;
        }

        $why = in_array($stayBooking->status, [StayBooking::STATUS_CONFIRMED, StayBooking::STATUS_COMPLETED], true)
            ? 'ชำระเงินไปแล้วด้วยรายการอื่น (จ่ายซ้ำ)'
            : 'ปิดไปแล้ว ('.$stayBooking->statusLabel().')';

        $this->flagNeedsRefund(
            $payment,
            $stayBooking->ref,
            "ใบจองที่พัก {$stayBooking->ref} {$why}",
            'admin.stay-bookings',
        );
    }

    /**
     * เงินค่าเหมารถตู้เข้าแล้ว — ใบที่หมดเวลา/ถูกปฏิเสธ/ยกเลิก หรือจ่ายด้วยสลิปไปแล้ว
     * ต้องมีคนโอนคืน (รถอาจถูกปล่อยให้งานอื่นไปแล้ว)
     */
    private function settleVanHire(Payment $payment): void
    {
        $hire = VanHire::whereKey($payment->van_hire_id)->lockForUpdate()->first();

        if (! $hire) {
            Log::error('Beam settle has no van hire', ['payment_id' => $payment->id]);

            return;
        }

        if (in_array($hire->status, [VanHire::STATUS_AWAITING_PAYMENT, VanHire::STATUS_PAYMENT_REVIEW], true)) {
            app(VanHireService::class)->confirmPayment($hire, null, [
                'payment_method' => $this->paymentMethodLabel($payment),
                'payment_ref' => $payment->reference_id,
                'paid_amount' => $payment->amount,
            ]);

            return;
        }

        $paid = in_array($hire->status, [VanHire::STATUS_CONFIRMED, VanHire::STATUS_COMPLETED], true);
        if ($paid && $hire->payment_ref === $payment->reference_id) {
            return;
        }

        $this->flagNeedsRefund(
            $payment,
            $hire->ref,
            "ใบเหมารถตู้ {$hire->ref} ".($paid ? 'ชำระเงินไปแล้วด้วยรายการอื่น (จ่ายซ้ำ)' : 'ปิดไปแล้ว'),
            'admin.van_hires',
        );
    }

    /**
     * เงินเข้าแต่ที่นั่งถูกคืนไปแล้ว — ไม่มีทางแก้อัตโนมัติที่ปลอดภัย ต้องมีคนเข้ามาดู
     */
    private function flagOrphanPayment(Payment $payment, Booking $booking): void
    {
        $this->flagNeedsRefund(
            $payment,
            $booking->booking_ref,
            "การจอง {$booking->booking_ref} ".($booking->status === 'refunded' ? 'คืนเงินไปแล้ว' : 'ถูกยกเลิกไปแล้ว'),
            'admin.bookings',
        );
    }

    /**
     * เงินเข้ามาสำหรับยอดที่ถูกชำระไปแล้วด้วยรายการอื่น (QR สองใบ / QR + สลิป / บัตร)
     *
     * ตัดสินเองไม่ได้ว่าควรคืนหรือหักเป็นยอดถัดไป จึงส่งให้ทีมงาน — ที่ห้ามทำคือเงียบ
     */
    private function flagDuplicatePayment(Payment $payment, Booking $booking): void
    {
        $this->flagNeedsRefund(
            $payment,
            $booking->booking_ref,
            "การจอง {$booking->booking_ref} ชำระยอดนี้ไปแล้วด้วยรายการอื่น (จ่ายซ้ำ)",
            'admin.bookings',
            self::FAILURE_DUPLICATE,
        );
    }

    private function flagNeedsRefund(Payment $payment, string $ref, string $situation, string $route, ?string $code = null): void
    {
        Log::error('Beam payment landed where it cannot be applied — refund required', [
            'payment_id' => $payment->id,
            'ref' => $ref,
            'amount' => $payment->amount,
            'situation' => $situation,
        ]);

        $payment->update(['failure_code' => match (true) {
            $payment->isStay() => 'stay_not_payable',
            $payment->isVanHire() => 'van_hire_not_payable',
            default => $code ?? 'booking_cancelled',
        }]);

        $amount = number_format((float) $payment->amount, 2);

        AfterCommit::run(fn () => User::role(['admin', 'operator'])->each(fn (User $admin) => SmartNotification::send(
            $admin->id,
            'payment_needs_refund',
            'รับเงินที่ต้องคืนลูกค้า',
            "{$situation} แต่มีเงิน {$amount} บาทเข้ามาผ่าน Beam กรุณาตรวจสอบและคืนเงินให้ลูกค้า",
            ['booking_ref' => $ref, 'route' => $route],
        )));
    }

    // ── charge helpers ───────────────────────────────────────────────

    /**
     * @param  array{installment_count?: int|null, purpose_id?: int|null}  $opts
     */
    private function amountFor(Booking $booking, string $purpose, array $opts): float
    {
        return match ($purpose) {
            Payment::PURPOSE_FULL,
            Payment::PURPOSE_DEPOSIT,
            Payment::PURPOSE_SPLIT,
            Payment::PURPOSE_INSTALLMENT => $this->initialAmount($booking, $purpose, $opts),
            Payment::PURPOSE_INSTALLMENT_DUE => $this->installmentDueAmount($booking, $opts['purpose_id'] ?? null),
            Payment::PURPOSE_BALANCE => $this->balanceAmount($booking),
            Payment::PURPOSE_SPLIT_SHARE => $this->shareAmount($opts['purpose_id'] ?? null),
            Payment::PURPOSE_EXTRA => $booking->loadMissing('installmentPayments')->extraDueAmount(),
            default => throw new PaymentNotAvailableException('รูปแบบการชำระเงินไม่ถูกต้อง'),
        };
    }

    /**
     * @param  array{installment_count?: int|null}  $opts
     */
    private function initialAmount(Booking $booking, string $purpose, array $opts): float
    {
        if ($booking->status !== 'pending') {
            throw new PaymentNotAvailableException('การจองนี้ชำระเงินไปแล้ว หรือถูกยกเลิกไปแล้ว');
        }

        return $this->settlement->quote($booking, $purpose, [
            'installment_count' => $opts['installment_count'] ?? null,
        ]);
    }

    private function installmentDueAmount(Booking $booking, ?int $installmentId): float
    {
        $installment = InstallmentPayment::where('booking_id', $booking->id)
            ->whereKey($installmentId)
            ->first();

        if (! $installment) {
            throw new PaymentNotAvailableException('ไม่พบงวดที่ต้องชำระ');
        }

        if ($installment->status === 'paid') {
            throw new PaymentNotAvailableException('งวดนี้ถูกชำระไปแล้ว');
        }

        return round((float) $installment->amount, 2);
    }

    private function balanceAmount(Booking $booking): float
    {
        if ($booking->balance_paid_at !== null) {
            throw new PaymentNotAvailableException('ยอดส่วนที่เหลือถูกชำระไปแล้ว');
        }

        return round((float) $booking->balance_amount, 2);
    }

    private function shareAmount(?int $shareId): float
    {
        $share = BookingSplitShare::find($shareId);

        if (! $share) {
            throw new PaymentNotAvailableException('ไม่พบส่วนแบ่งที่ต้องชำระ');
        }

        if ($share->isPaid()) {
            throw new PaymentNotAvailableException('ส่วนแบ่งนี้ถูกชำระไปแล้ว');
        }

        return round((float) $share->amount, 2);
    }

    /**
     * QR อยู่ได้นานแค่ไหน
     *
     * บนการจองที่ยัง pending ต้องไม่เกินเวลาที่ที่นั่งจะถูกคืน มิฉะนั้นลูกค้าจะสแกน QR
     * ที่ยังไม่หมดอายุ จ่ายเงิน แล้วพบว่าที่นั่งหายไปแล้ว
     */
    private function expiryFor(Booking $booking, string $purpose, string $methodType): Carbon
    {
        // บัตรอาจต้องผ่าน 3DS ในหน้าธนาคาร — ให้เวลาเท่าหน้าชำระเงินของ Beam
        $ttl = max(1, (int) (in_array($methodType, [Payment::METHOD_CHECKOUT, Payment::METHOD_CARD_TOKEN], true)
            ? config('payment.beam.checkout.ttl_minutes')
            : config('payment.beam.qr_ttl_minutes')));
        $expiry = now()->addMinutes($ttl);

        if (! in_array($purpose, self::PENDING_BOOKING_PURPOSES, true)) {
            return $expiry;
        }

        // ใบที่ทีมงานกันที่นั่งไว้ให้ไม่ได้เดินนาฬิกาสิบนาที (ExpirePendingBookingsJob
        // ข้ามใบพวกนี้) เส้นตายจึงเป็น hold_until ไม่ใช่เวลาที่เปิดใบ — ไม่งั้น QR ที่
        // ออกให้ใบที่กันไว้ตั้งแต่เมื่อวานจะหมดอายุตั้งแต่วินาทีที่ออก
        $seatDeadline = $booking->isOnHold()
            ? $booking->hold_until->copy()
            : $booking->created_at
                ->copy()
                ->addMinutes(Booking::PENDING_TTL_MINUTES)
                // เผื่อเวลาให้ webhook เดินทาง 1 นาที ก่อนที่ timer จะคืนที่นั่ง
                ->subMinute();

        return $expiry->lt($seatDeadline) ? $expiry : $seatDeadline;
    }

    /**
     * QR ค่าที่พักต้องหมดอายุก่อนห้องถูกปล่อย (payment_due_at) — เผื่อเวลาให้ webhook
     * เดินทาง 1 นาทีเหมือนฝั่งทริป
     */
    private function stayExpiry(StayBooking $stayBooking, string $methodType): Carbon
    {
        $ttl = max(1, (int) ($methodType === Payment::METHOD_CHECKOUT
            ? config('payment.beam.checkout.ttl_minutes')
            : config('payment.beam.qr_ttl_minutes')));
        $expiry = now()->addMinutes($ttl);

        if (! $stayBooking->payment_due_at) {
            return $expiry;
        }

        $deadline = $stayBooking->payment_due_at->copy()->subMinute();

        return $expiry->lt($deadline) ? $expiry : $deadline;
    }

    /**
     * @return array{title: string, ref: string, product_id: string}
     */
    private function tripItem(Booking $booking): array
    {
        return [
            'title' => (string) ($booking->schedule?->trip?->title ?: 'ทริปลุยเลเขา'),
            'ref' => $booking->booking_ref,
            'product_id' => 'schedule-'.$booking->schedule_id,
        ];
    }

    /**
     * @param  array{device_type?: string|null, card_token_id?: string|null, security_code?: string|null}  $opts
     * @return array<string, mixed>
     */
    private function chargePayload(Payment $payment, string $methodType, Carbon $expiresAt, array $opts): array
    {
        $paymentMethod = ['paymentMethodType' => $methodType];

        // แต่ละช่องทางมี sub-object ของตัวเอง ตามสเปกของ Beam
        $paymentMethod += match ($methodType) {
            'QR_PROMPT_PAY' => ['qrPromptPay' => ['expiryTime' => $expiresAt->toIso8601ZuluString()]],
            'KRUNGSRI_APP' => ['krungsri' => (object) []],
            'BANGKOK_BANK_APP' => ['bbl' => (object) []],
            'KPLUS' => ['kplus' => (object) []],
            'SCB_EASY' => ['scbEasy' => (object) []],
            // CVV อยู่แค่ใน request นี้ — ไม่เขียนลง payments (raw_response คือคำตอบของ
            // Beam ไม่ใช่สิ่งที่เราส่ง) และ BeamClient ไม่ log payload
            Payment::METHOD_CARD_TOKEN => ['cardToken' => [
                'cardTokenId' => (string) ($opts['card_token_id'] ?? ''),
                'securityCode' => (string) ($opts['security_code'] ?? ''),
            ]],
            default => [],
        };

        $payload = [
            'amount' => $payment->amountInSatang(),
            'currency' => 'THB',
            'referenceId' => $payment->reference_id,
            'returnUrl' => $this->returnUrl($payment),
            'paymentMethod' => $paymentMethod,
        ];

        // ช่องทางที่เด้งออกไปแอปธนาคารต้องรู้ว่าเครื่องเป็น iOS หรือ Android — บัตรไม่ได้
        // เปิดแอปไหน (3DS เปิดในเบราว์เซอร์ในแอป) ปล่อยค่าตั้งต้นของ Beam
        if (! in_array($methodType, ['QR_PROMPT_PAY', Payment::METHOD_CARD_TOKEN], true)) {
            $payload['deviceType'] = strtoupper($opts['device_type'] ?? 'ANDROID') === 'IOS' ? 'IOS' : 'ANDROID';
        }

        return $payload;
    }

    /**
     * สร้างหน้าชำระเงินของ Beam — ถ้า Beam ปฏิเสธเพราะยอดต่ำกว่าขั้นต่ำผ่อนของงวดไหน
     * ให้จำขั้นต่ำนั้นไว้แล้วลองใหม่โดยปิดงวดนั้น
     *
     * ขั้นต่ำตั้งใน Lighthouse และ Beam ปฏิเสธ "ทั้งลิงก์" เมื่อไม่ผ่าน — บัตรและ e-Wallet
     * ที่ไม่เกี่ยวอะไรด้วยก็หายไปด้วย จะยอมให้ค่าใน config ที่ไม่ตรงกับ Lighthouse ทำให้
     * ปุ่มนี้ใช้ไม่ได้ทั้งปุ่มไม่ได้ (เกิดจริงกับยอด 1,290 บาท 2026-10-28)
     *
     * @return array<string, mixed>
     *
     * @throws BeamException
     */
    private function createCheckoutLink(Payment $payment, array $item, Carbon $expiresAt, ?string $backUrl): array
    {
        // งวดผ่อนมีสี่แบบ เรียนรู้ได้ครั้งละหนึ่ง — เกินนี้คือ error อื่นที่ไม่ใช่เรื่องขั้นต่ำ
        for ($attempt = 0; ; $attempt++) {
            try {
                return $this->beam->createPaymentLink($this->checkoutPayload($payment, $item, $expiresAt, $backUrl));
            } catch (BeamException $e) {
                if ($attempt >= 4 || ! $this->learnInstallmentMinimum($e)) {
                    throw $e;
                }
            }
        }
    }

    /**
     * อ่าน "card installments (period=3) minimum threshold in payment settings is 3000.00"
     * จาก error ของ Beam แล้วจำไว้ — คืน true เมื่อได้ค่าที่สูงกว่าที่รู้อยู่ (ลองใหม่แล้ว
     * จะได้ผลต่างจากเดิม) ไม่งั้นคืน false ให้โยน error ต่อ
     */
    private function learnInstallmentMinimum(BeamException $e): bool
    {
        $message = (string) (data_get($e->body, 'error.errorMessage') ?? data_get($e->body, 'message') ?? '');

        if (! preg_match('/card installments \(period=(\d+)\) minimum threshold[^0-9]*([\d,]+(?:\.\d+)?)/i', $message, $m)) {
            return false;
        }

        $months = (int) $m[1];
        $minimum = (float) str_replace(',', '', $m[2]);

        if ($minimum <= PaymentGateway::installmentMinimum($months)) {
            return false;
        }

        Cache::forever(PaymentGateway::installmentMinimumKey($months), $minimum);

        Log::warning('Beam card instalment minimum is higher than configured — learned it from the error', [
            'months' => $months,
            'minimum' => $minimum,
            'configured' => config('payment.beam.checkout.installment_min_amount'),
        ]);

        return true;
    }

    /**
     * คำขอสร้างหน้าชำระเงินของ Beam
     *
     * ยอดในรายการ = ยอดรวม (netAmount) เสมอ เป็นบรรทัดเดียว — แตกเป็นค่าทริป/ส่วนลด/
     * ของเช่า จะต้องคำนวณซ้ำกับ PaymentQuote แล้วเสี่ยงยอดไม่ตรงกันทีละสตางค์
     *
     * @param  array{title: string, ref: string, product_id: string}  $item
     * @return array<string, mixed>
     */
    private function checkoutPayload(Payment $payment, array $item, Carbon $expiresAt, ?string $backUrl = null): array
    {
        $satang = $payment->amountInSatang();
        $title = $item['title'];
        $ref = $item['ref'];
        $purposeLabel = self::PURPOSE_LABELS[$payment->purpose] ?? 'ค่าทริป';

        return [
            'order' => [
                'currency' => 'THB',
                'netAmount' => $satang,
                'description' => Str::limit($title.' · '.$ref, 120, ''),
                'referenceId' => $payment->reference_id,
                'orderItems' => [[
                    'itemName' => Str::limit($title, 120, ''),
                    'description' => $purposeLabel.' · '.$ref,
                    'price' => $satang,
                    'quantity' => 1,
                    'productId' => $item['product_id'],
                    'sku' => $ref,
                ]],
            ],
            'linkSettings' => $this->checkoutLinkSettings((float) $payment->amount),
            'collectDeliveryAddress' => false,
            'collectPhoneNumber' => false,
            'redirectUrl' => $this->returnUrl($payment),
            'cancelUrl' => $this->returnUrl($payment, cancelled: true, backUrl: $backUrl),
            'expiresAt' => $expiresAt->toIso8601ZuluString(),
        ];
    }

    /**
     * linkSettings ของ Beam — ทุกกลุ่มต้องส่งครบ กลุ่มที่ไม่ได้ส่ง Beam ถือว่าปิด
     *
     * งวดผ่อนเปิดเฉพาะเมื่อยอดถึงขั้นต่ำของงวดนั้น ไม่ถึงสักงวดก็ปิดทั้งกลุ่ม
     *
     * @return array<string, mixed>
     */
    private function checkoutLinkSettings(float $amount): array
    {
        $groups = (array) config('payment.beam.checkout.groups');
        $settings = [];

        foreach (['card', 'qrPromptPay', 'eWallets', 'mobileBanking', 'buyNowPayLater'] as $group) {
            $settings[$group] = ['isEnabled' => (bool) ($groups[$group] ?? false)];
        }

        $months = array_map('intval', (array) config('payment.beam.checkout.installment_months'));
        $anyPeriod = false;
        $periods = [];

        foreach ([3, 4, 6, 10] as $m) {
            $on = in_array($m, $months, true) && $amount >= PaymentGateway::installmentMinimum($m);
            $periods["installments{$m}m"] = ['isEnabled' => $on];
            $anyPeriod = $anyPeriod || $on;
        }

        $settings['cardInstallments'] = [
            'isEnabled' => (bool) ($groups['cardInstallments'] ?? false) && $anyPeriod,
        ] + $periods;

        return $settings;
    }

    /**
     * ปลายทางที่ Beam พาลูกค้ากลับมา — ทั้งหลังจ่ายผ่านแอปธนาคาร และหลังจ่าย/กดยกเลิก
     * บนหน้าชำระเงินของ Beam
     */
    private function returnUrl(Payment $payment, bool $cancelled = false, ?string $backUrl = null): string
    {
        $url = rtrim((string) config('payment.beam.return_url'), '/').'?payment='.$payment->id;

        if ($cancelled) {
            $url .= '&cancelled=1';
        }

        // หน้าที่ลูกค้ามา (ลิงก์ชำระเงินที่ไม่ต้องล็อกอิน) — PaymentReturnController รับเฉพาะ
        // ที่อยู่บนโดเมนเราเท่านั้น
        return $backUrl ? $url.'&back='.rawurlencode($backUrl) : $url;
    }

    /**
     * เวลาหมดอายุที่จะยึดจริง เมื่อ Beam ตอบกลับมาแล้ว
     *
     * Beam เป็นคนตัด QR จริง จึงยอมให้ "หด" อายุลงได้ แต่ต้องไม่ยอมให้ "ยืด" เกิน
     * ที่เราขอ เพราะเพดานของเราคือเวลาที่ที่นั่งจะถูกคืน (ดู expiryFor) — QR ที่ยัง
     * นับถอยหลังอยู่ทั้งที่ที่นั่งหลุดไปแล้ว คือการชวนลูกค้าจ่ายเงินเข้าที่นั่งที่ไม่มีอยู่
     */
    private function resolveExpiry(mixed $value, Carbon $fallback): Carbon
    {
        $parsed = $this->parseExpiry($value);

        if ($parsed === null || $parsed->isPast()) {
            return $fallback;
        }

        return $parsed->lt($fallback) ? $parsed : $fallback;
    }

    /**
     * เวลาที่ไม่มีโซนติดมาคือเวลาไทย ไม่ใช่ UTC
     *
     * เอกสารบอกว่าส่ง ISO8601 ลงท้ายด้วย Z แต่ถ้าวันไหนตอบเป็น "2026-08-10 21:29:00"
     * เปล่าๆ มา การอ่านเป็น UTC จะได้เวลาที่บวกไปอีกเจ็ดชั่วโมง แล้วหน้าเว็บจะขึ้นว่า
     * QR หมดอายุใน 449 นาที
     */
    private function parseExpiry(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            $hasZone = (bool) preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', trim($value));

            return Carbon::parse($value, $hasZone ? null : 'Asia/Bangkok')->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * ค่าที่ลงคอลัมน์ payment_method — ต้องแยกออกจาก 'promptpay' ของทางโอนเอง
     * เพื่อให้ดูย้อนหลังได้ว่าใบไหนมาจากเกตเวย์
     */
    private function paymentMethodLabel(Payment $payment): string
    {
        // จ่ายบนหน้าของ Beam — บันทึกช่องทางที่ลูกค้าเลือกจริง (card / line_pay / ...)
        // ถ้า charge.succeeded มาถึงก่อน ไม่งั้นก็รู้แค่ว่ามาทางหน้าชำระเงิน
        if ($payment->isCheckout()) {
            $actual = data_get($payment->raw_webhook, 'paymentMethod.paymentMethodType');

            return 'beam_'.strtolower((string) ($actual ?: 'checkout'));
        }

        return 'beam_'.strtolower((string) $payment->payment_method_type);
    }
}
