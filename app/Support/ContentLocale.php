<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * ภาษาที่เนื้อหาจากแอดมิน (ชื่อทริป FAQ จุดรับ …) ควรออกไปใน request นี้
 *
 * null = ส่งข้อความไทยตามที่บันทึกไว้ (ไม่แตะฐานข้อมูลคำแปลเลย หน้าไทยจึงไม่ช้าลง)
 *
 * หน้าแอดมิน/สตาฟ/คนขับได้ไทยเสมอแม้เบราว์เซอร์จะจำภาษาอังกฤษไว้ — หน้าพวกนั้น
 * อ่านค่ากลับไปเติมฟอร์มแก้ไข ถ้าส่งคำแปลไป กดบันทึกทีเดียวต้นฉบับไทยจะถูก
 * เขียนทับด้วยภาษาอังกฤษ
 */
class ContentLocale
{
    /** ภาษาที่ระบบแปลเนื้อหาให้ — คีย์ตรงกับ ContentTranslationService::LANGUAGES */
    public const LOCALES = ['en', 'zh'];

    /**
     * ช่องที่ยังไม่มีคำแปลในภาษานั้น ใช้ภาษาถัดไปก่อนตกเป็นไทย — คนจีนอ่านอังกฤษ
     * ได้ง่ายกว่าไทย (รอบที่เพิ่งเพิ่มภาษาจีน ช่องที่ยังแปลไม่เสร็จจึงเป็นอังกฤษ)
     */
    public const FALLBACKS = ['zh' => ['en']];

    /**
     * header ที่ขอเนื้อหาเป็นภาษาอื่นจากภาษาของ request — หน้าเว็บ /zh ส่ง zh มา
     * พร้อม X-App-Language: en: เนื้อหา (ทริป FAQ จุดรับ) เป็นจีน ส่วนข้อความจาก
     * เซิร์ฟเวอร์ (error อีเมล push) และ users.locale ยังเป็นอังกฤษ เพราะสองอย่างนั้น
     * ยังไม่มีภาษาจีน
     */
    public const HEADER = 'X-Content-Language';

    /** key ใน container ของภาษาเนื้อหาที่ขอมา (ตั้งโดย use()) — หมดไปพร้อม request/แอปของเทสต์ */
    private const OVERRIDE_KEY = 'content_locale.override';

    /** path ของ API ที่ใช้แก้ข้อมูล — ต้องเห็นต้นฉบับไทยเสมอ */
    private const EDITING_PATHS = ['api/v1/admin', 'api/v1/admin/*', 'api/v1/staff/*', 'api/v1/driver/*'];

    private static bool $disabled = false;

    public static function current(): ?string
    {
        if (self::$disabled) {
            return null;
        }

        $override = app()->bound(self::OVERRIDE_KEY) ? app(self::OVERRIDE_KEY) : null;
        $locale = $override ?? app()->getLocale();
        if (! in_array($locale, self::LOCALES, true)) {
            return null;
        }

        if (app()->bound('request') && request()->is(...self::EDITING_PATHS)) {
            return null;
        }

        return $locale;
    }

    public static function active(): bool
    {
        return self::current() !== null;
    }

    /**
     * ขอเนื้อหาภาษานี้ใน request นี้ (null = ตามภาษาของ request) — ภาษาที่ระบบไม่ได้
     * แปลให้ถือว่าไม่ได้ขอ
     */
    public static function use(?string $locale): void
    {
        app()->instance(self::OVERRIDE_KEY, in_array($locale, self::LOCALES, true) ? $locale : null);
    }

    /** อ่าน X-Content-Language ("zh", "zh-CN", "zh_Hans" → zh) */
    public static function useFromRequest(Request $request): void
    {
        $value = $request->header(self::HEADER);
        self::use(is_string($value) && $value !== '' ? strtolower(substr(trim($value), 0, 2)) : null);
    }

    /**
     * ภาษาที่ต้องหาคำแปลตามลำดับ — ภาษานั้นเอง แล้วภาษาสำรอง
     *
     * @return list<string>
     */
    public static function chain(string $locale): array
    {
        return [$locale, ...(self::FALLBACKS[$locale] ?? [])];
    }

    /**
     * ส่วนของ cache key ที่แยกตามภาษา (ภาษาของ request + ภาษาเนื้อหา) — ไทย/อังกฤษ
     * ได้ key เดิม ("th", "en") ต่อท้ายเฉพาะเมื่อเนื้อหาคนละภาษา ("en-zh" หน้าเว็บ /zh)
     */
    public static function cacheKey(): string
    {
        $request = app()->getLocale();
        $content = self::current() ?? 'th';

        return $content === $request ? $request : $request.'-'.$content;
    }

    /**
     * ทำงานโดยไม่แปลเนื้อหา — สำหรับโค้ดที่อ่านค่าไปเขียนกลับ หรือเทียบกับค่าที่เก็บ
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function original(callable $callback): mixed
    {
        $previous = self::$disabled;
        self::$disabled = true;

        try {
            return $callback();
        } finally {
            self::$disabled = $previous;
        }
    }
}
