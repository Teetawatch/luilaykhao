<?php

namespace App\Services;

use App\Models\BookingPassenger;
use App\Models\ConvoyStop;
use App\Models\ScheduleStaffAssignment;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\ThaiDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ขบวนรถ — ทริปใหญ่ที่ออกหลายคันในวันเดียวกัน
 *
 * ทีมงานเปิด "รอบ" เพิ่มในวันเดิมของทริปเดิม รอบละหนึ่งคัน (มีรถ สตาฟ จุดรับ
 * ห้องแชทของตัวเอง) ระบบจึงนับทุกรอบที่เป็นทริปเดียวกันและวันออกเดียวกันเป็น
 * ขบวนเดียวโดยอัตโนมัติ ไม่ต้องให้แอดมินกดผูก ยกเว้นรอบที่ยกเลิกแล้วและรอบเหมา
 * (ลูกค้าเหมาคันไปเอง ไม่ได้วิ่งไปกับขบวน)
 *
 * ของที่เป็นของทั้งขบวน: ลำดับคัน (`trip_schedules.convoy_order`), หัวหน้าทริป
 * (`schedule_staff_assignments.is_lead` มีได้คนเดียวทั้งขบวน) และจุดรวมขบวน
 * (`convoy_stops` ผูกกับทริป+วัน) ที่เหลือยังเป็นของแต่ละรอบเหมือนเดิม
 *
 * ใครเห็นการ์ดขบวน: แอดมิน/โอเปอเรเตอร์ สตาฟที่ยังรับผิดชอบคันไหนก็ได้ในขบวน
 * และคนขับของรถในขบวน — การ์ดมีเบอร์ทีมงานทุกคัน ลูกค้าจึงเห็นแค่ [customerCard]
 */
class ConvoyService
{
    /** สถานะรอบที่ไม่นับเป็นคันในขบวนแล้ว */
    private const EXCLUDED_STATUSES = ['cancelled'];

    /**
     * รอบวันเดียวกันที่เวลาออกห่างกันเกินนี้ = คนละรอบเวลา ไม่ใช่ขบวนเดียวกัน
     * — ทัวร์ครึ่งวันเปิดรอบเช้า 05:30 กับรอบบ่าย 12:30 ในวันเดียว ทั้งสองรอบ
     * เป็นทริปเดียววันเดียวแต่ไม่ได้วิ่งไปด้วยกัน ส่วนรถหลายคันของขบวนจริง
     * ออกห่างกันไม่กี่นาที
     */
    public const SLOT_GAP_MINUTES = 120;

    /**
     * ทุกคันในขบวนที่รอบนี้อยู่ เรียงตามลำดับคัน — รอบที่ไม่ได้อยู่ในขบวนได้แค่ตัวเอง
     *
     * ลำดับ: convoy_order ที่ตั้งไว้ก่อน แล้วค่อยเวลารถออก แล้วค่อยรอบที่สร้างก่อน
     *
     * @return Collection<int, TripSchedule>
     */
    public function vans(TripSchedule $schedule): Collection
    {
        if (! $this->eligible($schedule)) {
            return collect([$schedule]);
        }

        $sameDay = TripSchedule::query()
            ->where('trip_id', $schedule->trip_id)
            ->whereDate('departure_date', $schedule->departure_date->toDateString())
            ->whereNotIn('status', self::EXCLUDED_STATUSES)
            ->where('is_charter', false)
            ->with(['vehicle.driverUser', 'activeStaff', 'pickupPoints'])
            ->get();

        return $this->sameTimeSlot($schedule, $sameDay)
            ->sort(fn (TripSchedule $a, TripSchedule $b) => $this->sortKey($a) <=> $this->sortKey($b))
            ->values();
    }

    public function isConvoy(TripSchedule $schedule): bool
    {
        return $this->vans($schedule)->count() >= 2;
    }

