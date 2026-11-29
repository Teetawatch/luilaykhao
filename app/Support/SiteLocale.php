<?php

namespace App\Support;

/**
 * ภาษาของหน้าเว็บ (Vue SPA) ที่ server เสิร์ฟ — ไทย, อังกฤษใต้ /en/…, จีนตัวย่อใต้ /zh/…
 *
 * เว็บแยกภาษาด้วย URL: หน้าไทยใช้ URL เดิมทั้งหมด หน้าอังกฤษอยู่ใต้ /en และหน้าจีน
 * อยู่ใต้ /zh (ฝั่ง JS ดู resources/js/i18n/index.js) ที่นี่ทำส่วนที่ JS ทำแทนไม่ได้
 * คือ <html lang>, canonical, hreflang และหัวเรื่อง/คำโปรยที่บ็อตแชร์ลิงก์อ่าน
 * ก่อน JavaScript จะรัน
 *
 * คำแปลอ่านจาก resources/js/i18n/{en,zh}.json ไฟล์เดียวกับหน้าเว็บ — ข้อความ SEO ใน
 * config/seo.php ตรงกับ router ของ SPA ทุกตัวอักษรอยู่แล้ว (SeoPageMetaSyncTest)
 * จึงไม่ต้องดูแลคำแปลสองชุด ส่วนข้อความที่ API ตอบ (error, push) ยังใช้
 * lang/en.json ผ่าน __() เหมือนเดิม
 *
 * หน้าจีน: ข้อความของหน้าเว็บเป็นจีน เนื้อหาที่แอดมินกรอก (ชื่อทริป FAQ …) เป็นจีน
 * ผ่าน ContentLocale (ช่องที่ยังแปลไม่เสร็จเป็นอังกฤษ) ส่วนวันที่และข้อความจาก
 * เซิร์ฟเวอร์ยังไม่มีฉบับจีน จึงให้ภาษาของ request (app locale) เป็น en ระหว่างเสิร์ฟ
 * หน้า /zh — ฝั่ง SPA ส่ง X-App-Language: en + X-Content-Language: zh ให้ API แบบเดียวกัน
 */
class SiteLocale
{
    public const THAI = 'th';

    public const ENGLISH = 'en';

    public const CHINESE = 'zh';

    /** ภาษาที่มีหน้าแยกใต้ /{locale} (ไทยไม่มี prefix) */
    public const PREFIXED = [self::ENGLISH, self::CHINESE];

    /** ค่า hreflang ของแต่ละภาษา (จีนตัวย่อ = zh-Hans) */
    public const HREFLANG = [
        self::THAI => 'th',
        self::ENGLISH => 'en',
        self::CHINESE => 'zh-Hans',
    ];

    /** og:locale ของแต่ละภาษา */
    public const OG_LOCALE = [
        self::THAI => 'th_TH',
        self::ENGLISH => 'en_US',
        self::CHINESE => 'zh_CN',
    ];

    private const PREFIX = '#^/?(en|zh)(?=/|$)#';

    /** @var array<string, array<string, string>> */
    private static array $messages = [];

    /**
     * key ใน container ที่จำว่าหน้านี้เป็นหน้าจีน (ตั้งโดย serve()) — เก็บใน container
     * ไม่ใช่ static เพื่อให้หมดไปพร้อม request/แอปของเทสต์ ไม่ค้างไปหน้าถัดไป
     */
    private const PAGE_KEY = 'site_locale.page';

    /** ภาษาจาก path ที่ขอ: "en", "en/trips/x" → en, "zh/…" → zh, อย่างอื่น → th */
    public static function fromPath(string $path): string
    {
        return preg_match(self::PREFIX, $path, $match) ? $match[1] : self::THAI;
    }

    /** path ไม่มี /en หรือ /zh นำหน้า เริ่มด้วย "/" เสมอ: "en/trips/x" → "/trips/x" */
    public static function strip(string $path): string
    {
        $path = '/'.ltrim($path, '/');
        $stripped = preg_replace('#^/(en|zh)(?=/|$)#', '', $path);

        return $stripped === '' ? '/' : $stripped;
    }

