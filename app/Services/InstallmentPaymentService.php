<?php

namespace App\Services;

use App\Jobs\NotifySlipReviewJob;
use App\Models\Booking;
use App\Models\InstallmentPayment;
use App\Models\SmartNotification;
use App\Support\AfterCommit;
use App\Support\SlipStatus;
use Illuminate\Support\Facades\DB;

/**
 * Logic การชำระค่างวดถัดไป ใช้ร่วมกันระหว่าง PaymentController (ในแอป)
 * และ PublicPaymentController (ลิงก์ชำระจากอีเมล)
 */
class InstallmentPaymentService
{
    public function __construct(
        private MailService $mailService,
        private SmsService $smsService,
    ) {}

    /**
     * งวดถัดไปที่ยังไม่ได้ชำระ (เรียงตามลำดับงวด) — null ถ้าจ่ายครบแล้ว
     */
    public function nextDueInstallment(Booking $booking): ?InstallmentPayment
    {
        return $booking->installmentPayments()
            ->where('status', '!=', 'paid')
            ->orderBy('installment_no')
            ->first();
    }

    /**
     * บันทึกการชำระค่างวดหนึ่งงวด: mark paid, แจ้งทีมงานตรวจสลิป, อัปเดตยอดรวม, แจ้งเตือน
     *
     * @throws PaymentNotAvailableException งวดนี้ถูกชำระไปแล้ว
     */
    public function recordPayment(
        Booking $booking,
        InstallmentPayment $installment,
        string $paymentMethod,
        ?string $slipPath = null,
        ?string $transferDt = null,
    ): InstallmentPayment {
        $paymentRef = 'PAY-INST-'.strtoupper(uniqid());

        DB::transaction(function () use ($booking, $installment, $paymentMethod, $paymentRef, $slipPath, $transferDt) {
            // อ่านใหม่ใต้ lock — กดซ้ำหรือเงิน Beam เข้าพร้อมกัน งวดเดียวต้องลงยอดได้ครั้งเดียว
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $lockedInstallment = InstallmentPayment::whereKey($installment->id)->lockForUpdate()->first();

            if (! $lockedInstallment || $lockedInstallment->status === 'paid') {
                throw new PaymentNotAvailableException('ไม่พบงวดที่ต้องชำระ หรือชำระแล้ว');
            }

            $lockedInstallment->update([
                'status' => 'paid',
                'payment_method' => $paymentMethod,
                'payment_ref' => $paymentRef,
                'paid_at' => now(),
                'slip_path' => $slipPath,
                'transfer_datetime' => $transferDt,
                'slip_ocr_status' => $slipPath ? SlipStatus::PENDING : null,
            ]);

            $lockedBooking->update([
                'paid_amount' => (float) $lockedBooking->paid_amount + (float) $lockedInstallment->amount,
            ]);
        });

        $installment->refresh();

        AfterCommit::run(fn () => $this->announce($booking, $installment, $slipPath));

        return $installment;
    }

    private function announce(Booking $booking, InstallmentPayment $installment, ?string $slipPath): void
    {
        if ($slipPath) {
            NotifySlipReviewJob::dispatch("งวดที่ {$installment->installment_no} ของ {$booking->booking_ref}", $booking->booking_ref);
        }

        $fresh = $booking->fresh();

        $this->mailService->sendInstallmentPaidEmail($fresh, $installment);
        $this->smsService->sendInstallmentPaid($fresh, $installment);

        if ($booking->user_id) {
            SmartNotification::send(
                $booking->user_id,
                'installment_paid',
                'รับชำระค่างวดแล้ว',
                "รับชำระงวดที่ {$installment->installment_no} ของการจอง {$booking->booking_ref} แล้ว",
                [
                    'booking_ref' => $booking->booking_ref,
                    'installment_no' => $installment->installment_no,
                    'route' => 'booking',
                ],
            );
        }
    }
}
