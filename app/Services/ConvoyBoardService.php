<?php

namespace App\Services;

use App\Models\ConvoyMessage;
use App\Models\ConvoyStop;
use App\Models\ConvoyStopArrival;
use App\Models\ScheduleItineraryItem;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\VehicleLocation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * กระดานขบวน — ภาพรวมทุกคันในหน้าเดียวสำหรับหัวหน้าทริปและสตาฟทุกคัน
 *
 * - เช็คอินต่อคัน และ "ทุกคันออกแล้ว" (จากประกาศรถออกที่ระบบจับจาก GPS เอง หรือปุ่ม
 *   สถานะ "ออกเดินทางแล้ว" ในห้องสตาฟ)
 * - ระยะห่างคันนำ–คันปิดท้าย จาก GPS ที่ไหลเข้ามาอยู่แล้วเท่านั้น (เส้นตรง ไม่เรียก Google)
 * - ถึงจุดรวมขบวนกี่คันแล้ว — รถเข้ารัศมี convoy.arrive_meters = ถึง (หรือสตาฟกดเอง)
 * - กำหนดการ: หัวหน้าทริปติ๊กครั้งเดียวได้ทุกคัน (จับคู่รายการของแต่ละคันจากวัน+ชื่อ)
 *
 * งาน convoy:watch (ทุกนาที) เรียก [watch] เพื่อบันทึกการถึงจุดรวมและโพสต์
 * "ทุกคันออกแล้ว / ครบทุกคันที่จุดรวม" ลงห้องสตาฟแม้ไม่มีใครเปิดกระดานอยู่
 */
class ConvoyBoardService
{
    public function __construct(
        private ConvoyService $convoys,
        private ConvoyRoomService $room,
        private VehicleLocationService $locations,
        private TripDepartureService $departures,
        private ScheduleItineraryService $itinerary,
    ) {}

    /** @return array<string, mixed> */
    public function board(TripSchedule $schedule, User $viewer): array
    {
        $schedule->loadMissing('trip');
        $vans = $this->convoys->vans($schedule);
        $total = $vans->count();
        $counts = $this->convoys->passengerCounts($vans);
        $points = $this->freshPoints($vans);
        $departed = $this->departedAt($vans);
        $lastStatus = $this->lastStatuses($vans);
        $stops = $this->convoys->stops($schedule);

        $this->recordGpsArrivals($vans, $this->stopsOn($schedule, $stops, Carbon::now('Asia/Bangkok')->toDateString()), $points);
        $arrivals = $this->arrivals($stops);

        $lead = $vans->first();
        $leadPoint = $lead ? ($points[$lead->id] ?? null) : null;

        $vanRows = $vans->values()->map(function (TripSchedule $van, int $index) use ($total, $counts, $points, $departed, $lastStatus, $leadPoint, $viewer, $schedule) {
            $point = $points[$van->id] ?? null;

            return [
                'schedule_id' => $van->id,
                'position' => $index + 1,
                'role' => $this->convoys->roleFor($index + 1, $total),
                'is_mine' => $this->convoys->isCrewOf($van, $viewer),
                'is_current' => (int) $van->id === (int) $schedule->id,
                'license_plate' => $van->vehicle?->license_plate,
                'passengers' => $counts[$van->id]['passengers'] ?? 0,
                'checked_in' => $counts[$van->id]['checked_in'] ?? 0,
                'departed' => isset($departed[$van->id]),
                'departed_at' => isset($departed[$van->id]) ? $departed[$van->id]->toISOString() : null,
                'location' => $point ? [
                    'latitude' => (float) $point->latitude,
                    'longitude' => (float) $point->longitude,
                    'speed' => $point->speed !== null ? (float) $point->speed : null,
                    'recorded_at' => $point->recorded_at?->toISOString(),
                ] : null,
                'km_behind_lead' => ($index > 0 && $point && $leadPoint)
                    ? round($this->metres($leadPoint, $point) / 1000, 1)
                    : null,
                'last_status' => $lastStatus[$van->id] ?? null,
            ];
        });

        $tail = $vans->last();
        $tailPoint = $tail ? ($points[$tail->id] ?? null) : null;
        $spreadKm = ($total >= 2 && $leadPoint && $tailPoint)
            ? round($this->metres($leadPoint, $tailPoint) / 1000, 1)
            : null;
        $warnKm = (float) config('convoy.spread_warn_km', 15);

        $departedCount = $vanRows->where('departed', true)->count();

        return [
            'is_convoy' => $total >= 2,
            'trip_title' => $schedule->trip?->title,
            'departure_date' => $schedule->departure_date?->toDateString(),
            'van_count' => $total,
            'passenger_count' => $vanRows->sum('passengers'),
            'checked_in_count' => $vanRows->sum('checked_in'),
            'departed_count' => $departedCount,
            'all_departed' => $total >= 2 && $departedCount === $total,
            'spread_km' => $spreadKm,
            'spread_warn_km' => $warnKm,
            'spread_warning' => $spreadKm !== null && $spreadKm > $warnKm,
            'gps_vans' => count($points),
            'vans' => $vanRows->all(),
            'stops' => $stops->map(fn (ConvoyStop $stop) => $this->presentStop($stop, $arrivals->get($stop->id, collect()), $vans))->values()->all(),
            'itinerary' => $this->itineraryRows($schedule, $vans),
            'can_edit' => $this->convoys->canEdit($schedule, $viewer, $vans),
            'can_broadcast' => $this->convoys->canEdit($schedule, $viewer, $vans),
            'room_unread' => $this->room->unreadCount($schedule, $viewer, $vans),
        ];
    }

