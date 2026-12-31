<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\BookingPassengerOption;
use App\Models\ScheduleOptionOverride;
use App\Models\Trip;
use App\Models\TripOptionChoice;
use App\Models\TripOptionGroup;
use App\Models\TripSchedule;
use App\Support\TranslationStore;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "กลุ่มตัวเลือก" — คำถามที่แอดมินตั้งเองต่อทริป (ตั๋วเครื่องบิน / เอทีวี / …)
 * ผู้เดินทางแต่ละคนต้องเลือกกลุ่มละหนึ่งข้อ ราคาบวกเพิ่มต่อคนจากค่าทริป
 *
 * ราคา จำนวนที่เหลือ และการเปิดปิดต้องถามที่นี่ที่เดียว เพราะรอบทับค่าของทริปได้
 * (ScheduleOptionOverride) ตัวเลือกที่ปิดในรอบนั้นไม่ถูกส่งออกไป และกลุ่มที่ไม่
 * เหลือตัวเลือกในรอบนั้นก็ไม่ถูกถาม
 */
class TripOptionService
{
    /** ใบที่ยังถือสิทธิ์ตัวเลือกอยู่ — ชุดเดียวกับที่นับที่นั่ง */
    private const HOLDING = TripSchedule::ACTIVE_BOOKING_STATUSES;

    /**
     * แปะกลุ่มตัวเลือกให้หลายรอบพร้อมกัน (ไม่ยิงคิวรีรายรอบ) — TripScheduleResource
     * ส่งออกเป็น `option_groups`
     *
     * @param  iterable<TripSchedule>  $schedules
     */
    public function attach(iterable $schedules): void
    {
        $schedules = collect($schedules);
        $offers = $this->offersFor($schedules);

        // กลุ่มถือ choices มาด้วย — เตรียมคำแปลครั้งเดียวทั้งต้น
        app(TranslationStore::class)->primeTree($offers->flatten(1)->pluck('group')->unique('id'));

        foreach ($schedules as $schedule) {
            $schedule->optionGroups = $this->present($offers->get($schedule->id, []));
        }
    }

    /** ทริปนี้มีตัวเลือกที่ลูกค้าต้องเลือกไหม (ไม่ดูรายรอบ) */
    public function tripHasOptions(int $tripId): bool
    {
        return $this->tripIdsWithOptions([$tripId]) !== [];
    }

    /**
     * @param  list<int>  $tripIds
     * @return list<int>
     */
    public function tripIdsWithOptions(array $tripIds): array
    {
        return TripOptionGroup::whereIn('trip_id', $tripIds)
            ->where('is_active', true)
            ->whereHas('choices', fn ($q) => $q->where('is_active', true))
            ->distinct()
            ->pluck('trip_id')
            ->all();
    }

    /** รอบนี้ลูกค้าต้องเลือกตัวเลือกไหม */
    public function scheduleHasOptions(TripSchedule $schedule): bool
    {
        return $this->offersFor(collect([$schedule]))->get($schedule->id, []) !== [];
    }

