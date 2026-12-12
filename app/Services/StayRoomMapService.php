<?php

namespace App\Services;

use App\Models\Stay;
use App\Models\StayBooking;
use App\Models\StayBookingRoom;
use App\Models\StayRoom;
use App\Models\StayRoomClosure;
use App\Models\StayRoomNight;
use App\Models\StayRoomType;
use App\Support\MediaDisk;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ผังห้องจากมุมสูง + เลือกห้องเองแบบเลือกที่นั่งในรถ
 *
 * กติกา:
 * - ราคา/จำนวนคนยังอยู่ที่แบบห้อง ห้องจริง (StayRoom) แค่บอกว่า "ห้องไหน" และอยู่ตรงไหนบนผัง
 * - แบบห้องที่มีห้องจริงเปิดขาย units = จำนวนห้องนั้นเสมอ (syncUnits) และ closed_units ของคืนหนึ่ง
 *   = จำนวนห้องที่ปิดคืนนั้น (stay_room_closures) ระบบนับห้องว่างแบบเดิม (StayAvailabilityService)
 *   จึงยังถูกต้อง ใบจองเก่าที่ไม่ได้ระบุห้องก็ยังกันจำนวนห้องไว้เหมือนเดิม
 * - ห้องหนึ่งห้องว่างในช่วงที่เลือก = ไม่มีใบที่ถือห้อง (StayAvailabilityService::holdingQuery)
 *   ระบุห้องนี้ไว้ และไม่ได้ถูกปิดในคืนใดคืนหนึ่งของช่วง
 * - คำขอจอง (โหมดส่งคำขอ) ไม่กันห้องเหมือนเดิม ตอนยืนยันถ้าห้องที่ขอถูกจองไปแล้ว ระบบจัดห้องว่าง
 *   แบบเดียวกันให้แทน (resolveForApproval)
 * - ไม่ระบุห้องมา (แอปรุ่นเก่า) = ระบบเลือกห้องว่างตามลำดับบนผังให้
 */
class StayRoomMapService
{
    public const STATUS_FREE = 'free';

    public const STATUS_BOOKED = 'booked';

    public const STATUS_CLOSED = 'closed';

    // ── ผังสำหรับลูกค้า / หลังบ้าน ─────────────────────────────────────

    /**
     * ผังที่ลูกค้าเห็น — null = ที่พักนี้ไม่มีผัง (เลือกแบบห้องอย่างเดียวแบบเดิม)
     * มีเฉพาะห้องที่เปิดขายของแบบห้องที่เปิดขาย
     *
     * @return array<string, mixed>|null
     */
    public function present(Stay $stay): ?array
    {
        $types = $stay->relationLoaded('roomTypes') ? $stay->roomTypes : $stay->roomTypes()->get();
        $activeTypeIds = $types->where('is_active', true)->pluck('id')->all();

        $rooms = $this->roomsOf($stay)
            ->where('is_active', true)
            ->whereIn('room_type_id', $activeTypeIds)
            ->values();

        if ($rooms->isEmpty()) {
            return null;
        }

        return $this->mapShell($stay, translate: true) + [
            'rooms' => $rooms->map(fn (StayRoom $r) => $this->presentRoom($r, translate: true))->all(),
        ];
    }

    /**
     * ผังทั้งหมดในมุมหลังบ้าน — ห้องที่ปิดขายด้วย พร้อม path รูปพื้นหลังดิบ
     *
     * @return array<string, mixed>
     */
    public function presentAdmin(Stay $stay): array
    {
        return $this->mapShell($stay, translate: false) + [
            'image_raw' => $stay->room_map['image'] ?? null,
            'rooms' => $this->roomsOf($stay)->map(fn (StayRoom $r) => $this->presentRoom($r, translate: false) + [
                'is_active' => (bool) $r->is_active,
                'sort_order' => (int) $r->sort_order,
            ])->values()->all(),
            'landmark_kinds' => self::landmarkKinds(),
            'max_rooms' => (int) config('stays.map_max_rooms', 80),
        ];
    }

