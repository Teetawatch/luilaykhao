<?php

namespace App\Jobs;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\BookingPassenger;
use App\Models\SmartNotification;
use App\Models\TravelFile;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\OnlineCheckInService;
use App\Services\TravelReadinessService;
use App\Support\Airports;
use App\Support\AppLocale;
use App\Support\OnlineCheckIn;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * บอกลูกค้าตอนสายการบินเปิดเช็กอินออนไลน์ ครั้งเดียวต่อคนต่อขา
 *
 * ไม่มีรหัสจองก็เช็กอินไม่ได้ จึงรอทีมงานกรอกก่อน แต่ไม่รอเกิน FALLBACK_HOURS ก่อน
 * เครื่องออก (ตอนนั้นลูกค้าควรรู้แล้วว่าต้องขอรหัสจากทีมงาน) สายที่เราไม่รู้เวลาเปิด
 * เตือนก่อนบินหนึ่งวันด้วยถ้อยคำที่ไม่อ้างว่าเปิดแล้ว
 */
class SendOnlineCheckInRemindersJob implements ShouldQueue
{
    use Queueable;

    public const TYPE = 'online_checkin_open';

    private const UNKNOWN_HOURS = 24;

    /** เตือนไปแล้วทำไม่ทัน ไม่เตือนดีกว่า */
    private const UNKNOWN_STOP_HOURS = 3;

    private const FALLBACK_HOURS = 20;

    /** กลางคืนที่สนามบินต้นทาง — ปิดเช็กอินก่อนเช้าจริง ๆ เท่านั้นที่ปลุก */
    private const QUIET_FROM = 22;

    private const QUIET_TO = 7;

    public int $tries = 1;

    public int $timeout = 540;

    public function handle(OnlineCheckInService $checkIn, TravelReadinessService $readiness): void
    {
        $today = now('Asia/Bangkok')->startOfDay();

        TripSchedule::with('trip')
            ->where('status', '!=', 'cancelled')
            ->where('transport_type', TripSchedule::TRANSPORT_FLIGHT)
            ->whereDate('departure_date', '<=', $today->copy()->addDays(31)->toDateString())
            ->where(fn ($q) => $q->whereDate('return_date', '>=', $today->copy()->subDay()->toDateString())
                ->orWhere(fn ($one) => $one->whereNull('return_date')
                    ->whereDate('departure_date', '>=', $today->copy()->subDay()->toDateString())))
            ->get()
            ->reject(fn (TripSchedule $schedule) => $schedule->holdsTravelMessages())
            ->each(function (TripSchedule $schedule) use ($checkIn, $readiness) {
                $due = array_filter($checkIn->directions($schedule), fn (array $row) => $this->isDue($row));
                if ($due !== []) {
                    $this->remindRound($readiness, $schedule, $due);
                }
            });
    }

    /** @param  array<string, mixed>  $row */
    private function isDue(array $row): bool
    {
        $departs = $row['departs_at'] ? Carbon::parse($row['departs_at']) : null;
        if (! $departs) {
            return false;
        }

        [$from, $until] = match ($row['mode']) {
            OnlineCheckIn::ONLINE => [Carbon::parse($row['opens_at']), Carbon::parse($row['closes_at'])],
            OnlineCheckIn::UNKNOWN => [$departs->copy()->subHours(self::UNKNOWN_HOURS), $departs->copy()->subHours(self::UNKNOWN_STOP_HOURS)],
            default => [null, null],
        };

        return $from !== null && now()->gte($from) && now()->lt($until) && ! $this->isQuiet($row['timezone'], $until);
    }

    private function isQuiet(string $timezone, Carbon $until): bool
    {
        $local = now()->setTimezone($timezone);
        if ($local->hour >= self::QUIET_TO && $local->hour < self::QUIET_FROM) {
            return false;
        }

        $morning = $local->copy()->setTime(self::QUIET_TO, 0);
        if ($local->hour >= self::QUIET_FROM) {
            $morning->addDay();
        }

        return $until->gt($morning->addHours(2));
    }

