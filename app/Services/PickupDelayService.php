<?php

namespace App\Services;

use App\Models\SchedulePickupPoint;
use App\Models\SmartNotification;
use App\Models\TripSchedule;
use App\Services\Maps\VehicleEtaService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * "รถจะถึงช้ากว่านัด" — เทียบเวลาที่รถจะถึงจุดรับ (ETA ร่วมจาก Google) กับเวลานัดของจุดนั้น
 *
 * เดิมลูกค้าได้ push ครั้งแรกตอนรถเหลืออีก 20 นาที วันหยุดยาวรถช้ากว่านัด 30–40 นาที
 * ลูกค้าจึงไปยืนรอตรงเวลานัดโดยไม่รู้เลยว่ารถจะมาช้า ตัวนี้บอกตั้งแต่รู้ — ลูกค้าออกจาก
 * บ้านช้าลงได้ แทนที่จะไปยืนรอข้างถนน
 *
 * - ใช้เฉพาะ ETA จาก Google ที่สด (VehicleEtaService::arrivalFor) ไม่เรียก Google เพิ่มสักครั้ง
 * - นับเฉพาะจุดที่ตั้งเวลานัด (pickup_time) และรถยังไม่ถึง
 * - push ต่อจุด: ครั้งแรกเมื่อช้าตั้งแต่ `maps.eta.late_minutes` (10) ครั้งต่อไปเมื่อช้าเพิ่มอีก
 *   `late_renotify_step` (10) ไม่เกิน `late_max_notices` (3) ครั้งต่อวัน และไม่ยิงเมื่อรถเหลือไม่ถึง
 *   20 นาที — ตรงนั้น push "รถใกล้ถึง" บอกเลขนาทีอยู่แล้ว
 * - ตัวเลขที่บอกลูกค้าปัดขึ้นทีละ 5 นาที ("ราว 06:25 น.") ไม่ใช่ 06:23 ที่ขยับทุกนาที
 */
class PickupDelayService
{
    public const TIMEZONE = 'Asia/Bangkok';

    /** รถเหลือไม่ถึงนี้ (นาที) — push "รถใกล้ถึง" รับช่วงต่อ (NotifyPickupEtaCommand) */
    public const HANDOFF_MINUTES = 20;

    /** ไกลจากเวลานัดเกินนี้ (ชั่วโมง) ยังไม่เตือน — ETA ล่วงหน้านานขนาดนั้นยังแกว่ง */
    public const NOTIFY_WITHIN_HOURS = 3;

    public function __construct(
        private VehicleEtaService $eta,
        private PickupArrivalService $pickups,
        private HolidayRushService $rush,
    ) {}

    /**
     * รถจะถึงจุดนี้ช้ากว่านัดกี่นาที — null = ไม่ช้า (หรือไม่รู้: ไม่มีเวลานัด/ไม่มี ETA สด/รถถึงแล้ว)
     *
     * @return array{late_minutes: int, expected_at: Carbon, pickup_at: Carbon, expected_label: string, pickup_label: string}|null
     */
    public function delayFor(TripSchedule $schedule, ?SchedulePickupPoint $point): ?array
    {
        if (! $point || $point->completed_at !== null || $point->arrived_at !== null) {
            return null;
        }

        // เวลาไทยในชนิด UTC (ดู SchedulePickupPoint::pickupAt) — แปลงเป็นเวลาจริงก่อนเทียบ
        $pickupWall = $point->pickupAt($schedule);
        $arriveAt = $this->eta->arrivalFor((int) $schedule->id, (int) $point->id);
        if (! $pickupWall || ! $arriveAt) {
            return null;
        }

        $pickupAt = Carbon::parse($pickupWall->format('Y-m-d H:i:s'), self::TIMEZONE)->utc();

        // ปัดเวลาถึงขึ้นเป็นช่วง 5 นาที — คำว่า "ราว" ต้องไม่ขยับทุกนาที และนาทีที่ช้าต้อง
        // ตรงกับเวลาถึงที่พิมพ์ให้เห็น
        // (เวลาไทยห่าง UTC เป็นชั่วโมงเต็ม ขอบ 5 นาทีจึงตรงกันทั้งสองโซน)
        $expected = Carbon::createFromTimestampUTC((int) (ceil($arriveAt->getTimestamp() / 300) * 300));

        $late = (int) round($pickupAt->diffInSeconds($expected, false) / 60);
        if ($late < self::thresholdMinutes()) {
            return null;
        }

        return [
            'late_minutes' => $late,
            'expected_at' => $expected,
            'pickup_at' => $pickupAt,
            'expected_label' => $expected->copy()->setTimezone(self::TIMEZONE)->format('H:i'),
            'pickup_label' => $pickupWall->format('H:i'),
        ];
    }

