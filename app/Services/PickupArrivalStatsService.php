<?php

namespace App\Services;

use App\Models\SchedulePickupPoint;
use App\Models\TripSchedule;
use App\Models\VehicleLocation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * สถิติ "รถถึงจุดรับจริงกี่โมง เทียบเวลานัด" — แยกวันปกติกับช่วงหยุดยาว
 *
 * ทุกช่วงหยุดยาวรถถึงจุดรับช้ากว่านัด เพราะเวลานัดตั้งตามถนนวันปกติ ตัวนี้เก็บตัวเลขจริง
 * หลังรอบจบ (คืนละครั้ง) แล้วตอนแอดมินเปิดรอบวันหยุดยาว หน้า /admin/schedules เตือนว่า
 * ทริปนี้ช่วงหยุดยาวช้าเฉลี่ยกี่นาที และเสนอให้เลื่อนเวลานัดทุกจุดเร็วขึ้นในคลิกเดียว
 *
 * เวลาถึงจริง: สตาฟกด "รถถึงแล้ว" (arrived_at) ก่อน — ไม่ได้กดใช้ GPS จุดแรกของรถคันนี้
 * ที่เข้าใกล้จุดรับไม่เกิน GPS_RADIUS_METERS ในช่วงรอบเวลานัด ไม่มีทั้งสองอย่าง = ไม่นับ
 *
 * เวลานัด (pickupAt) เป็นนาฬิกาไทยในกรอบ UTC เหมือน departs_at — แปลงเป็นเวลาจริงก่อน
 * เทียบกับ arrived_at / vehicle_locations.recorded_at ซึ่งเป็นเวลาจริง
 */
class PickupArrivalStatsService
{
    public const TIMEZONE = 'Asia/Bangkok';

    /** GPS เข้าใกล้จุดรับเท่านี้ = ถึงแล้ว */
    public const GPS_RADIUS_METERS = 200;

    /** หา GPS ตั้งแต่ก่อนนัดเท่านี้ (รถมาก่อนนัด) */
    public const WINDOW_BEFORE_MINUTES = 90;

    /** ถึงหลังนัดเท่านี้ (รถช้ามาก) */
    public const WINDOW_AFTER_MINUTES = 180;

    /** คืนหนึ่งย้อนบันทึกรอบที่จบไปภายในกี่วัน (เผื่อคืนที่ cron ไม่ได้รัน) */
    public const LOOKBACK_DAYS = 7;

    /** ใช้ข้อมูลย้อนหลังกี่วันในการสรุป */
    public const HISTORY_DAYS = 400;

    /** ช่วงหยุดยาวต้องมีอย่างน้อยกี่รอบถึงจะเชื่อตัวเลขของทริปนี้ ไม่งั้นใช้ทุกทริปรวมกัน */
    public const MIN_ROUNDS = 2;

    /** เสนอให้เลื่อนเวลานัดเมื่อช่วงหยุดยาวช้ากว่าวันปกติตั้งแต่เท่านี้ */
    public const SUGGEST_FROM_MINUTES = 10;

    public const MAX_SHIFT_MINUTES = 60;

    public function __construct(private HolidayRushService $rush) {}

    /**
     * บันทึกทุกรอบที่วันเดินทางผ่านไปแล้วภายใน LOOKBACK_DAYS — คืนจำนวนจุดที่บันทึก
     */
    public function recordEnded(): int
    {
        $today = now(self::TIMEZONE)->toDateString();
        $from = now(self::TIMEZONE)->subDays(self::LOOKBACK_DAYS)->toDateString();
        $recorded = 0;

        TripSchedule::query()
            ->where('status', '!=', 'cancelled')
            ->whereDate('departure_date', '>=', $from)
            ->whereDate('departure_date', '<', $today)
            ->whereHas('pickupPoints', fn ($q) => $q->whereNull('arrival_recorded_at'))
            ->with(['pickupPoints', 'trip'])
            ->orderBy('id')
            ->chunk(50, function ($schedules) use (&$recorded) {
                foreach ($schedules as $schedule) {
                    $recorded += $this->record($schedule);
                }
            });

        return $recorded;
    }

