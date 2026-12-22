<?php

namespace App\Http\Middleware;

use App\Support\WebAuthCookie;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * เว็บเก็บ token ไว้ใน cookie HttpOnly (WebAuthCookie) — แปลงเป็น `Authorization: Bearer`
 * ก่อนถึง auth:sanctum ส่วนที่เหลือของระบบจึงไม่ต้องรู้ว่า token มาจากไหน
 *
 *  - ใช้ cookie เฉพาะ request ที่มี `X-Client: web` (กัน CSRF — ดู WebAuthCookie)
 *  - มี Bearer ที่หน้าตาเป็น token จริงอยู่แล้ว (แอป, LIFF, หน้าเว็บที่ยังไม่ได้ย้าย) = ใช้ตัวนั้น
 *    ส่วน "Bearer undefined"/"Bearer null" จากหน้าเว็บรุ่นเก่าไม่นับ
 *  - ได้ 401 และ token ใน cookie ตาย/ถูกลบไปแล้วจริง = ลบ cookie ทิ้ง
 *    (401 จาก "รหัสผ่านผิด" ระหว่างที่ cookie ยังดีอยู่ไม่ลบ)
 */
class UseWebAuthCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookies->get(WebAuthCookie::NAME);
        $fromCookie = is_string($token)
            && $token !== ''
            && WebAuthCookie::trusted($request)
            && ! $this->hasRealBearer($request);

        if ($fromCookie) {
            $request->headers->set('Authorization', 'Bearer '.$token);
        }

        $response = $next($request);

        if ($fromCookie && $response->getStatusCode() === 401 && ! WebAuthCookie::tokenIsAlive($token)) {
            $response->headers->setCookie(WebAuthCookie::forget($request));
        }

        return $response;
    }

    /** Sanctum token = "{id}|{ข้อความสุ่ม}" */
    private function hasRealBearer(Request $request): bool
    {
        return str_contains((string) $request->bearerToken(), '|');
    }
}
