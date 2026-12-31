<?php

namespace App\Services;

use App\Exceptions\PickupRunNeedsConfirmation;
use App\Models\Booking;
use App\Models\SchedulePickupPoint;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\VehicleLocation;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * "ปุ่มเดียวตามจังหวะ" ของสตาฟในช่วงรับลูกค้า
 *
 *   ออกรถ → ถึงจุดรับ N → (จอดรอลูกค้า) → ออกจากจุดนี้ → … → รับครบ
 *
 * จอดรอลูกค้าไม่ใช่การปิดตำแหน่ง: รถยังแชร์อยู่ ลูกค้าจุดถัดไปเห็นว่ารถจอดที่ไหน
 * การปิดจริงมีครั้งเดียวคือ "รับครบ" ซึ่งสตาฟต้องกดเอง ระบบไม่ปิดให้
 *
 * ที่นี่ตัดสินแค่ว่า "ตอนนี้ปุ่มควรเป็นอะไร" และส่งต่องานจริงให้บริการเดิม (ถึงจุด =
 * PickupArrivalService, กติการอ 15 นาที = PickupWaitService, ปิดแชร์ =
 * VehicleLocationService) ปุ่มเดี่ยว ๆ ในหน้ารายชื่อจึงยังทำงานร่วมกันได้
 */
class PickupRunService
{
    public const START = 'start';

    public const ARRIVE = 'arrive';

    public const LEAVE = 'leave';

    public const FINISH = 'finish';

    public const ACTIONS = [self::START, self::ARRIVE, self::LEAVE, self::FINISH];

    /** ปุ่มขึ้นก่อนเวลารถออกกี่ชั่วโมง และอยู่ต่อหลังรถออกได้นานสุดเท่าไร */
    public const OPENS_BEFORE_HOURS = 3;

    public const CLOSES_AFTER_HOURS = 10;

    /** กด "ถึงจุดรับ" ทั้งที่เครื่องอยู่ไกลจากจุดเกินนี้ (เมตร) = ถามก่อน */
    public const FAR_METERS = 1000;

    /** รถวิ่งออกจากที่จอดเกินนี้ด้วยความเร็วระดับรถวิ่ง = ออกจากจุดแล้ว */
    public const MOVED_METERS = 300;

    public const MOVED_SPEED_KMH = 10;

    public function __construct(
        private PickupArrivalService $arrivals,
        private PickupWaitService $waits,
        private PickupArrivalPromptService $prompts,
        private VehicleLocationService $locations,
        private TripDepartureService $departures,
    ) {}

