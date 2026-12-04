<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\PublicHoliday;
use App\Models\TripSchedule;
use App\Support\AppLocale;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * "วันหยุดยาว รถมารับช้า" — บอกว่าวันที่รถมารับลูกค้าตกอยู่ในช่วงที่ถนนออกจากเมืองติดหนักไหม
 *
 * ทุกช่วงหยุดยาว รถไปถึงจุดรับช้ากว่านัด 10–40 นาที เพราะเวลานัดตั้งตามถนนวันปกติ แล้วรถ
 * ติดตั้งแต่ก่อนถึงจุดแรกและช้าสะสมไปทุกจุด ตัวนี้ไม่แก้รถติด แต่บอกลูกค้าล่วงหน้า (ใบจอง +
 * เตือนวันก่อนเดินทาง + การ์ดวันเดินทาง) ลูกค้าที่รู้ก่อนจะไม่รู้สึกว่าโดนเบี้ยวนัด
 *
 * นับเป็นช่วงรถติด = วันก่อนเริ่มหยุดยาว (คนออกเดินทางคืนวันศุกร์/คืนก่อนวันหยุด) จนถึง
 * วันก่อนวันสุดท้าย — วันสุดท้ายคนขับรถกลับเข้าเมือง ไม่ใช่ทางที่รถเราออกไปรับ หยุดยาว =
 * วันหยุด (เสาร์ อาทิตย์ วันหยุดราชการ) ติดกันตั้งแต่ 3 วัน กติกาเดียวกับ LongWeekendService
 * เสาร์อาทิตย์ธรรมดาไม่นับ
 *
 * วันที่ทั้งหมดเป็นวันไทย ผลลัพธ์แคชตามวัน และล้างทันทีเมื่อแก้ตารางวันหยุด
 */
class HolidayRushService
{
    public const TIMEZONE = 'Asia/Bangkok';

    /** ดูวันหยุดรอบวันที่ถามกี่วัน — หยุดยาวที่ยาวที่สุดในไทยไม่เกินนี้ */
    private const LOOK_AROUND_DAYS = 12;

    private const GENERATION_KEY = 'holiday_rush:generation';

    /**
     * ช่วงหยุดยาวที่วันนี้ (วันไทย Y-m-d) ตกอยู่ — null = วันปกติ
     *
     * @return array{name: ?string, start: string, end: string, days: int}|null
     */
    public function forDate(CarbonInterface|string $date): ?array
    {
        $day = is_string($date)
            ? CarbonImmutable::parse($date, self::TIMEZONE)->startOfDay()
            : CarbonImmutable::parse($date->format('Y-m-d'), self::TIMEZONE)->startOfDay();

        $key = 'holiday_rush:'.$this->generation().':'.$day->toDateString();

        try {
            $period = Cache::remember($key, now()->addHours(6), fn () => $this->compute($day) ?? false);
        } catch (\Throwable) {
            $period = $this->compute($day) ?? false;
        }

        if (! is_array($period)) {
            return null;
        }

        $name = AppLocale::isForeign() && filled($period['name_en']) ? $period['name_en'] : $period['name'];

        return [
            'name' => $name,
            'start' => $period['start'],
            'end' => $period['end'],
            'days' => $period['days'],
        ];
    }

    /**
     * วันที่รถออกไปรับลูกค้าของรอบนี้ตกในช่วงหยุดยาวไหม — รอบที่บินไปไม่มีรถมารับ
     *
     * @return array{name: ?string, start: string, end: string, days: int}|null
     */
    public function forSchedule(?TripSchedule $schedule): ?array
    {
        if (! $schedule || $schedule->isFlight() || $schedule->status === 'cancelled') {
            return null;
        }

        // วันที่รถมารับจริง (รอบที่ออกคืนก่อนวันทริปคือวันก่อนหน้า) — เก็บเป็นเวลาไทย
        $pickupDay = $schedule->effectiveDepartureDate();

        return $pickupDay ? $this->forDate($pickupDay->format('Y-m-d')) : null;
    }