    /** บันทึกทุกจุดของรอบนี้ (ทำซ้ำได้ — เขียนทับผลเดิม) คืนจำนวนจุดที่บันทึก */
    public function record(TripSchedule $schedule): int
    {
        if ($schedule->status === 'cancelled' || $schedule->isFlight()) {
            return 0;
        }

        $rush = $this->rush->forSchedule($schedule) !== null;
        $count = 0;

        foreach ($schedule->pickupPoints as $point) {
            $planned = $this->plannedInstant($point, $schedule);
            if (! $planned) {
                continue;
            }

            [$actual, $source] = $this->actualArrival($point, $schedule, $planned);

            $point->forceFill([
                'actual_arrived_at' => $actual,
                'arrival_source' => $source,
                'late_minutes' => $actual ? $this->clampLate((int) round(($actual->getTimestamp() - $planned->getTimestamp()) / 60)) : null,
                'holiday_rush' => $rush,
                'arrival_recorded_at' => now(),
            ])->saveQuietly();

            $count++;
        }

        return $count;
    }

    /**
     * สรุปของทริปนี้ — ใช้ตอนเปิด/แก้รอบ ($date = วันเดินทางที่กำลังจะเปิด)
     *
     * @return array<string, mixed>
     */
    public function summary(int $tripId, ?string $date = null): array
    {
        $period = $date ? $this->rush->forDate($date) : null;

        $tripRows = $this->rows($tripId);
        $normal = $this->stats($tripRows->where('holiday_rush', false));
        $holiday = $this->stats($tripRows->where('holiday_rush', true));
        $source = 'trip';

        // ทริปนี้ยังมีข้อมูลช่วงหยุดยาวไม่พอ — ใช้ทุกทริปรวมกันเป็นตัวเทียบ
        if ($holiday['rounds'] < self::MIN_ROUNDS || $normal['rounds'] < self::MIN_ROUNDS) {
            $all = $this->rows(null);
            $allHoliday = $this->stats($all->where('holiday_rush', true));
            $allNormal = $this->stats($all->where('holiday_rush', false));

            if ($allHoliday['rounds'] >= self::MIN_ROUNDS && $allNormal['rounds'] >= self::MIN_ROUNDS) {
                $normal = $allNormal;
                $holiday = $allHoliday;
                $source = 'all_trips';
            }
        }

        $enough = $holiday['rounds'] >= self::MIN_ROUNDS && $normal['rounds'] >= self::MIN_ROUNDS;
        $extra = $enough ? $holiday['avg_late'] - max(0, $normal['avg_late']) : null;
        $suggest = $extra !== null && $extra >= self::SUGGEST_FROM_MINUTES
            ? min(self::MAX_SHIFT_MINUTES, (int) (ceil($extra / 5) * 5))
            : null;

        return [
            'date' => $date,
            'rush' => $period,
            'source' => $source,
            'enough_data' => $enough,
            'normal' => $normal,
            'holiday' => $holiday,
            'extra_late_minutes' => $extra !== null ? (int) round($extra) : null,
            'suggest_shift_minutes' => $suggest,
            'points' => $source === 'trip' ? $this->perPoint($tripRows->where('holiday_rush', true)) : [],
        ];
    }

    /**
     * เลื่อนเวลานัดทุกจุดของรอบ (+ เวลารถออก) ไป $minutes นาที (ติดลบ = เร็วขึ้น)
     *
     * @return array{points: int, departs_at: ?string}
     */
    public function shift(TripSchedule $schedule, int $minutes, bool $withDeparture = true): array
    {
        $points = 0;

        foreach ($schedule->pickupPoints as $point) {
            $parts = $point->pickupTimeParts();
            if (! $parts) {
                continue;
            }

            $total = (($parts[0] * 60 + $parts[1] + $minutes) % 1440 + 1440) % 1440;
            $point->update(['pickup_time' => sprintf('%02d:%02d', intdiv($total, 60), $total % 60)]);
            $points++;
        }

        $departsAt = null;
        if ($withDeparture && $schedule->departs_at) {
            $schedule->departs_at = $schedule->departs_at->copy()->addMinutes($minutes);
            $schedule->save();
            $departsAt = $schedule->departs_at->format('Y-m-d H:i:s');
        }

        return ['points' => $points, 'departs_at' => $departsAt];
    }

    /** เวลานัดจริง (UTC) — null เมื่อจุดไม่ได้ตั้งเวลา */
    private function plannedInstant(SchedulePickupPoint $point, TripSchedule $schedule): ?CarbonImmutable
    {
        $wall = $point->pickupAt($schedule);

        return $wall ? CarbonImmutable::parse($wall->format('Y-m-d H:i:s'), self::TIMEZONE)->utc() : null;
    }

