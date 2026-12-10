<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\SchedulePickupPoint;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\PickupZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * รับที่โรงแรม — ต้องปักหมุดที่พัก, โซนรับฟรีที่แอดมินวาด, ค่ารับนอกโซน
 */
class HotelPickupTest extends TestCase
{
    use RefreshDatabase;

    /** สี่เหลี่ยมรอบตัวเมืองเชียงใหม่ (คร่าว ๆ) */
    private const CITY = [[18.82, 98.95], [18.82, 99.02], [18.76, 99.02], [18.76, 98.95]];

    /** คูเมือง — อยู่ในโซน */
    private const OLD_CITY = [18.7883, 98.9853];

    /** แม่ริม — นอกโซน */
    private const MAE_RIM = [18.9140, 98.9440];

    private Trip $trip;

    private TripSchedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->trip = Trip::create([
            'title' => 'ทัวร์ครึ่งวันน้ำตกบัวตอง',
            'slug' => 'hotel-pickup-'.uniqid(),
            'type' => 'day-tour',
            'location' => 'เชียงใหม่',
            'difficulty' => 'easy',
            'duration_days' => 1,
            'max_participants' => 10,
            'price_per_person' => 990,
            'status' => 'active',
            'pickup_mode' => Trip::PICKUP_HOTEL,
            'pickup_zone' => self::CITY,
        ]);

        $this->schedule = TripSchedule::create([
            'trip_id' => $this->trip->id,
            'departure_date' => now()->addMonth()->toDateString(),
            'return_date' => now()->addMonth()->toDateString(),
            'total_seats' => 10,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
    }

    private function book(?array $pin, array $extra = [])
    {
        $payload = array_merge([
            'schedule_id' => $this->schedule->id,
            'passengers' => [[
                'title' => 'นาย',
                'name' => 'สมชาย ใจดี',
                'nickname' => 'ชาย',
                'id_card' => '1234567890123',
                'phone' => '0812345678',
                'blood_group' => 'O',
                'halal_food' => false,
                'emergency_contact' => 'แม่',
                'emergency_phone' => '0898765432',
            ]],
        ], $extra);

        if ($pin !== null) {
            $payload += [
                'custom_pickup_label' => 'โรงแรมทดสอบ',
                'custom_pickup_lat' => $pin[0],
                'custom_pickup_lng' => $pin[1],
            ];
        }

        return $this->actingAs(User::factory()->create(), 'sanctum')->postJson('/api/v1/bookings', $payload);
    }

    public function test_zone_geometry(): void
    {
        $this->assertTrue(PickupZone::contains(self::CITY, ...self::OLD_CITY));
        $this->assertFalse(PickupZone::contains(self::CITY, ...self::MAE_RIM));

        // วาดไม่ถึง 3 จุด = ไม่มีโซน, จุดเสียถูกทิ้ง, รับ {lat,lng} ได้ด้วย
        $this->assertNull(PickupZone::normalize([[18.8, 98.9], [18.7, 98.9]]));
        $this->assertSame(
            [[18.8, 98.9], [18.7, 98.9], [18.7, 99.0]],
            PickupZone::normalize([[18.8, 98.9], ['x', 1], ['lat' => 18.7, 'lng' => 98.9], [18.7, 99.0], [95, 1]]),
        );
    }

    public function test_trip_exposes_mode_zone_and_fee(): void
    {
        $this->getJson('/api/v1/trips/'.$this->trip->slug)
            ->assertOk()
            ->assertJsonPath('data.pickup_mode', 'hotel')
            ->assertJsonPath('data.pickup_zone.0', [18.82, 98.95])
            ->assertJsonPath('data.pickup_outside_fee', null);
    }

    public function test_booking_requires_a_hotel_pin(): void
    {
        $this->book(null)->assertStatus(422);
        $this->assertSame(0, Booking::count());
    }

    public function test_hotel_inside_zone_is_free(): void
    {
        $this->book(self::OLD_CITY)
            ->assertCreated()
            ->assertJsonPath('data.custom_pickup.label', 'โรงแรมทดสอบ');

        $booking = Booking::first();
        $this->assertEquals(0, (float) $booking->custom_pickup_price);
        $this->assertEquals(990, (float) $booking->total_amount);
    }

    public function test_outside_zone_is_refused_without_a_fee(): void
    {
        $this->book(self::MAE_RIM)->assertStatus(422);
        $this->assertSame(0, Booking::count());
    }

    public function test_outside_zone_pays_the_fee_once_per_booking(): void
    {
        $this->trip->update(['pickup_outside_fee' => 300]);

        $this->book(self::MAE_RIM)->assertCreated();

        $booking = Booking::first();
        $this->assertEquals(300, (float) $booking->custom_pickup_price);
        $this->assertEquals(990 + 300, (float) $booking->total_amount);
    }

    public function test_a_set_pickup_point_still_works_without_a_pin(): void
    {
        $point = SchedulePickupPoint::create([
            'schedule_id' => $this->schedule->id,
            'region' => 'north',
            'region_label' => 'ภาคเหนือ',
            'pickup_location' => 'ประตูท่าแพ',
            'price' => 990,
        ]);

        $this->book(null, ['pickup_point_id' => $point->id])->assertCreated();
    }

    public function test_regular_trips_are_untouched(): void
    {
        $this->trip->update(['pickup_mode' => Trip::PICKUP_POINTS]);

        $this->book(null)->assertCreated();
        $this->book(self::MAE_RIM)->assertCreated();
    }

    public function test_place_search_proxies_nominatim_and_caches(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                ['name' => 'Tamarind Village', 'display_name' => 'Tamarind Village, Ratchadamnoen Rd, Chiang Mai', 'lat' => '18.7880', 'lon' => '98.9890'],
                ['display_name' => 'broken row'],
            ]),
        ]);

        foreach ([1, 2] as $_) {
            $this->getJson('/api/v1/geo/search?q=Tamarind&lat=18.79&lng=98.98')
                ->assertOk()
                ->assertJsonCount(1, 'data.results')
                ->assertJsonPath('data.results.0.name', 'Tamarind Village')
                ->assertJsonPath('data.results.0.lat', 18.788);
        }

        Http::assertSentCount(1);
    }
}
