<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingRentalOrder;
use App\Models\TripSchedule;
use App\Support\ThaiDate;
use App\Support\TripRentalItems;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ใบเตรียมของต่อรอบเดินทาง
 *
 * ลูกค้าเช่าเป็น "รายการ" (ชุดเต็นท์ 2 ชุด) แต่คนที่ไปหยิบของในโกดังต้องการ
 * "ชิ้น" (เต็นท์ 2 · ถุงนอน 2 · แผ่นรองนอน 2) เพราะของวางแยกชั้นกัน บริการนี้จึง
 * คืนสองมุมพร้อมกัน: รายการตามที่ลูกค้าเช่า และรายการที่แตกเป็นชิ้นแล้ว
 *
 * ส่วนประกอบของชุดอ่านจาก `rental_items[].parts` ของทริป ณ ปัจจุบัน ไม่ใช่
 * snapshot บนการจอง — ต่างจากราคาโดยตั้งใจ: ราคาต้องเป็นราคาที่ตกลงกันวันจอง
 * แต่ "ชุดเต็นท์ประกอบด้วยอะไร" คือของที่อยู่ในโกดังวันนี้ แก้ที่ทริปครั้งเดียว
 * รอบที่ยังไม่ออกเดินทางต้องได้รายการใหม่ทั้งหมด ถ้าอุปกรณ์ชิ้นนั้นถูกถอดออกจาก
 * ทริปไปแล้ว ค่อยถอยไปใช้ส่วนประกอบที่แช่ไว้บนการจอง
 */
class RentalPickListService
{
    /** สถานะการจองที่ถือว่าต้องเตรียมของจริง */
    public const LIVE_STATUSES = ['confirmed', 'completed'];

    /**
     * รอบที่มีคนเช่าอุปกรณ์ — ตั้งต้นเฉพาะรอบที่ยังไม่ออกเดินทาง
     *
     * @return array<int, array<string, mixed>>
     */
    public function schedules(bool $includePast = false): array
    {
        $today = now('Asia/Bangkok')->toDateString();
        $rentalTotals = $this->rentalTotals();

        if ($rentalTotals->isEmpty()) {
            return [];
        }

        $schedules = TripSchedule::with('trip')
            ->whereIn('id', $rentalTotals->keys())
            ->when(! $includePast, fn ($q) => $q->whereDate('departure_date', '>=', $today))
            ->orderBy('departure_date')
            ->get();

        return $this->rows($schedules, $rentalTotals);
    }

    /**
     * รายการรอบของคนจัดของ — `upcoming` คือรอบที่ยังไม่ออก (ใกล้สุดก่อน, ทั้งหมด)
     * `past` คือรอบที่ออกไปแล้ว ล่าสุดก่อน แบ่งหน้า — เดิมรอบหายไปทันทีที่พ้นวัน
     * คนจัดของเลยย้อนดูไม่ได้ว่ารอบที่แล้วจัดอะไรไป ตอนของกลับมาไม่ครบ
     *
     * @return array{schedules: array<int, array<string, mixed>>, has_more: bool}
     */
    public function packerSchedules(string $scope = 'upcoming', int $page = 1, int $perPage = 20): array
    {
        $today = now('Asia/Bangkok')->toDateString();
        $rentalTotals = $this->rentalTotals();

        if ($rentalTotals->isEmpty()) {
            return ['schedules' => [], 'has_more' => false];
        }

        $query = TripSchedule::with('trip')->whereIn('id', $rentalTotals->keys());

        if ($scope !== 'past') {
            $schedules = $query->whereDate('departure_date', '>=', $today)
                ->orderBy('departure_date')
                ->orderBy('id')
                ->get();

            return ['schedules' => $this->packerRows($schedules, $rentalTotals), 'has_more' => false];
        }

        $page = max(1, $page);
        $schedules = $query->whereDate('departure_date', '<', $today)
            ->orderByDesc('departure_date')
            ->orderByDesc('id')
            ->skip(($page - 1) * $perPage)
            ->take($perPage + 1)
            ->get();

        return [
            'schedules' => $this->packerRows($schedules->take($perPage), $rentalTotals),
            'has_more' => $schedules->count() > $perPage,
        ];
    }

