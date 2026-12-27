<?php

namespace App\Jobs;

use App\Models\Booking;
use App\Models\SmartNotification;
use App\Models\SmsLog;
use App\Services\BoardingPaymentService;
use App\Services\MailService;
use App\Services\SmsService;
use App\Support\StaffTeamNotifier;
use App\Support\ThaiDate;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * ตามยอดค้างก่อนวันเดินทาง 7 / 3 / 1 วัน — ลูกค้าต้องจ่ายครบก่อนขึ้นรถ (เจ้าของสั่ง 2026-12-27)
 *
 * ต่างจาก SendBalanceDueRemindersJob / SendInstallmentRemindersJob ที่นับจาก "วันครบกำหนด"
 * ของก้อนนั้น: งานนี้นับจากวันเดินทาง รวมทุกก้อนที่ยังไม่จ่าย และรวมยอดเพิ่มเติมที่ไม่มี
 * วันครบกำหนดของตัวเอง ซึ่งไม่เคยมีใครเตือน
 *
 * push/LINE + อีเมลทั้งสามวัน ส่วน SMS เฉพาะ 3 และ 1 วันก่อน (ประหยัดเครดิต) ทีมงานได้
 * สรุปวันละหนึ่งข้อความ ไม่ใช่ข้อความต่อใบ
 */
class SendTripPaymentRemindersJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public const DAYS_BEFORE = [7, 3, 1];

    private const SMS_DAYS = [3, 1];

    /** SMS เรื่องเงินที่งานตอนเช้าอาจเพิ่งส่งไปวันนี้ — คนเดียวกันไม่ควรได้สองข้อความในวันเดียว */
    private const OTHER_MONEY_SMS = ['balance_due_reminder', 'installment_due_soon', 'installment_due_today', 'installment_overdue'];

    public function handle(BoardingPaymentService $boarding, MailService $mail, SmsService $sms): void
    {
        $lines = [];
        $count = 0;
        $total = 0.0;

        foreach (self::DAYS_BEFORE as $days) {
            $dayCount = 0;
            $dayTotal = 0.0;

            Booking::query()
                ->where('status', 'confirmed')
                ->notAwaitingNewRound()
                ->whereRaw('total_amount - paid_amount - waived_amount >= 1')
                ->whereHas('schedule', fn ($q) => $q
                    ->departingOn(now('Asia/Bangkok')->addDays($days))
                    ->where('status', '!=', 'cancelled')
                    // รอบที่ยังไม่ครบขั้นต่ำอาจไม่ออก — อย่าเร่งเก็บเงินที่อาจต้องคืน
                    ->travelMessagesAllowed())
                ->with([...BoardingPaymentService::relations(), 'schedule.trip', 'user', 'passengers'])
                ->orderBy('id')
                ->chunkById(200, function ($bookings) use ($boarding, $mail, $sms, $days, &$dayCount, &$dayTotal) {
                    foreach ($bookings as $booking) {
                        $items = $boarding->dues($booking);
                        $due = round((float) array_sum(array_column($items, 'amount')), 2);
                        if ($due <= 0) {
                            continue;
                        }

                        $dayCount++;
                        $dayTotal += $due;
                        $this->remind($booking, $items, $due, $days, $mail, $sms);
                    }
                });

            if ($dayCount > 0) {
                $lines[] = "อีก {$days} วัน {$dayCount} ใบ ฿".BoardingPaymentService::baht($dayTotal);
                $count += $dayCount;
                $total += $dayTotal;
            }
        }

        if ($count > 0 && $this->firstTime('team:'.now('Asia/Bangkok')->toDateString())) {
            StaffTeamNotifier::notify(
                'boarding_due_summary',
                "ค้างชำระก่อนเดินทาง {$count} ใบ รวม ฿".BoardingPaymentService::baht($total),
                implode(' · ', $lines).' — แจ้งลูกค้าแล้ว ช่วยโทรตามใบที่ใกล้ที่สุดก่อน',
                ['route' => 'admin.boarding_payments'],
            );
        }

        Log::info('SendTripPaymentRemindersJob completed', ['bookings' => $count, 'due' => $total]);
    }

    /** @param  array<int, array<string, mixed>>  $items */
    private function remind(Booking $booking, array $items, float $due, int $days, MailService $mail, SmsService $sms): void
    {
        // งานลองซ้ำได้ แต่ใบเดียวกันต้องได้ข้อความของวันนั้นครั้งเดียว
        if (! $this->firstTime("{$booking->id}:{$booking->schedule_id}:{$days}")) {
            return;
        }

        $trip = $booking->schedule?->trip?->title ?? 'ทริปของคุณ';
        $when = $days === 1 ? 'พรุ่งนี้' : "อีก {$days} วัน (".ThaiDate::full($booking->schedule->effectiveDepartureDate()).')';

        if ($booking->user_id) {
            rescue(fn () => SmartNotification::send(
                $booking->user_id,
                'boarding_payment_due',
                $days === 1 ? 'พรุ่งนี้เดินทาง — ยังมียอดค้างชำระ' : "อีก {$days} วันเดินทาง — ยังมียอดค้างชำระ",
                "{$trip} เดินทาง{$when} ค้าง ".BoardingPaymentService::baht($due).' บาท กรุณาชำระให้ครบก่อนขึ้นรถ แตะเพื่อชำระ',
                ['booking_ref' => $booking->booking_ref, 'route' => 'booking', 'web_url' => $booking->payUrl()],
            ));
        }

        $mail->sendBoardingPaymentDueEmail($booking, $due, $items, $days);

        if (in_array($days, self::SMS_DAYS, true) && ! $this->gotMoneySmsToday($booking)) {
            $sms->sendBoardingPaymentDue($booking, $due, $days);
        }
    }

    private function gotMoneySmsToday(Booking $booking): bool
    {
        return SmsLog::where('booking_id', $booking->id)
            ->whereIn('sms_type', self::OTHER_MONEY_SMS)
            ->where('status', '!=', 'skipped')
            ->where('created_at', '>=', now('Asia/Bangkok')->startOfDay()->utc())
            ->exists();
    }

    private function firstTime(string $key): bool
    {
        return Cache::add("trip-payment-reminder:{$key}", true, now()->addDays(3));
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('SendTripPaymentRemindersJob failed permanently', ['error' => $exception->getMessage()]);
    }
}