    /**
     * สตาฟกด "ถึงจุดรวมแล้ว" ให้คันตัวเอง (หัวหน้าทริป/ออฟฟิศกดแทนคันไหนก็ได้)
     * [arrived] false = ยกเลิกที่กดผิด
     */
    public function markArrival(TripSchedule $schedule, User $user, ConvoyStop $stop, ?int $vanId, bool $arrived = true): void
    {
        $vans = $this->convoys->vans($schedule);
        $own = $this->convoys->vanFor($vans, $user);
        $targetId = $vanId ?? $own?->id;

        if ($targetId === null || ! $vans->contains('id', $targetId)) {
            throw new \InvalidArgumentException('เลือกคันที่ถึงจุดรวมก่อน');
        }

        if ((int) $targetId !== (int) $own?->id && ! $this->convoys->canEdit($schedule, $user, $vans)) {
            throw new \InvalidArgumentException('กดแทนคันอื่นได้เฉพาะหัวหน้าทริป');
        }

        if (! $arrived) {
            ConvoyStopArrival::where('convoy_stop_id', $stop->id)->where('schedule_id', $targetId)->delete();

            return;
        }

        ConvoyStopArrival::firstOrCreate(
            ['convoy_stop_id' => $stop->id, 'schedule_id' => $targetId],
            ['arrived_at' => now(), 'source' => ConvoyStopArrival::SOURCE_STAFF, 'user_id' => $user->id],
        );

        $this->announceStopComplete($schedule, $stop, $vans);
    }

    /**
     * ติ๊ก "ถึงแล้ว" รายการกำหนดการเดียวกันในทุกคัน — จับคู่ด้วยวัน + ชื่อรายการ
     * (รายการของแต่ละคันถูกคัดลอกจากทริปเดียวกัน แต่เป็นคนละแถว)
     *
     * @return int จำนวนคันที่ติ๊กให้
     */
    public function reachEverywhere(TripSchedule $schedule, User $user, int $itemId, bool $reached): int
    {
        $vans = $this->convoys->vans($schedule);
        $source = ScheduleItineraryItem::whereIn('schedule_id', $vans->pluck('id'))->findOrFail($itemId);
        $key = $this->itemKey($source);

        $items = ScheduleItineraryItem::whereIn('schedule_id', $vans->pluck('id'))->get()
            ->filter(fn (ScheduleItineraryItem $item) => $this->itemKey($item) === $key)
            ->groupBy('schedule_id')
            ->map(fn (Collection $group) => $group->sortBy('id')->first());

        DB::transaction(function () use ($items, $user, $reached) {
            foreach ($items as $item) {
                if (($item->reached_at !== null) !== $reached) {
                    $this->itinerary->setReached($item, $user, $reached);
                }
            }
        });

        return $items->count();
    }

