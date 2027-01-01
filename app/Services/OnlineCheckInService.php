<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\PassengerReadiness;
use App\Models\SmartNotification;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\Airports;
use App\Support\AppLocale;
use App\Support\FlightPlan;
use App\Support\OnlineCheckIn;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * เช็กอินออนไลน์ของรอบที่บินไป: เปิดเมื่อไหร่ ปิดเมื่อไหร่ กดที่ไหน ใครทำแล้ว
 *
 * คิดเป็นรายขา (ไป/กลับ) จากเที่ยวบินแรกของขานั้น เวลาเปิดปิดนับจากเวลาออก *ตามแผน*
 * เพราะเครื่องดีเลย์สองชั่วโมงไม่ได้แปลว่าสายการบินเลื่อนเวลาปิดเช็กอินให้ แต่ถ้าเครื่อง
 * ออกเร็วขึ้นใช้เวลาใหม่ ("เช็กอินแล้ว" ของลูกค้าเก็บที่ passenger_readiness แต่ไม่นับ
 * เป็นเอกสาร จึงไม่ทำให้สถานะ "พร้อมเดินทาง" เปลี่ยน)
 */
class OnlineCheckInService
{
    public const OUTBOUND = 'outbound';

    public const RETURN = 'return';

    /** คำตอบ "เช็กอินแล้ว" ใน passenger_readiness */
    public const ITEMS = ['checkin_outbound' => self::OUTBOUND, 'checkin_return' => self::RETURN];

    /** ทีมงานเช็กอินให้ทั้งกลุ่ม */
    public const TEAM = 'team';

    /** ค่าที่แอดมินเลือกได้ใน trips.travel_prep.online_checkin */
    public const TRIP_MODES = ['customer', self::TEAM, OnlineCheckIn::COUNTER];

    public function __construct(private TravelWalletService $wallet) {}

    /**
     * ขาที่ต้องเช็กอิน — ขาที่ยกเลิกแล้วไม่อยู่ในนี้
     *
     * @return list<array<string, mixed>>
     */
    public function directions(TripSchedule $schedule): array
    {
        if (! $schedule->isFlight()) {
            return [];
        }

        $who = $schedule->trip?->travel_prep['online_checkin'] ?? 'customer';
        $legs = $schedule->flightLegs();

        return array_values(array_filter([
            $this->direction(self::OUTBOUND, $legs['outbound'][0] ?? null, $who),
            $this->direction(self::RETURN, $legs['return'][0] ?? null, $who),
        ]));
    }

    /** @param  array<string, mixed>|null  $leg */
    private function direction(string $direction, ?array $leg, string $who): ?array
    {
        if ($leg === null || ($leg['status']['state'] ?? null) === 'cancelled') {
            return null;
        }

        $from = Airports::country($leg['from_code']);
        $rule = OnlineCheckIn::for($leg['airline_code'], $from !== null && $from === Airports::country($leg['to_code']));
        $departs = $this->departs($leg);
        $online = $rule['mode'] === OnlineCheckIn::ONLINE;
        $opens = $online && $departs ? $departs->copy()->subHours($rule['opens_hours']) : null;
        $closes = $online && $departs ? $departs->copy()->subMinutes($rule['closes_minutes']) : null;

        return [
            'direction' => $direction,
            'item' => 'checkin_'.$direction,
            'leg_id' => $leg['id'],
            'airline' => $leg['airline'],
            'airline_logo_url' => $leg['airline_logo_url'],
            'flight_no' => $leg['flight_no'],
            'from_code' => $leg['from_code'],
            'from' => $leg['from_name'] ?? $leg['from'],
            'to' => $leg['to_name'] ?? $leg['to'],
            // team = ทีมงานทำให้, counter = ไปที่เคาน์เตอร์, unknown = ไม่รู้เวลาเปิด
            'mode' => match (true) {
                $who === self::TEAM => self::TEAM,
                $who === OnlineCheckIn::COUNTER => OnlineCheckIn::COUNTER,
                $online && ! $departs => OnlineCheckIn::UNKNOWN,
                default => $rule['mode'],
            },
            'url' => $rule['url'],
            'checked_at' => $rule['checked_at'],
            'departs_at' => $departs?->toIso8601String(),
            'opens_at' => $opens?->toIso8601String(),
            'closes_at' => $closes?->toIso8601String(),
            // เวลานาฬิกาที่สนามบินต้นทางของขานี้ — ลูกค้าอยู่แถวนั้นตอนต้องกดเช็กอิน
            'opens_local' => $this->local($opens, $leg),
            'closes_local' => $this->local($closes, $leg),
            'time_label' => $leg['depart_time_label'],
            'timezone' => $leg['from_timezone'],
        ];
    }

