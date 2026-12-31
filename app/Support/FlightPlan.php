<?php

namespace App\Support;

use App\Models\TripSchedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * ขาบินของรอบที่บินไป: จัดรูปตอนบันทึก และเติมสิ่งที่ client ต้องใช้วาดตอนส่งออก
 *
 * เวลาใน `trip_schedules.flights` คือเวลาท้องถิ่นของสนามบินนั้น เหมือนที่พิมพ์บน
 * ตั๋ว ไม่เคยถูกแปลง เขตเวลาหาจากรหัสสนามบิน ถ้าไม่รู้จักรหัสค่อยใช้ที่แอดมินเลือก
 * และท้ายสุดเดาจากปลายทางของทริป (เฉพาะปลายที่รู้แน่: ออกจากไทย กลับถึงไทย)
 *
 * สถานะสด (ดีเลย์ เกต) อยู่คนละคอลัมน์ (`flight_status` คีย์ด้วย id ของขา) เพราะ
 * ฟอร์มรอบของแอดมินบันทึก `flights` ทับทั้งก้อน — เปิดฟอร์มค้างไว้แล้วกดบันทึก
 * ต้องไม่ลบเกตที่สตาฟเพิ่งกรอกที่สนามบิน
 */
class FlightPlan
{
    public const HOME_TIMEZONE = 'Asia/Bangkok';

    /** ช่องที่แอดมินกรอกต่อหนึ่งขา — กฎใน StoreScheduleRequest::flightPlanRules() */
    public const FIELDS = [
        'direction', 'airline', 'flight_no', 'from', 'to', 'depart_at', 'arrive_at',
        'from_timezone', 'to_timezone', 'terminal', 'checkin_counter', 'note',
    ];

    /** ต่อเครื่องนานกว่านี้คือคนละช่วงของทริป ไม่ใช่การรอต่อเครื่อง */
    private const MAX_LAYOVER_HOURS = 36;

    /**
     * ก่อนบันทึก: ทุกขามี id ประจำตัว — ขาที่ส่งมาโดยไม่มี id (ฟอร์มรุ่นเก่า) ใช้ id
     * ของขาเดิมที่ตรงกัน ไม่งั้นสถานะไฟลต์ที่แจ้งไปแล้วจะหลุดจากขาของมัน
     *
     * @param  array<int, mixed>|null  $legs
     * @param  array<int, mixed>|null  $previous
     * @return list<array<string, mixed>>|null
     */
    public static function normalize(?array $legs, ?array $previous = null): ?array
    {
        if ($legs === null) {
            return null;
        }

        $known = [];
        foreach ($previous ?? [] as $leg) {
            if (is_array($leg) && filled($leg['id'] ?? null)) {
                $known[self::fingerprint($leg)] ??= (string) $leg['id'];
            }
        }

        $used = [];
        $result = [];

        foreach ($legs as $leg) {
            if (! is_array($leg)) {
                continue;
            }

            $id = filled($leg['id'] ?? null) ? (string) $leg['id'] : ($known[self::fingerprint($leg)] ?? null);
            if ($id === null || isset($used[$id])) {
                $id = Str::lower(Str::random(10));
            }
            $used[$id] = true;

            $row = ['id' => $id];
            foreach (self::FIELDS as $field) {
                $row[$field] = blank($leg[$field] ?? null) ? null : $leg[$field];
            }
            $row['direction'] ??= 'outbound';
            $result[] = $row;
        }

        return $result;
    }

    /** @param  array<string, mixed>  $leg */
    private static function fingerprint(array $leg): string
    {
        return implode('|', [
            $leg['direction'] ?? 'outbound',
            Str::upper(preg_replace('/\s+/', '', (string) ($leg['flight_no'] ?? ''))),
            Str::upper(trim((string) ($leg['from'] ?? ''))),
            Str::upper(trim((string) ($leg['to'] ?? ''))),
        ]);
    }

