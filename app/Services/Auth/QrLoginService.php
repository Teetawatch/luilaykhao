<?php

namespace App\Services\Auth;

use App\Models\SmartNotification;
use App\Models\User;
use App\Support\AppLocale;
use App\Support\ClientChannel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * "สแกนเพื่อเข้าสู่ระบบ" — หน้าเว็บบนคอมพิวเตอร์แสดง QR ลูกค้าสแกนด้วยแอปที่ล็อกอินอยู่
 * กดอนุญาตในแอป แล้วหน้าเว็บได้ token ของบัญชีนั้น (แบบ Klook)
 *
 * วงจรของหนึ่ง QR (เก็บในแคช ไม่มีตาราง):
 *   pending  — QR อยู่บนจอ อายุ 30 วินาที (เจ้าของสั่ง) หมดแล้วหน้าเว็บขอใบใหม่เอง
 *   scanned  — แอปสแกนแล้ว ผูกกับบัญชีคนสแกน ต่อเวลาให้อ่านหน้ายืนยัน 2 นาที
 *   approved — กดอนุญาต: ออก token เว็บรอให้หน้าเว็บมารับ (ครั้งเดียว แล้วลบทิ้ง)
 *   denied   — กด "ไม่ใช่ฉัน"
 *
 * กัน QRLjacking (เว็บปลอมเอา QR ของคนร้ายมาให้เหยื่อสแกน):
 * - ตัว QR มีแค่ id; การรับ token ต้องใช้ `secret` ที่ส่งให้หน้าเว็บที่สร้าง QR เท่านั้น
 *   คนที่ถ่ายรูป QR ไปได้ จึงรอรับ token แทนหน้าเว็บจริงไม่ได้
 * - หน้ายืนยันในแอปบอกเบราว์เซอร์ ระบบปฏิบัติการ ประเทศ และ IP บางส่วนของเครื่องที่ขอ
 * - ใช้ได้ครั้งเดียว อายุสั้น และแจ้งเตือนเข้าบัญชีทุกครั้งที่อนุญาต
 */