    /** @return array<int, array{key: string, label: string, icon: string}> */
    public static function landmarkKinds(): array
    {
        return collect((array) config('stays.map_landmarks', []))
            ->map(fn ($v, $k) => ['key' => $k, 'label' => __($v[0]), 'icon' => $v[1]])
            ->values()
            ->all();
    }

    /** แบบห้องนี้มีห้องจริงบนผังที่เปิดขายไหม — มี = ลูกค้าเลือกห้องเองได้ */
    public function typeUsesMap(StayRoomType $type): bool
    {
        return StayRoom::where('room_type_id', $type->id)->where('is_active', true)->exists();
    }

    // ── ห้องว่างรายห้อง ──────────────────────────────────────────────

    /**
     * สถานะของทุกห้องบนผังในช่วงที่เลือก (ห้องที่เปิดขายเท่านั้น)
     *
     * @return array<int, array{id: int, room_type_id: int, status: string}>
     */
    public function statuses(Stay $stay, string $checkIn, string $checkOut, ?int $exceptBookingId = null): array
    {
        $rooms = StayRoom::where('stay_id', $stay->id)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        if ($rooms->isEmpty()) {
            return [];
        }

        $taken = $this->takenRooms($rooms->pluck('id')->all(), $checkIn, $checkOut, $exceptBookingId);

        return $rooms->map(fn (StayRoom $r) => [
            'id' => $r->id,
            'room_type_id' => $r->room_type_id,
            'status' => $taken[$r->id] ?? self::STATUS_FREE,
        ])->values()->all();
    }

    /**
     * ห้องที่ไม่ว่างในช่วง [checkIn, checkOut) — มีใบจองถือ หรือเจ้าของปิดไว้
     *
     * @param  array<int, int>  $roomIds
     * @return array<int, string> room id => booked | closed
     */
    public function takenRooms(array $roomIds, string $checkIn, string $checkOut, ?int $exceptBookingId = null): array
    {
        if ($roomIds === [] || $checkOut <= $checkIn) {
            return [];
        }
        $lastNight = CarbonImmutable::parse($checkOut)->subDay()->toDateString();

        $out = [];
        StayRoomClosure::whereIn('stay_room_id', $roomIds)
            ->whereBetween('night', [$checkIn, $lastNight])
            ->distinct()
            ->pluck('stay_room_id')
            ->each(function ($id) use (&$out) {
                $out[(int) $id] = self::STATUS_CLOSED;
            });

        // ใบที่ถือห้องสำคัญกว่าการปิด — เจ้าของเห็นว่ามีแขกอยู่ ไม่ใช่แค่ "ปิด"
        StayBookingRoom::query()
            ->whereIn('stay_room_id', $roomIds)
            ->whereIn('stay_booking_id', StayAvailabilityService::holdingQuery($checkIn, $lastNight, $exceptBookingId)->select('id'))
            ->pluck('stay_room_id')
            ->each(function ($id) use (&$out) {
                $out[(int) $id] = self::STATUS_BOOKED;
            });

        return $out;
    }