    /**
     * งานทุกนาที: ขบวนที่กำลังเดินทางวันนี้ — บันทึกการถึงจุดรวมจาก GPS และโพสต์
     * "ทุกคันออกแล้ว" ลงห้องสตาฟ (ครั้งเดียวต่อขบวน)
     *
     * @return int จำนวนขบวนที่ตรวจ
     */
    public function watch(): int
    {
        $today = Carbon::now('Asia/Bangkok')->toDateString();

        $rounds = TripSchedule::query()
            ->inProgressOn($today)
            ->where('status', '!=', 'cancelled')
            ->where('is_charter', false)
            ->get(['id', 'trip_id', 'departure_date']);

        $groups = $rounds->groupBy(fn (TripSchedule $s) => $s->trip_id.'|'.$s->departure_date?->toDateString())
            ->filter(fn (Collection $group) => $group->count() >= 2);

        $checked = 0;
        $seen = [];

        foreach ($groups as $group) {
            foreach ($group as $round) {
                if (isset($seen[$round->id])) {
                    continue;
                }

                try {
                    $schedule = TripSchedule::with('trip')->find($round->id);
                    $vans = $this->convoys->vans($schedule);
                    foreach ($vans as $van) {
                        $seen[$van->id] = true;
                    }
                    if ($vans->count() < 2) {
                        continue;
                    }

                    $checked++;
                    $points = $this->freshPoints($vans);
                    $stops = $this->stopsOn($schedule, $this->convoys->stops($schedule), $today);

                    $this->recordGpsArrivals($vans, $stops, $points);

                    $departed = $this->departedAt($vans);
                    if (count($departed) === $vans->count()) {
                        $this->room->postSystem(
                            $vans->first(),
                            'all_departed',
                            "🚐 ทุกคันออกเดินทางแล้ว ({$vans->count()} คัน)",
                        );
                    }
                } catch (\Throwable $e) {
                    Log::warning('ConvoyBoardService::watch failed', ['schedule_id' => $round->id, 'error' => $e->getMessage()]);
                }
            }
        }

        return $checked;
    }

    /**
     * พิกัดสดของแต่ละคัน (ไม่เกิน convoy.fresh_minutes) — Redis ก่อน ตารางเมื่อจำเป็น
     *
     * @return array<int, VehicleLocation>
     */
    private function freshPoints(Collection $vans): array
    {
        $since = now()->subMinutes((int) config('convoy.fresh_minutes', 20));
        $points = [];

        foreach ($vans as $van) {
            if (! $van->vehicle_id) {
                continue;
            }

            $point = $this->locations->latestPoint((int) $van->vehicle_id, $since);
            if ($point && $point->recorded_at && $point->recorded_at->gte($since)) {
                $points[$van->id] = $point;
            }
        }

        return $points;
    }

