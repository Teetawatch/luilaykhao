<?php

namespace App\Jobs;

use App\Models\Booking;
use App\Models\SmartNotification;
use App\Services\HolidayRushService;
use App\Services\TripFactsService;
use App\Support\PickupWaitPolicy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Sends in-app + push (FCM) pre-departure reminders 7 and 1 days before the
 * trip, deep-linking to the booking detail (which carries the checklist).
 * SMS reminders are handled separately by SendBookingRemindersJob.
 *
 * ข้อความ 1 วันก่อนเดินทางพก "คำตอบ" ไปด้วย (จุดรับ + เวลา + ทะเบียนรถ + เบอร์
 * คนขับ เท่าที่รู้แล้ว) เพราะคำถามที่ลูกค้าถามซ้ำที่สุดคือเรื่องพวกนี้ — อ่านจบ
 * ใน notification ได้เลยโดยไม่ต้องเปิดแอปหรือทักมาถาม
 */
class SendTripReminderNotificationsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    private const REMIND_DAYS_BEFORE = [7, 1];

    public function handle(): void
    {
        $sent = 0;

        foreach (self::REMIND_DAYS_BEFORE as $daysBefore) {
            $bookings = Booking::where('status', 'confirmed')
                ->whereNotNull('user_id')
                ->whereHas('schedule', function ($query) use ($daysBefore) {
                    // นับวันจากเวลาออกเดินทางจริง (departs_at) ไม่ใช่วันทริป
                    // เพื่อให้รอบที่รถออกคืนก่อนวันทริปได้แจ้งเตือนถูกวัน
                    //
                    // ต้องเป็น now('Asia/Bangkok') ไม่ใช่ now() — แอปตั้งโซนเป็น UTC
                    // ช่วง 00:00-07:00 เวลาไทย UTC ยังเป็นเมื่อวาน "พรุ่งนี้" ที่คำนวณ
                    // จาก now() จึงกลายเป็น "วันนี้" และข้อความ "พรุ่งนี้ออกเดินทางแล้ว!"
                    // จะไปหาคนที่รถออกเช้านี้แทน
                    $query->departingOn(now('Asia/Bangkok')->addDays($daysBefore))
                        ->where('status', '!=', 'cancelled')
                        // รอบที่ยังไม่ครบขั้นต่ำไม่บอกว่า "ใกล้ถึงแล้ว" — ดู TripSchedule::holdsTravelMessages
                        ->travelMessagesAllowed();
                })
                ->with(['schedule.trip', 'schedule.vehicle', 'schedule.pickupPoints', 'pickupPoint'])
                ->get();

            foreach ($bookings as $booking) {
                if ($this->alreadySent($booking, $daysBefore)) {
                    continue;
                }

                $tripTitle = $booking->schedule?->trip?->title ?? 'ทริปของคุณ';

                $title = $daysBefore === 1
                    ? 'พรุ่งนี้ออกเดินทางแล้ว! 🎒'
                    : "อีก {$daysBefore} วันจะถึงวันเดินทาง";

                $departsAt = $booking->schedule?->departs_at;
                $timeNote = $departsAt ? ' เวลา '.$departsAt->format('H:i').' น.' : '';

                if ($daysBefore === 1) {
                    $facts = app(TripFactsService::class)->reminderLine($booking);
                    $body = "{$tripTitle} ออกเดินทางพรุ่งนี้{$timeNote}";
                    $body .= $facts !== '' ? " · {$facts}" : '';
                    $body .= ' อย่าลืมเช็กรายการสิ่งที่ต้องเตรียมให้พร้อม';
                    // กติการถรอได้ไม่เกิน N นาที — ย้ำคืนก่อนเดินทาง (รอบที่มีรถมารับเท่านั้น)
                    if (! $booking->is_join_trip && PickupWaitPolicy::appliesTo($booking->schedule)) {
                        $body .= ' · '.PickupWaitPolicy::reminderText();
                    }

                    // ตรงช่วงหยุดยาว รถไปถึงจุดรับช้ากว่านัดทุกครั้ง — บอกไว้ตั้งแต่คืนก่อน
                    // ลูกค้าจะได้ไม่รู้สึกว่าโดนเบี้ยวนัดตอนยืนรอ
                    $rushes = app(HolidayRushService::class);
                    if ($rush = $rushes->forSchedule($booking->schedule)) {
                        $body .= ' · '.$rushes->noteFor($rush).' ระหว่างรอดูตำแหน่งรถสดได้ในวันเดินทาง';
                    }
                } else {
                    $body = "{$tripTitle} ใกล้ถึงแล้ว เริ่มเตรียมของตามเช็กลิสต์ได้เลย";
                }

                SmartNotification::send(
                    $booking->user_id,
                    'trip_reminder',
                    $title,
                    $body,
                    [
                        'booking_ref' => $booking->booking_ref,
                        'trip_id' => $booking->schedule?->trip_id,
                        'schedule_id' => $booking->schedule_id,
                        'days_before' => $daysBefore,
                        'holiday_rush' => $daysBefore === 1 && app(HolidayRushService::class)->forSchedule($booking->schedule) !== null,
                        'route' => 'booking',
                    ],
                );

                $sent++;
            }
        }

        Log::info('SendTripReminderNotificationsJob completed', ['sent' => $sent]);
    }

    /**
     * Guard against double-sending if the daily job runs more than once.
     */
    private function alreadySent(Booking $booking, int $daysBefore): bool
    {
        return SmartNotification::where('user_id', $booking->user_id)
            ->where('type', 'trip_reminder')
            ->where('data->booking_ref', $booking->booking_ref)
            ->where('data->days_before', $daysBefore)
            // ใบที่ย้ายรอบมา (เลื่อนวัน/เลื่อนเพราะเหตุสุดวิสัย) ต้องได้เตือนของรอบใหม่
            // ด้วย ไม่ใช่ถูกกันไว้เพราะเคยเตือนรอบเดิมไปแล้ว
            ->when($booking->roundChangedAt(), fn ($q, $since) => $q->where('created_at', '>=', $since))
            ->exists();
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('SendTripReminderNotificationsJob failed permanently', [
            'error' => $exception->getMessage(),
        ]);
    }
}
