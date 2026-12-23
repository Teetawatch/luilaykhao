<?php

namespace Tests\Feature;

use App\Models\PublicHoliday;
use App\Models\SchedulePickupPoint;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use App\Services\PickupArrivalStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * สถิติรถถึงจุดรับจริงเทียบนัด แยกวันปกติ/หยุดยาว + เตือนและเลื่อนเวลานัดตอนเปิดรอบ
 *
 * ปีใหม่ 2027: ศุกร์ 1 – อาทิตย์ 3 ม.ค. หยุด 3 วัน ช่วงรถติด = 31 ธ.ค. ถึง 2 ม.ค.
 */
class PickupArrivalStatsTest extends TestCase
{
    use RefreshDatabase;

    private Trip $trip;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // 10 ม.ค. 2027 10:00 เวลาไทย
        Carbon::setTestNow(Carbon::parse('2027-01-10 03:00:00', 'UTC'));

        PublicHoliday::create([
            'date' => '2027-01-01', 'name' => 'วันขึ้นปีใหม่', 'name_en' => "New Year's Day",
            'source' => PublicHoliday::SOURCE_MANUAL, 'is_active' => true,
        ]);

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');

        $this->trip = $this->makeTrip();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_staff_tap_wins_then_gps_then_nothing(): void
    {
        $van = Vehicle::create(['name' => 'รถตู้ 1', 'type' => 'van', 'capacity' => 12, 'license_plate' => 'กข 1']);
        $schedule = $this->schedule('2027-01-07', '05:00', ['vehicle_id' => $van->id]);

        // กดถึง 05:42 (ไทย) นัด 05:30 → ช้า 12
        $tapped = $this->point($schedule, '05:30', ['arrived_at' => Carbon::parse('2027-01-07 05:42', 'Asia/Bangkok')->utc()]);
        // ไม่ได้กด — GPS ไกล 06:20 แล้วใกล้ 06:38 นัด 06:30 → ช้า 8
        $gps = $this->point($schedule, '06:30', ['latitude' => 13.8, 'longitude' => 100.55]);
        $this->fix($van, 13.82, 100.55, '2027-01-07 06:20');
        $this->fix($van, 13.8003, 100.5501, '2027-01-07 06:38');
        // ไม่มีทั้งสองอย่าง
        $none = $this->point($schedule, '07:00', ['latitude' => 14.2, 'longitude' => 100.9]);

        $this->artisan('pickup-arrivals:record')->assertSuccessful();

        $tapped->refresh();
        $this->assertSame('staff', $tapped->arrival_source);
        $this->assertSame(12, $tapped->late_minutes);
        $this->assertFalse($tapped->holiday_rush);

        $gps->refresh();
        $this->assertSame('gps', $gps->arrival_source);
        $this->assertSame(8, $gps->late_minutes);

        $none->refresh();
        $this->assertNull($none->arrival_source);
        $this->assertNull($none->late_minutes);
        $this->assertNotNull($none->arrival_recorded_at);
    }

    public function test_rush_days_are_flagged_and_old_or_future_rounds_skipped(): void
    {
        // 5 ม.ค. 10:00 ไทย — ย้อน 7 วันถึง 29 ธ.ค.
        Carbon::setTestNow(Carbon::parse('2027-01-05 03:00:00', 'UTC'));

        $rush = $this->point($this->schedule('2027-01-02', '05:00'), '05:30', [
            'arrived_at' => Carbon::parse('2027-01-02 06:05', 'Asia/Bangkok')->utc(),
        ]);
        $old = $this->point($this->schedule('2026-12-20', '05:00'), '05:30');
        $future = $this->point($this->schedule('2027-01-15', '05:00'), '05:30');

        $this->artisan('pickup-arrivals:record')->assertSuccessful();

        $this->assertTrue($rush->refresh()->holiday_rush);
        $this->assertSame(35, $rush->late_minutes);
        $this->assertNull($old->refresh()->arrival_recorded_at);
        $this->assertNull($future->refresh()->arrival_recorded_at);
    }

    public function test_admin_sees_the_rush_warning_and_suggested_shift(): void
    {
        $this->recorded($this->trip, '2026-12-31', true, [30, 20]);
        $this->recorded($this->trip, '2027-01-02', true, [25]);
        $this->recorded($this->trip, '2027-01-06', false, [5]);
        $this->recorded($this->trip, '2027-01-07', false, [-3, 4]);

        $res = $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/admin/pickup-rush?trip_id={$this->trip->id}&date=2027-12-31")
            ->assertOk()
            ->assertJsonPath('data.source', 'trip')
            ->assertJsonPath('data.enough_data', true)
            ->assertJsonPath('data.holiday.rounds', 2)
            ->assertJsonPath('data.normal.rounds', 2);

        // หยุดยาวเฉลี่ย 25 วันปกติ (5+0+4)/3 = 3 → ช้ากว่า 22 → เสนอ 25
        $this->assertEquals(25, $res->json('data.holiday.avg_late'));
        $this->assertSame(22, $res->json('data.extra_late_minutes'));
        $this->assertSame(25, $res->json('data.suggest_shift_minutes'));
        $this->assertNull($res->json('data.rush'), 'ปีหน้ายังไม่มีวันหยุดในตาราง');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/admin/pickup-rush?trip_id={$this->trip->id}&date=2026-12-31")
            ->assertJsonPath('data.rush.name', 'วันขึ้นปีใหม่');
    }