    /** @param  array<int, array<string, mixed>>  $directions */
    private function remindRound(TravelReadinessService $readiness, TripSchedule $schedule, array $directions): void
    {
        $bookings = Booking::with(['passengers', 'members'])
            ->where('schedule_id', $schedule->id)
            ->where('status', 'confirmed')
            ->get();
        $answers = $readiness->answers($schedule, $bookings->flatMap(fn (Booking $b) => $b->passengers->pluck('id')));
        $withTicketFile = TravelFile::where('schedule_id', $schedule->id)->where('kind', 'eticket')->get();

        foreach ($bookings as $booking) {
            $linked = $booking->members
                ->where('status', BookingMember::STATUS_ACTIVE)
                ->whereNotNull('user_id')
                ->whereNotNull('passenger_id')
                ->keyBy(fn (BookingMember $member) => (int) $member->passenger_id);

            // เพื่อนที่ผูกชื่อแล้วดูแลของตัวเอง ที่เหลือเป็นของคนจอง
            $groups = $booking->passengers
                ->reject(fn (BookingPassenger $p) => $p->isNotGoing())
                ->groupBy(fn (BookingPassenger $p) => (int) ($linked->get((int) $p->id)?->user_id ?? $booking->user_id));

            foreach ($groups as $userId => $people) {
                foreach ($directions as $row) {
                    $todo = $people->reject(fn (BookingPassenger $p) => $answers->get($p->id, collect())->has($row['item']));
                    $hasCode = $todo->contains(fn (BookingPassenger $p) => filled($p->ticket_pnr)
                        || $withTicketFile->contains(fn (TravelFile $file) => $file->booking_passenger_id === null
                            || (int) $file->booking_passenger_id === (int) $p->id));
                    $lastChance = now()->gte(Carbon::parse($row['departs_at'])->subHours(self::FALLBACK_HOURS));

                    if ($userId > 0 && $todo->isNotEmpty() && ($hasCode || $lastChance)) {
                        $this->remindUser($schedule, $booking, (int) $userId, $row, $todo, $people->count() > 1, $hasCode);
                    }
                }
            }
        }
    }

    /** @param  array<string, mixed>  $row */
    private function remindUser(TripSchedule $schedule, Booking $booking, int $userId, array $row, Collection $todo, bool $named, bool $hasCode): void
    {
        // แถวนี้คือใบจองสิทธิ์ส่ง — สอง worker มาพร้อมกันก็ได้แค่ตัวเดียว
        $claimed = DB::table('online_checkin_notices')->insertOrIgnore([
            'booking_id' => $booking->id, 'schedule_id' => $schedule->id, 'user_id' => $userId,
            'direction' => $row['direction'], 'created_at' => now(),
        ]);
        if ($claimed === 0) {
            return;
        }

        AppLocale::withUser(User::find($userId), function () use ($schedule, $booking, $userId, $row, $todo, $named, $hasCode) {
            $open = $row['mode'] === OnlineCheckIn::ONLINE;
            $flight = $row['flight_no'] ?: $row['airline'] ?: __('เที่ยวบินของคุณ');
            $time = Carbon::parse($row[$open ? 'closes_at' : 'departs_at'])->setTimezone($row['timezone']);
            // ป้ายใน $row เป็นภาษาของงานในคิว (ไทย) ต้องเรียกใหม่ในภาษาของผู้รับ
            $label = Airports::timeLabel($row['timezone'], $row['from_code']);

            $lines = [
                $open
                    ? __('ปิดเช็กอิน :time (:label)', ['time' => AppLocale::shortDateTime($time), 'label' => $label])
                    : __('เครื่องออก :time (:label) เช็กกับสายการบินว่าเปิดเช็กอินออนไลน์หรือยัง', [
                        'time' => AppLocale::shortDateTime($time), 'label' => $label,
                    ]),
                $named ? __('ของ :names', ['names' => $todo->map(fn (BookingPassenger $p) => $p->displayName())->implode(', ')]) : null,
                $hasCode ? __('กดดูลิงก์และรหัสจอง') : __('ขอรหัสจองจากทีมงานได้ในแชท'),
            ];

            SmartNotification::send(
                $userId,
                self::TYPE,
                $open
                    ? __('เช็กอินออนไลน์ได้แล้ว :flight', ['flight' => $flight])
                    : __('ใกล้เวลาบินแล้ว เตรียมเช็กอิน :flight', ['flight' => $flight]),
                implode(' · ', array_filter($lines)),
                [
                    'route' => 'travel', 'focus' => 'checkin', 'direction' => $row['direction'],
                    'booking_ref' => $booking->booking_ref, 'schedule_id' => $schedule->id,
                ],
            );
        });
    }
}
