<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\SmartNotification;
use App\Models\TravelFile;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\TravelPacking;
use Illuminate\Support\Collection;

/** หน้าแอดมิน "เตรียมบิน" — รอบไหนยังมีคนไม่พร้อม ใครขาดอะไร และปุ่มแจ้งลูกค้า */
class TravelPrepBoardService
{
    public function __construct(
        private TravelReadinessService $readiness,
        private TravelWalletService $wallet,
        private TravelHelpService $help,
        private FlightStatusService $flights,
        private OnlineCheckInService $checkIn,
    ) {}

    /**
     * รอบที่เดินทางด้วยเครื่องบินและยังไม่จบ เรียงตามวันออก (หน้าเว็บจัดกลุ่มตาม trip_id เอง)
     * รอบต่างประเทศที่นั่งรถไม่อยู่ในรายการนี้ (เจ้าของสั่ง 2026-12-31)
     *
     * @return list<array<string, mixed>>
     */
    public function rounds(): array
    {
        $today = now('Asia/Bangkok')->toDateString();

        $rounds = TripSchedule::with('trip')
            ->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->whereDate('return_date', '>=', $today)
                ->orWhere(fn ($one) => $one->whereNull('return_date')->whereDate('departure_date', '>=', $today)))
            ->where('transport_type', TripSchedule::TRANSPORT_FLIGHT)
            ->orderBy('departure_date')
            ->limit(100)
            ->get();

        $unsent = TravelFile::whereIn('schedule_id', $rounds->pluck('id'))->whereNull('notified_at')
            ->selectRaw('schedule_id, count(*) as total')->groupBy('schedule_id')->pluck('total', 'schedule_id');

