<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\SchedulePickupPoint;
use App\Models\Trip;
use App\Models\TripLesson;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\HolidayRushService;
use App\Services\WeatherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** บรีฟสตาฟก่อนเดินทาง — ตัวเลขต้องตรงกับหน้ารายการงานและหน้ารายชื่อเสมอ */
class StaffBriefTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private TripSchedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();
        // 27 ธ.ค. 11:00 UTC = 18:00 เวลาไทย คืนก่อนเดินทาง
        $this->travelTo('2026-12-27 11:00:00');

        $this->schedule = $this->makeSchedule();
        $this->staff = $this->userWithRole('staff');
        $this->schedule->staff()->attach($this->staff->id, ['assigned_by' => $this->staff->id]);
    }

    private function userWithRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function makeSchedule(array $attributes = []): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'ดอยหลวงเชียงดาว', 'slug' => 'brief-'.uniqid(), 'type' => 'trekking',
            'location' => 'เชียงใหม่', 'difficulty' => 'medium', 'duration_days' => 2,
            'max_participants' => 20, 'price_per_person' => 1500, 'status' => 'active',
        ]);

        return TripSchedule::create(array_merge([
            'trip_id' => $trip->id, 'departure_date' => '2026-12-28', 'return_date' => '2026-12-29',
            'departs_at' => '2026-12-28 05:30:00', 'total_seats' => 20, 'booked_seats' => 0,
            'transport_type' => 'van', 'status' => 'open',
        ], $attributes));
    }

    /** @param list<array<string, mixed>> $passengers */
    private function book(array $passengers, array $attributes = []): Booking
    {
        $booking = Booking::create(array_merge([
            'booking_ref' => 'BRIEF-'.uniqid(), 'user_id' => User::factory()->create()->id,
            'schedule_id' => $this->schedule->id, 'status' => 'confirmed',
            'qr_code' => Booking::generateQrCode(), 'total_amount' => 1500, 'paid_amount' => 1500,
        ], $attributes));

        foreach ($passengers as $i => $extra) {
            // not_going_at/checked_in_at ไม่อยู่ใน fillable
            (new BookingPassenger)->forceFill([
                'booking_id' => $booking->id, 'name' => 'Passenger '.($i + 1), 'phone' => '0800000000', ...$extra,
            ])->save();
        }

        return $booking;
    }

    private function point(string $time, int $sort = 0): SchedulePickupPoint
    {
        return SchedulePickupPoint::create([
            'schedule_id' => $this->schedule->id, 'region' => 'bangkok', 'region_label' => 'กรุงเทพ',
            'pickup_location' => "จุด {$time}", 'price' => 0, 'pickup_time' => $time, 'sort_order' => $sort,
        ]);
    }

    private function brief(?User $user = null, ?int $scheduleId = null): TestResponse
    {
        return $this->actingAs($user ?? $this->staff, 'sanctum')
            ->getJson('/api/v1/staff/schedules/'.($scheduleId ?? $this->schedule->id).'/brief');
    }

    public function test_numbers_match_the_round_list_and_the_manifest(): void
    {
        $this->schedule->update(['water_plan' => ['handouts' => [['when' => 'ก่อนขึ้น', 'bottles' => 2, 'ml' => 600]]]]);
        $this->book([
            ['allergies' => 'กุ้ง'],
            ['allergies' => ' กุ้ง '],
            ['allergies' => 'ไม่มี', 'health_notes' => '-'],
            ['allergies' => 'ถั่ว', 'not_going_at' => now()],
        ], ['total_amount' => 3000]);

        $brief = $this->brief()->assertOk()->json('data');
        $row = $this->getJson('/api/v1/staff/schedules/my')->json('data.schedules.0');
        $manifest = $this->actingAs($this->userWithRole('admin'), 'sanctum')
            ->getJson("/api/v1/driver/schedules/{$this->schedule->id}/manifest")->assertOk()->json('data');

        $this->assertSame(3, $brief['people']);
        $this->assertSame($row['total_confirmed'] - $row['not_going_count'], $brief['people']);
        $this->assertSame([['text' => 'กุ้ง', 'count' => 2]], $brief['care']['allergies']);
        $this->assertSame([], $brief['care']['health']);
        $this->assertSame(2, $brief['care']['total']);
        $this->assertSame($manifest['summary']['care_alerts'], $brief['care']['total']);
        $this->assertSame($row['todo']['outstanding'], $brief['todo']['outstanding']);
        $this->assertSame(1, $brief['todo']['outstanding']);
        $this->assertSame(6, $brief['water']['total_bottles']);
        $this->assertSame($row['water']['total_bottles'], $brief['water']['total_bottles']);
    }

    public function test_someone_who_said_no_but_boarded_is_counted(): void
    {
        $this->book([['allergies' => 'ถั่ว', 'not_going_at' => now(), 'checked_in_at' => now()]]);

        $this->brief()->assertJsonPath('data.people', 1)->assertJsonPath('data.care.total', 1);
    }

    public function test_header_carries_the_round_and_its_times(): void
    {
        $this->brief()
            ->assertJsonPath('data.schedule_id', $this->schedule->id)
            ->assertJsonPath('data.trip_title', 'ดอยหลวงเชียงดาว')
            ->assertJsonPath('data.departure_date', '2026-12-28')
            ->assertJsonPath('data.starts_on', '2026-12-28')
            ->assertJsonPath('data.return_date', '2026-12-29')
            ->assertJsonPath('data.depart_time', '05:30')
            ->assertJsonPath('data.is_flight', false);
    }

    public function test_a_van_leaving_the_night_before_starts_on_that_night(): void
    {
        $this->schedule->update(['departure_date' => '2026-12-29', 'return_date' => '2026-12-30', 'departs_at' => '2026-12-28 23:00:00']);

        $this->brief()->assertJsonPath('data.starts_on', '2026-12-28')->assertJsonPath('data.depart_time', '23:00');
    }

    public function test_a_flight_just_after_midnight_starts_on_the_meeting_day(): void
    {
        $this->schedule->update([
            'transport_type' => 'flight', 'departs_at' => '2026-12-28 00:30:00', 'meeting_time' => '21:30',
        ]);

        $this->brief()->assertJsonPath('data.starts_on', '2026-12-27')->assertJsonPath('data.first_pickup_time', '21:30');
        // การ์ดบนแท็บงานสตาฟต้องนับวันเดียวกับบรีฟ
        $this->getJson('/api/v1/staff/schedules/my')->assertJsonPath('data.schedules.0.starts_on', '2026-12-27');
    }

    public function test_a_round_without_a_departure_time_never_shows_midnight(): void
    {
        $this->schedule->update(['departs_at' => null]);

        $this->brief()->assertOk()->assertJsonPath('data.depart_time', null);
    }

    public function test_window(): void
    {
        // เวลา UTC ที่ตรงกับเที่ยงคืนไทยพอดี เส้นแบ่งต้องเป็นวันไทย ไม่ใช่วัน UTC
        foreach ([
            '2026-12-20 16:59:00' => 422,
            '2026-12-20 17:00:00' => 200,
            '2026-12-29 16:59:00' => 200,
            '2026-12-29 17:00:00' => 422,
        ] as $now => $status) {
            $this->travelTo($now);
            $this->assertSame($status, $this->brief()->status(), $now);
        }

        $this->travelTo('2026-12-27 11:00:00');
        $this->schedule->update(['status' => 'cancelled']);
        $this->brief()->assertUnprocessable();
    }

    public function test_access(): void
    {
        $this->brief()->assertOk();
        $this->brief($this->userWithRole('admin'))->assertOk();
        $this->brief($this->userWithRole('operator'))->assertOk();

        $this->brief($this->userWithRole('staff'))->assertForbidden();
        $this->brief(User::factory()->create())->assertForbidden();
        $this->brief(null, 999999)->assertNotFound();

        $this->schedule->staff()->updateExistingPivot($this->staff->id, ['released_at' => now()]);
        $this->brief()->assertForbidden();
    }

    public function test_first_pickup_ignores_points_nobody_uses(): void
    {
        $this->point('04:00');
        $used = $this->point('05:00', 1);
        $gone = $this->point('04:30', 2);
        $later = $this->point('05:20', 3);
        $this->book([[], ['pickup_point_id' => $later->id], ['pickup_point_id' => $gone->id, 'not_going_at' => now()]], ['pickup_point_id' => $used->id]);

        $this->brief()->assertJsonPath('data.first_pickup_time', '05:00');
    }

    public function test_first_pickup_ignores_people_who_travel_on_their_own(): void
    {
        $early = $this->point('04:00');
        $later = $this->point('05:20', 1);
        $this->book([[]], ['pickup_point_id' => $early->id, 'is_join_trip' => true]);
        $this->book([[]], ['pickup_point_id' => $later->id]);

        $this->brief()->assertJsonPath('data.people', 2)->assertJsonPath('data.first_pickup_time', '05:20');
    }

    public function test_empty_round(): void
    {
        $this->brief()->assertOk()
            ->assertJsonPath('data.people', 0)
            ->assertJsonPath('data.care.total', 0)
            ->assertJsonPath('data.first_pickup_time', null)
            ->assertJsonPath('data.foreign', null)
            ->assertJsonPath('data.birthdays', []);
    }

    public function test_optional_parts_are_null_when_not_set(): void
    {
        $data = $this->brief()->json('data');

        foreach (['weather', 'water', 'permit', 'rush_note', 'convoy'] as $key) {
            $this->assertArrayHasKey($key, $data);
            $this->assertNull($data[$key], $key);
        }
        $this->assertSame([], $data['lessons']);
    }

    public function test_foreign_travellers(): void
    {
        $this->book([['nationality' => 'US'], ['nationality' => 'US'], ['nationality' => 'TH'], ['nationality' => null]]);

        $foreign = $this->brief()->json('data.foreign');

        $this->assertSame(2, $foreign['count']);
        $this->assertCount(1, $foreign['nationalities']);
        $this->assertSame('US', $foreign['nationalities'][0]['code']);
        $this->assertSame(2, $foreign['nationalities'][0]['count']);
        $this->assertNotContains('th', $foreign['languages']);
    }

    public function test_birthday_during_the_trip(): void
    {
        $this->book([['name' => 'สมหญิง ใจดี', 'nickname' => 'หญิง', 'birth_date' => '1995-12-29'], ['birth_date' => '1995-06-01']]);

        $this->brief()
            ->assertJsonCount(1, 'data.birthdays')
            ->assertJsonPath('data.birthdays.0.date', '2026-12-29');
    }

    public function test_lessons_of_the_same_trip_only(): void
    {
        $other = $this->makeSchedule();
        foreach ([[$this->schedule->trip_id, 'ห้องน้ำจุดพัก 2 ปิด'], [$other->trip_id, 'ของทริปอื่น']] as [$tripId, $body]) {
            TripLesson::create(['trip_id' => $tripId, 'category' => 'route', 'body' => $body, 'last_confirmed_at' => '2026-12-20 03:00:00']);
        }

        $this->brief()
            ->assertJsonCount(1, 'data.lessons')
            ->assertJsonPath('data.lessons.0.body', 'ห้องน้ำจุดพัก 2 ปิด')
            ->assertJsonPath('data.lessons.0.confirmed_on', '2026-12-20');
    }

    public function test_a_broken_optional_part_does_not_take_the_brief_down(): void
    {
        $this->book([['allergies' => 'กุ้ง']]);
        $this->mock(HolidayRushService::class, fn (MockInterface $m) => $m->shouldReceive('forSchedule')->andThrow(new \RuntimeException('boom')));
        $this->mock(WeatherService::class, fn (MockInterface $m) => $m->shouldReceive('attach')->andThrow(new \RuntimeException('boom')));

        $this->brief()->assertOk()
            ->assertJsonPath('data.people', 1)
            ->assertJsonPath('data.rush_note', null)
            ->assertJsonPath('data.weather', null);
    }
}
