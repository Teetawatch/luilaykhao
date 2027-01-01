<?php

namespace App\Support;

use App\Models\Airline;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * สายการบินของขาบินหนึ่ง และโลโก้ที่ทีมงานอัปโหลดไว้
 *
 * แอดมินไม่ต้องเลือกสายการบินเพิ่ม: เลขเที่ยวบินขึ้นต้นด้วยรหัสสายการบินอยู่แล้ว
 * ("TG676") ถ้ายังไม่มีเลขค่อยเทียบจากชื่อที่พิมพ์ ชื่อที่ไม่รู้จัก = ไม่มีโลโก้
 * ไม่เดา — โลโก้ผิดสายทำให้ลูกค้าไปต่อแถวผิดเคาน์เตอร์
 */
class Airlines
{
    public const PATH = 'data/airlines.json';

    // เปลี่ยนคีย์เมื่อเพิ่มช่องในแคช ไม่งั้นหลัง deploy จะอ่านแถวเก่าที่ไม่มีช่องใหม่ไปอีกหนึ่งวัน
    private const CACHE_KEY = 'airlines:custom:v2';

    /** @var array<string, array{en: string, th: string, names: list<string>}>|null */
    private static ?array $list = null;

    /** @return array<string, array{en: string, th: string, names: list<string>}> */
    public static function all(): array
    {
        return self::$list ??= json_decode((string) file_get_contents(resource_path(self::PATH)), true) ?: [];
    }

    /** @param  array<string, mixed>  $leg */
    public static function codeOf(array $leg): ?string
    {
        return self::codeInFlightNo($leg['flight_no'] ?? null) ?? self::codeByName($leg['airline'] ?? null);
    }

    /** "TG676", "tg 676", "5J-123" → รหัสสองตัว; เลขล้วนไม่ใช่รหัส */
    public static function codeInFlightNo(mixed $flightNo): ?string
    {
        $text = Str::upper(trim((string) $flightNo));

        return preg_match('/^([A-Z][A-Z0-9]|[0-9][A-Z])[\s-]*\d{1,4}[A-Z]?(?![A-Z0-9])/', $text, $m) ? $m[1] : null;
    }

    public static function logoUrl(?string $code): ?string
    {
        return $code === null ? null : MediaDisk::url(self::custom()[$code]['logo_path'] ?? null);
    }

    /**
     * เวลาเช็กอินออนไลน์ที่ทีมงานกรอกทับ — null = ใช้ค่าตั้งต้นของ {@see OnlineCheckIn}
     *
     * @return array{mode: string, url: ?string, opens_hours: ?int, closes_minutes: ?int, checked_at: ?string}|null
     */
    public static function checkIn(?string $code): ?array
    {
        return $code === null ? null : (self::custom()[$code]['checkin'] ?? null);
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private static function codeByName(mixed $name): ?string
    {
        $name = self::plain($name);
        if ($name === '') {
            return null;
        }

        foreach (self::custom() as $code => $row) {
            if (self::plain($row['name']) === $name) {
                return (string) $code;
            }
        }

        foreach (self::all() as $code => $row) {
            foreach ([$row['en'], $row['th'], ...$row['names']] as $known) {
                if (self::plain($known) === $name) {
                    return (string) $code;
                }
            }
        }

        return null;
    }

    private static function plain(mixed $text): string
    {
        return Str::lower(preg_replace('/[\s\'’.-]+/u', '', (string) $text));
    }

    /** @return array<string, array{name: ?string, logo_path: ?string, checkin: ?array<string, mixed>}> */
    private static function custom(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addDay(), fn () => Airline::query()
            ->get()
            ->mapWithKeys(fn (Airline $row) => [$row->code => [
                'name' => $row->name,
                'logo_path' => $row->logo_path,
                'checkin' => $row->checkIn(),
            ]])
            ->all());
    }
}