    /**
     * ตั้งภาษาของหน้าที่กำลังเสิร์ฟ — หน้าจีนใช้ภาษาของ request เป็นอังกฤษ
     * (เนื้อหา วันที่ ข้อความจากเซิร์ฟเวอร์) ส่วนข้อความหน้าเว็บเป็นจีน
     */
    public static function serve(string $locale): void
    {
        app()->instance(self::PAGE_KEY, $locale === self::CHINESE ? self::CHINESE : null);
        app()->setLocale($locale === self::CHINESE ? self::ENGLISH : $locale);
        // เนื้อหาจากแอดมิน (ชื่อทริป FAQ) ของหน้าจีนเป็นจีน ช่องที่ยังไม่แปลเป็นอังกฤษ
        ContentLocale::use($locale === self::CHINESE ? self::CHINESE : null);
    }

    /** URL เต็มของ path (ไม่มี prefix ภาษา) ในภาษาที่ระบุ */
    public static function url(string $path, ?string $locale = null): string
    {
        $path = self::strip($path);
        $locale ??= self::current();

        if (! in_array($locale, self::PREFIXED, true)) {
            return url($path);
        }

        return url($path === '/' ? '/'.$locale : '/'.$locale.$path);
    }

    /** @return array<string, string> hreflang => URL */
    public static function alternates(string $path): array
    {
        $links = [];
        foreach (self::HREFLANG as $locale => $hreflang) {
            $links[$hreflang] = self::url($path, $locale);
        }

        return $links + ['x-default' => self::url($path, self::THAI)];
    }

    public static function current(): string
    {
        if (app()->getLocale() !== self::ENGLISH) {
            return self::THAI;
        }

        $page = app()->bound(self::PAGE_KEY) ? app(self::PAGE_KEY) : null;

        return $page === self::CHINESE ? self::CHINESE : self::ENGLISH;
    }

    public static function isEnglish(): bool
    {
        return self::current() === self::ENGLISH;
    }

    public static function isChinese(): bool
    {
        return self::current() === self::CHINESE;
    }

    /** หน้าไม่ใช่ภาษาไทย (อังกฤษหรือจีน) — เนื้อหาจากฐานข้อมูลเป็นฉบับอังกฤษ */
    public static function isForeign(): bool
    {
        return self::current() !== self::THAI;
    }

    /** og:locale ของหน้านี้ */
    public static function ogLocale(): string
    {
        return self::OG_LOCALE[self::current()];
    }

    /** og:locale:alternate — ภาษาอื่นทั้งหมด */
    public static function ogAlternates(): array
    {
        return array_values(array_diff_key(self::OG_LOCALE, [self::current() => true]));
    }

    /** ค่า <html lang> */
    public static function htmlLang(): string
    {
        return self::HREFLANG[self::current()];
    }

    /**
     * ข้อความไทยในภาษาของหน้า — ไม่มีคำแปล (หรือหน้าไทย) = ข้อความเดิม
     * หน้าจีนที่ข้อความนั้นยังไม่มีคำแปลจีน ใช้คำแปลอังกฤษก่อนตกไปเป็นไทย
     * รองรับ {ชื่อ} แบบเดียวกับ $t() ฝั่ง JS
     *
     * @param  array<string, string|int|float>  $params
     */
    public static function text(string $thai, array $params = []): string
    {
        $text = $thai;
        $locale = self::current();
        $chain = match ($locale) {
            self::CHINESE => [self::CHINESE, self::ENGLISH],
            self::ENGLISH => [self::ENGLISH],
            default => [],
        };

        foreach ($chain as $lang) {
            $translated = self::messages($lang)[$thai] ?? null;
            if (is_string($translated) && $translated !== '') {
                // หน้าเซิร์ฟเวอร์ไม่มีตัวเลขให้เลือกรูปพหูพจน์ — ใช้รูปสุดท้าย (พหูพจน์)
                $forms = explode(' || ', $translated);
                $text = end($forms);
                break;
            }
        }

        foreach ($params as $name => $value) {
            $text = str_replace('{'.$name.'}', (string) $value, $text);
        }

        return $text;
    }

    /** @return array<string, string> */
    private static function messages(string $locale): array
    {
        if (! isset(self::$messages[$locale])) {
            $raw = @file_get_contents(base_path("resources/js/i18n/{$locale}.json"));
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            self::$messages[$locale] = is_array($decoded) ? $decoded : [];
        }

        return self::$messages[$locale];
    }
}
