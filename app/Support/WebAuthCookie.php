<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * token ของเว็บอยู่ใน cookie แบบ HttpOnly แทน localStorage
 *
 * เดิม SPA เก็บ Sanctum token ไว้ใน localStorage — สคริปต์แปลกปลอมตัวเดียวที่หลุดเข้าหน้าเว็บ
 * (XSS) อ่าน token ไปใช้ต่อจากที่ไหนก็ได้จนกว่าจะหมดอายุ ตอนนี้ token อยู่ใน cookie ที่
 * JavaScript อ่านไม่ได้ เซิร์ฟเวอร์อ่านเองแล้วแปลงเป็น Bearer ก่อนถึง Sanctum
 * (UseWebAuthCookie) — ส่วนอื่นของระบบ (ClientChannel ชื่อ token อายุ token เว็บ ออกจากระบบ)
 * ยังเห็น token แบบเดิมทุกอย่าง แอปและ LIFF ยังส่ง Bearer เองเหมือนเดิม
 *
 * กัน CSRF: cookie ถูกใช้เฉพาะ request ที่มี header `X-Client: web` ซึ่งเว็บอื่นใส่มาไม่ได้
 * ถ้าไม่ผ่าน CORS preflight (และ CORS ของเราไม่อนุญาต credentials ข้ามโดเมน) บวก SameSite=Lax
 *
 * เว็บขอโหมดนี้เองด้วย header `X-Auth-Mode: cookie` (ส่งเฉพาะตอน API อยู่โดเมนเดียวกับหน้าเว็บ
 * — lib/apiBase.js) ไม่ส่งมา = ได้ token ใน JSON แบบเดิม หน้าเว็บรุ่นเก่าที่ยังเปิดค้างอยู่ตอน
 * deploy จึงไม่หลุด
 */
class WebAuthCookie
{
    public const NAME = 'llk_web_auth';

    /** อายุ cookie — นานกว่า token เว็บทุกใบ (Chrome รับได้ไม่เกิน 400 วัน)
     *  ตัวตัดสินจริงคือ expires_at ของ token ที่เลื่อนออกไปเรื่อย ๆ เมื่อใช้งาน */
    public const LIFETIME_DAYS = 400;

    /** โค้ดใช้ครั้งเดียวที่หน้า /auth/social/callback ได้แทน token ใน URL */
    private const CODE_TTL_SECONDS = 120;

    private const CODE_PREFIX = 'web_auth_code:';

    /** หน้าเว็บนี้ขอให้เก็บ token ใน cookie */
    public static function wanted(Request $request): bool
    {
        return ClientChannel::fromHeaders($request) === ClientChannel::WEB
            && strtolower((string) $request->header('X-Auth-Mode')) === 'cookie';
    }

    /**
     * request นี้ใช้ cookie ยืนยันตัวได้
     *  - `X-Client: web` = มาจาก SPA ของเราเท่านั้น (ดู CSRF ด้านบน)
     *  - `X-Signed-In: 1` = หน้าเว็บยังถือว่าล็อกอินอยู่ — กดออกจากระบบตอนเน็ตหลุด (เซิร์ฟเวอร์
     *    ไม่ได้ลบ cookie) หน้าเว็บก็หยุดส่ง header นี้ cookie ที่ค้างอยู่จึงไม่ยืนยันตัวให้อีก
     *    (คอมพิวเตอร์ที่ใช้ร่วมกัน: ออกจากระบบแล้วต้องออกจริง)
     */
    public static function trusted(Request $request): bool
    {
        return strtolower((string) $request->header('X-Client')) === ClientChannel::WEB
            && $request->header('X-Signed-In') === '1';
    }

    public static function make(Request $request, string $token): Cookie
    {
        return Cookie::create(
            self::NAME,
            $token,
            now()->addDays(self::LIFETIME_DAYS),
            '/',
            null,
            self::secure($request),
            true,
            false,
            Cookie::SAMESITE_LAX,
        );
    }

    public static function forget(Request $request): Cookie
    {
        return Cookie::create(self::NAME, null, 1, '/', null, self::secure($request), true, false, Cookie::SAMESITE_LAX);
    }

    /**
     * ค่าของช่อง token ใน JSON ที่ส่งกลับ: หน้าเว็บที่ขอโหมด cookie ได้ null (token อยู่ใน
     * cookie แล้ว) ที่เหลือได้ token เหมือนเดิม
     */
    public static function tokenForBody(Request $request, string $token): ?string
    {
        return self::wanted($request) ? null : $token;
    }

    /** แนบ cookie ให้ response เมื่อหน้าเว็บขอโหมด cookie */
    public static function attach(Request $request, $response, string $token)
    {
        if (self::wanted($request)) {
            $response->headers->setCookie(self::make($request, $token));
        }

        return $response;
    }

    /** token จากเข้าสู่ระบบด้วย LINE/Google/Apple — ฝากไว้ในแคชแล้วส่งแค่โค้ดไปกับ URL */
    public static function stash(string $token): string
    {
        $code = Str::random(48);
        Cache::put(self::CODE_PREFIX.hash('sha256', $code), Crypt::encryptString($token), self::CODE_TTL_SECONDS);

        return $code;
    }

    /** แลกโค้ดเป็น token — ใช้ได้ครั้งเดียว */
    public static function redeem(string $code): ?string
    {
        if ($code === '') {
            return null;
        }

        $sealed = Cache::pull(self::CODE_PREFIX.hash('sha256', $code));
        if (! is_string($sealed)) {
            return null;
        }

        try {
            return Crypt::decryptString($sealed);
        } catch (\Throwable) {
            return null;
        }
    }

    /** token ใน cookie ยังใช้ได้ไหม (ใช้ตัดสินว่าควรลบ cookie ทิ้งเมื่อได้ 401) */
    public static function tokenIsAlive(string $token): bool
    {
        $model = PersonalAccessToken::findToken($token);

        return $model !== null && (! $model->expires_at || $model->expires_at->isFuture());
    }

    private static function secure(Request $request): bool
    {
        return $request->isSecure() || app()->isProduction();
    }
}
