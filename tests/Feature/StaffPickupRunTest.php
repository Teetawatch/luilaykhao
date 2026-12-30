<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\SchedulePickupPoint;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleShareStop;
use App\Services\Maps\VehicleEtaService;
use App\Services\VehicleLocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ปุ่มเดียวตามจังหวะของสตาฟ: ออกรถ → ถึงจุดรับ → ออกจากจุดนี้ → รับครบ
 *
 * จอดรอลูกค้าไม่ใช่การปิดตำแหน่ง — ปิดครั้งเดียวตอนกด "รับครบ" ที่จุดสุดท้าย
 */
class StaffPickupRunTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private TripSchedule $schedule;

    private SchedulePickupPoint $first;

    private SchedulePickupPoint $second;

    private Booking $atFirst;

    private Booking $atSecond;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo($this->bangkok('05:00'));
        $this->scenario();
    }

    public function test_the_button_follows_the_whole_morning(): void
    {
        $this->assertRun(['phase' => 'before', 'action' => 'start', 'total' => 2]);

        $this->act('start')->assertOk();
        $this->assertRun(['phase' => 'driving', 'action' => 'arrive', 'point.id' => $this->first->id, 'point.number' => 1]);

        $this->travelTo($this->bangkok('05:25'));
        $this->act('arrive', ['point_id' => $this->first->id, 'latitude' => 13.8023, 'longitude' => 100.5537])
            ->assertOk()
            ->assertJsonPath('data.pickup_run.phase', 'parked')
            ->assertJsonPath('data.pickup_run.action', 'leave')
            ->assertJsonPath('data.pickup_run.ready', false)
            ->assertJsonPath('data.pickup_run.waiting', 1)
            ->assertJsonPath('data.pickup_run.wait_deadline_label', '05:45')
            ->assertJsonPath('data.pickup_run.next.id', $this->second->id);
        $this->assertSame(1, SmartNotification::where('type', 'pickup_arrived')->count());

        // จอดรอ ≠ ปิด
        $this->assertSame(0, VehicleShareStop::count());

        $this->checkIn($this->atFirst);
        $this->assertRun(['phase' => 'parked', 'ready' => true, 'waiting' => 0]);

        // ขึ้นครบแล้วออกได้ก่อนครบ 15 นาที
        $this->travelTo($this->bangkok('05:32'));
        $this->act('leave', ['point_id' => $this->first->id])
            ->assertOk()
            ->assertJsonPath('data.pickup_run.action', 'arrive')
            ->assertJsonPath('data.pickup_run.point.id', $this->second->id)
            ->assertJsonPath('data.pickup_run.point.number', 2);
        $this->assertNotNull($this->first->fresh()->completed_at);
        $this->assertSame([$this->atSecond->user_id], SmartNotification::where('type', 'pickup_approaching')->pluck('user_id')->all());

        $this->travelTo($this->bangkok('06:00'));
        $this->act('arrive', ['point_id' => $this->second->id])
            ->assertOk()
            ->assertJsonPath('data.pickup_run.action', 'finish')
            ->assertJsonPath('data.pickup_run.ready', false);

        $this->checkIn($this->atSecond);
        $this->assertSame(0, VehicleShareStop::count());

        $this->act('finish')->assertOk()->assertJsonPath('data.pickup_run', null);
        $this->assertSame('all_aboard', VehicleShareStop::sole()->reason);
        $this->assertNull(app(VehicleLocationService::class)->autoShareMode($this->schedule->fresh()));
    }

    public function test_leaving_early_is_refused_and_leaving_someone_behind_must_be_confirmed(): void
    {
        $this->travelTo($this->bangkok('05:30'));
        $this->act('arrive', ['point_id' => $this->first->id])->assertOk();

        $this->travelTo($this->bangkok('05:40'));
        $this->act('leave')->assertStatus(422)
            ->assertJsonPath('message', 'ยังไม่ครบเวลารอ — ออกได้ตั้งแต่ 05:45 น.');

        $this->travelTo($this->bangkok('05:46'));
        $this->act('leave')->assertStatus(409)->assertJsonPath('errors.confirm', 'missed');
        $this->assertNull($this->first->fresh()->departed_at);

        $this->act('leave', ['confirm' => true])
            ->assertOk()
            ->assertJsonPath('data.pickup_run.point.id', $this->second->id);
        $this->assertNotNull($this->atFirst->passengers()->first()->missed_pickup_at);
        $this->assertSame(1, SmartNotification::where('type', 'pickup_missed')->count());
        // จุดถัดไปต้องรู้ว่ารถกำลังไป แม้จุดนี้จะจบด้วยคนตกรถ
        $this->assertSame(1, SmartNotification::where('type', 'pickup_approaching')->count());
    }

    public function test_pressing_twice_answers_ok_and_notifies_once(): void
    {
        foreach ([1, 2] as $_) {
            $this->act('arrive', ['point_id' => $this->first->id])->assertOk();
        }
        $this->assertSame(1, SmartNotification::where('type', 'pickup_arrived')->count());

        $this->checkIn($this->atFirst);
        foreach ([1, 2] as $_) {
            $this->act('leave', ['point_id' => $this->first->id])->assertOk();
        }
        $this->assertSame(1, SmartNotification::where('type', 'pickup_approaching')->count());

        foreach ([1, 2] as $_) {
            $this->act('finish', ['confirm' => true])->assertOk();
        }
        $this->assertSame(1, VehicleShareStop::count());
    }

    public function test_arriving_while_far_away_asks_first(): void
    {
        $far = ['point_id' => $this->first->id, 'latitude' => 13.70, 'longitude' => 100.50];

        $this->act('arrive', $far)->assertStatus(409)->assertJsonPath('errors.confirm', 'far');
        $this->assertNull($this->first->fresh()->arrived_at);

        $this->act('arrive', $far + ['confirm' => true])->assertOk();
        $this->assertNotNull($this->first->fresh()->arrived_at);
    }

    public function test_finishing_with_people_left_elsewhere_asks_first(): void
    {
        $this->act('arrive', ['point_id' => $this->first->id])->assertOk();
        $this->checkIn($this->atFirst);

        $this->act('finish')->assertStatus(409)->assertJsonPath('errors.confirm', 'unfinished');
        $this->assertSame(0, VehicleShareStop::count());
    }

    public function test_forgetting_to_press_leave_is_closed_by_the_vans_own_position(): void
    {
        $this->act('arrive', ['point_id' => $this->first->id, 'latitude' => 13.8023, 'longitude' => 100.5537])->assertOk();

        $this->travel(1)->minutes();
        $this->ping(13.8023, 100.5537)->assertOk()->assertJsonPath('data.parked.point_id', $this->first->id);

        // ยังมีคนไม่ขึ้น — ระบบไม่ตัดสินว่าใครตกรถแทนสตาฟ
        $this->travel(1)->minutes();
        $this->ping(13.8080, 100.5537, 40)->assertOk()->assertJsonPath('data.parked.point_id', $this->first->id);
        $this->assertNull($this->first->fresh()->departed_at);

        $this->checkIn($this->atFirst);
        $this->travel(1)->minutes();
        $this->ping(13.8090, 100.5537, 40)->assertOk()->assertJsonPath('data.parked', null);
        $this->assertNotNull($this->first->fresh()->departed_at);
        $this->assertRun(['phase' => 'driving', 'point.id' => $this->second->id]);
    }

    public function test_finishing_stops_the_phone_that_is_still_sending(): void
    {
        $this->ping(13.80, 100.55)->assertOk();
        $this->act('finish', ['confirm' => true])->assertOk();

        $this->travel(2)->minutes();
        $this->ping(13.80, 100.55)->assertStatus(422);
        $this->assertNotNull(app(VehicleLocationService::class)->stopInEffect($this->schedule->fresh()));

        // ขากลับ/กดผิด — เปิดเองแล้วต้องส่งต่อได้
        $this->ping(13.80, 100.55, takeover: true)->assertOk();
        $this->ping(13.81, 100.55)->assertOk();
    }

    public function test_reopening_right_after_finishing_is_not_refused(): void
    {
        $this->ping(13.80, 100.55)->assertOk();
        $this->act('finish', ['confirm' => true])->assertOk();

        $this->travel(20)->seconds();
        $this->ping(13.80, 100.55, takeover: true)->assertOk();
        $this->travel(15)->seconds();
        $this->ping(13.80, 100.55)->assertOk();
    }

    public function test_customers_see_where_the_van_is_parked(): void
    {
        $this->ping(13.8020, 100.5530)->assertOk();
        app(VehicleEtaService::class)->refresh($this->schedule->fresh());

        $this->act('arrive', ['point_id' => $this->first->id])->assertOk();
        $this->assertSame(
            ['pickup_point_id' => $this->first->id, 'name' => 'หมอชิต'],
            $this->eta()['parked'],
        );

        $this->checkIn($this->atFirst);
        $this->act('leave')->assertOk();
        $this->assertNull($this->eta()['parked']);
    }

    public function test_there_is_no_button_outside_the_pickup_hours_or_for_strangers(): void
    {
        $this->travelTo($this->bangkok('01:00'));
        $this->actingAs($this->staff, 'sanctum')
            ->getJson('/api/v1/staff/schedules/my')
            ->assertOk()
            ->assertJsonPath('data.schedules.0.pickup_run', null);
        $this->act('start')->assertStatus(422);

        $stranger = User::factory()->create();
        $stranger->assignRole('staff');
        $this->travelTo($this->bangkok('05:00'));
        $this->actingAs($stranger, 'sanctum')
            ->postJson("/api/v1/staff/schedules/{$this->schedule->id}/pickup-run", ['action' => 'start'])
            ->assertStatus(403);
    }

    public function test_undoing_an_arrival_brings_the_button_back(): void
    {
        $this->act('arrive', ['point_id' => $this->first->id])->assertOk();

        $this->actingAs($this->staff, 'sanctum')
            ->deleteJson("/api/v1/staff/schedules/{$this->schedule->id}/pickup-points/{$this->first->id}/arrived")
            ->assertOk();

        $this->assertNull($this->first->fresh()->parked_latitude);
        $this->act('start')->assertOk()->assertJsonPath('data.pickup_run.action', 'arrive');
    }

    public function test_the_phone_is_told_which_stop_it_is_parked_at(): void
    {
        $this->act('arrive', [
            'point_id' => $this->first->id, 'latitude' => 13.8023, 'longitude' => 100.5537,
        ])->assertOk();

        $parked = $this->ping(13.8023, 100.5537)->assertOk()->json('data.parked');
        $this->assertSame($this->first->id, $parked['point_id']);
        $this->assertSame($this->first->fresh()->arrived_at->toIso8601String(), $parked['arrived_at']);

        // หน้ารายชื่อผู้โดยสารใช้ปุ่มตัวเดียวกับหน้างานสตาฟ
        $this->actingAs($this->staff, 'sanctum')
            ->getJson("/api/v1/driver/schedules/{$this->schedule->id}/manifest")
            ->assertOk()
            ->assertJsonPath('data.pickup_run.action', 'leave')
            ->assertJsonPath('data.pickup_run.point.arrived_at', $parked['arrived_at']);

        $this->checkIn($this->atFirst);
        $this->act('leave')->assertOk();
        $this->ping(13.81, 100.56)->assertOk()->assertJsonPath('data.parked', null);
    }

    private function eta(): array
    {
        $service = app(VehicleEtaService::class);

        return $service->present($service->snapshot($this->schedule->id));
    }

    /** @param  array<string, mixed>  $expected */
    private function assertRun(array $expected): void
    {
        $response = $this->actingAs($this->staff, 'sanctum')->getJson('/api/v1/staff/schedules/my')->assertOk();
        foreach ($expected as $path => $value) {
            $response->assertJsonPath("data.schedules.0.pickup_run.{$path}", $value);
        }
    }

    /** @param  array<string, mixed>  $body */
    private function act(string $action, array $body = []): TestResponse
    {
        return $this->actingAs($this->staff, 'sanctum')
            ->postJson("/api/v1/staff/schedules/{$this->schedule->id}/pickup-run", ['action' => $action] + $body);
    }

    private function ping(float $lat, float $lng, float $speed = 0, bool $takeover = false): TestResponse
    {
        return $this->actingAs($this->staff, 'sanctum')
            ->postJson("/api/v1/staff/schedules/{$this->schedule->id}/vehicle-location", [
                'latitude' => $lat, 'longitude' => $lng, 'speed' => $speed, 'takeover' => $takeover,
            ]);
    }

    private function checkIn(Booking $booking): void
    {
        $booking->passengers()->update(['checked_in_at' => now()]);
        $booking->update(['checked_in' => true]);
    }

    private function bangkok(string $time): Carbon
    {
        return Carbon::parse(now('Asia/Bangkok')->toDateString().' '.$time, 'Asia/Bangkok');
    }

    private function scenario(): void
    {
        Role::findOrCreate('staff');
        $this->staff = User::factory()->create();
        $this->staff->assignRole('staff');

        $trip = Trip::create([
            'title' => 'ยอดดอยหลวง', 'slug' => 'run-'.uniqid(), 'type' => 'trekking', 'location' => 'เชียงราย',
            'difficulty' => 'medium', 'duration_days' => 2, 'max_participants' => 12,
            'price_per_person' => 2500, 'status' => 'active',
        ]);
        $vehicle = Vehicle::create([
            'name' => 'รถตู้คันที่ 1', 'type' => 'van', 'capacity' => 10, 'license_plate' => 'ฮก 8899',
        ]);

        $today = now('Asia/Bangkok')->toDateString();
        $this->schedule = TripSchedule::create([
            'trip_id' => $trip->id, 'vehicle_id' => $vehicle->id, 'departure_date' => $today,
            'departs_at' => $today.' 05:30:00',
            'return_date' => now('Asia/Bangkok')->addDay()->toDateString(),
            'total_seats' => 12, 'booked_seats' => 2, 'transport_type' => 'van', 'status' => 'open',
        ]);
        $this->schedule->forceFill(['departure_confirmed_at' => now()])->save();
        $this->schedule->staff()->attach($this->staff->id, ['assigned_by' => $this->staff->id]);

        // จุดที่ไม่มีใครจอง ต้องไม่ถูกนับหรือถูกเรียกให้แวะ
        $this->point('อนุสาวรีย์', '05:15', 0, 13.7649, 100.5383);
        $this->first = $this->point('หมอชิต', '05:30', 1, 13.8023, 100.5537);
        $this->second = $this->point('รังสิต', '06:00', 2, 13.9890, 100.6177);

        $this->atFirst = $this->book($this->first);
        $this->atSecond = $this->book($this->second);
    }

    private function point(string $name, string $time, int $order, float $lat, float $lng): SchedulePickupPoint
    {
        return SchedulePickupPoint::create([
            'schedule_id' => $this->schedule->id, 'region' => 'bangkok', 'region_label' => 'กรุงเทพฯ',
            'pickup_location' => $name, 'pickup_time' => $time, 'price' => 0, 'sort_order' => $order,
            'latitude' => $lat, 'longitude' => $lng,
        ]);
    }

    private function book(SchedulePickupPoint $point): Booking
    {
        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(), 'user_id' => User::factory()->create()->id,
            'schedule_id' => $this->schedule->id, 'qr_code' => Booking::generateQrCode(),
            'status' => 'confirmed', 'total_amount' => 2500, 'pickup_point_id' => $point->id,
        ]);
        BookingPassenger::create([
            'booking_id' => $booking->id, 'title' => 'Mr.', 'name' => 'ลูกทริป', 'phone' => '0811111111',
            'pickup_point_id' => $point->id,
        ]);

        return $booking;
    }
}
