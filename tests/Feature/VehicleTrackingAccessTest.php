<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use App\Services\VehicleLocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * พิกัดรถส่งได้เฉพาะทีมงานของรถคันนั้น — เดิมใครก็ยิงพิกัดปลอมได้ และเวลาในอนาคต
 * ทำให้จุดปลอมจุดเดียวบังพิกัดจริงได้ทั้งวัน
 */
class VehicleTrackingAccessTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string> */
    private array $redis = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'operator', 'driver', 'staff'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        Redis::shouldReceive('get')->andReturnUsing(fn (string $key) => $this->redis[$key] ?? null);
        Redis::shouldReceive('setex')->andReturnUsing(function (string $key, int $ttl, string $value) {
            $this->redis[$key] = $value;

            return true;
        });
    }

    /** @param  array<string, mixed>  $overrides */
    private function vehicle(array $overrides = []): Vehicle
    {
        return Vehicle::create($overrides + ['name' => 'รถตู้', 'type' => 'van', 'capacity' => 10, 'license_plate' => 'กข-'.random_int(1000, 9999)]);
    }

    private function user(?string $role = null, array $overrides = []): User
    {
        $user = User::factory()->create($overrides);

        return $role ? $user->assignRole($role) : $user;
    }

    /** @return array<string, mixed> */
    private function point(Vehicle $vehicle, array $overrides = []): array
    {
        return $overrides + ['vehicle_id' => $vehicle->id, 'latitude' => 13.7, 'longitude' => 100.5];
    }

    private function round(Vehicle $vehicle): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'ทริป', 'slug' => 'track-'.uniqid(), 'type' => 'trekking', 'location' => 'น่าน', 'difficulty' => 'easy',
            'duration_days' => 2, 'max_participants' => 10, 'price_per_person' => 3000, 'status' => 'active',
        ]);
        $today = now('Asia/Bangkok');

        return TripSchedule::create([
            'trip_id' => $trip->id, 'vehicle_id' => $vehicle->id,
            'departure_date' => $today->toDateString(), 'return_date' => $today->copy()->addDay()->toDateString(),
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
        ]);
    }

    public function test_guests_and_customers_cannot_send_a_vehicle_position(): void
    {
        $vehicle = $this->vehicle(['driver_phone' => '0891112222']);
        $point = $this->point($vehicle);

        $this->postJson('/api/v1/tracking/update', $point)->assertUnauthorized();
        $this->postJson('/api/v1/tracking/batch', ['locations' => [$point]])->assertUnauthorized();

        // เบอร์ในโปรไฟล์ลูกค้าแก้เองได้ — ตรงกับเบอร์คนขับก็ยังไม่ใช่คนขับ
        $this->actingAs($this->user(null, ['phone' => '0891112222']), 'sanctum');
        $this->postJson('/api/v1/tracking/update', $point)->assertForbidden();
        $this->postJson('/api/v1/tracking/batch', ['locations' => [$point]])->assertForbidden();

        $this->assertSame(0, VehicleLocation::count());
    }

    public function test_only_the_crew_of_that_vehicle_can_send_its_position(): void
    {
        $linked = $this->user('driver');
        $byPhone = $this->user('driver', ['phone' => '089-111-2222']);
        $staff = $this->user('staff');
        $vehicle = $this->vehicle(['driver_user_id' => $linked->id, 'driver_phone' => '0891112222']);
        $other = $this->vehicle();
        $this->round($vehicle)->staff()->attach($staff->id);

        foreach ([$linked, $byPhone, $staff, $this->user('admin')] as $user) {
            $this->actingAs($user, 'sanctum')->postJson('/api/v1/tracking/update', $this->point($vehicle))->assertOk();
        }
        $this->assertSame(4, VehicleLocation::count());

        // รถที่ไม่มีเบอร์คนขับ ต้องไม่ตรงกับบัญชีที่ไม่มีเบอร์
        $noPhone = $this->user('driver', ['phone' => null]);
        foreach ([$linked, $byPhone, $staff, $noPhone] as $user) {
            $this->actingAs($user, 'sanctum')->postJson('/api/v1/tracking/update', $this->point($other))->assertForbidden();
        }

        // ชุดเดียวปนรถคนอื่น = ปฏิเสธทั้งชุด
        $this->actingAs($linked, 'sanctum')->postJson('/api/v1/tracking/batch', [
            'locations' => [$this->point($vehicle), $this->point($other)],
        ])->assertForbidden();
        $this->assertSame(4, VehicleLocation::count());
    }

    public function test_a_released_staff_member_can_no_longer_send(): void
    {
        $staff = $this->user('staff');
        $vehicle = $this->vehicle();
        $this->round($vehicle)->staff()->attach($staff->id, ['released_at' => now()]);

        $this->actingAs($staff, 'sanctum')->postJson('/api/v1/tracking/update', $this->point($vehicle))->assertForbidden();
    }

    public function test_a_time_in_the_future_never_hides_the_next_real_point(): void
    {
        $driver = $this->user('driver');
        $vehicle = $this->vehicle(['driver_user_id' => $driver->id]);
        $this->actingAs($driver, 'sanctum');

        $this->postJson('/api/v1/tracking/update', $this->point($vehicle, ['recorded_at' => now()->addYear()->toIso8601String()]))->assertOk();
        $this->travel(10)->seconds();
        $this->postJson('/api/v1/tracking/batch', ['locations' => [
            $this->point($vehicle, ['latitude' => 14.2, 'recorded_at' => now()->toIso8601String()]),
        ]])->assertOk();

        $this->assertEqualsWithDelta(14.2, app(VehicleLocationService::class)->latestPoint($vehicle->id)->latitude, 0.0001);
        $this->assertSame(0, VehicleLocation::where('recorded_at', '>', now())->count());
    }

    public function test_a_future_point_already_stored_is_ignored(): void
    {
        $vehicle = $this->vehicle();
        VehicleLocation::create($this->point($vehicle, ['recorded_at' => now()->addDays(3)]));
        $this->redis["vehicle:location:{$vehicle->id}"] = json_encode([
            'latitude' => 1.0, 'longitude' => 1.0, 'recorded_at' => now()->addDays(3)->toIso8601String(),
        ]);
        $service = app(VehicleLocationService::class);

        $this->assertNull($service->latestPoint($vehicle->id));

        $service->record($vehicle, ['latitude' => 15.1, 'longitude' => 100.5]);
        $this->assertEqualsWithDelta(15.1, $service->latestPoint($vehicle->id)->latitude, 0.0001);
    }

    public function test_a_clock_without_a_time_zone_is_read_as_thai_time(): void
    {
        $service = app(VehicleLocationService::class);
        $at = now()->subMinutes(3)->startOfSecond();

        // แอปคนขับ: DateTime.now().toIso8601String() — ไม่มี Z ไม่มี offset
        $this->assertTrue($service->recordedAt($at->copy()->timezone('Asia/Bangkok')->format('Y-m-d\TH:i:s.v'))->equalTo($at));
        $this->assertTrue($service->recordedAt($at->toIso8601String())->equalTo($at));
        $this->assertTrue($service->recordedAt($at->toIso8601ZuluString())->equalTo($at));
        $this->assertTrue($service->recordedAt($at->copy()->timezone('Asia/Bangkok')->toIso8601String())->equalTo($at));
    }

    public function test_history_is_for_the_office_and_public_position_never_names_the_sender(): void
    {
        $driver = $this->user('driver');
        $vehicle = $this->vehicle(['driver_user_id' => $driver->id]);
        $this->round($vehicle);

        $this->getJson("/api/v1/tracking/history/{$vehicle->id}")->assertUnauthorized();
        $this->getJson("/api/v1/tracking/current/{$vehicle->id}")->assertNotFound();

        $this->actingAs($driver, 'sanctum')->postJson('/api/v1/tracking/update', $this->point($vehicle))->assertOk();
        $this->getJson("/api/v1/tracking/history/{$vehicle->id}")->assertForbidden();

        $this->getJson("/api/v1/tracking/current/{$vehicle->id}")->assertOk()
            ->assertJsonPath('data.latitude', 13.7)
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.location_id');

        $this->actingAs($this->user('admin'), 'sanctum')->getJson("/api/v1/tracking/history/{$vehicle->id}")
            ->assertOk()->assertJsonCount(1, 'data');
    }
}