    /**
     * ตรวจสิ่งที่ผู้เดินทางแต่ละคนเลือก แล้วคืนรายการพร้อมราคาของรอบ เรียงตามผู้เดินทาง
     * เรียกใต้ lockForUpdate ของรอบ จำนวนที่เหลือจึงไม่ถูกแย่งระหว่างตรวจกับบันทึก
     *
     * $required = false ให้ทีมงานจองแทนโดยยังไม่ระบุได้ (ลูกค้ายังไม่ตัดสินใจ)
     *
     * @param  array<int, array<string, mixed>>  $passengers
     * @return array<int, list<array{group: TripOptionGroup, choice: TripOptionChoice, price: float}>>
     */
    public function resolve(TripSchedule $schedule, array $passengers, bool $required = true): array
    {
        $offers = $this->offersFor(collect([$schedule]))->get($schedule->id, []);
        if ($offers === []) {
            // หน้าจองที่เปิดค้างไว้ก่อนแอดมินปิดตัวเลือก — ยอดที่ลูกค้าเห็นไม่ใช่ยอดที่จะเก็บ
            if (collect($passengers)->contains(fn ($p) => $this->ids($p['option_choice_ids'] ?? []) !== [])) {
                throw new \Exception(__('ตัวเลือกที่เลือกไว้ไม่เปิดให้เลือกในรอบนี้แล้ว กรุณาเลือกใหม่'));
            }

            return array_map(fn () => [], array_values($passengers));
        }

        // แอปรุ่นเก่า/ช่องทางที่ถามไม่ได้ ไม่ส่งช่องนี้มาเลย — บอกทางไปต่อ ไม่ใช่บอกว่าลืมเลือก
        if ($required && collect($passengers)->every(fn ($p) => ! array_key_exists('option_choice_ids', $p))) {
            throw new \Exception(__('ทริปนี้ต้องเลือกตัวเลือกของผู้เดินทางแต่ละคนก่อนจอง กรุณาอัปเดตแอปเป็นรุ่นล่าสุด หรือจองผ่านเว็บไซต์'));
        }

        $open = collect($offers)->flatMap(fn ($offer) => $offer['choices'])->pluck('choice.id')->all();
        $picks = [];
        $wanted = [];
        foreach (array_values($passengers) as $index => $passenger) {
            $ids = $this->ids($passenger['option_choice_ids'] ?? []);
            $picks[$index] = [];

            // แอดมินปิด/แก้ตัวเลือกไประหว่างที่หน้าจองเปิดค้าง
            if (array_diff($ids, $open) !== []) {
                throw new \Exception(__('ตัวเลือกที่เลือกไว้ไม่เปิดให้เลือกในรอบนี้แล้ว กรุณาเลือกใหม่'));
            }

            foreach ($offers as $offer) {
                $chosen = array_values(array_filter($offer['choices'], fn ($c) => in_array($c['choice']->id, $ids, true)));
                if (count($chosen) > 1) {
                    throw new \Exception(__('เลือก ":group" ได้คนละหนึ่งข้อเท่านั้น', ['group' => $offer['group']->tr('name')]));
                }
                if ($chosen === []) {
                    if ($required) {
                        throw new \Exception(__('กรุณาเลือก ":group" ของผู้เดินทางคนที่ :number', [
                            'group' => $offer['group']->tr('name'),
                            'number' => $index + 1,
                        ]));
                    }

                    continue;
                }

                $wanted[$chosen[0]['choice']->id] = ($wanted[$chosen[0]['choice']->id] ?? 0) + 1;
                $picks[$index][] = [
                    'group' => $offer['group'],
                    'choice' => $chosen[0]['choice'],
                    'price' => $chosen[0]['price'],
                ];
            }
        }

        $this->assertCapacity($offers, $wanted);

        return $picks;
    }

    /** @param array<int, list<array{price: float}>> $picks */
    public function total(array $picks): float
    {
        return round(collect($picks)->flatten(1)->sum('price'), 2);
    }

    /** @param list<array{group: TripOptionGroup, choice: TripOptionChoice, price: float}> $picks */
    public function store(BookingPassenger $passenger, array $picks): void
    {
        foreach ($picks as $pick) {
            BookingPassengerOption::create([
                'booking_passenger_id' => $passenger->id,
                'group_id' => $pick['group']->id,
                'choice_id' => $pick['choice']->id,
                'group_name' => $pick['group']->name,
                'choice_name' => $pick['choice']->name,
                'price' => $pick['price'],
            ]);
        }
    }

    /**
     * ทีมงานเปลี่ยนตัวเลือกให้หลังจอง — คืนส่วนต่างของยอดใบจอง (ผู้เรียกปรับ total เอง)
     *
     * แตะเฉพาะกลุ่มที่รอบนี้เปิดอยู่ ข้อที่ไม่ได้เปลี่ยนคงราคาเดิมที่ลูกค้าตกลงไว้
     *
     * @param  array<int, list<int>>  $choiceIdsByPassenger  booking_passenger_id => choice ids
     */
    public function change(Booking $booking, TripSchedule $schedule, array $choiceIdsByPassenger): float
    {
        $offers = $this->offersFor(collect([$schedule]), exceptBookingId: $booking->id)->get($schedule->id, []);
        $passengers = $booking->passengers()->with('options')->get();
        $delta = 0.0;

        foreach ($passengers as $passenger) {
            if (! array_key_exists($passenger->id, $choiceIdsByPassenger)) {
                continue;
            }
            $ids = $this->ids($choiceIdsByPassenger[$passenger->id]);

            foreach ($offers as $offer) {
                $current = $passenger->options->firstWhere('group_id', $offer['group']->id);
                // ข้อที่ถืออยู่แล้วเก็บไว้ได้ แม้แอดมินจะปิดข้อนั้นไปแล้ว
                if ($current && in_array($current->choice_id, $ids, true)) {
                    continue;
                }

                $chosen = collect($offer['choices'])->first(fn ($c) => in_array($c['choice']->id, $ids, true));
                if ($current) {
                    $delta -= (float) $current->price;
                    $current->delete();
                }
                if ($chosen) {
                    $delta += $chosen['price'];
                    $this->store($passenger, [[...$chosen, 'group' => $offer['group']]]);
                }
            }
        }

        // นับหลังแก้ครบทุกคน — สลับตัวเลือกกันเองในใบเดียวกันต้องไม่ติดเพดาน
        $this->assertCapacity($offers, BookingPassengerOption::query()
            ->whereIn('booking_passenger_id', $passengers->modelKeys())
            ->whereNotNull('choice_id')
            ->pluck('choice_id')
            ->countBy()
            ->all());
        $this->syncTotal($booking);

        return round($delta, 2);
    }