        return $rounds
            ->map(function (TripSchedule $schedule) use ($unsent) {
                $people = $this->people($schedule);

                return [
                    'schedule_id' => $schedule->id,
                    'trip_id' => $schedule->trip_id,
                    'trip_title' => $schedule->trip?->title,
                    'country' => $schedule->trip?->countryLabel(),
                    'departure_date' => $schedule->departure_date?->toDateString(),
                    'return_date' => $schedule->return_date?->toDateString(),
                    'is_flight' => $schedule->isFlight(),
                    'people' => $people->count(),
                    'ready' => $people->where('ready', true)->count(),
                    'ticketed' => $people->where('ticketed', true)->count(),
                    'unsent_files' => (int) ($unsent[$schedule->id] ?? 0),
                ];
            })
            ->all();
    }

    /** @return array<string, mixed> */
    public function round(TripSchedule $schedule): array
    {
        $schedule->loadMissing('trip');

        return [
            'schedule_id' => $schedule->id,
            'trip_id' => $schedule->trip_id,
            'trip_title' => $schedule->trip?->title,
            'country' => $schedule->trip?->countryLabel(),
            'country_code' => $schedule->trip?->country_code,
            'departure_date' => $schedule->departure_date?->toDateString(),
            'return_date' => $schedule->return_date?->toDateString(),
            'is_flight' => $schedule->isFlight(),
            'is_international' => (bool) $schedule->trip?->isInternational(),
            'travel_prep' => $schedule->trip?->travel_prep ?? (object) [],
            'requirements' => $this->readiness->requirements($schedule),
            'travel_info' => $schedule->travel_info ?? ['insurance' => (object) [], 'hotels' => []],
            'help' => $this->help->payload($schedule),
            'flight' => $schedule->isFlight() ? $this->flights->panel($schedule) : null,
            'kinds' => collect(TravelFile::KINDS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'round_files' => TravelFile::where('schedule_id', $schedule->id)->whereNull('booking_passenger_id')
                ->orderBy('id')->get()->map(fn (TravelFile $file) => $this->wallet->present($file)),
            'online_checkin' => $this->onlineCheckIn($schedule),
            'packing_guide' => TravelPacking::for($schedule->trip?->country_code, $schedule->trip?->travel_prep['packing_notes'] ?? null),
            'people' => $this->people($schedule),
            'unsent_files' => TravelFile::where('schedule_id', $schedule->id)->whereNull('notified_at')->count(),
        ];
    }

    /**
     * ลูกค้าจะได้รับแจ้งเช็กอินเมื่อไหร่ และยังขาดรหัสจองกี่คน
     *
     * @return list<array<string, mixed>>
     */
    private function onlineCheckIn(TripSchedule $schedule): array
    {
        $directions = $this->checkIn->directions($schedule);
        if ($directions === []) {
            return [];
        }

        $people = BookingPassenger::whereHas('booking', fn ($q) => $q->where('schedule_id', $schedule->id)->where('status', 'confirmed'))
            ->get()
            ->reject(fn (BookingPassenger $p) => $p->isNotGoing());
        $answers = $this->readiness->answers($schedule, $people->pluck('id'));

        return array_map(fn (array $row) => [
            ...$row,
            'people' => $people->count(),
            'done' => $people->filter(fn (BookingPassenger $p) => $answers->get($p->id, collect())->has($row['item']))->count(),
            'missing_code' => $people->filter(fn (BookingPassenger $p) => blank($p->ticket_pnr))->count(),
        ], $directions);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function people(TripSchedule $schedule): Collection
    {
        $bookings = Booking::with('passengers')
            ->where('schedule_id', $schedule->id)
            ->whereIn('status', ['confirmed', 'completed'])
            ->orderBy('id')
            ->get()
            ->each(fn (Booking $booking) => $booking->setRelation('schedule', $schedule));

        $files = TravelFile::where('schedule_id', $schedule->id)->orderBy('id')->get();
        $answers = $this->readiness->answers($schedule, $bookings->flatMap(fn (Booking $b) => $b->passengers->pluck('id')));

        return $bookings->flatMap(fn (Booking $booking) => $booking->passengers
            ->reject(fn (BookingPassenger $p) => $p->isNotGoing())
            ->map(function (BookingPassenger $passenger) use ($booking, $files, $answers) {
                $items = $this->readiness->itemsFor($booking, $passenger, $files, $answers->get($passenger->id, collect()));

                return [
                    'id' => $passenger->id,
                    'booking_ref' => $booking->booking_ref,
                    'name' => $passenger->name,
                    'name_en' => $passenger->name_en,
                    'nationality' => $passenger->nationality,
                    'passport_no' => $passenger->passport_no,
                    'passport_expires_at' => $passenger->passport_expires_at?->toDateString(),
                    'phone' => $passenger->phone,
                    'ticketed' => $passenger->isTicketed(),
                    'pnr' => $passenger->ticket_pnr,
                    'ticket_no' => $passenger->ticket_no,
                    'items' => $items,
                    'ready' => $this->readiness->isReady($items),
                    'files' => $files->where('booking_passenger_id', $passenger->id)
                        ->map(fn (TravelFile $file) => $this->wallet->present($file))->values(),
                ];
            }))->values();
    }

    /**
     * บอกลูกค้าว่ามีเอกสารใหม่ — ส่งครั้งเดียวต่อคนต่อการกด ไม่ส่งทุกครั้งที่อัปโหลด
     *
     * @return int จำนวนคนที่แจ้ง
     *
     * @throws \Exception
     */
    public function notifyNewFiles(TripSchedule $schedule): int
    {
        $files = TravelFile::where('schedule_id', $schedule->id)->whereNull('notified_at')->get();
        if ($files->isEmpty()) {
            throw new \Exception('ไม่มีเอกสารใหม่ที่ยังไม่ได้แจ้ง');
        }

        $forEveryone = $files->contains(fn (TravelFile $file) => $file->booking_passenger_id === null);
        $bookings = Booking::with(['passengers', 'members'])
            ->where('schedule_id', $schedule->id)
            ->where('status', 'confirmed')
            ->when(! $forEveryone, fn ($q) => $q->whereIn('id', $files->pluck('booking_id')->filter()->unique()))
            ->get();

        // คนละใบจองก็คนละคำขอ แต่คนหนึ่งอาจอยู่หลายใบ — แจ้งใบแรกใบเดียวพอ
        $sent = [];
        foreach ($bookings as $booking) {
            foreach ($booking->accessUserIds() as $userId) {
                if (isset($sent[$userId])) {
                    continue;
                }

                $visible = $this->wallet->filesFor($booking, User::find($userId))->whereNull('notified_at');
                if ($visible->isEmpty()) {
                    continue;
                }

                $sent[$userId] = true;
                SmartNotification::send(
                    $userId,
                    'travel_docs_ready',
                    'เอกสารเดินทางของคุณมาแล้ว',
                    $visible->map(fn (TravelFile $file) => TravelFile::KINDS[$file->kind] ?? $file->title)->unique()->implode(' · ')
                        .' — '.($schedule->trip?->title ?? 'ทริปของคุณ').' เปิดดูครั้งแรกตอนมีเน็ต แล้วเปิดซ้ำได้แม้ไม่มีสัญญาณ',
                    ['route' => 'travel', 'booking_ref' => $booking->booking_ref, 'schedule_id' => $schedule->id],
                );
            }
        }

        TravelFile::whereIn('id', $files->pluck('id'))->update(['notified_at' => now()]);

        return count($sent);
    }
}
