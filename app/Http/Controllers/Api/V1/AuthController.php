<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Jobs\MirrorSocialAvatarJob;
use App\Models\ParkStamp;
use App\Models\PassportPin;
use App\Models\User;
use App\Services\Auth\QrLoginService;
use App\Services\MailService;
use App\Services\ProfileCoverService;
use App\Services\ReferralService;
use App\Support\AccountLinks;
use App\Support\AppLinks;
use App\Support\ClientChannel;
use App\Support\MediaDisk;
use App\Support\PersonName;
use App\Support\WebAuthCookie;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Socialite\Facades\Socialite;

class AuthController extends Controller
{
    use ApiResponse;

    public function __construct(
        private MailService $mailService,
        private ReferralService $referralService,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create([
            'name' => $request->name,
            'title' => $request->title,
            'nickname' => $request->nickname,
            'blood_group' => $request->blood_group,
            'email' => $request->email,
            'phone' => $request->phone,
            'id_card' => $request->id_card,
            'birth_date' => $request->birth_date,
            'emergency_contact' => $request->emergency_contact,
            'emergency_relation' => $request->emergency_relation,
            'emergency_phone' => $request->emergency_phone,
            'allergies' => $request->allergies,
            'health_notes' => $request->health_notes,
            'password' => Hash::make($request->password),
        ]);

        $user->assignRole('customer');
        $user->load('roles');

        // Attribute the signup to a referrer when an invite code was supplied.
        $this->referralService->attachReferrer($user, $request->referral_code);

        $token = ClientChannel::issueToken($user, ClientChannel::fromHeaders($request));

        // Welcome email doubles as the verification email — see MailService.
        $this->mailService->sendWelcomeEmail($user, AccountLinks::verifyEmail($user));

        return WebAuthCookie::attach($request, $this->success([
            'user' => $this->formatUser($user),
            'token' => WebAuthCookie::tokenForBody($request, $token),
        ], 'ลงทะเบียนสำเร็จ', 201), $token);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::findByEmail($request->email);

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return $this->error('อีเมลหรือรหัสผ่านไม่ถูกต้อง', 401);
        }

        $user->load('roles');
        $token = ClientChannel::issueToken($user, ClientChannel::fromHeaders($request));

