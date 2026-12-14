<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Partner;
use App\Models\PartnerAttribution;
use App\Models\PartnerAuditLog;
use App\Models\PartnerCommission;
use App\Models\PartnerLinkEvent;
use App\Models\PartnerRewardBudget;
use App\Models\PartnerRewardEvent;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\PartnerRewardService;
use App\Services\PartnerService;
use App\Services\WishlistService;
use App\Support\PartnerRewardSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Creator Partner เฟส 1 — คลิกคุณภาพ, งบ/เพดาน, ความเสี่ยง, ยอดรอโอน, ลิงก์สั้น /go/
 */
class PartnerActivityRewardTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('operator', 'web');
        Role::findOrCreate('finance', 'web');
        config(['app.frontend_url' => 'https://luilaykhao.test']);

        PartnerRewardSettings::save(['click_enabled' => true]);
    }

    private function partner(string $code = 'FRIEND1'): Partner
    {
        return Partner::create([
            'user_id' => User::factory()->create()->id,
            'code' => $code,
            'display_name' => 'เพจ '.$code,
            'commission_type' => Partner::TYPE_PERCENT,
            'commission_rate' => 10,
            'status' => Partner::STATUS_ACTIVE,
        ]);
    }

    private function trip(string $slug = 'doi-luang'): Trip
    {
        $trip = Trip::create([
            'title' => 'ทริป '.$slug,
            'slug' => $slug,
            'type' => 'trekking',
            'location' => 'เชียงใหม่',
            'difficulty' => 'easy',
            'duration_days' => 2,
            'max_participants' => 10,
            'price_per_person' => 2000,
            'status' => 'active',
        ]);

        TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now('Asia/Bangkok')->addDays(30)->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDays(31)->toDateString(),
            'total_seats' => 10,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);

        return $trip;
    }

    /** เปิดลิงก์ → click_id */
    private function open(string $code = 'FRIEND1', string $visitor = 'visitor-aaaa', ?User $as = null, string $ip = '203.0.113.5', string $ua = self::CHROME, ?string $link = null): ?string
    {
        $request = $as ? $this->actingAs($as, 'sanctum') : $this;

        return $request->withHeaders(['User-Agent' => $ua])
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/v1/partners/click', array_filter(['code' => $code, 'visitor_id' => $visitor, 'link' => $link]))
            ->assertOk()
            ->json('data.click_id');
    }

    private function engage(?string $clickId, string $trip = 'doi-luang', array $extra = [], ?User $as = null)
    {
        $request = $as ? $this->actingAs($as, 'sanctum') : $this;

        return $request->withHeaders(['User-Agent' => self::CHROME])->postJson('/api/v1/partners/engage', array_merge([
            'click_id' => (string) $clickId,
            'trip' => $trip,
            'active_seconds' => 20,
            'interactions' => 4,
        ], $extra))->assertOk();
    }

    /** เปิดลิงก์ อยู่หน้าทริปครบเวลา แล้วส่งสัญญาณ */
    private function qualifiedVisit(string $code = 'FRIEND1', string $visitor = 'visitor-aaaa', string $trip = 'doi-luang', string $ip = '203.0.113.5'): void
    {
        $clickId = $this->open($code, $visitor, ip: $ip);
        $this->travel(16)->seconds();
        $this->engage($clickId, $trip);
    }

    // ── ขั้นของคลิก ────────────────────────────────────────────────

    public function test_a_real_visit_becomes_a_rewarded_click_only_after_the_active_time(): void
    {
        $partner = $this->partner();
        $this->trip();

        $clickId = $this->open();
        $this->assertNotNull($clickId);

        // ยังไม่ครบ 15 วินาทีตามนาฬิกาเซิร์ฟเวอร์ (แม้เครื่องจะบอกว่าครบ) — ยังไม่ตัดสิน
        $this->engage($clickId)->assertJsonPath('data.done', false);
        $this->assertNull(PartnerLinkEvent::first()->quality);

        $this->travel(16)->seconds();
        // ไม่มีการเลื่อน/แตะ — ยังไม่ตัดสิน
        $this->engage($clickId, extra: ['interactions' => 0])->assertJsonPath('data.done', false);

        $this->engage($clickId)->assertJsonPath('data.done', true);

        $event = PartnerLinkEvent::first();
        $this->assertSame(PartnerLinkEvent::QUALITY_REWARDED, $event->quality);
        $reward = PartnerRewardEvent::sole();
        $this->assertSame(5, $reward->amount_satang);
        $this->assertSame(PartnerRewardEvent::STATUS_PENDING, $reward->status);
        $this->assertSame($partner->id, $reward->partner_id);
        $this->assertSame(5, PartnerRewardBudget::sole()->spent_satang);

        $stats = $this->actingAs($partner->user, 'sanctum')->getJson('/api/v1/partner/stats')->json('data.clicks_detail');
        $this->assertSame(1, $stats['unique']);
        $this->assertSame(1, $stats['qualified']);
        $this->assertSame(1, $stats['rewarded']);
    }

    public function test_refreshing_and_resending_never_pays_twice(): void
    {
        $this->partner();
        $this->trip();

        $first = $this->open();
        $this->travel(16)->seconds();
        $this->engage($first);
        // ส่งซ้ำด้วย click_id เดิม + refresh หน้า (click_id ใหม่ แถวเดิม)
        $this->engage($first);
        $second = $this->open();
        $this->travel(16)->seconds();
        $this->engage($second);

        $this->assertSame(2, PartnerLinkEvent::sole()->hits);
        $this->assertSame(1, PartnerRewardEvent::count());
        $this->assertSame(5, PartnerRewardBudget::sole()->spent_satang);
    }

    public function test_the_partner_clicking_their_own_link_is_rejected(): void
    {
        $partner = $this->partner();
        $this->trip();

        $clickId = $this->open(as: $partner->user);
        $this->travel(16)->seconds();
        $this->engage($clickId, as: $partner->user);

        $this->assertSame(PartnerLinkEvent::QUALITY_REJECTED, PartnerLinkEvent::first()->quality);
        $this->assertSame('self', PartnerLinkEvent::first()->quality_note);
        $this->assertSame(0, PartnerRewardEvent::count());
    }

    public function test_bots_previews_and_automated_browsers_earn_nothing(): void
    {
        $this->partner();
        $this->trip();

        // บอท/พรีวิวไม่ได้ click_id เลย
        $this->assertNull($this->open(ua: 'curl/8.0'));
        $this->assertNull($this->open(ua: 'facebookexternalhit/1.1;line-poker/1.0'));

        $clickId = $this->open();
        $this->travel(16)->seconds();
        $this->engage($clickId, extra: ['webdriver' => true]);

        $this->assertSame('automation', PartnerLinkEvent::where('kind', 'click')->sole()->quality_note);
        $this->assertSame(0, PartnerRewardEvent::count());
    }

    public function test_one_visitor_one_trip_pays_once_a_day_whichever_partner_sent_them(): void
    {
        $this->partner('FRIEND1');
        $this->partner('OTHER2');
        $this->trip();

        $this->qualifiedVisit('FRIEND1');
        $this->qualifiedVisit('OTHER2');

        $this->assertSame(1, PartnerRewardEvent::count());
        $second = PartnerLinkEvent::whereHas('partner', fn ($q) => $q->where('code', 'OTHER2'))->sole();
        $this->assertSame(PartnerLinkEvent::QUALITY_QUALIFIED, $second->quality);
        $this->assertSame(PartnerRewardService::NOTE_REPEAT, $second->quality_note);
    }

    // ── เพดาน / งบ ─────────────────────────────────────────────────

    public function test_daily_cap_per_partner_stops_new_click_rewards(): void
    {
        PartnerRewardSettings::save(['click_daily_max_count' => 2]);
        $this->partner();
        $this->trip();

        foreach (['visitor-a1', 'visitor-a2', 'visitor-a3'] as $i => $visitor) {
            $this->qualifiedVisit(visitor: $visitor, ip: '203.0.113.'.(10 + $i));
        }

        $this->assertSame(2, PartnerRewardEvent::count());
        $this->assertSame(PartnerRewardService::NOTE_DAILY_CAP, PartnerLinkEvent::latest('id')->first()->quality_note);
    }

    public function test_the_monthly_budget_is_never_exceeded_and_commissions_keep_working(): void
    {
        PartnerRewardSettings::save(['monthly_budget' => 0.10]);
        $this->partner();
        $this->trip();

        foreach (['visitor-b1', 'visitor-b2', 'visitor-b3'] as $i => $visitor) {
            $this->qualifiedVisit(visitor: $visitor, ip: '203.0.113.'.(20 + $i));
        }

        $this->assertSame(2, PartnerRewardEvent::count());
        $this->assertSame(10, PartnerRewardBudget::sole()->spent_satang);
        $this->assertSame(PartnerRewardService::NOTE_BUDGET, PartnerLinkEvent::latest('id')->first()->quality_note);
        $this->assertTrue(app(PartnerRewardService::class)->budgetExhausted());
    }

    public function test_switching_click_rewards_off_still_measures_quality_without_paying(): void
    {
        PartnerRewardSettings::save(['click_enabled' => false]);
        $partner = $this->partner();
        $this->trip();

        $this->qualifiedVisit();
        $this->assertSame(PartnerLinkEvent::QUALITY_QUALIFIED, PartnerLinkEvent::first()->quality);
        $this->assertSame(0, PartnerRewardEvent::count());

        // ปิดรายคน
        PartnerRewardSettings::save(['click_enabled' => true]);
        $partner->update(['click_rewards_enabled' => false]);
        $this->qualifiedVisit(visitor: 'visitor-off2', ip: '203.0.113.99');
        $this->assertSame(PartnerRewardService::NOTE_PARTNER_OFF, PartnerLinkEvent::latest('id')->first()->quality_note);
        $this->assertSame(0, PartnerRewardEvent::count());
    }

    public function test_the_pilot_end_date_stops_click_rewards(): void
    {
        PartnerRewardSettings::save(['pilot_ends_on' => now('Asia/Bangkok')->subDay()->toDateString()]);
        $this->partner();
        $this->trip();

        $this->qualifiedVisit();

        $this->assertSame(0, PartnerRewardEvent::count());
    }

    // ── ความเสี่ยง ────────────────────────────────────────────────

    public function test_risky_traffic_is_held_for_review_and_rejection_returns_the_budget(): void
    {
        PartnerRewardSettings::save(['hold_risk_score' => 30]);
        $partner = $this->partner();
        $this->trip();
        $this->trip('khao-yai');
        $this->trip('phu-kradueng');

        // IP + เบราว์เซอร์เดียวกัน เลขเครื่องเปลี่ยนไปเรื่อย ๆ (ล้างข้อมูลแล้วกดใหม่)
        $this->qualifiedVisit(visitor: 'rotate-0001', trip: 'doi-luang');
        $this->qualifiedVisit(visitor: 'rotate-0002', trip: 'khao-yai');
        $this->qualifiedVisit(visitor: 'rotate-0003', trip: 'phu-kradueng');

        $held = PartnerRewardEvent::where('status', PartnerRewardEvent::STATUS_HELD)->latest('id')->firstOrFail();
        $this->assertContains('device_id_rotation', $held->risk_reasons);
        $this->assertSame(PartnerLinkEvent::QUALITY_REVIEW, PartnerLinkEvent::find($held->partner_link_event_id)->quality);
        $spentBefore = PartnerRewardBudget::sole()->spent_satang;

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $operator = User::factory()->create();
        $operator->assignRole('operator');
        $this->actingAs($operator, 'sanctum')
            ->postJson('/api/v1/admin/partner-rewards/events/'.$held->id.'/reject', ['reason' => 'x'])
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/partner-rewards/events/'.$held->id.'/reject', ['reason' => 'คลิกปั่นจากเครื่องเดียว'])
            ->assertOk();

        $this->assertSame(PartnerRewardEvent::STATUS_REJECTED, $held->fresh()->status);
        $this->assertSame($spentBefore - 5, PartnerRewardBudget::sole()->spent_satang);
        $this->assertSame(PartnerLinkEvent::QUALITY_REJECTED, PartnerLinkEvent::find($held->partner_link_event_id)->quality);
        $this->assertTrue(PartnerAuditLog::where('action', 'reward_rejected')->where('partner_id', $partner->id)->exists());
    }

    // ── ครบช่วงตรวจสอบ → ยอดรอโอน ──────────────────────────────

    public function test_validated_rewards_become_one_approved_row_per_day_at_the_rate_they_were_earned(): void
    {
        $partner = $this->partner();
        $this->trip();
        $this->trip('khao-yai');

        $this->qualifiedVisit(visitor: 'visitor-v1', trip: 'doi-luang', ip: '198.51.100.1');
        $this->qualifiedVisit(visitor: 'visitor-v2', trip: 'khao-yai', ip: '198.51.100.2');

        // แอดมินขึ้นค่าคลิกทีหลัง — ของเดิมไม่เปลี่ยน
        PartnerRewardSettings::save(['click_reward' => 1]);

        $service = app(PartnerRewardService::class);
        $this->assertSame(0, $service->validateDue()['approved']);

        $this->travel(16)->days();
        $result = $service->validateDue();
        $this->assertSame(2, $result['approved']);
        $this->assertSame(0, $service->validateDue()['approved']);

        $row = PartnerCommission::where('type', PartnerCommission::TYPE_CLICK)->sole();
        $this->assertSame(PartnerCommission::STATUS_APPROVED, $row->status);
        $this->assertSame('0.10', $row->amount);
        $this->assertSame(2, $row->seats);
        $this->assertSame(2, PartnerRewardEvent::where('partner_commission_id', $row->id)->count());

        // ไหลเข้าการโอนเดิม
        $admin = User::factory()->create();
        $payout = app(PartnerService::class)->recordPayout($partner, $admin, []);
        $this->assertSame('0.10', $payout->amount);
        $this->assertSame(PartnerCommission::STATUS_PAID, $row->fresh()->status);
    }

    // ── หัวใจ (ปิดเป็นค่าตั้งต้น) ──────────────────────────────────

    public function test_favorite_rewards_are_off_by_default_and_need_the_heart_to_stay(): void
    {
        $partner = $this->partner();
        $trip = $this->trip();
        $customer = User::factory()->create();
        $this->open(as: $customer);
        $this->assertSame($partner->id, PartnerAttribution::where('user_id', $customer->id)->value('partner_id'));

        app(WishlistService::class)->add($customer, $trip);
        $this->assertSame(0, PartnerRewardEvent::count());

        PartnerRewardSettings::save(['favorite_enabled' => true]);
        $other = $this->trip('khao-yai');
        app(WishlistService::class)->add($customer, $other);
        $reward = PartnerRewardEvent::where('kind', 'favorite')->sole();
        $this->assertSame(10, $reward->amount_satang);

        app(WishlistService::class)->remove($customer, $other);
        $this->travel(16)->days();
        $result = app(PartnerRewardService::class)->validateDue();
        $this->assertSame(1, $result['rejected']);
        $this->assertSame(PartnerRewardEvent::STATUS_REJECTED, $reward->fresh()->status);
    }

    // ── ผูกการจองตามบัญชี ────────────────────────────────────────

    public function test_a_signed_in_click_attributes_a_booking_made_without_the_code(): void
    {
        $partner = $this->partner();
        $trip = $this->trip();
        $customer = User::factory()->create();
        $this->open(as: $customer);

        $response = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/bookings', [
            'schedule_id' => $trip->schedules()->first()->id,
            'passengers' => [[
                'title' => 'นาย',
                'name' => 'ผู้เดินทาง ทดสอบ',
                'nickname' => 'ทด',
                'id_card' => '1234567890121',
                'phone' => '0812345678',
                'blood_group' => 'O',
                'halal_food' => false,
                'emergency_contact' => 'แม่',
                'emergency_phone' => '0898765432',
            ]],
        ])->assertCreated();

        $booking = Booking::where('booking_ref', $response->json('data.booking_ref'))->firstOrFail();
        $this->assertSame($partner->id, $booking->partner_id);
    }

    /**
     * ลูกค้ากดลิงก์ (ล็อกอินอยู่) แล้วมาจองอีกเครื่อง/ในแอป — หน้าจองถาม partners/check โดยไม่ส่งรหัส
     * แล้วโชว์ "แนะนำโดย …" แทนช่องให้กรอกรหัสซ้ำ (เจ้าของ 2026-12-14: "ซ้ำซ้อน")
     */
    public function test_the_booking_form_learns_the_referrer_from_the_account(): void
    {
        $partner = $this->partner();
        $customer = User::factory()->create();

        // ยังไม่เคยกดลิงก์ = ไม่มีใครแนะนำ (หน้าจองโชว์ลิงก์เล็ก "มีรหัสผู้แนะนำ?")
        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/partners/check')
            ->assertOk()->assertJsonPath('data.valid', false);
        $this->getJson('/api/v1/partners/check')->assertJsonPath('data.valid', false);

        $this->open(as: $customer);

        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/partners/check')
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.code', 'FRIEND1')
            ->assertJsonPath('data.display_name', 'เพจ FRIEND1')
            ->assertJsonPath('data.source', 'account');

        // รหัสที่ส่งมาชนะบัญชี · รหัสใช้ไม่ได้ = ตกไปที่บัญชี
        $this->partner('OTHER2');
        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/partners/check?code=other2')
            ->assertJsonPath('data.code', 'OTHER2')->assertJsonPath('data.source', 'code');
        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/partners/check?code=nope')
            ->assertJsonPath('data.code', 'FRIEND1')->assertJsonPath('data.source', 'account');

        // โค้ดของตัวเองไม่นับ
        $this->actingAs($partner->user, 'sanctum')->getJson('/api/v1/partners/check?code=friend1')
            ->assertJsonPath('data.valid', false);
    }

    public function test_a_stale_code_on_the_device_falls_back_to_the_accounts_link(): void
    {
        $partner = $this->partner();
        $stale = $this->partner('PAUSED1');
        $stale->update(['status' => Partner::STATUS_PAUSED]);
        $trip = $this->trip();
        $customer = User::factory()->create();
        $this->open(as: $customer);

        $response = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/bookings', [
            'schedule_id' => $trip->schedules()->first()->id,
            'partner_code' => 'PAUSED1',
            'passengers' => [[
                'title' => 'นาย',
                'name' => 'ผู้เดินทาง ทดสอบ',
                'nickname' => 'ทด',
                'id_card' => '1234567890121',
                'phone' => '0812345678',
                'blood_group' => 'O',
                'halal_food' => false,
                'emergency_contact' => 'แม่',
                'emergency_phone' => '0898765432',
            ]],
        ])->assertCreated();

        $booking = Booking::where('booking_ref', $response->json('data.booking_ref'))->firstOrFail();
        $this->assertSame($partner->id, $booking->partner_id);
    }

    // ── ลิงก์สั้น / UTM ───────────────────────────────────────────

    public function test_short_links_redirect_with_utm_and_count_previews(): void
    {
        $partner = $this->partner();
        $this->trip();

        $res = $this->actingAs($partner->user, 'sanctum')->postJson('/api/v1/partner/links', [
            'url' => '/trips/doi-luang',
            'label' => 'TikTok',
            'utm_source' => 'TikTok',
            'utm_medium' => 'social video',
        ])->assertCreated();
        $token = $res->json('data.short_url');
        $this->assertStringEndsWith('/go/'.basename($token), $token);
        $token = basename($token);

        $this->get('/go/'.$token)
            ->assertRedirect('https://luilaykhao.test/trips/doi-luang?partner=FRIEND1&pl='.$token.'&utm_source=tiktok&utm_medium=social_video');
        $this->get('/go/nope1234')->assertRedirect('https://luilaykhao.test/');

        $this->withHeaders(['User-Agent' => 'facebookexternalhit/1.1;line-poker/1.0'])->get('/go/'.$token);
        $this->assertSame('line', PartnerLinkEvent::where('kind', 'preview')->sole()->platform);

        $this->getJson('/api/v1/partners/go/'.$token)
            ->assertOk()
            ->assertJsonPath('data.code', 'FRIEND1')
            ->assertJsonPath('data.trip_slug', 'doi-luang');
    }

    public function test_universal_links_only_claim_go_paths_once_switched_on(): void
    {
        config(['app.ios_app_id' => 'TEAM.com.luilaykhao.app']);

        $paths = fn () => $this->getJson('/.well-known/apple-app-site-association')->json('applinks.details.0.paths');
        $this->assertNotContains('/go/*', $paths());

        config(['app.partner_go_opens_app' => true]);
        $this->assertContains('/go/*', $paths());
    }

    // ── หลังบ้าน ───────────────────────────────────────────────────

    public function test_only_admin_or_finance_change_the_numbers_and_changes_are_logged(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('operator');
        $finance = User::factory()->create();
        $finance->assignRole(['operator', 'finance']);

        $this->actingAs($operator, 'sanctum')->getJson('/api/v1/admin/partner-rewards')
            ->assertOk()
            ->assertJsonPath('data.settings.click_daily_max_count', 100);
        $this->actingAs($operator, 'sanctum')->putJson('/api/v1/admin/partner-rewards/settings', ['click_reward' => 1])
            ->assertForbidden();

        $this->actingAs($finance, 'sanctum')->putJson('/api/v1/admin/partner-rewards/settings', ['monthly_budget' => 5000])
            ->assertOk()
            ->assertJsonPath('data.budget.budget', 5000);

        $this->assertSame(5000, PartnerRewardSettings::get('monthly_budget'));
        $this->assertTrue(PartnerAuditLog::where('action', 'reward_settings_updated')->exists());
    }
}