    /** ใบจองที่เช่าอุปกรณ์ ต่อรอบ — ตัวนับเดียวกับใบเตรียมของ */
    private function rentalTotals(): Collection
    {
        return Booking::query()
            ->whereIn('status', self::LIVE_STATUSES)
            ->where('rentals_total', '>', 0)
            ->selectRaw('schedule_id, COUNT(*) as bookings, SUM(rentals_total) as revenue')
            ->groupBy('schedule_id')
            ->get()
            ->keyBy('schedule_id');
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(Collection $schedules, Collection $rentalTotals): array
    {
        $today = now('Asia/Bangkok')->toDateString();

        return $schedules
            ->map(fn (TripSchedule $s) => [
                'id' => $s->id,
                'trip_title' => $s->trip?->title,
                'departure_date' => $s->departure_date?->toDateString(),
                'departure_date_thai' => ThaiDate::full($s->departure_date),
                'is_past' => $s->departure_date?->toDateString() < $today,
                'bookings_with_rentals' => (int) ($rentalTotals[$s->id]->bookings ?? 0),
                'rentals_revenue' => (float) ($rentalTotals[$s->id]->revenue ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * แถวฉบับคนจัดของ: ไม่มีรายได้ แต่บอกว่ารอบนี้มีคนเช่าเพิ่มหลังจองกี่ครั้ง
     * ล่าสุดเมื่อไร — ของที่สั่งหลังจัดถุงไปแล้วต้องเห็นได้จากหน้ารายการเลย
     *
     * @return array<int, array<string, mixed>>
     */
    private function packerRows(Collection $schedules, Collection $rentalTotals): array
    {
        $additions = $schedules->isEmpty() ? collect() : BookingRentalOrder::query()
            ->join('bookings', 'bookings.id', '=', 'booking_rental_orders.booking_id')
            ->whereIn('bookings.schedule_id', $schedules->pluck('id'))
            ->whereIn('bookings.status', self::LIVE_STATUSES)
            ->where('booking_rental_orders.status', '!=', BookingRentalOrder::STATUS_CANCELLED)
            ->selectRaw('bookings.schedule_id, COUNT(*) as lots, MAX(booking_rental_orders.created_at) as last_at')
            ->groupBy('bookings.schedule_id')
            ->get()
            ->keyBy('schedule_id');

        return array_map(function (array $row) use ($additions) {
            unset($row['rentals_revenue']);
            $added = $additions[$row['id']] ?? null;
            $row['rental_orders'] = (int) ($added->lots ?? 0);
            $row['last_rental_order_at'] = $added?->last_at
                ? Carbon::parse($added->last_at)->toIso8601String()
                : null;

            return $row;
        }, $this->rows($schedules, $rentalTotals));
    }

    /**
     * ใบเตรียมของฉบับคนจัดของ — ของเดียวกับหลังบ้านทุกชิ้น แต่ตัดราคา/รายได้
     * และเบอร์โทรลูกค้าออก คนจัดของต้องรู้ว่า "ของใคร กี่ชิ้น" เท่านั้น
     */
    public function forPacker(TripSchedule $schedule): array
    {
        $data = $this->forSchedule($schedule);

        $data['items'] = array_map(
            fn (array $item) => Arr::except($item, ['revenue']),
            $data['items'],
        );
        $data['bookings'] = array_map(fn (array $booking) => [
            'booking_ref' => $booking['booking_ref'],
            'customer_name' => $booking['customer_name'],
            'status' => $booking['status'],
            'booked_at' => $booking['booked_at'],
            'travellers' => $booking['travellers'],
            'pickup' => $booking['pickup'],
            'items' => array_map(
                fn (array $line) => Arr::except($line, ['unit_price', 'total_price']),
                $booking['items'],
            ),
            'additions' => array_map(
                fn (array $lot) => Arr::except($lot, ['amount']),
                $booking['additions'],
            ),
        ], $data['bookings']);
        $data['additions'] = array_map(
            fn (array $lot) => Arr::except($lot, ['amount']),
            $data['additions'],
        );
        unset($data['totals']['revenue']);

        return $data;
    }

    public function forSchedule(TripSchedule $schedule): array
    {
        $bookings = Booking::with([
            'user',
            'pickupPoint',
            'rentalOrders' => fn ($q) => $q
                ->where('status', '!=', BookingRentalOrder::STATUS_CANCELLED)
                ->orderBy('created_at'),
        ])
            ->withCount('passengers')
            ->where('schedule_id', $schedule->id)
            ->whereIn('status', self::LIVE_STATUSES)
            ->where('rentals_total', '>', 0)
            ->orderBy('booking_ref')
            ->get();

        $catalog = $this->catalog($schedule);

        $items = [];      // รวมตามรายการที่ลูกค้าเช่า
        $picking = [];    // รวมตามชิ้นที่ต้องหยิบจริง
        $perBooking = [];
        $additions = [];  // ของที่ลูกค้าสั่งเช่าเพิ่มหลังจอง ทั้งรอบ

        foreach ($bookings as $booking) {
            $lines = $this->linesOf($booking->selected_rentals ?? [], $catalog);

            if ($lines->isEmpty()) {
                continue;
            }

            foreach ($lines as $line) {
                // จัดกลุ่มด้วย key ก่อน ชื่อเป็นทางรอง — สองใบจองที่ชี้อุปกรณ์ชิ้นเดียวกัน
                // คนละชื่อ (เพราะแก้ชื่อคั่นกลาง) ต้องนับรวมเป็นบรรทัดเดียว
                $key = $line['key'] !== '' ? $line['key'] : $line['name'];
                $items[$key] ??= [
                    'name' => $line['name'],
                    'image_url' => $line['image_url'],
                    'quantity' => 0,
                    'revenue' => 0.0,
                    'renters' => 0,
                    'parts' => [],
                ];
                $items[$key]['quantity'] += $line['quantity'];
                $items[$key]['revenue'] += $line['total_price'];
                $items[$key]['renters']++;

                if ($items[$key]['image_url'] === '' && $line['image_url'] !== '') {
                    $items[$key]['image_url'] = $line['image_url'];
                }

                foreach ($line['parts'] as $part) {
                    $total = $part['quantity'] * $line['quantity'];

                    $items[$key]['parts'][$part['name']] ??= [
                        'name' => $part['name'],
                        'quantity_each' => $part['quantity'],
                        'quantity' => 0,
                    ];
                    $items[$key]['parts'][$part['name']]['quantity'] += $total;

                    $this->addPiece($picking, $part['name'], $total, $line['name'], true);
                }

                if ($line['parts'] === []) {
                    $this->addPiece($picking, $line['name'], $line['quantity'], $line['name'], false);
                }
            }

            $customerName = $booking->user?->name ?? 'ลูกค้า';
            $lots = $booking->rentalOrders
                ->map(fn (BookingRentalOrder $order) => $this->lotOf($order, $catalog))
                ->filter(fn (array $lot) => $lot['items'] !== [])
                ->values();

            foreach ($lots as $lot) {
                $additions[] = $lot + [
                    'booking_ref' => $booking->booking_ref,
                    'customer_name' => $customerName,
                ];
            }

            $perBooking[] = [
                'booking_ref' => $booking->booking_ref,
                'customer_name' => $customerName,
                'phone' => $booking->user?->phone,
                'status' => $booking->status,
                'booked_at' => $booking->created_at?->toIso8601String(),
                'travellers' => (int) $booking->passengers_count,
                'pickup' => $this->pickupLabel($booking),
                'rentals_total' => (float) $booking->rentals_total,
                'items' => $lines->values()->all(),
                'additions' => $lots->all(),
            ];
        }

        $items = collect($items)
            ->map(function (array $item) {
                $item['parts'] = collect($item['parts'])->values()->all();

                // ตัดสินว่าเป็นชุดจากส่วนประกอบที่รวมได้ทั้งหมด ไม่ใช่จากใบจองใบแรก —
                // ชื่อเดียวกันอาจมีทั้งใบที่รู้จักส่วนประกอบและใบที่ไม่รู้ ถ้าชื่อในแคตตาล็อก
                // ถูกเปลี่ยนไปแล้วและใบจองเก่าบางใบจองไว้ก่อนมีการใส่ของในชุด
                $item['is_set'] = $item['parts'] !== [];
                $item['pieces_each'] = $this->piecesEach($item['parts']);

                return $item;
            })
            ->sortByDesc('quantity')
            ->values();

        $picking = collect($picking)
            ->map(function (array $piece) {
                $piece['sources'] = collect($piece['sources'])
                    ->sortByDesc('quantity')
                    ->values()
                    ->all();

                return $piece;
            })
            ->sortByDesc('quantity')
            ->values();

        // ล่าสุดก่อน — คนจัดของอยากรู้ว่า "มีอะไรมาใหม่" ตั้งแต่จัดรอบที่แล้ว
        usort($additions, fn (array $a, array $b) => strcmp((string) $b['ordered_at'], (string) $a['ordered_at']));

        return [
            'schedule' => [
                'id' => $schedule->id,
                'trip_title' => $schedule->trip?->title,
                'trip_location' => $schedule->trip?->location,
                'departure_date' => $schedule->departure_date?->toDateString(),
                'departure_date_thai' => ThaiDate::full($schedule->departure_date),
                'return_date' => $schedule->return_date?->toDateString(),
                'return_date_thai' => $schedule->return_date ? ThaiDate::full($schedule->return_date) : null,
                'is_past' => $schedule->departure_date?->toDateString() < now('Asia/Bangkok')->toDateString(),
            ],
            'additions' => $additions,
            'items' => $items->all(),
            'picking' => $picking->all(),
            'bookings' => $perBooking,
            'totals' => [
                'pieces' => (int) $items->sum('quantity'),
                'revenue' => (float) $items->sum('revenue'),
                'bookings' => count($perBooking),
                'items' => $items->count(),
                'picking_pieces' => (int) $picking->sum('quantity'),
                'picking_lines' => $picking->count(),
            ],
        ];
    }

    /**
     * ของหนึ่งก้อนที่ลูกค้าสั่งเช่าเพิ่มเองหลังจอง — ชื่อเทียบแคตตาล็อกวันนี้แบบเดียว
     * กับบรรทัดในใบจอง ก้อนที่ยังไม่จ่ายก็นับด้วย เพราะถูกรวมเข้าใบจองตั้งแต่ตอนสั่ง
     * (ไม่จ่ายภายในกำหนดจะถูกถอดออกเอง)
     *
     * @return array<string, mixed>
     */
    private function lotOf(BookingRentalOrder $order, array $catalog): array
    {
        return [
            'id' => $order->id,
            'status' => $order->status,
            'ordered_at' => $order->created_at?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'amount' => (float) $order->amount,
            'items' => $this->linesOf($order->items ?? [], $catalog)
                ->map(fn (array $line) => Arr::only($line, ['name', 'quantity', 'parts']))
                ->all(),
        ];
    }

    /** จุดขึ้นรถของใบจอง — ช่วยคนจัดของแยกถุงไปตามจุดรับ */
    private function pickupLabel(Booking $booking): ?string
    {
        $point = $booking->pickupPoint;
        if (! $point) {
            return null;
        }

        $label = trim(implode(' · ', array_filter([
            $point->region_label,
            $point->pickup_location,
        ], fn ($part) => filled($part))));

        return $label !== '' ? $label : null;
    }

    /**
     * แคตตาล็อกของทริป ณ ตอนนี้ เปิดหาได้ทั้งด้วย key และด้วยชื่อ
     *
     * key คือทางหลัก (ทนต่อการแก้ชื่อ) ส่วนชื่อไว้รองรับใบจองเก่าที่แช่ไว้ก่อน
     * ระบบ key จะมี — ใบพวกนั้นยังไม่ถูก backfill ก็ยังหาชุดของตัวเองเจอ
     *
     * @return array{by_key: array<string, array<string, mixed>>, by_name: array<string, array<string, mixed>>}
     */
    private function catalog(TripSchedule $schedule): array
    {
        $byKey = [];
        $byName = [];

        foreach ($schedule->trip?->rentalItems() ?? [] as $option) {
            $byKey[$option['key']] = $option;
            $byName[$option['name']] ??= $option;
        }

        return ['by_key' => $byKey, 'by_name' => $byName];
    }

    /**
     * บรรทัดของที่เช่าในใบจองหนึ่งใบ พร้อมส่วนประกอบที่ถอดออกมาแล้ว
     *
     * ชื่อที่ใช้แสดงคือชื่อในแคตตาล็อกวันนี้เมื่อจับคู่ได้ — ใบจองเก่าที่แช่ชื่อเดิม
     * ไว้จะได้ไปรวมบรรทัดเดียวกับใบใหม่ ไม่ใช่แยกเป็นสองกองให้คนเตรียมของงง
     * (ราคายังเป็นราคาที่ตกลงกันวันจองเสมอ ไม่เคยอ่านจากแคตตาล็อก)
     */
    private function linesOf(array $rentals, array $catalog): Collection
    {
        return collect($rentals)
            ->map(function ($rental) use ($catalog) {
                $name = trim((string) ($rental['name'] ?? ''));
                $key = trim((string) ($rental['key'] ?? ''));

                $option = ($key !== '' ? ($catalog['by_key'][$key] ?? null) : null)
                    ?? ($catalog['by_name'][$name] ?? null);

                return [
                    'key' => $option['key'] ?? $key,
                    'name' => $option['name'] ?? $name,
                    'quantity' => (int) ($rental['quantity'] ?? 0),
                    'unit_price' => (float) ($rental['unit_price'] ?? 0),
                    'total_price' => (float) ($rental['total_price'] ?? 0),
                    'image_url' => (string) ($rental['image_url'] ?? ''),
                    'parts' => $option['parts'] ?? TripRentalItems::normalizeParts($rental['parts'] ?? []),
                ];
            })
            ->filter(fn ($line) => $line['name'] !== '' && $line['quantity'] > 0)
            ->values();
    }

    /** จำนวนชิ้นต่อหนึ่งชุด — ของที่ไม่ใช่ชุดนับเป็น 1 ชิ้นตามตัวมันเอง */
    private function piecesEach(array $parts): int
    {
        return $parts === [] ? 1 : (int) collect($parts)->sum('quantity_each');
    }

    /**
     * บวกชิ้นเข้ารายการหยิบของ พร้อมจำว่าชิ้นนี้มาจากชุดไหนบ้าง — ถุงนอนอาจมาจาก
     * ทั้ง "ชุดเต็นท์" และจากการเช่าถุงนอนเดี่ยว ๆ ในรอบเดียวกัน
     */
    private function addPiece(array &$picking, string $name, int $quantity, string $source, bool $fromSet): void
    {
        $picking[$name] ??= [
            'name' => $name,
            'quantity' => 0,
            'from_set' => false,
            'sources' => [],
        ];

        $picking[$name]['quantity'] += $quantity;
        $picking[$name]['from_set'] = $picking[$name]['from_set'] || $fromSet;

        $picking[$name]['sources'][$source] ??= [
            'name' => $source,
            'quantity' => 0,
            'is_set' => $fromSet,
        ];
        $picking[$name]['sources'][$source]['quantity'] += $quantity;
    }
}