        return WebAuthCookie::attach($request, $this->success([
            'user' => $this->formatUser($user),
            'token' => WebAuthCookie::tokenForBody($request, $token),
        ], 'เข้าสู่ระบบสำเร็จ'), $token);
    }

    /**
     * ขั้นแรกของหน้าต่างเข้าสู่ระบบบนเว็บ: กรอกอีเมลก่อน แล้วค่อยถามรหัสผ่าน
     * (มีบัญชีแล้ว) หรือพาไปสมัคร (ยังไม่มี) ลูกค้าจะได้ไม่ต้องรู้ก่อนว่าเคยสมัครไว้ไหม
     * ตอบว่าอีเมลนี้มีบัญชีหรือเปล่า ซึ่งก็คือสิ่งที่ register ตอบอยู่แล้วเวลาอีเมลซ้ำ
     * จึงไม่ได้เปิดข้อมูลเพิ่ม และอยู่ใต้ throttle:auth เหมือนกัน
     */
    public function checkEmail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $email = User::normalizeEmail($validated['email']);
        $user = User::findByEmail($email);
        $domain = mb_strtolower((string) substr((string) strrchr($email, '@'), 1));

        return $this->success([
            'exists' => (bool) $user,
            'has_password' => (bool) $user?->password,
            // บัญชีที่สมัครด้วย LINE/Google/Apple ไม่มีรหัสผ่าน — บอกให้กดปุ่มของเจ้านั้นแทน
            'provider' => $user && ! $user->password ? $user->social_provider : null,
            'domain_allowed' => in_array($domain, config('email_domains.allowed', []), true),
        ]);
    }

    /** ปุ่มเข้าสู่ระบบที่เปิดใช้ได้จริงบนเว็บ — Apple ต้องตั้ง Services ID ก่อนถึงจะแสดง */
    public function socialProviders(): JsonResponse
    {
        return $this->success([
            'google' => true,
            'facebook' => true,
            'line' => true,
            'apple' => $this->appleWebEnabled(),
        ]);
    }

    // ── สแกน QR เพื่อเข้าสู่ระบบบนคอมพิวเตอร์ (ดู QrLoginService) ──────────────

    /** หน้าเว็บขอ QR ใบใหม่ — secret อยู่กับหน้าเว็บนี้เท่านั้น ไม่อยู่ใน QR */
    public function qrLoginCreate(Request $request, QrLoginService $qr): JsonResponse
    {
        return $this->success($qr->create($request));
    }

    /** หน้าเว็บถามทุก ~1.5 วินาที — อนุญาตแล้วได้ token + user ครั้งเดียว */
    public function qrLoginPoll(Request $request, QrLoginService $qr, string $id): JsonResponse
    {
        $result = $qr->poll($id, (string) $request->query('secret', ''));

        if (! $result) {
            return $this->success(['status' => 'expired', 'expires_in' => 0]);
        }

        if ($result['status'] === QrLoginService::STATUS_APPROVED) {
            $user = User::with('roles')->findOrFail($result['user_id']);

            return WebAuthCookie::attach($request, $this->success([
                'status' => QrLoginService::STATUS_APPROVED,
                'token' => WebAuthCookie::tokenForBody($request, $result['token']),
                'user' => $this->formatUser($user),
            ]), $result['token']);
        }

        return $this->success($result);
    }

    public function qrLoginScan(Request $request, QrLoginService $qr, string $id): JsonResponse
    {
        $details = $qr->scan($id, $request->user());

        return $details
            ? $this->success($details)
            : $this->error('QR นี้หมดอายุหรือถูกใช้ไปแล้ว ให้กดสร้าง QR ใหม่บนคอมพิวเตอร์แล้วสแกนอีกครั้ง', 410);
    }

    public function qrLoginApprove(Request $request, QrLoginService $qr, string $id): JsonResponse
    {
        return $qr->approve($id, $request->user())
            ? $this->success(null, 'เข้าสู่ระบบบนคอมพิวเตอร์แล้ว')
            : $this->error('หมดเวลายืนยันแล้ว ให้สแกน QR ใหม่อีกครั้ง', 410);
    }

    public function qrLoginDeny(Request $request, QrLoginService $qr, string $id): JsonResponse
    {
        $qr->deny($id, $request->user());

        return $this->success(null, 'ปฏิเสธการเข้าสู่ระบบแล้ว');
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        $response = $this->success(null, 'ออกจากระบบสำเร็จ');
        $response->headers->setCookie(WebAuthCookie::forget($request));

        return $response;
    }

    /**
     * ย้าย token ของเว็บเข้า cookie HttpOnly (WebAuthCookie)
     *
     *  - `code` — โค้ดใช้ครั้งเดียวจากหน้า /auth/social/callback (เข้าสู่ระบบด้วย LINE/Google/Apple)
     *  - ไม่มี code แต่ส่ง Bearer มา — หน้าเว็บที่ยังมี token เก่าใน localStorage (ก่อนเปลี่ยนมาใช้
     *    cookie) ขอย้ายครั้งเดียว แล้วลบออกจาก localStorage เอง
     *
     * ย้ายได้เฉพาะ token ของเว็บ (และชื่อเก่า auth-token ของเว็บรุ่นแรก) — token ของแอป/LIFF ไม่
     * ควรมาอยู่ใน cookie ของเบราว์เซอร์
     */
    public function webSession(Request $request): JsonResponse
    {
        $code = (string) $request->input('code', '');
        $token = $code !== '' ? WebAuthCookie::redeem($code) : $request->bearerToken();
        $model = $token ? PersonalAccessToken::findToken($token) : null;

        if (! $model
            || ($model->expires_at && ! $model->expires_at->isFuture())
            || ! in_array($model->name, [ClientChannel::WEB, ClientChannel::LEGACY_TOKEN], true)
            || ! $model->tokenable instanceof User) {
            return $this->error('เซสชันหมดอายุแล้ว กรุณาเข้าสู่ระบบอีกครั้ง', 401);
        }

        $user = $model->tokenable->load('roles');
        $response = $this->success(['user' => $this->formatUser($user)]);
        $response->headers->setCookie(WebAuthCookie::make($request, $token));

        return $response;
    }

    public function deleteAccount(Request $request): JsonResponse
    {
        $user = $request->user();

        // Re-authenticate password-based accounts before destroying data.
        // Social-only accounts (no password) are already proven by the bearer token.
        if (! is_null($user->password)) {
            $validated = $request->validate([
                'password' => ['required', 'string'],
            ]);

            if (! Hash::check($validated['password'], $user->password)) {
                return $this->error('รหัสผ่านไม่ถูกต้อง', 422);
            }
        }

        // Remove the stored avatar so no personal media is left behind.
        $this->deleteAvatarFile($user->avatar);
        app(ProfileCoverService::class)->deleteFile($user->cover_photo);
        // รูปในหมุดความทรงจำก็เป็นรูปส่วนตัว — ลบผ่านโมเดลให้ไฟล์ถูกกวาดด้วย
        // (cascade ของฐานข้อมูลลบแค่แถว)
        PassportPin::where('user_id', $user->id)->get()->each->delete();
        ParkStamp::where('user_id', $user->id)->get()->each->delete();

        // Revoke all access tokens, then delete the user. Related records
        // (bookings, reviews, loyalty, notifications, fcm tokens, …) are removed
        // via cascading foreign keys.
        $user->tokens()->delete();
        $user->delete();

        $response = $this->success(null, 'ลบบัญชีเรียบร้อยแล้ว');
        $response->headers->setCookie(WebAuthCookie::forget($request));

        return $response;
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->load('roles');

        return $this->success($this->formatUser($user));
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        // ชื่อ/นามสกุลแยกช่อง (แอปรุ่นใหม่) → ชื่อเต็มประกอบให้ก่อนตรวจ
        $request->merge(PersonName::composeParts($request->only(['name', 'first_name', 'last_name'])));

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'first_name' => ['nullable', 'string', 'max:120'],
            'last_name' => ['nullable', 'required_with:first_name', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['nullable', 'string', 'min:6', 'confirmed'],
            'avatar' => ['nullable', 'image', 'max:5120'], // 5MB
            'title' => ['nullable', 'string', 'max:20'],
            'nickname' => ['nullable', 'string', 'max:255'],
            'id_card' => ['nullable', 'string', 'digits:13'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'blood_group' => ['nullable', 'string', 'max:10'],
            'emergency_contact' => ['nullable', 'string', 'max:255'],
            'emergency_relation' => ['nullable', 'string', 'max:50'],
            'emergency_phone' => ['nullable', 'string', 'max:255'],
            'allergies' => ['nullable', 'string'],
            'health_notes' => ['nullable', 'string'],
        ]);

        if (isset($validated['name'])) {
            $user->name = $validated['name'];
        }
        if (array_key_exists('first_name', $validated) || array_key_exists('last_name', $validated)) {
            $user->first_name = $validated['first_name'] ?? null;
            $user->last_name = $validated['last_name'] ?? null;
        }
        if (isset($validated['phone'])) {
            $user->phone = $validated['phone'];
        }
        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        // Additional profile fields
        foreach (['title', 'nickname', 'id_card', 'birth_date', 'blood_group', 'emergency_contact', 'emergency_relation', 'emergency_phone', 'allergies', 'health_notes'] as $field) {
            if (array_key_exists($field, $validated)) {
                $user->$field = $validated[$field];
            }
        }

        if ($request->hasFile('avatar')) {
            $this->deleteAvatarFile($user->avatar);
            // Store on the media disk (R2 when configured) and keep the
            // disk-relative path; the accessor builds the public URL.
            $user->avatar = $request->file('avatar')->store('avatars', MediaDisk::name());
        }

        $user->save();
        $user->load('roles');

        return $this->success($this->formatUser($user->fresh()), 'อัปเดตโปรไฟล์สำเร็จ');
    }

    /**
     * Best-effort removal of a user's existing avatar, covering all three shapes
     * a stored value can take: a full URL (disk-stored, possibly R2), a legacy
     * web-root path (/avatars/…), or a disk-relative path (avatars/…).
     */
    private function deleteAvatarFile(?string $avatar): void
    {
        if (! $avatar) {
            return;
        }

        if (str_starts_with($avatar, 'http')) {
            $pos = strpos($avatar, 'avatars/');
            if ($pos !== false) {
                Storage::disk(MediaDisk::name())->delete(substr($avatar, $pos));
            }

            return;
        }

        // Legacy file written straight into the public web root.
        $webRootFile = public_path(ltrim($avatar, '/'));
        if (is_file($webRootFile)) {
            @unlink($webRootFile);

            return;
        }

        Storage::disk(MediaDisk::name())->delete(ltrim($avatar, '/'));
    }

    public function socialRedirect(Request $request, string $provider): RedirectResponse
    {
        $this->validateProvider($provider);

        $popup = $request->boolean('popup');
        // เว็บที่เก็บ token ใน cookie — ขากลับส่งโค้ดใช้ครั้งเดียวแทน token ใน URL
        $cookie = $request->boolean('cookie');

        if ($provider === 'apple') {
            return $this->appleWebRedirect($popup, $cookie);
        }

        $driver = Socialite::driver($provider)->stateless();
        $state = $this->makeSocialState($request->query('return_to'), $popup, $cookie);

        if ($state) {
            $driver = $driver->with([
                'state' => $state,
            ]);
        }

        $redirectResponse = $driver->redirect();

        \Log::info('Social Redirect URL', [
            'provider' => $provider,
            'url' => $redirectResponse->getTargetUrl(),
        ]);

        return $redirectResponse;
    }

    public function socialCallback(Request $request, string $provider): RedirectResponse
    {
        $this->validateProvider($provider);

        if ($provider === 'apple') {
            return $this->appleWebCallback($request);
        }

        // อ่านผ่าน config — env() คืน null เมื่อ deploy แคช config ไว้ (php artisan optimize)
        $frontendUrl = config('app.frontend_url') ?: config('app.url');
        $mobileReturnTo = $this->mobileReturnToFromState($request->get('state'));
        $popup = ! $mobileReturnTo && $this->popupFromState($request->get('state'));

        \Log::info('Social Callback params', [
            'provider' => $provider,
            'params' => $request->all(),
            'url' => $request->fullUrl(),
        ]);

        // Handle error from provider (e.g. user cancelled)
        if ($request->has('error')) {
            $errorCode = (string) $request->get('error');
            $errorMessage = $request->get('error_description') ?: $request->get('error_message') ?: $request->get('error');
            $isCancelled = in_array($errorCode, ['access_denied', 'user_cancelled_login'], true);
            $errorType = $isCancelled ? 'social_auth_cancelled' : 'social_auth_failed';

            return $this->redirectSocialError($frontendUrl, $mobileReturnTo, $popup, $errorType, $errorMessage);
        }

        // Check if code is present
        if (! $request->has('code')) {
            return $this->redirectSocialError($frontendUrl, $mobileReturnTo, $popup, 'social_auth_failed', 'ไม่พบรหัสยืนยันตัวตน กรุณาลองใหม่อีกครั้ง');
        }

        try {
            $socialUser = Socialite::driver($provider)->stateless()->user();
        } catch (\Exception $e) {
            \Log::error('Social Login Error: '.$e->getMessage(), [
                'provider' => $provider,
                'trace' => $e->getTraceAsString(),
            ]);

            $message = $e->getMessage();
            // Simplify Guzzle error messages for the user if they contain JSON strings
            if (str_contains($message, '{')) {
                $message = 'เกิดข้อผิดพลาดในการเชื่อมต่อกับผู้ให้บริการภายนอก';
            }

            return $this->redirectSocialError($frontendUrl, $mobileReturnTo, $popup, 'social_auth_failed', $message);
        }

        try {
            $user = $this->findOrCreateSocialUser(
                $provider,
                (string) $socialUser->getId(),
                $socialUser->getEmail(),
                $socialUser->getName() ?: ($socialUser->getNickname() ?: 'User'),
                $socialUser->getAvatar(),
            );

            $user->load('roles');
            $token = ClientChannel::issueToken($user, $mobileReturnTo ? ClientChannel::APP : ClientChannel::WEB);

            return $this->redirectSocialSuccess(
                $frontendUrl,
                $mobileReturnTo,
                $popup,
                $token,
                $this->formatUser($user),
                ! $mobileReturnTo && $this->cookieFromState($request->get('state')),
            );
        } catch (\Throwable $e) {
            \Log::error('Social user processing error: '.$e->getMessage(), [
                'provider' => $provider,
                'social_id' => $socialUser->getId(),
                'email' => $socialUser->getEmail(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->redirectSocialError($frontendUrl, $mobileReturnTo, $popup, 'social_auth_failed', 'เกิดข้อผิดพลาดในการเข้าสู่ระบบ กรุณาลองใหม่อีกครั้ง');
        }
    }

    /**
     * Token-based LINE login for the LIFF web app. The LIFF client obtains an
     * access token via liff.getAccessToken() and posts it here; we verify it
     * against our LINE Login channel, then resolve (or create) the matching user
     * and issue a Sanctum token — the same account a customer gets via web OAuth.
     */
    public function lineLiffLogin(Request $request): JsonResponse
    {
        $request->validate([
            'access_token' => ['required', 'string'],
        ]);

        $accessToken = $request->input('access_token');

        // 1. Verify the token is genuine, unexpired, and issued for our channel.
        $verify = Http::asForm()->get('https://api.line.me/oauth2/v2.1/verify', [
            'access_token' => $accessToken,
        ]);

        if ($verify->failed()) {
            return $this->error('ไม่สามารถยืนยันตัวตนกับ LINE ได้ กรุณาลองใหม่อีกครั้ง', 401);
        }

        $expectedChannelId = config('services.line.liff_channel_id');
        if ($expectedChannelId && (string) $verify->json('client_id') !== (string) $expectedChannelId) {
            return $this->error('โทเคน LINE ไม่ถูกต้องสำหรับแอปนี้', 401);
        }

        // 2. Pull the public LINE profile (userId / displayName / pictureUrl).
        $profile = Http::withToken($accessToken)->get('https://api.line.me/v2/profile');

        if ($profile->failed() || ! $profile->json('userId')) {
            return $this->error('ไม่สามารถดึงข้อมูลโปรไฟล์ LINE ได้ กรุณาลองใหม่อีกครั้ง', 401);
        }

        // The LIFF profile scope carries no email, so social users are matched on
        // the LINE userId alone (synthetic email is generated when none exists).
        $user = $this->findOrCreateSocialUser(
            'line',
            (string) $profile->json('userId'),
            null,
            $profile->json('displayName') ?: 'User',
            $profile->json('pictureUrl'),
        );

        // เปิด LIFF ได้แปลว่ากลับมาคุยกับ OA แล้ว — ล้างธงที่ตั้งไว้ตอน LINE ตอบ 403
        // ไม่งั้นคนที่เคยบล็อกแล้วกลับมา จะไม่ได้รับข้อความอีกเลยตลอดกาล
        if ($user->line_blocked_at !== null) {
            $user->forceFill(['line_blocked_at' => null])->save();
        }

        $user->load('roles');
        $token = ClientChannel::issueToken($user, ClientChannel::LIFF);

        return $this->success([
            'user' => $this->formatUser($user),
            'token' => $token,
        ], 'เข้าสู่ระบบสำเร็จ');
    }

    /**
     * Resolve the local account for a social identity, creating one (and a
     * welcome email) on first sign-in. Existing accounts are matched first by
     * provider + social id, then linked by email when the address is known.
     */
    private function findOrCreateSocialUser(
        string $provider,
        string $socialId,
        ?string $email,
        string $name,
        ?string $avatar,
    ): User {
        $user = User::where('social_provider', $provider)
            ->where('social_id', $socialId)
            ->first();

        if (! $user && $email) {
            $user = User::findByEmail($email);

            if ($user) {
                $user->update([
                    'social_provider' => $provider,
                    'social_id' => $socialId,
                    'avatar' => $user->avatar ?: $avatar,
                ]);
            }
        }

        if (! $user) {
            $isRealProviderEmail = (bool) $email;

            if (! $email) {
                $sanitizedSocialId = preg_replace('/[^a-zA-Z0-9]/', '', $socialId) ?: Str::random(12);
                $email = $provider.'_'.$sanitizedSocialId.'@social.local';
            }

            $user = User::create([
                'name' => $name ?: 'User',
                'email' => $email,
                'social_provider' => $provider,
                'social_id' => $socialId,
                'avatar' => $avatar,
                'password' => null,
            ]);
            $user->assignRole('customer');

            // Google/LINE/Apple already proved the address belongs to whoever just
            // signed in, so asking them to prove it again would be busywork. The
            // synthesised …@social.local placeholder is not a real address and
            // stays unverified, which is what keeps the resend endpoint from
            // trying to mail it. (Set after create: email_verified_at is not mass
            // assignable, by design.)
            if ($isRealProviderEmail) {
                $user->markEmailAsVerified();
            }

            // Send welcome email for new social users. No verification link:
            // either the provider vouched for the address, or there isn't one.
            $this->mailService->sendWelcomeEmail($user);
        }

        // Mirror the provider avatar onto our own storage. Providers like LINE
        // hand out rotating CDN URLs that 404 once the user changes their photo,
        // so we re-fetch on every login and serve a stable self-hosted copy.
        if ($avatar && str_starts_with($avatar, 'http')) {
            MirrorSocialAvatarJob::dispatch($user->id, $avatar);
        }

        return $user;
    }

    private function makeSocialState(?string $returnTo, bool $popup = false, bool $cookie = false): string
    {
        $payload = [
            'nonce' => Str::random(24),
        ];

        if ($cookie && ! ($returnTo && $this->isAllowedMobileReturnTo($returnTo))) {
            $payload['cookie'] = true;
        }

        if ($returnTo && $this->isAllowedMobileReturnTo($returnTo)) {
            $payload['return_to'] = $returnTo;
        } elseif ($popup) {
            // เว็บเปิดหน้าล็อกอินของผู้ให้บริการในหน้าต่างเล็ก — ตอนกลับมาต้องรู้
            // เพื่อส่งผลให้หน้าเดิมแล้วปิดตัวเอง แทนที่จะพาไปหน้าแรก
            $payload['popup'] = true;
        }

        return rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
    }

    private function socialStatePayload(mixed $state): array
    {
        if (! is_string($state) || $state === '') {
            return [];
        }

        $encoded = strtr($state, '-_', '+/');
        $padding = strlen($encoded) % 4;
        if ($padding > 0) {
            $encoded .= str_repeat('=', 4 - $padding);
        }

        $json = base64_decode($encoded, true);
        if ($json === false) {
            return [];
        }

        $payload = json_decode($json, true);

        return is_array($payload) ? $payload : [];
    }

    private function cookieFromState(mixed $state): bool
    {
        return ($this->socialStatePayload($state)['cookie'] ?? false) === true;
    }

    private function popupFromState(mixed $state): bool
    {
        return ($this->socialStatePayload($state)['popup'] ?? false) === true;
    }

    private function mobileReturnToFromState(mixed $state): ?string
    {
        $returnTo = $this->socialStatePayload($state)['return_to'] ?? null;

        return is_string($returnTo) && $this->isAllowedMobileReturnTo($returnTo)
            ? $returnTo
            : null;
    }

    private function isAllowedMobileReturnTo(string $url): bool
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? null) === 'luilaykhao'
            && ($parts['host'] ?? null) === 'auth'
            && ($parts['path'] ?? null) === '/social/callback';
    }

    private function redirectSocialSuccess(
        string $frontendUrl,
        ?string $mobileReturnTo,
        bool $popup,
        string $token,
        array $user,
        bool $cookie = false,
    ): RedirectResponse {
        $baseUrl = $mobileReturnTo ?: rtrim($frontendUrl, '/').'/auth/social/callback';

        // โหมด cookie: token ไม่อยู่ใน URL (ประวัติเบราว์เซอร์ / log ของเซิร์ฟเวอร์) — หน้า callback
        // เอาโค้ดใช้ครั้งเดียว (หมดใน 2 นาที) ไปแลกที่ POST auth/web-session แล้วได้ cookie
        return $this->redirectWithQuery($baseUrl, array_filter([
            'token' => $cookie ? null : $token,
            'code' => $cookie ? WebAuthCookie::stash($token) : null,
            // ข้อมูลผู้ใช้ก็ไม่ต้องอยู่ใน URL — หน้า callback ได้จาก auth/web-session
            'user' => $cookie ? null : json_encode($user),
            'popup' => $popup ? '1' : null,
        ]));
    }

    private function redirectSocialError(
        string $frontendUrl,
        ?string $mobileReturnTo,
        bool $popup,
        string $error,
        mixed $message,
    ): RedirectResponse {
        // หน้าต่างเล็กกลับไปที่หน้า callback เพื่อบอกผลให้หน้าเดิมแล้วปิดตัวเอง
        $baseUrl = $mobileReturnTo ?: rtrim($frontendUrl, '/').($popup ? '/auth/social/callback' : '/login');

        return $this->redirectWithQuery($baseUrl, array_filter([
            'error' => $error,
            'message' => (string) $message,
            'popup' => $popup ? '1' : null,
        ]));
    }

    private function redirectWithQuery(string $baseUrl, array $params): RedirectResponse
    {
        $separator = str_contains($baseUrl, '?') ? '&' : '?';

        return redirect($baseUrl.$separator.http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    }

    public function appleNativeLogin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identity_token' => ['required', 'string'],
            'given_name' => ['nullable', 'string', 'max:255'],
            'family_name' => ['nullable', 'string', 'max:255'],
        ]);

        $payload = $this->verifyAppleIdentityToken(
            $validated['identity_token'],
            array_filter([config('services.apple.bundle_id')]),
        );

        if (! $payload) {
            return $this->error('ไม่สามารถยืนยันตัวตนกับ Apple ได้', 401);
        }

        $appleUserId = (string) ($payload['sub'] ?? '');

        if (! $appleUserId) {
            return $this->error('ไม่พบข้อมูลผู้ใช้จาก Apple', 401);
        }

        $user = $this->findOrCreateAppleUser(
            $appleUserId,
            $payload['email'] ?? null,
            trim(($validated['given_name'] ?? '').' '.($validated['family_name'] ?? '')),
        );

        $user->load('roles');
        $token = ClientChannel::issueToken($user, ClientChannel::APP);

        return $this->success([
            'user' => $this->formatUser($user),
            'token' => $token,
        ], 'เข้าสู่ระบบสำเร็จ');
    }

    /**
     * Sign in with Apple บนเว็บ — ใช้ Services ID (ไม่ใช่ bundle id ของแอป) แต่ทีมเดียวกัน
     * Apple จึงให้ `sub` เดียวกับในแอป คนที่สมัครด้วย Apple บน iPhone เข้าเว็บได้บัญชีเดิม
     *
     * ขอ `id_token` มาพร้อม `code` แบบ form_post แล้วตรวจลายเซ็น id_token เอง
     * (เหมือนในแอป) ไม่ต้องแลก code จึงไม่ต้องเก็บกุญแจ .p8 ไว้ทำ client secret
     * nonce ผูกกับ state ที่เก็บในแคชและใช้ได้ครั้งเดียว กัน id_token ที่ถูกขโมยมาใช้ซ้ำ
     */
    private function appleWebRedirect(bool $popup, bool $cookie = false): RedirectResponse
    {
        $frontendUrl = config('app.frontend_url') ?: config('app.url');

        if (! $this->appleWebEnabled()) {
            return $this->redirectSocialError($frontendUrl, null, $popup, 'social_auth_failed', 'ยังไม่เปิดให้เข้าสู่ระบบด้วย Apple');
        }

        $state = Str::random(40);
        $nonce = Str::random(32);

        Cache::put('apple_web_state:'.$state, [
            'nonce' => $nonce,
            'popup' => $popup,
            'cookie' => $cookie,
        ], now()->addMinutes(15));

        $query = http_build_query([
            'response_type' => 'code id_token',
            'response_mode' => 'form_post',
            'client_id' => config('services.apple.services_id'),
            'redirect_uri' => $this->appleWebRedirectUri(),
            'scope' => 'name email',
            'state' => $state,
            'nonce' => $nonce,
        ], '', '&', PHP_QUERY_RFC3986);

        return redirect('https://appleid.apple.com/auth/authorize?'.$query);
    }

    /** Apple ส่งผลกลับมาเป็น POST (form_post) ไม่ใช่ GET แบบเจ้าอื่น */
    public function appleWebCallback(Request $request): RedirectResponse
    {
        $frontendUrl = config('app.frontend_url') ?: config('app.url');
        $state = (string) $request->input('state', '');
        $stored = $state !== '' ? Cache::pull('apple_web_state:'.$state) : null;
        $popup = (bool) ($stored['popup'] ?? false);

        if ($request->filled('error')) {
            $cancelled = $request->input('error') === 'user_cancelled_authorize';

            return $this->redirectSocialError(
                $frontendUrl,
                null,
                $popup,
                $cancelled ? 'social_auth_cancelled' : 'social_auth_failed',
                $cancelled ? 'ยกเลิกการเข้าสู่ระบบแล้ว' : 'เข้าสู่ระบบด้วย Apple ไม่สำเร็จ กรุณาลองใหม่อีกครั้ง',
            );
        }

        if (! is_array($stored) || ! $this->appleWebEnabled()) {
            return $this->redirectSocialError($frontendUrl, null, $popup, 'social_auth_failed', 'หมดเวลาเข้าสู่ระบบ กรุณาลองใหม่อีกครั้ง');
        }

        $payload = $this->verifyAppleIdentityToken(
            (string) $request->input('id_token', ''),
            [config('services.apple.services_id')],
        );

        if (! $payload || ! hash_equals((string) $stored['nonce'], (string) ($payload['nonce'] ?? ''))) {
            return $this->redirectSocialError($frontendUrl, null, $popup, 'social_auth_failed', 'ไม่สามารถยืนยันตัวตนกับ Apple ได้');
        }

        $appleUserId = (string) ($payload['sub'] ?? '');
        if ($appleUserId === '') {
            return $this->redirectSocialError($frontendUrl, null, $popup, 'social_auth_failed', 'ไม่พบข้อมูลผู้ใช้จาก Apple');
        }

        // ชื่อมาเฉพาะครั้งแรกที่อนุญาต ในช่อง `user` (JSON) ไม่ได้อยู่ใน id_token
        $appleProfile = json_decode((string) $request->input('user', ''), true);
        $name = is_array($appleProfile)
            ? trim(($appleProfile['name']['firstName'] ?? '').' '.($appleProfile['name']['lastName'] ?? ''))
            : '';

        try {
            $user = $this->findOrCreateAppleUser($appleUserId, $payload['email'] ?? null, $name);
            $user->load('roles');
            $token = ClientChannel::issueToken($user, ClientChannel::WEB);

            return $this->redirectSocialSuccess(
                $frontendUrl,
                null,
                $popup,
                $token,
                $this->formatUser($user),
                (bool) ($stored['cookie'] ?? false),
            );
        } catch (\Throwable $e) {
            \Log::error('Apple web login error: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return $this->redirectSocialError($frontendUrl, null, $popup, 'social_auth_failed', 'เกิดข้อผิดพลาดในการเข้าสู่ระบบ กรุณาลองใหม่อีกครั้ง');
        }
    }

    private function appleWebEnabled(): bool
    {
        return (bool) config('services.apple.services_id');
    }

    private function appleWebRedirectUri(): string
    {
        return config('services.apple.web_redirect')
            ?: rtrim((string) config('app.url'), '/').'/api/v1/auth/apple/callback';
    }

    /**
     * บัญชีของ Apple ID หนึ่งคน — ใช้ร่วมกันทั้งแอปและเว็บ
     * Apple ใส่อีเมลใน token เฉพาะครั้งแรกที่อนุญาต การเข้าครั้งต่อไปจึงอาจไม่มีอีเมล
     * อีเมลแทนที่เราสร้างขึ้นแค่หน้าตาเหมือน relay ของ Apple แต่ส่งไม่ถึงใคร
     * จึงต้องไม่นับว่ายืนยันแล้ว
     */
    private function findOrCreateAppleUser(string $appleUserId, ?string $email, string $name): User
    {
        $user = User::where('social_provider', 'apple')
            ->where('social_id', $appleUserId)
            ->first();

        if ($user) {
            return $user;
        }

        $isRealAppleEmail = (bool) $email;

        if (! $email) {
            $sanitized = preg_replace('/[^a-zA-Z0-9]/', '', $appleUserId) ?: Str::random(12);
            $email = 'apple_'.$sanitized.'@privaterelay.appleid.com';
        }

        $user = User::findByEmail($email);

        if ($user) {
            $user->update(['social_provider' => 'apple', 'social_id' => $appleUserId]);

            return $user;
        }

        $user = User::create([
            'name' => $name ?: 'Apple User',
            'email' => $email,
            'social_provider' => 'apple',
            'social_id' => $appleUserId,
            'password' => null,
        ]);
        $user->assignRole('customer');

        if ($isRealAppleEmail) {
            $user->markEmailAsVerified();
        }

        $this->mailService->sendWelcomeEmail($user);

        return $user;
    }

    /**
     * @param  array<int, string>  $audiences  bundle id ของแอป หรือ Services ID ของเว็บ
     *                                         (ว่าง = ไม่ตรวจ aud — แอปรุ่นเดิมที่ยังไม่ได้ตั้ง APPLE_BUNDLE_ID)
     */
    private function verifyAppleIdentityToken(string $identityToken, array $audiences = []): ?array
    {
        $parts = explode('.', $identityToken);
        if (count($parts) !== 3) {
            return null;
        }

        $header = json_decode($this->base64urlDecode($parts[0]), true);
        $payload = json_decode($this->base64urlDecode($parts[1]), true);

        if (! is_array($header) || ! is_array($payload)) {
            return null;
        }

        if (($payload['iss'] ?? '') !== 'https://appleid.apple.com') {
            return null;
        }

        if ($audiences && ! in_array($payload['aud'] ?? '', $audiences, true)) {
            return null;
        }

        if (($payload['exp'] ?? 0) < time()) {
            return null;
        }

        // Fetch and cache Apple's public keys (1 hour)
        $keys = Cache::remember('apple_public_keys', 3600, function () {
            $response = Http::timeout(10)->get('https://appleid.apple.com/auth/keys');

            return $response->successful() ? ($response->json('keys') ?? []) : [];
        });

        $kid = $header['kid'] ?? '';
        $jwk = collect($keys)->firstWhere('kid', $kid);

        if (! $jwk) {
            return null;
        }

        $pem = $this->jwkToPem($jwk);
        if (! $pem) {
            return null;
        }

        $publicKey = openssl_pkey_get_public($pem);
        if (! $publicKey) {
            return null;
        }

        $dataToVerify = $parts[0].'.'.$parts[1];
        $signature = $this->base64urlDecode($parts[2]);
        $valid = openssl_verify($dataToVerify, $signature, $publicKey, OPENSSL_ALGO_SHA256);

        return $valid === 1 ? $payload : null;
    }

    private function jwkToPem(array $jwk): ?string
    {
        if (($jwk['kty'] ?? '') !== 'RSA') {
            return null;
        }

        $n = $this->base64urlDecode($jwk['n'] ?? '');
        $e = $this->base64urlDecode($jwk['e'] ?? '');

        if ($n === '' || $e === '') {
            return null;
        }

        // Prepend 0x00 if high bit is set so the integer stays positive
        if (ord($n[0]) > 0x7F) {
            $n = "\x00".$n;
        }
        if (ord($e[0]) > 0x7F) {
            $e = "\x00".$e;
        }

        $encLen = static function (int $len): string {
            if ($len < 128) {
                return chr($len);
            }
            $out = '';
            while ($len > 0) {
                $out = chr($len & 0xFF).$out;
                $len >>= 8;
            }

            return chr(0x80 | strlen($out)).$out;
        };

        $encInt = static fn (string $bytes): string => "\x02".$encLen(strlen($bytes)).$bytes;

        $encSeq = static fn (string $content): string => "\x30".$encLen(strlen($content)).$content;

        $keySeq = $encSeq($encInt($n).$encInt($e));

        // RSA OID: 1.2.840.113549.1.1.1 + NULL
        $oid = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $bitString = "\x03".$encLen(strlen($keySeq) + 1)."\x00".$keySeq;
        $spki = $encSeq($oid.$bitString);

        return "-----BEGIN PUBLIC KEY-----\n"
            .chunk_split(base64_encode($spki), 64, "\n")
            ."-----END PUBLIC KEY-----\n";
    }

    private function base64urlDecode(string $str): string
    {
        $padded = strtr($str, '-_', '+/');
        $rem = strlen($padded) % 4;
        if ($rem > 0) {
            $padded .= str_repeat('=', 4 - $rem);
        }

        return base64_decode($padded, true) ?: '';
    }

    private function validateProvider(string $provider): void
    {
        if (! in_array($provider, ['google', 'facebook', 'line', 'apple'], true)) {
            abort(422, 'ผู้ให้บริการ OAuth ไม่รองรับ');
        }
    }

    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            // ชื่อ/นามสกุลแยกช่อง — โปรไฟล์ที่ยังไม่เคยกรอกแยก แยกจากช่องว่างแรกให้
            'first_name' => $user->nameParts()[0],
            'last_name' => $user->nameParts()[1],
            'name_en' => $user->name_en,
            'first_name_en' => $user->nameEnParts()[0],
            'last_name_en' => $user->nameEnParts()[1],
            'email' => $user->email,
            'phone' => $user->phone,
            'avatar_url' => $user->avatar ? $user->avatar_url : null,
            'title' => $user->title,
            'nickname' => $user->nickname,
            'id_card' => $user->id_card,
            'birth_date' => $user->birth_date?->format('Y-m-d'),
            'age' => $user->age,
            'blood_group' => $user->blood_group,
            'emergency_contact' => $user->emergency_contact,
            'emergency_relation' => $user->emergency_relation,
            'emergency_phone' => $user->emergency_phone,
            'allergies' => $user->allergies,
            'health_notes' => $user->health_notes,
            'roles' => $user->roles->pluck('name'),
            'social_provider' => $user->social_provider,
            'has_password' => ! is_null($user->password),
            // แท็บงานสตาฟชวนเขียนแนะนำตัว (การ์ดในห้องแชท) จนกว่าจะเขียน
            'has_staff_intro' => filled($user->staff_bio),
            // เมนู "พาร์ทเนอร์ช่วยขาย" โชว์เฉพาะบัญชีที่ทีมงานเปิดให้
            'is_partner' => $user->partner()->exists(),
            // partner = พาร์ทเนอร์ตามสัญญา · creator = ครีเอเตอร์ "เล่าทริป" (สมัครเอง)
            'partner_kind' => $user->partner()->value('kind'),
            'email_verified' => $user->hasVerifiedEmail(),
            // เคยเปิดแอปแล้วหรือยัง — เว็บใช้ค่านี้ตัดสินว่าจะชวนโหลดแอปไหม
            // คนที่มีแล้วต้องไม่เห็นคำชวน (ดู App\Support\AppLinks)
            'has_app' => AppLinks::hasApp($user),
            // ลิงก์ร้านแอปสำหรับหน้าที่ไม่มี shell ของเว็บ (LIFF) — เว็บอ่านจาก <meta> อยู่แล้ว
            'app_links' => ['ios' => AppLinks::ios(), 'android' => AppLinks::android()],
            'created_at' => $user->created_at?->toISOString(),
        ];
    }
}
