<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\ConvoyStop;
use App\Models\ScheduleStaffAssignment;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ConvoyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ขบวนรถ — ทริปเดียวกันวันเดียวกันที่ออกหลายคัน (รอบละคัน) นับเป็นขบวนเดียวอัตโนมัติ
 */
class ConvoyTest extends TestCase
{
    use RefreshDatabase;

    private Trip $trip;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'operator', 'staff'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        $this->trip = $this->makeTrip();
        $this->date = now()->addMonth()->toDateString();
    }

    private function makeTrip(): Trip
    {
        return Trip::create([
            'title' => 'เดินป่าภูกระดึง 3 วัน 2 คืน',
            'slug' => 'trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เลย',
            'difficulty' => 'easy',
            'duration_days' => 3,
            'max_participants' => 12,
            'price_per_person' => 1500,
            'status' => 'active',
        ]);
    }

    private function van(array $overrides = [], ?Trip $trip = null): TripSchedule
    {
        return TripSchedule::create(array_merge([
            'trip_id' => ($trip ?? $this->trip)->id,
            'departure_date' => $this->date,
            'return_date' => now()->addMonth()->addDays(2)->toDateString(),
            'total_seats' => 12,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ], $overrides));
    }

    private function vehicle(array $overrides = []): Vehicle
    {
        return Vehicle::create(array_merge([
            'name' => 'รถตู้',
            'type' => 'van',
            'capacity' => 12,
            'license_plate' => 'กข '.random_int(1000, 9999),
            'color' => 'ขาว',
            'model' => 'Toyota Commuter',
        ], $overrides));
    }

    private function staff(string $nickname = 'พี่เอ', string $phone = '0811111111'): User
    {
        $user = User::factory()->create(['nickname' => $nickname, 'phone' => $phone]);
        $user->assignRole('staff');

        return $user;
    }

    private function assign(TripSchedule $schedule, User $staff, array $pivot = []): ScheduleStaffAssignment
    {
        return ScheduleStaffAssignment::create(array_merge([
            'schedule_id' => $schedule->id,
            'user_id' => $staff->id,
        ], $pivot));
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function booking(TripSchedule $schedule, int $passengers = 1, array $passengerOverrides = []): Booking
    {
        $customer = User::factory()->create();
        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $customer->id,
            'schedule_id' => $schedule->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'confirmed',
            'total_amount' => 1500 * $passengers,
        ]);

        for ($i = 0; $i < $passengers; $i++) {
            $passenger = BookingPassenger::create([
                'booking_id' => $booking->id,
                'title' => 'นาย',
                'name' => "ผู้เดินทาง {$i}",
                'phone' => '0899999999',
            ]);
            // not_going_at / checked_in_at ไม่อยู่ใน fillable
            if ($passengerOverrides !== []) {
                $passenger->forceFill($passengerOverrides)->saveQuietly();
            }
        }

        return $booking;
    }

    public function test_same_trip_same_day_rounds_form_one_convoy_in_order(): void
    {
        $late = $this->van(['departs_at' => $this->date.' 06:00:00']);
        $early = $this->van(['departs_at' => $this->date.' 05:30:00']);
        $this->van(['status' => 'cancelled']);
        $this->van(['is_charter' => true]);
        $this->van(['departure_date' => now()->addMonth()->addDay()->toDateString()]);
        $this->van([], $this->makeTrip());

        $vans = app(ConvoyService::class)->vans($late);

        $this->assertSame([$early->id, $late->id], $vans->pluck('id')->all());
        $this->assertTrue(app(ConvoyService::class)->isConvoy($late));
    }

    public function test_convoy_order_wins_over_departure_time(): void
    {
        $a = $this->van(['departs_at' => $this->date.' 05:00:00', 'convoy_order' => 2]);
        $b = $this->van(['departs_at' => $this->date.' 06:00:00', 'convoy_order' => 1]);

        $this->assertSame([$b->id, $a->id], app(ConvoyService::class)->vans($a)->pluck('id')->all());
    }

    public function test_a_single_round_is_not_a_convoy(): void
    {
        $only = $this->van();
        $staff = $this->staff();
        $this->assign($only, $staff);

        $this->assertFalse(app(ConvoyService::class)->isConvoy($only));

        $this->actingAs($staff)->getJson("/api/v1/schedules/{$only->id}/convoy")
            ->assertOk()
            ->assertJsonPath('data.is_convoy', false)
            ->assertJsonPath('data.warnings', []);
    }

    public function test_staff_of_any_van_sees_every_van_with_phones(): void
    {
        $one = $this->van(['vehicle_id' => $this->vehicle(['license_plate' => '9กข4835', 'driver_name' => 'ลุงสมชาย', 'driver_phone' => '0822222222'])->id]);
        $two = $this->van(['vehicle_id' => $this->vehicle(['license_plate' => '3ฒค1120'])->id]);
        $a = $this->staff('พี่เอ', '0811111111');
        $b = $this->staff('พี่บี', '0833333333');
        $this->assign($one, $a);
        $this->assign($two, $b);
        $this->booking($one, 3);
        $this->booking($two, 2);

        $response = $this->actingAs($b)->getJson("/api/v1/schedules/{$two->id}/convoy")->assertOk();

        $response->assertJsonPath('data.is_convoy', true)
            ->assertJsonPath('data.van_count', 2)
            ->assertJsonPath('data.passenger_count', 5)
            ->assertJsonPath('data.vans.0.role', 'lead')
            ->assertJsonPath('data.vans.1.role', 'sweep')
            ->assertJsonPath('data.vans.0.vehicle.license_plate', '9กข4835')
            ->assertJsonPath('data.vans.0.driver.phone', '0822222222')
            ->assertJsonPath('data.vans.0.staff.0.phone', '0811111111')
            ->assertJsonPath('data.vans.0.is_mine', false)
            ->assertJsonPath('data.vans.1.is_mine', true)
            ->assertJsonPath('data.vans.1.is_current', true)
            ->assertJsonPath('data.vans.0.passengers', 3)
            ->assertJsonPath('data.can_edit', false)
            ->assertJsonPath('data.can_set_lead', false);

        $this->assertStringContainsString('9กข4835', $response->json('data.share_text'));
        $this->assertStringContainsString('ลุงสมชาย 0822222222', $response->json('data.share_text'));
    }

    public function test_driver_of_a_van_in_the_convoy_can_view(): void
    {
        $driver = User::factory()->create(['phone' => '089-111-2222']);
        $one = $this->van(['vehicle_id' => $this->vehicle(['driver_user_id' => $driver->id])->id]);
        $two = $this->van(['vehicle_id' => $this->vehicle(['driver_phone' => '0891112222'])->id]);
        $otherDriver = User::factory()->create(['phone' => '0890000000']);

        $this->actingAs($driver)->getJson("/api/v1/schedules/{$two->id}/convoy")->assertOk();

        // คนขับที่ผูกด้วยเบอร์ (ไม่ได้ผูกบัญชี) ก็เห็น
        $phoneDriver = User::factory()->create(['phone' => '0891112222']);
        $this->actingAs($phoneDriver)->getJson("/api/v1/schedules/{$one->id}/convoy")->assertOk();

        $this->actingAs($otherDriver)->getJson("/api/v1/schedules/{$one->id}/convoy")->assertForbidden();
    }

    public function test_outsiders_customers_and_released_staff_cannot_view(): void
    {
        $one = $this->van();
        $this->van();
        $outsider = $this->staff('คนนอก');
        $this->assign($this->van(['departure_date' => now()->addMonths(2)->toDateString()]), $outsider);
        $released = $this->staff('พี่ปลด');
        $this->assign($one, $released, ['released_at' => now()]);
        $customer = $this->booking($one)->user;

        $this->actingAs($outsider)->getJson("/api/v1/schedules/{$one->id}/convoy")->assertForbidden();
        $this->actingAs($released)->getJson("/api/v1/schedules/{$one->id}/convoy")->assertForbidden();
        $this->actingAs($customer)->getJson("/api/v1/schedules/{$one->id}/convoy")->assertForbidden();
    }

    public function test_admin_sets_one_lead_for_the_whole_convoy(): void
    {
        $one = $this->van();
        $two = $this->van();
        $a = $this->staff('พี่เอ');
        $b = $this->staff('พี่บี');
        $this->assign($one, $a);
        $this->assign($two, $b);
        $admin = $this->admin();

        $this->actingAs($admin)->putJson("/api/v1/schedules/{$one->id}/convoy/lead", ['user_id' => $a->id])
            ->assertOk()
            ->assertJsonPath('data.lead.user_id', $a->id)
            ->assertJsonPath('data.lead.position', 1);

        // ตั้งคนใหม่จากอีกคัน = คนเก่าหลุดตำแหน่งเอง
        $this->actingAs($admin)->putJson("/api/v1/schedules/{$one->id}/convoy/lead", ['user_id' => $b->id])
            ->assertOk()
            ->assertJsonPath('data.lead.user_id', $b->id)
            ->assertJsonPath('data.vans.1.staff.0.is_lead', true)
            ->assertJsonPath('data.vans.0.staff.0.is_lead', false);

        $this->assertSame(1, ScheduleStaffAssignment::where('is_lead', true)->count());

        $this->actingAs($admin)->putJson("/api/v1/schedules/{$one->id}/convoy/lead", ['user_id' => null])
            ->assertOk()
            ->assertJsonPath('data.lead', null);
    }

    public function test_lead_must_be_staff_of_the_convoy_and_staff_cannot_set_lead(): void
    {
        $one = $this->van();
        $this->van();
        $a = $this->staff();
        $this->assign($one, $a);
        $stranger = $this->staff('คนนอก');

        $this->actingAs($this->admin())->putJson("/api/v1/schedules/{$one->id}/convoy/lead", ['user_id' => $stranger->id])
            ->assertStatus(422);

        $this->actingAs($a)->putJson("/api/v1/schedules/{$one->id}/convoy/lead", ['user_id' => $a->id])
            ->assertForbidden();
    }

    public function test_lead_reorders_vans_but_other_staff_cannot(): void
    {
        $one = $this->van(['departs_at' => $this->date.' 05:00:00']);
        $two = $this->van(['departs_at' => $this->date.' 05:30:00']);
        $three = $this->van(['departs_at' => $this->date.' 06:00:00']);
        $lead = $this->staff('หัวหน้า');
        $other = $this->staff('ลูกทีม');
        $this->assign($two, $lead, ['is_lead' => true]);
        $this->assign($three, $other);

        $this->actingAs($other)->putJson("/api/v1/schedules/{$three->id}/convoy/order", [
            'schedule_ids' => [$three->id, $two->id, $one->id],
        ])->assertForbidden();

        $this->actingAs($lead)->putJson("/api/v1/schedules/{$two->id}/convoy/order", [
            'schedule_ids' => [$three->id, $one->id],
        ])->assertStatus(422);

        $this->actingAs($lead)->putJson("/api/v1/schedules/{$two->id}/convoy/order", [
            'schedule_ids' => [$three->id, $one->id, $two->id],
        ])->assertOk()
            ->assertJsonPath('data.vans.0.schedule_id', $three->id)
            ->assertJsonPath('data.vans.2.schedule_id', $two->id)
            ->assertJsonPath('data.can_edit', true)
            ->assertJsonPath('data.lead.position', 3);

        $this->assertSame(1, $three->fresh()->convoy_order);
    }

    public function test_stops_belong_to_the_whole_convoy(): void
    {
        $one = $this->van();
        $two = $this->van();
        $lead = $this->staff('หัวหน้า');
        $other = $this->staff('ลูกทีม');
        $this->assign($one, $lead, ['is_lead' => true]);
        $this->assign($two, $other);

        $this->actingAs($other)->postJson("/api/v1/schedules/{$two->id}/convoy/stops", ['title' => 'ปั๊ม'])
            ->assertForbidden();

        $this->actingAs($lead)->postJson("/api/v1/schedules/{$one->id}/convoy/stops", ['title' => ''])
            ->assertStatus(422);

        $this->actingAs($lead)->postJson("/api/v1/schedules/{$one->id}/convoy/stops", [
            'title' => 'ร้านข้าวชุมแพ',
            'time' => '11:00',
        ])->assertCreated();
        $this->actingAs($lead)->postJson("/api/v1/schedules/{$one->id}/convoy/stops", [
            'title' => 'ปั๊ม ปตท. สระบุรี',
            'time' => '08:30',
            'map_url' => 'https://maps.app.goo.gl/abc',
        ])->assertCreated();

        // คันอื่นเห็นจุดเดียวกัน เรียงตามเวลา
        $response = $this->actingAs($other)->getJson("/api/v1/schedules/{$two->id}/convoy")->assertOk();
        $response->assertJsonPath('data.stops.0.title', 'ปั๊ม ปตท. สระบุรี')
            ->assertJsonPath('data.stops.1.title', 'ร้านข้าวชุมแพ');
        $this->assertStringContainsString('08:30 ปั๊ม ปตท. สระบุรี https://maps.app.goo.gl/abc', $response->json('data.share_text'));

        $stop = ConvoyStop::where('title', 'ร้านข้าวชุมแพ')->first();
        $this->actingAs($lead)->putJson("/api/v1/schedules/{$two->id}/convoy/stops/{$stop->id}", [
            'title' => 'ร้านข้าวภูผาม่าน',
            'time' => '11:30',
        ])->assertOk()->assertJsonPath('data.stops.1.title', 'ร้านข้าวภูผาม่าน');

        $this->actingAs($lead)->deleteJson("/api/v1/schedules/{$one->id}/convoy/stops/{$stop->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.stops');
    }

    public function test_a_stop_of_another_convoy_cannot_be_edited(): void
    {
        $one = $this->van();
        $this->van();
        $foreign = ConvoyStop::create([
            'trip_id' => $this->makeTrip()->id,
            'departure_date' => $this->date,
            'title' => 'ของขบวนอื่น',
        ]);

        $this->actingAs($this->admin())->deleteJson("/api/v1/schedules/{$one->id}/convoy/stops/{$foreign->id}")
            ->assertNotFound();
        $this->assertNotNull($foreign->fresh());
    }

    public function test_warnings_list_what_is_missing(): void
    {
        $vehicle = $this->vehicle(['license_plate' => 'ซ้ำ 1111']);
        $one = $this->van(['vehicle_id' => $vehicle->id]);
        $this->van(['vehicle_id' => $vehicle->id]);
        $this->van();
        $this->assign($one, $this->staff());

        $warnings = $this->actingAs($this->admin())->getJson("/api/v1/schedules/{$one->id}/convoy")
            ->assertOk()
            ->json('data.warnings');

        $this->assertContains('ยังไม่ได้ตั้งหัวหน้าทริป', $warnings);
        $this->assertContains('คัน 3 ยังไม่ได้ใส่รถ', $warnings);
        $this->assertContains('คัน 2 ยังไม่มีสตาฟประจำคัน', $warnings);
        $this->assertContains('รถ ซ้ำ 1111 ถูกใส่ซ้ำในคัน 1, 2', $warnings);
        $this->assertContains('ยังไม่ได้ตั้งจุดรวมขบวน', $warnings);
    }

    public function test_head_count_skips_not_going_unless_boarded(): void
    {
        $one = $this->van();
        $this->van();
        $this->booking($one, 2);
        $this->booking($one, 1, ['not_going_at' => now()]);
        $this->booking($one, 1, ['not_going_at' => now(), 'checked_in_at' => now()]);

        $this->actingAs($this->admin())->getJson("/api/v1/schedules/{$one->id}/convoy")
            ->assertOk()
            ->assertJsonPath('data.vans.0.passengers', 3)
            ->assertJsonPath('data.vans.0.checked_in', 1);
    }

    public function test_customer_booking_shows_which_van_without_team_phones(): void
    {
        $this->van(['departs_at' => $this->date.' 05:00:00', 'vehicle_id' => $this->vehicle()->id]);
        $mine = $this->van([
            'departs_at' => $this->date.' 05:30:00',
            'vehicle_id' => $this->vehicle(['license_plate' => '3ฒค1120', 'color' => 'เทา'])->id,
        ]);
        $this->van(['departs_at' => $this->date.' 06:00:00']);
        $this->assign($mine, $this->staff('พี่บี', '0833333333'));
        $booking = $this->booking($mine);

        $response = $this->actingAs($booking->user)->getJson("/api/v1/bookings/{$booking->booking_ref}")->assertOk();

        $response->assertJsonPath('data.schedule.convoy.position', 2)
            ->assertJsonPath('data.schedule.convoy.total', 3)
            ->assertJsonPath('data.schedule.convoy.role', null)
            ->assertJsonPath('data.schedule.convoy.license_plate', '3ฒค1120')
            ->assertJsonPath('data.schedule.convoy.color', 'เทา')
            ->assertJsonPath('data.schedule.convoy.staff.0.nickname', 'พี่บี');

        $this->assertArrayNotHasKey('phone', $response->json('data.schedule.convoy.staff.0'));
    }

    public function test_single_round_booking_has_no_convoy_block(): void
    {
        $booking = $this->booking($this->van());

        $response = $this->actingAs($booking->user)->getJson("/api/v1/bookings/{$booking->booking_ref}")->assertOk();

        $this->assertArrayNotHasKey('convoy', $response->json('data.schedule'));
    }

    public function test_staff_schedule_list_says_which_van_of_the_convoy(): void
    {
        $this->van(['departs_at' => $this->date.' 05:00:00']);
        $mine = $this->van(['departs_at' => $this->date.' 05:30:00']);
        $solo = $this->van(['departure_date' => now()->addMonths(2)->toDateString()]);
        $staff = $this->staff();
        $this->assign($mine, $staff);
        $this->assign($solo, $staff);

        $rows = collect($this->actingAs($staff)->getJson('/api/v1/staff/schedules/my')->assertOk()->json('data.schedules'))
            ->keyBy('id');

        $this->assertSame(['position' => 2, 'total' => 2, 'role' => 'sweep', 'unread' => 0], $rows[$mine->id]['convoy']);
        $this->assertNull($rows[$solo->id]['convoy']);
    }

    public function test_driver_schedule_list_says_which_van_of_the_convoy(): void
    {
        $driver = User::factory()->create(['phone' => '0891112222']);
        Role::findOrCreate('driver', 'web');
        $driver->assignRole('driver');
        $this->van(['departure_date' => now()->addDays(2)->toDateString(), 'departs_at' => now()->addDays(2)->toDateString().' 05:00:00']);
        $mine = $this->van([
            'departure_date' => now()->addDays(2)->toDateString(),
            'departs_at' => now()->addDays(2)->toDateString().' 05:30:00',
            'vehicle_id' => $this->vehicle(['driver_user_id' => $driver->id])->id,
        ]);

        $rows = collect($this->actingAs($driver)->getJson('/api/v1/driver/schedules')->assertOk()->json('data'))
            ->keyBy('id');

        $this->assertSame(['position' => 2, 'total' => 2, 'role' => 'sweep'], $rows[$mine->id]['convoy']);
    }
}