    /**
     * ปุ่มที่ควรขึ้นตอนนี้ — null = ไม่ใช่ช่วงรับลูกค้าของรอบนี้
     *
     * phase: before (ยังไม่ออก) | driving (กำลังไปจุดรับ) | parked (จอดรอลูกค้า)
     * ready: กดได้เลยไหม — false เมื่อยังมีคนไม่ขึ้นและยังไม่ครบเวลารอ
     *
     * @return array<string, mixed>|null
     */
    public function state(TripSchedule $schedule): ?array
    {
        if (! $this->isPickupTime($schedule) || $this->finished($schedule) || ! $schedule->goesAhead()) {
            return null;
        }

        $waiting = $this->arrivals->waitingCounts($schedule);
        $stops = $this->stops($schedule, $waiting);
        $numbers = $stops->pluck('id')->flip()->map(fn ($i) => $i + 1);

        $parked = $this->arrivals->arrivedPoint($schedule);
        // ขึ้นครบแล้วและ GPS บอกว่ารถไปแล้ว = ลืมกดออก ไม่ต้องให้ย้อนมากด
        if ($parked && ($waiting[(int) $parked->id] ?? 0) === 0
            && $this->arrivals->droveAwayFrom($schedule, $parked)) {
            $parked = null;
        }

        $pending = $stops->filter(fn (SchedulePickupPoint $p) => ($waiting[(int) $p->id] ?? 0) > 0
            && $p->completed_at === null
            && $p->departed_at === null
            && $this->arrivals->freshArrivalOf($p, (int) $schedule->id) === null)->values();

        $next = $pending->first();
        if ($near = $pending->isNotEmpty() ? $this->prompts->promptFor($schedule, $waiting) : null) {
            $next = $pending->firstWhere('id', $near['point_id']) ?? $next;
        }

        $started = $parked !== null || $this->started($schedule, $stops);
        // รถอยู่หน้าจุดรับจุดอื่นแล้ว — ปุ่มต้องเป็น "ถึงจุดนั้น" แม้จะลืมกดก่อนหน้านี้
        $atNext = $near !== null && $near['reason'] === 'near';

        [$phase, $action, $point] = match (true) {
            $atNext => ['driving', self::ARRIVE, $next],
            $parked !== null => ['parked', $next ? self::LEAVE : self::FINISH, $parked],
            ! $started => ['before', self::START, null],
            $next !== null => ['driving', self::ARRIVE, $next],
            default => ['driving', self::FINISH, null],
        };

        $atPoint = $phase === 'parked' ? ($waiting[(int) $point->id] ?? 0) : 0;
        $deadline = $phase === 'parked' ? $this->waits->deadlineFor($schedule, $point) : null;
        // ทริปที่ไม่ใช้กติกาเวลารอไม่มีนาฬิกา แต่เลยเวลานัดแล้วสตาฟยังออกรถได้
        $leavable = $phase === 'parked' ? $this->waits->leavableAt($schedule, $point) : null;

        return [
            'phase' => $phase,
            'action' => $action,
            'ready' => $atPoint === 0 || ($leavable !== null && ! now()->lt($leavable)),
            'point' => $point ? $this->presentPoint($point, $numbers, $waiting) + [
                'arrived_at' => $point->arrived_at?->toIso8601String(),
                'has_photo' => $point->arrival_photo_path !== null,
                'latitude' => $point->parked_latitude ?? $point->latitude,
                'longitude' => $point->parked_longitude ?? $point->longitude,
            ] : null,
            'next' => $next && $next->id !== $point?->id ? $this->presentPoint($next, $numbers, $waiting) : null,
            'total' => $stops->count(),
            'waiting' => $atPoint,
            'waiting_elsewhere' => $this->waitingElsewhere($schedule, $waiting, $phase === 'parked' ? $point : null),
            'wait_deadline' => $deadline?->toIso8601String(),
            'wait_deadline_label' => $deadline ? PickupWaitService::clock($deadline) : null,
            'leavable_at' => $leavable?->toIso8601String(),
            'leavable_at_label' => $leavable ? PickupWaitService::clock($leavable) : null,
            // ลำดับจริงหน้างานไม่ตรงกับในระบบได้ — สตาฟเลือกจุดอื่นเองได้
            'choices' => $pending->map(fn ($p) => $this->presentPoint($p, $numbers, $waiting))->values()->all(),
        ];
    }

    /**
     * ที่จอดของรถสำหรับเครื่องที่ส่งพิกัด — ระหว่างจอดเครื่องส่งตำแหน่งนี้แทนตำแหน่งตัวคน
     * ที่เดินไปเดินมา เรียกทุกครั้งที่ส่งพิกัด จึงอ่านจากจุดรับที่โหลดไว้แล้วเท่านั้น
     *
     * @return array{point_id: int, label: string, arrived_at: ?string, latitude: ?float, longitude: ?float}|null
     */
    public function parkedPayload(TripSchedule $schedule): ?array
    {
        if (! $this->isPickupTime($schedule) || $this->finished($schedule)) {
            return null;
        }

        $point = $this->arrivals->arrivedPoint($schedule);

        return $point ? [
            'point_id' => (int) $point->id,
            'label' => $this->arrivals->label($point),
            // แยก "จอดครั้งนี้" ออกจากครั้งก่อน — กดผิดแล้วกดถึงใหม่ต้องนับเป็นการจอดใหม่
            'arrived_at' => $point->arrived_at?->toIso8601String(),
            'latitude' => $point->parked_latitude,
            'longitude' => $point->parked_longitude,
        ] : null;
    }

