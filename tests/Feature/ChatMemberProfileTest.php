<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\ChatMemberIntro;
use App\Models\SchedulePickupPoint;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\TripChatFixtures;
use Tests\TestCase;

class ChatMemberProfileTest extends TestCase
{
    use RefreshDatabase;
    use TripChatFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeTripChatPushes();
    }

    /** ทริปที่เดินจบไปแล้วของ $user (รอบในอดีต) — คืนรอบนั้น */
    private function pastTrip(User $user, string $title, string $difficulty = 'medium', string $date = '-40 days', ?TripSchedule $schedule = null): TripSchedule
    {
        if ($schedule === null) {
            $trip = Trip::create([
                'title' => $title,
                'slug' => 'past-'.uniqid(),
                'type' => 'trekking',
                'location' => 'ตาก',
                'difficulty' => $difficulty,
                'duration_days' => 3,
                'distance_km' => 24.5,
                'elevation_gain_m' => 1200,
                'max_participants' => 10,
                'price_per_person' => 3500,
                'status' => 'active',
            ]);
            $schedule = TripSchedule::create([
                'trip_id' => $trip->id,
                'departure_date' => now()->modify($date)->toDateString(),
                'return_date' => now()->modify($date)->addDays(2)->toDateString(),
                'total_seats' => 10,
                'booked_seats' => 0,
                'transport_type' => 'van',
                'status' => 'open',
            ]);
        }

        Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $user->id,
            'schedule_id' => $schedule->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'completed',
            'total_amount' => 3500,
        ]);

        return $schedule;
    }

    public function test_room_member_sees_level_stats_places_and_trips_together(): void
    {
        $schedule = $this->tripSchedule();
        [$viewer] = $this->party($schedule, ['เอ']);
        [$other] = $this->party($schedule, ['บี']);
        $other->update(['nickname' => 'บี']);

        $shared = $this->pastTrip($other, 'ป่าแม่วงก์', 'hard', '-90 days');
        $this->pastTrip($viewer, 'ป่าแม่วงก์', schedule: $shared);
        $this->pastTrip($other, 'ทีลอซู', 'medium', '-20 days');

        ChatMemberIntro::create([
            'schedule_id' => $schedule->id,
            'user_id' => $other->id,
            'hometown' => 'เชียงใหม่',
            'experience' => 'lots',
        ]);

        $res = $this->actingAs($viewer, 'sanctum')
            ->getJson($this->chatUrl($schedule, "members/{$other->id}"))
            ->assertOk()
            ->assertJsonPath('data.name', 'บี')
            ->assertJsonPath('data.role', 'customer')
            ->assertJsonPath('data.is_me', false)
            ->assertJsonPath('data.limited', false)
            ->assertJsonPath('data.tier_level', 2)
            ->assertJsonPath('data.stats.trips_count', 2)
            ->assertJsonPath('data.places_total', 2)
            ->assertJsonPath('data.hardest_difficulty', 'hard')
            ->assertJsonPath('data.intro.hometown', 'เชียงใหม่')
            ->assertJsonPath('data.intro.experience', 'lots')
            ->assertJsonPath('data.together.0.title', 'ป่าแม่วงก์')
            ->assertJsonPath('data.contact.status', 'none');

        // ล่าสุดก่อน และบอกแค่ปี ไม่บอกวันเดินทาง
        $this->assertSame('ทีลอซู', $res->json('data.places.0.title'));
        $this->assertArrayHasKey('last_year', $res->json('data.places.0'));
        $this->assertArrayNotHasKey('departure_date', $res->json('data.places.0'));
        // ไม่มีข้อมูลติดต่อหลุดมา
        $this->assertArrayNotHasKey('phone', $res->json('data'));
        $this->assertArrayNotHasKey('email', $res->json('data'));
        $this->assertContains('first_summit', array_column($res->json('data.badges'), 'key'));
    }

    public function test_outsider_and_non_member_targets_are_refused(): void
    {
        $schedule = $this->tripSchedule();
        [$member] = $this->party($schedule, ['เอ']);
        $outsider = User::factory()->create();

        $this->actingAs($outsider, 'sanctum')
            ->getJson($this->chatUrl($schedule, "members/{$member->id}"))
            ->assertForbidden();

        $this->actingAs($member, 'sanctum')
            ->getJson($this->chatUrl($schedule, "members/{$outsider->id}"))
            ->assertNotFound();
    }

    public function test_block_between_members_hides_history(): void
    {
        $schedule = $this->tripSchedule();
        [$viewer] = $this->party($schedule, ['เอ']);
        [$other] = $this->party($schedule, ['บี']);
        $this->pastTrip($other, 'ป่าแม่วงก์');

        UserBlock::create(['blocker_id' => $other->id, 'blocked_id' => $viewer->id]);

        $res = $this->actingAs($viewer, 'sanctum')
            ->getJson($this->chatUrl($schedule, "members/{$other->id}"))
            ->assertOk()
            ->assertJsonPath('data.limited', true);

        $this->assertArrayNotHasKey('places', $res->json('data'));
        $this->assertArrayNotHasKey('stats', $res->json('data'));
    }

    public function test_staff_profile_carries_completed_rounds(): void
    {
        $schedule = $this->tripSchedule();
        [$viewer] = $this->party($schedule, ['เอ']);
        $staff = $this->staffOf($schedule);

        $past = $this->tripSchedule([
            'departure_date' => now()->subDays(30)->toDateString(),
            'return_date' => now()->subDays(29)->toDateString(),
        ]);
        $past->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        $this->actingAs($viewer, 'sanctum')
            ->getJson($this->chatUrl($schedule, "members/{$staff->id}"))
            ->assertOk()
            ->assertJsonPath('data.role', 'staff')
            ->assertJsonPath('data.staff.completed_jobs', 1)
            ->assertJsonPath('data.staff.rating_avg', null);
    }

    public function test_own_profile_has_no_contact_or_together_block(): void
    {
        $schedule = $this->tripSchedule();
        [$viewer] = $this->party($schedule, ['เอ']);

        $this->actingAs($viewer, 'sanctum')
            ->getJson($this->chatUrl($schedule, "members/{$viewer->id}"))
            ->assertOk()
            ->assertJsonPath('data.is_me', true)
            ->assertJsonPath('data.contact', null)
            ->assertJsonPath('data.together', []);
    }

    // ── มุมมองทีมงาน ───────────────────────────────────────────────────────

    public function test_staff_sees_owner_phone_pickup_and_boarding_of_each_seat(): void
    {
        $schedule = $this->tripSchedule();
        $point = SchedulePickupPoint::create([
            'schedule_id' => $schedule->id,
            'region' => 'bangkok',
            'region_label' => 'กรุงเทพฯ',
            'pickup_location' => 'ปั๊ม ปตท. วิภาวดี',
            'pickup_time' => '05:30',
            'price' => 0,
        ]);
        [$owner, $booking, $passengers] = $this->party($schedule, ['เอ', 'เพื่อนเอ'], ['pickup_point_id' => $point->id]);
        $passengers[0]->forceFill(['phone' => '089-999-9999', 'emergency_contact' => 'แม่', 'emergency_phone' => '0822222222'])->save();
        $passengers[1]->forceFill(['checked_in_at' => now()])->save();
        $staff = $this->staffOf($schedule);

        $res = $this->actingAs($staff, 'sanctum')
            ->getJson($this->chatUrl($schedule, "members/{$owner->id}"))
            ->assertOk()
            ->assertJsonPath('data.team.phone', '0899999999')
            ->assertJsonPath('data.team.emergency_contact', 'แม่')
            ->assertJsonPath('data.team.emergency_phone', '0822222222')
            ->assertJsonPath('data.team.booking_refs.0', $booking->booking_ref)
            ->assertJsonCount(2, 'data.team.seats');

        $seats = collect($res->json('data.team.seats'))->keyBy('name');
        $this->assertTrue($seats['เอ']['is_self']);
        $this->assertSame('waiting', $seats['เอ']['status']);
        $this->assertSame('ปั๊ม ปตท. วิภาวดี', $seats['เอ']['pickup_label']);
        $this->assertSame('05:30', $seats['เอ']['pickup_time']);
        $this->assertFalse($seats['เพื่อนเอ']['is_self']);
        $this->assertSame('checked_in', $seats['เพื่อนเอ']['status']);
    }

    public function test_staff_gets_a_linked_members_own_seat_phone(): void
    {
        $schedule = $this->tripSchedule();
        [, $booking, $passengers] = $this->party($schedule, ['เอ', 'ปิติ']);
        $piti = User::factory()->create(['phone' => '0800000000']);
        $passengers[1]->forceFill(['phone' => '0855555555', 'not_going_at' => now()])->save();
        BookingMember::create([
            'booking_id' => $booking->id,
            'user_id' => $piti->id,
            'passenger_id' => $passengers[1]->id,
            'role' => 'member',
            'status' => BookingMember::STATUS_ACTIVE,
        ]);
        $staff = $this->staffOf($schedule);

        $this->actingAs($staff, 'sanctum')
            ->getJson($this->chatUrl($schedule, "members/{$piti->id}"))
            ->assertOk()
            ->assertJsonPath('data.team.phone', '0855555555')
            ->assertJsonCount(1, 'data.team.seats')
            ->assertJsonPath('data.team.seats.0.name', 'ปิติ')
            ->assertJsonPath('data.team.seats.0.is_self', true)
            ->assertJsonPath('data.team.seats.0.status', 'not_going');
    }

    public function test_travellers_never_get_the_team_block(): void
    {
        $schedule = $this->tripSchedule();
        [$viewer] = $this->party($schedule, ['เอ']);
        [$other] = $this->party($schedule, ['บี']);
        $staff = $this->staffOf($schedule);

        $this->actingAs($viewer, 'sanctum')
            ->getJson($this->chatUrl($schedule, "members/{$other->id}"))
            ->assertOk()
            ->assertJsonPath('data.team', null);

        // ทีมงานดูทีมงานด้วยกันก็ไม่มี (ไม่ใช่ลูกทริป)
        $this->actingAs($viewer, 'sanctum')
            ->getJson($this->chatUrl($schedule, "members/{$staff->id}"))
            ->assertOk()
            ->assertJsonPath('data.team', null);
    }
}
