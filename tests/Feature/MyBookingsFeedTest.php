<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\Stay;
use App\Models\StayBooking;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\VanHire;
use App\Models\VanHirePackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** หน้า "การจองของฉัน" บนเว็บ — ทริป เที่ยวบิน ที่พัก รวมในรายการเดียว (GET me/bookings) */
class MyBookingsFeedTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    private function trip(User $user, string $status, int $departIn, string $title, array $extra = [], string $transport = 'van'): Booking
    {
        $trip = Trip::create([
            'title' => $title,
            'slug' => 'trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เลย',
            'region' => 'northeast',
            'difficulty' => 'medium',
            'duration_days' => 2,
            'max_participants' => 20,
            'price_per_person' => 2500,
            'status' => 'active',
        ]);
        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now('Asia/Bangkok')->addDays($departIn)->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDays($departIn + 1)->toDateString(),
            'total_seats' => 20,
            'booked_seats' => 1,
            'transport_type' => $transport,
            'status' => 'open',
        ]);
        $booking = Booking::create([
            'booking_ref' => sprintf('LLK-20260101-%04d', ++$this->seq),
            'user_id' => $user->id,
            'schedule_id' => $schedule->id,
            'status' => $status,
            'total_amount' => 2500,
            'paid_amount' => 0,
        ]);
        if ($extra) {
            $booking->forceFill($extra)->save();
        }

        return $booking;
    }

    private function stay(User $user, string $status, int $checkInDays, string $name, ?string $refundStatus = null): StayBooking
    {
        $stay = Stay::create([
            'name' => $name,
            'slug' => 'stay-'.uniqid(),
            'type' => 'homestay',
            'community_name' => 'ชุมชน',
            'province' => 'เชียงใหม่',
            'booking_mode' => Stay::MODE_INSTANT,
            'cancellation_policy' => 'moderate',
            'commission_percent' => 10,
            'status' => Stay::STATUS_ACTIVE,
            'host_token' => Stay::newHostToken(),
        ]);
        $room = $stay->roomTypes()->create([
            'name' => 'ห้องคู่', 'units' => 2, 'base_guests' => 2, 'max_guests' => 3, 'price_per_night' => 1000,
        ]);
        $in = now('Asia/Bangkok')->addDays($checkInDays);

        return StayBooking::create([
            'ref' => sprintf('LLK-STAY-260101-%04d', ++$this->seq),
            'user_id' => $user->id,
            'stay_id' => $stay->id,
            'room_type_id' => $room->id,
            'room_name' => 'ห้องคู่',
            'check_in' => $in->toDateString(),
            'check_out' => $in->copy()->addDay()->toDateString(),
            'nights' => 1,
            'units' => 1,
            'guests' => 2,
            'guest_name' => 'สมหญิง',
            'guest_phone' => '0899999999',
            'status' => $status,
            'booking_mode' => Stay::MODE_INSTANT,
            'total_amount' => 1000,
            'commission_percent' => 10,
            'cancellation_policy' => 'moderate',
            'refund_status' => $refundStatus,
        ]);
    }

    private function seedMixed(User $user): void
    {
        $this->trip($user, 'confirmed', 10, 'ทริปข้างหน้า');
        $this->trip($user, 'confirmed', -20, 'ทริปเดินทางแล้ว');
        $this->trip($user, 'cancelled', 5, 'ยกเลิกไม่มีเงินคืน');
        $this->trip($user, 'cancelled', 8, 'ยกเลิกรอเงินคืน', ['refund_status' => 'processing', 'paid_amount' => 2500]);
        $this->trip($user, 'confirmed', 30, 'บินไปญี่ปุ่น', [], 'flight');
        $this->stay($user, StayBooking::STATUS_CONFIRMED, 3, 'ที่พักข้างหน้า');
        $this->stay($user, StayBooking::STATUS_COMPLETED, -40, 'ที่พักเคยไป');
        $this->stay($user, StayBooking::STATUS_CANCELLED, 6, 'ที่พักรอเงินคืน', StayBooking::REFUND_PENDING);
    }

    private function names(array $items): array
    {
        return array_map(
            fn ($i) => $i['type'] === 'stay' ? $i['booking']['stay']['name'] : $i['booking']['schedule']['trip']['title'],
            $items,
        );
    }

    public function test_all_tab_mixes_trips_and_stays_upcoming_first(): void
    {
        $user = User::factory()->create();
        $this->seedMixed($user);

        $res = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/bookings?per_page=30')
            ->assertOk()
            ->assertJsonPath('meta.counts', ['all' => 8, 'upcoming' => 3, 'past' => 3, 'refund' => 2])
            ->assertJsonPath('meta.kinds', ['trip' => 4, 'flight' => 1, 'stay' => 3, 'van' => 0]);

        $this->assertSame([
            // เร็ว ๆ นี้: ใกล้ถึงก่อน
            'ที่พักข้างหน้า', 'ทริปข้างหน้า', 'บินไปญี่ปุ่น',
            // ที่เหลือ: ล่าสุดก่อน
            'ยกเลิกรอเงินคืน', 'ที่พักรอเงินคืน', 'ยกเลิกไม่มีเงินคืน', 'ทริปเดินทางแล้ว', 'ที่พักเคยไป',
        ], $this->names($res->json('data')));
    }

    public function test_refund_tab_holds_only_cancellations_with_money_to_return(): void
    {
        $user = User::factory()->create();
        $this->seedMixed($user);

        $res = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/bookings?tab=refund')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->assertSame(['ยกเลิกรอเงินคืน', 'ที่พักรอเงินคืน'], $this->names($res->json('data')));
        $this->assertSame(['refund', 'refund'], array_column($res->json('data'), 'bucket'));
    }

    public function test_past_tab_includes_cancellations_without_a_refund(): void
    {
        $user = User::factory()->create();
        $this->seedMixed($user);

        $res = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/bookings?tab=past')->assertOk();

        $this->assertSame(['ยกเลิกไม่มีเงินคืน', 'ทริปเดินทางแล้ว', 'ที่พักเคยไป'], $this->names($res->json('data')));
    }

    public function test_kind_filter_narrows_list_and_counts(): void
    {
        $user = User::factory()->create();
        $this->seedMixed($user);

        $res = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/bookings?kind=stay')
            ->assertOk()
            ->assertJsonPath('meta.counts', ['all' => 3, 'upcoming' => 1, 'past' => 1, 'refund' => 1]);
        $this->assertSame(['stay', 'stay', 'stay'], array_column($res->json('data'), 'type'));

        $flights = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/bookings?kind=flight')->assertOk();
        $this->assertSame(['บินไปญี่ปุ่น'], $this->names($flights->json('data')));
    }

    private function van(User $user, string $status, int $startIn, ?string $refundStatus = null): VanHire
    {
        $package = VanHirePackage::firstOrCreate(['title' => 'เหมารถตู้เชียงใหม่'], [
            'area' => 'เชียงใหม่',
            'hours_per_day' => 10,
            'vehicle_tiers' => [['key' => 'van', 'label' => 'รถตู้ 9 ที่', 'max_passengers' => 9, 'price' => 2500]],
            'min_days' => 1,
            'max_days' => 3,
            'min_days_ahead' => 2,
            'cover_image' => 'https://cdn.test/van.jpg',
        ]);
        $start = now('Asia/Bangkok')->startOfDay()->addDays($startIn);

        return VanHire::create([
            'ref' => 'LLK-VAN-T'.(++$this->seq),
            'van_hire_package_id' => $package->id,
            'user_id' => $user->id,
            'start_date' => $start->toDateString(),
            'end_date' => $start->toDateString(),
            'days' => 1,
            'start_time' => '08:00',
            'pickup_name' => 'โรงแรม',
            'pickup_lat' => 18.79,
            'pickup_lng' => 98.98,
            'passengers' => 4,
            'luggage' => 2,
            'vehicle_key' => 'van',
            'vehicle_label' => 'รถตู้ 9 ที่',
            'price_per_day' => 2500,
            'total_amount' => 2500,
            'contact_name' => 'ลูกค้า',
            'contact_phone' => '0811111111',
            'status' => $status,
            'refund_status' => $refundStatus,
        ]);
    }

    public function test_van_hires_join_the_feed_as_their_own_kind(): void
    {
        $user = User::factory()->create();
        $this->seedMixed($user);
        $this->van($user, VanHire::STATUS_AWAITING_PAYMENT, 4);
        $this->van($user, VanHire::STATUS_COMPLETED, -10);
        $this->van($user, VanHire::STATUS_CANCELLED, 6, VanHire::REFUND_PENDING);
        $this->van(User::factory()->create(), VanHire::STATUS_CONFIRMED, 5);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/bookings?per_page=30')
            ->assertOk()
            ->assertJsonPath('meta.kinds.van', 3)
            ->assertJsonPath('meta.counts', ['all' => 11, 'upcoming' => 4, 'past' => 4, 'refund' => 3]);

        $res = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/bookings?kind=van')
            ->assertOk()
            ->assertJsonPath('meta.counts', ['all' => 3, 'upcoming' => 1, 'past' => 1, 'refund' => 1]);
        $items = $res->json('data');
        $this->assertSame(['van', 'van', 'van'], array_column($items, 'type'));
        $this->assertSame(['upcoming', 'refund', 'past'], array_column($items, 'bucket'));
        // ใบที่รอจ่ายขึ้นก่อน พร้อมปุ่มจ่ายต่อและรูปแพ็กเกจ
        $this->assertTrue($items[0]['booking']['can_pay']);
        $this->assertSame('เหมารถตู้เชียงใหม่', $items[0]['booking']['package_title']);
        $this->assertSame('https://cdn.test/van.jpg', $items[0]['booking']['package_image']);
    }

    public function test_pages_and_companion_bookings(): void
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $this->seedMixed($user);
        $shared = $this->trip($owner, 'confirmed', 15, 'ทริปของเพื่อน');
        BookingMember::create(['booking_id' => $shared->id, 'user_id' => $user->id, 'status' => BookingMember::STATUS_ACTIVE]);

        $page1 = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/bookings?per_page=4')
            ->assertOk()
            ->assertJsonPath('meta.total', 9)
            ->assertJsonPath('meta.last_page', 3)
            ->json('data');
        $page3 = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/bookings?per_page=4&page=3')->assertOk()->json('data');

        $this->assertContains('ทริปของเพื่อน', $this->names($page1));
        $this->assertCount(1, $page3);
    }

    public function test_never_shows_someone_elses_stays_or_trips(): void
    {
        $user = User::factory()->create();
        $this->seedMixed(User::factory()->create());

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/bookings')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonCount(0, 'data');
    }
}