    /**
     * ห้องที่ใบนี้จะถือ — ลูกค้าเลือกมาเอง (ตรวจว่าว่างจริง) หรือระบบเลือกห้องว่างตามลำดับบนผังให้
     * เรียกใต้ lock ของแบบห้อง (StayBookingService ล็อกแถวแบบห้องไว้แล้ว)
     *
     * @param  array<int, int|string>|null  $roomIds
     * @return Collection<int, StayRoom>
     *
     * @throws \Exception
     */
    public function resolveRooms(StayRoomType $type, ?array $roomIds, int $units, string $checkIn, string $checkOut, ?int $exceptBookingId = null): Collection
    {
        $rooms = StayRoom::where('room_type_id', $type->id)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        $taken = $this->takenRooms($rooms->pluck('id')->all(), $checkIn, $checkOut, $exceptBookingId);

        if ($roomIds !== null && $roomIds !== []) {
            $ids = collect($roomIds)->map(fn ($id) => (int) $id)->unique()->values();
            $chosen = $rooms->whereIn('id', $ids->all())->values();

            if ($chosen->count() !== $ids->count()) {
                throw new \Exception(__('ห้องที่เลือกไม่ได้อยู่ในแบบห้อง :type หรือปิดการขายไปแล้ว กรุณาเลือกใหม่', ['type' => $type->tr('name')]));
            }

            $busy = $chosen->filter(fn (StayRoom $r) => isset($taken[$r->id]));
            if ($busy->isNotEmpty()) {
                throw new \Exception(__('ห้อง :rooms เพิ่งถูกจองหรือปิดในวันที่เลือก กรุณาเลือกห้องอื่นบนผัง', [
                    'rooms' => $busy->map(fn (StayRoom $r) => $r->tr('name'))->implode(', '),
                ]));
            }

            return $chosen;
        }

        $free = $rooms->reject(fn (StayRoom $r) => isset($taken[$r->id]))->values();
        if ($free->count() < $units) {
            throw new \Exception($free->isEmpty()
                ? __('ห้องนี้เต็มในวันที่เลือกแล้ว ลองเปลี่ยนวันหรือเลือกห้องอื่นนะครับ')
                : __('ห้องนี้เหลือว่างแค่ :free ห้องในวันที่เลือก', ['free' => $free->count()]));
        }

        return $free->take($units)->values();
    }

    /**
     * ตอนยืนยันคำขอ — ห้องที่แขกขอยังว่างก็ใช้ห้องเดิม ห้องไหนถูกจองไปแล้วจัดห้องว่างแบบเดียวกันให้แทน
     *
     * @return array{rooms: Collection<int, StayRoom>, changed: bool}
     *
     * @throws \Exception ห้องแบบนี้ว่างไม่พอแล้ว
     */
    public function resolveForApproval(StayBooking $booking, StayRoomType $type): array
    {
        $checkIn = $booking->check_in->toDateString();
        $checkOut = $booking->check_out->toDateString();
        $rooms = StayRoom::where('room_type_id', $type->id)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        $taken = $this->takenRooms($rooms->pluck('id')->all(), $checkIn, $checkOut, $booking->id);

        $wanted = $booking->bookingRooms()->pluck('stay_room_id')->filter()->map(fn ($id) => (int) $id)->all();
        $keep = $rooms->filter(fn (StayRoom $r) => in_array($r->id, $wanted, true) && ! isset($taken[$r->id]))->values();
        $need = (int) $booking->units - $keep->count();

        if ($need <= 0) {
            return ['rooms' => $keep->take((int) $booking->units)->values(), 'changed' => false];
        }

        $spare = $rooms->reject(fn (StayRoom $r) => isset($taken[$r->id]) || $keep->contains('id', $r->id))->values();
        if ($spare->count() < $need) {
            throw new \Exception('ห้องในวันนั้นเต็มแล้ว (มีใบอื่นจองไปก่อน) กรุณาปฏิเสธคำขอนี้แทน');
        }

        return ['rooms' => $keep->concat($spare->take($need))->values(), 'changed' => $wanted !== []];
    }

    /**
     * ผูกห้องกับใบจอง (แทนที่ของเดิมทั้งหมด)
     *
     * @param  Collection<int, StayRoom>  $rooms
     */
    public function assign(StayBooking $booking, Collection $rooms): void
    {
        StayBookingRoom::where('stay_booking_id', $booking->id)->delete();
        foreach ($rooms as $room) {
            StayBookingRoom::create([
                'stay_booking_id' => $booking->id,
                'stay_room_id' => $room->id,
                'room_label' => $room->name,
            ]);
        }
        $booking->unsetRelation('bookingRooms');
    }

