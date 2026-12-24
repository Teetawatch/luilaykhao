<?php

namespace App\Services;

use App\Jobs\NotifySlipReviewJob;
use App\Models\Booking;
use App\Models\SmartNotification;
use App\Support\AfterCommit;
use App\Support\SlipStatus;
use Illuminate\Support\Facades\DB;

/**
 * Logic การชำระยอดส่วนที่เหลือ (balance) ของการจองแบบมัดจำ
 * ใช้ร่วมกันระหว่าง PaymentController (ในแอป) และ PublicPaymentController (ลิงก์จากอีเมล)
 */
class BalancePaymentService
{
    public function __construct(
        private MailService $mailService,
        private SmsService $smsService,
    ) {}

    /**
     * การจองนี้ยังมียอดส่วนที่เหลือค้างชำระอยู่หรือไม่
     */
    public function hasOutstandingBalance(Booking $booking): bool
    {
        return $booking->payment_type === 'deposit'
            && $booking->balance_paid_at === null
            && (float) $booking->balance_amount > 0;
    }

    /**
     * บันทึกการชำระยอดส่วนที่เหลือ: อัปเดต booking, แจ้งทีมงานตรวจสลิป, แจ้งเตือน
     *
     * @throws PaymentNotAvailableException ถูกชำระไปแล้ว (สองคำขอพร้อมกัน / จ่ายอีกทางไปก่อน)
     */
    public function recordPayment(
        Booking $booking,
        string $paymentMethod,
        ?string $slipPath = null,
        ?string $transferDt = null,
    ): float {
        $paymentRef = 'PAY-BAL-'.strtoupper(uniqid());

        $balanceAmount = DB::transaction(function () use ($booking, $paymentRef, $slipPath, $transferDt) {
            // อ่านใหม่ใต้ lock — ลูกค้ากดซ้ำหรือเงิน Beam เข้าพร้อมกัน ต้องลงยอดได้ครั้งเดียว
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (! $this->hasOutstandingBalance($locked)) {
                throw new PaymentNotAvailableException('การจองนี้ไม่มียอดส่วนที่เหลือที่ต้องชำระ');
            }

            $amount = (float) $locked->balance_amount;

            $locked->update([
                'paid_amount' => (float) $locked->paid_amount + $amount,
                'balance_paid_at' => now(),
                'balance_payment_ref' => $paymentRef,
                'balance_slip_path' => $slipPath,
                'balance_transfer_datetime' => $transferDt,
                'balance_slip_ocr_status' => $slipPath ? SlipStatus::PENDING : null,
            ]);

            return $amount;
        });

        AfterCommit::run(fn () => $this->announce($booking, $slipPath));

        return $balanceAmount;
    }

    private function announce(Booking $booking, ?string $slipPath): void
    {
        if ($slipPath) {
            NotifySlipReviewJob::dispatch("ยอดคงเหลือของ {$booking->booking_ref}", $booking->booking_ref);
        }

        $fresh = $booking->fresh()->load(['seats', 'schedule.trip', 'passengers']);

        $this->mailService->sendBalancePaidEmail($fresh);
        $this->smsService->sendBalancePaid($fresh);

        if ($booking->user_id) {
            SmartNotification::send(
                $booking->user_id,
                'balance_paid',
                'รับชำระเงินส่วนที่เหลือแล้ว',
                "รับชำระยอดส่วนที่เหลือของการจอง {$booking->booking_ref} ครบถ้วนแล้ว",
                [
                    'booking_ref' => $booking->booking_ref,
                    'route' => 'booking',
                ],
            );
        }
    }
}
