<?php

namespace Tests\Feature;

use App\Http\Requests\Admin\StoreTripRequest;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\AtRiskScheduleService;
use App\Services\ConvoyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ทัวร์ครึ่งวัน — ระยะเวลาเป็นชั่วโมง, ภาษาไกด์, หลายรอบเวลาในวันเดียว,
 * ขั้นต่ำออกรอบที่ตั้งเองทีละรอบ
 */
class HalfDayTourTest extends TestCase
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

        $this->trip = Trip::create([
            'title' => 'ทัวร์ครึ่งวันน้ำตกบัวตอง',
            'slug' => 'half-day-'.uniqid(),
            'type' => 'day-tour',
            'location' => 'เชียงใหม่',
            'difficulty' => 'easy',
            'duration_days' => 1,
            'duration_hours_min' => 6,
            'duration_hours_max' => 8,
            'guide_languages' => ['zh', 'th', 'xx', 'en'],
            'max_participants' => 10,
            'price_per_person' => 990,
            'status' => 'active',
        ]);
        $this->date = now()->addDays(20)->toDateString();
    }

    private function round(array $overrides = []): TripSchedule
    {
        return TripSchedule::create(array_merge([
            'trip_id' => $this->trip->id,
            'departure_date' => $this->date,
            'return_date' => $this->date,
            'total_seats' => 10,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ], $overrides));
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    public function test_trip_reports_hours_and_guide_languages_in_order(): void
    {
        $res = $this->getJson('/api/v1/trips/'.$this->trip->slug)->assertOk();

        $res->assertJsonPath('data.duration_hours_min', 6)
            ->assertJsonPath('data.duration_hours_max', 8)
            ->assertJsonPath('data.duration_hours_label', '6–8 ชม.')
            // รหัสที่ไม่รู้จักถูกตัดทิ้ง เรียงตามลำดับมาตรฐาน
            ->assertJsonPath('data.guide_languages', ['th', 'en', 'zh']);

        $this->getJson('/api/v1/trips/'.$this->trip->slug, ['X-App-Language' => 'en'])
            ->assertJsonPath('data.duration_hours_label', '6–8 hr');
    }

    public function test_single_hour_value_and_regular_trips(): void
    {
        $this->trip->update(['duration_hours_min' => 5, 'duration_hours_max' => null]);
        $this->assertSame('5 ชม.', $this->trip->fresh()->durationHoursLabel());

        $this->trip->update(['duration_hours_min' => null]);
        $this->assertNull($this->trip->fresh()->durationHoursLabel());
    }

    public function test_round_shows_its_time_range(): void
    {
        $morning = $this->round(['departs_at' => $this->date.' 05:30:00', 'return_time' => '13:30']);
        $plain = $this->round();

        $this->assertSame('05:30–13:30', $morning->timeRangeLabel());
        $this->assertNull($plain->timeRangeLabel());

        $this->getJson("/api/v1/schedules/{$morning->id}")
            ->assertOk()
            ->assertJsonPath('data.time_label', '05:30–13:30')
            ->assertJsonPath('data.return_time', '13:30');
    }

    public function test_morning_and_afternoon_rounds_are_not_one_convoy(): void
    {
        $morning = $this->round(['departs_at' => $this->date.' 05:30:00']);
        $afternoon = $this->round(['departs_at' => $this->date.' 12:30:00']);
        $convoys = app(ConvoyService::class);

        $this->assertFalse($convoys->isConvoy($morning));
        $this->assertFalse($convoys->isConvoy($afternoon));

        // คันที่สองของรอบเช้า (ออกห่างกันไม่กี่นาที) ยังเป็นขบวนเดียวกับรอบเช้า
        $morningVan2 = $this->round(['departs_at' => $this->date.' 05:45:00']);
        $this->assertSame(
            [$morning->id, $morningVan2->id],
            $convoys->vans($morning)->pluck('id')->sort()->values()->all(),
        );
        $this->assertFalse($convoys->isConvoy($afternoon));
    }

    public function test_rounds_without_times_still_form_one_convoy(): void
    {
        $a = $this->round();
        $b = $this->round();

        $this->assertTrue(app(ConvoyService::class)->isConvoy($a));
        $this->assertCount(2, app(ConvoyService::class)->vans($b));
    }

    public function test_round_minimum_overrides_the_global_setting(): void
    {
        // คนละช่วงเวลา — ไม่ใช่ขบวนเดียวกัน (ขบวนเดียวกันนับที่นั่งรวม)
        $small = $this->round(['min_seats' => 4, 'booked_seats' => 4, 'departs_at' => $this->date.' 05:30:00']);
        $global = $this->round(['booked_seats' => 4, 'departs_at' => $this->date.' 12:30:00']);

        $this->assertSame(TripSchedule::STATUS_GUARANTEED, $small->departureStatus());
        $this->assertSame(0, $small->seatsToGuarantee());
        $this->assertFalse($small->holdsTravelMessages());

        $this->assertNotSame(TripSchedule::STATUS_GUARANTEED, $global->departureStatus());
        $this->assertTrue($global->holdsTravelMessages());

        $allowed = TripSchedule::query()->travelMessagesAllowed()->pluck('id')->all();
        $this->assertContains($small->id, $allowed);
        $this->assertNotContains($global->id, $allowed);

        $this->getJson("/api/v1/schedules/{$small->id}")
            ->assertJsonPath('data.guarantee_min_seats', 4)
            ->assertJsonPath('data.min_seats', 4);
    }

    public function test_at_risk_radar_uses_each_round_minimum(): void
    {
        $met = $this->round(['min_seats' => 4, 'booked_seats' => 4, 'departs_at' => $this->date.' 05:30:00']);
        $short = $this->round(['min_seats' => 4, 'booked_seats' => 2, 'departs_at' => $this->date.' 12:30:00']);

        $rows = app(AtRiskScheduleService::class)->atRisk(30);

        $this->assertNotContains($met->id, $rows->pluck('id')->all());
        $row = $rows->firstWhere('id', $short->id);
        $this->assertNotNull($row);
        $this->assertSame(4, $row['min_seats']);
        $this->assertSame(2, $row['seats_needed']);
    }

    public function test_admin_saves_minimum_and_return_time(): void
    {
        $admin = $this->admin();

        $res = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/schedules', [
            'trip_id' => $this->trip->id,
            'departure_date' => $this->date,
            'departs_at' => $this->date.' 12:30',
            'return_date' => $this->date,
            'return_time' => '18:30',
            'min_seats' => 3,
            'total_seats' => 10,
            'transport_type' => 'van',
            'notify_customers' => false,
        ])->assertSuccessful();

        $schedule = TripSchedule::findOrFail($res->json('data.id'));
        $this->assertSame(3, $schedule->min_seats);
        $this->assertSame('12:30–18:30', $schedule->timeRangeLabel());

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/admin/schedules/{$schedule->id}", ['min_seats' => null, 'return_time' => '25:00'])
            ->assertStatus(422);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/admin/schedules/{$schedule->id}", ['min_seats' => null])
            ->assertOk();
        $this->assertNull($schedule->fresh()->min_seats);
    }

    public function test_admin_validates_hours_and_languages_on_trip(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/admin/trips/{$this->trip->id}", [
                'duration_hours_min' => 8,
                'duration_hours_max' => 6,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('duration_hours_max');

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/admin/trips/{$this->trip->id}", [
                'guide_languages' => ['th', 'fr'],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('guide_languages.1');

        // ช่องเดียวก็พอ ("5 ชม.") — ช่องว่างอีกช่องต้องไม่ทำให้ gte ล้ม
        $rules = array_intersect_key(
            (new StoreTripRequest)->rules(),
            array_flip(['duration_hours_min', 'duration_hours_max', 'guide_languages', 'guide_languages.*']),
        );
        $this->assertTrue(Validator::make(
            ['duration_hours_min' => null, 'duration_hours_max' => 5, 'guide_languages' => ['en']],
            $rules,
        )->passes());
        $this->assertTrue(Validator::make(['duration_hours_min' => 6, 'duration_hours_max' => 8], $rules)->passes());
    }
}
