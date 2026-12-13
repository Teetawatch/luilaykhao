<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Partner;
use App\Models\PartnerLink;
use App\Models\PartnerLinkEvent;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\PartnerLinkTracker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ติดตามลิงก์พาร์ทเนอร์ — แชร์จริงไหม มีคนกดจริงไหม จองจากลิงก์จริงไหม
 */
class PartnerLinkTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

    private const LINE_APP = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Safari Line/14.20.0';

    private const FB_APP = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [FBAN/FBIOS;FBAV/480.0.0.0]';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('operator', 'web');
        config(['app.frontend_url' => 'https://luilaykhao.test']);
    }

    private function partner(): Partner
    {
        return Partner::create([
            'user_id' => User::factory()->create()->id,
            'code' => 'FRIEND1',
            'display_name' => 'เพจเที่ยวป่า',
            'commission_type' => Partner::TYPE_PERCENT,
            'commission_rate' => 10,
            'status' => Partner::STATUS_ACTIVE,
        ]);
    }

    private function makeSchedule(): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'ดอยหลวงเชียงดาว',
            'slug' => 'doi-luang',
            'type' => 'trekking',
            'location' => 'เชียงใหม่',
            'difficulty' => 'easy',
            'duration_days' => 2,
            'max_participants' => 10,
            'price_per_person' => 2000,
            'status' => 'active',
        ]);

        return TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now('Asia/Bangkok')->addDays(30)->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDays(31)->toDateString(),
            'total_seats' => 10,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
    }

    private function click(array $body = [], string $ua = self::CHROME, ?User $as = null, string $ip = '203.0.113.5')
    {
        $request = $as ? $this->actingAs($as, 'sanctum') : $this;

        return $request->withHeaders(['User-Agent' => $ua])
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/v1/partners/click', array_merge(['code' => 'FRIEND1', 'visitor_id' => 'visitor-aaaa'], $body));
    }

    private function bookWithLink(TripSchedule $schedule, ?string $linkToken, string $source = 'link'): Booking
    {
        $response = $this->actingAs(User::factory()->create(), 'sanctum')->postJson('/api/v1/bookings', [
            'schedule_id' => $schedule->id,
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
            'partner_code' => 'FRIEND1',
            'partner_source' => $source,
            'partner_link' => $linkToken,
        ]);
        $response->assertCreated();

        return Booking::where('booking_ref', $response->json('data.booking_ref'))->firstOrFail();
    }

    private function stats(Partner $partner, int $days = 30): array
    {
        return $this->actingAs($partner->user, 'sanctum')
            ->getJson('/api/v1/partner/stats?days='.$days)
            ->assertOk()
            ->json('data');
    }

    // ── ลิงก์ติดตาม ─────────────────────────────────────────────────

    public function test_partner_makes_a_tracked_link_for_a_trip_on_our_site_only(): void
    {
        $partner = $this->partner();
        $this->makeSchedule();

        $res = $this->actingAs($partner->user, 'sanctum')->postJson('/api/v1/partner/links', [
            'url' => 'https://www.luilaykhao.test/trips/doi-luang?utm=x',
            'label' => 'กลุ่มเฟซบุ๊กเดินป่า',
        ])->assertCreated();

        $link = PartnerLink::firstOrFail();
        $this->assertSame('/trips/doi-luang', $link->path);
        $this->assertNotNull($link->trip_id);
        $this->assertSame('ดอยหลวงเชียงดาว', $res->json('data.trip_title'));
        $this->assertSame('https://luilaykhao.test/trips/doi-luang?partner=FRIEND1&pl='.$link->token, $res->json('data.url'));

        $this->actingAs($partner->user, 'sanctum')->postJson('/api/v1/partner/links', [
            'url' => 'https://evil.example.com/trips/doi-luang',
        ])->assertStatus(422);
    }

    public function test_only_the_owner_can_touch_a_link(): void
    {
        $partner = $this->partner();
        $link = app(PartnerLinkTracker::class)->createLink($partner, ['label' => 'IG']);
        $other = Partner::create([
            'user_id' => User::factory()->create()->id,
            'code' => 'OTHER2',
            'display_name' => 'อีกคน',
            'commission_type' => Partner::TYPE_PERCENT,
            'commission_rate' => 5,
            'status' => Partner::STATUS_ACTIVE,
        ]);

        $this->actingAs($other->user, 'sanctum')->deleteJson('/api/v1/partner/links/'.$link->id)->assertNotFound();
        $this->actingAs($other->user, 'sanctum')->postJson('/api/v1/partner/share', ['link_id' => $link->id])->assertNotFound();

        $this->actingAs($partner->user, 'sanctum')->deleteJson('/api/v1/partner/links/'.$link->id)->assertOk();
        $this->assertNotNull($link->fresh()->archived_at);
    }

    // ── แชร์จริงไหม ─────────────────────────────────────────────────

    public function test_share_taps_and_chat_preview_bots_are_evidence_the_link_was_shared(): void
    {
        $partner = $this->partner();
        $link = app(PartnerLinkTracker::class)->createLink($partner, ['label' => 'ไลน์กลุ่ม']);

        $this->actingAs($partner->user, 'sanctum')
            ->postJson('/api/v1/partner/share', ['link_id' => $link->id, 'platform' => 'line'])
            ->assertOk();

        // LINE ดึงพรีวิวลิงก์ตอนมีคนวางลงในแชท (ซ้ำในวันเดียวกัน = แถวเดิม)
        $lineBot = 'facebookexternalhit/1.1;line-poker/1.0';
        $this->withHeaders(['User-Agent' => $lineBot])->get('/?partner=FRIEND1&pl='.$link->token)->assertOk();
        $this->withHeaders(['User-Agent' => $lineBot])->get('/?partner=FRIEND1&pl='.$link->token)->assertOk();
        $this->withHeaders(['User-Agent' => 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)'])
            ->get('/trips/x?partner=FRIEND1')->assertOk();
        // คนธรรมดาเปิดหน้าเว็บ ไม่ใช่พรีวิว
        $this->withHeaders(['User-Agent' => self::CHROME])->get('/?partner=FRIEND1')->assertOk();

        $previews = PartnerLinkEvent::where('kind', 'preview')->get();
        $this->assertCount(2, $previews);
        $this->assertSame(2, $previews->firstWhere('platform', 'line')->hits);

        $stats = $this->stats($partner);
        $this->assertSame(1, $stats['funnel']['shares']);
        $this->assertSame(2, $stats['funnel']['previews']);
        $this->assertSame(0, $stats['funnel']['clicks']);
        $this->assertEqualsCanonicalizing(['line', 'facebook'], array_column($stats['seen_in'], 'platform'));
        $tracked = collect($stats['links'])->firstWhere('id', $link->id);
        $this->assertSame(1, $tracked['shares']);
        $this->assertSame(1, $tracked['previews']);
    }

    // ── มีคนกดจริงไหม ───────────────────────────────────────────────

    public function test_each_person_counts_once_a_day_and_the_platform_comes_from_the_in_app_browser(): void
    {
        $partner = $this->partner();

        $this->click(['visitor_id' => 'visitor-line1'], self::LINE_APP)->assertOk();
        $this->click(['visitor_id' => 'visitor-line1'], self::LINE_APP)->assertOk();
        $this->click(['visitor_id' => 'visitor-fb001'], self::FB_APP)->assertOk();
        $this->click(['visitor_id' => 'visitor-ref01', 'referrer' => 'https://pantip.com/topic/123'])->assertOk();

        $stats = $this->stats($partner);
        $this->assertSame(3, $stats['funnel']['clicks']);
        $this->assertSame(4, $stats['clicks_detail']['opens']);
        $platforms = collect($stats['platforms'])->pluck('clicks', 'platform');
        $this->assertSame(1, $platforms['line']);
        $this->assertSame(1, $platforms['facebook']);
        $this->assertSame(1, $platforms['pantip']);
        $this->assertSame(3, collect($stats['daily'])->sum('clicks'));
        $this->assertCount(30, $stats['daily']);
    }

    public function test_the_partner_clicking_their_own_link_and_bots_do_not_count(): void
    {
        $partner = $this->partner();

        $this->click(['visitor_id' => 'my-own-phone'], self::CHROME, $partner->user)->assertOk();
        // ออกจากระบบแล้วกดจากเครื่องเดิม — ยังเป็นตัวเอง
        $this->click(['visitor_id' => 'my-own-phone'], self::CHROME)->assertOk();
        $this->click(['visitor_id' => 'bot-visitor'], 'curl/8.4.0')->assertOk();
        $this->click(['visitor_id' => 'search-bot1'], 'Mozilla/5.0 (compatible; Googlebot/2.1)')->assertOk();
        $this->click(['code' => 'NOPE99'])->assertOk();

        $stats = $this->stats($partner);
        $this->assertSame(0, $stats['funnel']['clicks']);
        $this->assertSame(1, $stats['clicks_detail']['self']);
    }

    public function test_many_devices_from_one_ip_are_flagged_as_suspect(): void
    {
        $partner = $this->partner();

        foreach (range(1, PartnerLinkTracker::SUSPECT_VISITORS_PER_IP + 3) as $i) {
            $this->click(['visitor_id' => 'pump-device-'.$i], self::CHROME, null, '198.51.100.7');
        }

        $stats = $this->stats($partner);
        $this->assertSame(PartnerLinkTracker::SUSPECT_VISITORS_PER_IP, $stats['funnel']['clicks']);
        $this->assertSame(3, $stats['clicks_detail']['suspect']);
        $this->assertNull(PartnerLinkEvent::whereNotNull('ip_hash')->where('ip_hash', '198.51.100.7')->first(), 'raw IP is never stored');
    }

    // ── จองจากลิงก์จริงไหม ──────────────────────────────────────────

    public function test_a_booking_from_a_tracked_link_lands_on_that_link(): void
    {
        $partner = $this->partner();
        $schedule = $this->makeSchedule();
        $link = app(PartnerLinkTracker::class)->createLink($partner, ['url' => '/trips/doi-luang', 'label' => 'TikTok']);

        $this->click(['link' => $link->token, 'visitor_id' => 'visitor-tt01'], 'Mozilla/5.0 musical_ly_33.1 BytedanceWebview')->assertOk();
        $booking = $this->bookWithLink($schedule, $link->token);
        $this->assertSame($link->id, $booking->partner_link_id);

        // โค้ดที่พิมพ์เอง ไม่ผูกลิงก์ · ลิงก์ของคนอื่นก็ไม่ผูก
        $typed = $this->bookWithLink($schedule, $link->token, 'code');
        $this->assertNull($typed->partner_link_id);

        $booking->update(['status' => 'confirmed', 'paid_amount' => $booking->total_amount, 'paid_at' => now()]);

        $stats = $this->stats($partner);
        $this->assertSame(2, $stats['funnel']['bookings']);
        $this->assertSame(1, $stats['funnel']['confirmed']);
        $this->assertSame(100.0, (float) $stats['funnel']['conversion']);
        $this->assertSame(1, $stats['bookings_detail']['by_source']['code']);
        $this->assertGreaterThan(0, $stats['funnel']['commission']);

        $tracked = collect($stats['links'])->firstWhere('id', $link->id);
        $this->assertSame(1, $tracked['clicks']);
        $this->assertSame(1, $tracked['bookings']);
        $this->assertSame(1, $tracked['confirmed']);
        $this->assertSame('ดอยหลวงเชียงดาว', $tracked['trip_title']);
        $this->assertArrayNotHasKey('bookings', $stats, 'partners never get booking refs from stats');
    }

    public function test_admin_sees_the_same_funnel_plus_the_bookings(): void
    {
        $partner = $this->partner();
        $schedule = $this->makeSchedule();
        $link = app(PartnerLinkTracker::class)->createLink($partner, ['label' => 'เพจหลัก']);
        $booking = $this->bookWithLink($schedule, $link->token);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $data = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/partners/'.$partner->id.'/stats?days=7')
            ->assertOk()
            ->json('data');

        $this->assertSame(7, $data['days']);
        $this->assertSame($booking->booking_ref, $data['bookings'][0]['booking_ref']);
        $this->assertSame('เพจหลัก', $data['bookings'][0]['link_label']);

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson('/api/v1/admin/partners/'.$partner->id.'/stats')
            ->assertForbidden();
    }

    public function test_platform_detection(): void
    {
        $this->assertSame('line', PartnerLinkTracker::previewPlatform('facebookexternalhit/1.1;line-poker/1.0'));
        $this->assertSame('facebook', PartnerLinkTracker::previewPlatform('facebookexternalhit/1.1'));
        $this->assertSame('x', PartnerLinkTracker::previewPlatform('Twitterbot/1.0'));
        $this->assertNull(PartnerLinkTracker::previewPlatform(self::CHROME));

        $this->assertSame('messenger', PartnerLinkTracker::platformOf('… [FBAN/Messenger;FBAV/400]', null));
        $this->assertSame('instagram', PartnerLinkTracker::platformOf('… Instagram 300.0.0', null));
        $this->assertSame('x', PartnerLinkTracker::platformOf(self::CHROME, 't.co'));
        $this->assertSame('google', PartnerLinkTracker::platformOf(self::CHROME, 'google.co.th'));
        $this->assertSame('web', PartnerLinkTracker::platformOf(self::CHROME, 'someblog.com'));
        $this->assertSame('direct', PartnerLinkTracker::platformOf(self::CHROME, null));
        $this->assertSame('app', PartnerLinkTracker::platformOf('Dart/3.5 (dart:io)', null, 'app'));
        $this->assertNull(PartnerLinkTracker::referrerHost('https://www.luilaykhao.test/trips/a'));
    }
}