    /** "ช้ากว่านัดราว 25 นาที" — ต่อท้ายบรรทัดบนการ์ดวันเดินทาง / push รถใกล้ถึง */
    public static function shortNote(array $delay): string
    {
        return __('ช้ากว่านัดราว :minutes นาที', ['minutes' => $delay['late_minutes']]);
    }

    /**
     * ส่ง push "รถจะถึงช้ากว่านัด" ของรอบนี้ — วิ่งจาก eta:notify-pickups ทุกไม่กี่นาที
     *
     * @return int จำนวนคนที่ได้รับแจ้ง
     */
    public function notifySchedule(TripSchedule $schedule): int
    {
        if ($schedule->isFlight() || in_array($schedule->status, ['cancelled', 'completed'], true)) {
            return 0;
        }

        $schedule->loadMissing(['trip', 'pickupPoints']);
        $sent = 0;

        foreach ($schedule->pickupPoints as $point) {
            try {
                $sent += $this->notifyPoint($schedule, $point);
            } catch (\Throwable $e) {
                Log::warning('Pickup delay notice failed', [
                    'schedule_id' => $schedule->id,
                    'pickup_point_id' => $point->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $sent;
    }

    private function notifyPoint(TripSchedule $schedule, SchedulePickupPoint $point): int
    {
        $delay = $this->delayFor($schedule, $point);
        if (! $delay) {
            return 0;
        }

        $minutesAway = now()->diffInMinutes($delay['expected_at'], false);
        if ($minutesAway <= self::HANDOFF_MINUTES) {
            return 0;
        }
        if (now()->diffInMinutes($delay['pickup_at'], false) > self::NOTIFY_WITHIN_HOURS * 60) {
            return 0;
        }

        $key = "pickup_late_notice:{$schedule->id}:{$point->id}:".$delay['pickup_at']->toDateString();
        $previous = Cache::get($key);
        $count = (int) ($previous['count'] ?? 0);
        $last = isset($previous['late']) ? (int) $previous['late'] : null;

        if ($count >= max(1, (int) config('maps.eta.late_max_notices', 3))) {
            return 0;
        }
        if ($last !== null && $delay['late_minutes'] < $last + max(5, (int) config('maps.eta.late_renotify_step', 10))) {
            return 0;
        }

        $bookings = $this->pickups->bookingsWaitingAt($schedule, $point);
        if ($bookings->isEmpty()) {
            return 0;
        }

        // จองไว้ก่อนส่ง — สองเครื่องที่รันคำสั่งชนกันจะไม่ยิงซ้ำ
        Cache::put($key, ['late' => $delay['late_minutes'], 'count' => $count + 1], now()->addHours(30));

        [$title, $body] = $this->copy($schedule, $point, $delay, $count > 0);
        $notified = [];

        foreach ($bookings as $booking) {
            foreach ($this->pickups->recipientsOf($booking) as $userId) {
                if (isset($notified[$userId])) {
                    continue;
                }
                $notified[$userId] = true;

                SmartNotification::send(
                    $userId,
                    'pickup_running_late',
                    $title,
                    $body,
                    [
                        'booking_ref' => $booking->booking_ref,
                        'schedule_id' => $schedule->id,
                        'pickup_point_id' => $point->id,
                        'late_minutes' => $delay['late_minutes'],
                        'expected_at' => $delay['expected_at']->toIso8601String(),
                        'route' => 'booking',
                    ],
                );
            }
        }

        return count($notified);
    }

    /** @return array{0: string, 1: string} */
    private function copy(TripSchedule $schedule, SchedulePickupPoint $point, array $delay, bool $update): array
    {
        $late = $delay['late_minutes'];
        $title = $update
            ? "อัปเดต: รถจะถึงช้ากว่านัดราว {$late} นาที 🚐"
            : "รถจะถึงช้ากว่านัดราว {$late} นาที 🚐";

        $trip = $schedule->trip?->title ?? 'ทริปของคุณ';
        $place = trim((string) $point->pickup_location) !== ''
            ? 'จุดรับ '.trim((string) $point->pickup_location)
            : 'จุดรับของคุณ';

        $reason = $this->rush->forSchedule($schedule) ? 'ช่วงวันหยุดยาวรถติดหนัก ' : '';

        $body = "{$reason}รถของทริป \"{$trip}\" คาดว่าจะถึง{$place} ราว {$delay['expected_label']} น. "
            ."(นัดไว้ {$delay['pickup_label']} น.) ไม่ต้องรีบไปยืนรอที่จุดรับ ถ้าช้ากว่านี้อีกเราจะแจ้งอีกครั้ง";

        return [$title, $body];
    }

    public static function thresholdMinutes(): int
    {
        return max(5, (int) config('maps.eta.late_minutes', 10));
    }
}
