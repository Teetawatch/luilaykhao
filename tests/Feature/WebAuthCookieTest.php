<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ClientChannel;
use App\Support\WebAuthCookie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

/**
 * เว็บเก็บ token ไว้ใน cookie HttpOnly (WebAuthCookie + UseWebAuthCookie) แทน localStorage
 * สคริปต์แปลกปลอมในหน้าเว็บจึงอ่าน token ไปใช้ที่อื่นไม่ได้ ส่วนแอปและ LIFF ใช้ Bearer เหมือนเดิม
 */
class WebAuthCookieTest extends TestCase
{
    use RefreshDatabase;

    private const WEB = ['X-Client' => 'web', 'X-Auth-Mode' => 'cookie'];

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'web']);
        User::factory()->create([
            'email' => 'traveller@example.com',
            'password' => Hash::make('secret-pass'),
        ]);
    }

    private function login(array $headers): TestResponse
    {
        return $this->withHeaders($headers)->postJson('/api/v1/auth/login', [
            'email' => 'traveller@example.com',
            'password' => 'secret-pass',
        ])->assertOk();
    }

    private function cookieFrom(TestResponse $response): ?Cookie
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === WebAuthCookie::NAME) {
                return $cookie;
            }
        }

        return null;
    }

    /** request ใหม่แบบเบราว์เซอร์ — ล้าง guard ที่จำผู้ใช้ไว้จาก request ก่อน */
    private function fresh(): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->withCredentials = false;

        return $this;
    }

    public function test_web_login_puts_the_token_in_an_http_only_cookie_not_the_body(): void
    {
        $response = $this->login(self::WEB);

        $this->assertNull($response->json('data.token'));
        $this->assertSame('traveller@example.com', $response->json('data.user.email'));

        $cookie = $this->cookieFrom($response);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
        $this->assertSame('/', $cookie->getPath());

        $token = PersonalAccessToken::findToken($cookie->getValue());
        $this->assertSame(ClientChannel::WEB, $token->name);
    }

    public function test_the_cookie_signs_in_web_requests(): void
    {
        $value = $this->cookieFrom($this->login(self::WEB))->getValue();

        $this->fresh()
            ->withCredentials()->withUnencryptedCookie(WebAuthCookie::NAME, $value)
            ->withHeaders(['X-Client' => 'web', 'X-Signed-In' => '1'])
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'traveller@example.com');
    }

    public function test_the_cookie_is_ignored_without_the_web_client_header(): void
    {
        // คำขอจากเว็บอื่น (CSRF) ใส่ header นี้ไม่ได้ถ้าไม่ผ่าน CORS preflight
        $value = $this->cookieFrom($this->login(self::WEB))->getValue();

        $this->fresh()
            ->withCredentials()->withUnencryptedCookie(WebAuthCookie::NAME, $value)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401);
    }

    public function test_after_signing_out_locally_a_leftover_cookie_no_longer_signs_in(): void
    {
        // กดออกจากระบบตอนเน็ตหลุด: เซิร์ฟเวอร์ไม่ได้ลบ cookie แต่หน้าเว็บหยุดส่ง X-Signed-In
        $value = $this->cookieFrom($this->login(self::WEB))->getValue();

        $this->fresh()
            ->withCredentials()->withUnencryptedCookie(WebAuthCookie::NAME, $value)
            ->withHeaders(['X-Client' => 'web'])
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401);
    }

    public function test_a_broken_bearer_from_an_old_tab_falls_back_to_the_cookie(): void
    {
        $value = $this->cookieFrom($this->login(self::WEB))->getValue();

        $this->fresh()
            ->withCredentials()->withUnencryptedCookie(WebAuthCookie::NAME, $value)
            ->withHeaders(['X-Client' => 'web', 'X-Signed-In' => '1', 'Authorization' => 'Bearer undefined'])
            ->getJson('/api/v1/auth/me')
            ->assertOk();
    }

    public function test_logout_deletes_the_token_and_clears_the_cookie(): void
    {
        $value = $this->cookieFrom($this->login(self::WEB))->getValue();

        $response = $this->fresh()
            ->withCredentials()->withUnencryptedCookie(WebAuthCookie::NAME, $value)
            ->withHeaders(['X-Client' => 'web', 'X-Signed-In' => '1'])
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertNull(PersonalAccessToken::findToken($value));
        $this->assertTrue($this->cookieFrom($response)->isCleared());
    }

    public function test_a_dead_cookie_is_cleared_on_401(): void
    {
        $value = $this->cookieFrom($this->login(self::WEB))->getValue();
        PersonalAccessToken::findToken($value)->forceFill(['expires_at' => now()->subMinute()])->save();

        $response = $this->fresh()
            ->withCredentials()->withUnencryptedCookie(WebAuthCookie::NAME, $value)
            ->withHeaders(['X-Client' => 'web', 'X-Signed-In' => '1'])
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401);

        $this->assertTrue($this->cookieFrom($response)->isCleared());
    }

    public function test_a_wrong_password_does_not_clear_a_live_cookie(): void
    {
        $value = $this->cookieFrom($this->login(self::WEB))->getValue();

        $response = $this->fresh()
            ->withCredentials()->withUnencryptedCookie(WebAuthCookie::NAME, $value)
            ->withHeaders(self::WEB + ['X-Signed-In' => '1'])
            ->postJson('/api/v1/auth/login', ['email' => 'traveller@example.com', 'password' => 'nope-nope'])
            ->assertStatus(401);

        $this->assertNull($this->cookieFrom($response));
    }

    public function test_web_without_cookie_mode_and_apps_still_get_the_token_in_the_body(): void
    {
        foreach ([['X-Client' => 'web'], ['X-Client' => 'app'], ['X-Client' => 'liff'], []] as $headers) {
            $response = $this->fresh()->login($headers);

            $this->assertNotEmpty($response->json('data.token'), json_encode($headers));
            $this->assertNull($this->cookieFrom($response), json_encode($headers));
        }
    }

    public function test_an_old_local_storage_token_moves_into_the_cookie(): void
    {
        $plain = ClientChannel::issueToken(User::first(), ClientChannel::WEB);

        $response = $this->fresh()
            ->withHeaders(self::WEB + ['Authorization' => 'Bearer '.$plain])
            ->postJson('/api/v1/auth/web-session')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'traveller@example.com');

        $this->assertSame($plain, $this->cookieFrom($response)->getValue());
    }

    public function test_app_tokens_never_move_into_a_browser_cookie(): void
    {
        $plain = ClientChannel::issueToken(User::first(), ClientChannel::APP);

        $response = $this->fresh()
            ->withHeaders(self::WEB + ['Authorization' => 'Bearer '.$plain])
            ->postJson('/api/v1/auth/web-session')
            ->assertStatus(401);

        $this->assertNull($this->cookieFrom($response));
    }

    public function test_a_social_login_code_works_once(): void
    {
        $plain = ClientChannel::issueToken(User::first(), ClientChannel::WEB);
        $code = WebAuthCookie::stash($plain);

        $first = $this->fresh()->withHeaders(self::WEB)->postJson('/api/v1/auth/web-session', ['code' => $code])->assertOk();
        $this->assertSame($plain, $this->cookieFrom($first)->getValue());

        $this->fresh()->withHeaders(self::WEB)->postJson('/api/v1/auth/web-session', ['code' => $code])->assertStatus(401);
        $this->fresh()->withHeaders(self::WEB)->postJson('/api/v1/auth/web-session', ['code' => 'made-up'])->assertStatus(401);
    }

    public function test_social_redirect_in_cookie_mode_returns_a_code_instead_of_the_token(): void
    {
        config(['app.frontend_url' => 'https://luilaykhao.test']);
        $state = rtrim(strtr(base64_encode(json_encode(['nonce' => 'x', 'cookie' => true])), '+/', '-_'), '=');

        // ผู้ให้บริการตอบ error ก็ยังกลับหน้าเดิมแบบไม่มี token — ส่วนทางสำเร็จทดสอบผ่าน Apple
        // (WebAuthModalTest) เพราะ Google/LINE ต้องคุยกับเซิร์ฟเวอร์ภายนอก
        $location = $this->get('/api/v1/auth/google/callback?error=access_denied&state='.$state)->headers->get('Location');
        $this->assertStringNotContainsString('token=', $location);
    }

    public function test_password_reset_clears_the_cookie(): void
    {
        $user = User::first();
        $resetToken = Password::createToken($user);

        $response = $this->fresh()->withHeaders(self::WEB)->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $resetToken,
            'password' => 'brand-new-pass-1',
            'password_confirmation' => 'brand-new-pass-1',
        ])->assertOk();

        $this->assertTrue($this->cookieFrom($response)->isCleared());
    }
}
