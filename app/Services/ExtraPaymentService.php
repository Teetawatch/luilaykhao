<?php

namespace App\Services;

use App\Jobs\NotifySlipReviewJob;
use App\Models\Booking;
use App\Models\BookingExtraPayment;
use App\Models\Receipt;
use App\Models\SmartNotification;
use App\Support\SlipStatus;
use Illuminate\Support\Facades\DB;

/**
 * รับ "ยอดเพิ่มเติม" ของใบจองที่ยืนยันแล้ว — ดู [Booking::extraDueAmount]
 *
 * ใช้ร่วมกันระหว่างทางแนบสลิป (PaymentController::chargeExtra) และ Beam
 * (BeamPaymentService::settle) — ทั้งสองทางต้องให้ผลเหมือนกันเป๊ะ
 *
 * เหมือนยอดคงเหลือของมัดจำ: ลง paid_amount ทันที แล้วแจ้งทีมงานให้ตรวจสลิป (NotifySlipReviewJob)
 * ตามหลัง ยอดไม่ตรงค่อยเตือนแอดมิน ไม่กันลูกค้าไว้ระหว่างรอ
 */
class ExtraPaymentService
{
    /**
     * @param  float|null  $amount  ยอดที่รับจริง — Beam ส่งยอดที่ออก QR ไว้ (ระหว่างนั้น
     *                              แอดมินอาจแก้ยอดอีก) ทางสลิปไม่ส่ง = ยอดค้าง ณ ตอนนี้
     */
    public function recordPayment(
        Booking $booking,
        string $paymentMethod,
        ?float $amount = null,
        ?string $slipPath = null,
        ?string $transferDt = null,
    ): BookingExtraPayment {
        $amount = round($amount ?? $booking->extraDueAmount(), 2);

        if ($amount <= 0) {
            throw new PaymentNotAvailableException('การจองนี้ไม่มียอดเพิ่มเติมที่ต้องชำระ');
        }

        $payment = DB::transaction(function () use ($booking, $paymentMethod, $amount, $slipPath, $transferDt) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $locked->update(['paid_amount' => round((float) $locked->paid_amount + $amount, 2)]);

            return BookingExtraPayment::create([
                'booking_id' => $locked->id,
                'amount' => $amount,
                'payment_method' => $paymentMethod,
                'payment_ref' => 'PAY-EXT-'.strtoupper(uniqid()),
                'slip_path' => $slipPath,
                'transfer_datetime' => $transferDt,
                'slip_ocr_status' => $slipPath ? SlipStatus::PENDING : null,
                'paid_at' => now(),
            ]);
        });

        if ($slipPath) {
            NotifySlipReviewJob::dispatch("ยอดเพิ่มเติมของ {$booking->booking_ref}", $booking->booking_ref);
        }

        // อุปกรณ์ที่ลูกค้าสั่งเช่าเองจ่ายผ่านยอดเพิ่มเติม — ปิดก้อนที่รอจ่ายเมื่อไม่ค้างแล้ว
        app(RentalOrderService::class)->settle($booking);
        // รถรับส่งที่สั่งเพิ่มก็จ่ายทางเดียวกัน
        app(TransferBookingService::class)->settle($booking);

        $this->sendReceiptWhenStaffBookingSettled($booking);

        if ($booking->user_id) {
            SmartNotification::send(
                $booking->user_id,
                'extra_paid',
                'รับชำระยอดเพิ่มเติมแล้ว',
                'รับชำระ '.number_format($amount, 2)." บาท ของการจอง {$booking->booking_ref} เรียบร้อยแล้ว",
                [
                    'booking_ref' => $booking->booking_ref,
                    'route' => 'booking',
                ],
            );
        }

        return $payment;
    }

    /**
     * ใบที่แอดมินจองให้แบบ "ให้ลูกค้าชำระทีหลัง" — ตอนจองยังไม่มีเงินเข้า จึงยัง
     * ไม่มีใบเสร็จ พอลูกค้าจ่ายยอดค้างครบ ออกใบเสร็จเต็มจำนวน (พร้อมใบรายคน)
     * แล้วส่งอีเมลยืนยันการชำระ ใบที่มีใบเสร็จอยู่แล้ว (เช่นโหมดรับเงินแล้ว
     * ที่มาจ่ายค่าเช่าอุปกรณ์เพิ่มทีหลัง) ไม่ส่งซ้ำ
     */
    private function sendReceiptWhenStaffBookingSettled(Booking $booking): void
    {
        if ($booking->payment_method !== Booking::PAYMENT_METHOD_ADMIN_SKIP) {
            return;
        }

        $fresh = $booking->fresh(['installmentPayments']);
        if ($fresh === null || $fresh->extraDueAmount() > 0) {
            return;
        }

        $hasReceipt = Receipt::where('booking_id', $fresh->id)->whereNull('parent_id')->exists();
        if ($hasReceipt) {
            return;
        }

        app(MailService::class)->sendPaymentConfirmedEmail($fresh, 'full');
    }
}