    /**
     * คันที่ออกแล้วกับเวลา — ประกาศรถออกในห้องแชทของคันนั้น (GPS) หรือปุ่ม "ออกเดินทางแล้ว"
     *
     * @return array<int, Carbon>
     */
    private function departedAt(Collection $vans): array
    {
        $ids = $vans->pluck('id');
        $out = [];

        $announced = \App\Models\ChatMessage::query()
            ->whereIn('schedule_id', $ids)
            ->where('system_key', TripDepartureService::CHAT_KEY)
            ->get(['schedule_id', 'created_at']);
        foreach ($announced as $row) {
            $out[(int) $row->schedule_id] = $row->created_at;
        }

        $pressed = ConvoyMessage::query()
            ->whereIn('schedule_id', $ids)
            ->where('status_code', 'departed')
            ->orderBy('id')
            ->get(['schedule_id', 'created_at']);
        foreach ($pressed as $row) {
            $id = (int) $row->schedule_id;
            if (! isset($out[$id]) || $row->created_at->lt($out[$id])) {
                $out[$id] = $row->created_at;
            }
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function lastStatuses(Collection $vans): array
    {
        $latestIds = ConvoyMessage::query()
            ->whereIn('schedule_id', $vans->pluck('id'))
            ->where('kind', ConvoyMessage::KIND_STATUS)
            ->groupBy('schedule_id')
            ->selectRaw('MAX(id) as id')
            ->pluck('id');

        return ConvoyMessage::whereIn('id', $latestIds)
            ->with('user:id,name,nickname')
            ->get()
            ->mapWithKeys(function (ConvoyMessage $m) {
                $status = ConvoyRoomService::STATUSES[$m->status_code] ?? null;

                return [(int) $m->schedule_id => [
                    'code' => $m->status_code,
                    'label' => $status['label'] ?? $m->status_code,
                    'emoji' => $status['emoji'] ?? null,
                    'urgent' => (bool) ($status['urgent'] ?? false),
                    'by' => $m->user ? ($m->user->nickname ?: $m->user->name) : null,
                    'at' => $m->created_at?->toISOString(),
                ]];
            })
            ->all();
    }

    /** @param array<int, VehicleLocation> $points */
    private function recordGpsArrivals(Collection $vans, Collection $stops, array $points): void
    {
        $radius = (int) config('convoy.arrive_meters', 300);
        $stops = $stops->filter(fn (ConvoyStop $s) => $s->latitude !== null && $s->longitude !== null);

        if ($stops->isEmpty() || $points === []) {
            return;
        }

        $known = ConvoyStopArrival::whereIn('convoy_stop_id', $stops->pluck('id'))
            ->get(['convoy_stop_id', 'schedule_id'])
            ->map(fn ($a) => $a->convoy_stop_id.'|'.$a->schedule_id)
            ->flip();

        foreach ($stops as $stop) {
            $added = false;

            foreach ($points as $vanId => $point) {
                if ($known->has($stop->id.'|'.$vanId)) {
                    continue;
                }

                $distance = $this->metresBetween((float) $stop->latitude, (float) $stop->longitude, (float) $point->latitude, (float) $point->longitude);
                if ($distance <= $radius) {
                    ConvoyStopArrival::firstOrCreate(
                        ['convoy_stop_id' => $stop->id, 'schedule_id' => $vanId],
                        ['arrived_at' => $point->recorded_at ?? now(), 'source' => ConvoyStopArrival::SOURCE_GPS],
                    );
                    $added = true;
                }
            }

            if ($added) {
                $this->announceStopComplete($vans->first(), $stop, $vans);
            }
        }
    }

    /** จุดรวมของวันนี้ (จุดที่ไม่ระบุวัน = วันออก) — GPS ใกล้จุดของวันอื่นไม่นับว่าถึง */
    private function stopsOn(TripSchedule $schedule, Collection $stops, string $date): Collection
    {
        return $stops->filter(fn (ConvoyStop $stop) => ($stop->stop_date?->toDateString() ?? $schedule->departure_date?->toDateString()) === $date);
    }

    /** ครบทุกคันที่จุดรวมนี้แล้ว — โพสต์ลงห้องสตาฟครั้งเดียว */
    private function announceStopComplete(TripSchedule $schedule, ConvoyStop $stop, Collection $vans): void
    {
        $arrivedVans = ConvoyStopArrival::where('convoy_stop_id', $stop->id)
            ->whereIn('schedule_id', $vans->pluck('id'))
            ->distinct()
            ->count('schedule_id');

        if ($vans->count() >= 2 && $arrivedVans >= $vans->count()) {
            $this->room->postSystem($schedule, 'stop_all:'.$stop->id, "📍 ครบทุกคันที่ {$stop->title} แล้ว ({$vans->count()} คัน)");
        }
    }

    /** @return Collection<int, Collection<int, ConvoyStopArrival>> */
    private function arrivals(Collection $stops): Collection
    {
        if ($stops->isEmpty()) {
            return collect();
        }

        return ConvoyStopArrival::whereIn('convoy_stop_id', $stops->pluck('id'))
            ->orderBy('arrived_at')
            ->get()
            ->groupBy('convoy_stop_id');
    }

    /** @return array<string, mixed> */
    private function presentStop(ConvoyStop $stop, Collection $arrivals, Collection $vans): array
    {
        $rows = $arrivals
            ->filter(fn (ConvoyStopArrival $a) => $vans->contains('id', $a->schedule_id))
            ->map(fn (ConvoyStopArrival $a) => [
                'schedule_id' => (int) $a->schedule_id,
                'position' => $this->convoys->positionOf($vans, (int) $a->schedule_id),
                'arrived_at' => $a->arrived_at?->toISOString(),
                'source' => $a->source,
            ])
            ->sortBy('position')
            ->values();

        return $this->convoys->presentStop($stop) + [
            'arrived' => $rows->all(),
            'arrived_count' => $rows->count(),
            'all_arrived' => $vans->count() >= 2 && $rows->count() >= $vans->count(),
        ];
    }

    /**
     * กำหนดการของคันที่เปิดดูอยู่ + ทุกคันถึงรายการนี้กี่คันแล้ว
     *
     * @return array<int, array<string, mixed>>
     */
    private function itineraryRows(TripSchedule $schedule, Collection $vans): array
    {
        $all = ScheduleItineraryItem::whereIn('schedule_id', $vans->pluck('id'))
            ->orderBy('item_date')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $reachedVans = $all
            ->filter(fn (ScheduleItineraryItem $i) => $i->reached_at !== null)
            ->groupBy(fn (ScheduleItineraryItem $i) => $this->itemKey($i))
            ->map(fn (Collection $group) => $group->pluck('schedule_id')->unique()->count());

        return $all->where('schedule_id', $schedule->id)
            ->values()
            ->map(fn (ScheduleItineraryItem $item) => [
                'id' => $item->id,
                'item_date' => $item->item_date?->toDateString(),
                'time' => $item->time,
                'title' => $item->title,
                'reached' => $item->reached_at !== null,
                'reached_vans' => (int) ($reachedVans[$this->itemKey($item)] ?? 0),
                'total_vans' => $vans->count(),
            ])
            ->all();
    }

    private function itemKey(ScheduleItineraryItem $item): string
    {
        $title = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $item->title)) ?? '');

        return ($item->item_date?->toDateString() ?? '-').'|'.$title;
    }

    private function metres(VehicleLocation $a, VehicleLocation $b): float
    {
        return $this->metresBetween((float) $a->latitude, (float) $a->longitude, (float) $b->latitude, (float) $b->longitude);
    }

    private function metresBetween(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earth * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
