<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\Driver;
use App\Models\SmartNotification;
use App\Models\TransferBooking;
use App\Models\TransferService;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\AppLocale;
use App\Support\TransportCompliance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * รถรับส่งโรงแรม ↔ สถานที่ท่องเที่ยว และ โรงแรม ↔ สนามบิน — ขายเป็นส่วนเสริมของใบจองทริป
 *
 * ทำแบบเดียวกับเช่าอุปกรณ์เพิ่ม ([RentalOrderService]): ยอดของเที่ยวที่สั่งถูกรวมเข้า
 * `transfers_total` + `total_amount` ของใบจองทันที กลายเป็น "ยอดเพิ่มเติม"
 * ([Booking::extraDueAmount]) แล้วจ่ายทางเดิมทั้งหมด (สลิป charge-extra / Beam extra)
 * จ่ายครบแล้ว [settle] พลิกเที่ยวที่รอจ่ายเป็นยืนยัน
 *
 * ขายเฉพาะคนที่มีใบจองทริปที่ยืนยันแล้ว และเฉพาะทริปที่แอดมินผูกบริการไว้ — อยู่ใต้
 * ใบอนุญาตนำเที่ยว ไม่ใช่บริการรถรับจ้างแยกขาย
 */
class TransferBookingService
{
    private const TIMEZONE = 'Asia/Bangkok';

    /** สั่งได้ตั้งแต่กี่วันก่อนวันเดินทาง ถึงกี่วันหลังวันกลับ (ลงเครื่องก่อนทริป / ต่อเที่ยวบินหลังทริป) */
    public const WINDOW_DAYS = 2;

    /** ค้างจ่ายเกินนี้ = ยกเลิกเอง (นับจากเวลาสั่ง) */
    public const PAYMENT_HOURS = 24;

    /** ค้างจ่ายจนเหลือเวลาถึงรอบรับน้อยกว่านี้ = ยกเลิกเอง — ทีมงานต้องมีเวลาหารถ */
    public const LAST_CALL_HOURS = 6;

    /** ขาไปสนามบิน: ถึงสนามบินก่อนเครื่องออกอย่างน้อยเท่านี้ (ในประเทศแนะนำ 2 ชม.) */
    public const AIRPORT_CHECKIN_MINUTES = 120;

    /** @return Collection<int, TransferService> */
    public function offersFor(Booking $booking)
    {
        $trip = $booking->schedule?->trip;
        if (! $trip) {
            return collect();
        }

        $services = $trip->relationLoaded('transferServices')
            ? $trip->transferServices
            : $trip->transferServices()->get();

        return $services
            ->filter(fn (TransferService $service) => $service->is_active && $service->vehicleTiers() !== [])
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->values();
    }

    /** วันแรก–วันสุดท้ายที่เลือกได้ @return array{0: Carbon, 1: Carbon}|null */
    public function window(Booking $booking): ?array
    {
        $schedule = $booking->schedule;
        $departure = $schedule?->departure_date;
        if (! $departure) {
            return null;
        }

        $return = $schedule->return_date ?? $departure;

        return [
            Carbon::parse($departure->toDateString(), self::TIMEZONE)->subDays(self::WINDOW_DAYS),
            Carbon::parse($return->toDateString(), self::TIMEZONE)->addDays(self::WINDOW_DAYS),
        ];
    }

    /** เหตุที่สั่งไม่ได้ตอนนี้ — null = สั่งได้ */
    public function closedReason(Booking $booking): ?string
    {
        if (in_array($booking->status, ['cancelled', 'refunded'], true)) {
            return 'การจองนี้ถูกยกเลิกแล้ว';
        }

        if ($booking->status !== 'confirmed') {
            return 'ชำระค่าทริปให้เรียบร้อยก่อน จึงจะจองรถรับส่งเพิ่มได้';
        }

        if ($booking->awaitsNewRound()) {
            return 'รอเลือกรอบเดินทางใหม่ก่อน จึงจะจองรถรับส่งเพิ่มได้';
        }

        if ($this->offersFor($booking)->isEmpty()) {
            return 'ทริปนี้ยังไม่มีบริการรถรับส่ง';
        }

        $window = $this->window($booking);
        if (! $window || now(self::TIMEZONE)->greaterThan($window[1]->copy()->endOfDay())) {
            return 'เลยช่วงที่จองรถรับส่งของทริปนี้ได้แล้ว';
        }

        return null;
    }