    /** ผลรวมของใบจองอ่านจากแถวรายคนเสมอ — ลบ/ย้ายผู้เดินทางแล้วเรียกตัวนี้ */
    public function syncTotal(Booking $booking): void
    {
        $total = round((float) BookingPassengerOption::query()
            ->whereIn('booking_passenger_id', BookingPassenger::where('booking_id', $booking->id)->select('id'))
            ->sum('price'), 2);

        if (abs((float) $booking->options_total - $total) >= 0.01) {
            $booking->update(['options_total' => $total]);
        }
    }

    /** ลูกค้าย้ายรอบเอง — รอบใหม่ต้องยังรับตัวเลือกที่ถืออยู่ได้ (ราคาคงเดิม) */
    public function assertFits(Booking $booking, TripSchedule $target): void
    {
        $held = BookingPassengerOption::query()
            ->whereIn('booking_passenger_id', $booking->passengers->modelKeys())
            ->whereNotNull('choice_id')
            ->get();
        if ($held->isEmpty()) {
            return;
        }

        $offers = $this->offersFor(collect([$target]))->get($target->id, []);
        $open = collect($offers)->flatMap(fn ($o) => $o['choices'])->pluck('choice.id');
        $closed = $held->first(fn ($row) => ! $open->contains($row->choice_id));
        if ($closed) {
            throw new \Exception(__('รอบที่เลือกไม่มีตัวเลือก ":choice" ที่จองไว้ กรุณาเลือกรอบอื่น หรือติดต่อทีมงาน', [
                'choice' => $closed->present()['choice_name'],
            ]));
        }

        $this->assertCapacity($offers, $held->pluck('choice_id')->countBy()->all());
    }