    /**
     * ขาบินพร้อมเขตเวลา ระยะเวลาบิน เวลาต่อเครื่อง และสถานะสด
     *
     * @return array{outbound: list<array<string, mixed>>, return: list<array<string, mixed>>}
     */
    public static function present(TripSchedule $schedule): array
    {
        $legs = array_values(array_filter($schedule->flights ?? [], 'is_array'));
        if ($legs === []) {
            return ['outbound' => [], 'return' => []];
        }

        $statuses = $schedule->flight_status ?? [];

        return [
            'outbound' => self::direction($schedule, $legs, $statuses, returning: false),
            'return' => self::direction($schedule, $legs, $statuses, returning: true),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $legs
     * @param  array<string, array<string, mixed>>  $statuses
     * @return list<array<string, mixed>>
     */
    private static function direction(TripSchedule $schedule, array $legs, array $statuses, bool $returning): array
    {
        $legs = array_values(array_filter($legs, fn (array $leg) => (($leg['direction'] ?? null) === 'return') === $returning));
        $last = count($legs) - 1;
        $rows = [];

        foreach ($legs as $index => $leg) {
            $fromCode = Airports::codeIn($leg['from'] ?? null);
            $toCode = Airports::codeIn($leg['to'] ?? null);

            $fromTz = self::zone($leg['from_timezone'] ?? null) ?? Airports::timezone($fromCode)
                ?? match (true) {
                    ! $returning && $index === 0 => self::HOME_TIMEZONE,
                    $returning && $index === 0 => $schedule->trip?->destinationTimezone(),
                    default => null,
                };
            $toTz = self::zone($leg['to_timezone'] ?? null) ?? Airports::timezone($toCode)
                ?? match (true) {
                    $returning && $index === $last => self::HOME_TIMEZONE,
                    ! $returning && $index === $last => $schedule->trip?->destinationTimezone(),
                    default => null,
                };

            $airlineCode = Airlines::codeOf($leg);
            $status = $statuses[$leg['id'] ?? ''] ?? null;
            $departAt = $status['depart_at'] ?? $leg['depart_at'] ?? null;
            $arriveAt = $status['arrive_at'] ?? $leg['arrive_at'] ?? null;
            $departs = self::instant($departAt, $fromTz);
            $arrives = self::instant($arriveAt, $toTz);

            $rows[] = [
                'id' => $leg['id'] ?? null,
                ...array_fill_keys(self::FIELDS, null),
                ...array_intersect_key($leg, array_flip(self::FIELDS)),
                'direction' => $returning ? 'return' : 'outbound',
                'airline_code' => $airlineCode,
                'airline_logo_url' => Airlines::logoUrl($airlineCode),
                'from_code' => $fromCode,
                'to_code' => $toCode,
                'from_name' => Airports::name($fromCode),
                'to_name' => Airports::name($toCode),
                'from_timezone' => $fromTz,
                'to_timezone' => $toTz,
                'depart_time_label' => Airports::timeLabel($fromTz, $fromCode),
                'arrive_time_label' => Airports::timeLabel($toTz, $toCode),
                // เวลาที่ใช้จริงตอนนี้ (ดีเลย์แล้ว = เวลาใหม่) เป็นเวลาท้องถิ่น และเวลาไทยของขณะเดียวกัน
                'effective_depart_at' => self::wallClock($departAt),
                'effective_arrive_at' => self::wallClock($arriveAt),
                'depart_at_thai' => $departs?->copy()->setTimezone(self::HOME_TIMEZONE)->format('Y-m-d H:i:s'),
                'arrive_at_thai' => $arrives?->copy()->setTimezone(self::HOME_TIMEZONE)->format('Y-m-d H:i:s'),
                'duration_minutes' => self::minutesBetween($departs, $arrives, 24),
                'layover_minutes' => null,
                'status' => $status ? self::presentStatus($status) : null,
                '_departs' => $departs,
                '_arrives' => $arrives,
            ];
        }

        foreach ($rows as $index => &$row) {
            $next = $rows[$index + 1] ?? null;
            $row['layover_minutes'] = $next
                ? self::minutesBetween($row['_arrives'], $next['_departs'], self::MAX_LAYOVER_HOURS)
                : null;
        }
        unset($row);

        return array_map(fn (array $row) => array_diff_key($row, ['_departs' => 1, '_arrives' => 1]), $rows);
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array<string, mixed>
     */
    private static function presentStatus(array $status): array
    {
        $state = $status['state'] ?? 'on_time';

        return [
            'state' => $state,
            'label' => self::stateLabel($state),
            'gate' => $status['gate'] ?? null,
            'terminal' => $status['terminal'] ?? null,
            'checkin_counter' => $status['checkin_counter'] ?? null,
            'belt' => $status['belt'] ?? null,
            'message' => $status['message'] ?? null,
            'depart_at' => $status['depart_at'] ?? null,
            'arrive_at' => $status['arrive_at'] ?? null,
            'updated_at' => $status['updated_at'] ?? null,
        ];
    }

    public const STATES = [
        'on_time' => 'ตรงเวลา',
        'delayed' => 'ดีเลย์',
        'boarding' => 'เรียกขึ้นเครื่องแล้ว',
        'departed' => 'เครื่องออกแล้ว',
        'landed' => 'เครื่องลงแล้ว',
        'cancelled' => 'ยกเลิกเที่ยวบิน',
    ];

    public static function stateLabel(string $state): string
    {
        return __(self::STATES[$state] ?? self::STATES['on_time']);
    }

    /** "TG319" · "Thai Airways TG319" — ชื่อเรียกของขาหนึ่ง; null เมื่อยังไม่รู้เที่ยวบิน */
    public static function label(array $leg): ?string
    {
        return trim(($leg['airline'] ?? '').' '.($leg['flight_no'] ?? '')) ?: null;
    }

    /** เวลาไทยของเวลาออก/ถึงที่ใช้จริง ในรูปเดียวกับ departs_at (เลขนาฬิกาไทยใน Carbon ธรรมดา) */
    public static function thaiMoment(array $leg, string $key): ?Carbon
    {
        return filled($leg[$key] ?? null) ? Carbon::parse($leg[$key]) : null;
    }

    private static function zone(mixed $timezone): ?string
    {
        return is_string($timezone) && in_array($timezone, timezone_identifiers_list(), true) ? $timezone : null;
    }

    private static function wallClock(mixed $value): ?string
    {
        try {
            return filled($value) ? Carbon::parse((string) $value)->format('Y-m-d H:i:s') : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function instant(mixed $value, ?string $timezone): ?Carbon
    {
        $wallClock = self::wallClock($value);

        return $wallClock !== null && $timezone !== null ? Carbon::parse($wallClock, $timezone) : null;
    }

    /** เกินเพดาน/ติดลบ = เวลาที่กรอกผิด ไม่แสดงดีกว่าแสดงเลขมั่ว */
    private static function minutesBetween(?Carbon $from, ?Carbon $to, int $maxHours): ?int
    {
        if (! $from || ! $to) {
            return null;
        }

        $minutes = (int) round($from->diffInMinutes($to, false));

        return $minutes > 0 && $minutes <= $maxHours * 60 ? $minutes : null;
    }
}
