<?php

namespace Tests\Feature;

use App\Models\FlightUpdate;
use App\Models\ScheduleStaffAssignment;
use App\Models\SmartNotification;
use App\Services\TripActivityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FlightTripFixtures;
use Tests\TestCase;

/** เวลาท้องถิ่นของเที่ยวบิน การแจ้งดีเลย์/เกต และการ์ดหน้าจอล็อกของขาไปและขากลับ */
class FlightCenterTest extends TestCase
{
    use FlightTripFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFlightTrip();
        $this->fakeCurrencyRates();
    }

    /** @return array<string, mixed> */
    private function lockScreen(string $thaiTime, bool $boarded = true): array
    {
        $this->travelToThai($thaiTime);
        if ($boarded && ! $this->traveller->checked_in_at) {
            $at = now()->subHours(1);
            $this->traveller->update(['checked_in_at' => $at]);
            $this->booking->update(['checked_in' => true, 'checked_in_at' => $at]);
        }
        $service = app(TripActivityService::class);

        return $service->stateFor($this->booking->fresh($service->relations()), $this->owner->id);
    }

    private function announce(array $data, string $direction = 'outbound')
    {
        return $this->actingAs($this->team('admin'), 'sanctum')->postJson(
            "/api/v1/admin/schedules/{$this->schedule->id}/flight-status",
            ['leg_id' => $this->legId($direction), ...$data],
        );
    }

    public function test_every_flight_time_says_which_clock_it_is_on(): void
    {
        $plan = $this->getJson("/api/v1/trips/{$this->trip->slug}")->assertOk()->json('data.schedules.0.flight_plan');
        $out = $plan['legs']['outbound'][0];

        $this->assertSame('เวลาไทย', $out['depart_time_label']);
        $this->assertSame('เวลาโตเกียว', $out['arrive_time_label']);
        // 08:00 ไทย → 16:00 โตเกียว = 14:00 ไทย → บิน 6 ชม. ไม่ใช่ 8
        $this->assertSame(360, $out['duration_minutes']);
        $this->assertSame('2027-03-10 14:00:00', $out['arrive_at_thai']);
    }

    public function test_the_brief_page_lists_both_flights_with_their_clocks(): void
    {
        $this->travelToThai('2027-03-08 09:00');

        $this->get('/t/'.$this->booking->ensureBriefToken())->assertOk()
            ->assertSee('TG676')->assertSee('TG677')
            ->assertSee('เวลาโตเกียว')->assertSee('เวลาไทย');
    }

    public function test_a_delay_reaches_the_traveller_and_keeps_the_planned_time(): void
    {
        $this->announce(['state' => 'delayed', 'depart_at' => '2027-03-10 09:40', 'gate' => 'D4'])->assertOk();

        $leg = $this->schedule->fresh()->flightLegs()['outbound'][0];
        $this->assertSame('2027-03-10 09:40:00', $leg['effective_depart_at']);
        $this->assertStringContainsString('08:00', $leg['depart_at']);
        $this->assertSame('delayed', $leg['status']['state']);

        $push = SmartNotification::where('user_id', $this->owner->id)->where('type', 'flight_update')->sole();
        $this->assertStringContainsString('TG676', $push->title);
        $this->assertStringContainsString('09:40', $push->body);
        $this->assertStringContainsString('08:00', $push->body);
        $this->assertStringContainsString('D4', $push->body);
    }

    public function test_the_same_status_twice_is_not_announced_again(): void
    {
        $this->announce(['gate' => 'D4'])->assertOk();
        $this->announce(['gate' => 'D4'])->assertStatus(422);

        $this->assertSame(1, FlightUpdate::count());
        $this->assertSame(1, SmartNotification::where('user_id', $this->owner->id)->where('type', 'flight_update')->count());
    }

    public function test_only_staff_on_the_round_may_announce(): void
    {
        $staff = $this->team('staff');
        $url = "/api/v1/staff/schedules/{$this->schedule->id}/flight-status";
        $body = ['leg_id' => $this->legId(), 'gate' => 'D4'];

        $this->actingAs($staff, 'sanctum')->postJson($url, $body)->assertForbidden();

        ScheduleStaffAssignment::create(['schedule_id' => $this->schedule->id, 'user_id' => $staff->id]);
        $this->actingAs($staff, 'sanctum')->postJson($url, $body)->assertOk();
        $this->actingAs($this->owner, 'sanctum')->postJson($url, $body)->assertForbidden();
    }

    public function test_the_lock_screen_follows_the_outbound_flight_to_landing(): void
    {
        $this->announce(['gate' => 'D4']);

        $waiting = $this->lockScreen('2027-03-10 06:30');
        $this->assertSame('onboard', $waiting['stage']);
        $this->assertSame('08:00 น.', $waiting['title']);
        $this->assertStringContainsString('ประตู D4', $waiting['place']);

        $this->assertSame('boarding', $this->lockScreen('2027-03-10 07:20')['stage']);

        $flying = $this->lockScreen('2027-03-10 10:00');
        $this->assertSame('onboard', $flying['stage']);
        $this->assertSame('ถึงโตเกียว 16:00 น.', $flying['headline']);
        $this->assertStringContainsString('เวลาโตเกียว', $flying['note']);
        // 16:00 โตเกียว = 07:00 UTC
        $this->assertStringStartsWith('2027-03-10T07:00:00', $flying['countdown_to']);

        $this->assertSame('ถึงโตเกียวแล้ว', $this->lockScreen('2027-03-10 14:20')['headline']);
    }

    public function test_a_delay_moves_the_lock_screen_countdown(): void
    {
        $this->announce(['state' => 'delayed', 'depart_at' => '2027-03-10 09:40']);

        $card = $this->lockScreen('2027-03-10 07:30');

        $this->assertSame('09:40 น.', $card['title']);
        $this->assertSame('เครื่องออก (เวลาใหม่)', $card['caption']);
        $this->assertSame(130, $card['eta_minutes']);
    }

    public function test_the_return_flight_gets_its_own_card(): void
    {
        $this->announce(['gate' => '32'], 'return');

        // 17:00 โตเกียว = 15:00 ไทย → ก่อนออก 5 ชม.
        $packing = $this->lockScreen('2027-03-14 10:00');
        $this->assertSame('preparing', $packing['stage']);
        $this->assertSame('เที่ยวบินกลับออก 17:00 น.', $packing['headline']);
        $this->assertStringContainsString('เวลาโตเกียว', $packing['note']);
        $this->assertSame(300, $packing['eta_minutes']);
        $this->assertStringContainsString('ประตู 32', $packing['place']);

        $this->assertSame('boarding', $this->lockScreen('2027-03-14 14:15')['stage']);
        $this->assertStringContainsString('21:30', $this->lockScreen('2027-03-14 17:00')['headline']);
    }

    public function test_someone_never_scanned_is_not_stuck_at_the_outbound_gate(): void
    {
        $this->assertNotSame('boarding', $this->lockScreen('2027-03-12 10:00', boarded: false)['stage']);
        $this->assertSame('boarding', $this->lockScreen('2027-03-14 14:15', boarded: false)['stage']);
    }

    public function test_a_cancelled_flight_is_said_plainly(): void
    {
        $this->announce(['state' => 'cancelled', 'message' => 'รอทีมงานที่เคาน์เตอร์ H']);

        $card = $this->lockScreen('2027-03-10 04:30', boarded: false);
        $this->assertStringContainsString('ถูกยกเลิก', $card['headline']);
        $this->assertSame('รอทีมงานที่เคาน์เตอร์ H', $card['detail']);
    }

    public function test_the_card_speaks_the_travellers_language(): void
    {
        $this->owner->update(['locale' => 'en']);

        $card = $this->lockScreen('2027-03-10 10:00');
        $this->assertSame('Arriving in Tokyo 16:00', $card['headline']);
        $this->assertDoesNotMatchRegularExpression('/[ก-๙]/u', $card['headline'].$card['detail'].$card['note'].implode('', $card['step_labels']));
    }
}
