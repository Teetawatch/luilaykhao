<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\Partner;
use App\Models\Setting;
use App\Models\Trip;
use App\Models\TripPost;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\TripPostService;
use App\Support\MediaDisk;
use App\Support\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TripPostTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(MediaDisk::name());
        config()->set('services.thaibulksms.enabled', false);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'operator', 'guard_name' => 'web']);
    }

    private function makeTrip(string $slug = 'feed-trip'): Trip
    {
        return Trip::create([
            'title' => 'Feed Trip', 'slug' => $slug, 'type' => 'trekking',
            'location' => 'Khao Yai', 'difficulty' => 'easy', 'duration_days' => 2,
            'max_participants' => 10, 'price_per_person' => 2000, 'status' => 'active',
        ]);
    }

    private function makeSchedule(Trip $trip, string $departureDate): TripSchedule
    {
        return TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => $departureDate,
            'return_date' => date('Y-m-d', strtotime($departureDate.' +1 day')),
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
        ]);
    }

    /** จอง confirmed บนรอบที่เดินทางไปแล้ว = มีสิทธิ์โพสต์ */
    private function makeTraveler(Trip $trip, ?string $departureDate = null): array
    {
        $user = User::factory()->create();
        $schedule = $this->makeSchedule($trip, $departureDate ?? now()->subDays(7)->toDateString());

        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $user->id,
            'schedule_id' => $schedule->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'confirmed',
            'total_amount' => 2000,
        ]);

        return [$user, $booking, $schedule];
    }

    private function makePost(User $user, Trip $trip, ?string $caption = 'สนุกมาก!'): TripPost
    {
        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/trips/{$trip->slug}/posts", [
                'images' => [UploadedFile::fake()->image('a.jpg', 800, 600)],
                'caption' => $caption,
            ])
            ->assertCreated();

        return TripPost::findOrFail($response->json('data.id'));
    }

    // ── สิทธิ์การโพสต์ ────────────────────────────────────────

    public function test_traveler_can_post_photos_to_feed(): void
    {
        $trip = $this->makeTrip();
        [$user, , $schedule] = $this->makeTraveler($trip);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/trips/{$trip->slug}/posts", [
                'images' => [
                    UploadedFile::fake()->image('a.jpg', 800, 600),
                    UploadedFile::fake()->image('b.jpg', 800, 600),
                ],
                'caption' => 'วิวสวยมาก 🏔️',
            ])
            ->assertCreated()
            ->assertJsonPath('data.caption', 'วิวสวยมาก 🏔️')
            ->assertJsonPath('data.is_mine', true);

        $post = TripPost::findOrFail($response->json('data.id'));
        $this->assertCount(2, $post->photos);
        $this->assertEquals($schedule->id, $post->schedule_id);
        Storage::disk(MediaDisk::name())->assertExists($post->photos[0]['path']);
    }

    public function test_companion_member_can_post(): void
    {
        $trip = $this->makeTrip();
        [, $booking] = $this->makeTraveler($trip);

        $friend = User::factory()->create();
        BookingMember::create([
            'booking_id' => $booking->id,
            'user_id' => $friend->id,
            'role' => BookingMember::ROLE_COMPANION,
            'status' => BookingMember::STATUS_ACTIVE,
            'invited_by' => $booking->user_id,
            'accepted_at' => now(),
        ]);

        $this->actingAs($friend, 'sanctum')
            ->postJson("/api/v1/trips/{$trip->slug}/posts", [
                'images' => [UploadedFile::fake()->image('a.jpg')],
            ])
            ->assertCreated();
    }

    public function test_non_traveler_cannot_post(): void
    {
        $trip = $this->makeTrip();
        $stranger = User::factory()->create();

        $this->actingAs($stranger, 'sanctum')
            ->postJson("/api/v1/trips/{$trip->slug}/posts", [
                'images' => [UploadedFile::fake()->image('a.jpg')],
            ])
            ->assertStatus(422);
    }

    public function test_future_trip_booking_cannot_post_yet(): void
    {
        $trip = $this->makeTrip();
        [$user] = $this->makeTraveler($trip, now()->addDays(10)->toDateString());

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/trips/{$trip->slug}/posts", [
                'images' => [UploadedFile::fake()->image('a.jpg')],
            ])
            ->assertStatus(422);
    }

    public function test_guest_cannot_post(): void
    {
        $trip = $this->makeTrip();

        $this->postJson("/api/v1/trips/{$trip->slug}/posts", [
            'images' => [UploadedFile::fake()->image('a.jpg')],
        ])->assertUnauthorized();
    }

    // ── ฟีดสาธารณะ ────────────────────────────────────────────

    public function test_public_feed_lists_published_posts_only(): void
    {
        $trip = $this->makeTrip();
        [$user] = $this->makeTraveler($trip);

        $visible = $this->makePost($user, $trip, 'โพสต์ปกติ');
        $hidden = $this->makePost($user, $trip, 'โพสต์ที่ถูกซ่อน');
        $hidden->update(['status' => TripPost::STATUS_HIDDEN]);

        $this->getJson("/api/v1/trips/{$trip->slug}/posts")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visible->id);
    }

    public function test_aggregate_feed_spans_trips(): void
    {
        $tripA = $this->makeTrip('feed-a');
        $tripB = $this->makeTrip('feed-b');
        [$userA] = $this->makeTraveler($tripA);
        [$userB] = $this->makeTraveler($tripB);

        $this->makePost($userA, $tripA);
        $this->makePost($userB, $tripB);

        $this->getJson('/api/v1/trip-posts')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_trip_feed_includes_can_post_for_logged_in_viewer(): void
    {
        $trip = $this->makeTrip();
        [$traveler] = $this->makeTraveler($trip);
        $stranger = User::factory()->create();

        $this->actingAs($traveler, 'sanctum')
            ->getJson("/api/v1/trips/{$trip->slug}/posts")
            ->assertOk()
            ->assertJsonPath('meta.can_post', true);

        $this->actingAs($stranger, 'sanctum')
            ->getJson("/api/v1/trips/{$trip->slug}/posts")
            ->assertOk()
            ->assertJsonPath('meta.can_post', false);
    }

    // ── ไลก์ ─────────────────────────────────────────────────

    public function test_like_toggles_and_notifies_owner(): void
    {
        $trip = $this->makeTrip();
        [$owner] = $this->makeTraveler($trip);
        $post = $this->makePost($owner, $trip);
        $liker = User::factory()->create();

        $this->actingAs($liker, 'sanctum')
            ->postJson("/api/v1/trip-posts/{$post->id}/like")
            ->assertOk()
            ->assertJsonPath('data.liked', true)
            ->assertJsonPath('data.likes_count', 1);

        $this->assertDatabaseHas('smart_notifications', [
            'user_id' => $owner->id,
            'type' => 'trip_post_liked',
        ]);

        // ฟีดบอกว่าผู้ดูคนนี้ไลก์แล้ว
        $this->actingAs($liker, 'sanctum')
            ->getJson("/api/v1/trips/{$trip->slug}/posts")
            ->assertJsonPath('data.0.liked_by_me', true);

        // กดซ้ำ = เลิกไลก์
        $this->actingAs($liker, 'sanctum')
            ->postJson("/api/v1/trip-posts/{$post->id}/like")
            ->assertOk()
            ->assertJsonPath('data.liked', false)
            ->assertJsonPath('data.likes_count', 0);
    }

    public function test_liking_own_post_does_not_notify(): void
    {
        $trip = $this->makeTrip();
        [$owner] = $this->makeTraveler($trip);
        $post = $this->makePost($owner, $trip);

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v1/trip-posts/{$post->id}/like")
            ->assertOk();

        $this->assertDatabaseMissing('smart_notifications', [
            'user_id' => $owner->id,
            'type' => 'trip_post_liked',
        ]);
    }

    // ── คอมเมนต์ ─────────────────────────────────────────────

    public function test_comment_flow_with_notification_and_delete(): void
    {
        $trip = $this->makeTrip();
        [$owner] = $this->makeTraveler($trip);
        $post = $this->makePost($owner, $trip);
        $commenter = User::factory()->create();

        $commentId = $this->actingAs($commenter, 'sanctum')
            ->postJson("/api/v1/trip-posts/{$post->id}/comments", [
                'body' => 'รูปสวยมากครับ',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->assertEquals(1, $post->fresh()->comments_count);
        $this->assertDatabaseHas('smart_notifications', [
            'user_id' => $owner->id,
            'type' => 'trip_post_comment',
        ]);

        // รายการคอมเมนต์อ่านได้สาธารณะ
        $this->getJson("/api/v1/trip-posts/{$post->id}/comments")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'รูปสวยมากครับ');

        // เจ้าของคอมเมนต์ลบเองได้
        $this->actingAs($commenter, 'sanctum')
            ->deleteJson("/api/v1/trip-posts/{$post->id}/comments/{$commentId}")
            ->assertOk();
        $this->assertEquals(0, $post->fresh()->comments_count);
    }

    public function test_random_user_cannot_delete_others_comment(): void
    {
        $trip = $this->makeTrip();
        [$owner] = $this->makeTraveler($trip);
        $post = $this->makePost($owner, $trip);
        $commenter = User::factory()->create();
        $random = User::factory()->create();

        $commentId = $this->actingAs($commenter, 'sanctum')
            ->postJson("/api/v1/trip-posts/{$post->id}/comments", ['body' => 'สวัสดี'])
            ->json('data.id');

        $this->actingAs($random, 'sanctum')
            ->deleteJson("/api/v1/trip-posts/{$post->id}/comments/{$commentId}")
            ->assertStatus(422);
    }

    // ── รายงาน / ซ่อน ────────────────────────────────────────

    public function test_report_notifies_admins_and_auto_hides_at_threshold(): void
    {
        $trip = $this->makeTrip();
        [$owner] = $this->makeTraveler($trip);
        $post = $this->makePost($owner, $trip);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        for ($i = 1; $i <= TripPost::AUTO_HIDE_REPORTS; $i++) {
            $reporter = User::factory()->create();
            $this->actingAs($reporter, 'sanctum')
                ->postJson("/api/v1/trip-posts/{$post->id}/report", [
                    'reason' => 'ไม่เหมาะสม',
                ])
                ->assertOk();
        }

        $post->refresh();
        $this->assertEquals(TripPost::AUTO_HIDE_REPORTS, $post->reports_count);
        $this->assertEquals(TripPost::STATUS_HIDDEN, $post->status);

        $this->assertDatabaseHas('smart_notifications', [
            'user_id' => $admin->id,
            'type' => 'trip_post_reported',
        ]);
    }

    public function test_cannot_report_twice(): void
    {
        $trip = $this->makeTrip();
        [$owner] = $this->makeTraveler($trip);
        $post = $this->makePost($owner, $trip);
        $reporter = User::factory()->create();

        $this->actingAs($reporter, 'sanctum')
            ->postJson("/api/v1/trip-posts/{$post->id}/report")
            ->assertOk();

        $this->actingAs($reporter, 'sanctum')
            ->postJson("/api/v1/trip-posts/{$post->id}/report")
            ->assertStatus(422);
    }

    // ── ลบ / แอดมิน ──────────────────────────────────────────

    public function test_owner_can_delete_own_post_and_files_are_removed(): void
    {
        $trip = $this->makeTrip();
        [$owner] = $this->makeTraveler($trip);
        $post = $this->makePost($owner, $trip);
        $path = $post->photos[0]['path'];

        $this->actingAs($owner, 'sanctum')
            ->deleteJson("/api/v1/trip-posts/{$post->id}")
            ->assertOk();

        $this->assertDatabaseMissing('trip_posts', ['id' => $post->id]);
        Storage::disk(MediaDisk::name())->assertMissing($path);
    }

    public function test_non_owner_cannot_delete_post(): void
    {
        $trip = $this->makeTrip();
        [$owner] = $this->makeTraveler($trip);
        $post = $this->makePost($owner, $trip);
        $random = User::factory()->create();

        $this->actingAs($random, 'sanctum')
            ->deleteJson("/api/v1/trip-posts/{$post->id}")
            ->assertForbidden();
    }

    public function test_admin_can_hide_unhide_and_list_all(): void
    {
        $trip = $this->makeTrip();
        [$owner] = $this->makeTraveler($trip);
        $post = $this->makePost($owner, $trip);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/trip-posts/{$post->id}/hide")
            ->assertOk();
        $this->assertEquals(TripPost::STATUS_HIDDEN, $post->fresh()->status);

        // ฟีดสาธารณะไม่เห็นโพสต์ที่ซ่อน แต่แอดมินเห็น
        $this->getJson("/api/v1/trips/{$trip->slug}/posts")->assertJsonCount(0, 'data');
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/trip-posts?status=hidden')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/trip-posts/{$post->id}/unhide")
            ->assertOk();
        $this->assertEquals(TripPost::STATUS_PUBLISHED, $post->fresh()->status);
    }

    public function test_admin_can_filter_reported_and_gets_counts(): void
    {
        $trip = $this->makeTrip();
        [$owner] = $this->makeTraveler($trip);
        $reported = $this->makePost($owner, $trip);
        $clean = $this->makePost($owner, $trip);

        $reporter = User::factory()->create();
        $this->actingAs($reporter, 'sanctum')
            ->postJson("/api/v1/trip-posts/{$reported->id}/report")
            ->assertOk();

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        // ตัวกรอง "ถูกรายงาน" คืนเฉพาะโพสต์ที่มีรายงาน
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/trip-posts?reported=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $reported->id)
            ->assertJsonPath('data.0.reports_count', 1);

        // meta.counts สรุปยอดสำหรับ badge
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/trip-posts')
            ->assertOk()
            ->assertJsonPath('meta.counts.total', 2)
            ->assertJsonPath('meta.counts.reported', 1)
            ->assertJsonPath('meta.counts.hidden', 0);

        $this->assertNotNull($clean);
    }

    // ── เรื่องเล่า (story) ──────────────────────────────────────

    private function storyText(): string
    {
        return 'เดินขึ้นยอดตอนตีสี่ ลมแรงมาก แต่พอพระอาทิตย์ขึ้นคือคุ้มทุกก้าว ทะเลหมอกเต็มหุบเลย';
    }

    private function postStory(User $user, Trip $trip, array $overrides = []): TestResponse
    {
        return $this->actingAs($user, 'sanctum')
            ->post("/api/v1/trips/{$trip->slug}/posts", array_merge([
                'kind' => 'story',
                'title' => 'ทะเลหมอกที่รอคอย',
                'images' => [
                    UploadedFile::fake()->image('a.jpg', 1200, 800),
                    UploadedFile::fake()->image('b.jpg', 800, 1200),
                    UploadedFile::fake()->image('c.jpg', 800, 800),
                ],
                'cover_index' => 1,
                'place_name' => '  จุดชมวิว   ผาหล่มสัก ',
                'blocks' => json_encode([
                    ['type' => 'photo', 'photo' => 1],
                    ['type' => 'text', 'text' => "  {$this->storyText()}\r\n\r\n\r\n\r\nวันที่สองฝนตก  "],
                    ['type' => 'photo', 'photo' => 0, 'caption' => 'เต็นท์ของเรา'],
                    ['type' => 'text', 'text' => '   '],
                    ['type' => 'photo', 'photo' => 0],
                    ['type' => 'photo', 'photo' => 9],
                ]),
            ], $overrides), ['Accept' => 'application/json']);
    }

    public function test_traveler_publishes_a_story_with_cleaned_blocks(): void
    {
        $trip = $this->makeTrip();
        [$user] = $this->makeTraveler($trip);

        $response = $this->postStory($user, $trip)->assertCreated()
            ->assertJsonPath('data.kind', 'story')
            ->assertJsonPath('data.title', 'ทะเลหมอกที่รอคอย')
            ->assertJsonPath('data.place_name', 'จุดชมวิว ผาหล่มสัก')
            ->assertJsonCount(3, 'data.photos');

        $post = TripPost::findOrFail($response->json('data.id'));
        $this->assertSame(1, $post->cover_index);
        // ว่าง/ซ้ำ/เกินจำนวนรูปถูกทิ้ง ขึ้นบรรทัดเกินถูกยุบ รูปที่ไม่ได้วางต่อท้ายให้
        $this->assertSame([
            ['type' => 'photo', 'photo' => 1],
            ['type' => 'text', 'text' => $this->storyText()."\n\nวันที่สองฝนตก"],
            ['type' => 'photo', 'photo' => 0, 'caption' => 'เต็นท์ของเรา'],
            ['type' => 'photo', 'photo' => 2],
        ], $post->blocks);

        // รูปปกเป็นบล็อกแรก → หน้าเรื่องเล่าไม่โชว์ซ้ำใต้รูปหัว
        $blocks = $response->json('data.blocks');
        $this->assertSame('text', $blocks[0]['type']);
        $this->assertSame('เต็นท์ของเรา', $blocks[1]['caption']);
        $this->assertNotEmpty($blocks[1]['url']);
        $this->assertSame($response->json('data.photos.1.url'), $response->json('data.cover.url'));
        $this->assertStringEndsWith('/feed/'.$post->id, $response->json('data.share_url'));
    }

    public function test_story_needs_a_title_and_enough_text(): void
    {
        $trip = $this->makeTrip();
        [$user] = $this->makeTraveler($trip);

        $this->postStory($user, $trip, ['title' => ''])->assertStatus(422);
        $this->postStory($user, $trip, ['title' => 'สั้น'])->assertCreated();
        $this->postStory($user, $trip, [
            'blocks' => json_encode([['type' => 'text', 'text' => 'สนุกมาก']]),
        ])->assertStatus(422)->assertJsonPath('message', 'เล่าเรื่องอย่างน้อย 50 ตัวอักษร');
        $this->postStory($user, $trip, ['blocks' => 'not json'])->assertStatus(422);
        $this->assertSame(1, TripPost::count());
    }

    public function test_story_allows_more_photos_than_a_moment(): void
    {
        $trip = $this->makeTrip();
        [$user] = $this->makeTraveler($trip);
        $images = array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg", 400, 300), range(1, 8));

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/trips/{$trip->slug}/posts", ['images' => $images])
            ->assertStatus(422);

        $this->postStory($user, $trip, ['images' => $images])
            ->assertCreated()
            ->assertJsonCount(8, 'data.photos');
    }

    public function test_story_text_goes_through_the_content_filter(): void
    {
        config()->set('moderation.blocked_words.th', ['คำต้องห้ามทดสอบ']);
        $trip = $this->makeTrip();
        [$user] = $this->makeTraveler($trip);

        $this->postStory($user, $trip, [
            'blocks' => json_encode([['type' => 'text', 'text' => $this->storyText().' คำต้องห้ามทดสอบ']]),
        ])->assertStatus(422);
        $this->assertSame(0, TripPost::count());
    }

    public function test_single_post_is_public_and_hidden_posts_only_reach_their_owner(): void
    {
        $trip = $this->makeTrip();
        [$user] = $this->makeTraveler($trip);
        $id = $this->postStory($user, $trip)->json('data.id');

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/trip-posts/{$id}")
            ->assertOk()
            ->assertJsonPath('data.title', 'ทะเลหมอกที่รอคอย')
            ->assertJsonPath('data.liked_by_me', false);

        app(TripPostService::class)->hide(TripPost::findOrFail($id));

        $this->getJson("/api/v1/trip-posts/{$id}")->assertNotFound();
        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/trip-posts/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'hidden');
    }

    public function test_feed_filters_by_kind_province_and_excludes_a_post(): void
    {
        $trip = $this->makeTrip();
        $trip->update(['province' => 'loei']);
        $other = $this->makeTrip('other-trip');
        $other->update(['province' => 'tak']);
        [$user] = $this->makeTraveler($trip);
        [$otherUser] = $this->makeTraveler($other);

        $moment = $this->makePost($user, $trip);
        $story = $this->postStory($user, $trip)->json('data.id');
        $this->makePost($otherUser, $other);

        $this->getJson('/api/v1/trip-posts?kind=story')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $story)
            // ฟีดส่งแค่คำโปรย ไม่ส่งเนื้อหาทั้งเรื่อง
            ->assertJsonMissingPath('data.0.blocks');

        $this->getJson('/api/v1/trip-posts?province=loei')
            ->assertOk()->assertJsonCount(2, 'data');

        $this->getJson("/api/v1/trips/{$trip->slug}/posts?exclude={$story}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $moment->id);
    }

    public function test_shared_story_link_unfurls_with_its_own_title_and_text(): void
    {
        $trip = $this->makeTrip();
        [$user] = $this->makeTraveler($trip);
        $id = $this->postStory($user, $trip)->json('data.id');
        $this->app['auth']->forgetGuards();

        $html = $this->get("/feed/{$id}")->assertOk()->getContent();
        $this->assertStringContainsString('<meta property="og:title" content="ทะเลหมอกที่รอคอย', $html);
        $this->assertStringContainsString('BlogPosting', $html);
        $this->assertStringContainsString('ทะเลหมอกเต็มหุบเลย', $html);

        app(TripPostService::class)->hide(TripPost::findOrFail($id));
        $html = $this->get("/feed/{$id}")->assertOk()->getContent();
        $this->assertStringNotContainsString('ทะเลหมอกที่รอคอย', $html);
    }

    /** ปุ่ม "+" บนฟีดรวม — ได้เฉพาะทริปที่เคยไปจริง (เจ้าของหรือสมาชิก) ใหม่สุดก่อน */
    public function test_postable_trips_lists_only_trips_the_user_travelled(): void
    {
        $older = $this->makeTrip('older-trip');
        $newer = $this->makeTrip('newer-trip');
        $future = $this->makeTrip('future-trip');
        $cancelled = $this->makeTrip('cancelled-trip');

        [$user] = $this->makeTraveler($older, now()->subDays(30)->toDateString());

        // สมาชิกในใบจองของเพื่อน ก็นับว่าไปมาแล้ว
        [, $friendBooking] = $this->makeTraveler($newer, now()->subDays(3)->toDateString());
        BookingMember::create([
            'booking_id' => $friendBooking->id,
            'user_id' => $user->id,
            'role' => BookingMember::ROLE_COMPANION,
            'status' => BookingMember::STATUS_ACTIVE,
            'invited_by' => $friendBooking->user_id,
            'accepted_at' => now(),
        ]);

        // ยังไม่ถึงวันเดินทาง / รอบที่ยกเลิก — ยังโพสต์ไม่ได้
        foreach ([[$future, now()->addDays(5)->toDateString(), 'open'], [$cancelled, now()->subDays(5)->toDateString(), 'cancelled']] as [$trip, $date, $status]) {
            $schedule = $this->makeSchedule($trip, $date);
            $schedule->update(['status' => $status]);
            Booking::create([
                'booking_ref' => Booking::generateRef(),
                'user_id' => $user->id,
                'schedule_id' => $schedule->id,
                'qr_code' => Booking::generateQrCode(),
                'status' => 'confirmed',
                'total_amount' => 2000,
            ]);
        }

        $this->makePost($user, $older);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/trip-posts/trips')
            ->assertOk();

        $this->assertSame(['newer-trip', 'older-trip'], array_column($response->json('data'), 'slug'));
        $this->assertSame([0, 1], array_column($response->json('data'), 'my_posts_count'));

        // คนที่ยังไม่เคยไป — รายการว่าง (แอป/เว็บบอกว่าโพสต์ได้หลังกลับจากทริป)
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson('/api/v1/me/trip-posts/trips')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    /** ครีเอเตอร์/พาร์ทเนอร์ที่ active — เล่าทริปที่เปิดขายได้ทุกทริป ไม่ต้องเคยไป */
    public function test_active_creator_can_post_any_open_trip_without_travelling(): void
    {
        Setting::put(SiteSettings::KEY, array_merge(SiteSettings::all(), ['creator_program_enabled' => true]));

        $travelled = $this->makeTrip('travelled-trip');
        $popular = $this->makeTrip('popular-trip');
        $quiet = $this->makeTrip('quiet-trip');
        $draft = $this->makeTrip('draft-trip');
        Trip::whereKey($popular->id)->update(['views_count' => 500]);
        Trip::whereKey($quiet->id)->update(['views_count' => 10]);
        $draft->update(['status' => 'draft']);

        [$user] = $this->makeTraveler($travelled);
        $partner = Partner::create([
            'user_id' => $user->id, 'kind' => Partner::KIND_CREATOR, 'code' => 'CRT001',
            'display_name' => 'Creator', 'commission_type' => Partner::TYPE_PERCENT,
            'commission_rate' => 2, 'status' => Partner::STATUS_ACTIVE,
        ]);

        // ทริปที่เคยไปอยู่บนสุด แล้วต่อด้วยทริปที่เปิดขาย (คนดูเยอะก่อน) ไม่รวมทริปที่ไม่ได้เปิดขาย
        $rows = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/trip-posts/trips')
            ->assertOk()
            ->json('data');
        $this->assertSame(['travelled-trip', 'popular-trip', 'quiet-trip'], array_column($rows, 'slug'));
        $this->assertNotNull($rows[0]['last_travelled_on']);
        $this->assertNull($rows[1]['last_travelled_on']);

        $post = $this->makePost($user, $quiet);
        $this->assertNull($post->schedule_id);
        $this->postStory($user, $popular)->assertCreated();

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/trips/{$popular->slug}/posts")
            ->assertJsonPath('meta.can_post', true);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/trips/{$draft->slug}/posts", ['images' => [UploadedFile::fake()->image('a.jpg')]])
            ->assertStatus(422);

        // พักบัญชี = กลับไปเล่าได้เฉพาะทริปที่เคยไป
        $partner->update(['status' => Partner::STATUS_PAUSED]);
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/trips/{$popular->slug}/posts", ['images' => [UploadedFile::fake()->image('a.jpg')]])
            ->assertStatus(422);
        $this->assertSame(['travelled-trip'], array_column(
            $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/trip-posts/trips')->json('data'),
            'slug',
        ));
    }
}