    /**
     * สตาฟกดปุ่ม — คืนข้อความที่ใช้ตอบกลับ
     *
     * @param  array{0: float, 1: float}|null  $at  ตำแหน่งของเครื่องที่กด
     *
     * @throws PickupRunNeedsConfirmation|\RuntimeException
     */
    public function perform(
        TripSchedule $schedule,
        User $staff,
        string $action,
        ?int $pointId = null,
        bool $confirmed = false,
        ?array $at = null,
    ): string {
        if ($this->finished($schedule)) {
            return 'รับครบแล้ว ปิดแชร์ตำแหน่งรถแล้ว';
        }

        if (! $this->isPickupTime($schedule)) {
            throw new \RuntimeException('ใช้ปุ่มนี้ได้เฉพาะช่วงรับลูกค้าในวันเดินทาง');
        }

        try {
            // สตาฟสองคนกดพร้อมกันได้ — คนที่สองต้องเห็นผลของคนแรกก่อนตัดสิน
            return Cache::lock("pickup-run:{$schedule->id}", 15)->block(5, function () use (
                $schedule, $staff, $action, $pointId, $confirmed, $at
            ) {
                $schedule->refresh()->load('pickupPoints');

                return match ($action) {
                    self::START => $this->start($schedule),
                    self::ARRIVE => $this->arrive($schedule, $staff, $pointId, $confirmed, $at),
                    self::LEAVE => $this->leave($schedule, $staff, $pointId, $confirmed),
                    self::FINISH => $this->finish($schedule, $staff, $confirmed),
                };
            });
        } catch (LockTimeoutException) {
            throw new \RuntimeException('ทีมงานอีกคนกำลังกดอยู่ กรุณาลองอีกครั้ง');
        }
    }

    /**
     * ขึ้นครบแล้วและรถวิ่งออกไปแล้ว แต่ยังไม่มีใครกด "ออกจากจุดนี้" — ปิดจุดให้เอง
     *
     * ยังมีคนไม่ขึ้นรถจะไม่ทำอะไร: การบันทึกว่าใครตกรถต้องเป็นสตาฟที่กดเท่านั้น
     */
    public function leaveIfDrivenAway(TripSchedule $schedule, User $staff, VehicleLocation $van): bool
    {
        $point = $this->isPickupTime($schedule) && ! $this->finished($schedule)
            ? $this->arrivals->arrivedPoint($schedule)
            : null;

        if (! $point || $point->parked_latitude === null || $point->parked_longitude === null
            // จุดที่ค้างอยู่ในคิวออฟไลน์ตั้งแต่ก่อนรถจอด ไม่ได้แปลว่ารถออกไปแล้ว
            || $van->recorded_at->lt($point->arrived_at)) {
            return false;
        }

        $meters = GoogleDistanceService::haversineMeters(
            (float) $van->latitude,
            (float) $van->longitude,
            $point->parked_latitude,
            $point->parked_longitude,
        );
        $driving = $meters > self::MOVED_METERS && (float) $van->speed >= self::MOVED_SPEED_KMH;

        if ((! $driving && $meters <= PickupArrivalService::LEFT_METERS)
            || ($this->arrivals->waitingCounts($schedule)[(int) $point->id] ?? 0) > 0) {
            return false;
        }

        try {
            $this->waits->depart($schedule, $point, $staff);
        } catch (\RuntimeException) {
            return false;
        }

        return true;
    }

