<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\Setting;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripPost;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\PartnerService;
use App\Services\PublicProfileService;
use App\Services\TripPostService;
use App\Support\MediaDisk;
use App\Support\SiteSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ครีเอเตอร์ "เล่าทริป": สมัคร → ทีมงานคัดเลือกโพสต์ได้โบนัส → คนจองจากโพสต์ได้คอม (มีเพดาน)
 * → โอนเมื่อยอดถึงขั้นต่ำ
 */
class CreatorProgramTest extends TestCase
{
    use RefreshDatabase;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake(MediaDisk::name());
        Storage::fake(MediaDisk::slipDisk());
        config()->set('services.thaibulksms.enabled', false);
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('operator', 'web');
        Role::findOrCreate('finance', 'web');

        $this->trip = Trip::create([
            'title' => 'ทริปเล่าเรื่อง', 'slug' => 'creator-trip', 'type' => 'trekking',
            'location' => 'เลย', 'difficulty' => 'easy', 'duration_days' => 2,
            'max_participants' => 10, 'price_per_person' => 6000, 'status' => 'active',
        ]);
    }

    // ── helpers ─────────────────────────────────────────────────────

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    private function schedule(string $departure): TripSchedule
    {
        return TripSchedule::create([
            'trip_id' => $this->trip->id,
            'departure_date' => $departure,
            'return_date' => Carbon::parse($departure)->addDay()->toDateString(),
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
        ]);
    }

    /** คนที่เคยไปทริปกับเราแล้ว */
    private function traveller(): User
    {
        $user = User::factory()->create(['nickname' => 'นักเล่า']);
        Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $user->id,
            'schedule_id' => $this->schedule(now('Asia/Bangkok')->subDays(10)->toDateString())->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'confirmed',
            'total_amount' => 6000,
        ]);

        return $user;
    }

    private function makePost(User $user, string $kind = TripPost::KIND_MOMENT): TripPost
    {
        return TripPost::create([
            'trip_id' => $this->trip->id,
            'user_id' => $user->id,
            'kind' => $kind,
            'title' => $kind === TripPost::KIND_STORY ? 'สองวันบนภู' : null,
            'caption' => 'สวยมาก',
            'photos' => [['url' => 'https://example.test/a.jpg', 'path' => 'posts/a.jpg', 'width' => 800, 'height' => 600]],
            'status' => TripPost::STATUS_PUBLISHED,
        ]);
    }

    private function join(User $user): Partner
    {
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/me/creator', ['accept_terms' => true])
            ->assertOk()
            ->assertJsonPath('data.joined', true);

        return $user->fresh()->partner;
    }

    private function bonusOf(TripPost $post): ?PartnerCommission
    {
        return PartnerCommission::where('trip_post_id', $post->id)->where('type', PartnerCommission::TYPE_BONUS)->first();
    }

    private function feature(TripPost $post, ?User $admin = null)
    {
        return $this->actingAs($admin ?? $this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/trip-posts/{$post->id}/feature");
    }

    private function bookFromPost(TripPost $post, string $code, int $people = 2): Booking
    {
        $ids = ['1234567890121', '1101700203451', '3100600123458'];
        $response = $this->actingAs(User::factory()->create(), 'sanctum')->postJson('/api/v1/bookings', [
            'schedule_id' => $this->schedule(now('Asia/Bangkok')->addDays(30)->toDateString())->id,
            'passengers' => array_map(fn ($i) => [
                'title' => 'นาย', 'name' => 'ผู้เดินทาง ทดสอบ', 'nickname' => 'ทด', 'id_card' => $ids[$i],
                'phone' => '0812345678', 'blood_group' => 'O', 'halal_food' => false,
                'emergency_contact' => 'แม่', 'emergency_phone' => '0898765432',
            ], range(0, $people - 1)),
            'partner_code' => $code,
            'partner_source' => 'post',
            'partner_post_id' => $post->id,
        ]);
        $response->assertCreated();

        return Booking::where('booking_ref', $response->json('data.booking_ref'))->firstOrFail();
    }

    private function settings(array $values): void
    {
        Setting::put(SiteSettings::KEY, array_merge(SiteSettings::all(), $values));
    }

    // ── สมัคร ──────────────────────────────────────────────────────

    public function test_people_who_never_travelled_can_join_and_tell_any_open_trip(): void
    {
        $stranger = User::factory()->create();

        $this->actingAs($stranger, 'sanctum')->getJson('/api/v1/me/creator')
            ->assertOk()
            ->assertJsonPath('data.eligible', true)
            ->assertJsonPath('data.joined', false)
            ->assertJsonPath('data.terms.bonus_moment', 20)
            ->assertJsonPath('data.terms.bonus_story', 80)
            ->assertJsonPath('data.terms.commission_percent', 2)
            ->assertJsonPath('data.terms.commission_cap', 200)
            ->assertJsonPath('data.terms.min_payout', 300);

        $this->actingAs($stranger, 'sanctum')
            ->postJson('/api/v1/me/creator', ['accept_terms' => true])
            ->assertOk();
        $this->assertSame(Partner::KIND_CREATOR, $stranger->fresh()->partner?->kind);

        $this->assertTrue(app(TripPostService::class)->canPost($stranger->fresh(), $this->trip));
    }

    public function test_joining_needs_the_terms_and_opens_a_creator_account_at_once(): void
    {
        $user = $this->traveller();

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/creator', [])->assertStatus(422);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/creator', [
            'accept_terms' => true,
            'account' => ['bank' => 'พร้อมเพย์', 'number' => '0812345678', 'name' => 'นักเล่า ทดสอบ'],
        ])
            ->assertOk()
            ->assertJsonPath('data.kind', Partner::KIND_CREATOR)
            ->assertJsonPath('data.payout_account.number_masked', 'xxx-5678');

        $partner = $user->fresh()->partner;
        $this->assertTrue($partner->isCreator());
        $this->assertTrue($partner->isActive());
        $this->assertNotNull($partner->terms_accepted_at);
        $this->assertSame('นักเล่า', $partner->display_name);
        $this->assertSame('2% (สูงสุด ฿200/ใบ)', $partner->rateLabel());

        // สมัครซ้ำ = ได้แถวเดิม
        $this->join($user);
        $this->assertSame(1, Partner::where('user_id', $user->id)->count());
    }

    // ── โบนัสโพสต์ที่คัดเลือก ──────────────────────────────────────

    public function test_featuring_a_creators_post_grants_the_bonus_once_by_kind(): void
    {
        $user = $this->traveller();
        $partner = $this->join($user);
        $moment = $this->makePost($user);
        $story = $this->makePost($user, TripPost::KIND_STORY);

        $this->feature($moment)->assertOk()->assertJsonPath('data.bonus.amount', 20);
        $this->feature($story)->assertOk()->assertJsonPath('data.bonus.amount', 80);
        $this->feature($story)->assertOk();

        $this->assertSame(2, PartnerCommission::where('partner_id', $partner->id)->where('type', PartnerCommission::TYPE_BONUS)->count());
        $this->assertSame(PartnerCommission::STATUS_APPROVED, $this->bonusOf($story)->status);
        $this->assertNull($this->bonusOf($story)->booking_ref);
        $this->assertNotNull($moment->fresh()->featured_at);
        $this->assertSame(1, SmartNotification::where('user_id', $user->id)->where('type', 'trip_post_featured')->where('data->post_id', $story->id)->count());

        $this->assertEquals(100, app(PartnerService::class)->summary($partner)['approved']);
    }

    public function test_a_post_featured_before_joining_is_paid_when_the_author_joins(): void
    {
        $user = $this->traveller();
        $post = $this->makePost($user, TripPost::KIND_STORY);

        $this->feature($post)->assertOk()->assertJsonPath('data.bonus', null);
        $this->assertDatabaseHas('smart_notifications', ['user_id' => $user->id, 'type' => 'trip_post_featured']);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/creator')
            ->assertJsonPath('data.unclaimed_featured', 1);

        $this->join($user);

        $this->assertEquals(80, (float) $this->bonusOf($post)->amount);
    }

    public function test_hiding_or_unfeaturing_voids_an_unpaid_bonus_and_unhiding_brings_it_back(): void
    {
        $user = $this->traveller();
        $this->join($user);
        $post = $this->makePost($user);
        $admin = $this->admin();
        $this->feature($post, $admin)->assertOk();

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/trip-posts/{$post->id}/hide")->assertOk();
        $this->assertSame(PartnerCommission::STATUS_VOID, $this->bonusOf($post)->status);

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/trip-posts/{$post->id}/unhide")->assertOk();
        $this->assertSame(PartnerCommission::STATUS_APPROVED, $this->bonusOf($post)->status);

        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/trip-posts/{$post->id}/feature")->assertOk();
        $this->assertSame(PartnerCommission::STATUS_VOID, $this->bonusOf($post)->status);
        $this->assertNull($post->fresh()->featured_at);

        // ลบโพสต์ = ตัดโบนัส (แถวยังอยู่ไว้เป็นประวัติ)
        $this->feature($post, $admin)->assertOk();
        $bonusId = $this->bonusOf($post)->id;
        $this->actingAs($user, 'sanctum')->deleteJson("/api/v1/trip-posts/{$post->id}")->assertOk();
        $this->assertSame(PartnerCommission::STATUS_VOID, PartnerCommission::find($bonusId)->status);
    }

    public function test_only_visible_posts_can_be_featured(): void
    {
        $post = $this->makePost($this->traveller());
        $post->update(['status' => TripPost::STATUS_HIDDEN]);

        $this->feature($post)->assertStatus(422);
    }

    // ── คอมจากการจองผ่านโพสต์ ─────────────────────────────────────

    public function test_a_booking_from_a_post_earns_a_capped_commission_for_its_author(): void
    {
        $user = $this->traveller();
        $partner = $this->join($user);
        $post = $this->makePost($user);

        $booking = $this->bookFromPost($post, $partner->code);
        $this->assertSame('post', $booking->partner_source);
        $this->assertSame($post->id, $booking->partner_post_id);

        $booking->update(['status' => 'confirmed', 'paid_amount' => $booking->total_amount, 'paid_at' => now()]);

        $commission = PartnerCommission::where('booking_id', $booking->id)->firstOrFail();
        // 2 คน × 6,000 = 12,000 × 2% = 240 → ชนเพดาน 200
        $this->assertEquals(12000, (float) $commission->base_amount);
        $this->assertEquals(200, (float) $commission->amount);
        $this->assertEquals(200, (float) $commission->rate_cap);
        $this->assertSame($post->id, $commission->trip_post_id);
        $this->assertDatabaseHas('smart_notifications', ['user_id' => $user->id, 'type' => 'partner_sale', 'title' => 'มีคนจองทริปจากโพสต์ของคุณ 🎉']);

        // อนุมัติหลังทริปยังคงเพดานเดิม
        app(PartnerService::class)->approveDue(Carbon::now('Asia/Bangkok')->addDays(40));
        $this->assertEquals(200, (float) $commission->fresh()->amount);
        $this->assertSame(PartnerCommission::STATUS_APPROVED, $commission->fresh()->status);
    }

    public function test_someone_elses_post_id_falls_back_to_a_plain_link(): void
    {
        $author = $this->traveller();
        $partner = $this->join($author);
        $otherPost = $this->makePost($this->traveller());

        $booking = $this->bookFromPost($otherPost, $partner->code, people: 1);

        $this->assertSame($partner->id, $booking->partner_id);
        $this->assertSame('link', $booking->partner_source);
        $this->assertNull($booking->partner_post_id);
    }

    public function test_feed_carries_featured_flag_and_the_authors_code_only_while_the_program_runs(): void
    {
        $user = $this->traveller();
        $partner = $this->join($user);
        $post = $this->makePost($user);
        $this->feature($post)->assertOk();

        $this->getJson('/api/v1/trip-posts')
            ->assertOk()
            ->assertJsonPath('data.0.featured', true)
            ->assertJsonPath('data.0.creator_code', $partner->code);

        $this->settings(['creator_program_enabled' => false]);

        $this->getJson("/api/v1/trip-posts/{$post->id}")->assertJsonPath('data.creator_code', null);
        $booking = $this->bookFromPost($post, $partner->code, people: 1);
        $this->assertNull($booking->partner_id);
    }

    // ── โอนเงิน ────────────────────────────────────────────────────

    public function test_creators_are_paid_only_once_the_balance_reaches_the_minimum(): void
    {
        $user = $this->traveller();
        $partner = $this->join($user);
        $admin = $this->admin();

        $this->feature($this->makePost($user, TripPost::KIND_STORY), $admin)->assertOk(); // 80

        $this->actingAs($admin, 'sanctum')
            ->post("/api/v1/admin/partners/{$partner->id}/payouts", ['slip' => UploadedFile::fake()->image('slip.jpg')])
            ->assertStatus(422)
            ->assertJsonPath('message', 'ยอดรอโอน ฿80.00 ยังไม่ถึงขั้นต่ำ ฿300');

        foreach (range(1, 3) as $_) {
            $this->feature($this->makePost($user, TripPost::KIND_STORY), $admin)->assertOk();
        }

        $this->actingAs($admin, 'sanctum')
            ->post("/api/v1/admin/partners/{$partner->id}/payouts", ['slip' => UploadedFile::fake()->image('slip.jpg')])
            ->assertOk()
            ->assertJsonPath('data.payout.amount', 320)
            ->assertJsonPath('data.payout.commission_count', 4);

        $this->assertDatabaseHas('smart_notifications', ['user_id' => $user->id, 'type' => 'partner_payout', 'title' => 'โอนรายได้ครีเอเตอร์แล้ว ฿320.00']);
    }

    public function test_admin_can_change_the_creator_numbers_in_settings(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/v1/admin/settings/site', [
                'guarantee_min_seats' => 6, 'low_seat_threshold' => 3, 'underfilled_min_seats' => 6,
                'waitlist_offer_ttl_minutes' => 15, 'quiet_hours_enabled' => true,
                'quiet_start_hour' => 21, 'quiet_end_hour' => 8,
                'support_phone' => '062-612-6006', 'support_line' => null, 'support_email' => null,
                'licence_no' => '11/13855',
                'creator_bonus_story' => 100,
                'creator_min_payout' => 500,
            ])
            ->assertOk();

        $this->assertEquals(100, SiteSettings::get('creator_bonus_story'));
        $this->assertEquals(500, SiteSettings::get('creator_min_payout'));
        // ไม่ได้ส่งมา = คงค่าเดิม
        $this->assertEquals(20, SiteSettings::get('creator_bonus_moment'));
        $this->assertTrue(SiteSettings::bool('creator_program_enabled'));
    }

    // ── สถิติรายโพสต์ ──────────────────────────────────────────────

    public function test_opening_a_post_and_tapping_its_trip_are_counted_once_per_reader(): void
    {
        $author = $this->traveller();
        $post = $this->makePost($author);
        $reader = User::factory()->create();

        $this->actingAs($reader, 'sanctum')->getJson("/api/v1/trip-posts/{$post->id}")->assertOk();
        $this->actingAs($reader, 'sanctum')->getJson("/api/v1/trip-posts/{$post->id}")->assertOk();
        $this->actingAs($reader, 'sanctum')->postJson("/api/v1/trip-posts/{$post->id}/trip-click")->assertOk();
        $this->actingAs($reader, 'sanctum')->postJson("/api/v1/trip-posts/{$post->id}/trip-click")->assertOk();
        // ผู้เขียนเปิดโพสต์ตัวเองไม่นับ
        $this->actingAs($author, 'sanctum')->getJson("/api/v1/trip-posts/{$post->id}")
            ->assertJsonPath('data.stats.views', 1)
            ->assertJsonPath('data.stats.trip_clicks', 1);

        // คนอื่นไม่เห็นสถิติ
        $this->actingAs($reader, 'sanctum')->getJson("/api/v1/trip-posts/{$post->id}")
            ->assertJsonMissingPath('data.stats');
    }

    public function test_creators_see_reads_clicks_bookings_and_earnings_per_post(): void
    {
        $user = $this->traveller();
        $partner = $this->join($user);
        $post = $this->makePost($user, TripPost::KIND_STORY);
        $quiet = $this->makePost($user);
        $this->feature($post)->assertOk();
        $post->update(['views_count' => 40, 'trip_clicks_count' => 6]);

        $booking = $this->bookFromPost($post, $partner->code);
        $booking->update(['status' => 'confirmed', 'paid_amount' => $booking->total_amount, 'paid_at' => now()]);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/creator/posts')
            ->assertOk()
            ->assertJsonPath('data.totals.posts', 2)
            ->assertJsonPath('data.totals.views', 40)
            ->assertJsonPath('data.totals.bookings', 1)
            ->assertJsonPath('data.totals.earned', 280)
            ->assertJsonPath('data.posts.1.id', $post->id)
            ->assertJsonPath('data.posts.1.trip_clicks', 6)
            ->assertJsonPath('data.posts.1.featured', true)
            ->assertJsonPath('data.posts.1.earned', 280)
            ->assertJsonPath('data.posts.0.id', $quiet->id)
            ->assertJsonPath('data.posts.0.bookings', 0);
    }

    // ── ป้ายครีเอเตอร์ ─────────────────────────────────────────────

    public function test_creators_get_a_badge_on_their_posts_and_public_profile(): void
    {
        $user = $this->traveller();
        $user->update(['public_handle' => 'mayd', 'public_profile_enabled' => true]);
        $post = $this->makePost($user);

        $this->getJson("/api/v1/trip-posts/{$post->id}")->assertJsonPath('data.user.is_creator', false);
        $this->assertFalse(app(PublicProfileService::class)->forHandle('mayd')['is_creator']);

        $this->join($user);

        $this->getJson("/api/v1/trip-posts/{$post->id}")->assertJsonPath('data.user.is_creator', true);
        $this->assertTrue(app(PublicProfileService::class)->forHandle('mayd')['is_creator']);
        $this->get('/u/mayd')->assertOk()->assertSee('ครีเอเตอร์ เล่าทริป');
    }

    // ── กันจองเอง / คนในบ้าน ───────────────────────────────────────

    public function test_bookings_that_look_like_the_creator_or_family_wait_for_a_human_check(): void
    {
        $user = $this->traveller();
        $user->update(['phone' => '081-234-5678', 'name' => 'มายด์ ใจดี', 'last_name' => 'ใจดี']);
        $partner = $this->join($user);
        $post = $this->makePost($user);

        // ผู้เดินทางใช้เบอร์ครีเอเตอร์ (bookFromPost ใส่ 0812345678)
        $booking = $this->bookFromPost($post, $partner->code, people: 1);
        $booking->update(['status' => 'confirmed', 'paid_amount' => $booking->total_amount, 'paid_at' => now()]);

        $commission = PartnerCommission::where('booking_id', $booking->id)->firstOrFail();
        $this->assertStringContainsString('ใช้เบอร์ของครีเอเตอร์', $commission->review_flag);

        // ทริปจบแล้วก็ยังไม่อนุมัติเอง
        app(PartnerService::class)->approveDue(Carbon::now('Asia/Bangkok')->addDays(40));
        $this->assertSame(PartnerCommission::STATUS_PENDING, $commission->fresh()->status);

        $admin = $this->admin();
        $this->actingAs($admin, 'sanctum')->getJson("/api/v1/admin/partners/{$partner->id}")
            ->assertJsonPath('data.flagged', 1)
            ->assertJsonPath('data.commissions.0.review_flag', $commission->review_flag);
        // ครีเอเตอร์ไม่เห็นว่าโดนสงสัย
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/partner/commissions')
            ->assertJsonMissingPath('data.0.review_flag');

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/partner-commissions/{$commission->id}/clear-flag")->assertOk();
        app(PartnerService::class)->approveDue(Carbon::now('Asia/Bangkok')->addDays(40));
        $this->assertSame(PartnerCommission::STATUS_APPROVED, $commission->fresh()->status);
    }

    public function test_ordinary_customers_are_not_flagged(): void
    {
        $user = $this->traveller();
        $user->update(['phone' => '0899999999', 'last_name' => 'ใจดี']);
        $partner = $this->join($user);

        $booking = $this->bookFromPost($this->makePost($user), $partner->code, people: 1);
        $booking->update(['status' => 'confirmed', 'paid_amount' => $booking->total_amount, 'paid_at' => now()]);

        $this->assertNull(PartnerCommission::where('booking_id', $booking->id)->value('review_flag'));
    }

    // ── หลังบ้าน: ใครถึงยอดโอนรอบนี้ ───────────────────────────────

    public function test_admin_lists_only_creators_who_reached_the_payout_minimum(): void
    {
        $admin = $this->admin();
        $ready = $this->traveller();
        $readyPartner = $this->join($ready);
        foreach (range(1, 4) as $_) {
            $this->feature($this->makePost($ready, TripPost::KIND_STORY), $admin)->assertOk(); // 320
        }
        $notYet = $this->traveller();
        $this->join($notYet);
        $this->feature($this->makePost($notYet, TripPost::KIND_STORY), $admin)->assertOk(); // 80

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/partners?kind=creator&due=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.partners')
            ->assertJsonPath('data.partners.0.id', $readyPartner->id)
            ->assertJsonPath('data.partners.0.due', true)
            ->assertJsonPath('data.summary.due_count', 1)
            ->assertJsonPath('data.summary.due_amount', 320);

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/partners?kind=creator')
            ->assertJsonCount(2, 'data.partners');
    }
}
