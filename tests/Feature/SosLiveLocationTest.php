<?php

namespace Tests\Feature;

use App\Jobs\BroadcastSosAlert;
use App\Models\Booking;
use App\Models\SosAlert;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ตำแหน่งสดและรูปที่ส่งตามมาหลังกด SOS
 *
 * คนหลงทางมักเดินต่อ — ทีมค้นหาต้องเห็นที่ที่เขาอยู่ตอนนี้ พร้อมรัศมีคลาดเคลื่อน
 * และรูปต้องไม่ถ่วงให้สัญญาณ SOS ไปถึงช้า จึงแนบตามมาได้ทีหลังโดยไม่ส่งไซเรนซ้ำ
 */
class SosLiveLocationTest extends TestCase
{
    use RefreshDatabase;

    private TripSchedule $schedule;

    private User $owner;

    private User $mate;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'operator', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);

        $trip = Trip::create([
            'title' => 'ภูกระดึง', 'slug' => 'sos-live-'.uniqid(), 'type' => 'trekking',
            'location' => 'เลย', 'difficulty' => 'medium', 'duration_days' => 2,
            'max_participants' => 10, 'price_per_person' => 2500, 'status' => 'active',
        ]);

        $this->schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now('Asia/Bangkok')->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDay()->toDateString(),
            'total_seats' => 10, 'booked_seats' => 2, 'status' => 'open',
            'transport_type' => 'van',
        ]);

        $this->owner = User::factory()->create(['phone' => '0811111111']);
        $this->mate = User::factory()->create(['phone' => '0822222222']);

        foreach ([$this->owner, $this->mate] as $user) {
            Booking::create([
                'booking_ref' => Booking::generateRef(),
                'user_id' => $user->id,
                'schedule_id' => $this->schedule->id,
                'qr_code' => Booking::generateQrCode(),
                'status' => 'confirmed',
                'total_amount' => 2500,
                'paid_amount' => 2500,
                'payment_type' => 'full',
            ]);
        }
    }

    private function raise(array $extra = []): SosAlert
    {
        Bus::fake();

        $this->actingAs($this->owner, 'sanctum')
            ->postJson('/api/v1/sos', [
                'schedule_id' => $this->schedule->id,
                'latitude' => 16.86,
                'longitude' => 101.79,
                ...$extra,
            ])
            ->assertOk();

        return SosAlert::latest('id')->firstOrFail();
    }

    public function test_the_trigger_keeps_the_gps_accuracy(): void
    {
        $alert = $this->raise(['accuracy' => 35.4]);

        $this->assertSame(35.4, $alert->accuracy);

        $this->actingAs($this->mate, 'sanctum')
            ->getJson('/api/v1/sos/active')
            ->assertOk()
            ->assertJsonPath('data.0.accuracy', 35)
            ->assertJsonPath('data.0.location_live', false);
    }

    public function test_the_owner_streams_their_position_and_everyone_sees_the_latest(): void
    {
        $alert = $this->raise();

        $this->actingAs($this->owner, 'sanctum')
            ->postJson("/api/v1/sos/{$alert->id}/location", [
                'latitude' => 16.87,
                'longitude' => 101.80,
                'accuracy' => 12,
            ])
            ->assertOk()
            ->assertJsonPath('data.location_live', true);

        // คนอื่นในรอบ (และแอปคนขับรุ่นเก่าที่อ่านแค่ latitude/longitude) ได้จุดล่าสุด
        $this->actingAs($this->mate, 'sanctum')
            ->getJson('/api/v1/sos/active')
            ->assertOk()
            ->assertJsonPath('data.0.latitude', 16.87)
            ->assertJsonPath('data.0.longitude', 101.8)
            ->assertJsonPath('data.0.accuracy', 12)
            ->assertJsonPath('data.0.location_live', true)
            ->assertJsonPath('data.0.first_latitude', 16.86)
            ->assertJsonPath('data.0.first_longitude', 101.79);
    }

    /** จุดที่มาช้าเพราะเน็ตกระตุก ต้องไม่เขียนทับจุดที่ใหม่กว่า */
    public function test_an_older_point_never_overwrites_a_newer_one(): void
    {
        $alert = $this->raise();

        $this->actingAs($this->owner, 'sanctum')
            ->postJson("/api/v1/sos/{$alert->id}/location", [
                'latitude' => 16.90, 'longitude' => 101.90,
                'recorded_at' => now()->subMinute()->toISOString(),
            ])->assertOk();

        $this->actingAs($this->owner, 'sanctum')
            ->postJson("/api/v1/sos/{$alert->id}/location", [
                'latitude' => 16.10, 'longitude' => 101.10,
                'recorded_at' => now()->subMinutes(5)->toISOString(),
            ])->assertOk();

        $this->assertSame(16.9, $alert->fresh()->last_latitude);
    }

    public function test_only_the_person_who_raised_it_can_move_the_pin(): void
    {
        $alert = $this->raise();

        $this->actingAs($this->mate, 'sanctum')
            ->postJson("/api/v1/sos/{$alert->id}/location", [
                'latitude' => 10, 'longitude' => 100,
            ])
            ->assertNotFound();

        $this->assertNull($alert->fresh()->last_latitude);
    }

    /** 409 คือสัญญาณให้แอปหยุดอ่าน GPS — เคสปิดแล้วไม่มีใครต้องการพิกัดอีก */
    public function test_a_closed_case_tells_the_app_to_stop(): void
    {
        $alert = $this->raise();
        $alert->update(['status' => 'resolved', 'resolved_at' => now()]);

        $this->actingAs($this->owner, 'sanctum')
            ->postJson("/api/v1/sos/{$alert->id}/location", [
                'latitude' => 16.87, 'longitude' => 101.80,
            ])
            ->assertStatus(409);
    }

    public function test_a_photo_can_follow_the_alert_without_ringing_everyone_again(): void
    {
        Storage::fake(config('filesystems.default'));
        Storage::fake('public');

        $alert = $this->raise();
        Bus::fake();

        $this->actingAs($this->owner, 'sanctum')
            ->post("/api/v1/sos/{$alert->id}/photo", [
                'photo' => UploadedFile::fake()->image('where.jpg', 800, 600),
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.id', $alert->id);

        $path = $alert->fresh()->photo_path;
        $this->assertNotNull($path);
        Bus::assertNotDispatched(BroadcastSosAlert::class);

        // การลองซ้ำของแอปไม่เขียนทับรูปที่ได้แล้ว
        $this->actingAs($this->owner, 'sanctum')
            ->post("/api/v1/sos/{$alert->id}/photo", [
                'photo' => UploadedFile::fake()->image('again.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $this->assertSame($path, $alert->fresh()->photo_path);
    }

    public function test_someone_else_cannot_attach_a_photo(): void
    {
        Storage::fake(config('filesystems.default'));
        Storage::fake('public');

        $alert = $this->raise();

        $this->actingAs($this->mate, 'sanctum')
            ->post("/api/v1/sos/{$alert->id}/photo", [
                'photo' => UploadedFile::fake()->image('x.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertNotFound();
    }

    public function test_the_office_sees_the_live_position_and_where_it_started(): void
    {
        $alert = $this->raise(['accuracy' => 40]);
        $alert->update([
            'last_latitude' => 16.88, 'last_longitude' => 101.81,
            'last_accuracy' => 9, 'last_located_at' => now(),
        ]);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/sos')
            ->assertOk()
            ->assertJsonPath('data.alerts.0.latitude', 16.88)
            ->assertJsonPath('data.alerts.0.accuracy', 9)
            ->assertJsonPath('data.alerts.0.location_live', true)
            ->assertJsonPath('data.alerts.0.first_latitude', 16.86);
    }
}