    /**
     * สิ่งที่ส่งให้แอปวาดบนใบจอง — เฉพาะใบที่ยังไม่ได้เดินทาง
     *
     * @return array{name: ?string, start: string, end: string, days: int, delay_from: int, delay_to: int}|null
     */
    public function forBooking(Booking $booking): ?array
    {
        if (! in_array($booking->status, ['pending', 'confirmed'], true)) {
            return null;
        }

        $schedule = $booking->schedule;
        if (! $schedule) {
            return null;
        }

        $pickupDay = $schedule->effectiveDepartureDate();
        if (! $pickupDay || $pickupDay->format('Y-m-d') < now(self::TIMEZONE)->toDateString()) {
            return null;
        }

        $period = $this->forSchedule($schedule);
        if (! $period) {
            return null;
        }

        [$from, $to] = self::delayRange();

        return $period + ['delay_from' => $from, 'delay_to' => $to];
    }

    /**
     * ช่วงนาทีที่บอกลูกค้าว่ารถอาจช้า — ตั้งได้ใน config/maps.php
     *
     * @return array{0: int, 1: int}
     */
    public static function delayRange(): array
    {
        $from = max(0, (int) config('maps.holiday_rush.delay_from', 15));
        $to = max($from, (int) config('maps.holiday_rush.delay_to', 40));

        return [$from, $to];
    }

    /** "ช่วงวันหยุดยาว (วันพ่อ) รถอาจถึงจุดรับช้ากว่านัด 15–40 นาที" — ข้อความไทยฝั่งเซิร์ฟเวอร์ */
    public function noteFor(array $period): string
    {
        [$from, $to] = self::delayRange();
        $name = trim((string) ($period['name'] ?? ''));
        $label = $name !== '' ? "ช่วงวันหยุดยาว ({$name})" : 'ช่วงวันหยุดยาว';

        return "{$label} รถติดหนัก รถอาจถึงจุดรับช้ากว่านัด {$from}–{$to} นาที";
    }

    /** ล้างแคชทั้งหมด — เรียกจาก PublicHoliday เมื่อแก้ตารางวันหยุด */
    public static function flush(): void
    {
        try {
            Cache::forever(self::GENERATION_KEY, (string) microtime(true));
        } catch (\Throwable) {
            // แคชล่ม = ทุกครั้งคิดใหม่จากตารางอยู่แล้ว
        }
    }

    private function generation(): string
    {
        try {
            return (string) (Cache::get(self::GENERATION_KEY) ?? '0');
        } catch (\Throwable) {
            return '0';
        }
    }

    /**
     * @return array{name: ?string, name_en: ?string, start: string, end: string, days: int}|null
     */
    private function compute(CarbonImmutable $day): ?array
    {
        $from = $day->subDays(self::LOOK_AROUND_DAYS);
        $to = $day->addDays(self::LOOK_AROUND_DAYS);

        $holidays = PublicHoliday::active()
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->orderBy('date')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (PublicHoliday $h) => $h->date->toDateString());

        if ($holidays->isEmpty()) {
            return null;
        }

        $isOff = fn (CarbonImmutable $d) => $d->isWeekend() || $holidays->has($d->toDateString());

        // ช่วงรถติดของวันนี้ = วันนี้เป็นวันหยุดที่ไม่ใช่วันสุดท้ายของช่วง หรือวันนี้คือวันก่อนเริ่มช่วง
        $anchor = match (true) {
            $isOff($day) && $isOff($day->addDay()) => $day,
            ! $isOff($day) && $isOff($day->addDay()) => $day->addDay(),
            default => null,
        };
        if ($anchor === null) {
            return null;
        }

        $start = $anchor;
        while ($start->subDay()->gte($from) && $isOff($start->subDay())) {
            $start = $start->subDay();
        }
        $end = $anchor;
        while ($end->addDay()->lte($to) && $isOff($end->addDay())) {
            $end = $end->addDay();
        }

        $days = (int) $start->diffInDays($end) + 1;
        if ($days < LongWeekendService::MIN_DAYS) {
            return null;
        }

        $first = null;
        for ($d = $start; $d->lte($end); $d = $d->addDay()) {
            if ($holidays->has($d->toDateString())) {
                $first = $holidays->get($d->toDateString())->first();
                break;
            }
        }

        return [
            'name' => $first ? (string) $first->name : null,
            'name_en' => $first && filled($first->name_en) ? (string) $first->name_en : null,
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'days' => $days,
        ];
    }
}
