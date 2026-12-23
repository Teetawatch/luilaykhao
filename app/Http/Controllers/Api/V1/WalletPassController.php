<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use App\Services\Wallet\AppleWalletPassBuilder;
use App\Services\Wallet\GoogleWalletPassBuilder;
use App\Services\Wallet\WalletPasses;
use App\Services\Wallet\WalletPassFactory;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * "เพิ่มลง Apple Wallet / Google Wallet" ของบัตรขึ้นรถ
 *
 * แอปขอลิงก์ที่นี่ (ต้องล็อกอิน) แล้วเปิดลิงก์นั้นนอกแอป:
 * - Apple: ลิงก์ลงนามอายุสั้นไปที่ download() — Safari เห็นไฟล์ .pkpass แล้วเปิดหน้า "เพิ่ม"
 * - Google: ลิงก์ pay.google.com/gp/v/save/{jwt} — แอป Google Wallet รับต่อเอง
 *
 * ใครได้บัตรใบไหนตัดสินโดย CheckInPassService ที่เดียว (ผ่าน WalletPassFactory)
 */
class WalletPassController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly WalletPassFactory $factory) {}

    public function link(Request $request, string $ref): JsonResponse
    {
        $data = $request->validate([
            'platform' => ['required', 'in:apple,google'],
            'passenger_id' => ['nullable', 'integer'],
        ]);

        if (! WalletPasses::availability()[$data['platform']]) {
            return $this->error('ยังเพิ่มบัตรลง Wallet ไม่ได้ในตอนนี้', 503);
        }

        $booking = Booking::where('booking_ref', $ref)->first();
        $passengerId = isset($data['passenger_id']) ? (int) $data['passenger_id'] : null;
        $locale = app()->getLocale();
        $user = $request->user();

        $pass = $booking ? $this->factory->make($booking, $user, $passengerId, $locale) : null;

        if (! $pass) {
            return $this->error('ไม่พบบัตรขึ้นรถใบนี้ในบัญชีของคุณ', 404);
        }

        if ($data['platform'] === 'google') {
            try {
                return $this->success(['url' => app(GoogleWalletPassBuilder::class)->saveUrl($pass)]);
            } catch (Throwable $e) {
                Log::warning('Google Wallet link failed', ['booking' => $booking->id, 'error' => $e->getMessage()]);

                return $this->error('ยังเพิ่มบัตรลง Wallet ไม่ได้ในตอนนี้', 503);
            }
        }

        $url = URL::temporarySignedRoute('wallet.apple-pass', now()->addMinutes((int) config('wallet.link_minutes', 10)), [
            'booking' => $booking->id,
            'passenger' => $passengerId ?? 0,
            'user' => $user->id,
            'lang' => $locale,
        ]);

        return $this->success(['url' => $url]);
    }

    /** ลิงก์ลงนามจาก link() — ตรวจสิทธิ์ซ้ำอีกรอบ (ผู้ใช้อาจออกจากใบจองไปแล้วระหว่างนั้น) */
    public function download(Request $request, int $booking, int $passenger, int $user): Response
    {
        abort_unless(AppleWalletPassBuilder::configured(), 404);

        $model = Booking::find($booking);
        $owner = User::find($user);

        $pass = $model && $owner
            ? $this->factory->make($model, $owner, $passenger === 0 ? null : $passenger, (string) $request->query('lang', 'th'))
            : null;

        abort_unless($pass !== null, 404);

        try {
            $bytes = app(AppleWalletPassBuilder::class)->build($pass);
        } catch (Throwable $e) {
            Log::warning('Apple Wallet pass failed', ['booking' => $booking, 'error' => $e->getMessage()]);
            abort(503);
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Content-Disposition' => 'attachment; filename="boarding-pass.pkpass"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
