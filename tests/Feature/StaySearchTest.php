<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Stay;
use App\Models\StayBooking;
use App\Models\StayRoomType;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * กล่องค้นหาหน้า "ที่พักชุมชนใกล้ทริป" — ค้นด้วยวันที่/จำนวนคน และช่อง "ใกล้ทริปไหน"
 */
class StaySearchTest extends TestCase
{
    use RefreshDatabase;

    private function stay(array $overrides = []): Stay
    {
        return Stay::create(array_merge([
            'name' => 'บ้านดินริมดอย',
            'slug' => 'baan-din-'.uniqid(),
            'type' => 'homestay',
            'community_name' => 'ชุมชนบ้านแม่กลางหลวง',
            'province' => 'เชียงใหม่',
            'district' => 'จอมทอง',
            'address' => '99 หมู่ 5',
            'host_name' => 'ลุงคำ',
            'host_phone' => '0811111111',
            'booking_mode' => Stay::MODE_INSTANT,
            'cancellation_policy' => 'moderate',
            'commission_percent' => 10,
            'status' => Stay::STATUS_ACTIVE,
            'host_token' => Stay::newHostToken(),
        ], $overrides));
    }

    private function room(Stay $stay, array $overrides = []): StayRoomType
    {
        return $stay->roomTypes()->create(array_merge([
            'name' => 'ห้องคู่วิวนา',
            'units' => 1,
            'base_guests' => 2,
            'max_guests' => 3,
            'price_per_night' => 1000,
            'extra_guest_price' => 300,
        ], $overrides));
    }

    private function monday(): Carbon
    {
        return now('Asia/Bangkok')->startOfDay()->addWeeks(3)->startOfWeek(Carbon::MONDAY);
    }

    private function trip(): Trip
    {
        return Trip::create([
            'title' => 'ดอยอินทนนท์', 'slug' => 'doi-'.uniqid(), 'type' => 'trekking', 'location' => 'เชียงใหม่',
            'difficulty' => 'easy', 'duration_days' => 2, 'max_participants' => 10, 'price_per_person' => 2000, 'status' => 'active',
        ]);
    }

    public function test_dates_hide_full_stays_and_return_the_cheapest_total(): void
    {
        $in = $this->monday();
        $out = $in->copy()->addDays(2);

        $open = $this->stay(['name' => 'ว่าง']);
        $this->room($open, ['name' => 'ห้องแพง', 'price_per_night' => 1500]);
        $this->room($open, ['name' => 'ห้องถูก', 'price_per_night' => 900]);

        $full = $this->stay(['name' => 'เต็ม']);
        $fullRoom = $this->room($full);
        StayBooking::create([
            'ref' => 'LLK-STAY-TEST-0001', 'user_id' => User::factory()->create()->id, 'stay_id' => $full->id,
            'room_type_id' => $fullRoom->id, 'room_name' => $fullRoom->name, 'check_in' => $in->toDateString(),
            'check_out' => $out->toDateString(), 'nights' => 2, 'units' => 1, 'guests' => 2,
            'guest_name' => 'ก', 'guest_phone' => '0800000000', 'status' => StayBooking::STATUS_CONFIRMED, 'booking_mode' => Stay::MODE_INSTANT,
            'total_amount' => 2000, 'commission_percent' => 10, 'commission_amount' => 200, 'host_amount' => 1800,
        ]);

        // ไม่ใส่วัน = เห็นทุกที่ ไม่มี offer
        $this->getJson('/api/v1/stays')->assertOk()
            ->assertJsonCount(2, 'data.stays')
            ->assertJsonPath('data.search', null)
            ->assertJsonPath('data.stays.0.offer', null);

        $res = $this->getJson('/api/v1/stays?'.http_build_query([
            'check_in' => $in->toDateString(), 'check_out' => $out->toDateString(), 'guests' => 2,
        ]))->assertOk();

        $res->assertJsonCount(1, 'data.stays')
            ->assertJsonPath('data.stays.0.name', 'ว่าง')
            ->assertJsonPath('data.stays.0.offer.room_name', 'ห้องถูก')
            ->assertJsonPath('data.stays.0.offer.nights', 2)
            ->assertJsonPath('data.stays.0.offer.units', 1)
            ->assertJsonPath('data.search.nights', 2)
            ->assertJsonPath('data.search.full_count', 1);
        $this->assertEquals(1800, $res->json('data.stays.0.offer.total_amount'));

        // 6 คน: ห้องละ 3 คน ห้องละ 1 หลัง → ไม่มีห้องไหนพอ
        $this->getJson('/api/v1/stays?'.http_build_query([
            'check_in' => $in->toDateString(), 'check_out' => $out->toDateString(), 'guests' => 6,
        ]))->assertOk()->assertJsonCount(0, 'data.stays')->assertJsonPath('data.search.full_count', 2);
    }

