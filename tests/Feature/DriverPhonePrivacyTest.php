<?php

namespace Tests\Feature;

use App\Events\VehicleLocationUpdated;
use App\Models\Booking;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\BookingService;
use App\Services\VehicleLocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * เบอร์คนขับเป็นข้อมูลส่วนตัว — หน้าทริป/รายการรอบเปิดให้ใครก็ได้ดู จึงต้องไม่พกเบอร์ไปด้วย
 * ลูกค้าเห็นเบอร์ได้จากใบจองของตัวเองเท่านั้น
 */
class DriverPhonePrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '0899998888';

    private Trip $trip;

    private TripSchedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();

        $vehicle = Vehicle::create([
            'name' => 'ตู้ 1', 'license_plate' => 'กข-1234', 'type' => 'van',
            'capacity' => 12, 'status' => 'active',
            'driver_name' => 'พี่หนุ่ม', 'driver_phone' => self::PHONE,
        ]);
        $this->trip = Trip::create([
            'title' => 'ภูกระดึง', 'slug' => 'driver-phone-'.uniqid(), 'type' => 'trekking', 'location' => 'เลย',
            'difficulty' => 'easy', 'duration_days' => 2, 'max_participants' => 20,
            'price_per_person' => 3000, 'status' => 'active',
        ]);
        $this->schedule = TripSchedule::create([
            'trip_id' => $this->trip->id,
            'vehicle_id' => $vehicle->id,
            'departure_date' => now('Asia/Bangkok')->addDays(30)->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDays(31)->toDateString(),
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
        ]);
    }

    public function test_public_trip_and_schedule_endpoints_do_not_leak_the_driver_phone(): void
    {
        foreach ([
            "/api/v1/trips/{$this->trip->slug}/schedules",
            "/api/v1/trips/{$this->trip->slug}",
            "/api/v1/schedules/{$this->schedule->id}",
            '/api/v1/vehicles',
        ] as $url) {
            $response = $this->getJson($url)->assertOk();
            $this->assertStringNotContainsString(self::PHONE, $response->getContent(), $url);
        }

        // ชื่อคนขับยังแสดงได้ตามเดิม (หน้าจองบนเว็บโชว์ "พนักงานขับรถ")
        $this->getJson("/api/v1/trips/{$this->trip->slug}/schedules")
            ->assertJsonPath('data.0.vehicle.driver_name', 'พี่หนุ่ม')
            ->assertJsonPath('data.0.vehicle.driver_phone', null);
    }

    public function test_the_booking_owner_still_sees_the_driver_phone(): void
    {
        $user = User::factory()->create();
        /** @var Booking $booking */
        $booking = app(BookingService::class)->createBooking(
            userId: $user->id,
            scheduleId: $this->schedule->id,
            passengers: [['name' => 'ผู้เดินทาง', 'phone' => '0812345678']],
            verifySeatLocks: false,
        );

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/bookings/'.$booking->booking_ref)
            ->assertOk()
            ->assertJsonPath('data.schedule.vehicle.driver_phone', self::PHONE);
    }

    /** ช่อง vehicle-tracking เป็นสาธารณะ — ใครมีคีย์ Reverb (ฝังอยู่ในแอป/เว็บ) ก็ฟังได้ */
    public function test_the_public_realtime_channel_never_carries_the_driver_phone(): void
    {
        Event::fake([VehicleLocationUpdated::class]);
        $this->vanSendsPosition();

        Event::assertDispatched(VehicleLocationUpdated::class, function (VehicleLocationUpdated $event) {
            $payload = $event->broadcastWith();
            $this->assertStringNotContainsString(self::PHONE, serialize($event));

            return ! array_key_exists('driver_phone', $payload) && $payload['driver_name'] === 'พี่หนุ่ม';
        });
    }

    public function test_public_van_position_hides_the_phone_and_the_office_still_gets_it(): void
    {
        Event::fake([VehicleLocationUpdated::class]);
        $vehicleId = $this->vanSendsPosition();

        foreach (['/api/v1/tracking/current', "/api/v1/tracking/current/{$vehicleId}"] as $url) {
            $response = $this->getJson($url)->assertOk();
            $this->assertStringContainsString('พี่หนุ่ม', json_encode($response->json(), JSON_UNESCAPED_UNICODE), $url);
            $this->assertStringNotContainsString(self::PHONE, $response->getContent(), $url);
        }

        $this->getJson('/api/v1/admin/tracking/current')->assertUnauthorized();

        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/tracking/current')->assertOk()
            ->assertJsonPath('data.0.driver_phone', self::PHONE);
    }

    /** แคชที่รุ่นก่อนเขียนไว้ยังมีเบอร์อยู่ได้ถึง 12 ชม. หลังดีพลอย */
    public function test_a_cached_position_from_the_previous_release_does_not_leak_the_phone(): void
    {
        Event::fake([VehicleLocationUpdated::class]);
        $vehicleId = $this->vanSendsPosition();
        Redis::shouldReceive('get')->andReturn(json_encode([
            'vehicle_id' => $vehicleId, 'driver_phone' => self::PHONE,
            'latitude' => 13.7, 'longitude' => 100.5, 'recorded_at' => now()->toIso8601String(),
        ]));

        $response = $this->getJson("/api/v1/tracking/current/{$vehicleId}")->assertOk();
        $this->assertStringNotContainsString(self::PHONE, $response->getContent());
    }

    private function vanSendsPosition(): int
    {
        $this->schedule->update([
            'departure_date' => now('Asia/Bangkok')->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDay()->toDateString(),
        ]);
        $vehicle = $this->schedule->vehicle;
        app(VehicleLocationService::class)->record($vehicle, ['latitude' => 13.7, 'longitude' => 100.5]);

        return $vehicle->id;
    }
}