    /**
     * กด "รับครบ" ไปแล้ว พิกัดที่เครื่องอื่นยังส่งอยู่ต้องไม่รับ — ไม่งั้นการปิดจะหลุดเอง
     *
     * มีคนกดเปิดแชร์เอง ([$takeover]) = เริ่มส่งใหม่ (ขากลับ หรือกดรับครบผิด) การปิดที่เพิ่ง
     * เกิดยังอยู่ในช่วงผ่อนผันของ stopInEffect จึงต้องลบออก จุดถัดไปจะได้ไม่ถูกปฏิเสธ
     */
    public function closesSharing(TripSchedule $schedule, bool $takeover): bool
    {
        $stop = $schedule->pickup_run_finished_at ? $this->locations->stopInEffect($schedule) : null;

        if (! $stop || ! in_array($stop->reason, ['all_aboard', 'arrived'], true)) {
            return false;
        }

        if ($takeover && $stop->stopped_at->gte(now()->subSeconds(VehicleLocationService::STOP_GRACE_SECONDS))) {
            $stop->delete();
        }

        return ! $takeover;
    }

    public function markFinished(TripSchedule $schedule): void
    {
        if ($this->isPickupTime($schedule) && ! $this->finished($schedule)) {
            $schedule->forceFill(['pickup_run_finished_at' => now()])->saveQuietly();
        }
    }

    private function start(TripSchedule $schedule): string
    {
        if (! $this->inThisRun($schedule, $schedule->pickup_run_started_at)) {
            $schedule->forceFill(['pickup_run_started_at' => now()])->saveQuietly();
        }

        return 'ออกรถแล้ว เดินทางปลอดภัยครับ';
    }

    /** @param  array{0: float, 1: float}|null  $at */
    private function arrive(TripSchedule $schedule, User $staff, ?int $pointId, bool $confirmed, ?array $at): string
    {
        $point = $this->point($schedule, $pointId) ?? $this->currentPoint($schedule, self::ARRIVE);

        if (! $point) {
            throw new \RuntimeException('ไม่มีจุดรับที่ต้องแวะแล้ว');
        }

        if ($point->departed_at || $this->arrivals->freshArrivalOf($point, (int) $schedule->id)) {
            return 'แจ้งลูกค้าที่จุดนี้ไปแล้ว';
        }

        if (! $confirmed && $at && $point->latitude !== null && $point->longitude !== null) {
            $meters = GoogleDistanceService::haversineMeters($at[0], $at[1], $point->latitude, $point->longitude);
            if ($meters > self::FAR_METERS) {
                throw new PickupRunNeedsConfirmation('far', sprintf(
                    'ตอนนี้อยู่ห่างจาก%sราว %s กม. ลูกค้าจะได้รับแจ้งว่ารถถึงแล้ว ยืนยันว่าถึงแล้วใช่ไหม',
                    $this->arrivals->label($point),
                    number_format($meters / 1000, 1),
                ));
            }
        }

        // ลืมกดออกจากจุดก่อนหน้า — ขึ้นครบแล้วก็ปิดให้ ยังไม่ครบปล่อยไว้ให้สตาฟตัดสิน
        $previous = $this->arrivals->arrivedPoint($schedule);
        if ($previous && ($this->arrivals->waitingCounts($schedule)[(int) $previous->id] ?? 0) === 0) {
            $previous->forceFill([
                'departed_at' => now(),
                'departed_by_id' => $staff->id,
                'completed_at' => $previous->completed_at ?? now(),
            ])->save();
        }

        // กดไว้ตั้งแต่หลายชั่วโมงก่อน (freshArrivalOf ไม่เชื่อแล้ว) — นับใหม่จากตอนนี้
        $point->arrived_at = null;

        $result = $this->arrivals->markArrived($schedule, $point, $staff, parkedAt: $at);

        return $result['notified'] > 0
            ? "แจ้งลูกค้าที่รออยู่แล้ว {$result['notified']} คน"
            : 'บันทึกแล้ว — จุดนี้ไม่มีใครรออยู่';
    }