    /**
     * ห้องทุกห้องของแบบห้องของใบนี้ พร้อมสถานะในวันของใบนี้ — ใช้ตอนเจ้าของ/ทีมงานย้ายห้อง
     *
     * @return array<int, array{id: int, name: string, status: string, current: bool}>
     */
    public function roomOptions(StayBooking $booking): array
    {
        if (! $booking->room_type_id) {
            return [];
        }

        $rooms = StayRoom::where('room_type_id', $booking->room_type_id)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        $taken = $this->takenRooms($rooms->pluck('id')->all(), $booking->check_in->toDateString(), $booking->check_out->toDateString(), $booking->id);
        $current = $booking->bookingRooms()->pluck('stay_room_id')->filter()->map(fn ($id) => (int) $id)->all();

        return $rooms->map(fn (StayRoom $r) => [
            'id' => $r->id,
            'name' => $r->name,
            'status' => $taken[$r->id] ?? self::STATUS_FREE,
            'current' => in_array($r->id, $current, true),
        ])->values()->all();
    }

    // ── ปิดห้องรายห้อง ───────────────────────────────────────────────

    /**
     * ตั้งห้องที่ปิดของทุกคืนในช่วง [from, to] ให้เป็นชุด $roomIds พอดี (ว่าง = เปิดทุกห้อง)
     * แล้วเขียน closed_units ของคืนนั้น = จำนวนห้องที่ปิด ให้การนับห้องว่างแบบเดิมตรงกัน
     *
     * @param  array<int, int|string>  $roomIds
     *
     * @throws \Exception ห้องที่จะปิดมีแขกจองอยู่
     */
    public function setClosures(StayRoomType $type, string $from, string $to, array $roomIds): int
    {
        $rooms = StayRoom::where('room_type_id', $type->id)->where('is_active', true)->get()->keyBy('id');
        $ids = collect($roomIds)->map(fn ($id) => (int) $id)->unique()->filter(fn ($id) => $rooms->has($id))->values()->all();

        $checkOut = CarbonImmutable::parse($to)->addDay()->toDateString();
        $booked = collect($this->takenRooms($ids, $from, $checkOut))->filter(fn ($s) => $s === self::STATUS_BOOKED)->keys();
        if ($booked->isNotEmpty()) {
            throw new \Exception('ห้อง '.$booked->map(fn ($id) => $rooms[$id]->name)->implode(', ').' มีแขกจองอยู่ในช่วงนั้น ย้ายแขกไปห้องอื่นก่อนแล้วค่อยปิดห้องนะครับ');
        }

        $count = 0;
        DB::transaction(function () use ($type, $rooms, $ids, $from, $to, &$count) {
            foreach (CarbonPeriod::create($from, $to) as $day) {
                $night = $day->toDateString();
                StayRoomClosure::whereIn('stay_room_id', $rooms->keys()->all())->where('night', $night)
                    ->whereNotIn('stay_room_id', $ids ?: [0])
                    ->delete();
                foreach ($ids as $id) {
                    StayRoomClosure::firstOrCreate(['stay_room_id' => $id, 'night' => $night]);
                }
                $this->writeClosedUnits($type, $night, count($ids));
                $count++;
            }
        });

        return $count;
    }

    /**
     * ห้องที่ปิดรายคืนของแบบห้องหนึ่ง — ปฏิทินของเจ้าของ/หลังบ้าน
     *
     * @return array<string, array<int, int>> night => room ids
     */
    public function closuresByNight(StayRoomType $type, string $from, string $to): array
    {
        return StayRoomClosure::query()
            ->whereIn('stay_room_id', StayRoom::where('room_type_id', $type->id)->where('is_active', true)->select('id'))
            ->whereBetween('night', [$from, $to])
            ->get(['stay_room_id', 'night'])
            ->groupBy(fn (StayRoomClosure $c) => $c->night->toDateString())
            ->map(fn ($rows) => $rows->pluck('stay_room_id')->map(fn ($id) => (int) $id)->values()->all())
            ->all();
    }

