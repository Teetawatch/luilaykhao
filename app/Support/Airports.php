<?php

namespace App\Support;

/**
 * ทะเบียนสนามบิน (รหัส IATA → เมือง ประเทศ เขตเวลา)
 *
 * ข้อมูลอยู่ใน resources/data/airports.json ที่เดียว — เว็บแอดมินอ่านไฟล์เดียวกัน
 * (resources/js/lib/airports.js) จึงบอกได้ตั้งแต่ตอนกรอกว่ารหัสนี้คือที่ไหน เวลาอะไร
 *
 * มีเฉพาะสนามบินที่เราบินไปหรือใช้ต่อเครื่อง ไม่ใช่ทุกสนามบินในโลก — รหัสที่ไม่มี
 * ในนี้ยังกรอกได้ แอดมินเลือกเขตเวลาของขานั้นเองแทน
 */
class Airports
{
    public const PATH = 'data/airports.json';

    private const HOME_TIMEZONE = 'Asia/Bangkok';

    /** @var array<string, array<string, string>>|null */
    private static ?array $list = null;

    /** @return array<string, array<string, string>> */
    public static function all(): array
    {
        return self::$list ??= json_decode((string) file_get_contents(resource_path(self::PATH)), true) ?: [];
    }

    /**
     * รหัสสนามบินในข้อความที่แอดมินพิมพ์: "BKK", "bkk", "กรุงเทพฯ (BKK)", "Tokyo NRT"
     * — เฉพาะรหัสที่อยู่ในทะเบียน คำสามตัวอักษรอื่น ๆ ไม่ใช่สนามบิน
     */
    public static function codeIn(?string $text): ?string
    {
        $text = trim((string) $text);
        if ($text === '') {
            return null;
        }

        $list = self::all();
        if (isset($list[strtoupper($text)])) {
            return strtoupper($text);
        }

        preg_match_all('/(?<![A-Za-z])[A-Z]{3}(?![A-Za-z])/', $text, $matches);
        foreach ($matches[0] as $code) {
            if (isset($list[$code])) {
                return $code;
            }
        }

        return null;
    }

    public static function timezone(?string $code): ?string
    {
        return self::all()[$code ?? '']['tz'] ?? null;
    }

    public static function country(?string $code): ?string
    {
        return self::all()[$code ?? '']['country'] ?? null;
    }

    /** ชื่อเมืองในภาษาปัจจุบัน */
    public static function city(?string $code): ?string
    {
        $row = self::all()[$code ?? ''] ?? null;

        return $row[app()->getLocale()] ?? $row['en'] ?? null;
    }

    /** "กรุงเทพฯ (สุวรรณภูมิ)" / "Tokyo (Narita)" — เมืองที่มีสนามบินเดียวไม่มีวงเล็บ */
    public static function name(?string $code): ?string
    {
        $row = self::all()[$code ?? ''] ?? null;
        if (! $row) {
            return null;
        }

        $airport = AppLocale::isForeign() ? ($row['airport_en'] ?? null) : ($row['airport_th'] ?? null);

        return $airport ? self::city($code).' ('.$airport.')' : self::city($code);
    }

    /**
     * "เวลาไทย" / "เวลาโตเกียว" / "เวลาท้องถิ่น" — ป้ายกำกับเวลาทุกตัวของเที่ยวบิน
     *
     * เวลาบนตั๋วเครื่องบินเป็นเวลาท้องถิ่นของสนามบินนั้นเสมอ คนที่ไม่เคยบินอ่าน
     * "ถึง 06:10" เป็นเวลาไทยแล้วนัดรถมารับผิดไปหลายชั่วโมง
     */
    public static function timeLabel(?string $timezone, ?string $code = null): string
    {
        if ($timezone === self::HOME_TIMEZONE) {
            return __('เวลาไทย');
        }

        $city = $timezone !== null && self::timezone($code) === $timezone
            ? self::city($code)
            : self::cityOfTimezone($timezone);

        return $city ? __('เวลา:city', ['city' => $city]) : __('เวลาท้องถิ่น');
    }

    private static function cityOfTimezone(?string $timezone): ?string
    {
        foreach (self::all() as $code => $row) {
            if ($row['tz'] === $timezone) {
                return self::city($code);
            }
        }

        return null;
    }
}