    /**
     * ก้อนสั้น ๆ ใน BookingResource ของหน้ารายละเอียด — client ใช้ตัดสินว่าจะโชว์ปุ่มไหม
     * อ่านจาก relation ที่โหลดมาแล้วเท่านั้น (หน้ารายการไม่โหลด = ไม่มีก้อนนี้ ไม่ N+1)
     *
     * @return array<string, mixed>|null
     */
    public function summaryFor(Booking $booking): ?array
    {
        $offers = $this->offersFor($booking);
        if ($offers->isEmpty()) {
            return null;
        }

        $orders = $booking->relationLoaded('transferBookings') ? $booking->transferBookings : collect();

        return [
            'open' => $this->closedReason($booking) === null,
            'service_count' => $offers->count(),
            'has_airport' => $offers->contains(fn (TransferService $s) => $s->isAirport()),
            'from_price' => $offers->map(fn (TransferService $s) => $s->fromPrice())->filter()->min(),
            'active_count' => $orders->whereIn('status', TransferBooking::OPEN_STATUSES)->count(),
        ];
    }

    /**
     * ใบจองของคนนี้ (เจ้าของหรือเพื่อนในใบ) ที่ทริปมีบริการรถรับส่ง และยังไม่เลยช่วงสั่ง
     * — หน้า "บริการรถตู้" ของแอปใช้ชี้ว่าสั่งรถรับส่งจากใบไหนได้บ้าง
     *
     * ใบที่ยกเลิกแล้วไม่ขึ้น ยกเว้นยังมีเที่ยวรถรับส่งค้างอยู่ (ให้ลูกค้าตามสถานะได้)
     *
     * @return list<array<string, mixed>>
     */
    public function tripsFor(User $user): array
    {
        $lastReturn = now(self::TIMEZONE)->subDays(self::WINDOW_DAYS)->toDateString();

        $bookings = Booking::query()
            ->where(fn ($q) => $q->where('user_id', $user->id)
                ->orWhereHas('members', fn ($m) => $m->where('status', BookingMember::STATUS_ACTIVE)->where('user_id', $user->id)))
            ->where(fn ($q) => $q->whereNotIn('status', ['cancelled', 'refunded'])
                ->orWhereHas('transferBookings', fn ($t) => $t->whereIn('status', TransferBooking::OPEN_STATUSES)))
            ->whereHas('schedule', fn ($q) => $q
                ->whereHas('trip.transferServices', fn ($t) => $t->where('is_active', true))
                ->whereDate('return_date', '>=', $lastReturn))
            ->with(['schedule.trip.transferServices', 'transferBookings.service'])
            ->get()
            ->filter(fn (Booking $b) => $this->offersFor($b)->isNotEmpty()
                || $b->transferBookings->whereIn('status', TransferBooking::OPEN_STATUSES)->isNotEmpty())
            ->sortBy(fn (Booking $b) => $b->schedule->departure_date->toDateString().'#'.$b->id)
            ->values();

        return $bookings->map(function (Booking $booking) {
            $offers = $this->offersFor($booking);
            $schedule = $booking->schedule;
            $trip = $schedule->trip;
            $reason = $this->closedReason($booking);
            $open = $booking->transferBookings
                ->whereIn('status', TransferBooking::OPEN_STATUSES)
                ->sortBy(fn (TransferBooking $o) => $o->service_date->toDateString().' '.$o->pickup_time)
                ->values();

            return [
                'booking_ref' => $booking->booking_ref,
                'trip_title' => $trip?->tr('title'),
                'trip_image' => $trip?->cardImageUrl() ?: ($trip?->thumbnail_image ?: $trip?->cover_image),
                'departure_date' => $schedule->departure_date->toDateString(),
                'return_date' => ($schedule->return_date ?? $schedule->departure_date)->toDateString(),
                'open' => $reason === null,
                'closed_reason' => $reason,
                'service_count' => $offers->count(),
                'has_airport' => $offers->contains(fn (TransferService $s) => $s->isAirport()),
                'from_price' => $offers->map(fn (TransferService $s) => $s->fromPrice())->filter()->min(),
                'orders' => $open->map(fn (TransferBooking $o) => $this->present($o))->all(),
            ];
        })->all();
    }

    /**
     * ทุกอย่างที่หน้า "รถรับส่ง" ต้องใช้
     *
     * @return array<string, mixed>
     */
    public function overview(Booking $booking): array
    {
        $booking->loadMissing(['schedule.trip', 'user']);
        $window = $this->window($booking);
        $reason = $this->closedReason($booking);

        return [
            'booking_ref' => $booking->booking_ref,
            'open' => $reason === null,
            'closed_reason' => $reason,
            'window' => $window ? [
                'from' => $window[0]->toDateString(),
                'to' => $window[1]->toDateString(),
                'departure_date' => $booking->schedule->departure_date->toDateString(),
                'return_date' => ($booking->schedule->return_date ?? $booking->schedule->departure_date)->toDateString(),
            ] : null,
            'services' => $this->offersFor($booking)->map(fn (TransferService $s) => $this->presentService($s))->all(),
            'defaults' => [
                'contact_name' => (string) ($booking->user?->name ?? ''),
                'contact_phone' => (string) ($booking->user?->phone ?? ''),
                'passengers' => max(1, $booking->passengers()->count()),
            ],
            'extra_due' => $booking->extraDueAmount(),
            'orders' => $booking->transferBookings()->with('service')->latest('id')->get()
                ->map(fn (TransferBooking $order) => $this->present($order))->all(),
        ];
    }

