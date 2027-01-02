<?php

namespace Tests\Feature;

use App\Jobs\SendReviewInvitesJob;
use App\Jobs\SendReviewRemindersJob;
use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\BookingPassenger;
use App\Models\Review;
use App\Models\ReviewReminderOptOut;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** เตือนซ้ำให้รีวิว วันที่ 1 และ 4 หลังจบทริป แล้วหยุด */
class SendReviewRemindersJobTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_reminds_on_day_one_and_four_then_stops(): void
    {
        $user = User::factory()->create();
        $this->booking($user, '2026-05-08');

        Carbon::setTestNow(Carbon::parse('2026-05-08 20:00:00', 'Asia/Bangkok'));
        (new SendReviewInvitesJob)->handle();

        $sentOn = [];
        for ($day = 0; $day <= 15; $day++) {
            $before = $this->inviteCount($user);
            $this->runOn(Carbon::parse('2026-05-08', 'Asia/Bangkok')->addDays($day)->toDateString());
            if ($this->inviteCount($user) > $before) {
                $sentOn[] = $day;
            }
        }

        $this->assertSame([1, 4], $sentOn);
        $this->assertSame(3, $this->inviteCount($user));
    }

    public function test_running_twice_on_one_day_sends_once(): void
    {
        $user = User::factory()->create();
        $this->booking($user, '2026-05-08');

        $this->runOn('2026-05-09');
        $this->runOn('2026-05-09');

        $this->assertSame(1, $this->inviteCount($user));
    }

    public function test_skips_only_the_traveller_who_reviewed(): void
    {
        $owner = User::factory()->create();
        $companion = User::factory()->create();
        $booking = $this->booking($owner, '2026-05-08');
        BookingMember::create([
            'booking_id' => $booking->id,
            'user_id' => $companion->id,
            'role' => BookingMember::ROLE_COMPANION,
            'status' => BookingMember::STATUS_ACTIVE,
            'invited_by' => $owner->id,
            'accepted_at' => now(),
        ]);
        Review::create([
            'user_id' => $owner->id,
            'booking_id' => $booking->id,
            'trip_id' => $booking->schedule->trip_id,
            'rating' => 2,
            'comment' => 'รีวิวไปแล้ว',
        ]);

        $this->runOn('2026-05-09');

        $this->assertSame(0, $this->inviteCount($owner));
        $this->assertSame(1, $this->inviteCount($companion));
    }

    public function test_opting_out_in_the_app_stops_the_reminders(): void
    {
        $user = User::factory()->create();
        $booking = $this->booking($user, '2026-05-08');

        foreach ([1, 2] as $tap) {
            $this->actingAs($user, 'sanctum')
                ->postJson('/api/v1/reviews/reminder-opt-out', ['booking_id' => $booking->id])
                ->assertOk();
        }
        $this->assertSame(1, ReviewReminderOptOut::count());

        $this->runOn('2026-05-09');
        $this->runOn('2026-05-12');

        $this->assertSame(0, $this->inviteCount($user));
    }

    public function test_a_stranger_cannot_opt_out_for_someone_else(): void
    {
        $booking = $this->booking(User::factory()->create(), '2026-05-08');

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/v1/reviews/reminder-opt-out', ['booking_id' => $booking->id])
            ->assertNotFound();

        $this->assertSame(0, ReviewReminderOptOut::count());
    }

    public function test_skips_bookings_where_nobody_travelled(): void
    {
        $stayedHome = User::factory()->create();
        $missedVan = User::factory()->create();
        $joinedLater = User::factory()->create();
        $this->passenger($this->booking($stayedHome, '2026-05-08'), ['not_going_at' => now()]);
        $this->passenger($this->booking($missedVan, '2026-05-08'), ['missed_pickup_at' => now()]);
        $this->passenger($this->booking($joinedLater, '2026-05-08'), ['missed_pickup_at' => now(), 'checked_in_at' => now()]);

        $this->runOn('2026-05-09');

        $this->assertSame(0, $this->inviteCount($stayedHome));
        $this->assertSame(0, $this->inviteCount($missedVan));
        $this->assertSame(1, $this->inviteCount($joinedLater));
    }

    public function test_skips_cancelled_rounds_and_bookings(): void
    {
        $user = User::factory()->create();
        $this->booking($user, '2026-05-08')->schedule->update(['status' => 'cancelled']);
        $this->booking($user, '2026-05-08')->update(['status' => 'cancelled']);

        $this->runOn('2026-05-09');

        $this->assertSame(0, $this->inviteCount($user));
    }

    public function test_staff_who_booked_for_a_customer_are_not_reminded(): void
    {
        Role::findOrCreate('admin');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->booking($admin, '2026-05-08');

        $this->runOn('2026-05-09');

        $this->assertSame(0, $this->inviteCount($admin));
    }

    public function test_one_reminder_a_day_even_with_several_trips(): void
    {
        $user = User::factory()->create();
        $this->booking($user, '2026-05-08');
        $this->booking($user, '2026-05-08');
        $this->booking($user, '2026-05-11');

        $this->runOn('2026-05-12');
        $this->runOn('2026-05-12');

        $this->assertSame(1, $this->inviteCount($user));
    }

    private function runOn(string $date): void
    {
        Carbon::setTestNow(Carbon::parse("{$date} 11:55:00", 'Asia/Bangkok'));
        (new SendReviewRemindersJob)->handle();
    }

    private function inviteCount(User $user): int
    {
        return SmartNotification::where('user_id', $user->id)->where('type', 'review_invite')->count();
    }

    /** @param array<string, mixed> $attributes */
    private function passenger(Booking $booking, array $attributes): void
    {
        BookingPassenger::create(['booking_id' => $booking->id, 'name' => 'ผู้เดินทาง'])
            ->forceFill($attributes)
            ->save();
    }

    private function booking(User $user, string $returnDate): Booking
    {
        $trip = Trip::create([
            'title' => 'Test Trip',
            'slug' => 'test-trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'Khao Yai',
            'difficulty' => 'easy',
            'duration_days' => 2,
            'max_participants' => 10,
            'price_per_person' => 1500,
            'status' => 'active',
        ]);

        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => '2026-05-07',
            'return_date' => $returnDate,
            'total_seats' => 10,
            'booked_seats' => 1,
            'transport_type' => 'van',
            'status' => 'open',
        ]);

        return Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $user->id,
            'schedule_id' => $schedule->id,
            'status' => 'confirmed',
            'total_amount' => 1500,
            'paid_amount' => 1500,
        ]);
    }
}