    /**
     * ห้องที่ใบจองถือรายคืน — ปฏิทินบอกว่าห้องไหนมีแขก
     *
     * @return array<string, array<int, int>> night => room ids
     */
    public function bookedByNight(StayRoomType $type, string $from, string $to): array
    {
        $rows = StayBookingRoom::query()
            ->join('stay_bookings', 'stay_bookings.id', '=', 'stay_booking_rooms.stay_booking_id')
            ->whereIn('stay_booking_rooms.stay_booking_id', StayAvailabilityService::holdingQuery($from, $to)->where('room_type_id', $type->id)->select('id'))
            ->whereNotNull('stay_booking_rooms.stay_room_id')
            ->get(['stay_booking_rooms.stay_room_id', 'stay_bookings.check_in', 'stay_bookings.check_out']);

        $out = [];
        foreach ($rows as $row) {
            $in = CarbonImmutable::parse($row->check_in)->toDateString();
            $last = CarbonImmutable::parse($row->check_out)->subDay()->toDateString();
            foreach (CarbonPeriod::create(max($in, $from), min($last, $to)) as $day) {
                $out[$day->toDateString()][] = (int) $row->stay_room_id;
            }
        }

        return $out;
    }

    // ── หลังบ้าน: บันทึกผัง ──────────────────────────────────────────

    /**
     * บันทึกผังทั้งชุดในครั้งเดียว — ห้องที่ไม่ได้ส่งมาถูกลบ (ห้องที่มีแขกจองอยู่ลบ/ปิดไม่ได้)
     *
     * @param  array{image?: ?string, aspect?: float|int|string|null, landmarks?: array, rooms?: array}  $data
     *
     * @throws \Exception
     */
    public function saveMap(Stay $stay, array $data): void
    {
        $types = $stay->roomTypes()->get()->keyBy('id');
        $existing = StayRoom::where('stay_id', $stay->id)->get()->keyBy('id');
        $incoming = collect($data['rooms'] ?? []);

        if ($incoming->count() > (int) config('stays.map_max_rooms', 80)) {
            throw new \Exception('ผังหนึ่งมีห้องได้ไม่เกิน '.config('stays.map_max_rooms', 80).' ห้อง');
        }

        $names = $incoming->map(fn ($r) => mb_strtolower(trim((string) ($r['name'] ?? ''))));
        if ($names->contains('')) {
            throw new \Exception('ตั้งชื่อห้องบนผังให้ครบทุกห้อง เช่น A1, บ้านริมน้ำ 2');
        }
        $dupe = $names->duplicates()->first();
        if ($dupe !== null) {
            throw new \Exception('ชื่อห้อง "'.$dupe.'" ซ้ำกัน ตั้งชื่อห้องบนผังไม่ให้ซ้ำกันนะครับ');
        }

        foreach ($incoming as $row) {
            if (! $types->has((int) ($row['room_type_id'] ?? 0))) {
                throw new \Exception('ห้อง "'.($row['name'] ?? '').'" ยังไม่ได้เลือกแบบห้อง');
            }
            if (! empty($row['id']) && ! $existing->has((int) $row['id'])) {
                throw new \Exception('ห้องบนผังไม่ตรงกับที่บันทึกไว้ กรุณาโหลดหน้าใหม่');
            }
        }

        // ห้องที่จะหาย/ปิดขาย/ย้ายแบบ — ต้องไม่มีแขกที่ยังไม่เข้าพักถือห้องนั้นอยู่
        $today = now('Asia/Bangkok')->toDateString();
        $keptIds = $incoming->pluck('id')->filter()->map(fn ($id) => (int) $id);
        $leaving = $existing->keys()->diff($keptIds)->values();
        foreach ($incoming as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id && $existing->has($id)) {
                $old = $existing[$id];
                $off = isset($row['is_active']) && ! $row['is_active'] && $old->is_active;
                if ($off || (int) $row['room_type_id'] !== $old->room_type_id) {
                    $leaving->push($id);
                }
            }
        }
        if ($leaving->isNotEmpty()) {
            $busy = StayBookingRoom::query()
                ->whereIn('stay_room_id', $leaving->all())
                ->whereHas('booking', fn ($q) => $q->whereIn('status', StayBooking::OPEN_STATUSES)->where('check_out', '>', $today))
                ->pluck('stay_room_id')
                ->unique();
            if ($busy->isNotEmpty()) {
                throw new \Exception('ห้อง '.$busy->map(fn ($id) => $existing[$id]->name)->implode(', ')
                    .' มีแขกจองอยู่ ย้ายแขกไปห้องอื่นก่อน (หน้าใบจองที่พัก › ย้ายห้อง) แล้วค่อยลบ ปิดขาย หรือเปลี่ยนแบบห้อง');
            }
        }

