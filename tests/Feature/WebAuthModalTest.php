<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\WebAuthCookie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * หน้าต่างเข้าสู่ระบบบนเว็บ: ขั้นกรอกอีเมลก่อน, ปุ่มที่เปิดใช้, ล็อกอินแบบหน้าต่างเล็ก
 * และ Sign in with Apple บนเว็บ
 */
class WebAuthModalTest extends TestCase
{
    use RefreshDatabase;

    private const SERVICES_ID = 'com.luilaykhao.web';

    private \OpenSSLAsymmetricKey $appleKey;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'web']);
        config([
            'app.frontend_url' => 'https://luilaykhao.test',
            'services.apple.services_id' => self::SERVICES_ID,
            'services.apple.bundle_id' => 'com.luilaykhao.app',
        ]);
    }

    // ── ขั้นกรอกอีเมล ───────────────────────────────────────────────

    public function test_check_email_for_a_new_address(): void
    {
        $this->postJson('/api/v1/auth/check-email', ['email' => 'New.Person@Gmail.com'])
            ->assertOk()
            ->assertJsonPath('data.exists', false)
            ->assertJsonPath('data.has_password', false)
            ->assertJsonPath('data.provider', null)
            ->assertJsonPath('data.domain_allowed', true);
    }

    public function test_check_email_flags_a_domain_registration_would_refuse(): void
    {
        $this->postJson('/api/v1/auth/check-email', ['email' => 'someone@mailinator.com'])
            ->assertOk()
            ->assertJsonPath('data.domain_allowed', false);
    }

    public function test_check_email_for_a_password_account(): void
    {
        User::factory()->create(['email' => 'member@gmail.com', 'password' => 'secret-123']);

        $this->postJson('/api/v1/auth/check-email', ['email' => 'MEMBER@gmail.com'])
            ->assertOk()
            ->assertJsonPath('data.exists', true)
            ->assertJsonPath('data.has_password', true)
            ->assertJsonPath('data.provider', null);
    }

    public function test_check_email_points_social_only_accounts_at_their_provider(): void
    {
        User::factory()->create([
            'email' => 'liner@gmail.com',
            'password' => null,
            'social_provider' => 'line',
            'social_id' => 'U1',
        ]);

        $this->postJson('/api/v1/auth/check-email', ['email' => 'liner@gmail.com'])
            ->assertOk()
            ->assertJsonPath('data.exists', true)
            ->assertJsonPath('data.has_password', false)
            ->assertJsonPath('data.provider', 'line');
    }

    public function test_check_email_validates_the_address(): void
    {
        $this->postJson('/api/v1/auth/check-email', ['email' => 'not-an-email'])
            ->assertStatus(422);
    }

    // ── ปุ่มที่เปิดใช้ ──────────────────────────────────────────────

    public function test_apple_button_follows_the_services_id(): void
    {
        $this->getJson('/api/v1/auth/providers')->assertOk()->assertJsonPath('data.apple', true);

        config(['services.apple.services_id' => null]);

        $this->getJson('/api/v1/auth/providers')
            ->assertOk()
            ->assertJsonPath('data.apple', false)
            ->assertJsonPath('data.line', true);
    }

    // ── หน้าต่างเล็ก (popup) ───────────────────────────────────────

    public function test_popup_error_returns_to_the_callback_page_not_login(): void
    {
        $state = rtrim(strtr(base64_encode(json_encode(['nonce' => 'x', 'popup' => true])), '+/', '-_'), '=');

        $res = $this->get('/api/v1/auth/google/callback?error=access_denied&state='.$state);

        $res->assertRedirect();
        $location = $res->headers->get('Location');
        $this->assertStringStartsWith('https://luilaykhao.test/auth/social/callback?', $location);
        $this->assertStringContainsString('error=social_auth_cancelled', $location);
        $this->assertStringContainsString('popup=1', $location);
    }

    public function test_full_page_error_still_lands_on_login(): void
    {
        $res = $this->get('/api/v1/auth/google/callback?error=access_denied');

        $location = $res->headers->get('Location');
        $this->assertStringStartsWith('https://luilaykhao.test/login?', $location);
        $this->assertStringNotContainsString('popup', $location);
    }

    // ── Sign in with Apple บนเว็บ ─────────────────────────────────

    public function test_apple_redirect_points_at_apple_with_a_one_time_state(): void
    {
        $res = $this->get('/api/v1/auth/apple/redirect?popup=1');

        $location = $res->headers->get('Location');
        $this->assertStringStartsWith('https://appleid.apple.com/auth/authorize?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame(self::SERVICES_ID, $query['client_id']);
        $this->assertSame('form_post', $query['response_mode']);
        $this->assertSame('code id_token', $query['response_type']);
        $this->assertSame('name email', $query['scope']);

        $stored = Cache::get('apple_web_state:'.$query['state']);
        $this->assertSame($query['nonce'], $stored['nonce']);
        $this->assertTrue($stored['popup']);
    }

    public function test_apple_redirect_without_services_id_explains_instead_of_breaking(): void
    {
        config(['services.apple.services_id' => null]);

        $location = $this->get('/api/v1/auth/apple/redirect')->headers->get('Location');

        $this->assertStringStartsWith('https://luilaykhao.test/login?', $location);
        $this->assertStringContainsString('error=social_auth_failed', $location);
    }

    public function test_apple_callback_creates_an_account_and_returns_to_the_spa(): void
    {
        [$state, $nonce] = $this->startAppleLogin(popup: true);
        $idToken = $this->appleIdToken(['sub' => 'apple-sub-1', 'email' => 'fan@icloud.com', 'nonce' => $nonce]);

        $res = $this->post('/api/v1/auth/apple/callback', [
            'state' => $state,
            'code' => 'unused',
            'id_token' => $idToken,
            'user' => json_encode(['name' => ['firstName' => 'สมหญิง', 'lastName' => 'ใจดี']]),
        ]);

        $location = $res->headers->get('Location');
        $this->assertStringStartsWith('https://luilaykhao.test/auth/social/callback?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertNotEmpty($query['token']);
        $this->assertSame('1', $query['popup']);

        $user = User::where('social_provider', 'apple')->where('social_id', 'apple-sub-1')->firstOrFail();
        $this->assertSame('fan@icloud.com', $user->email);
        $this->assertSame('สมหญิง ใจดี', $user->name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('customer'));

        // โทเคนเว็บ ไม่ใช่แอป — หมดอายุตามรอบของเว็บ
        $this->assertSame('web', $user->tokens()->latest('id')->first()->name);
    }

    public function test_apple_callback_in_cookie_mode_sends_a_one_time_code_not_the_token(): void
    {
        [$state, $nonce] = $this->startAppleLogin(cookie: true);
        $idToken = $this->appleIdToken(['sub' => 'apple-sub-c', 'email' => 'cookie@icloud.com', 'nonce' => $nonce]);

        $location = $this->post('/api/v1/auth/apple/callback', ['state' => $state, 'id_token' => $idToken])
            ->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);

        // ไม่มี token และไม่มีโปรไฟล์ใน URL — มีแค่โค้ดที่แลกได้ครั้งเดียว
        $this->assertArrayNotHasKey('token', $query);
        $this->assertArrayNotHasKey('user', $query);
        $this->assertNotEmpty($query['code']);

        $this->withHeaders(['X-Client' => 'web', 'X-Auth-Mode' => 'cookie'])
            ->postJson('/api/v1/auth/web-session', ['code' => $query['code']])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'cookie@icloud.com')
            ->assertCookie(WebAuthCookie::NAME, null, false);
    }

    public function test_apple_on_the_web_reaches_the_account_made_in_the_app(): void
    {
        $appUser = User::factory()->create([
            'email' => 'apple_appsub@privaterelay.appleid.com',
            'social_provider' => 'apple',
            'social_id' => 'app-sub',
            'password' => null,
        ]);

        [$state, $nonce] = $this->startAppleLogin();
        // ครั้งที่สองขึ้นไป Apple ไม่ส่งอีเมลมาเสมอ
        $idToken = $this->appleIdToken(['sub' => 'app-sub', 'nonce' => $nonce]);

        $this->post('/api/v1/auth/apple/callback', ['state' => $state, 'id_token' => $idToken])
            ->assertRedirect();

        $this->assertSame(1, User::where('social_provider', 'apple')->count());
        $this->assertSame(1, $appUser->tokens()->count());
    }

    public function test_apple_callback_rejects_a_wrong_nonce(): void
    {
        [$state] = $this->startAppleLogin();
        $idToken = $this->appleIdToken(['sub' => 'apple-sub-2', 'nonce' => 'someone-elses-nonce']);

        $location = $this->post('/api/v1/auth/apple/callback', ['state' => $state, 'id_token' => $idToken])
            ->headers->get('Location');

        $this->assertStringContainsString('error=social_auth_failed', $location);
        $this->assertSame(0, User::where('social_id', 'apple-sub-2')->count());
    }

    public function test_apple_callback_rejects_a_token_issued_for_another_client(): void
    {
        [$state, $nonce] = $this->startAppleLogin();
        $idToken = $this->appleIdToken(['sub' => 'apple-sub-3', 'nonce' => $nonce, 'aud' => 'com.other.web']);

        $location = $this->post('/api/v1/auth/apple/callback', ['state' => $state, 'id_token' => $idToken])
            ->headers->get('Location');

        $this->assertStringContainsString('error=social_auth_failed', $location);
    }

    public function test_apple_state_works_only_once(): void
    {
        [$state, $nonce] = $this->startAppleLogin();
        $idToken = $this->appleIdToken(['sub' => 'apple-sub-4', 'email' => 'once@icloud.com', 'nonce' => $nonce]);

        $first = $this->post('/api/v1/auth/apple/callback', ['state' => $state, 'id_token' => $idToken]);
        $this->assertStringContainsString('token=', $first->headers->get('Location'));

        $replay = $this->post('/api/v1/auth/apple/callback', ['state' => $state, 'id_token' => $idToken]);
        $this->assertStringContainsString('error=social_auth_failed', $replay->headers->get('Location'));
    }

    public function test_apple_cancel_goes_back_as_cancelled(): void
    {
        [$state] = $this->startAppleLogin(popup: true);

        $location = $this->post('/api/v1/auth/apple/callback', ['state' => $state, 'error' => 'user_cancelled_authorize'])
            ->headers->get('Location');

        $this->assertStringStartsWith('https://luilaykhao.test/auth/social/callback?', $location);
        $this->assertStringContainsString('error=social_auth_cancelled', $location);
    }

    public function test_native_app_login_still_checks_the_bundle_id(): void
    {
        $this->fakeAppleKeys();
        $idToken = $this->appleIdToken(['sub' => 'native-sub', 'aud' => self::SERVICES_ID]);

        // token ของเว็บเอามาใช้ในทางของแอปไม่ได้ และกลับกัน
        $this->postJson('/api/v1/auth/apple/native', ['identity_token' => $idToken])->assertStatus(401);

        $appToken = $this->appleIdToken(['sub' => 'native-sub', 'aud' => 'com.luilaykhao.app', 'email' => 'n@icloud.com']);
        $this->postJson('/api/v1/auth/apple/native', ['identity_token' => $appToken])->assertOk();
    }

    // ── helpers ─────────────────────────────────────────────────

    /** @return array{0: string, 1: string} state, nonce */
    private function startAppleLogin(bool $popup = false, bool $cookie = false): array
    {
        $this->fakeAppleKeys();

        $query = http_build_query(array_filter(['popup' => $popup ? 1 : null, 'cookie' => $cookie ? 1 : null]));
        $location = $this->get('/api/v1/auth/apple/redirect'.($query ? '?'.$query : ''))->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);

        return [$query['state'], $query['nonce']];
    }

    private function fakeAppleKeys(): void
    {
        $this->appleKey ??= openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = openssl_pkey_get_details($this->appleKey);

        Cache::forget('apple_public_keys');
        Http::fake([
            'appleid.apple.com/auth/keys' => Http::response(['keys' => [[
                'kty' => 'RSA',
                'kid' => 'test-kid',
                'use' => 'sig',
                'alg' => 'RS256',
                'n' => $this->b64url($details['rsa']['n']),
                'e' => $this->b64url($details['rsa']['e']),
            ]]]),
        ]);
    }

    private function appleIdToken(array $claims): string
    {
        $this->appleKey ??= openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

        $header = $this->b64url(json_encode(['alg' => 'RS256', 'kid' => 'test-kid']));
        $payload = $this->b64url(json_encode(array_merge([
            'iss' => 'https://appleid.apple.com',
            'aud' => self::SERVICES_ID,
            'exp' => time() + 600,
            'iat' => time(),
        ], $claims)));

        openssl_sign($header.'.'.$payload, $signature, $this->appleKey, OPENSSL_ALGO_SHA256);

        return $header.'.'.$payload.'.'.$this->b64url($signature);
    }

    private function b64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
