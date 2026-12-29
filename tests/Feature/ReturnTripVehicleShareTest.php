<?php

namespace Tests\Feature;

use App\Jobs\RemindStaffToShareLocationJob;
use App\Models\Booking;
use App\Models\ChatDropoffRound;
use App\Models\ScheduleItineraryItem;
use App\Models\SchedulePickupPoint;
use App\Models\SmartNotification;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use App\Models\VehicleShareStop;
use App\Services\TripActivityService;
use App\Services\VehicleLocationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BooksTravellers;
use Tests\Feature\Concerns\TripChatFixtures;
use Tests\TestCase;

/**
 * ตำแหน่งรถขากลับ — สตาฟปิดแชร์ไปตั้งแต่รับครบวันแรก ลูกค้าจึงไม่เคยเห็นรถขากลับเลย
 *
 * ถามตอนเปิดการ์ดจุดลง, เตือนตอนใกล้เวลากลับ, และปิดให้เองเมื่อส่งครบทุกคน
 */
class ReturnTripVehicleShareTest extends TestCase
{
    use BooksTravellers;
    use RefreshDatabase;
    use TripChatFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeTripChatPushes();
        Redis::shouldReceive('get')->andReturn(null);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ── ถามตอนเปิดการ์ดจุดลง ──────────────────────────────────────────────

    public function test_opening_the_drop_off_card_asks_for_the_van_position_on_the_way_home(): void
    {
        [$schedule, $staff] = $this->round();
        $this->stoppedAfterPickup($schedule, $staff);

        $this->at('2026-10-11 13:00');
        $this->openCard($schedule, $staff)->assertJsonPath('data.share_location_prompt', true);
    }

    public function test_it_does_not_ask_while_the_van_is_already_shared_or_still_going_out(): void
    {
        [$schedule, $staff] = $this->round();
        $this->stoppedAfterPickup($schedule, $staff);

        // วันแรก ยังเป็นขาไป
        $this->at('2026-10-10 12:00');
        $this->openCard($schedule, $staff)->assertJsonPath('data.share_location_prompt', false);

        $this->at('2026-10-11 13:00');
        $this->send($schedule, $staff, takeover: true)->assertOk();
        $this->assertFalse(app(VehicleLocationService::class)->returnShareNeeded($schedule->fresh()));
    }

    // ── เตือนตอนใกล้เวลากลับ ──────────────────────────────────────────────

    public function test_staff_are_nudged_once_when_the_plan_says_it_is_time_to_head_home(): void
    {
        [$schedule, $staff] = $this->round();
        $this->stoppedAfterPickup($schedule, $staff);
        $this->plan($schedule, '2026-10-10', '20:00', 'เดินทางกลับที่พัก');
        $this->plan($schedule, '2026-10-11', '15:00', 'เดินทางกลับกรุงเทพฯ');
        $this->plan($schedule, '2026-10-11', '21:00', 'ถึงกรุงเทพฯ โดยสวัสดิภาพ');

        $this->at('2026-10-11 14:50');
        $this->assertSame([], $this->nudges());

        $this->at('2026-10-11 15:00');
        $this->assertCount(1, $this->nudges());
        $this->at('2026-10-11 15:10');
        $nudge = $this->nudges();

        $this->assertCount(1, $nudge);
        $this->assertSame($staff->id, $nudge[0]->user_id);
        $this->assertSame('2026-10-11', $nudge[0]->data['on']);
        $this->assertStringContainsString('ขากลับ', $nudge[0]->title);
    }

    public function test_without_a_plan_the_nudge_follows_the_return_time_then_early_afternoon(): void
    {
        [$schedule] = $this->round();
        $locations = app(VehicleLocationService::class);

        $this->assertSame('2026-10-11 13:00', $locations->returnStartsAt($schedule)->format('Y-m-d H:i'));

        $schedule->update(['return_time' => '20:30']);
        $this->assertSame('2026-10-11 18:30', $locations->returnStartsAt($schedule->fresh())->format('Y-m-d H:i'));

        // ทัวร์ครึ่งวัน ออกบ่าย — ไม่เตือนก่อนรถออกครบสามชั่วโมง
        $schedule->update(['return_date' => '2026-10-10', 'departs_at' => '2026-10-10 12:30:00', 'return_time' => '16:00']);
        $this->assertSame('2026-10-10 15:30', $locations->returnStartsAt($schedule->fresh())->format('Y-m-d H:i'));
    }