    public function test_a_new_trip_borrows_every_trips_numbers(): void
    {
        $this->recorded($this->trip, '2026-12-31', true, [30]);
        $this->recorded($this->trip, '2027-01-02', true, [30]);
        $this->recorded($this->trip, '2027-01-06', false, [0]);
        $this->recorded($this->trip, '2027-01-07', false, [0]);

        $fresh = $this->makeTrip();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/admin/pickup-rush?trip_id={$fresh->id}")
            ->assertOk()
            ->assertJsonPath('data.source', 'all_trips')
            ->assertJsonPath('data.suggest_shift_minutes', 30)
            ->assertJsonPath('data.points', []);
    }

    public function test_too_little_data_suggests_nothing(): void
    {
        $this->recorded($this->trip, '2026-12-31', true, [40]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/admin/pickup-rush?trip_id={$this->trip->id}")
            ->assertOk()
            ->assertJsonPath('data.enough_data', false)
            ->assertJsonPath('data.suggest_shift_minutes', null);
    }

    public function test_shift_moves_every_point_and_the_departure(): void
    {
        $schedule = $this->schedule('2027-01-20', '05:00');
        $a = $this->point($schedule, '05:30');
        $b = $this->point($schedule, '06:15');
        $blank = $this->point($schedule, null);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/admin/schedules/{$schedule->id}/pickup-points/shift", ['minutes' => -20])
            ->assertOk()
            ->assertJsonPath('data.points', 2)
            ->assertJsonPath('data.bookings', 0);

        $this->assertSame('05:10', $a->refresh()->pickup_time);
        $this->assertSame('05:55', $b->refresh()->pickup_time);
        $this->assertNull($blank->refresh()->pickup_time);
        $this->assertSame('2027-01-20 04:40:00', $schedule->refresh()->departs_at->format('Y-m-d H:i:s'));
    }

    public function test_shift_refuses_a_departed_round_or_zero(): void
    {
        $past = $this->schedule('2027-01-07', '05:00');
        $this->point($past, '05:30');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/admin/schedules/{$past->id}/pickup-points/shift", ['minutes' => -15])
            ->assertStatus(422);

        $future = $this->schedule('2027-01-20', '05:00');
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/admin/schedules/{$future->id}/pickup-points/shift", ['minutes' => 0])
            ->assertStatus(422);
    }

    public function test_staff_without_admin_role_cannot_read_or_shift(): void
    {
        $schedule = $this->schedule('2027-01-20', '05:00');

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson("/api/v1/admin/pickup-rush?trip_id={$this->trip->id}")
            ->assertForbidden();
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson("/api/v1/admin/schedules/{$schedule->id}/pickup-points/shift", ['minutes' => -10])
            ->assertForbidden();
    }

    private function makeTrip(): Trip
    {
        return Trip::create([
            'title' => 'ภูกระดึง', 'slug' => 'arrive-'.uniqid(), 'type' => 'trekking',
            'location' => 'เลย', 'difficulty' => 'medium', 'duration_days' => 1,
            'max_participants' => 12, 'price_per_person' => 3200, 'status' => 'active',
        ]);
    }

    private function schedule(string $date, ?string $time, array $extra = [], ?Trip $trip = null): TripSchedule
    {
        return TripSchedule::create(array_merge([
            'trip_id' => ($trip ?? $this->trip)->id,
            'departure_date' => $date,
            'return_date' => $date,
            'departs_at' => $time ? "{$date} {$time}:00" : null,
            'total_seats' => 12, 'booked_seats' => 8,
            'transport_type' => 'van', 'status' => 'open',
        ], $extra));
    }

    private function point(TripSchedule $schedule, ?string $time, array $extra = []): SchedulePickupPoint
    {
        return SchedulePickupPoint::create(array_merge([
            'schedule_id' => $schedule->id,
            'region' => 'bangkok',
            'region_label' => 'กรุงเทพ',
            'pickup_location' => 'จุด '.uniqid(),
            'price' => 0,
            'pickup_time' => $time,
        ], $extra));
    }

    private function fix(Vehicle $van, float $lat, float $lng, string $thaiTime): void
    {
        VehicleLocation::create([
            'vehicle_id' => $van->id, 'latitude' => $lat, 'longitude' => $lng,
            'recorded_at' => Carbon::parse($thaiTime, 'Asia/Bangkok')->utc(),
        ]);
    }

    /** รอบที่บันทึกสถิติไว้แล้ว — หนึ่งจุดต่อค่า late */
    private function recorded(Trip $trip, string $date, bool $rush, array $lates): void
    {
        $schedule = $this->schedule($date, '05:00', [], $trip);

        foreach ($lates as $i => $late) {
            $this->point($schedule, '05:30')->forceFill([
                'pickup_location' => "จุด {$i}",
                'late_minutes' => $late,
                'holiday_rush' => $rush,
                'arrival_source' => 'staff',
                'arrival_recorded_at' => now(),
            ])->saveQuietly();
        }
    }
}
