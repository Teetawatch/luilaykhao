<?php

namespace App\Services;

use App\Models\TripSchedule;
use App\Support\Airports;
use App\Support\FlightPlan;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * ช่วง "อยู่กับเที่ยวบิน" ของการ์ดวันเดินทาง: หลังเช็คอินกับทีมงานจนเครื่องลง
 * ระหว่างต่อเครื่อง และขากลับทั้งขา
 *
 * เวลาที่พิมพ์เป็นเวลาท้องถิ่นของสนามบินนั้น (ตรงกับบนตั๋วและป้ายในสนามบิน) ส่วน
 * การนับถอยหลังและการเลือกช่วงใช้เวลาไทยของขณะเดียวกัน ขาที่ยังไม่รู้เวลาออก
 * ไม่มีช่วงให้โชว์ — ไม่เดา
 *
 * ใช้ชื่อช่วงเดิม (preparing/boarding/onboard) เพราะแอปรุ่นที่อยู่ในมือลูกค้าวาดเป็นแล้ว
 */
class TripActivityFlight
{
    /** เริ่มโชว์ขากลับก่อนเครื่องออกกี่ชั่วโมง — พอให้เก็บของออกจากโรงแรม */
    private const RETURN_WINDOW_HOURS = 6;

    private const BOARDING_MINUTES = 60;

    /** ลงเครื่องแล้วยังโชว์สายพานกระเป๋าอีกนานเท่านี้ (นาที) */
    private const LANDED_MINUTES = 60;

    /** ไม่รู้เวลาถึง — ถือว่ายังบินอยู่ไม่เกินเท่านี้ (ชั่วโมง) */
    private const UNKNOWN_FLIGHT_HOURS = 3;

    public function __construct(private TripActivityCard $card) {}

    /**
     * ช่วงของเที่ยวบิน ณ เวลานี้ — null = ตอนนี้ไม่ได้อยู่กับเที่ยวบินขาไหน
     *
     * @param  Carbon  $now  เลขนาฬิกาไทย (ดู TripActivityService::nowThai)
     * @param  bool  $boarded  เช็คอินกับทีมงานแล้ว — ก่อนนั้นช่วงรอขาแรกเป็นเรื่องของการนัดเจอ
     * @return array<string, mixed>|null
     */
    public function leg(TripSchedule $schedule, Carbon $now, bool $boarded): ?array
    {
        $legs = $schedule->flightLegs();

        return $this->outbound($legs['outbound'], $now, $boarded)
            ?? $this->homebound($legs['return'], $now);
    }

    /** เที่ยวบินขาไปขาแรกถูกยกเลิก — ต้องบอกแม้ยังไม่ได้เจอทีมงาน */
    public function cancelledOutbound(TripSchedule $schedule): ?array
    {
        $first = $schedule->flightLegs()['outbound'][0] ?? null;

        return ($first['status']['state'] ?? null) === 'cancelled' ? $this->cancelled($first, 'flight', 0) : null;
    }

    /** ประตู อาคาร เคาน์เตอร์ ของขาไปขาแรก — null เมื่อยังไม่มีอะไรให้บอก */
    public function outboundSpot(TripSchedule $schedule): ?string
    {
        $first = $schedule->flightLegs()['outbound'][0] ?? null;

        return $first ? $this->spot($first) : null;
    }

    /** @param  list<array<string, mixed>>  $legs */
    private function outbound(array $legs, Carbon $now, bool $boarded): ?array
    {
        $first = $legs[0] ?? null;
        $departs = $first ? FlightPlan::thaiMoment($first, 'depart_at_thai') : null;
        if (! $departs || (! $boarded && $now->lt($departs))) {
            return null;
        }

        return $this->current($legs, $now, returning: false);
    }