    public function test_bad_dates_are_rejected(): void
    {
        $in = $this->monday();

        $this->getJson('/api/v1/stays?check_in='.$in->toDateString())->assertStatus(422);
        $this->getJson('/api/v1/stays?'.http_build_query([
            'check_in' => $in->toDateString(), 'check_out' => $in->toDateString(),
        ]))->assertStatus(422);
        $this->getJson('/api/v1/stays?'.http_build_query([
            'check_in' => now('Asia/Bangkok')->subDays(2)->toDateString(), 'check_out' => now('Asia/Bangkok')->toDateString(),
        ]))->assertStatus(422);
        $this->getJson('/api/v1/stays?'.http_build_query([
            'check_in' => $in->toDateString(), 'check_out' => $in->copy()->addDays(30)->toDateString(),
        ]))->assertStatus(422);
    }

    public function test_search_text_matches_district_and_trip_title(): void
    {
        $trip = $this->trip();
        $near = $this->stay(['name' => 'ใกล้ดอย', 'district' => 'แม่แจ่ม']);
        $this->room($near);
        $near->trips()->attach($trip->id, ['distance_note' => '15 นาทีจากจุดเริ่มเดิน']);
        $this->room($this->stay(['name' => 'ทะเล', 'province' => 'กระบี่', 'district' => 'อ่าวนาง', 'community_name' => null]));

        $this->getJson('/api/v1/stays?q='.urlencode('แม่แจ่ม'))->assertJsonCount(1, 'data.stays');
        $this->getJson('/api/v1/stays?q='.urlencode('อินทนนท์'))
            ->assertJsonCount(1, 'data.stays')
            ->assertJsonPath('data.stays.0.name', 'ใกล้ดอย');

        // กรองด้วยทริป ได้ระยะทางจากทริปนั้นติดมาด้วย
        $this->getJson('/api/v1/stays?trip='.$trip->slug)
            ->assertJsonPath('data.stays.0.distance_note', '15 นาทีจากจุดเริ่มเดิน');
    }

    public function test_trip_picker_lists_upcoming_rounds_and_my_booked_trips(): void
    {
        $trip = $this->trip();
        $stay = $this->stay();
        $this->room($stay);
        $stay->trips()->attach($trip->id);
        $lonely = $this->trip(); // ไม่มีที่พักผูก — ไม่ขึ้นในช่อง

        $dep = $this->monday();
        $upcoming = TripSchedule::create([
            'trip_id' => $trip->id, 'departure_date' => $dep->toDateString(), 'return_date' => $dep->copy()->addDay()->toDateString(),
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
        ]);
        TripSchedule::create([
            'trip_id' => $trip->id, 'departure_date' => now('Asia/Bangkok')->subWeek()->toDateString(), 'return_date' => now('Asia/Bangkok')->subWeek()->toDateString(),
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
        ]);
        TripSchedule::create([
            'trip_id' => $trip->id, 'departure_date' => $dep->copy()->addWeek()->toDateString(), 'return_date' => $dep->copy()->addWeek()->toDateString(),
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'cancelled',
        ]);

        $res = $this->getJson('/api/v1/stays')->assertOk();
        $res->assertJsonCount(1, 'data.filters.trips')
            ->assertJsonPath('data.filters.trips.0.slug', $trip->slug)
            ->assertJsonCount(1, 'data.filters.trips.0.rounds')
            ->assertJsonPath('data.filters.trips.0.rounds.0.departure_date', $dep->toDateString())
            ->assertJsonPath('data.filters.trips.0.rounds.0.return_date', $dep->copy()->addDay()->toDateString())
            ->assertJsonPath('data.my_trips', []);
        $this->assertNotContains($lonely->slug, array_column($res->json('data.filters.trips'), 'slug'));

        $user = User::factory()->create();
        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(), 'user_id' => $user->id, 'schedule_id' => $upcoming->id,
            'status' => 'confirmed', 'qr_code' => Booking::generateQrCode(), 'total_amount' => 2000, 'paid_amount' => 2000,
        ]);

        $this->actingAs($user)->getJson('/api/v1/stays')->assertOk()
            ->assertJsonCount(1, 'data.my_trips')
            ->assertJsonPath('data.my_trips.0.booking_ref', $booking->booking_ref)
            ->assertJsonPath('data.my_trips.0.trip_slug', $trip->slug)
            ->assertJsonPath('data.my_trips.0.departure_date', $dep->toDateString());
    }
}
