<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;

/**
 * ภาษาของข้อความที่ server สร้างให้ลูกค้า
 *
 * ภาษาไทยคือภาษาต้นฉบับ: ข้อความในโค้ดเขียนเป็นไทย แล้วครอบด้วย `__()` ส่วน
 * คำแปลอยู่ใน `lang/en.json` และ `lang/zh.json` (จีนตัวย่อ) ที่ใช้ข้อความไทยเป็นคีย์
 * ข้อความที่ยังไม่มีคำแปลจึงออกมาเป็นไทยเหมือนเดิม และลูกค้าภาษาไทยไม่เห็นอะไรเปลี่ยน
 * (ภาษาจีนที่ยังไม่มีคำแปล ได้อังกฤษก่อน — fallback_locale = en)
 *
 * ภาษามาจาก header `X-App-Language` ที่แอปส่งเท่านั้น ไม่อ่าน `Accept-Language`
 * เพราะเว็บเรียก API ชุดเดียวกัน และเบราว์เซอร์ของคนไทยจำนวนมากตั้งเป็น
 * อังกฤษ ถ้าอ่านตัวนั้น ลูกค้าเว็บจะได้ error และ push เป็นภาษาอังกฤษโดยไม่ได้เลือก
 */
class AppLocale
{
    public const THAI = 'th';

    public const ENGLISH = 'en';

    public const CHINESE = 'zh';

    public const SUPPORTED = [self::THAI, self::ENGLISH, self::CHINESE];

    public const HEADER = 'X-App-Language';

    /** ภาษาที่แอปขอมากับ request นี้ หรือ null เมื่อไม่ได้ส่งมา/ส่งค่าที่ไม่รู้จัก */
    public static function fromRequest(Request $request): ?string
    {
        return self::normalise($request->header(self::HEADER));
    }

    /** ภาษาสำหรับส่งข้อความหาผู้ใช้คนนี้นอก request (push, LINE, job) */
    public static function forUser(?User $user): string
    {
        return self::normalise($user?->locale) ?? self::THAI;
    }

    public static function normalise(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        // "en", "en-US", "en_GB" → en · "zh", "zh-CN", "zh_Hans" → zh
        $code = strtolower(substr(trim($value), 0, 2));

        return in_array($code, self::SUPPORTED, true) ? $code : null;
    }

    public static function isEnglish(): bool
    {
        return app()->getLocale() === self::ENGLISH;
    }

    public static function isChinese(): bool
    {
        return app()->getLocale() === self::CHINESE;
    }

    /**
     * ไม่ใช่ภาษาไทย (อังกฤษ/จีน) — ปี ค.ศ., ไม่มี "น." ต่อท้ายเวลา, ใช้ชื่อภาษาอังกฤษ
     * ของสิ่งที่ไม่มีชื่อจีน (วันหยุด ชื่อบริษัท)
     */
    public static function isForeign(): bool
    {
        return app()->getLocale() !== self::THAI;
    }

    /** ค่า <html lang> ของหน้าที่เซิร์ฟเวอร์สร้าง (จีนตัวย่อ = zh-Hans) */
    public static function htmlLang(): string
    {
        return match (app()->getLocale()) {
            self::ENGLISH => 'en',
            self::CHINESE => 'zh-Hans',
            default => 'th',
        };
    }

    /** locale ของ Carbon สำหรับชื่อวัน/เดือน (isoFormat) */
    public static function carbonLocale(): string
    {
        return match (app()->getLocale()) {
            self::ENGLISH => 'en',
            self::CHINESE => 'zh_CN',
            default => 'th',
        };
    }

    /**
     * ข้อความที่มีรูปเอกพจน์/พหูพจน์ในภาษาอังกฤษ ("{1} :count meal|[2,*] :count meals")
     *
     * ห้ามเรียก trans_choice() ตรง ๆ กับคีย์ไทย — ภาษาไทยไม่มีคีย์นั้นใน lang/ จึง
     * ถูกโยนไปใช้ fallback_locale (en) หน้าไทยได้ข้อความอังกฤษ
     *
     * @param  array<string, string|int|float>  $replace
     */
    public static function choice(string $thai, int|float $count, array $replace = []): string
    {
        $replace = ['count' => $count] + $replace;

        // ภาษาจีนไม่มีรูปพหูพจน์ แต่คำแปลอาจเขียนแบบ "{1} …|[2,*] …" ไว้ (หรือตกไปใช้
        // คำแปลอังกฤษที่มีรูปพหูพจน์) — trans_choice เลือกให้ถูกทั้งสองกรณี
        return self::isForeign() ? trans_choice($thai, $count, $replace) : __($thai, $replace);
    }