    /**
     * ใครเลือกอะไรในรอบนี้ — ทีมงานใช้เตรียมตั๋ว/จับคู่คนขับเอทีวี คนในใบจองเดียวกัน
     * อยู่ติดกันเสมอ
     *
     * @param  list<string>  $statuses
     * @return list<array{group_id: int, name: string, choices: list<array<string, mixed>>, unanswered: list<array<string, mixed>>}>
     */
    public function roundSummary(TripSchedule $schedule, array $statuses = ['confirmed', 'completed']): array
    {
        $passengers = BookingPassenger::query()
            ->with(['options', 'booking:id,booking_ref,status'])
            ->whereHas('booking', fn ($q) => $q->where('schedule_id', $schedule->id)->whereIn('status', $statuses))
            ->orderBy('booking_id')
            ->orderBy('id')
            ->get();

        $offers = $this->offersFor(collect([$schedule]))->get($schedule->id, []);
        $rows = $passengers->flatMap->options;
        // กลุ่มที่ปิด/ลบไปแล้วแต่ยังมีคนเลือกไว้ ต้องยังเห็นอยู่
        $extraIds = $rows->pluck('group_id')->filter()->unique()
            ->diff(collect($offers)->pluck('group.id'));
        $groups = collect($offers)->pluck('group')->concat(
            $extraIds->isEmpty() ? [] : TripOptionGroup::withTrashed()->whereKey($extraIds->all())->get(),
        );
        $offered = collect($offers)->keyBy(fn ($o) => $o['group']->id);

        return $groups->map(function (TripOptionGroup $group) use ($passengers, $offered) {
            $person = fn (BookingPassenger $p) => [
                'passenger_id' => $p->id,
                'name' => trim(($p->title ? $p->title.' ' : '').$p->name),
                'nickname' => $p->nickname,
                'booking_ref' => $p->booking?->booking_ref,
                'status' => $p->booking?->status,
                'not_going' => $p->isNotGoing(),
            ];
            $picked = $passengers->map(fn ($p) => [$p, $p->options->firstWhere('group_id', $group->id)]);
            $choices = collect($offered->get($group->id)['choices'] ?? []);

            $rows = $choices->map(fn ($c) => [
                'choice_id' => $c['choice']->id,
                'name' => $c['choice']->name,
                'capacity' => $c['capacity'],
                'passengers' => $picked->filter(fn ($row) => $row[1]?->choice_id === $c['choice']->id)
                    ->map(fn ($row) => $person($row[0]))->values()->all(),
            ]);
            // ข้อที่ลบ/ปิดไปแล้ว ใช้ชื่อที่แช่ไว้ตอนจอง
            $gone = $picked
                ->filter(fn ($row) => $row[1] && ! $choices->contains(fn ($c) => $c['choice']->id === $row[1]->choice_id))
                ->groupBy(fn ($row) => $row[1]->choice_name)
                ->map(fn ($people, $name) => [
                    'choice_id' => $people->first()[1]->choice_id,
                    'name' => (string) $name,
                    'capacity' => null,
                    'passengers' => $people->map(fn ($row) => $person($row[0]))->values()->all(),
                ]);

            return [
                'group_id' => $group->id,
                'name' => $group->name,
                'choices' => $rows->concat($gone->values())
                    ->map(fn ($row) => [...$row, 'count' => collect($row['passengers'])->where('not_going', false)->count()])
                    ->values()->all(),
                'unanswered' => $picked->filter(fn ($row) => $row[1] === null)
                    ->map(fn ($row) => $person($row[0]))->values()->all(),
            ];
        })->values()->all();
    }

    // ─── หลังบ้าน ─────────────────────────────────────────────

    /** @return list<array<string, mixed>> กลุ่มทั้งหมดของทริป รวมที่ปิดอยู่ */
    public function forEditor(Trip $trip): array
    {
        return TripOptionGroup::with('choices')
            ->where('trip_id', $trip->id)
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->map(fn (TripOptionGroup $group) => [
                'id' => $group->id,
                'name' => $group->name,
                'description' => $group->description,
                'is_active' => $group->is_active,
                'choices' => $group->choices->map(fn (TripOptionChoice $choice) => [
                    'id' => $choice->id,
                    'name' => $choice->name,
                    'note' => $choice->note,
                    'price' => (float) $choice->price,
                    'capacity' => $choice->capacity,
                    'is_active' => $choice->is_active,
                ])->all(),
            ])->all();
    }

    /**
     * บันทึกทั้งชุดตามที่หน้าแอดมินส่งมา — แถวที่หายไปถูกลบแบบเก็บประวัติ ใบจองเก่ายัง
     * บอกได้ว่าเลือกอะไรไว้
     *
     * @param  list<array<string, mixed>>  $groups
     */
    public function save(Trip $trip, array $groups): void
    {
        DB::transaction(function () use ($trip, $groups) {
            $existing = TripOptionGroup::with('choices')->where('trip_id', $trip->id)->lockForUpdate()->get()->keyBy('id');
            $keptGroups = [];

            foreach (array_values($groups) as $groupOrder => $data) {
                $group = $existing->get((int) ($data['id'] ?? 0)) ?? new TripOptionGroup(['trip_id' => $trip->id]);
                $choices = $group->exists ? $group->choices->keyBy('id') : collect();
                $group->fill([
                    'name' => trim($data['name']),
                    'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
                    'is_active' => (bool) ($data['is_active'] ?? true),
                    'sort_order' => $groupOrder,
                ])->save();
                $keptGroups[] = $group->id;

                $keptChoices = [];
                foreach (array_values($data['choices']) as $order => $row) {
                    $choice = $choices->get((int) ($row['id'] ?? 0)) ?? new TripOptionChoice(['group_id' => $group->id]);
                    $choice->fill([
                        'name' => trim($row['name']),
                        'note' => filled($row['note'] ?? null) ? trim($row['note']) : null,
                        'price' => $row['price'] ?? 0,
                        'capacity' => filled($row['capacity'] ?? null) ? (int) $row['capacity'] : null,
                        'is_active' => (bool) ($row['is_active'] ?? true),
                        'sort_order' => $order,
                    ])->save();
                    $keptChoices[] = $choice->id;
                }
                $choices->except($keptChoices)->each->delete();
            }

            $existing->except($keptGroups)->each(function (TripOptionGroup $group) {
                $group->choices->each->delete();
                $group->delete();
            });
        });
    }

