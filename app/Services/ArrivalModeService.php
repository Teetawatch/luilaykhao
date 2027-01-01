<?php

namespace App\Services;

use App\Models\TripSchedule;
use App\Models\User;
use App\Support\FlightPlan;
use Carbon\Carbon;

/**
 * "โหมดถึงแล้ว" — สิ่งที่ลูกค้าต้องใช้ทันทีที่อยู่ประเทศปลายทาง
 *
 * ส่งไปกับหน้าเอกสารและเที่ยวบินล่วงหน้าตั้งแต่อยู่ไทย เพราะตอนลงเครื่องลูกค้ามักยัง
 * ไม่มีเน็ต แอปจึงตัดสินเองจาก starts_at/ends_at ว่าถึงเวลาเปลี่ยนหน้าแรกหรือยัง
 */
class ArrivalModeService
{
    /** ไปทางรถไม่มีเวลาถึงที่แน่นอน — ให้พ้นช่วงขึ้นรถและข้ามด่านก่อน */
    private const ROAD_HOURS_AFTER_DEPARTURE = 3;

    public function __construct(private WeatherService $weather, private CurrencyService $currency) {}

    /** @return array<string, mixed>|null */
    public function payload(TripSchedule $schedule): ?array
    {
        $trip = $schedule->trip;
        if (! $trip?->isInternational()) {
            return null;
        }

        [$starts, $ends] = $this->window($schedule);

        return [
            'starts_at' => $starts?->toIso8601String(),
            'ends_at' => $ends?->toIso8601String(),
            'by_air' => $schedule->isFlight(),
            'timezone' => $trip->destinationTimezone(),
            'offset_minutes' => $trip->destinationOffsetMinutes(),
            'meeting' => $this->meeting($schedule),
            'staff' => $schedule->activeStaff->map(fn (User $staff) => [
                'id' => $staff->id,
                'name' => $staff->nickname ?: $staff->name,
                'phone' => $staff->phone,
                'avatar_url' => $staff->avatar_url,
                'is_lead' => (bool) $staff->pivot->is_lead,
            ])->sortByDesc('is_lead')->values()->all(),
            'currency' => $this->currency->forTrip($trip->country_code),
            'weather' => $this->weather->daysOf($schedule, $trip),
        ];
    }

    /**
     * ช่วงที่อยู่ประเทศปลายทาง
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function window(TripSchedule $schedule): array
    {
        $legs = $schedule->isFlight() ? $schedule->flightLegs() : ['outbound' => [], 'return' => []];

        return [$this->arrives($schedule, $legs['outbound']), $this->leaves($schedule, $legs['return'])];
    }

    /** @param  list<array<string, mixed>>  $legs */
    private function arrives(TripSchedule $schedule, array $legs): ?Carbon
    {
        // เที่ยวบินขาไปถูกยกเลิก = ยังไม่ได้ไปไหน
        if (collect($legs)->contains(fn (array $leg) => ($leg['status']['state'] ?? null) === 'cancelled')) {
            return null;
        }

        $last = $legs === [] ? null : end($legs);
        $arrives = $this->thai($last['arrive_at_thai'] ?? null);

        // ทีมงานกดว่าลงแล้วก่อนเวลาในแผน
        if (($last['status']['state'] ?? null) === 'landed') {
            $landed = filled($last['status']['updated_at'] ?? null) ? Carbon::parse($last['status']['updated_at']) : now();

            return $arrives ? $arrives->min($landed) : $landed;
        }

        if ($arrives) {
            return $arrives;
        }

        $firstDay = $this->thai($schedule->departure_date?->format('Y-m-d 00:00:00'));
        $leaves = $this->thai($schedule->departs_at?->format('Y-m-d H:i:s'))?->addHours(self::ROAD_HOURS_AFTER_DEPARTURE);

        return collect([$firstDay, $leaves])->filter()->max();
    }

    /** @param  list<array<string, mixed>>  $legs */
    private function leaves(TripSchedule $schedule, array $legs): ?Carbon
    {
        $back = $schedule->return_date ?? $schedule->departure_date;

        return $this->thai($legs[0]['depart_at_thai'] ?? null)
            ?? $this->thai($back?->format('Y-m-d 23:59:59'));
    }

    private function thai(?string $wallClock): ?Carbon
    {
        return $wallClock === null ? null : Carbon::parse($wallClock, FlightPlan::HOME_TIMEZONE);
    }

    /** @return array{point: string, map_url: ?string, note: ?string}|null */
    private function meeting(TripSchedule $schedule): ?array
    {
        $meeting = $schedule->travel_info['arrival_meeting'] ?? null;

        return filled($meeting['point'] ?? null) ? [
            'point' => $meeting['point'],
            'map_url' => $meeting['map_url'] ?? null,
            'note' => $meeting['note'] ?? null,
        ] : null;
    }
}