    /**
     * วันที่สั้นตามภาษาของ request: "25 ก.ค. 2569", "25 Jul 2026" หรือ "2026年7月25日"
     */
    public static function shortDate(\DateTimeInterface $date): string
    {
        return match (app()->getLocale()) {
            self::ENGLISH => Carbon::instance($date)->format('j M Y'),
            self::CHINESE => Carbon::instance($date)->format('Y年n月j日'),
            default => ThaiDate::short($date),
        };
    }

    /** วันที่เต็มตามภาษา: "25 กรกฎาคม 2569", "25 July 2026" หรือ "2026年7月25日" */
    public static function fullDate(?\DateTimeInterface $date): string
    {
        if ($date === null) {
            return '-';
        }

        return match (app()->getLocale()) {
            self::ENGLISH => Carbon::instance($date)->format('j F Y'),
            self::CHINESE => Carbon::instance($date)->format('Y年n月j日'),
            default => ThaiDate::full(Carbon::instance($date)),
        };
    }

    /** วันที่+เวลาแบบสั้น (ยังไม่รวม " น."): "25 ก.ค. 2569 14:30", "25 Jul 2026 14:30", "2026年7月25日 14:30" */
    public static function shortDateTime(?\DateTimeInterface $date): string
    {
        if ($date === null) {
            return '-';
        }

        return match (app()->getLocale()) {
            self::ENGLISH => Carbon::instance($date)->format('j M Y H:i'),
            self::CHINESE => Carbon::instance($date)->format('Y年n月j日 H:i'),
            default => ThaiDate::shortTime(Carbon::instance($date)),
        };
    }

    /** ช่วงวันที่: "12 – 14 กรกฎาคม 2569", "12 – 14 July 2026" หรือ "2026年7月12日 – 14日" */
    public static function dateRange(?\DateTimeInterface $from, ?\DateTimeInterface $to): string
    {
        if (! self::isForeign()) {
            return ThaiDate::range($from ? Carbon::instance($from) : null, $to ? Carbon::instance($to) : null);
        }

        if (self::isChinese()) {
            return self::chineseRange($from, $to);
        }

        if ($from === null) {
            return self::fullDate($to);
        }

        $from = Carbon::instance($from);
        if ($to === null || $from->isSameDay($to)) {
            return self::fullDate($from);
        }

        $to = Carbon::instance($to);
        if ($from->year !== $to->year) {
            return self::fullDate($from).' – '.self::fullDate($to);
        }

        $head = $from->month === $to->month ? $from->format('j') : $from->format('j F');

        return $head.' – '.self::fullDate($to);
    }

    /** "2026年7月12日 – 14日" · "2026年7月30日 – 8月2日" · "2026年12月30日 – 2027年1月2日" */
    private static function chineseRange(?\DateTimeInterface $from, ?\DateTimeInterface $to): string
    {
        if ($from === null) {
            return self::fullDate($to);
        }

        $from = Carbon::instance($from);
        if ($to === null || $from->isSameDay($to)) {
            return self::fullDate($from);
        }

        $to = Carbon::instance($to);
        $tail = match (true) {
            $from->year !== $to->year => $to->format('Y年n月j日'),
            $from->month !== $to->month => $to->format('n月j日'),
            default => $to->format('j日'),
        };

        return $from->format('Y年n月j日').' – '.$tail;
    }

    /**
     * ทำงาน $callback ด้วยภาษาของผู้ใช้ แล้วคืนภาษาเดิม — ใช้ตอนประกอบ push
     * หรือข้อความที่จะส่งหาคนอื่นจากใน request ของอีกคน
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withUser(?User $user, callable $callback): mixed
    {
        $previous = App::getLocale();
        App::setLocale(self::forUser($user));

        try {
            return $callback();
        } finally {
            App::setLocale($previous);
        }
    }
}