class QrLoginService
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_SCANNED = 'scanned';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_DENIED = 'denied';

    /** อายุ QR บนจอก่อนมีคนสแกน — เจ้าของกำหนด 30 วินาที */
    public const QR_TTL_SECONDS = 30;

    /** หลังสแกน: เวลาอ่านหน้ายืนยันแล้วกดอนุญาต */
    public const APPROVE_TTL_SECONDS = 120;

    /** หลังอนุญาต: เวลาให้หน้าเว็บมารับ token */
    public const PICKUP_TTL_SECONDS = 60;

    /**
     * QR ใบใหม่ของหน้าเว็บที่ขอ
     *
     * @return array{id: string, secret: string, url: string, expires_in: int}
     */
    public function create(Request $request): array
    {
        $id = Str::random(40);
        $secret = Str::random(48);
        $agent = (string) $request->userAgent();

        $this->put($id, [
            'status' => self::STATUS_PENDING,
            'secret_hash' => hash('sha256', $secret),
            'browser' => self::browserOf($agent),
            'os' => self::osOf($agent),
            'ip' => (string) $request->ip(),
            'country' => strtoupper((string) $request->header('CF-IPCountry', '')),
            'created_at' => now()->getTimestamp(),
            'expires_at' => now()->addSeconds(self::QR_TTL_SECONDS)->getTimestamp(),
        ]);

        return [
            'id' => $id,
            'secret' => $secret,
            'url' => rtrim((string) (config('app.frontend_url') ?: config('app.url')), '/').'/qr-login/'.$id,
            'expires_in' => self::QR_TTL_SECONDS,
        ];
    }

    /**
     * หน้าเว็บถามสถานะ — ได้ token ครั้งเดียวเมื่ออนุญาตแล้ว
     *
     * @return array<string, mixed>|null null = ไม่มี/หมดอายุ/secret ไม่ตรง
     */
    public function poll(string $id, string $secret): ?array
    {
        $session = $this->get($id);
        if (! $session || ! hash_equals($session['secret_hash'], hash('sha256', $secret))) {
            return null;
        }

        if ($session['status'] === self::STATUS_APPROVED) {
            // รับได้ครั้งเดียว — ลบก่อนตอบ คนที่ยิงซ้ำพร้อมกันได้ null
            if (! Cache::pull($this->key($id))) {
                return null;
            }

            $user = User::with('roles')->find($session['user_id']);
            if (! $user) {
                return null;
            }

            return [
                'status' => self::STATUS_APPROVED,
                'token' => Crypt::decryptString($session['token']),
                'user_id' => $user->id,
            ];
        }

        return [
            'status' => $session['status'],
            'expires_in' => max(0, $session['expires_at'] - now()->getTimestamp()),
        ];
    }

    /**
     * แอปสแกน QR — จองใบนี้ให้บัญชีที่สแกน แล้วคืนรายละเอียดเครื่องที่ขอไว้ให้ยืนยัน
     *
     * @return array<string, mixed>|null null = หมดอายุ / มีคนอื่นสแกนไปแล้ว / ตอบไปแล้ว
     */
    public function scan(string $id, User $user): ?array
    {
        return $this->locked($id, function () use ($id, $user) {
            $session = $this->get($id);
            if (! $session) {
                return null;
            }

            $mine = ($session['user_id'] ?? null) === $user->id;

            if ($session['status'] === self::STATUS_PENDING) {
                $session['status'] = self::STATUS_SCANNED;
                $session['user_id'] = $user->id;
                $session['expires_at'] = now()->addSeconds(self::APPROVE_TTL_SECONDS)->getTimestamp();
                $this->put($id, $session);
            } elseif (! ($session['status'] === self::STATUS_SCANNED && $mine)) {
                // สแกนซ้ำจากเครื่องเดิม (เปิดหน้าใหม่) ได้ — คนอื่นหรือใบที่ตอบไปแล้วไม่ได้
                return null;
            }

            return $this->describe($session);
        });
    }

    /** @return bool false = หมดอายุ หรือไม่ใช่คนที่สแกนใบนี้ */
    public function approve(string $id, User $user): bool
    {
        $approved = $this->locked($id, function () use ($id, $user) {
            $session = $this->get($id);
            if (! $session || $session['status'] !== self::STATUS_SCANNED || ($session['user_id'] ?? null) !== $user->id) {
                return null;
            }

            $session['status'] = self::STATUS_APPROVED;
            $session['token'] = Crypt::encryptString(ClientChannel::issueToken($user, ClientChannel::WEB));
            $session['expires_at'] = now()->addSeconds(self::PICKUP_TTL_SECONDS)->getTimestamp();
            $this->put($id, $session);

            return $session;
        });

        if (! $approved) {
            return false;
        }

        $this->notifyApproved($user, $approved);

        return true;
    }

    public function deny(string $id, User $user): bool
    {
        return (bool) $this->locked($id, function () use ($id, $user) {
            $session = $this->get($id);
            if (! $session || $session['status'] !== self::STATUS_SCANNED || ($session['user_id'] ?? null) !== $user->id) {
                return null;
            }

            $session['status'] = self::STATUS_DENIED;
            // เก็บไว้สั้น ๆ ให้หน้าเว็บรู้ว่าถูกปฏิเสธ แล้วหายไปเอง
            $session['expires_at'] = now()->addSeconds(self::PICKUP_TTL_SECONDS)->getTimestamp();
            $this->put($id, $session);

            return true;
        });
    }

    /** "Chrome", "Safari", … — ไม่ต้องละเอียดถึงเวอร์ชัน แค่ให้ลูกค้าจำเครื่องตัวเองได้ */
    public static function browserOf(string $agent): string
    {
        return match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') || str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Browser',
        };
    }

    public static function osOf(string $agent): string
    {
        return match (true) {
            str_contains($agent, 'Windows') => 'Windows',
            (bool) preg_match('/iPhone|iPad|iPod/', $agent) => 'iOS',
            str_contains($agent, 'Mac OS X') || str_contains($agent, 'Macintosh') => 'macOS',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'CrOS') => 'ChromeOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => '',
        };
    }

    /** สิ่งที่แอปแสดงในหน้ายืนยัน — ไม่มี secret/token */
    private function describe(array $session): array
    {
        return [
            'browser' => $session['browser'],
            'os' => $session['os'],
            'country' => $this->countryName($session['country'] ?? ''),
            'ip' => $this->maskIp($session['ip'] ?? ''),
            'requested_at' => date(DATE_ATOM, $session['created_at']),
            'expires_in' => max(0, $session['expires_at'] - now()->getTimestamp()),
        ];
    }

    private function notifyApproved(User $user, array $session): void
    {
        try {
            AppLocale::withUser($user, function () use ($user, $session) {
                $device = trim($session['browser'].' · '.$session['os'], ' ·');

                SmartNotification::send(
                    $user->id,
                    'login_qr_approved',
                    'เข้าสู่ระบบบนคอมพิวเตอร์แล้ว',
                    "บัญชีของคุณเข้าสู่ระบบบน {$device} ด้วยการสแกน QR ถ้าไม่ใช่คุณ เปลี่ยนรหัสผ่านและติดต่อทีมงานทันที",
                    ['device' => $device],
                );
            });
        } catch (\Throwable $e) {
            // แจ้งเตือนไม่ออกก็ไม่ควรทำให้การเข้าสู่ระบบที่อนุญาตแล้วล้ม
            Log::warning('QR login notification failed: '.$e->getMessage());
        }
    }

    private function countryName(string $code): ?string
    {
        if (! preg_match('/^[A-Z]{2}$/', $code) || $code === 'XX' || $code === 'T1') {
            return null;
        }

        if (class_exists(\Locale::class)) {
            $name = \Locale::getDisplayRegion('-'.$code, app()->getLocale());
            if (is_string($name) && $name !== '' && $name !== $code) {
                return $name;
            }
        }

        return $code;
    }

    /** 203.0.113.45 → 203.0.113.xxx · IPv6 เหลือ 3 ช่วงแรก */
    private function maskIp(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return preg_replace('/\.\d+$/', '.xxx', $ip);
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return implode(':', array_slice(explode(':', $ip), 0, 3)).':…';
        }

        return null;
    }

    private function get(string $id): ?array
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $id)) {
            return null;
        }

        $session = Cache::get($this->key($id));

        if (! is_array($session) || $session['expires_at'] < now()->getTimestamp()) {
            return null;
        }

        return $session;
    }

    private function put(string $id, array $session): void
    {
        // แคชอยู่นานกว่า expires_at นิดหน่อย — ตัวตัดสินจริงคือ expires_at ใน get()
        Cache::put($this->key($id), $session, now()->setTimestamp($session['expires_at'])->addSeconds(5));
    }

    /** @template T @param callable(): T $callback @return T|null */
    private function locked(string $id, callable $callback): mixed
    {
        return Cache::lock('qr_login_lock:'.$id, 5)->block(3, $callback);
    }

    private function key(string $id): string
    {
        return 'qr_login:'.$id;
    }
}