    /** @return array{groups: list<array<string, mixed>>, summary: list<array<string, mixed>>} */
    public function forSchedule(TripSchedule $schedule): array
    {
        $overrides = ScheduleOptionOverride::where('schedule_id', $schedule->id)->get()->keyBy('choice_id');
        $used = $this->usage([$schedule->id])->get($schedule->id, collect());
        $groups = TripOptionGroup::with(['choices' => fn ($q) => $q->where('is_active', true)])
            ->where('trip_id', $schedule->trip_id)
            ->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->filter(fn ($group) => $group->choices->isNotEmpty());

        return [
            'groups' => $groups->map(fn (TripOptionGroup $group) => [
                'id' => $group->id,
                'name' => $group->name,
                'choices' => $group->choices->map(fn (TripOptionChoice $choice) => [
                    'id' => $choice->id,
                    'name' => $choice->name,
                    'trip_price' => (float) $choice->price,
                    'trip_capacity' => $choice->capacity,
                    'price' => ($price = $overrides->get($choice->id)?->price) !== null ? (float) $price : null,
                    'capacity' => $overrides->get($choice->id)?->capacity,
                    'is_available' => $overrides->get($choice->id)?->is_available ?? true,
                    'used' => (int) $used->get($choice->id, 0),
                ])->all(),
            ])->values()->all(),
            'summary' => $this->roundSummary($schedule, ['pending', 'confirmed', 'completed']),
        ];
    }

    /** @param list<array<string, mixed>> $rows ค่าว่างทั้งแถว = กลับไปใช้ของทริป */
    public function saveSchedule(TripSchedule $schedule, array $rows): void
    {
        $valid = TripOptionChoice::whereHas('group', fn ($q) => $q->where('trip_id', $schedule->trip_id))->pluck('id');

        DB::transaction(function () use ($schedule, $rows, $valid) {
            foreach ($rows as $row) {
                $choiceId = (int) $row['choice_id'];
                if (! $valid->contains($choiceId)) {
                    continue;
                }
                $values = [
                    'price' => filled($row['price'] ?? null) ? $row['price'] : null,
                    'capacity' => filled($row['capacity'] ?? null) ? (int) $row['capacity'] : null,
                    'is_available' => (bool) ($row['is_available'] ?? true),
                ];
                $key = ['schedule_id' => $schedule->id, 'choice_id' => $choiceId];

                if ($values['price'] === null && $values['capacity'] === null && $values['is_available']) {
                    ScheduleOptionOverride::where($key)->get()->each->delete();
                } else {
                    ScheduleOptionOverride::updateOrCreate($key, $values);
                }
            }
        });
    }

    // ─── ภายใน ────────────────────────────────────────────────