        DB::transaction(function () use ($stay, $data, $incoming, $existing, $keptIds, $types, $today) {
            $stay->update(['room_map' => [
                'image' => filled($data['image'] ?? null) ? (string) $data['image'] : null,
                'aspect' => self::clampAspect($data['aspect'] ?? null),
                'landmarks' => collect($data['landmarks'] ?? [])->take(40)->map(fn ($l) => [
                    'kind' => array_key_exists((string) ($l['kind'] ?? ''), (array) config('stays.map_landmarks', [])) ? (string) $l['kind'] : 'info',
                    'label' => mb_substr(trim((string) ($l['label'] ?? '')), 0, 60),
                    'x' => self::clampGrid($l['x'] ?? 0),
                    'y' => self::clampGrid($l['y'] ?? 0),
                ])->values()->all(),
            ]]);

            StayRoom::where('stay_id', $stay->id)->whereNotIn('id', $keptIds->all() ?: [0])->delete();

            foreach ($incoming->values() as $i => $row) {
                $attrs = [
                    'stay_id' => $stay->id,
                    'room_type_id' => (int) $row['room_type_id'],
                    'name' => mb_substr(trim((string) $row['name']), 0, 60),
                    'x' => self::clampGrid($row['x'] ?? 0),
                    'y' => self::clampGrid($row['y'] ?? 0),
                    'w' => max(20, self::clampGrid($row['w'] ?? 120)),
                    'h' => max(20, self::clampGrid($row['h'] ?? 90)),
                    'rotation' => max(-180, min(180, (int) ($row['rotation'] ?? 0))),
                    'shape' => in_array($row['shape'] ?? 'rect', StayRoom::SHAPES, true) ? ($row['shape'] ?? 'rect') : 'rect',
                    'note' => filled($row['note'] ?? null) ? mb_substr(trim((string) $row['note']), 0, 200) : null,
                    'is_active' => (bool) ($row['is_active'] ?? true),
                    'sort_order' => $i,
                ];
                $id = (int) ($row['id'] ?? 0);
                if ($id && $existing->has($id)) {
                    $existing[$id]->update($attrs);
                } else {
                    StayRoom::create($attrs);
                }
            }

            // ห้องที่ปิดขาย/ย้ายแบบ — ล้างการปิดห้องในอนาคตที่ค้างอยู่ แล้วนับห้องใหม่ทุกแบบ
            StayRoomClosure::query()
                ->where('night', '>=', $today)
                ->whereIn('stay_room_id', StayRoom::where('stay_id', $stay->id)->where('is_active', false)->select('id'))
                ->delete();

            foreach ($types as $type) {
                $this->syncUnits($type);
                $this->resyncClosedUnits($type, $today);
            }
        });
    }

    /**
     * units ของแบบห้อง = จำนวนห้องจริงที่เปิดขาย (แบบห้องที่ไม่มีห้องบนผังไม่แตะ)
     */
    public function syncUnits(StayRoomType $type): void
    {
        $count = StayRoom::where('room_type_id', $type->id)->where('is_active', true)->count();
        if ($count > 0 && (int) $type->units !== $count) {
            $type->update(['units' => $count]);
        }
    }

    /** closed_units ของทุกคืนตั้งแต่ $from ที่มีการปิดรายห้อง = จำนวนห้องที่ปิดจริง */
    public function resyncClosedUnits(StayRoomType $type, string $from): void
    {
        $roomIds = StayRoom::where('room_type_id', $type->id)->where('is_active', true)->pluck('id');
        $counts = StayRoomClosure::whereIn('stay_room_id', $roomIds->all() ?: [0])
            ->where('night', '>=', $from)
            ->get(['night'])
            ->countBy(fn (StayRoomClosure $c) => $c->night->toDateString());

        // คืนที่เคยปิดรายห้องแต่ตอนนี้ไม่เหลือห้องที่ปิดแล้ว (ห้องถูกลบ/ปิดขาย)
        if ($roomIds->isNotEmpty()) {
            StayRoomNight::where('room_type_id', $type->id)->where('night', '>=', $from)->where('closed_units', '>', 0)
                ->get(['night'])
                ->each(function (StayRoomNight $n) use (&$counts) {
                    $night = $n->night->toDateString();
                    if (! $counts->has($night)) {
                        $counts[$night] = 0;
                    }
                });
        }

        foreach ($counts as $night => $count) {
            $this->writeClosedUnits($type, $night, (int) $count);
        }
    }

    // ── ภายใน ──────────────────────────────────────────────────────

    private function writeClosedUnits(StayRoomType $type, string $night, int $closed): void
    {
        $row = StayRoomNight::firstOrNew(['room_type_id' => $type->id, 'night' => $night]);
        $row->closed_units = $closed;
        if ($closed === 0 && $row->price_override === null) {
            if ($row->exists) {
                $row->delete();
            }

            return;
        }
        $row->save();
    }

    /** @return Collection<int, StayRoom> */
    private function roomsOf(Stay $stay): Collection
    {
        return $stay->relationLoaded('rooms') ? $stay->rooms : $stay->rooms()->get();
    }

    /** @return array<string, mixed> */
    private function mapShell(Stay $stay, bool $translate): array
    {
        $map = (array) ($stay->room_map ?? []);
        $kinds = (array) config('stays.map_landmarks', []);
        $landmarks = collect($map['landmarks'] ?? [])->values();
        $labels = Stay::roomMapLabels($map);
        $translated = $translate ? (array) $stay->tr('room_map', $labels) : $labels;

        return [
            'image' => MediaDisk::url($map['image'] ?? null),
            'aspect' => self::clampAspect($map['aspect'] ?? null),
            'grid' => StayRoom::GRID,
            'landmarks' => $landmarks->map(function ($l, $i) use ($kinds, $translated) {
                $kind = isset($kinds[$l['kind'] ?? '']) ? $l['kind'] : 'info';
                $label = trim((string) ($translated[$i] ?? $l['label'] ?? ''));

                return [
                    'kind' => $kind,
                    'icon' => $kinds[$kind][1] ?? 'location_on',
                    'label' => $label !== '' ? $label : __($kinds[$kind][0] ?? ''),
                    'x' => (int) ($l['x'] ?? 0),
                    'y' => (int) ($l['y'] ?? 0),
                ];
            })->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentRoom(StayRoom $r, bool $translate): array
    {
        return [
            'id' => $r->id,
            'room_type_id' => $r->room_type_id,
            'name' => $translate ? $r->tr('name') : $r->name,
            'x' => $r->x,
            'y' => $r->y,
            'w' => $r->w,
            'h' => $r->h,
            'rotation' => $r->rotation,
            'shape' => $r->shape,
            'note' => $translate ? $r->tr('note') : $r->note,
        ];
    }

    private static function clampGrid(mixed $v): int
    {
        return max(0, min(StayRoom::GRID, (int) round((float) $v)));
    }

    /** ความกว้าง ÷ ความสูงของผัง — 0.5 (แนวตั้ง) ถึง 3 (แนวนอนยาว) */
    private static function clampAspect(mixed $v): float
    {
        $v = (float) $v;

        return round($v > 0 ? max(0.5, min(3.0, $v)) : 1.5, 3);
    }
}
