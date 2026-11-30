<?php

namespace Tests\Feature;

use App\Jobs\NotifySosAcknowledged;
use App\Models\Booking;
use App\Models\SmartNotification;
use App\Models\SosAlert;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * "ทีมงานรับเรื่องแล้ว" — คนกด SOS ต้องรู้ว่ามีคนเห็นแล้วและใครกำลังมา
 *
 * เดิมเห็นแค่ "ส่งแล้ว" จนเคสถูกปิด ช่วงรอคือช่วงที่คนตื่นตระหนกที่สุด กดซ้ำ
 * หรือออกจากจุดเดิมไปหาความช่วยเหลือเอง
 */
class SosAcknowledgementTest extends TestCase
{
    use RefreshDatabase;

    private TripSchedule $schedule;

    private User $owner;

    private User $mate;

    private User $staff;

    private User $driver;

    private SosAlert $alert;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'operator', 'staff', 'driver'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $trip = Trip::create([
            'title' => 'ภูกระดึง', 'slug' => 'sos-ack-'.uniqid(), 'type' => 'trekking',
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

        $this->owner = User::factory()->create(['name' => 'สมชาย', 'locale' => 'th']);
        $this->mate = User::factory()->create();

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

        $this->driver = User::factory()->create(['name' => 'ลุงแดง']);
        $this->driver->assignRole('driver');
        $vehicle = Vehicle::create([
            'name' => 'รถตู้ 1', 'type' => 'van', 'capacity' => 12,
            'license_plate' => 'กก-1234', 'driver_user_id' => $this->driver->id, 'status' => 'active',
        ]);
        $this->schedule->update(['vehicle_id' => $vehicle->id]);

        $this->staff = User::factory()->create(['name' => 'พี่เอ']);
        $this->schedule->staff()->attach($this->staff->id);

        $this->alert = SosAlert::create([
            'user_id' => $this->owner->id,
            'schedule_id' => $this->schedule->id,
            'latitude' => 16.86,
            'longitude' => 101.79,
            'status' => 'active',
        ]);
    }

    private function acknowledgeAs(User $user)
    {
        return $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/sos/{$this->alert->id}/acknowledge");
    }

    public function test_staff_can_take_the_case_and_the_traveller_is_told(): void
    {
        Bus::fake();

        $this->acknowledgeAs($this->staff)
            ->assertOk()
            ->assertJsonPath('data.acknowledged_by_name', 'พี่เอ')
            ->assertJsonPath('data.acknowledged_role', 'staff')
            ->assertJsonPath('data.can_acknowledge', false);

        Bus::assertDispatched(NotifySosAcknowledged::class);

        // คนกดเห็นว่าใครรับเรื่อง
        $this->actingAs($this->owner, 'sanctum')
            ->getJson('/api/v1/sos/active')
            ->assertJsonPath('data.0.acknowledged_by_name', 'พี่เอ')
            ->assertJsonPath('data.0.can_acknowledge', false);
    }

    public function test_the_driver_counts_as_team(): void
    {
        Bus::fake();

        $this->acknowledgeAs($this->driver)
            ->assertOk()
            ->assertJsonPath('data.acknowledged_role', 'driver');
    }

    /** "ทีมงานรับเรื่องแล้ว" ต้องหมายถึงคนที่รับผิดชอบรอบจริง ไม่ใช่เพื่อนร่วมทริป */
    public function test_a_fellow_traveller_cannot_take_the_case(): void
    {
        $this->acknowledgeAs($this->mate)->assertForbidden();

        $this->assertNull($this->alert->fresh()->acknowledged_at);
    }

    public function test_only_team_members_see_the_take_case_button(): void
    {
        $this->actingAs($this->staff, 'sanctum')
            ->getJson('/api/v1/sos/active')
            ->assertJsonPath('data.0.can_acknowledge', true);

        $this->actingAs($this->mate, 'sanctum')
            ->getJson('/api/v1/sos/active')
            ->assertJsonPath('data.0.can_acknowledge', false);

        $this->actingAs($this->owner, 'sanctum')
            ->getJson('/api/v1/sos/active')
            ->assertJsonPath('data.0.can_acknowledge', false);
    }

    /** คนแรกเท่านั้น — คนถัดไปไม่เขียนทับ และคนกดไม่ได้รับแจ้งซ้ำ */
    public function test_the_first_responder_is_kept_and_notified_once(): void
    {
        Bus::fake();

        $this->acknowledgeAs($this->staff)->assertOk();
        $this->acknowledgeAs($this->driver)
            ->assertOk()
            ->assertJsonPath('data.acknowledged_by_name', 'พี่เอ');

        Bus::assertDispatchedTimes(NotifySosAcknowledged::class, 1);
        $this->assertSame($this->staff->id, $this->alert->fresh()->acknowledged_by);
    }

    public function test_a_closed_case_cannot_be_taken(): void
    {
        $this->alert->update(['status' => 'resolved', 'resolved_at' => now()]);

        $this->acknowledgeAs($this->staff)->assertStatus(409);
    }

    public function test_the_push_reaches_only_the_traveller_in_their_language(): void
    {
        $this->owner->update(['locale' => 'en']);
        $this->alert->acknowledge($this->staff->id, SosAlert::ACK_STAFF);

        app()->call([new NotifySosAcknowledged($this->alert->id), 'handle']);

        $rows = SmartNotification::where('type', 'sos_acknowledged')->get();
        $this->assertCount(1, $rows);
        $this->assertSame($this->owner->id, $rows->first()->user_id);
        $this->assertStringContainsString('Staff member พี่เอ has your SOS', $rows->first()->body);
    }

    public function test_the_office_can_take_the_case_from_the_admin_page(): void
    {
        Bus::fake();

        $admin = User::factory()->create(['name' => 'ออฟฟิศ']);
        $admin->assignRole('admin');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/sos/{$this->alert->id}/acknowledge")
            ->assertOk()
            ->assertJsonPath('data.acknowledged_role', 'office')
            ->assertJsonPath('data.acknowledged_by_name', 'ออฟฟิศ');

        Bus::assertDispatched(NotifySosAcknowledged::class);
    }
}
