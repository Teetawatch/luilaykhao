<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Setting;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * หน้าติดตามรถ: รูปรถ รูปคนขับ และสตาฟพร้อมบทบาท — เฉพาะคนที่ยังดูแลรอบนี้อยู่
 * และไม่มีเบอร์สตาฟติดไปด้วย
 */
class TrackingCrewCardTest extends TestCase
{
    use RefreshDatabase;

    private Vehicle $vehicle;

    private TripSchedule $schedule;

    private Booking $booking;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vehicle = Vehicle::create([
            'name' => 'ตู้ 1', 'type' => 'van', 'capacity' => 10, 'license_plate' => 'ฮก-8899',
            'color' => 'ขาว', 'model' => 'Toyota Commuter', 'driver_name' => 'พี่สมชาย',
            'driver_photo' => 'https://cdn.example.com/somchai.jpg',
        ]);
        $trip = Trip::create([
            'title' => 'ภูกระดึง', 'slug' => 'crew-'.uniqid(), 'type' => 'trekking', 'location' => 'เลย',
            'difficulty' => 'easy', 'duration_days' => 2, 'max_participants' => 10,
            'price_per_person' => 3000, 'status' => 'active',
        ]);
        $this->schedule = TripSchedule::create([
            'trip_id' => $trip->id, 'vehicle_id' => $this->vehicle->id,
            'departure_date' => now('Asia/Bangkok')->addDay()->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDays(2)->toDateString(),
            'total_seats' => 10, 'booked_seats' => 1, 'transport_type' => 'van', 'status' => 'open',
        ]);
        $this->customer = User::factory()->create();
        $this->booking = Booking::create([
            'booking_ref' => 'LLK-20261229-0001', 'user_id' => $this->customer->id,
            'schedule_id' => $this->schedule->id, 'status' => 'confirmed', 'total_amount' => 3000,
        ]);
    }

    private function tracking(array $headers = [])
    {
        Sanctum::actingAs($this->customer);

        return $this->getJson("/api/v1/bookings/{$this->booking->booking_ref}/tracking", $headers)->assertOk();
    }

    public function test_the_customer_sees_the_van_the_driver_and_the_labelled_crew(): void
    {
        Setting::put(SiteSettings::KEY, ['van_card_image' => 'https://cdn.example.com/van.png']);

        $staff = User::factory()->create(['name' => 'มายด์ ใจดี', 'nickname' => 'มายด์', 'phone' => '0812223333', 'avatar' => null]);
        $lead = User::factory()->create(['name' => 'ต้น กล้า', 'nickname' => null, 'avatar' => 'https://cdn.example.com/ton.jpg']);
        $gone = User::factory()->create(['name' => 'คนที่ถูกปลด']);
        $driver = User::factory()->create(['name' => 'บัญชีคนขับ']);
        $this->vehicle->update(['driver_user_id' => $driver->id]);
        $this->schedule->staff()->attach($staff->id);
        $this->schedule->staff()->attach($lead->id, ['is_lead' => true]);
        $this->schedule->staff()->attach($gone->id, ['released_at' => now()]);
        $this->schedule->staff()->attach($driver->id);

        $response = $this->tracking()
            ->assertJsonPath('data.vehicle_image_url', 'https://cdn.example.com/van.png')
            ->assertJsonPath('data.vehicle_traits', 'สีขาว · Toyota Commuter')
            ->assertJsonPath('data.driver_photo', 'https://cdn.example.com/somchai.jpg')
            ->assertJsonPath('data.crew', [
                ['role' => 'lead', 'name' => 'ต้น กล้า', 'photo_url' => 'https://cdn.example.com/ton.jpg'],
                ['role' => 'staff', 'name' => 'มายด์', 'photo_url' => null],
            ]);

        $this->assertStringNotContainsString('0812223333', $response->getContent());
    }

    public function test_the_colour_follows_the_app_language(): void
    {
        $this->tracking(['X-App-Language' => 'en'])
            ->assertJsonPath('data.vehicle_traits', 'White · Toyota Commuter');
    }

    public function test_a_round_with_no_van_yet_still_answers(): void
    {
        $this->schedule->update(['vehicle_id' => null]);

        $this->tracking()
            ->assertJsonPath('data.vehicle_image_url', null)
            ->assertJsonPath('data.vehicle_traits', null)
            ->assertJsonPath('data.crew', []);
    }
}