    /** แอดมิน/โอเปอเรเตอร์ หรือคนในทีมของคันไหนก็ได้ในขบวน (สตาฟที่ยังไม่ถูกปลด หรือคนขับ) */
    public function canView(TripSchedule $schedule, User $user, ?Collection $vans = null): bool
    {
        if ($user->hasAnyRole(['admin', 'operator'])) {
            return true;
        }

        return ($vans ?? $this->vans($schedule))
            ->contains(fn (TripSchedule $van) => $this->isCrewOf($van, $user));
    }

    /** แก้ลำดับคันและจุดรวมขบวนได้: แอดมิน/โอเปอเรเตอร์ หรือหัวหน้าทริปของขบวนนี้ */
    public function canEdit(TripSchedule $schedule, User $user, ?Collection $vans = null): bool
    {
        if ($user->hasAnyRole(['admin', 'operator'])) {
            return true;
        }

        $lead = $this->leadAssignment($vans ?? $this->vans($schedule));

        return $lead !== null && (int) $lead->user_id === (int) $user->id;
    }

    /** ตั้งหัวหน้าทริปได้เฉพาะออฟฟิศ — หัวหน้าทริปไม่ควรยกตำแหน่งให้ตัวเองหรือคนอื่นเอง */
    public function canSetLead(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'operator']);
    }

    public function leadAssignment(Collection $vans): ?ScheduleStaffAssignment
    {
        return ScheduleStaffAssignment::query()
            ->whereIn('schedule_id', $vans->pluck('id'))
            ->where('is_lead', true)
            ->whereNull('released_at')
            ->with('user')
            ->orderBy('id')
            ->first();
    }

    /**
     * จัดลำดับคันใหม่ — ต้องส่งมาครบทุกคันในขบวนพอดี ไม่ขาดไม่เกิน
     *
     * @param  array<int, int>  $scheduleIds  คันนำก่อน
     */
    public function setOrder(TripSchedule $schedule, array $scheduleIds): Collection
    {
        $vans = $this->vans($schedule);
        $wanted = collect($scheduleIds)->map(fn ($id) => (int) $id)->values();

        if ($wanted->duplicates()->isNotEmpty()
            || $wanted->sort()->values()->all() !== $vans->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all()) {
            throw new \InvalidArgumentException('ลำดับคันต้องมีครบทุกคันในขบวนพอดี ลองโหลดหน้าใหม่แล้วจัดอีกครั้ง');
        }

        DB::transaction(function () use ($wanted) {
            foreach ($wanted as $index => $id) {
                TripSchedule::whereKey($id)->update(['convoy_order' => $index + 1]);
            }
        });

        return $this->vans($schedule);
    }

    /**
     * ตั้ง/ล้างหัวหน้าทริป — ต้องเป็นสตาฟที่ยังรับผิดชอบคันใดคันหนึ่งในขบวน
     * ทั้งขบวนมีหัวหน้าได้คนเดียว ตั้งคนใหม่ = ปลดคนเก่าอัตโนมัติ
     */
    public function setLead(TripSchedule $schedule, ?int $userId): void
    {
        $vans = $this->vans($schedule);
        $scheduleIds = $vans->pluck('id');

        $assignment = null;
        if ($userId !== null) {
            $assignment = ScheduleStaffAssignment::query()
                ->whereIn('schedule_id', $scheduleIds)
                ->where('user_id', $userId)
                ->whereNull('released_at')
                ->orderBy('id')
                ->first();

            if (! $assignment) {
                throw new \InvalidArgumentException('หัวหน้าทริปต้องเป็นสตาฟที่ประจำคันใดคันหนึ่งในขบวนนี้');
            }
        }

        DB::transaction(function () use ($scheduleIds, $assignment) {
            ScheduleStaffAssignment::query()
                ->whereIn('schedule_id', $scheduleIds)
                ->where('is_lead', true)
                ->update(['is_lead' => false]);

            $assignment?->forceFill(['is_lead' => true])->save();
        });
    }

    /**
     * คันของคนนี้ในขบวน — สตาฟ/คนขับคันไหน (null = ไม่ได้อยู่ในทีมของคันไหนเลย เช่น ออฟฟิศ)
     */
    public function vanFor(Collection $vans, User $user): ?TripSchedule
    {
        return $vans->first(fn (TripSchedule $van) => $this->isCrewOf($van, $user));
    }

    /**
     * ทีมงานทุกคันที่มีบัญชี (สตาฟที่ยังไม่ถูกปลด + คนขับที่ผูกบัญชีกับรถ) — user id => คันของเขา
     * คนที่อยู่หลายคัน (ไม่ควรมี) นับคันแรกตามลำดับขบวน
     *
     * @return Collection<int, int>
     */
    public function crewMap(Collection $vans): Collection
    {
        $map = collect();

        foreach ($vans as $van) {
            foreach ($van->activeStaff as $staff) {
                if (! $map->has((int) $staff->id)) {
                    $map->put((int) $staff->id, (int) $van->id);
                }
            }

            $driverId = $van->vehicle?->driver_user_id;
            if ($driverId && ! $map->has((int) $driverId)) {
                $map->put((int) $driverId, (int) $van->id);
            }
        }

        return $map;
    }

    /**
     * ทีมงานของ "คันอื่น" ในขบวนเดียวกับรอบนี้ — ใช้ส่ง SOS/แจ้งเหตุข้ามคัน
     * (ลูกค้าคันอื่นไม่รวม: เหตุของคันนี้เป็นงานของทีมงาน ไม่ใช่เรื่องที่ลูกค้าคันอื่นต้องตกใจ)
     *
     * @return Collection<int, int>
     */
    public function otherVansCrewIds(TripSchedule $schedule): Collection
    {
        $vans = $this->vans($schedule);
        if ($vans->count() < 2) {
            return collect();
        }

        $own = $this->crewMap($vans->where('id', $schedule->id));

        return $this->crewMap($vans)
            ->filter(fn (int $vanId, int $userId) => $vanId !== (int) $schedule->id && ! $own->has($userId))
            ->keys()
            ->values();
    }

    /** ตำแหน่งของรอบนี้ในขบวน (1 = คันนำ) — null เมื่อไม่ได้อยู่ในขบวน */
    public function positionOf(Collection $vans, int $scheduleId): ?int
    {
        if ($vans->count() < 2) {
            return null;
        }

        $index = $vans->search(fn (TripSchedule $van) => (int) $van->id === $scheduleId);

        return $index === false ? null : $index + 1;
    }

    /**
     * คันท้ายของขบวนที่คนน้อยไม่ใช่ "รอบคนไม่ครบ" — ถ้าคนทั้งขบวนรวมกันถึงขั้นต่ำ
     * ของคันนั้นแล้ว ทริปออกแน่ ลูกค้าคันนั้นต้องได้ข้อความเตรียมตัวตามปกติ
     * ไม่ใช่ "คนยังไม่ครบ อาจไม่ได้ไป" (ทีมงานจะย้ายเขาไปคันอื่นหรือวิ่งคันเล็กก็ได้)
     *
     * เก็บเป็นธง trip_schedules.convoy_covered เพราะเกณฑ์คนไม่ครบถูกถามใน query
     * ของงานเตือนสิบกว่าตัว ซึ่งคำนวณขบวน (ช่วงเวลาออก) ใน SQL ไม่ได้
     * เรียกจาก TripScheduleObserver ทุกครั้งที่ที่นั่ง/วัน/สถานะของรอบเปลี่ยน
     */
    public function syncCoverage(int $tripId, ?string $date): void
    {
        if (! $date) {
            return;
        }

        $rounds = TripSchedule::query()
            ->where('trip_id', $tripId)
            ->whereDate('departure_date', $date)
            ->get(['id', 'trip_id', 'departure_date', 'departs_at', 'status', 'is_charter', 'booked_seats', 'min_seats', 'convoy_covered']);

        $eligible = $rounds
            ->filter(fn (TripSchedule $s) => ! $s->is_charter && ! in_array($s->status, self::EXCLUDED_STATUSES, true))
            ->values();

        foreach ($rounds as $round) {
            $covered = false;

            if ($eligible->contains('id', $round->id)) {
                $vans = $this->sameTimeSlot($round, $eligible);
                $covered = $vans->count() >= 2
                    && (int) $vans->sum('booked_seats') >= $round->underfilledThreshold();
            }

            if ((bool) $round->convoy_covered !== $covered) {
                // query builder ตรง ๆ — ไม่ยิง event ของโมเดล (กันวนกลับเข้า observer)
                TripSchedule::whereKey($round->id)->update(['convoy_covered' => $covered]);
            }
        }
    }

    /** @return Collection<int, ConvoyStop> */
    public function stops(TripSchedule $schedule): Collection
    {
        if (! $schedule->departure_date) {
            return collect();
        }

        return ConvoyStop::query()
            ->where('trip_id', $schedule->trip_id)
            ->whereDate('departure_date', $schedule->departure_date->toDateString())
            ->get()
            ->sort(fn (ConvoyStop $a, ConvoyStop $b) => [
                $a->stop_date?->toDateString() ?? $schedule->departure_date->toDateString(),
                $a->time ?? '99:99',
                $a->id,
            ] <=> [
                $b->stop_date?->toDateString() ?? $schedule->departure_date->toDateString(),
                $b->time ?? '99:99',
                $b->id,
            ])
            ->values();
    }

    public function findStop(TripSchedule $schedule, int $stopId): ?ConvoyStop
    {
        return $this->stops($schedule)->firstWhere('id', $stopId);
    }

    public function createStop(TripSchedule $schedule, array $data, User $by): ConvoyStop
    {
        return ConvoyStop::create(array_merge($data, [
            'trip_id' => $schedule->trip_id,
            'departure_date' => $schedule->departure_date->toDateString(),
            'created_by' => $by->id,
        ]));
    }

    /**
     * การ์ดขบวนฉบับทีมงาน — ทุกคัน ทุกเบอร์ จุดรวม และคำเตือนสิ่งที่ยังขาด
     */
    public function staffCard(TripSchedule $schedule, User $viewer): array
    {
        $schedule->loadMissing('trip');
        $vans = $this->vans($schedule);
        $lead = $this->leadAssignment($vans);
        $stops = $this->stops($schedule);
        $counts = $this->passengerCounts($vans);
        $total = $vans->count();

        $vanRows = $vans->values()->map(function (TripSchedule $van, int $index) use ($schedule, $viewer, $lead, $counts, $total) {
            $vehicle = $van->vehicle;
            $driver = $this->driverOf($vehicle);
            $firstPickup = $van->pickupPoints->first();

            return [
                'schedule_id' => $van->id,
                'position' => $index + 1,
                'role' => $this->roleFor($index + 1, $total),
                'is_mine' => $this->isCrewOf($van, $viewer),
                'is_current' => $van->id === $schedule->id,
                'departs_at' => $van->departs_at?->format('H:i'),
                'vehicle' => $vehicle ? [
                    'id' => $vehicle->id,
                    'name' => $vehicle->name,
                    'license_plate' => $vehicle->license_plate,
                    'color' => $vehicle->color,
                    'model' => $vehicle->model,
                ] : null,
                'driver' => $driver,
                'staff' => $van->activeStaff->map(fn (User $staff) => [
                    'id' => $staff->id,
                    'name' => $staff->name,
                    'nickname' => $staff->nickname,
                    'phone' => $staff->phone,
                    'is_lead' => $lead !== null
                        && (int) $lead->user_id === (int) $staff->id
                        && (int) $lead->schedule_id === (int) $van->id,
                ])->values()->all(),
                'passengers' => $counts[$van->id]['passengers'] ?? 0,
                'checked_in' => $counts[$van->id]['checked_in'] ?? 0,
                'seats' => (int) $van->total_seats,
                'first_pickup' => $firstPickup ? [
                    'name' => $firstPickup->name,
                    'time' => $firstPickup->pickup_time,
                ] : null,
            ];
        });

        $leadRow = null;
        if ($lead && $lead->user) {
            $leadRow = [
                'user_id' => $lead->user->id,
                'name' => $lead->user->name,
                'nickname' => $lead->user->nickname,
                'phone' => $lead->user->phone,
                'position' => $vanRows->firstWhere('schedule_id', (int) $lead->schedule_id)['position'] ?? null,
            ];
        }

        $stopRows = $stops->map(fn (ConvoyStop $stop) => $this->presentStop($stop))->values();

        $card = [
            'is_convoy' => $total >= 2,
            'trip_id' => $schedule->trip_id,
            'trip_title' => $schedule->trip?->title,
            'departure_date' => $schedule->departure_date?->toDateString(),
            'van_count' => $total,
            'passenger_count' => $vanRows->sum('passengers'),
            'can_edit' => $this->canEdit($schedule, $viewer, $vans),
            'can_set_lead' => $this->canSetLead($viewer),
            'lead' => $leadRow,
            'vans' => $vanRows->all(),
            'stops' => $stopRows->all(),
            'warnings' => $this->warnings($vanRows, $leadRow, $stopRows),
        ];

        $card['share_text'] = $this->shareText($card);

        return $card;
    }

    /**
     * การ์ดเล็กฝั่งลูกค้า "คุณอยู่รถคัน 2 จาก 4" — null เมื่อรอบนี้ไม่ได้ออกเป็นขบวน
     * ไม่มีเบอร์ทีมงานและไม่มีข้อมูลคันอื่น (เบอร์สตาฟคันของตัวเองมีในใบจองอยู่แล้ว)
     */
    public function customerCard(TripSchedule $schedule): ?array
    {
        $vans = $this->vans($schedule);
        $total = $vans->count();

        if ($total < 2) {
            return null;
        }

        $index = $vans->search(fn (TripSchedule $van) => $van->id === $schedule->id);
        if ($index === false) {
            return null;
        }

        $van = $vans[$index];
        $vehicle = $van->vehicle;

        return [
            'position' => $index + 1,
            'total' => $total,
            'role' => $this->roleFor($index + 1, $total),
            'license_plate' => $vehicle?->license_plate,
            'color' => $vehicle?->color,
            'model' => $vehicle?->model,
            'staff' => $van->activeStaff->map(fn (User $staff) => [
                'name' => $staff->name,
                'nickname' => $staff->nickname,
            ])->values()->all(),
        ];
    }

    public function presentStop(ConvoyStop $stop): array
    {
        return [
            'id' => $stop->id,
            'stop_date' => $stop->stop_date?->toDateString(),
            'time' => $stop->time,
            'title' => $stop->title,
            'note' => $stop->note,
            'map_url' => $stop->map_url,
            'latitude' => $stop->latitude,
            'longitude' => $stop->longitude,
        ];
    }

    /** สตาฟที่ยังรับผิดชอบคันนี้ หรือคนขับของรถคันนี้ (ผูกบัญชี หรือเบอร์ตรงกับรถ) */
    public function isCrewOf(TripSchedule $van, User $user): bool
    {
        if ($van->activeStaff->contains('id', $user->id)) {
            return true;
        }

        $vehicle = $van->vehicle;
        if (! $vehicle) {
            return false;
        }

        if ($vehicle->driver_user_id && (int) $vehicle->driver_user_id === (int) $user->id) {
            return true;
        }

        $mine = $this->digits($user->phone);

        return $mine !== '' && $mine === $this->digits($vehicle->driver_phone);
    }

    private function driverOf(?Vehicle $vehicle): ?array
    {
        if (! $vehicle) {
            return null;
        }

        $name = trim((string) ($vehicle->driver_name ?: $vehicle->driverUser?->name));
        $phone = trim((string) ($vehicle->driver_phone ?: $vehicle->driverUser?->phone));

        if ($name === '' && $phone === '') {
            return null;
        }

        return [
            'name' => $name !== '' ? $name : null,
            'phone' => $phone !== '' ? $phone : null,
        ];
    }

    /**
     * ผู้เดินทางต่อคัน — คนที่แจ้งว่าไม่ไปแล้วไม่นับ ยกเว้นขึ้นรถไปแล้ว (เหมือนการนับหัวของ StaffFeeService)
     *
     * @return array<int, array{passengers: int, checked_in: int}>
     */
    public function passengerCounts(Collection $vans): array
    {
        $rows = BookingPassenger::query()
            ->join('bookings', 'bookings.id', '=', 'booking_passengers.booking_id')
            ->whereIn('bookings.schedule_id', $vans->pluck('id'))
            ->whereIn('bookings.status', ['confirmed', 'completed'])
            ->where(fn ($q) => $q->whereNull('booking_passengers.not_going_at')
                ->orWhereNotNull('booking_passengers.checked_in_at'))
            ->groupBy('bookings.schedule_id')
            ->selectRaw('bookings.schedule_id as schedule_id, COUNT(*) as passengers, '
                .'SUM(CASE WHEN booking_passengers.checked_in_at IS NULL THEN 0 ELSE 1 END) as checked_in')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row->schedule_id] = [
                'passengers' => (int) $row->passengers,
                'checked_in' => (int) $row->checked_in,
            ];
        }

        return $counts;
    }

    /** 'lead' = คันนำ, 'sweep' = คันปิดท้าย — ขบวนที่มีคันเดียวไม่มีบทบาท */
    public function roleFor(int $position, int $total): ?string
    {
        if ($total < 2) {
            return null;
        }

        if ($position === 1) {
            return 'lead';
        }

        return $position === $total ? 'sweep' : null;
    }

    private function warnings(Collection $vans, ?array $lead, Collection $stops): array
    {
        if ($vans->count() < 2) {
            return [];
        }

        $warnings = [];

        if ($lead === null) {
            $warnings[] = 'ยังไม่ได้ตั้งหัวหน้าทริป';
        }

        foreach ($vans as $van) {
            if ($van['vehicle'] === null) {
                $warnings[] = "คัน {$van['position']} ยังไม่ได้ใส่รถ";
            }
            if ($van['staff'] === []) {
                $warnings[] = "คัน {$van['position']} ยังไม่มีสตาฟประจำคัน";
            }
        }

        $vans->filter(fn ($van) => $van['vehicle'] !== null)
            ->groupBy(fn ($van) => $van['vehicle']['id'])
            ->filter(fn ($group) => $group->count() > 1)
            ->each(function ($group) use (&$warnings) {
                $plate = $group->first()['vehicle']['license_plate'] ?: $group->first()['vehicle']['name'];
                $positions = $group->pluck('position')->implode(', ');
                $warnings[] = "รถ {$plate} ถูกใส่ซ้ำในคัน {$positions}";
            });

        if ($stops->isEmpty()) {
            $warnings[] = 'ยังไม่ได้ตั้งจุดรวมขบวน';
        }

        return $warnings;
    }

    /** ข้อความสรุปไว้คัดลอกส่งกลุ่ม LINE สตาฟ — ภาษาไทยอย่างเดียว เหมือนหน้าจอสตาฟ */
    private function shareText(array $card): string
    {
        $date = $card['departure_date']
            ? ThaiDate::short(Carbon::parse($card['departure_date']))
            : '';

        $lines = [trim("ขบวน {$card['trip_title']} · {$date}")];
        $lines[] = "{$card['van_count']} คัน · {$card['passenger_count']} คน";

        if ($card['lead']) {
            $lines[] = 'หัวหน้าทริป: '.$this->personLabel($card['lead'])
                .($card['lead']['position'] ? " (คัน {$card['lead']['position']})" : '');
        }

        foreach ($card['vans'] as $van) {
            $lines[] = '';
            $role = match ($van['role']) {
                'lead' => ' คันนำ',
                'sweep' => ' คันปิดท้าย',
                default => '',
            };
            $vehicle = $van['vehicle']
                ? trim(implode(' ', array_filter([$van['vehicle']['license_plate'], $van['vehicle']['color'], $van['vehicle']['model']])))
                : 'ยังไม่ได้ใส่รถ';
            $lines[] = "คัน {$van['position']}{$role} · {$vehicle}";

            foreach ($van['staff'] as $staff) {
                $lines[] = '  สตาฟ '.$this->personLabel($staff);
            }
            if ($van['driver']) {
                $lines[] = '  คนขับ '.trim(($van['driver']['name'] ?? '').' '.($van['driver']['phone'] ?? ''));
            }

            $when = array_filter([
                $van['departs_at'] ? "ออก {$van['departs_at']} น." : null,
                $van['first_pickup'] ? 'รับจุดแรก '.$van['first_pickup']['name']
                    .($van['first_pickup']['time'] ? " {$van['first_pickup']['time']}" : '') : null,
            ]);
            if ($when !== []) {
                $lines[] = '  '.implode(' · ', $when);
            }
        }

        if ($card['stops'] !== []) {
            $lines[] = '';
            $lines[] = 'จุดรวมขบวน';
            foreach ($card['stops'] as $stop) {
                $lines[] = '• '.trim(($stop['time'] ? "{$stop['time']} " : '').$stop['title'])
                    .($stop['map_url'] ? " {$stop['map_url']}" : '');
            }
        }

        return implode("\n", $lines);
    }

    private function personLabel(array $person): string
    {
        $name = $person['nickname'] ?: $person['name'];

        return trim($name.' '.($person['phone'] ?? ''));
    }

    private function eligible(TripSchedule $schedule): bool
    {
        return $schedule->departure_date !== null
            && ! $schedule->is_charter
            && ! in_array($schedule->status, self::EXCLUDED_STATUSES, true);
    }

    /**
     * เฉพาะรอบที่อยู่ช่วงเวลาเดียวกับรอบนี้ — เรียงตามเวลาออกแล้วตัดกลุ่มเมื่อห่าง
     * จากคันก่อนหน้าเกิน SLOT_GAP_MINUTES วันที่มีช่วงเวลาเดียว (หรือไม่มีใคร
     * ตั้งเวลาออกเลย) ทุกรอบเป็นขบวนเดียวเหมือนเดิม ถ้ามีหลายช่วงเวลา รอบที่
     * ไม่ได้ตั้งเวลาออกบอกไม่ได้ว่าไปกับช่วงไหน จึงจับกลุ่มกันเองเฉพาะรอบไม่มีเวลา
     *
     * @param  Collection<int, TripSchedule>  $sameDay
     * @return Collection<int, TripSchedule>
     */
    private function sameTimeSlot(TripSchedule $schedule, Collection $sameDay): Collection
    {
        $timed = $sameDay
            ->filter(fn (TripSchedule $s) => $s->departs_at !== null)
            ->sortBy(fn (TripSchedule $s) => $s->departs_at->getTimestamp())
            ->values();

        $slots = [];
        $previous = null;
        foreach ($timed as $round) {
            $at = $round->departs_at->getTimestamp();
            if ($previous === null || ($at - $previous) > self::SLOT_GAP_MINUTES * 60) {
                $slots[] = collect();
            }
            $slots[array_key_last($slots)]->push($round);
            $previous = $at;
        }

        if (count($slots) <= 1) {
            return $sameDay;
        }

        if ($schedule->departs_at === null) {
            return $sameDay->filter(fn (TripSchedule $s) => $s->departs_at === null)->values();
        }

        foreach ($slots as $slot) {
            if ($slot->contains('id', $schedule->id)) {
                return $slot;
            }
        }

        return collect([$schedule]);
    }

    private function sortKey(TripSchedule $schedule): array
    {
        return [
            $schedule->convoy_order ?? PHP_INT_MAX,
            $schedule->departs_at?->format('H:i') ?? '99:99',
            $schedule->id,
        ];
    }

    private function digits(?string $phone): string
    {
        return preg_replace('/\D+/', '', (string) $phone) ?? '';
    }
}
