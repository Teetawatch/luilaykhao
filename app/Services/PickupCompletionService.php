<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\SchedulePickupPoint;
use App\Models\SmartNotification;
use App\Models\TripSchedule;

/**
 * จบงานที่จุดรับหนึ่งจุด แล้วบอกจุดถัดไปว่ารถกำลังไป
 *
 * ทางเดียวของทั้งสามทางที่ทำให้จุดจบ: เช็คอินคนสุดท้าย, สตาฟกด "รับครบแล้ว" ที่จุด
 * และกด "ออกจากจุดนี้" (PickupWaitService::depart)
 */
class PickupCompletionService
{
    public function __construct(private PickupArrivalService $arrivals) {}

    /**
     * ปิดจุดรับ (idempotent) — แจ้งจุดถัดไปเฉพาะตอนที่เพิ่งปิด
     *
     * @return array{next: ?array{id: int, label: string}, notified: int}
     */
    public function complete(TripSchedule $schedule, SchedulePickupPoint $point): array
    {
        $justCompleted = ! $point->completed_at;
        if ($justCompleted) {
            $point->update(['completed_at' => now()]);
        }

        $next = $this->nextStop($schedule);

        return [
            'next' => $next ? ['id' => $next->id, 'label' => $this->nextLabel($next)] : null,
            'notified' => $justCompleted ? $this->announceNext($schedule, $next) : 0,
        ];
    }

    /**
     * จุดที่รถจะไปต่อ — จุดแรกตามเส้นทางที่ยังมีคนรอ ไม่มีใครรอที่ไหนแล้วจึงใช้จุดแรก
     * ที่ยังไม่ปิด (จุดที่ไม่มีคนจองไม่ควรบังจุดที่มีคนยืนรออยู่จริง)
     */
    public function nextStop(TripSchedule $schedule): ?SchedulePickupPoint
    {
        $open = $schedule->pickupPoints
            ->whereNull('completed_at')
            ->whereNull('departed_at')
            ->sortBy('sort_order');

        if ($open->isEmpty()) {
            return null;
        }

        $waiting = $this->arrivals->waitingCounts($schedule);

        return $open->first(fn (SchedulePickupPoint $p) => ($waiting[(int) $p->id] ?? 0) > 0) ?? $open->first();
    }

    /** @return int จำนวนใบจองที่ได้รับแจ้งว่ารถกำลังไป */
    public function announceNext(TripSchedule $schedule, ?SchedulePickupPoint $next): int
    {
        // รถจอดรออยู่ที่จุดนั้นแล้ว — ไม่ต้องบอกว่ากำลังไป
        if (! $next || $this->arrivals->freshArrivalOf($next, (int) $schedule->id)) {
            return 0;
        }

        $nextLabel = $this->nextLabel($next);
        $notified = 0;
        $tripTitle = $schedule->trip?->title ?? 'ทริปของคุณ';
        $bookings = Booking::where('schedule_id', $schedule->id)
            ->where('status', 'confirmed')
            ->whereNotNull('user_id')
            ->where('pickup_point_id', $next->id)
            ->get(['id', 'booking_ref', 'user_id', 'pickup_status', 'pickup_status_at']);

        foreach ($bookings as $booking) {
            $body = "รถทริป \"{$tripTitle}\" กำลังมุ่งหน้าไปยังจุดรับ \"{$nextLabel}\" กรุณาเตรียมตัวให้พร้อม";
            $data = ['booking_ref' => $booking->booking_ref, 'schedule_id' => $schedule->id];

            // ยังไม่ได้บอกทีมงานว่าอยู่ไหน — ชวนกดในแชท (แถบรออยู่เหนือช่องพิมพ์)
            // แตะแล้วแอปพาเข้าห้องแชทแทนใบจอง ไม่ยิง push เพิ่มเพื่อถามแยก
            if ($booking->freshPickupStatus() === null) {
                $body .= ' · กดบอกทีมงานในแชทได้ว่าคุณอยู่ไหน';
                $data['ask_status'] = '1';
            }

            SmartNotification::send(
                $booking->user_id,
                'pickup_approaching',
                'รถกำลังมารับคุณ 🚐',
                $body,
                $data,
            );
            $notified++;
        }

        return $notified;
    }

    private function nextLabel(SchedulePickupPoint $next): string
    {
        return $next->pickup_location ?: $next->region_label ?: 'จุดรับถัดไป';
    }
}