    /**
     * ตัวเลือกที่เปิดให้เลือกจริงของแต่ละรอบ หลังทับค่าเฉพาะรอบแล้ว
     *
     * @param  Collection<int, TripSchedule>  $schedules
     * @return Collection<int, list<array{group: TripOptionGroup, choices: list<array{choice: TripOptionChoice, price: float, capacity: ?int, available: ?int}>}>>
     */
    private function offersFor(Collection $schedules, ?int $exceptBookingId = null): Collection
    {
        if ($schedules->isEmpty()) {
            return collect();
        }

        $groups = TripOptionGroup::with(['choices' => fn ($q) => $q->where('is_active', true)])
            ->whereIn('trip_id', $schedules->pluck('trip_id')->unique()->all())
            ->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->filter(fn ($group) => $group->choices->isNotEmpty())
            ->groupBy('trip_id');
        // ทริปส่วนใหญ่ไม่มีตัวเลือก — จบที่คิวรีเดียว
        if ($groups->isEmpty()) {
            return collect();
        }

        $scheduleIds = $schedules->pluck('id')->all();
        $overrides = ScheduleOptionOverride::whereIn('schedule_id', $scheduleIds)->get()
            ->groupBy('schedule_id')->map->keyBy('choice_id');
        $limited = $groups->flatten(1)->flatMap->choices->contains(fn ($c) => $c->capacity !== null)
            || $overrides->flatten(1)->contains(fn ($o) => $o->capacity !== null);
        $usage = $limited ? $this->usage($scheduleIds, $exceptBookingId) : collect();

        return $schedules->mapWithKeys(function (TripSchedule $schedule) use ($groups, $overrides, $usage) {
            $mine = $overrides->get($schedule->id, collect());
            $used = $usage->get($schedule->id, collect());

            $offers = $groups->get($schedule->trip_id, collect())
                ->map(fn (TripOptionGroup $group) => [
                    'group' => $group,
                    'choices' => $group->choices
                        ->filter(fn ($choice) => $mine->get($choice->id)?->is_available ?? true)
                        ->map(function (TripOptionChoice $choice) use ($mine, $used) {
                            $override = $mine->get($choice->id);
                            $capacity = $override?->capacity ?? $choice->capacity;

                            return [
                                'choice' => $choice,
                                'price' => (float) ($override?->price ?? $choice->price),
                                'capacity' => $capacity,
                                'available' => $capacity === null
                                    ? null
                                    : max(0, $capacity - (int) $used->get($choice->id, 0)),
                            ];
                        })->values()->all(),
                ])
                ->filter(fn ($offer) => $offer['choices'] !== [])
                ->values()->all();

            return [$schedule->id => $offers];
        });
    }

    /** @return Collection<int, Collection<int, int>> schedule_id => (choice_id => จำนวนคน) */
    private function usage(array $scheduleIds, ?int $exceptBookingId = null): Collection
    {
        return DB::table('booking_passenger_options as o')
            ->join('booking_passengers as p', 'p.id', '=', 'o.booking_passenger_id')
            ->join('bookings as b', 'b.id', '=', 'p.booking_id')
            ->whereIn('b.schedule_id', $scheduleIds)
            ->whereIn('b.status', self::HOLDING)
            ->whereNotNull('o.choice_id')
            ->when($exceptBookingId, fn ($q) => $q->where('b.id', '!=', $exceptBookingId))
            ->groupBy('b.schedule_id', 'o.choice_id')
            ->selectRaw('b.schedule_id, o.choice_id, COUNT(*) as used')
            ->get()
            ->groupBy('schedule_id')
            ->map(fn ($rows) => $rows->pluck('used', 'choice_id'));
    }

    /** @param array<int, int> $wanted choice_id => จำนวนคนที่ขอ */
    private function assertCapacity(array $offers, array $wanted): void
    {
        foreach ($offers as $offer) {
            foreach ($offer['choices'] as $row) {
                $need = $wanted[$row['choice']->id] ?? 0;
                if ($need === 0 || $row['available'] === null || $row['available'] >= $need) {
                    continue;
                }

                throw new \Exception($row['available'] === 0
                    ? __('":choice" เต็มแล้วในรอบนี้ กรุณาเลือกตัวเลือกอื่น', ['choice' => $row['choice']->tr('name')])
                    : __('":choice" รอบนี้เหลือ :left ที่ กรุณาเลือกใหม่', [
                        'choice' => $row['choice']->tr('name'),
                        'left' => $row['available'],
                    ]));
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function present(array $offers): array
    {
        return array_map(fn ($offer) => [
            'id' => $offer['group']->id,
            'name' => $offer['group']->tr('name'),
            'description' => $offer['group']->tr('description'),
            'choices' => array_map(fn ($row) => [
                'id' => $row['choice']->id,
                'name' => $row['choice']->tr('name'),
                'note' => $row['choice']->tr('note'),
                // บวกเพิ่มต่อคนจากค่าทริป
                'price' => $row['price'],
                // null = ไม่จำกัดจำนวน
                'available' => $row['available'],
                'is_sold_out' => $row['available'] === 0,
            ], $offer['choices']),
        ], $offers);
    }

    /** @return list<int> */
    private function ids(mixed $value): array
    {
        return array_values(array_unique(array_map('intval', array_filter((array) $value, 'is_numeric'))));
    }
}