    private function leave(TripSchedule $schedule, User $staff, ?int $pointId, bool $confirmed): string
    {
        $point = $this->point($schedule, $pointId) ?? $this->arrivals->arrivedPoint($schedule);

        if (! $point || $point->departed_at) {
            return 'ออกรถแล้ว';
        }

        $missed = $this->departFrom($schedule, $point, $staff, $confirmed);

        return $missed > 0 ? "ออกรถแล้ว — แจ้ง {$missed} คนที่ไม่ได้ขึ้นรถแล้ว" : 'ออกรถแล้ว';
    }

    /** กด "รับครบ" — ทางเดียวที่ปิดแชร์ตำแหน่งรถของขาไป */
    private function finish(TripSchedule $schedule, User $staff, bool $confirmed): string
    {
        $point = $this->arrivals->arrivedPoint($schedule);
        $elsewhere = $this->waitingElsewhere($schedule, $this->arrivals->waitingCounts($schedule), $point);

        if ($elsewhere > 0 && ! $confirmed) {
            throw new PickupRunNeedsConfirmation(
                'unfinished',
                "ยังมีอีก {$elsewhere} คนที่ยังไม่ได้เช็คอินขึ้นรถ ถ้ารับครบแล้วระบบจะปิดแชร์ตำแหน่งรถ ยืนยันไหม",
            );
        }

        if ($point) {
            $this->departFrom($schedule, $point, $staff, $confirmed);
        }

        $this->markFinished($schedule);

        if ($schedule->vehicle_id) {
            $this->locations->recordStop($schedule, $staff, 'all_aboard');
        }

        return 'รับครบแล้ว ปิดแชร์ตำแหน่งรถแล้ว';
    }

    /** @return int จำนวนคนตกรถ */
    private function departFrom(TripSchedule $schedule, SchedulePickupPoint $point, User $staff, bool $confirmed): int
    {
        $waiting = $this->arrivals->waitingCounts($schedule)[(int) $point->id] ?? 0;
        $leavable = $this->waits->leavableAt($schedule, $point);

        // ยังไม่ครบเวลา depart() ปฏิเสธเอง — ถามยืนยันเฉพาะตอนที่ออกได้จริง
        if ($waiting > 0 && ! $confirmed && $leavable && ! now()->lt($leavable)) {
            throw new PickupRunNeedsConfirmation(
                'missed',
                "ยังมี {$waiting} คนไม่ได้เช็คอินที่{$this->arrivals->label($point)} ถ้าออกรถ ระบบจะบันทึกว่าไม่ได้ขึ้นรถและแจ้งลูกค้าทันที",
            );
        }

        return $this->waits->depart($schedule, $point, $staff)['missed'];
    }

    private function point(TripSchedule $schedule, ?int $pointId): ?SchedulePickupPoint
    {
        if ($pointId === null) {
            return null;
        }

        return $schedule->pickupPoints->firstWhere('id', $pointId)
            ?? throw new \RuntimeException('ไม่พบจุดรับนี้ในรอบเดินทาง');
    }

    private function currentPoint(TripSchedule $schedule, string $action): ?SchedulePickupPoint
    {
        $state = $this->state($schedule);
        $id = match (true) {
            $state === null => null,
            $state['action'] === $action => $state['point']['id'] ?? null,
            default => $state['next']['id'] ?? null,
        };

        return $id ? $schedule->pickupPoints->firstWhere('id', $id) : null;
    }

    /**
     * จุดที่รถต้องแวะจริงตามเส้นทาง — จุดที่ไม่มีใครขึ้นไม่นับ (ไม่งั้น "จุดที่ 2 จาก 5"
     * จะนับรวมจุดที่ไม่มีคนจอง)
     *
     * @param  array<int, int>  $waiting
     * @return Collection<int, SchedulePickupPoint>
     */
    private function stops(TripSchedule $schedule, array $waiting): Collection
    {
        return $schedule->pickupPoints
            ->sortBy('sort_order')
            ->filter(fn (SchedulePickupPoint $p) => ($waiting[(int) $p->id] ?? 0) > 0
                || $p->completed_at !== null
                || $p->departed_at !== null
                || $p->arrived_at !== null)
            ->values();
    }

