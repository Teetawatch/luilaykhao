<?php

namespace Tests\Feature;

use App\Jobs\SendDriverAssignmentPushJob;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\BookingSeat;
use App\Models\Driver;
use App\Models\ScheduleStaffAssignment;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * "เตรียมรถและทีม" — รถ คนขับ สตาฟของรอบในหน้าต่างเดียว (AdminScheduleCrewController)
 */
class AdminScheduleCrewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');

        $this->trip = Trip::create([
            'title' => 'ภูกระดึง', 'slug' => 'phu-'.uniqid(), 'type' => 'trekking',
            'location' => 'Loei', 'difficulty' => 'easy', 'duration_days' => 2,
            'max_participants' => 9, 'price_per_person' => 2990, 'status' => 'active',
        ]);
    }

    private function grid(array $columns = ['A', 'B', 'C'], int $rows = 3): array
    {
        $seats = [];
        for ($row = 1; $row <= $rows; $row++) {
            foreach ($columns as $index => $col) {
                $seats[] = ['id' => $col.$row, 'row' => $row, 'column' => $index + 1, 'col' => $col, 'label' => $col.$row];
            }
        }

        return ['rows' => $rows, 'columns' => $columns, 'seats' => $seats];
    }

    private function vehicle(array $attrs = []): Vehicle
    {
        return Vehicle::create(array_merge([
            'name' => 'รถตู้ต้นแบบ 9 ที่', 'type' => 'van', 'capacity' => 9,
            'seat_layout' => $this->grid(), 'cutout_image' => 'vans/cutout.png',
            'images' => ['vans/template-photo.jpg'],
        ], $attrs));
    }

    private function schedule(?Vehicle $vehicle = null, int $daysAhead = 30): TripSchedule
    {
        return TripSchedule::create([
            'trip_id' => $this->trip->id,
            'departure_date' => now()->addDays($daysAhead)->toDateString(),
            'return_date' => now()->addDays($daysAhead + 1)->toDateString(),
            'total_seats' => 9, 'booked_seats' => 0,
            'transport_type' => 'van', 'status' => 'open',
            'vehicle_id' => $vehicle?->id,
        ]);
    }

    private function staff(string $name = 'สตาฟ'): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole('staff');

        return $user;
    }

    private function seatBooking(TripSchedule $schedule, string $seatId): void
    {
        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => User::factory()->create()->id,
            'schedule_id' => $schedule->id,
            'status' => 'confirmed',
            'payment_type' => 'full',
            'total_amount' => 2990,
            'paid_amount' => 2990,
            'qr_code' => Booking::generateQrCode(),
        ]);
        BookingPassenger::create(['booking_id' => $booking->id, 'name' => 'ผู้เดินทาง']);
        BookingSeat::create([
            'booking_id' => $booking->id, 'schedule_id' => $schedule->id,
            'seat_id' => $seatId, 'passenger_name' => 'ผู้เดินทาง',
        ]);
        $schedule->syncBookedSeats();
    }

    private function saveCrew(TripSchedule $schedule, array $body)
    {
        return $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/schedules/{$schedule->id}/crew", $body);
    }

    public function test_rented_van_driver_and_staff_are_set_in_one_save(): void
    {
        Queue::fake();
        $template = $this->vehicle();
        $schedule = $this->schedule();
        $staffA = $this->staff('เอ');
        $staffB = $this->staff('บี');

        $this->saveCrew($schedule, [
            'vehicle_mode' => 'new',
            'template_vehicle_id' => $template->id,
            'license_plate' => '1กข 4835',
            'color' => 'ขาว',
            'driver_mode' => 'new',
            'driver_name' => 'สมศักดิ์',
            'driver_phone' => '081-234-5678',
            'staff_ids' => [$staffA->id, $staffB->id],
        ])->assertOk()
            ->assertJsonPath('data.vehicle.license_plate', '1กข 4835')
            ->assertJsonPath('data.vehicle.driver_name', 'สมศักดิ์')
            ->assertJsonCount(2, 'data.staff');

        $vehicle = Vehicle::where('license_plate', '1กข 4835')->firstOrFail();
        $this->assertSame('รถตู้ 1กข 4835', $vehicle->name);
        $this->assertSame('van', $vehicle->type);
        $this->assertSame(9, $vehicle->capacity);
        $this->assertSame($template->seat_layout, $vehicle->seat_layout);
        $this->assertSame('vans/cutout.png', $vehicle->cutout_image);
        // รูปถ่ายเป็นของคันต้นแบบ ไม่ใช่คันที่เช่ามา
        $this->assertEmpty($vehicle->images ?? []);
        $this->assertSame('081-234-5678', $vehicle->driver_phone);

        $driver = Driver::where('name', 'สมศักดิ์')->firstOrFail();
        $this->assertSame($driver->id, $vehicle->driver_id);
        $this->assertSame($vehicle->id, $schedule->fresh()->vehicle_id);
        $this->assertSame(2, ScheduleStaffAssignment::where('schedule_id', $schedule->id)->count());

        Queue::assertPushed(SendDriverAssignmentPushJob::class, fn ($job) => $job->vehicleId === $vehicle->id);
    }

    public function test_a_plate_already_in_the_system_is_not_created_twice(): void
    {
        $template = $this->vehicle();
        $this->vehicle(['name' => 'คันเดิม', 'license_plate' => '1กข-4835']);
        $schedule = $this->schedule();

        $this->saveCrew($schedule, [
            'vehicle_mode' => 'new',
            'template_vehicle_id' => $template->id,
            'license_plate' => '1กข 4835',
        ])->assertStatus(422);

        $this->assertSame(2, Vehicle::count());
        $this->assertNull($schedule->fresh()->vehicle_id);
    }

    public function test_seat_conflict_rolls_back_the_new_van_and_driver(): void
    {
        $current = $this->vehicle(['name' => 'คันปัจจุบัน']);
        $narrow = $this->vehicle(['name' => 'ต้นแบบแถวเดียว', 'seat_layout' => $this->grid(['A'])]);
        $schedule = $this->schedule($current);
        $this->seatBooking($schedule, 'B1');

        $this->saveCrew($schedule, [
            'vehicle_mode' => 'new',
            'template_vehicle_id' => $narrow->id,
            'license_plate' => '2กข 1111',
            'driver_mode' => 'new',
            'driver_name' => 'คนขับใหม่',
        ])->assertStatus(422);

        $this->assertSame($current->id, $schedule->fresh()->vehicle_id);
        $this->assertFalse(Vehicle::where('license_plate', '2กข 1111')->exists());
        $this->assertFalse(Driver::where('name', 'คนขับใหม่')->exists());
    }

    public function test_changing_only_the_driver_of_the_rounds_van_notifies_the_new_driver(): void
    {
        Queue::fake();
        $old = Driver::create(['name' => 'คนเก่า', 'phone' => '0800000001', 'is_active' => true]);
        $new = Driver::create(['name' => 'คนใหม่', 'phone' => '0800000002', 'is_active' => true]);
        $van = $this->vehicle(['driver_id' => $old->id, 'driver_name' => 'คนเก่า']);
        $schedule = $this->schedule($van);

        $this->saveCrew($schedule, [
            'vehicle_mode' => 'keep',
            'driver_mode' => 'existing',
            'driver_id' => $new->id,
        ])->assertOk()->assertJsonPath('data.vehicle.driver_name', 'คนใหม่');

        $this->assertSame($new->id, $van->fresh()->driver_id);
        $this->assertSame('0800000002', $van->fresh()->driver_phone);
        Queue::assertPushed(SendDriverAssignmentPushJob::class, fn ($job) => $job->scheduleId === $schedule->id);
    }

    public function test_a_new_driver_with_a_known_phone_reuses_the_registry_row(): void
    {
        $known = Driver::create(['name' => 'สมศักดิ์', 'phone' => '081-234-5678', 'is_active' => true]);
        $template = $this->vehicle();
        $schedule = $this->schedule();

        $this->saveCrew($schedule, [
            'vehicle_mode' => 'new',
            'template_vehicle_id' => $template->id,
            'license_plate' => '3กข 2222',
            'driver_mode' => 'new',
            'driver_name' => 'ศักดิ์',
            'driver_phone' => '0812345678',
        ])->assertOk();

        $this->assertSame(1, Driver::count());
        $this->assertSame($known->id, Vehicle::where('license_plate', '3กข 2222')->value('driver_id'));
    }

    public function test_a_non_staff_account_blocks_the_whole_save(): void
    {
        $template = $this->vehicle();
        $schedule = $this->schedule();
        $customer = User::factory()->create(['name' => 'ลูกค้า']);

        $this->saveCrew($schedule, [
            'vehicle_mode' => 'new',
            'template_vehicle_id' => $template->id,
            'license_plate' => '4กข 3333',
            'staff_ids' => [$customer->id],
        ])->assertStatus(422)->assertJsonFragment(['message' => 'เพิ่ม ลูกค้า ไม่ได้ เพราะบัญชีนี้ยังไม่ได้ตั้งสิทธิ์เป็นสตาฟ — แก้สิทธิ์ที่หน้าผู้ใช้งานก่อน']);

        $this->assertFalse(Vehicle::where('license_plate', '4กข 3333')->exists());
        $this->assertNull($schedule->fresh()->vehicle_id);
    }

    public function test_leaving_staff_out_of_the_request_keeps_the_team(): void
    {
        $van = $this->vehicle();
        $other = $this->vehicle(['name' => 'คันที่สอง']);
        $schedule = $this->schedule($van);
        $staff = $this->staff();
        ScheduleStaffAssignment::create(['schedule_id' => $schedule->id, 'user_id' => $staff->id]);

        $this->saveCrew($schedule, ['vehicle_mode' => 'existing', 'vehicle_id' => $other->id])->assertOk();

        $this->assertSame($other->id, $schedule->fresh()->vehicle_id);
        $this->assertTrue(ScheduleStaffAssignment::where('schedule_id', $schedule->id)->where('user_id', $staff->id)->exists());
    }

    public function test_previous_round_team_skips_same_day_convoy_vans_and_counts_released_staff(): void
    {
        $earlier = $this->schedule(null, 10);
        $schedule = $this->schedule(null, 30);
        $sameDay = $this->schedule(null, 30);

        $worked = $this->staff('ทีมรอบก่อน');
        $convoy = $this->staff('ทีมรถอีกคัน');
        // รอบที่จบแล้วถูกปลดสตาฟทุกคนตอนตีสาม — ยังนับเป็นทีมของรอบนั้น
        ScheduleStaffAssignment::create(['schedule_id' => $earlier->id, 'user_id' => $worked->id, 'released_at' => now()]);
        ScheduleStaffAssignment::create(['schedule_id' => $sameDay->id, 'user_id' => $convoy->id]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/admin/schedules/{$schedule->id}/crew")
            ->assertOk()
            ->assertJsonPath('data.previous.id', $earlier->id)
            ->assertJsonPath('data.previous.staff.0.id', $worked->id)
            ->assertJsonCount(1, 'data.previous.staff');
    }
}