    public function test_no_nudge_when_staff_turned_it_off_on_the_way_home_or_everyone_is_dropped(): void
    {
        [$schedule, $staff] = $this->round();

        $this->at('2026-10-11 13:30');
        $stop = app(VehicleLocationService::class)->recordStop($schedule, $staff, 'battery');
        $this->at('2026-10-11 14:00');
        $this->assertSame([], $this->nudges());

        $stop->delete();
        app(VehicleLocationService::class)->recordAllDropped($schedule, $staff->id);
        $this->assertSame([], $this->nudges());
    }

    // ── ส่งครบแล้วปิดให้เอง ───────────────────────────────────────────────

    public function test_sharing_ends_by_itself_once_everyone_is_dropped(): void
    {
        [$schedule, $staff, $booking, [$dad, $mom]] = $this->round();
        $this->at('2026-10-11 15:00');
        $card = $this->openCard($schedule, $staff)->json('data.dropoff.id');
        $this->send($schedule, $staff, takeover: true)->assertOk();

        $this->drop($schedule, $staff, $card, [$dad->id]);
        $this->send($schedule, $staff)->assertOk();
        $this->assertNotNull($this->shareMode($schedule));

        $this->drop($schedule, $staff, $card, [$mom->id]);

        $stop = VehicleShareStop::sole();
        $this->assertSame('ส่งครบทุกจุดแล้ว', $stop->reasonLabel());
        $this->assertSame($staff->id, $stop->user_id);

        // เครื่องที่ยังส่งอยู่โดนปฏิเสธ (แอปหยุดเองเมื่อได้ 422) และไม่มีใครเปิดต่อให้เอง
        $this->at('2026-10-11 15:20');
        $before = VehicleLocation::count();
        $this->send($schedule, $staff)->assertStatus(422);
        $this->assertSame($before, VehicleLocation::count());
        $this->assertNull($this->shareMode($schedule));
        $this->assertSame([], $this->nudges());

        // รถยังมีงาน — กดสวิตช์เองเปิดต่อได้
        $this->send($schedule, $staff, takeover: true)->assertOk();
        $this->send($schedule, $staff)->assertOk();
        $this->assertNotNull($this->shareMode($schedule));
    }

    public function test_closing_the_card_with_people_still_aboard_keeps_sharing(): void
    {
        [$schedule, $staff, , [$dad]] = $this->round();
        $this->at('2026-10-11 15:00');
        $card = $this->openCard($schedule, $staff)->json('data.dropoff.id');
        $this->send($schedule, $staff, takeover: true)->assertOk();
        $this->drop($schedule, $staff, $card, [$dad->id]);

        $this->postJson($this->chatUrl($schedule, "dropoffs/{$card}/close"))->assertOk();

        $this->assertSame(0, VehicleShareStop::count());
        $this->send($schedule, $staff)->assertOk();
    }

    public function test_undoing_the_last_drop_brings_the_card_and_the_sharing_back(): void
    {
        [$schedule, $staff, , [$dad, $mom]] = $this->round();
        $this->at('2026-10-11 15:00');
        $card = $this->openCard($schedule, $staff)->json('data.dropoff.id');
        $this->send($schedule, $staff, takeover: true)->assertOk();
        $this->drop($schedule, $staff, $card, [$dad->id, $mom->id]);

        $this->drop($schedule, $staff, $card, [$mom->id], dropped: false)
            ->assertJsonPath('data.dropoff.is_closed', false);

        $this->assertNull(ChatDropoffRound::find($card)->closed_at);
        $this->send($schedule, $staff)->assertOk();
        $this->drop($schedule, $staff, $card, [$mom->id])->assertJsonPath('data.dropoff.is_closed', true);
        $this->assertSame(1, VehicleShareStop::count());
    }

    public function test_staff_cannot_send_the_automatic_reason_themselves(): void
    {
        [$schedule, $staff] = $this->round();
        $this->at('2026-10-11 15:00');

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/v1/staff/schedules/{$schedule->id}/vehicle-location/stop", ['reason' => VehicleShareStop::ALL_DROPPED])
            ->assertStatus(422);
    }

    // ── การ์ดบนหน้าจอล็อกของลูกค้า ───────────────────────────────────────

