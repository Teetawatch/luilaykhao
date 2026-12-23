<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\TripSchedule;
use App\Services\PickupArrivalStatsService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "รถมารับช้าช่วงหยุดยาว" ฝั่งแอดมิน — เตือนตอนเปิด/แก้รอบที่ตกช่วงหยุดยาว (สถิติจริงของ
 * ทริปนี้) และเลื่อนเวลานัดทุกจุดของรอบในคลิกเดียว ดู PickupArrivalStatsService
 */
class AdminPickupRushController extends Controller
{
    use ApiResponse;

    public function __construct(private PickupArrivalStatsService $stats) {}

    /** GET admin/pickup-rush?trip_id=&date= — ใช้ได้ก่อนสร้างรอบ */
    public function show(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'trip_id' => ['required', 'integer', 'exists:trips,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return $this->success($this->stats->summary((int) $validated['trip_id'], $validated['date'] ?? null));
    }

    /** POST admin/schedules/{id}/pickup-points/shift {minutes, with_departure} */
    public function shift(Request $request, int $scheduleId): JsonResponse
    {
        $validated = $request->validate([
            'minutes' => ['required', 'integer', 'between:-180,180', 'not_in:0'],
            'with_departure' => ['sometimes', 'boolean'],
        ]);

        $schedule = TripSchedule::with('pickupPoints')->findOrFail($scheduleId);

        if ($schedule->hasDeparted()) {
            return $this->error('รอบนี้ออกเดินทางไปแล้ว เลื่อนเวลานัดไม่ได้', 422);
        }

        $result = $this->stats->shift($schedule, (int) $validated['minutes'], (bool) ($validated['with_departure'] ?? true));

        if ($result['points'] === 0) {
            return $this->error('รอบนี้ยังไม่ได้ตั้งเวลานัดที่จุดไหนเลย', 422);
        }

        $bookings = Booking::where('schedule_id', $schedule->id)
            ->whereIn('status', ['pending', 'confirmed'])
            ->count();

        $minutes = (int) $validated['minutes'];
        $label = $minutes < 0 ? 'เร็วขึ้น '.abs($minutes).' นาที' : 'ช้าลง '.$minutes.' นาที';

        return $this->success([
            'points' => $result['points'],
            'departs_at' => $result['departs_at'],
            'bookings' => $bookings,
        ], "เลื่อนเวลานัด {$result['points']} จุด{$label}แล้ว");
    }
}