    /**
     * สั่งรถรับส่งหนึ่งเที่ยว — รวมยอดเข้าใบจองแล้วคืนเที่ยวที่รอจ่าย
     *
     * @param  array<string, mixed>  $data  ผ่าน validation ของ controller แล้ว
     *
     * @throws \Exception ข้อความไทยพร้อมโชว์ลูกค้า
     */
    public function place(Booking $booking, User $user, array $data): TransferBooking
    {
        $booking->loadMissing('schedule.trip');

        if ($reason = $this->closedReason($booking)) {
            throw new \Exception($reason);
        }

        /** @var TransferService|null $service */
        $service = $this->offersFor($booking)->firstWhere('id', (int) $data['transfer_service_id']);
        if (! $service) {
            throw new \Exception('บริการรถรับส่งนี้ไม่มีให้จองกับทริปนี้แล้ว ลองเปิดหน้านี้ใหม่อีกครั้ง');
        }

        $direction = (string) $data['direction'];
        if (! in_array($direction, $service->allowedDirections(), true)) {
            throw new \Exception($direction === TransferService::DIRECTION_TO
                ? 'บริการนี้ไม่มีเที่ยวขาไป'
                : 'บริการนี้ไม่มีเที่ยวขากลับ');
        }

        $date = Carbon::parse((string) $data['service_date'], self::TIMEZONE)->startOfDay();
        [$from, $to] = $this->window($booking);
        if ($date->lt($from) || $date->gt($to)) {
            throw new \Exception(__('เลือกวันได้ระหว่าง :from ถึง :to', ['from' => AppLocale::shortDate($from), 'to' => AppLocale::shortDate($to)]));
        }

        [$pickupTime, $flightNumber, $flightTime] = $this->resolveTimes($service, $direction, $data);
        $pickupAt = Carbon::parse($date->toDateString().' '.$pickupTime, self::TIMEZONE);
        if ($pickupAt->lt(now(self::TIMEZONE)->addHours($service->min_hours_ahead))) {
            throw new \Exception(__('ต้องจองล่วงหน้าอย่างน้อย :hours ชั่วโมงก่อนเวลารับ', ['hours' => $service->min_hours_ahead]));
        }

        $lat = (float) $data['place_lat'];
        $lng = (float) $data['place_lng'];
        if (! $service->serves($lat, $lng)) {
            throw new \Exception('ที่พักที่เลือกอยู่นอกเขตที่รถรับส่งของบริการนี้ไปถึง ลองเลือกที่ใกล้ขึ้น หรือทักทีมงานในแชท');
        }

        $passengers = (int) $data['passengers'];
        $luggage = (int) ($data['luggage'] ?? 0);
        $tier = $service->tier((string) $data['vehicle_key']);
        if (! $tier) {
            throw new \Exception('ขนาดรถที่เลือกไม่มีแล้ว ลองเปิดหน้านี้ใหม่อีกครั้ง');
        }
        $label = collect($service->tr('vehicle_tiers', $service->vehicleTiers()))->firstWhere('key', $tier['key'])['label'] ?? $tier['label'];
        if ($passengers > $tier['max_passengers']) {
            throw new \Exception(__(':vehicle นั่งได้ไม่เกิน :count คน เลือกรถคันใหญ่ขึ้น', ['vehicle' => $label, 'count' => $tier['max_passengers']]));
        }
        if ($tier['max_luggage'] !== null && $luggage > $tier['max_luggage']) {
            throw new \Exception(__(':vehicle ใส่กระเป๋าใหญ่ได้ไม่เกิน :count ใบ เลือกรถคันใหญ่ขึ้น', ['vehicle' => $label, 'count' => $tier['max_luggage']]));
        }

        $price = (float) $tier['price'];

        return DB::transaction(function () use ($booking, $user, $service, $direction, $date, $pickupTime, $flightNumber, $flightTime, $data, $lat, $lng, $passengers, $luggage, $tier, $price) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            // เที่ยวเดียวที่รอจ่ายต่อครั้ง — สองเที่ยวค้างพร้อมกันทำให้ตอบไม่ได้ว่าเงินที่โอน
            // มาจ่ายเที่ยวไหน
            if ($locked->transferBookings()->where('status', TransferBooking::STATUS_AWAITING)->exists()) {
                throw new \Exception('มีรถรับส่งที่รอชำระอยู่ ชำระหรือยกเลิกรายการเดิมก่อนจองเพิ่ม');
            }

            $locked->update([
                'transfers_total' => round((float) $locked->transfers_total + $price, 2),
                'total_amount' => round((float) $locked->total_amount + $price, 2),
            ]);

            return TransferBooking::create([
                'ref' => TransferBooking::generateRef(),
                'transfer_service_id' => $service->id,
                'booking_id' => $locked->id,
                'user_id' => $user->id,
                'direction' => $direction,
                'service_date' => $date->toDateString(),
                'pickup_time' => $pickupTime,
                'place_name' => trim((string) $data['place_name']),
                'place_address' => filled($data['place_address'] ?? null) ? trim((string) $data['place_address']) : null,
                'place_lat' => $lat,
                'place_lng' => $lng,
                'flight_number' => $flightNumber,
                'flight_time' => $flightTime,
                'passengers' => $passengers,
                'luggage' => $luggage,
                'vehicle_key' => $tier['key'],
                'vehicle_label' => $tier['label'],
                'price' => $price,
                'contact_name' => trim((string) $data['contact_name']),
                'contact_phone' => trim((string) $data['contact_phone']),
                'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                'status' => TransferBooking::STATUS_AWAITING,
            ]);
        });
    }

    /**
     * เวลารับจริง + ข้อมูลเที่ยวบิน
     *
     * สนามบินขาเครื่องลง (from): รถรับตามเวลาเครื่องลง — ลูกค้าไม่ต้องเดาเวลาเอง
     * สนามบินขาไป (to): ต้องถึงสนามบินก่อนเครื่องออก AIRPORT_CHECKIN_MINUTES + เวลาเดินทาง
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: ?string, 2: ?string}
     *
     * @throws \Exception
     */
    private function resolveTimes(TransferService $service, string $direction, array $data): array
    {
        $pickupTime = $this->time($data['pickup_time'] ?? null);

        if (! $service->isAirport()) {
            if (! $pickupTime) {
                throw new \Exception('เลือกเวลาให้รถไปรับ');
            }

            return [$pickupTime, null, null];
        }

        $flightNumber = strtoupper(preg_replace('/\s+/', '', (string) ($data['flight_number'] ?? '')));
        if (! preg_match('/^[A-Z0-9]{2}[0-9]{1,5}[A-Z]?$/', $flightNumber)) {
            throw new \Exception('กรอกเลขเที่ยวบินให้ถูกต้อง เช่น FD3435');
        }

        $flightTime = $this->time($data['flight_time'] ?? null);
        if (! $flightTime) {
            throw new \Exception($direction === TransferService::DIRECTION_FROM
                ? 'กรอกเวลาเครื่องลง'
                : 'กรอกเวลาเครื่องออก');
        }

        if ($direction === TransferService::DIRECTION_FROM) {
            return [$flightTime, $flightNumber, $flightTime];
        }

        if (! $pickupTime) {
            throw new \Exception('เลือกเวลาให้รถไปรับที่ที่พัก');
        }

        $latest = Carbon::parse('2000-01-01 '.$flightTime, self::TIMEZONE)
            ->subMinutes(self::AIRPORT_CHECKIN_MINUTES + (int) ($service->duration_minutes ?: 60));
        $pickup = Carbon::parse('2000-01-01 '.$pickupTime, self::TIMEZONE);
        if ($latest->day !== 1 || $pickup->gt($latest)) {
            throw new \Exception($latest->day !== 1
                ? 'เครื่องออกเช้ามาก รถต้องไปรับตั้งแต่คืนก่อน กรุณาเลือกวันก่อนหน้าหรือทักทีมงาน'
                : __('รถต้องไปรับไม่เกิน :time น. เพื่อให้ถึงสนามบินก่อนเครื่องออก 2 ชั่วโมง', ['time' => $latest->format('H:i')]));
        }

        return [$pickupTime, $flightNumber, $flightTime];
    }

    private function time(mixed $value): ?string
    {
        $value = trim((string) $value);

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : null;
    }

    /**
     * ยกเลิกเที่ยวที่ยังไม่จ่าย — ถอดยอดออกจากใบจองคืน
     *
     * เที่ยวที่จ่ายแล้วลูกค้ายกเลิกเองไม่ได้ (ทีมงานอาจจองรถพาร์ทเนอร์ไปแล้ว) ต้องทักทีมงาน
     * แอดมินยกเลิกได้ผ่าน [adminCancel]
     *
     * @throws \Exception
     */
    public function cancel(TransferBooking $order, string $reason = 'ลูกค้ายกเลิกเอง'): TransferBooking
    {
        DB::transaction(function () use ($order, $reason) {
            $fresh = TransferBooking::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status !== TransferBooking::STATUS_AWAITING) {
                throw new \Exception($fresh->status === TransferBooking::STATUS_CONFIRMED
                    ? 'รถรับส่งที่ชำระแล้วยกเลิกเองในแอปไม่ได้ กรุณาทักทีมงานผ่านแชท'
                    : 'รายการนี้ยกเลิกไม่ได้แล้ว');
            }

            $this->removeCharge($fresh);
            $fresh->update([
                'status' => TransferBooking::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);
        });

        return $order->refresh();
    }

    /**
     * แอดมินยกเลิก — เที่ยวที่ยังไม่จ่ายถอดยอดออกเสมอ เที่ยวที่จ่ายแล้วถอดยอดเมื่อ
     * $removeCharge (ยอดที่จ่ายเกินกลายเป็นเงินที่ต้องคืนลูกค้า ทีมงานโอนคืนเอง)
     *
     * @throws \Exception
     */
    public function adminCancel(TransferBooking $order, string $reason, bool $removeCharge): TransferBooking
    {
        DB::transaction(function () use ($order, $reason, $removeCharge) {
            $fresh = TransferBooking::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($fresh->status, TransferBooking::OPEN_STATUSES, true)) {
                throw new \Exception('รายการนี้ปิดไปแล้ว');
            }

            if ($fresh->status === TransferBooking::STATUS_AWAITING || $removeCharge) {
                $this->removeCharge($fresh);
            }

            $fresh->update([
                'status' => TransferBooking::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);
        });

        $order->refresh()->loadMissing(['booking', 'service']);
        if ($order->booking?->user_id) {
            SmartNotification::send(
                $order->booking->user_id,
                'transfer_cancelled',
                'ยกเลิกรถรับส่งแล้ว',
                "รถรับส่ง {$order->ref} ({$order->service?->title}) ถูกยกเลิก: {$reason}",
                ['booking_ref' => $order->booking->booking_ref, 'transfer_ref' => $order->ref, 'route' => 'booking_transfers'],
            );
        }

        return $order;
    }

    /** ถอดยอดของเที่ยวนี้ออกจากใบจอง — เรียกภายใต้ transaction */
    private function removeCharge(TransferBooking $order): void
    {
        $booking = Booking::whereKey($order->booking_id)->lockForUpdate()->firstOrFail();
        $price = (float) $order->price;

        $booking->update([
            'transfers_total' => max(0, round((float) $booking->transfers_total - $price, 2)),
            'total_amount' => max(0, round((float) $booking->total_amount - $price, 2)),
        ]);
    }

    /**
     * เรียกหลังรับยอดเพิ่มเติม (สลิปหรือ Beam) — ใบจองไม่ค้างแล้ว = เที่ยวที่รอจ่ายยืนยันหมด
     */
    public function settle(Booking $booking): void
    {
        $booking = $booking->fresh(['installmentPayments', 'schedule.trip']);
        if (! $booking || $booking->status !== 'confirmed' || $booking->extraDueAmount() > 0) {
            return;
        }

        $booking->transferBookings()
            ->with('service')
            ->where('status', TransferBooking::STATUS_AWAITING)
            ->get()
            ->each(fn (TransferBooking $order) => $this->markPaid($order->setRelation('booking', $booking)));
    }

    private function markPaid(TransferBooking $order): void
    {
        $order->update(['status' => TransferBooking::STATUS_CONFIRMED, 'paid_at' => now()]);
        $booking = $order->booking;
        $when = AppLocale::shortDate($order->service_date).' '.$order->pickup_time;

        if ($booking?->user_id) {
            SmartNotification::send(
                $booking->user_id,
                'transfer_confirmed',
                'ยืนยันรถรับส่งแล้ว',
                "รถรับส่ง {$order->ref} · {$order->service?->title} · {$when} ทีมงานจะแจ้งทะเบียนรถและเบอร์คนขับให้ก่อนวันเดินทาง",
                ['booking_ref' => $booking->booking_ref, 'transfer_ref' => $order->ref, 'route' => 'booking_transfers'],
            );
        }

        $title = 'มีงานรถรับส่งใหม่ (ชำระแล้ว)';
        $body = "{$order->ref} · {$order->service?->title} · ".$this->directionLabel($order)." · {$when} · {$order->passengers} คน · {$order->vehicle_label}";
        $this->notifyTeam('transfer_booking_paid', $title, $body, ['transfer_ref' => $order->ref, 'route' => 'admin.transfers']);
    }

    /**
     * เที่ยวที่ค้างจ่ายนานเกิน หรือใกล้เวลารับเกินกว่าจะหารถทัน = ยกเลิก แล้วบอกลูกค้า
     * ใบที่ไม่ค้างยอดแล้ว (แอดมินรับเงินนอกระบบ) นับเป็นจ่าย
     *
     * @return array{paid: int, cancelled: int}
     */
    public function expireOverdue(): array
    {
        $result = ['paid' => 0, 'cancelled' => 0];
        $now = now(self::TIMEZONE);

        TransferBooking::with(['booking.installmentPayments', 'booking.schedule.trip', 'service'])
            ->where('status', TransferBooking::STATUS_AWAITING)
            ->get()
            ->each(function (TransferBooking $order) use (&$result, $now) {
                $booking = $order->booking;
                if (! $booking) {
                    return;
                }

                if ($booking->status === 'confirmed' && $booking->extraDueAmount() <= 0) {
                    $this->markPaid($order);
                    $result['paid']++;

                    return;
                }

                $tooOld = $order->created_at->lte(now()->subHours(self::PAYMENT_HOURS));
                $tooClose = $order->pickupAt()->lte($now->copy()->addHours(self::LAST_CALL_HOURS));
                $bookingDead = $booking->status !== 'confirmed';
                if (! $tooOld && ! $tooClose && ! $bookingDead) {
                    return;
                }

                try {
                    $this->cancel($order, 'ไม่ได้ชำระภายในเวลา');
                    $result['cancelled']++;
                } catch (\Exception $e) {
                    Log::warning("TransferBookingService: could not expire {$order->ref} — ".$e->getMessage());

                    return;
                }

                if ($booking->user_id && $booking->status === 'confirmed') {
                    SmartNotification::send(
                        $booking->user_id,
                        'transfer_cancelled',
                        'ยกเลิกรถรับส่งแล้ว',
                        "รถรับส่ง {$order->ref} ยังไม่ได้ชำระภายในเวลา ระบบจึงยกเลิกให้ หากยังต้องการ จองใหม่ได้ในหน้าการจอง {$booking->booking_ref}",
                        ['booking_ref' => $booking->booking_ref, 'route' => 'booking_transfers'],
                    );
                }
            });

        return $result;
    }

    /**
     * ใบจองทริปถูกยกเลิก/คืนเงิน — เที่ยวที่ยังเปิดอยู่ปิดตาม (เงินค่ารถอยู่ในยอดของใบจอง
     * แล้ว จึงคืนตามนโยบายยกเลิกของใบจอง ไม่ถอดยอดซ้ำ) ทีมงานที่จัดรถไว้แล้วต้องรู้
     */
    public function closeForBooking(Booking $booking): void
    {
        $orders = $booking->transferBookings()
            ->whereIn('status', TransferBooking::OPEN_STATUSES)
            ->get();

        foreach ($orders as $order) {
            $order->update([
                'status' => TransferBooking::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancel_reason' => 'ใบจองทริปถูกยกเลิก',
            ]);

            if ($order->isAssigned()) {
                $this->notifyTeam(
                    'transfer_booking_cancelled',
                    'งานรถรับส่งถูกยกเลิก',
                    "{$order->ref} ยกเลิกตามใบจอง {$booking->booking_ref} — แจ้งคนขับ/พาร์ทเนอร์ด้วย",
                    ['transfer_ref' => $order->ref, 'route' => 'admin.transfers'],
                );
            }
        }
    }

    /**
     * จัดรถ — จากทะเบียน (ต้องมีใบอนุญาตและประกันครบ) หรือรถพาร์ทเนอร์ (กรอกผู้ประกอบการ
     * + เลขใบอนุญาต) แล้วบอกลูกค้าทะเบียนรถกับเบอร์คนขับ
     *
     * @param  array<string, mixed>  $data
     *
     * @throws \Exception
     */
    public function assign(TransferBooking $order, array $data): TransferBooking
    {
        if ($order->status !== TransferBooking::STATUS_CONFIRMED) {
            throw new \Exception($order->status === TransferBooking::STATUS_AWAITING
                ? 'ลูกค้ายังไม่ได้ชำระค่ารถรับส่ง'
                : 'รายการนี้ปิดไปแล้ว');
        }

        $updates = $this->assignment($data, $order->service_date->toDateString());
        $wasAssigned = $order->isAssigned();
        $order->update($updates + ['assigned_at' => now()]);
        $order->loadMissing(['booking', 'service']);

        if ($order->booking?->user_id) {
            $driver = trim(($order->driver_name ?? '').' '.($order->driver_phone ?? ''));
            SmartNotification::send(
                $order->booking->user_id,
                'transfer_assigned',
                $wasAssigned ? 'เปลี่ยนรถรับส่งแล้ว' : 'จัดรถรับส่งให้แล้ว',
                "รถรับส่ง {$order->ref} · ".AppLocale::shortDate($order->service_date)." {$order->pickup_time} · ทะเบียน {$order->vehicle_plate}"
                    .($order->vehicle_desc ? " ({$order->vehicle_desc})" : '')
                    .($driver !== '' ? " · คนขับ {$driver}" : ''),
                ['booking_ref' => $order->booking->booking_ref, 'transfer_ref' => $order->ref, 'route' => 'booking_transfers'],
            );
        }

        return $order->refresh();
    }

    /**
     * ข้อมูลรถ/คนขับที่จะเขียนลงงาน — ใช้ร่วมกับเหมารถตู้รายวัน ([VanHireService])
     *
     * @param  array<string, mixed>  $data  vehicle_id + driver_id (ทะเบียน) หรือ provider_* (พาร์ทเนอร์)
     * @return array<string, mixed>
     *
     * @throws \Exception
     */
    public function assignment(array $data, string $lastDay): array
    {
        if (! empty($data['vehicle_id'])) {
            $vehicle = Vehicle::find((int) $data['vehicle_id']);
            if (! $vehicle) {
                throw new \Exception('ไม่พบรถคันนี้ในทะเบียน');
            }
            if ($problem = TransportCompliance::vehicleProblem($vehicle, $lastDay)) {
                throw new \Exception($problem);
            }

            $driver = ! empty($data['driver_id']) ? Driver::find((int) $data['driver_id']) : $vehicle->driver;
            if (! $driver) {
                throw new \Exception('เลือกคนขับจากทะเบียนคนขับ');
            }
            if ($problem = TransportCompliance::driverProblem($driver, $lastDay)) {
                throw new \Exception($problem);
            }

            return [
                'vehicle_id' => $vehicle->id,
                'driver_id' => $driver->id,
                'provider_name' => null,
                'provider_license_no' => $vehicle->transport_license_no,
                'vehicle_plate' => $vehicle->license_plate,
                'vehicle_desc' => trim(implode(' · ', array_filter([$vehicle->color, $vehicle->model]))) ?: null,
                'driver_name' => $driver->name,
                'driver_phone' => $driver->phone,
            ];
        }

        $clean = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data);
        if ($problem = TransportCompliance::partnerProblem($clean)) {
            throw new \Exception($problem);
        }

        return [
            'vehicle_id' => null,
            'driver_id' => null,
            'provider_name' => $clean['provider_name'],
            'provider_license_no' => $clean['provider_license_no'],
            'vehicle_plate' => $clean['vehicle_plate'],
            'vehicle_desc' => filled($clean['vehicle_desc'] ?? null) ? $clean['vehicle_desc'] : null,
            'driver_name' => $clean['driver_name'],
            'driver_phone' => $clean['driver_phone'],
        ];
    }

    public function complete(TransferBooking $order): TransferBooking
    {
        if ($order->status !== TransferBooking::STATUS_CONFIRMED) {
            throw new \Exception('ปิดงานได้เฉพาะรายการที่ยืนยันแล้ว');
        }

        $order->update(['status' => TransferBooking::STATUS_COMPLETED, 'completed_at' => now()]);

        return $order->refresh();
    }

    /** ข้อความส่งต่อให้คนขับ/พาร์ทเนอร์ทาง LINE — ไม่มีข้อมูลการเงิน */
    public function shareText(TransferBooking $order): string
    {
        $order->loadMissing(['service', 'booking.schedule.trip']);
        $service = $order->service;
        $place = $order->place_name.($order->place_address ? " ({$order->place_address})" : '');
        $map = "https://maps.google.com/?q={$order->place_lat},{$order->place_lng}";
        $from = $order->direction === TransferService::DIRECTION_TO ? $place : $service?->destination_name;
        $to = $order->direction === TransferService::DIRECTION_TO ? $service?->destination_name : $place;

        $lines = [
            "งานรถรับส่ง {$order->ref}",
            'วันที่ '.$order->service_date->format('d/m/Y')." เวลารับ {$order->pickup_time} น.",
            "รับ: {$from}",
            "ส่ง: {$to}",
            "แผนที่ที่พัก: {$map}",
        ];
        if ($order->flight_number) {
            $lines[] = "เที่ยวบิน {$order->flight_number} "
                .($order->direction === TransferService::DIRECTION_FROM ? 'ลง' : 'ออก')." {$order->flight_time} น.";
            if ($order->direction === TransferService::DIRECTION_FROM && $service) {
                $lines[] = "รอฟรี {$service->free_wait_minutes} นาทีหลังเครื่องลง";
            }
        }
        $lines[] = "ผู้โดยสาร {$order->passengers} คน · กระเป๋า {$order->luggage} ใบ · {$order->vehicle_label}";
        $lines[] = "ติดต่อลูกค้า: {$order->contact_name} {$order->contact_phone}";
        if ($order->note) {
            $lines[] = "หมายเหตุ: {$order->note}";
        }

        return implode("\n", $lines);
    }

    /** @return array<string, mixed> */
    public function presentService(TransferService $service): array
    {
        return [
            'id' => $service->id,
            'kind' => $service->kind,
            'title' => $service->tr('title'),
            'description' => $service->tr('description'),
            'area' => $service->area,
            'destination_name' => $service->tr('destination_name'),
            'destination_lat' => $service->destination_lat,
            'destination_lng' => $service->destination_lng,
            'airport_code' => $service->airport_code,
            'meeting_instructions' => $service->tr('meeting_instructions'),
            'directions' => $service->allowedDirections(),
            'pickup_zone' => $service->pickup_zone,
            'vehicle_tiers' => $service->tr('vehicle_tiers', $service->vehicleTiers()),
            'from_price' => $service->fromPrice(),
            'free_wait_minutes' => $service->free_wait_minutes,
            'min_hours_ahead' => $service->min_hours_ahead,
            'duration_minutes' => $service->duration_minutes,
        ];
    }

    /** @return array<string, mixed> ก้อนที่ลูกค้าเห็น — ไม่มีต้นทุนและโน้ตทีมงาน */
    public function present(TransferBooking $order): array
    {
        $service = $order->service;

        return [
            'id' => $order->id,
            'ref' => $order->ref,
            'status' => $order->status,
            'kind' => $service?->kind,
            'service_id' => $order->transfer_service_id,
            'service_title' => $service?->tr('title'),
            'destination_name' => $service?->tr('destination_name'),
            'meeting_instructions' => $service?->tr('meeting_instructions'),
            'free_wait_minutes' => $service?->free_wait_minutes,
            'direction' => $order->direction,
            'service_date' => $order->service_date->toDateString(),
            'pickup_time' => $order->pickup_time,
            'place_name' => $order->place_name,
            'place_address' => $order->place_address,
            'place_lat' => $order->place_lat,
            'place_lng' => $order->place_lng,
            'flight_number' => $order->flight_number,
            'flight_time' => $order->flight_time,
            'passengers' => $order->passengers,
            'luggage' => $order->luggage,
            'vehicle_label' => $order->vehicle_label,
            'price' => (float) $order->price,
            'contact_name' => $order->contact_name,
            'contact_phone' => $order->contact_phone,
            'note' => $order->note,
            'assigned' => $order->isAssigned() && $order->status !== TransferBooking::STATUS_CANCELLED,
            'vehicle_plate' => $order->isAssigned() ? $order->vehicle_plate : null,
            'vehicle_desc' => $order->isAssigned() ? $order->vehicle_desc : null,
            'driver_name' => $order->isAssigned() ? $order->driver_name : null,
            'driver_phone' => $order->isAssigned() ? $order->driver_phone : null,
            'created_at' => $order->created_at?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'cancelled_at' => $order->cancelled_at?->toIso8601String(),
            'cancel_reason' => $order->cancel_reason,
        ];
    }

    /** @return array<string, mixed> ก้อนของแอดมิน — มีทุกอย่าง */
    public function presentAdmin(TransferBooking $order): array
    {
        $booking = $order->booking;

        return $this->present($order) + [
            'booking_ref' => $booking?->booking_ref,
            'booking_status' => $booking?->status,
            'trip_title' => $booking?->schedule?->trip?->title,
            'departure_date' => $booking?->schedule?->departure_date?->toDateString(),
            'customer_name' => $booking?->user?->name,
            'vehicle_id' => $order->vehicle_id,
            'driver_id' => $order->driver_id,
            'provider_name' => $order->provider_name,
            'provider_license_no' => $order->provider_license_no,
            'assigned_at' => $order->assigned_at?->toIso8601String(),
            'completed_at' => $order->completed_at?->toIso8601String(),
            'cost' => $order->cost !== null ? (float) $order->cost : null,
            'admin_note' => $order->admin_note,
            'share_text' => $this->shareText($order),
        ];
    }

    private function directionLabel(TransferBooking $order): string
    {
        $service = $order->service;
        $destination = $service?->destination_name ?? '';

        return $order->direction === TransferService::DIRECTION_TO
            ? "ที่พัก → {$destination}"
            : "{$destination} → ที่พัก";
    }

    /** @param  array<string, mixed>  $data */
    private function notifyTeam(string $type, string $title, string $body, array $data): void
    {
        try {
            // whereHas แทน User::role() — role() ระเบิดเมื่อบาง role ยังไม่ถูกสร้าง
            User::whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'operator']))->pluck('id')->each(
                fn (int $id) => SmartNotification::send($id, $type, $title, $body, $data),
            );
        } catch (\Throwable $e) {
            Log::info("TransferBookingService: skip team notice — {$e->getMessage()}");
        }
    }
}