    /** @param  Collection<int, SchedulePickupPoint>  $stops */
    private function started(TripSchedule $schedule, Collection $stops): bool
    {
        return $this->inThisRun($schedule, $schedule->pickup_run_started_at)
            || $stops->contains(fn (SchedulePickupPoint $p) => $p->arrived_at !== null || $p->completed_at !== null)
            // ลืมกดออกรถ แต่ GPS เห็นว่ารถวิ่งแล้ว (ประกาศให้ลูกค้าไปแล้ว)
            || $this->departures->alreadyAnnounced($schedule);
    }

    /**
     * คนที่ยังไม่เช็คอินนอกจุดที่จอดอยู่ — จุดอื่น หมุดที่ลูกค้าปักเอง และคนที่ไม่มีจุดรับ
     *
     * @param  array<int, int>  $waiting
     */
    private function waitingElsewhere(TripSchedule $schedule, array $waiting, ?SchedulePickupPoint $at): int
    {
        $total = Booking::with('passengers:'.PickupArrivalService::PASSENGER_PICKUP_COLUMNS)
            ->where('schedule_id', $schedule->id)
            ->where('status', 'confirmed')
            // จอยทริปไปเอง ไม่ได้ขึ้นรถที่จุดไหน
            ->where(fn ($q) => $q->where('is_join_trip', false)->orWhereNull('is_join_trip'))
            ->get()
            ->sum(fn (Booking $b) => $b->passengers->isEmpty()
                ? (int) ! $b->checked_in
                : $b->passengers->filter(fn ($p) => $p->isWaitingAtPickup())->count());

        return max(0, (int) $total - ($at ? ($waiting[(int) $at->id] ?? 0) : 0));
    }

    /**
     * @param  Collection<int, int>  $numbers  pointId => ลำดับจุด
     * @param  array<int, int>  $waiting
     * @return array<string, mixed>
     */
    private function presentPoint(SchedulePickupPoint $point, Collection $numbers, array $waiting): array
    {
        return [
            'id' => (int) $point->id,
            'label' => $this->arrivals->label($point),
            'number' => $numbers[(int) $point->id] ?? null,
            'pickup_time' => $point->pickup_time,
            'waiting' => $waiting[(int) $point->id] ?? 0,
        ];
    }

    private function finished(TripSchedule $schedule): bool
    {
        return $this->inThisRun($schedule, $schedule->pickup_run_finished_at);
    }

    /** เวลาที่กดไว้เป็นของการเดินทางนี้จริง — รอบที่ถูกเลื่อนวันต้องเริ่มใหม่ */
    private function inThisRun(TripSchedule $schedule, ?Carbon $at): bool
    {
        [$opens] = $this->window($schedule) ?? [null];

        return $at !== null && $opens !== null && $at->gte($opens->copy()->subHours(12));
    }

    private function isPickupTime(TripSchedule $schedule): bool
    {
        if (! $schedule->vehicle_id || $schedule->status === 'cancelled' || $schedule->isFlight()) {
            return false;
        }

        $window = $this->window($schedule);

        return $window !== null && now()->betweenIncluded(...$window);
    }

    /** @return array{0: Carbon, 1: Carbon}|null ช่วงที่ปุ่มใช้งานได้ (เวลาจริง UTC) */
    private function window(TripSchedule $schedule): ?array
    {
        // departs_at เก็บนาฬิกาไทยในคอลัมน์ UTC — แปลงเป็นเวลาจริงก่อนเทียบกับ now()
        $departs = $this->locations->departsAtThai($schedule);
        if (! $departs) {
            return null;
        }

        $instant = Carbon::parse($departs->format('Y-m-d H:i:s'), VehicleLocationService::TIMEZONE)->utc();

        return [
            $instant->copy()->subHours(self::OPENS_BEFORE_HOURS),
            $instant->copy()->addHours(self::CLOSES_AFTER_HOURS),
        ];
    }
}