    /** @param  array<string, mixed>  $leg */
    private function departs(array $leg): ?Carbon
    {
        if (blank($leg['from_timezone'])) {
            return null;
        }

        return collect([$leg['depart_at'] ?? null, $leg['effective_depart_at'] ?? null])
            ->filter()
            ->map(fn ($time) => Carbon::parse((string) $time, $leg['from_timezone']))
            ->min();
    }

    private function local(?Carbon $at, array $leg): ?string
    {
        return $at?->copy()->setTimezone($leg['from_timezone'] ?? FlightPlan::HOME_TIMEZONE)->format('Y-m-d H:i:s');
    }

    /**
     * ก้อนสำหรับหน้าเอกสารและเที่ยวบิน — ขาพร้อมคนที่ผู้ชมดูแล
     *
     * @param  Collection<int, BookingPassenger>  $passengers
     * @param  Collection<int, Collection<string, PassengerReadiness>>  $answers
     * @return list<array<string, mixed>>
     */
    public function payload(TripSchedule $schedule, Collection $passengers, Collection $answers): array
    {
        $going = $passengers->reject(fn (BookingPassenger $p) => $p->isNotGoing());

        return array_map(fn (array $row) => [
            ...$row,
            'passengers' => $going->map(fn (BookingPassenger $p) => [
                'id' => $p->id,
                'name' => $p->displayName(),
                'pnr' => $p->ticket_pnr,
                'done' => $answers->get($p->id, collect())->has($row['item']),
            ])->values()->all(),
        ], $this->directions($schedule));
    }

    /**
     * ลิงก์เช็กอินกับรหัสจองของคนที่ผู้รับดูแล สำหรับข้อความในแชท LINE
     *
     * @return list<string>
     */
    public function chatLines(SmartNotification $notification): array
    {
        $user = $notification->user;
        $booking = Booking::with(['schedule.trip', 'passengers'])
            ->where('booking_ref', $notification->data['booking_ref'] ?? '')
            ->first();
        $row = $booking ? collect($this->directions($booking->schedule))->firstWhere('direction', $notification->data['direction'] ?? null) : null;
        if (! $user || ! $row || ! $booking->isAccessibleByUser($user->id)) {
            return [];
        }

        return AppLocale::withUser($user, fn () => $this->wallet->visiblePassengers($booking, $user)
            ->reject(fn (BookingPassenger $p) => $p->isNotGoing() || blank($p->ticket_pnr))
            ->map(fn (BookingPassenger $p) => __('รหัสจอง :code (:name)', ['code' => $p->ticket_pnr, 'name' => $p->displayName()]))
            ->push($row['url'])
            ->filter()
            ->values()
            ->all());
    }

    /**
     * ลูกค้าบอกว่าเช็กอินแล้ว หรือถอนคำตอบ
     *
     * @throws \Exception
     */
    public function confirm(Booking $booking, BookingPassenger $passenger, string $item, bool $done, User $user): void
    {
        $row = collect($this->directions($booking->schedule))->firstWhere('item', $item);
        if (! $row || $row['mode'] === self::TEAM || $passenger->isNotGoing()) {
            throw new \Exception('ขานี้ไม่ต้องเช็กอินเอง');
        }

        $key = ['booking_passenger_id' => $passenger->id, 'schedule_id' => $booking->schedule_id, 'item' => $item];

        $done
            ? PassengerReadiness::updateOrCreate($key, ['status' => 'done', 'by_team' => false, 'updated_by' => $user->id])
            : PassengerReadiness::where($key)->delete();
    }
}
