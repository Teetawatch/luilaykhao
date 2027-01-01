<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payment\ChargeRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\BookingSplitShare;
use App\Services\BalancePaymentService;
use App\Services\BeamPaymentService;
use App\Services\BookingService;
use App\Services\BookingSettlementService;
use App\Services\CheckInPassService;
use App\Services\ExtraPaymentService;
use App\Services\InstallmentPaymentService;
use App\Services\PaymentNotAvailableException;
use App\Services\PromptPayService;
use App\Services\QrCodeService;
use App\Services\SlipChargeService;
use App\Support\DueDate;
use App\Support\MediaDisk;
use App\Support\PaymentQuote;
use App\Traits\ApiResponse;
use App\Traits\ResolvesTransferDatetime;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    use ApiResponse;
    use ResolvesTransferDatetime;

    public function __construct(
        private BookingService $bookingService,
        private InstallmentPaymentService $installmentPaymentService,
        private BalancePaymentService $balancePaymentService,
    ) {}

    /**
     * เตือนเมื่อยอดที่ client แสดงให้ลูกค้าโอน ไม่ตรงกับยอดที่ระบบจะเรียกเก็บจริง
     *
     * ผ่อนชำระข้ามไป เพราะจำนวนงวดเป็นตัวเลือกของลูกค้า ยอดจึงต่างกันได้ตามงวดที่เลือก
     */
    private function warnOnQuoteMismatch(Booking $booking, string $paymentType, mixed $declaredAmount): void
    {
        if ($declaredAmount === null || $paymentType === 'installment') {
            return;
        }

        $expected = match ($paymentType) {
            'deposit' => PaymentQuote::deposit($booking)['amount'],
            'split' => PaymentQuote::split($booking)['owner_share'],
            default => (float) $booking->total_amount,
        };

        if ($expected === null || abs((float) $declaredAmount - (float) $expected) <= 0.01) {
            return;
        }

        Log::warning('ยอดที่ client แจ้งมาไม่ตรงกับยอดที่ระบบเรียกเก็บ', [
            'booking_ref' => $booking->booking_ref,
            'payment_type' => $paymentType,
            'declared_amount' => (float) $declaredAmount,
            'expected_amount' => (float) $expected,
        ]);
    }

    /**
     * Slip-upload payment (วิธีเดิม): ลูกค้าโอนเองแล้วส่งรูปสลิปมา
     *
     * ตัวรับเงินจริงอยู่ใน SlipChargeService (ใช้ร่วมกับหน้าชำระเงินของลิงก์
     * กรอกข้อมูล) ที่นี่เหลือแค่หาใบจองและแปลงผลเป็น JSON
     */
    public function charge(ChargeRequest $request, SlipChargeService $slipCharge): JsonResponse
    {
        try {
            $booking = Booking::where('booking_ref', $request->booking_ref)
                ->where('status', 'pending')
                ->with(['schedule', 'seats'])
                ->firstOrFail();

            if (! $booking->isAccessibleByUser($request->user()->id)) {
                return $this->error('คุณไม่มีสิทธิ์ชำระเงินสำหรับการจองนี้', 403);
            }

            $paymentType = $request->input('payment_type', 'full');

            // ยอดที่จะเรียกเก็บมาจาก PaymentQuote เสมอ ไม่เชื่อยอดที่ client ส่งมา —
            // แต่ถ้าสองค่าไม่ตรงกันแปลว่า client ไปโชว์ยอดผิดให้ลูกค้าโอน (เช่นแอป
            // เวอร์ชันเก่าที่ยังคำนวณมัดจำเอง) ต้องเห็นใน log ไม่ใช่รู้ตอนสลิปไม่ตรง
            $this->warnOnQuoteMismatch($booking, $paymentType, $request->input('amount'));

            $result = $slipCharge->charge($booking, $paymentType, [
                'payment_method' => $request->input('payment_method', 'promptpay'),
                'slip' => $request->file('slip_image'),
                'transfer_datetime' => $this->resolveTransferDatetime($request),
                'installment_count' => $request->input('installment_count') !== null
                    ? (int) $request->input('installment_count')
                    : null,
            ]);

            $booking = $booking->fresh()->load(match ($paymentType) {
                'installment' => ['seats', 'installmentPayments'],
                'split' => ['seats', 'schedule.trip', 'passengers', 'splitShares'],
                default => ['seats', 'schedule.trip', 'passengers'],
            });

            return $this->success([
                'status' => 'confirmed',
                'booking' => new BookingResource($booking),
            ], match ($paymentType) {
                'installment' => 'ชำระงวดแรกสำเร็จ กรุณาชำระงวดถัดไปตามกำหนด',
                'split' => 'ชำระส่วนของคุณสำเร็จ ส่งลิงก์ให้เพื่อนช่วยจ่ายส่วนที่เหลือได้เลย',
                'deposit' => DueDate::daysLeft($booking->balance_due_at) === 0
                    ? 'ชำระเงินมัดจำสำเร็จ กรุณาชำระยอดส่วนที่เหลือภายในวันนี้'
                    : 'ชำระเงินมัดจำสำเร็จ กรุณาชำระยอดส่วนที่เหลือก่อนเดินทาง 15 วัน',
                default => 'ชำระเงินสำเร็จ',
            });
        } catch (PaymentNotAvailableException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (ValidationException $e) {
            return $this->error($e->validator->errors()->first(), 422);
        } catch (ModelNotFoundException $e) {
            return $this->error('ไม่พบข้อมูลการจอง หรือสถานะการจองไม่ถูกต้อง', 404);
        } catch (\Exception $e) {
            Log::error('Payment processing error: '.$e->getMessage(), [
                'booking_ref' => $request->booking_ref,
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->error('เกิดข้อผิดพลาดในการประมวลผลการชำระเงิน: '.$e->getMessage(), 500);
        }
    }

    public function chargeInstallment(Request $request): JsonResponse
    {
        $request->validate([
            'booking_ref' => ['required', 'string'],
            'installment_no' => ['required', 'integer', 'min:2'],
            'payment_method' => ['nullable', 'in:promptpay,mobile_banking'],
            'slip_image' => ['required', 'image', 'max:5120'],
            'transfer_date' => ['nullable', 'date'],
            'transfer_time' => ['nullable', 'string', 'regex:/^\d{1,2}:\d{2}(:\d{2})?$/'],
        ], ['slip_image.required' => __('กรุณาแนบสลิปการโอนเงิน')]);

        $booking = Booking::where('booking_ref', $request->booking_ref)
            ->where('status', 'confirmed')
            ->where('payment_type', 'installment')
            ->with('installmentPayments')
            ->firstOrFail();

        if (! $booking->isAccessibleByUser($request->user()->id)) {
            return $this->error('คุณไม่มีสิทธิ์ชำระเงินสำหรับการจองนี้', 403);
        }

        $installment = $booking->installmentPayments
            ->where('installment_no', $request->installment_no)
            ->where('status', '!=', 'paid')
            ->first();

        if (! $installment) {
            return $this->error('ไม่พบงวดที่ต้องชำระ หรือชำระแล้ว', 422);
        }

        $refused = $this->recordSlip($request, $booking, fn (string $slipPath) => $this->installmentPaymentService->recordPayment(
            $booking,
            $installment,
            $request->input('payment_method', 'promptpay'),
            $slipPath,
            $this->resolveTransferDatetime($request),
        ));

        if ($refused) {
            return $refused;
        }

        return $this->success([
            'installment_no' => $installment->installment_no,
            'amount' => $installment->amount,
        ], "ชำระงวดที่ {$installment->installment_no} สำเร็จ");
    }

    public function chargeBalance(Request $request): JsonResponse
    {
        $request->validate([
            'booking_ref' => ['required', 'string'],
            'payment_method' => ['nullable', 'in:promptpay,mobile_banking'],
            'slip_image' => ['required', 'image', 'max:5120'],
            'transfer_date' => ['nullable', 'date'],
            'transfer_time' => ['nullable', 'string', 'regex:/^\d{1,2}:\d{2}(:\d{2})?$/'],
        ], ['slip_image.required' => __('กรุณาแนบสลิปการโอนเงิน')]);

        $booking = Booking::where('booking_ref', $request->booking_ref)
            ->where('payment_type', 'deposit')
            ->where('status', 'confirmed')
            ->whereNull('balance_paid_at')
            ->firstOrFail();

        if (! $booking->isAccessibleByUser($request->user()->id)) {
            return $this->error('คุณไม่มีสิทธิ์ชำระเงินสำหรับการจองนี้', 403);
        }

        if ((float) $booking->balance_amount <= 0) {
            return $this->error('การจองนี้ไม่มียอดส่วนที่เหลือที่ต้องชำระ', 422);
        }

        $refused = $this->recordSlip($request, $booking, fn (string $slipPath) => $this->balancePaymentService->recordPayment(
            $booking,
            $request->input('payment_method', 'promptpay'),
            $slipPath,
            $this->resolveTransferDatetime($request),
        ));

        if ($refused) {
            return $refused;
        }

        $booking = $booking->fresh()->load(['seats', 'schedule.trip', 'passengers.options.group', 'passengers.options.choice']);

        return $this->success([
            'status' => 'confirmed',
            'booking' => new BookingResource($booking),
        ], 'ชำระยอดส่วนที่เหลือสำเร็จ');
    }

    /**
     * เก็บสลิปแล้วลงยอด — จ่ายซ้ำ/จ่ายไปแล้วตอบ 422 และไม่ทิ้งไฟล์สลิปค้างดิสก์
     *
     * @param  callable(string): mixed  $record
     */
    private function recordSlip(Request $request, Booking $booking, callable $record): ?JsonResponse
    {
        $slipPath = null;

        try {
            BeamPaymentService::refuseWhileUnapplied('booking_id', $booking->id);

            $slipPath = $request->file('slip_image')->store('slips/'.date('Y/m'), MediaDisk::slipDisk());
            $record($slipPath);
        } catch (PaymentNotAvailableException $e) {
            MediaDisk::discardSlip($slipPath);

            return $this->error($e->getMessage(), 422);
        } catch (\Throwable $e) {
            MediaDisk::discardSlip($slipPath);

            throw $e;
        }

        return null;
    }

    /**
     * POST /payments/charge-extra — จ่าย "ยอดเพิ่มเติม" ของใบที่ยืนยันแล้วด้วยสลิป
     *
     * ยอดมาจาก Booking::extraDueAmount() เสมอ ไม่รับยอดจาก client — ดูที่มาใน
     * ExtraPaymentService (ทาง Beam ใช้ purpose = extra แทน)
     */
    public function chargeExtra(Request $request, ExtraPaymentService $extraPayments): JsonResponse
    {
        $request->validate([
            'booking_ref' => ['required', 'string'],
            'payment_method' => ['nullable', 'in:promptpay,mobile_banking'],
            'slip_image' => ['required', 'image', 'max:5120'],
            'transfer_date' => ['nullable', 'date'],
            'transfer_time' => ['nullable', 'string', 'regex:/^\d{1,2}:\d{2}(:\d{2})?$/'],
        ], ['slip_image.required' => __('กรุณาแนบสลิปการโอนเงิน')]);

        $booking = Booking::where('booking_ref', $request->booking_ref)
            ->with('installmentPayments')
            ->firstOrFail();

        if (! $booking->isAccessibleByUser($request->user()->id)) {
            return $this->error('คุณไม่มีสิทธิ์ชำระเงินสำหรับการจองนี้', 403);
        }

        if ($booking->extraDueAmount() <= 0) {
            return $this->error('การจองนี้ไม่มียอดเพิ่มเติมที่ต้องชำระ', 422);
        }

        $payment = null;
        $refused = $this->recordSlip($request, $booking, function (string $slipPath) use ($request, $booking, $extraPayments, &$payment) {
            $payment = $extraPayments->recordPayment(
                $booking,
                $request->input('payment_method', 'promptpay'),
                null,
                $slipPath,
                $this->resolveTransferDatetime($request),
            );
        });

        if ($refused) {
            return $refused;
        }

        $booking = $booking->fresh()->load(['seats', 'schedule.trip', 'passengers.options.group', 'passengers.options.choice', 'installmentPayments']);

        return $this->success([
            'status' => 'confirmed',
            'amount' => (float) $payment->amount,
            'booking' => new BookingResource($booking),
        ], 'ชำระยอดเพิ่มเติมสำเร็จ');
    }

    /**
     * Inbound payment-gateway webhook.
     *
     * The endpoint is unauthenticated (Sanctum can't sign gateway callbacks),
     * so the sender must instead HMAC-SHA256 the raw request body with the
     * shared secret and send the hex digest in the X-Payment-Signature header.
     * Unsigned/invalid calls are rejected — previously this happily returned
     * success to anyone. Reconciliation is idempotent: replaying the same
     * "charge succeeded" event on an already-confirmed booking is a no-op.
     */
    public function webhook(Request $request): JsonResponse
    {
        $secret = config('payment.webhook_secret');

        if (empty($secret)) {
            Log::warning('Payment webhook hit but no PAYMENT_WEBHOOK_SECRET is configured — rejecting.');

            return $this->error('Webhook not configured', 503);
        }

        $signature = (string) $request->header('X-Payment-Signature', '');
        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        if ($signature === '' || ! hash_equals($expected, $signature)) {
            Log::warning('Payment webhook rejected: invalid signature', [
                'ip' => $request->ip(),
            ]);

            return $this->error('Invalid signature', 401);
        }

        $payload = $request->all();
        $event = (string) ($payload['event'] ?? '');
        $bookingRef = $payload['booking_ref'] ?? null;
        Log::info('Payment webhook accepted', ['event' => $event, 'booking_ref' => $bookingRef]);

        if (! $bookingRef) {
            return $this->success(null, 'Acknowledged');
        }

        $booking = Booking::where('booking_ref', $bookingRef)->first();
        if (! $booking) {
            Log::warning('Payment webhook references unknown booking', ['booking_ref' => $bookingRef]);

            return $this->success(null, 'Acknowledged');
        }

        // A successful charge confirms a still-pending booking. Any other state
        // (already confirmed/cancelled) is left untouched so replays are safe.
        if (in_array($event, ['charge.complete', 'charge.succeeded', 'payment.succeeded'], true)) {
            if ($booking->status === 'pending') {
                $paymentRef = $payload['payment_ref'] ?? 'WH-'.strtoupper(uniqid());
                $this->bookingService->confirmBooking($booking, 'gateway', $paymentRef);
                Log::info('Payment webhook confirmed booking', ['booking_ref' => $bookingRef]);
            }
        }

        return $this->success(null, 'Processed');
    }

    /**
     * บัญชีรับเงินของบริษัทที่หน้าจ่ายเงินบนเว็บใช้ (โชว์เลข + ประกอบ QR พร้อมเพย์ตามยอดที่ลูกค้าเลือก)
     * ทุกค่ามาจาก config/payment.php — เปลี่ยนบัญชีแก้ .env ที่เดียว ไม่ต้อง build เว็บใหม่
     * ไม่ใช่ข้อมูลลับ (เลขเดียวกันอยู่ใน QR ที่ลูกค้าทุกคนสแกนอยู่แล้ว) จึงไม่ต้องล็อกอิน
     * ไม่ส่งชื่อเจ้าของบัญชีตามบัตร — หน้าเว็บโชว์ชื่อแบรนด์ (account_label)
     */
    public function receivingAccount(): JsonResponse
    {
        return $this->success([
            'promptpay_id' => preg_replace('/\D/', '', (string) config('payment.promptpay_id')),
            'promptpay_id_display' => (string) config('payment.promptpay_id_display'),
            'merchant_name' => (string) config('payment.merchant_name'),
            'bank_name' => (string) config('payment.bank_name'),
            'bank_short' => (string) config('payment.bank_short'),
            'bank_account' => preg_replace('/\D/', '', (string) config('payment.bank_account')),
            'account_label' => (string) config('payment.account_label'),
        ]);
    }

    /**
     * QR พร้อมเพย์ของยอดที่ต้องโอน "ตอนนี้"
     *
     * มีไว้เพื่อไม่ให้ client แต่ละตัวไปประกอบ EMVCo payload เอง — เว็บกับแอปทำเอง
     * มาก่อนหน้านี้และตัวเลขในนั้นก็เพี้ยนกันมาแล้วรอบหนึ่ง (ดู PaymentQuote) ยอดบน
     * QR จึงมาจากหลังบ้านเสมอ ไม่ใช่ยอดที่ client ส่งมา
     *
     * รองรับทั้งการชำระครั้งแรกของใบที่ยังรอชำระ (full/deposit/installment/split —
     * ยอดจาก BookingSettlementService::quote() ตัวเดียวกับที่ charge() เก็บเงินจริง)
     * และรายการที่จ่ายบนใบที่ยืนยันแล้ว: ยอดคงเหลือ, ค่างวดที่ 2 เป็นต้นไป และ
     * ส่วนแบ่งของเพื่อน — สามอันหลังอ่านยอดจากแถวที่บันทึกไว้ ไม่ใช่จาก quote
     */
    public function promptPayQr(
        Request $request,
        string $bookingRef,
        PromptPayService $promptPay,
        BookingSettlementService $settlement,
    ): JsonResponse {
        $validated = $request->validate([
            'purpose' => ['nullable', 'in:full,deposit,installment,split,balance,installment_due,split_share,extra'],
            'installment_count' => ['nullable', 'integer', 'min:2', 'max:'.PaymentQuote::MAX_INSTALLMENT_COUNT],
            'installment_no' => ['nullable', 'integer', 'min:2'],
            'share_id' => ['nullable', 'integer'],
        ]);

        $booking = Booking::where('booking_ref', $bookingRef)
            ->with(['schedule', 'installmentPayments'])
            ->firstOrFail();

        if (! $booking->isAccessibleByUser($request->user()->id)) {
            return $this->error('คุณไม่มีสิทธิ์ดูรายการชำระเงินนี้', 403);
        }

        $purpose = $validated['purpose'] ?? 'full';
        $paidOnConfirmed = in_array($purpose, ['balance', 'installment_due', 'split_share', 'extra'], true);

        if (! $paidOnConfirmed && $booking->status !== 'pending') {
            return $this->error('การจองนี้ไม่ได้อยู่ระหว่างรอชำระเงินครั้งแรก', 422);
        }

        try {
            $amount = $paidOnConfirmed
                ? $this->outstandingAmount($booking, $purpose, $validated)
                : $settlement->quote($booking, $purpose, [
                    'installment_count' => $validated['installment_count'] ?? null,
                ]);
        } catch (PaymentNotAvailableException $e) {
            return $this->error($e->getMessage(), 422);
        }

        $identifier = (string) config('payment.promptpay_id');

        return $this->success([
            'booking_ref' => $booking->booking_ref,
            'purpose' => $purpose,
            'amount' => $amount,
            'qr_data_uri' => $promptPay->qrDataUri($promptPay->buildPayload($identifier, $amount)),
            'promptpay_id' => config('payment.promptpay_id_display'),
            'merchant_name' => config('payment.merchant_name'),
            'bank_name' => config('payment.bank_name'),
            'bank_account' => config('payment.bank_account'),
            'bank_holder' => config('payment.bank_holder'),
            'support_phone' => config('payment.support_phone'),
        ]);
    }

    /**
     * ยอดของรายการที่จ่ายบนใบจองที่ยืนยันแล้ว
     *
     * อ่านจากแถวที่บันทึกไว้เท่านั้น (balance_amount / installment_payments /
     * booking_split_shares) — ยอดพวกนี้ถูกตรึงตั้งแต่ตอนตกลงแผนการชำระ การไป
     * คิดใหม่จาก quote จะได้ตัวเลขที่ไม่ตรงกับที่ระบบรอรับ
     *
     * @param  array<string, mixed>  $validated
     *
     * @throws PaymentNotAvailableException
     */
    private function outstandingAmount(Booking $booking, string $purpose, array $validated): float
    {
        if ($purpose === 'balance') {
            if ($booking->balance_paid_at !== null || (float) $booking->balance_amount <= 0) {
                throw new PaymentNotAvailableException('การจองนี้ไม่มียอดส่วนที่เหลือที่ต้องชำระ');
            }

            return round((float) $booking->balance_amount, 2);
        }

        if ($purpose === 'extra') {
            $due = $booking->extraDueAmount();
            if ($due <= 0) {
                throw new PaymentNotAvailableException('การจองนี้ไม่มียอดเพิ่มเติมที่ต้องชำระ');
            }

            return $due;
        }

        if ($purpose === 'installment_due') {
            $installment = $booking->installmentPayments
                ->where('installment_no', $validated['installment_no'] ?? 0)
                ->firstWhere('status', '!=', 'paid');

            if (! $installment) {
                throw new PaymentNotAvailableException('ไม่พบงวดที่ต้องชำระ หรือชำระแล้ว');
            }

            return round((float) $installment->amount, 2);
        }

        $share = BookingSplitShare::whereKey($validated['share_id'] ?? 0)
            ->where('booking_id', $booking->id)
            ->where('status', '!=', BookingSplitShare::STATUS_PAID)
            ->first();

        if (! $share) {
            throw new PaymentNotAvailableException('ไม่พบส่วนแบ่งที่ต้องชำระในการจองนี้');
        }

        return round((float) $share->amount, 2);
    }

    /**
     * QR เช็คอินของใบจอง (โค้ดเดียวกับที่ทีมงานสแกนหน้างาน)
     *
     * เว็บวาด QR เองด้วยไลบรารี npm — LIFF ไม่มี build step จึงให้เซิร์ฟเวอร์
     * วาดเป็น SVG มาให้เลย ดีกว่าลากไลบรารีจาก CDN มาเพื่อสี่เหลี่ยมรูปเดียว
     */
    public function checkInQr(Request $request, string $bookingRef, QrCodeService $qrCodes): JsonResponse
    {
        $booking = Booking::where('booking_ref', $bookingRef)->firstOrFail();

        if (! $booking->isAccessibleByUser($request->user()->id)) {
            return $this->error('คุณไม่มีสิทธิ์ดูการจองนี้', 403);
        }

        if (blank($booking->qr_code)) {
            return $this->error('การจองนี้ยังไม่มีรหัสเช็คอิน', 422);
        }

        return $this->success([
            'booking_ref' => $booking->booking_ref,
            'code' => $booking->qr_code,
            'qr_data_uri' => $qrCodes->svgDataUri($booking->qr_code, 260),
            'checked_in' => (bool) $booking->checked_in,
            'checked_in_at' => $booking->checked_in_at?->toISOString(),
            // บัตรขึ้นรถรายคนตามสิทธิ์ผู้ดู (เพื่อนเห็นของตัวเองใบเดียว)
            'check_in_passes' => app(CheckInPassService::class)->passesFor($booking, $request->user()),
        ]);
    }

    public function status(Request $request, string $bookingRef): JsonResponse
    {
        $booking = Booking::where('booking_ref', $bookingRef)
            ->with('installmentPayments')
            ->firstOrFail();

        // เลขการจองเรียงกันเดาได้ — ยอดเงินและตารางผ่อนเป็นของคนในใบจองนี้เท่านั้น
        if (! $booking->isAccessibleByUser($request->user()->id)) {
            return $this->error('คุณไม่มีสิทธิ์ดูการจองนี้', 403);
        }

        return $this->success([
            'booking_ref' => $booking->booking_ref,
            'status' => $booking->status,
            'payment_type' => $booking->payment_type ?? 'full',
            'paid_amount' => $booking->paid_amount,
            'total_amount' => $booking->total_amount,
            'paid_at' => $booking->paid_at?->toISOString(),
            'installment_payments' => $booking->installmentPayments->map(fn ($ip) => [
                'installment_no' => $ip->installment_no,
                'amount' => $ip->amount,
                'due_date' => $ip->due_date?->toDateString(),
                'status' => $ip->status,
                'paid_at' => $ip->paid_at?->toISOString(),
            ]),
        ]);
    }
}
