<?php

namespace App\Support;

/**
 * ตัวเลือกสัญชาติของผู้เดินทาง สำหรับหน้า Blade (ลิงก์กรอกข้อมูล /r/ /g/ /p/)
 *
 * ครบทุกประเทศ ไม่ใช่แค่ปลายทางที่เราพาไป — {@see Countries} คือทะเบียน "ปลายทาง"
 * (วีซ่า เบอร์ฉุกเฉิน) มีไม่กี่สิบประเทศ ลูกค้าต่างชาติที่มาเที่ยวในไทยมาจากที่ไหน
 * ก็ได้ รายการรหัสตรงกับ resources/js/lib/nationalities.js ของ SPA (แก้ที่หนึ่งต้อง
 * แก้อีกที่) ชื่อประเทศให้ intl แปลตามภาษาของหน้า เครื่องที่ไม่มี intl ได้รหัสแทน
 * ซึ่งยังเลือกได้ถูกต้อง
 */
class Nationalities
{
    private const CODES = 'AD AE AF AG AI AL AM AO AR AT AU AW AZ BA BB BD BE BF BG BH BI BJ BM BN BO BR BS BT BW BY BZ '
        .'CA CD CF CG CH CI CK CL CM CN CO CR CU CV CY CZ DE DJ DK DM DO DZ EC EE EG ER ES ET FI FJ FM FO FR '
        .'GA GB GD GE GH GI GL GM GN GQ GR GT GU GW GY HK HN HR HT HU ID IE IL IN IQ IR IS IT JM JO JP '
        .'KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MG MH MK ML MM MN MO '
        .'MR MT MU MV MW MX MY MZ NA NC NE NG NI NL NO NP NR NZ OM PA PE PF PG PH PK PL PR PS PT PW PY QA '
        .'RO RS RU RW SA SB SC SD SE SG SI SK SL SM SN SO SR SS ST SV SY SZ TD TG TH TJ TL TM TN TO TR TT TV TW TZ '
        .'UA UG US UY UZ VA VC VE VN VU WS XK YE ZA ZM ZW';

    /**
     * สัญชาติที่มาเที่ยวกับเราบ่อย — ขึ้นก่อนในรายการ จะได้ไม่ต้องเลื่อนหาใน 200 ประเทศ
     * (เพื่อนบ้าน + จีน/มาเลย์/สิงคโปร์ + ตลาดยุโรป/อเมริกา/เอเชียตะวันออก)
     */
    public const POPULAR = ['CN', 'MY', 'SG', 'LA', 'MM', 'KH', 'VN', 'IN', 'JP', 'KR', 'TW', 'HK', 'US', 'GB', 'DE', 'FR', 'AU', 'RU'];

    /** @return list<string> */
    public static function codes(): array
    {
        return explode(' ', self::CODES);
    }

    public static function exists(?string $code): bool
    {
        return $code !== null && in_array(strtoupper($code), self::codes(), true);
    }

    /** 'JP' → 🇯🇵 */
    public static function flag(string $code): string
    {
        $code = strtoupper($code);
        if (! preg_match('/^[A-Z]{2}$/', $code)) {
            return '';
        }

        return mb_chr(0x1F1E6 + ord($code[0]) - 65).mb_chr(0x1F1E6 + ord($code[1]) - 65);
    }

    /** ชื่อประเทศในภาษาของหน้า — "ญี่ปุ่น" / "Japan"; ไม่มี intl คืนรหัส */
    public static function name(?string $code, ?string $locale = null): ?string
    {
        if (! self::exists($code)) {
            return null;
        }

        $code = strtoupper((string) $code);
        if (class_exists(\Locale::class)) {
            $name = \Locale::getDisplayRegion('-'.$code, $locale ?? app()->getLocale());
            if (is_string($name) && $name !== '' && $name !== $code) {
                return $name;
            }
        }

        return Countries::name($code) ?? $code;
    }

    /** "🇯🇵 ญี่ปุ่น" — ป้ายที่เอาไปแสดงได้เลย */
    public static function label(?string $code, ?string $locale = null): ?string
    {
        $name = self::name($code, $locale);

        return $name === null ? null : trim(self::flag((string) $code).' '.$name);
    }

    /**
     * ประเทศอื่นทั้งหมดยกเว้นไทย เรียงตามชื่อในภาษาของหน้า — ไทยมีปุ่มของตัวเอง
     * อยู่แล้วบนฟอร์ม จึงไม่อยู่ในรายการ "ชาวต่างชาติ"
     *
     * @return list<array{code: string, name: string, flag: string}>
     */
    public static function foreignOptions(?string $locale = null): array
    {
        $locale ??= app()->getLocale();

        $options = [];
        foreach (self::codes() as $code) {
            if ($code === Countries::HOME) {
                continue;
            }
            $options[] = ['code' => $code, 'name' => (string) self::name($code, $locale), 'flag' => self::flag($code)];
        }

        $collator = class_exists(\Collator::class) ? new \Collator($locale) : null;
        usort($options, fn ($a, $b) => $collator
            ? $collator->compare($a['name'], $b['name'])
            : strcmp($a['name'], $b['name']));

        return $options;
    }

    /**
     * รายการเดียวกับ {@see foreignOptions()} แยกเป็น "ที่พบบ่อย" กับ "ทั้งหมด" สำหรับ optgroup
     * — แต่ละประเทศอยู่กลุ่มเดียว (option ซ้ำค่าทำให้ selected ไม่แน่นอน)
     *
     * @return array{popular: list<array{code: string, name: string, flag: string}>, others: list<array{code: string, name: string, flag: string}>}
     */
    public static function foreignGroups(?string $locale = null): array
    {
        $all = collect(self::foreignOptions($locale));
        $popular = $all->whereIn('code', self::POPULAR)
            ->sortBy(fn ($option) => array_search($option['code'], self::POPULAR, true))
            ->values()->all();

        return [
            'popular' => $popular,
            'others' => $all->whereNotIn('code', self::POPULAR)->values()->all(),
        ];
    }
}