    public function test_the_lock_screen_card_says_arrived_then_closes_after_staff_drop_the_group(): void
    {
        [$schedule, $staff, $booking, [$dad, $mom]] = $this->round();
        $this->at('2026-10-11 15:00');
        $booking->forceFill(['checked_in' => true, 'checked_in_at' => now()->subDay()])->saveQuietly();
        foreach ([$dad, $mom] as $p) {
            $p->forceFill(['checked_in_at' => now()->subDay()])->saveQuietly();
        }
        $card = $this->openCard($schedule, $staff)->json('data.dropoff.id');

        // ลงไปคนเดียว อีกคนยังอยู่บนรถ
        $this->drop($schedule, $staff, $card, [$dad->id]);
        $this->assertNotSame('dropoff', $this->card($booking)['stage']);

        $this->drop($schedule, $staff, $card, [$mom->id]);
        $this->assertSame('dropoff', $this->card($booking)['stage']);

        $this->at('2026-10-11 15:31');
        $this->assertNull($this->card($booking));
    }

    // ── helpers ──────────────────────────────────────────────────────────

    private function at(string $bangkok): void
    {
        Carbon::setTestNow(Carbon::parse($bangkok, 'Asia/Bangkok'));
    }

    /** @return array{0: TripSchedule, 1: User, 2: Booking, 3: array} */
    private function round(): array
    {
        $this->at('2026-10-10 05:00');

        $van = Vehicle::create(['name' => 'รถตู้ 1', 'type' => 'van', 'capacity' => 12, 'license_plate' => 'กข 1234', 'status' => 'active']);
        $schedule = $this->tripSchedule([
            'vehicle_id' => $van->id,
            'departs_at' => '2026-10-10 06:00:00',
            'departure_confirmed_at' => now(),
        ]);
        $point = SchedulePickupPoint::create([
            'schedule_id' => $schedule->id, 'region' => 'central', 'region_label' => 'ภาคกลาง',
            'price' => 0, 'pickup_location' => 'ปั๊ม ปตท. รังสิต', 'latitude' => 14.0390, 'longitude' => 100.6150,
        ]);
        [, $booking, $people] = $this->party($schedule, ['พ่อ ใจดี', 'แม่ ใจดี'], ['pickup_point_id' => $point->id]);
        $this->confirmDeparture($schedule);

        return [$schedule->fresh(), $this->staffOf($schedule), $booking, $people];
    }

    /** วันแรก: แชร์ตอนรับคน แล้วกดปิดเมื่อรับครบ — สิ่งที่สตาฟทำจริงทุกทริป */
    private function stoppedAfterPickup(TripSchedule $schedule, User $staff): void
    {
        $this->at('2026-10-10 07:00');
        $this->send($schedule, $staff)->assertOk();
        $this->at('2026-10-10 08:00');
        app(VehicleLocationService::class)->recordStop($schedule->fresh(), $staff, 'all_aboard');
    }

    private function send(TripSchedule $schedule, User $staff, bool $takeover = false): TestResponse
    {
        return $this->actingAs($staff, 'sanctum')->postJson(
            "/api/v1/staff/schedules/{$schedule->id}/vehicle-location",
            ['latitude' => 14.9, 'longitude' => 101.2, 'speed' => 80] + ($takeover ? ['takeover' => true] : []),
        );
    }

    private function openCard(TripSchedule $schedule, User $staff): TestResponse
    {
        return $this->actingAs($staff, 'sanctum')->postJson($this->chatUrl($schedule, 'dropoffs'))->assertCreated();
    }

    private function drop(TripSchedule $schedule, User $staff, int $card, array $ids, bool $dropped = true): TestResponse
    {
        return $this->actingAs($staff, 'sanctum')
            ->postJson($this->chatUrl($schedule, "dropoffs/{$card}/drop"), ['passenger_ids' => $ids, 'dropped' => $dropped])
            ->assertOk();
    }

    private function shareMode(TripSchedule $schedule): ?string
    {
        return app(VehicleLocationService::class)->autoShareMode($schedule->fresh());
    }

    private function plan(TripSchedule $schedule, string $date, string $time, string $title): void
    {
        ScheduleItineraryItem::create([
            'schedule_id' => $schedule->id, 'item_date' => $date, 'time' => $time, 'title' => $title, 'sort_order' => 0,
        ]);
    }

    /** @return array<int, SmartNotification> */
    private function nudges(): array
    {
        (new RemindStaffToShareLocationJob)->handle();

        return SmartNotification::where('type', 'staff_share_location')
            ->where('data->slot', 'return')->get()->all();
    }

    /** @return array<string, mixed>|null */
    private function card(Booking $booking): ?array
    {
        $activities = app()->make(TripActivityService::class);

        return $activities->stateFor(Booking::with($activities->relations())->find($booking->id));
    }
}
