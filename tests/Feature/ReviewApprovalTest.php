<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Review;
use App\Models\Setting;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\MediaDisk;
use App\Support\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * โหมด "รีวิวต้องให้แอดมินอนุมัติก่อนแสดง" (SiteSettings review_requires_approval)
 */
class ReviewApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-05-08 20:30:00', 'Asia/Bangkok'));

        Role::findOrCreate('admin', 'web');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function requireApproval(bool $on = true): void
    {
        Setting::put(SiteSettings::KEY, array_merge(SiteSettings::DEFAULTS, [
            'review_requires_approval' => $on,
        ]));
    }

    private function finishedBooking(User $owner): Booking
    {
        $trip = Trip::create([
            'title' => 'ภูกระดึง',
            'slug' => 'approval-trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เลย',
            'difficulty' => 'easy',
            'duration_days' => 2,
            'max_participants' => 10,
            'price_per_person' => 1500,
            'status' => 'active',
        ]);

        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => '2026-05-07',
            'return_date' => '2026-05-08',
            'total_seats' => 10,
            'booked_seats' => 1,
            'transport_type' => 'van',
            'status' => 'open',
        ]);

        return Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $owner->id,
            'schedule_id' => $schedule->id,
            'status' => 'confirmed',
            'total_amount' => 1500,
            'paid_amount' => 1500,
        ]);
    }

    private function postReview(User $user, Booking $booking, array $extra = [])
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/v1/reviews', array_merge([
            'booking_id' => $booking->id,
            'rating' => 5,
            'comment' => str_repeat('ทริปนี้ดีมาก ทีมงานดูแลทั่วถึง ', 5),
            'images' => [MediaDisk::url('reviews/'.uniqid().'.jpg')],
        ], $extra));
    }

    public function test_reviews_show_immediately_when_approval_is_off(): void
    {
        $user = User::factory()->create();
        $booking = $this->finishedBooking($user);

        $this->postReview($user, $booking)
            ->assertCreated()
            ->assertJsonPath('data.awaiting_approval', false)
            ->assertJsonPath('data.coins_earned', 7);

        $this->getJson('/api/v1/reviews?trip_id='.$booking->schedule->trip_id)
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_review_waits_for_admin_and_customer_still_sees_it(): void
    {
        $this->requireApproval();
        $user = User::factory()->create();
        $booking = $this->finishedBooking($user);

        $id = $this->postReview($user, $booking)
            ->assertCreated()
            ->assertJsonPath('data.awaiting_approval', true)
            ->assertJsonPath('data.is_approved', false)
            ->assertJsonPath('data.coins_earned', 0)
            ->assertJsonPath('data.coins_pending', 7)
            ->assertJsonPath('message', 'ส่งรีวิวแล้ว ทีมงานจะตรวจก่อนแสดงบนหน้าทริป')
            ->json('data.id');

        // ไม่ขึ้นหน้าทริป แต่ผู้รีวิวเห็นของตัวเองพร้อมสถานะ
        $this->getJson('/api/v1/reviews?trip_id='.$booking->schedule->trip_id)
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/reviews/my')
            ->assertOk()
            ->assertJsonPath('data.0.awaiting_approval', true);

        $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/admin/reviews/summary')
            ->assertOk()
            ->assertJsonPath('data.pending', 1)
            ->assertJsonPath('data.requires_approval', true);
        $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/admin/reviews?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.pending_count', 1);

        $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/admin/reviews/{$id}/approve")
            ->assertOk();

        $review = Review::find($id);
        $this->assertTrue($review->is_approved);
        $this->assertFalse($review->awaiting_approval);
        $this->assertSame(7, (int) $user->fresh()->coin_balance);
        $this->assertDatabaseHas('smart_notifications', ['user_id' => $user->id, 'type' => 'review_approved']);

        $this->getJson('/api/v1/reviews?trip_id='.$booking->schedule->trip_id)
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_rejecting_keeps_it_hidden_without_coins_or_a_push(): void
    {
        $this->requireApproval();
        $user = User::factory()->create();
        $id = $this->postReview($user, $this->finishedBooking($user))->json('data.id');

        $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/admin/reviews/{$id}/reject")
            ->assertOk();

        $review = Review::find($id);
        $this->assertFalse($review->is_approved);
        $this->assertFalse($review->awaiting_approval);
        $this->assertSame(0, (int) $user->fresh()->coin_balance);
        $this->assertSame(0, SmartNotification::where('type', 'review_approved')->count());
        $this->assertSame(0, Review::where('awaiting_approval', true)->count());
    }

    public function test_editing_an_approved_review_sends_it_back_for_approval(): void
    {
        $this->requireApproval();
        $user = User::factory()->create();
        $id = $this->postReview($user, $this->finishedBooking($user))->json('data.id');
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/admin/reviews/{$id}/approve")->assertOk();

        // ดาวอย่างเดียวไม่ต้องตรวจใหม่
        $this->actingAs($user, 'sanctum')->putJson("/api/v1/reviews/{$id}", ['rating' => 4])
            ->assertOk()
            ->assertJsonPath('data.awaiting_approval', false);

        $this->actingAs($user, 'sanctum')->putJson("/api/v1/reviews/{$id}", ['comment' => 'แก้ข้อความใหม่ทั้งหมด'])
            ->assertOk()
            ->assertJsonPath('data.awaiting_approval', true);

        // Coin ที่ได้ไปแล้วไม่ถูกถอนเพราะแก้รีวิว
        $this->assertSame(7, (int) $user->fresh()->coin_balance);
    }

    public function test_staff_posting_for_a_customer_skips_the_queue(): void
    {
        $this->requireApproval();
        $booking = $this->finishedBooking($this->admin);

        $this->postReview($this->admin, $booking)
            ->assertCreated()
            ->assertJsonPath('data.awaiting_approval', false);
    }

    public function test_approve_all_pending_and_toggle_from_settings(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/admin/settings/site', array_merge(SiteSettings::DEFAULTS, [
                'review_requires_approval' => true,
            ]))
            ->assertOk();
        $this->assertTrue(SiteSettings::bool('review_requires_approval'));

        foreach (range(1, 3) as $i) {
            $user = User::factory()->create();
            $this->postReview($user, $this->finishedBooking($user))->assertCreated();
        }

        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/admin/reviews/approve-pending')
            ->assertOk()
            ->assertJsonPath('data.approved', 3);

        $this->assertSame(0, Review::where('awaiting_approval', true)->count());
        $this->assertSame(3, Review::where('is_approved', true)->count());
    }
}