    /** @param  list<array<string, mixed>>  $legs */
    private function homebound(array $legs, Carbon $now): ?array
    {
        $departs = isset($legs[0]) ? FlightPlan::thaiMoment($legs[0], 'depart_at_thai') : null;

        return $departs && $now->gte($departs->copy()->subHours(self::RETURN_WINDOW_HOURS))
            ? $this->current($legs, $now, returning: true)
            : null;
    }

    /** @param  list<array<string, mixed>>  $legs */
    private function current(array $legs, Carbon $now, bool $returning): ?array
    {
        $steps = $returning ? 'flight_home' : 'flight';
        $last = count($legs) - 1;

        foreach ($legs as $index => $leg) {
            $departs = FlightPlan::thaiMoment($leg, 'depart_at_thai');
            if (! $departs) {
                continue;
            }

            $state = $leg['status']['state'] ?? null;
            $arrives = FlightPlan::thaiMoment($leg, 'arrive_at_thai');
            $until = $arrives ?? $departs->copy()->addHours(self::UNKNOWN_FLIGHT_HOURS);

            if ($state === 'cancelled') {
                if ($now->lt($until)) {
                    return $this->cancelled($leg, $steps, $returning ? 0 : 2);
                }

                continue;
            }

            if ($state !== 'departed' && $state !== 'landed' && $now->lt($departs)) {
                return $this->waiting($leg, $departs, $now, $returning, $index > 0);
            }

            if ($state !== 'landed' && $now->lt($until)) {
                return $this->flying($leg, $arrives, $steps, $returning ? 2 : 3);
            }

            if ($index === $last && $now->lt($until->copy()->addMinutes(self::LANDED_MINUTES))) {
                return $this->landed($leg, $steps);
            }
        }

        return null;
    }

    private function waiting(array $leg, Carbon $departs, Carbon $now, bool $returning, bool $connecting): array
    {
        $minutes = max(0, (int) ceil($now->diffInMinutes($departs, false)));
        $boarding = $minutes <= self::BOARDING_MINUTES || ($leg['status']['state'] ?? null) === 'boarding';
        $local = Carbon::parse($leg['effective_depart_at']);
        $time = $this->card->clock($local);
        $spot = $this->spot($leg);
        $delayed = ($leg['status']['state'] ?? null) === 'delayed' ? $leg['status']['label'] : null;

        return [
            // เช็คอินกับทีมงานแล้ว ยังไม่ถึงเวลาขึ้นเครื่อง = ช่วงเดิมของการ์ด ไม่ต้องสั่นซ้ำ
            'stage' => match (true) {
                $boarding => 'boarding',
                $returning || $connecting => 'preparing',
                default => 'onboard',
            },
            'headline' => match (true) {
                $connecting => __('ต่อเครื่อง ออก :time', ['time' => $time]),
                $returning => __('เที่ยวบินกลับออก :time', ['time' => $time]),
                default => __('เครื่องออก :time', ['time' => $time]),
            },
            'detail' => $this->join($this->flight($leg), $delayed, $spot)
                ?? __('ไปที่ประตูขึ้นเครื่องได้เลย'),
            'progress' => $boarding ? 0.9 : ($returning || $connecting ? 0.25 : 1.0),
            'eta_minutes' => $minutes,
            'card' => [
                ...$this->card->steps($returning ? 'flight_home' : 'flight', match (true) {
                    ! $returning => 2,
                    $boarding => 1,
                    default => 0,
                }),
                'caption' => match (true) {
                    $delayed !== null => __('เครื่องออก (เวลาใหม่)'),
                    $connecting => __('ต่อเครื่อง'),
                    $returning => __('เที่ยวบินกลับ'),
                    default => __('เครื่องออก'),
                },
                'title' => $time,
                'countdown_to' => $this->card->countdownTo($departs),
                'place' => $spot,
                'note' => $this->join($this->flight($leg), $this->foreignTime($leg, 'depart')),
                'short_text' => $local->format('H:i'),
            ],
        ];
    }

