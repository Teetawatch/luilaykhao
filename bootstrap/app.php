<?php

use App\Http\Middleware\SetAppLocale;
use App\Http\Middleware\SetPublicPageLocale;
use App\Http\Middleware\TrackApiClient;
use App\Http\Middleware\UseWebAuthCookie;
use App\Support\AppLocale;
use App\Support\WebAuthCookie;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Sentry\Laravel\Integration;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // ภาษาของข้อความที่ API สร้าง — ตาม X-App-Language ที่แอปส่ง (AppLocale)
        $middleware->api(append: [SetAppLocale::class, TrackApiClient::class]);

        // เว็บเก็บ token ไว้ใน cookie HttpOnly — แปลงเป็น Bearer ก่อนถึง auth:sanctum
        // (ต้องอยู่ต้นกลุ่ม ก่อน middleware ใดที่อ่าน $request->user())
        $middleware->api(prepend: [UseWebAuthCookie::class]);
        // token อยู่ใน cookie ตรง ๆ (กลุ่ม api ไม่ได้เข้ารหัส cookie) — กลุ่ม web ไม่ต้องพยายามถอดรหัส
        $middleware->encryptCookies(except: [WebAuthCookie::NAME]);

        // อยู่หลัง CDN/load balancer เมื่อไหร่ ต้องบอก IP ของพร็อกซีไว้ใน TRUSTED_PROXIES
        // (คั่นด้วย ,) ไม่อย่างนั้น request()->ip() จะเป็น IP ของพร็อกซี และ rate limit
        // ที่นับตาม IP จะรวมลูกค้าทุกคนเป็นถังเดียว — ตอนนี้ nginx คุยกับ PHP-FPM ตรง
        // จึงปล่อยว่างได้
        $proxies = array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '')))));
        if ($proxies !== []) {
            $middleware->trustProxies(at: $proxies === ['*'] ? '*' : $proxies);
        }

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            // ภาษาของหน้าลิงก์ Blade ที่ส่งให้ลูกค้า (/t/ /p/ /f/ /r/ /claim/ /pay/)
            'page.locale' => SetPublicPageLocale::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Report unhandled exceptions to Sentry (no-op when SENTRY_LARAVEL_DSN is unset).
        Integration::handles($exceptions);

        // ข้อความ validation ของ FormRequest เขียนเป็นไทย — แอปภาษาอังกฤษได้คำแปล
        // จาก lang/en.json (ไม่มีคำแปล = ไทยเหมือนเดิม) ภาษาไทยปล่อยให้ Laravel
        // render ตามเดิมทุกตัวอักษร
        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->expectsJson() || app()->getLocale() === AppLocale::THAI) {
                return null;
            }

            $errors = array_map(
                fn (array $messages) => array_map(fn ($message) => __($message), $messages),
                $e->errors()
            );

            return response()->json([
                'message' => collect($errors)->flatten()->first() ?? __('The given data was invalid.'),
                'errors' => $errors,
            ], $e->status);
        });
    })
    ->booted(function (): void {
        // Auth endpoints — ป้องกัน brute-force
        // นับตาม IP + บัญชีที่พยายามเข้า: คนที่ใช้เน็ตเดียวกัน (ออฟฟิศ, เน็ตมือถือที่แชร์
        // IP) ไม่ล็อกกันเอง แต่การเดารหัสของบัญชีเดียวยังโดนที่ 10 ครั้ง/นาที และเพดาน
        // ต่อ IP กันการไล่ลองหลายบัญชีจากที่เดียว
        RateLimiter::for('auth', function (Request $request) {
            $ip = (string) $request->ip();
            $account = mb_strtolower(trim((string) ($request->input('email') ?? $request->input('login') ?? $request->input('phone') ?? '')));

            return [
                Limit::perMinute(10)->by('auth:'.$ip.'|'.$account),
                Limit::perMinute(60)->by('auth-ip:'.$ip),
            ];
        });

        // Payment charge — ป้องกัน duplicate submission
        RateLimiter::for('payment', function (Request $request) {
            $key = ($request->user()?->id ?? $request->ip());

            return Limit::perMinute(5)->by($key);
        });

        // ออก QR / หน้าชำระเงินของ Beam — แยกจาก 'payment' (5/นาที) เพราะแค่ออกใบแจ้ง
        // ยอด ไม่มีเงินไหลไหน แต่แอปออกใบใหม่ทุกครั้งที่ลูกค้าสลับเต็ม/มัดจำ/ผ่อน/จำนวน
        // งวด สลับสามสี่ทีแล้วกดจ่ายด้วยบัตรเลยโดน "Too Many Attempts" ที่นี่กันแค่
        // การยิงถล่ม Beam
        RateLimiter::for('beam-charge', function (Request $request) {
            $key = ($request->user()?->id ?? $request->ip());

            return Limit::perMinute(30)->by($key);
        });

        // Seat lock — ป้องกัน lock spam
        RateLimiter::for('seat-lock', function (Request $request) {
            $key = ($request->user()?->id ?? $request->ip());

            return Limit::perMinute(20)->by($key);
        });

        // Promotion validate — ป้องกัน code guessing
        RateLimiter::for('promotion', function (Request $request) {
            $key = ($request->user()?->id ?? $request->ip());

            return Limit::perMinute(10)->by($key);
        });

        // Contact form — ป้องกัน spam
        // ทางที่ถาม Google Maps (คิดเงินต่อครั้ง) — แอปรุ่นเก่าถามเส้นทางทุก ~25 วิ
        // (≈3 ครั้ง/นาที) จึงเผื่อไว้ 12 ต่อคน ส่วนเพดานรวมของทั้งระบบอยู่ที่ MapsUsageMeter
        RateLimiter::for('maps', function (Request $request) {
            return Limit::perMinute(12)->by($request->user()?->id ?? $request->ip());
        });

        // พิกัดรถจากแอปคนขับ — ส่งทุก 5 วิ (12/นาที) เผื่อสองเครื่องของบัญชีเดียวกัน
        RateLimiter::for('vehicle-gps', function (Request $request) {
            return Limit::perMinute(60)->by('vehicle-gps:'.($request->user()?->id ?: $request->ip()));
        });

        // ตำแหน่งสดของเคส SOS — แอปส่งไม่ถี่กว่า ~30 วิ เผื่อไว้สำหรับคิวที่ค้าง
        // แล้วไหลออกพร้อมกันตอนสัญญาณกลับ แต่ไม่ปล่อยให้เครื่องที่วนลูปยิงรัว
        RateLimiter::for('sos-location', function (Request $request) {
            return Limit::perMinute(12)->by($request->user()?->id ?: $request->ip());
        });

        // ค้นสถานที่ผ่าน Nominatim — คำค้นที่ไม่ซ้ำแคชออกไปหา OSM จริง กันพิมพ์รัว
        RateLimiter::for('place-search', function (Request $request) {
            return Limit::perMinute(20)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('contact', function (Request $request) {
            return Limit::perMinute(3)->by($request->ip());
        });

        // Resend verification — ทุกครั้งคืออีเมลจริงที่ส่งออกไป กันกดรัวจนกล่อง
        // จดหมายของลูกค้าเต็ม (คิดตามผู้ใช้ ไม่ใช่ IP เพราะออฟฟิศใช้ IP ร่วมกัน)
        RateLimiter::for('email-verify', function (Request $request) {
            return Limit::perMinute(3)->by($request->user()?->id ?? $request->ip());
        });

        // Chat — ป้องกันสแปมข้อความ
        // ส่งใบยืนยันที่พักเข้าอีเมลซ้ำ — แยกตัวนับจาก throttle:x,y (ตัวนั้นนับรวมทุก route ของผู้ใช้)
        RateLimiter::for('stay-email', function (Request $request) {
            return Limit::perMinutes(10, 3)->by('stay-email:'.($request->user()?->id ?? $request->ip()));
        });

        // หัวใจที่พัก — กดสลับรัว ๆ ไม่ควรไปกินโควตาการจองของผู้ใช้คนเดียวกัน
        RateLimiter::for('stay-save', function (Request $request) {
            return Limit::perMinute(60)->by('stay-save:'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('chat', function (Request $request) {
            $key = ($request->user()?->id ?? $request->ip());

            return Limit::perMinute(30)->by($key);
        });

        // AI ผู้ช่วยวางทริป — ทุกคำถามเสียเงินค่า API จริง จึงคุมให้แน่นกว่าปกติ
        RateLimiter::for('concierge', function (Request $request) {
            $key = ($request->user()?->id ?? $request->ip());

            return Limit::perMinute(6)->by($key);
        });

        // น้องนำทาง (ผู้ช่วย AI ปุ่มลอย) — ไม่ต้องล็อกอินก็ถามได้ ทุกคำถามเสียค่า API จริง
        // จึงคุมทั้งต่อนาที (กดรัว) และต่อวัน (สคริปต์ไล่ถามจนงบเดือนหมด)
        RateLimiter::for('buddy', function (Request $request) {
            $user = $request->user('sanctum');
            $key = 'buddy:'.($user?->id ?? $request->ip());
            $message = fn (string $text) => fn () => response()->json(['success' => false, 'message' => __($text)], 429);

            return [
                Limit::perMinute((int) config('travel_buddy.per_minute', 8))->by($key.':m')
                    ->response($message('ขออภัยครับ น้องนำทางตอบไม่ทัน กรุณารอสักครู่แล้วถามใหม่อีกครั้งนะครับ')),
                Limit::perDay((int) config($user ? 'travel_buddy.per_day_member' : 'travel_buddy.per_day_guest', 40))->by($key.':d')
                    ->response($message('ขออภัยครับ วันนี้คุยกับน้องนำทางครบโควตาแล้ว พรุ่งนี้กลับมาคุยกันใหม่ได้นะครับ หรือคุยกับทีมงานได้เลยครับ')),
            ];
        });

        // แปลข้อความแชท — ทุกครั้งที่ยังไม่มีในแคชคือค่า API จริง กดอ่านทีละข้อความ
        // ไล่ห้องได้สบาย ๆ แต่กันสคริปต์/กดรัวไม่ให้ไล่แปลทั้งห้องทุกภาษา
        // ปุ่มแปลรีวิวบนหน้าอังกฤษ (ไม่ต้องล็อกอิน) — รีวิวที่เคยแปลแล้วไม่เสียค่า
        // แต่กันสคริปต์ไล่กดทุกรีวิว
        RateLimiter::for('content-translate', function (Request $request) {
            $key = 'content-translate:'.($request->user('sanctum')?->id ?? $request->ip());

            return [
                Limit::perMinute(30)->by($key.':m'),
                Limit::perDay(300)->by($key.':d'),
            ];
        });

        RateLimiter::for('chat-translate', function (Request $request) {
            $key = 'chat-translate:'.($request->user()?->id ?? $request->ip());

            return [
                Limit::perMinute(20)->by($key.':m'),
                Limit::perDay(300)->by($key.':d'),
            ];
        });

        // ขอคำแปลอัตโนมัติของข้อความที่กำลังแสดง (ทีละ ≤50, แปลจริงทีละ ≤30) —
        // แอปเรียกตอนเปิดห้อง/เลื่อนขึ้น/ข้อความใหม่ที่ยังไม่มีคำแปล ค่า API ยังติด
        // โควตาห้องต่อวันอีกชั้น
        RateLimiter::for('chat-translate-batch', function (Request $request) {
            $key = 'chat-translate-batch:'.($request->user()?->id ?? $request->ip());

            return [
                Limit::perMinute(20)->by($key.':m'),
                Limit::perDay(600)->by($key.':d'),
            ];
        });

        // General API — fallback สำหรับ public endpoints
        RateLimiter::for('api', function (Request $request) {
            return $request->user()
                ? Limit::perMinute(120)->by($request->user()->id)
                : Limit::perMinute(60)->by($request->ip());
        });
    })
    ->create();