    /** @return array{0: ?Carbon, 1: ?string} */
    private function actualArrival(SchedulePickupPoint $point, TripSchedule $schedule, CarbonImmutable $planned): array
    {
        $from = $planned->subMinutes(self::WINDOW_BEFORE_MINUTES);
        $until = $planned->addMinutes(self::WINDOW_AFTER_MINUTES);

        if ($point->arrived_at && $point->arrived_at->between($from, $until)) {
            return [Carbon::parse($point->arrived_at), 'staff'];
        }

        if (! $schedule->vehicle_id || $point->latitude === null || $point->longitude === null) {
            return [null, null];
        }

        // กรองด้วยกรอบสี่เหลี่ยมใน SQL ก่อน แล้ววัดระยะจริงทีละจุด
        $latPad = self::GPS_RADIUS_METERS / 111_000;
        $lngPad = $latPad / max(0.2, cos(deg2rad($point->latitude)));

        $fixes = VehicleLocation::query()
            ->where('vehicle_id', $schedule->vehicle_id)
            ->whereBetween('recorded_at', [$from, $until])
            ->whereBetween('latitude', [$point->latitude - $latPad, $point->latitude + $latPad])
            ->whereBetween('longitude', [$point->longitude - $lngPad, $point->longitude + $lngPad])
            ->orderBy('recorded_at')
            ->limit(200)
            ->get(['latitude', 'longitude', 'recorded_at']);

        foreach ($fixes as $fix) {
            $meters = GoogleDistanceService::haversineMeters(
                (float) $point->latitude, (float) $point->longitude,
                (float) $fix->latitude, (float) $fix->longitude,
            );

            if ($meters <= self::GPS_RADIUS_METERS) {
                return [Carbon::parse($fix->recorded_at), 'gps'];
            }
        }

        return [null, null];
    }

    private function clampLate(int $minutes): int
    {
        return max(-self::WINDOW_BEFORE_MINUTES, min(self::WINDOW_AFTER_MINUTES, $minutes));
    }

    /** แถวที่บันทึกแล้วและรู้เวลาถึงจริง — $tripId null = ทุกทริป */
    private function rows(?int $tripId): Collection
    {
        $since = now(self::TIMEZONE)->subDays(self::HISTORY_DAYS)->toDateString();

        return SchedulePickupPoint::query()
            ->join('trip_schedules', 'trip_schedules.id', '=', 'schedule_pickup_points.schedule_id')
            ->whereNotNull('schedule_pickup_points.arrival_recorded_at')
            ->whereNotNull('schedule_pickup_points.late_minutes')
            ->where('trip_schedules.status', '!=', 'cancelled')
            ->whereDate('trip_schedules.departure_date', '>=', $since)
            ->when($tripId, fn ($q) => $q->where('trip_schedules.trip_id', $tripId))
            ->get([
                'schedule_pickup_points.schedule_id',
                'schedule_pickup_points.pickup_location',
                'schedule_pickup_points.late_minutes',
                'schedule_pickup_points.holiday_rush',
            ])
            ->map(fn ($row) => [
                'schedule_id' => (int) $row->schedule_id,
                'pickup_location' => (string) $row->pickup_location,
                'late' => (int) $row->late_minutes,
                'holiday_rush' => (bool) $row->holiday_rush,
            ]);
    }

    /**
     * avg_late นับเฉพาะส่วนที่ช้า (มาก่อนนัด = 0) — รถมาก่อนนัดไม่ได้ชดเชยจุดที่ลูกค้ายืนรอ
     *
     * @return array{rounds: int, points: int, avg_late: float, late_share: int, worst: int}
     */
    private function stats(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return ['rounds' => 0, 'points' => 0, 'avg_late' => 0.0, 'late_share' => 0, 'worst' => 0];
        }

        $lateFrom = (int) config('maps.eta.late_minutes', 10);
        $late = $rows->map(fn ($r) => max(0, $r['late']));

        return [
            'rounds' => $rows->pluck('schedule_id')->unique()->count(),
            'points' => $rows->count(),
            'avg_late' => round($late->avg(), 1),
            'late_share' => (int) round(100 * $late->filter(fn ($m) => $m >= $lateFrom)->count() / $rows->count()),
            'worst' => (int) $late->max(),
        ];
    }

    /** @return list<array{name: string, rounds: int, avg_late: float}> */
    private function perPoint(Collection $rows): array
    {
        return $rows->groupBy('pickup_location')
            ->map(fn (Collection $group, string $name) => [
                'name' => $name,
                'rounds' => $group->pluck('schedule_id')->unique()->count(),
                'avg_late' => round($group->map(fn ($r) => max(0, $r['late']))->avg(), 1),
            ])
            ->sortByDesc('avg_late')
            ->values()
            ->take(8)
            ->all();
    }
}