    private function flying(array $leg, ?Carbon $arrives, string $steps, int $step): array
    {
        $city = $this->city($leg);
        $local = $arrives ? Carbon::parse($leg['effective_arrive_at']) : null;
        $zone = $local ? $this->foreignTime($leg, 'arrive') : null;

        return [
            'stage' => 'onboard',
            'headline' => $local
                ? __('ถึง:city :time', ['city' => $city, 'time' => $this->card->clock($local)])
                : __('กำลังบินไป:city', ['city' => $city]),
            'detail' => $this->join($this->flight($leg), $zone) ?? __('เดินทางปลอดภัย'),
            'progress' => 1.0,
            'card' => [
                ...$this->card->steps($steps, $step),
                ...($local ? [
                    'caption' => __('เครื่องลง'),
                    'title' => $this->card->clock($local),
                    'countdown_to' => $this->card->countdownTo($arrives),
                    'short_text' => $local->format('H:i'),
                ] : []),
                'place' => $city,
                'note' => $this->join($this->flight($leg), $zone),
            ],
        ];
    }

    private function landed(array $leg, string $steps): array
    {
        $belt = $leg['status']['belt'] ?? null;

        return [
            'stage' => 'onboard',
            'headline' => __('ถึง:cityแล้ว', ['city' => $this->city($leg)]),
            'detail' => $belt
                ? __('รับกระเป๋าที่สายพาน :belt', ['belt' => $belt])
                : __('ตรวจของบนที่นั่งให้ครบก่อนลงจากเครื่อง'),
            'progress' => 1.0,
            'card' => $this->card->steps($steps, 3),
        ];
    }

    private function cancelled(array $leg, string $steps, int $step): array
    {
        return [
            'stage' => 'preparing',
            'headline' => __(':flight ถูกยกเลิก', ['flight' => Str::ucfirst($this->flight($leg) ?? __('เที่ยวบินของคุณ'))]),
            'detail' => ($leg['status']['message'] ?? null) ?: __('ทีมงานจะแจ้งเที่ยวบินใหม่ในแชทของทริป'),
            'progress' => 0.0,
            'card' => $this->card->steps($steps, $step),
        ];
    }

    private function flight(array $leg): ?string
    {
        $label = FlightPlan::label($leg);

        return $label ? __('เที่ยวบิน :flight', ['flight' => $label]) : null;
    }

    /** ค่าที่แจ้งหน้างานชนะค่าในแผน */
    private function spot(array $leg): ?string
    {
        $status = $leg['status'] ?? [];
        $terminal = ($status['terminal'] ?? null) ?: ($leg['terminal'] ?? null);
        $counter = ($status['checkin_counter'] ?? null) ?: ($leg['checkin_counter'] ?? null);
        $gate = $status['gate'] ?? null;

        return $this->join(
            $gate ? __('ประตู :gate', ['gate' => $gate]) : null,
            $terminal ? __('อาคาร :terminal', ['terminal' => $terminal]) : null,
            // มีประตูแล้วแปลว่าผ่านเคาน์เตอร์มาแล้ว
            $counter && ! $gate ? __('เคาน์เตอร์ :counter', ['counter' => $counter]) : null,
        );
    }

    /** "เวลาโตเกียว" — เวลาไทยไม่ต้องบอก ป้ายบอกเฉพาะตอนที่อ่านแล้วเข้าใจผิดได้ */
    private function foreignTime(array $leg, string $end): ?string
    {
        $zone = $leg[$end === 'depart' ? 'from_timezone' : 'to_timezone'];

        return $zone === FlightPlan::HOME_TIMEZONE ? null : $leg["{$end}_time_label"];
    }

    private function city(array $leg): string
    {
        return Airports::city($leg['to_code']) ?? (trim((string) ($leg['to'] ?? '')) ?: __('ที่หมาย'));
    }

    private function join(?string ...$parts): ?string
    {
        return implode(' · ', array_filter($parts)) ?: null;
    }
}
