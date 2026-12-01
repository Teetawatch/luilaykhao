<?php

namespace Tests\Feature;

use App\Models\SmartNotification;
use App\Models\User;
use App\Services\Auth\QrLoginService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** สแกน QR บนคอมพิวเตอร์ด้วยแอปเพื่อเข้าสู่ระบบ (QrLoginService) */
class QrLoginTest extends TestCase
{
    use RefreshDatabase;

    private const DESKTOP_CHROME = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'web']);
        config(['app.frontend_url' => 'https://luilaykhao.test']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{id: string, secret: string, url: string, expires_in: int} */
    private function createQr(): array
    {
        return $this->withHeaders(['User-Agent' => self::DESKTOP_CHROME, 'CF-IPCountry' => 'TH'])
            ->postJson('/api/v1/auth/qr-login')
            ->assertOk()
            ->json('data');
    }

    private function poll(array $qr): array
    {
        return $this->getJson("/api/v1/auth/qr-login/{$qr['id']}?secret={$qr['secret']}")->assertOk()->json('data');
    }

    private function customer(): User
    {
        $user = User::factory()->create(['name' => 'สมชาย ใจดี']);
        $user->assignRole('customer');

        return $user;
    }

    public function test_a_new_qr_lives_thirty_seconds_and_links_to_the_app_page(): void
    {
        $qr = $this->createQr();

        $this->assertSame(30, $qr['expires_in']);
        $this->assertSame('https://luilaykhao.test/qr-login/'.$qr['id'], $qr['url']);
        $this->assertSame('pending', $this->poll($qr)['status']);

        Carbon::setTestNow(now()->addSeconds(31));
        $this->assertSame('expired', $this->poll($qr)['status']);
    }

    public function test_full_flow_scan_approve_and_the_web_gets_a_web_token_once(): void
    {
        $qr = $this->createQr();
        $user = $this->customer();
        Sanctum::actingAs($user);

        $details = $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/scan")->assertOk()->json('data');
        $this->assertSame('Chrome', $details['browser']);
        $this->assertSame('macOS', $details['os']);
        $this->assertNotEmpty($details['country']);
        $this->assertStringEndsWith('.xxx', $details['ip']);
        $this->assertArrayNotHasKey('secret_hash', $details);

        $this->assertSame('scanned', $this->poll($qr)['status']);

        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/approve")->assertOk();

        $this->app['auth']->forgetGuards();
        $result = $this->poll($qr);
        $this->assertSame('approved', $result['status']);
        $this->assertSame($user->id, $result['user']['id']);

        $token = PersonalAccessToken::findToken($result['token']);
        $this->assertSame($user->id, $token->tokenable_id);
        $this->assertSame('web', $token->name);

        // รับได้ครั้งเดียว
        $this->assertSame('expired', $this->poll($qr)['status']);

        $this->assertTrue(SmartNotification::where('user_id', $user->id)->where('type', 'login_qr_approved')->exists());
    }

    public function test_scanning_gives_more_time_than_the_thirty_second_qr(): void
    {
        $qr = $this->createQr();
        Sanctum::actingAs($this->customer());

        Carbon::setTestNow(now()->addSeconds(20));
        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/scan")->assertOk();

        // QR เดิมหมดไปแล้ว แต่คนที่สแกนทันยังอ่านหน้ายืนยันอยู่
        Carbon::setTestNow(now()->addSeconds(60));
        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/approve")->assertOk();
    }

    public function test_an_expired_qr_cannot_be_scanned(): void
    {
        $qr = $this->createQr();
        Sanctum::actingAs($this->customer());

        Carbon::setTestNow(now()->addSeconds(31));
        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/scan")->assertStatus(410);
    }

    public function test_the_qr_alone_is_not_enough_to_collect_the_token(): void
    {
        // คนที่ถ่ายรูป QR ได้ id ไป แต่ไม่มี secret ของหน้าเว็บ
        $qr = $this->createQr();
        Sanctum::actingAs($this->customer());
        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/scan")->assertOk();
        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/approve")->assertOk();

        $this->getJson("/api/v1/auth/qr-login/{$qr['id']}?secret=guess")
            ->assertOk()
            ->assertJsonPath('data.status', 'expired')
            ->assertJsonMissingPath('data.token');

        // หน้าเว็บจริงยังรับได้
        $this->assertSame('approved', $this->poll($qr)['status']);
    }

    public function test_only_the_person_who_scanned_can_approve(): void
    {
        $qr = $this->createQr();
        Sanctum::actingAs($this->customer());
        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/scan")->assertOk();

        $other = $this->customer();
        Sanctum::actingAs($other);
        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/scan")->assertStatus(410);
        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/approve")->assertStatus(410);
    }

    public function test_approve_without_scanning_first_is_refused(): void
    {
        $qr = $this->createQr();
        Sanctum::actingAs($this->customer());

        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/approve")->assertStatus(410);
        $this->assertSame('pending', $this->poll($qr)['status']);
    }

    public function test_deny_tells_the_web_and_issues_nothing(): void
    {
        $qr = $this->createQr();
        $user = $this->customer();
        Sanctum::actingAs($user);
        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/scan")->assertOk();

        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/deny")->assertOk();

        $this->assertSame('denied', $this->poll($qr)['status']);
        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/approve")->assertStatus(410);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_scan_needs_a_signed_in_app(): void
    {
        $qr = $this->createQr();

        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/scan")->assertUnauthorized();
    }

    public function test_rescanning_on_the_same_phone_reopens_the_confirmation(): void
    {
        $qr = $this->createQr();
        Sanctum::actingAs($this->customer());

        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/scan")->assertOk();
        $this->postJson("/api/v1/auth/qr-login/{$qr['id']}/scan")->assertOk();
    }

    public function test_malformed_ids_are_just_expired(): void
    {
        $this->getJson('/api/v1/auth/qr-login/not-a-real-id?secret=x')
            ->assertOk()
            ->assertJsonPath('data.status', 'expired');
    }

    public function test_device_names_from_user_agents(): void
    {
        $this->assertSame('Edge', QrLoginService::browserOf('Mozilla/5.0 (Windows NT 10.0) Chrome/131.0 Safari/537.36 Edg/131.0'));
        $this->assertSame('Windows', QrLoginService::osOf('Mozilla/5.0 (Windows NT 10.0) Chrome/131.0 Safari/537.36 Edg/131.0'));
        $this->assertSame('Safari', QrLoginService::browserOf('Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 Version/17.0 Safari/605.1.15'));
        $this->assertSame('Firefox', QrLoginService::browserOf('Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0'));
        $this->assertSame('Linux', QrLoginService::osOf('Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0'));
    }

    public function test_the_app_link_is_registered_for_universal_links(): void
    {
        config(['app.ios_app_id' => 'TEAM.com.luilaykhao.app']);

        $paths = $this->get('/.well-known/apple-app-site-association')->json('applinks.details.0.paths');

        $this->assertContains('/qr-login/*', $paths);
    }
}
