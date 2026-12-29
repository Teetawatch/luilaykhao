<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\ChatDropoffRound;
use App\Models\LiveActivity;
use App\Models\SchedulePickupPoint;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use App\Services\ApnsLiveActivityService;
use App\Services\ChatDropoffService;
use App\Services\TripActivityService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Tests\Feature\Concerns\TripChatFixtures;
use Tests\TestCase;

/**
 * การ์ดขากลับต้องนับไปถึงจุดลงที่ลูกค้าเลือกในแชท และต้องเดินต่อเมื่อรถยังส่งคนไม่ครบ
 * ตอนเที่ยงคืน
 */
class ReturnLegDropoffTest extends TestCase
{
    use RefreshDatabase;
    use TripChatFixtures;

    /** จุดรับขาไป — จุดอื่นในเทสต์วัดเป็นกิโลเมตรขึ้นไปทางเหนือจากจุดนี้ */
    private const LAT = 14.0390;

    private const LNG = 100.6150;

    private const KM = 1 / 111.2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeTripChatPushes();
        Redis::shouldReceive('get')->andReturn(null);
        config(['services.google_maps.api_key' => '']);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ── จุดลงที่เลือกในแชท ────────────────────────────────────────────────

    public function test_the_card_counts_to_the_drop_off_point_chosen_in_chat(): void
    {
        [$schedule, $staff, $booking, $people] = $this->round('2026-10-11 17:00');
        $this->choose($schedule, $staff, $booking, $people, 'ปั๊มบางปะอิน', km: 30);
        $this->headingHome($schedule, 100, 80, 60);

        $state = $this->card($booking);

        $this->assertSame('returning', $state['stage']);
        $this->assertEqualsWithDelta(30, $state['distance_km'], 0.5);
        $this->assertSame('ปั๊มบางปะอิน', $state['pickup_name']);
        $this->assertSame('ปั๊มบางปะอิน', $state['place']);
        $this->assertStringContainsString('จุดส่ง ปั๊มบางปะอิน', $state['detail']);

        // ถึงจุดที่เลือก = ถึงแล้ว ทั้งที่ยังห่างจุดรับเดิมอีก 30 กม.
        $this->at('2026-10-11 17:30');
        $this->pin($schedule, 30.1);
        $this->assertSame('dropoff', $this->card($booking)['stage']);
    }

    public function test_a_point_without_a_map_pin_never_guesses_a_time_or_an_arrival(): void
    {
        [$schedule, $staff, $booking, $people] = $this->round('2026-10-11 17:00');
        $this->choose($schedule, $staff, $booking, $people, 'แยกบางนา', km: null);
        $this->headingHome($schedule, 100, 80, 60);

        $state = $this->card($booking);
        $this->assertSame('returning', $state['stage']);
        $this->assertSame('กำลังเดินทางกลับ', $state['headline']);
        $this->assertStringContainsString('แยกบางนา', $state['detail']);
        $this->assertNull($state['eta_minutes']);

        // ผ่านจุดรับเดิมไปเฉย ๆ ไม่ใช่การส่งคนนี้
        $this->at('2026-10-11 18:00');
        $this->pin($schedule, 0);
        $this->assertSame('returning', $this->card($booking)['stage']);
    }

    public function test_changing_the_point_on_the_way_home_moves_the_card_at_once(): void
    {
        [$schedule, $staff, $booking, $people] = $this->round('2026-10-11 17:00');
        $this->headingHome($schedule, 100, 80, 60);
        $this->assertSame('ปั๊ม ปตท. รังสิต', $this->card($booking)['pickup_name']);

        // รถจอดพักอยู่ จับทิศทางใหม่ไม่ได้ แต่รู้อยู่แล้วว่ากำลังกลับ
        $this->at('2026-10-11 17:50');
        $this->pin($schedule, 60);
        $this->choose($schedule, $staff, $booking, $people, 'ปั๊มบางปะอิน', km: 30);

        $state = $this->card($booking);
        $this->assertSame('returning', $state['stage']);
        $this->assertSame('ปั๊มบางปะอิน', $state['pickup_name']);
    }

    public function test_a_group_getting_off_at_two_places_follows_the_next_one(): void
    {
        [$schedule, $staff, $booking, [$dad, $mom]] = $this->round('2026-10-11 17:00');
        $card = $this->choose($schedule, $staff, $booking, [$dad], 'ปั๊มบางปะอิน', km: 30);
        $this->headingHome($schedule, 100, 80, 60);
        $this->assertSame('ปั๊มบางปะอิน', $this->card($booking)['pickup_name']);

        $this->at('2026-10-11 17:30');
        $this->pin($schedule, 30);
        app(ChatDropoffService::class)->setDropped($staff, $card->fresh(), [$dad->id], true);

        $state = $this->card($booking);
        $this->assertSame('returning', $state['stage']);
        $this->assertSame('ปั๊ม ปตท. รังสิต', $state['pickup_name']);

        app(ChatDropoffService::class)->setDropped($staff, $card->fresh(), [$mom->id], true);
        $this->assertSame('dropoff', $this->card($booking)['stage']);
    }

    public function test_a_typed_place_is_only_named_to_the_account_that_looks_after_the_seat(): void
    {
        [$schedule, $staff, $booking, $people] = $this->round('2026-10-11 17:00');
        $friend = User::factory()->create();
        BookingMember::create([
            'booking_id' => $booking->id, 'user_id' => $friend->id, 'status' => BookingMember::STATUS_ACTIVE,
        ]);
        $this->choose($schedule, $staff, $booking, $people, 'บ้านเลขที่ 99', km: 30);
        $this->headingHome($schedule, 100, 80, 60);

        foreach ([$friend->id, null] as $viewer) {
            $state = $this->card($booking, $viewer);
            $this->assertSame('returning', $state['stage']);
            $this->assertStringNotContainsString('99', json_encode($state, JSON_UNESCAPED_UNICODE));
            $this->assertEqualsWithDelta(30, $state['distance_km'], 0.5);
        }
    }

    public function test_typed_places_never_cost_an_extra_google_request(): void
    {
        config(['services.google_maps.api_key' => 'test-key']);
        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 80000, 'duration' => '7200s', 'staticDuration' => '5400s',
            'polyline' => ['encodedPolyline' => ''],
            'legs' => [['distanceMeters' => 80000, 'duration' => '7200s', 'staticDuration' => '5400s']],
        ]]])]);

        [$schedule, $staff, $booking, [$dad, $mom]] = $this->round('2026-10-11 17:00');
        $this->headingHome($schedule, 100, 80, 60);
        $this->card($booking);
        $this->choose($schedule, $staff, $booking, [$dad, $mom], 'ปั๊มบางปะอิน', km: 30);

        // Google: 60 กม. = 120 นาที → 30 กม. บนเส้นเดียวกัน ≈ 60 นาที
        $this->assertSame('ขากลับ · ถึงราว 18:00 น.', $this->card($booking)['headline']);
        Http::assertSentCount(1);
    }

    // ── ข้ามเที่ยงคืน ─────────────────────────────────────────────────────

    public function test_the_card_keeps_going_past_midnight_while_the_van_is_still_dropping_people(): void
    {
        [$schedule, , $booking] = $this->round('2026-10-11 23:30');
        $this->headingHome($schedule, 140, 120, 100);
        $this->assertSame('returning', $this->card($booking)['stage']);

        $this->at('2026-10-12 00:40');
        $this->pin($schedule, 40);
        $state = $this->card($booking);
        $this->assertSame('returning', $state['stage']);
        $this->assertEqualsWithDelta(40, $state['distance_km'], 0.5);

        $this->at('2026-10-12 01:20');
        $this->pin($schedule, 0.1);
        $this->assertSame('dropoff', $this->card($booking)['stage']);
        $this->at('2026-10-12 01:51');
        $this->assertNull($this->card($booking));
    }

    public function test_a_van_that_left_late_is_picked_up_after_midnight(): void
    {
        [$schedule, , $booking] = $this->round('2026-10-12 00:30');
        $this->headingHome($schedule, 140, 120, 100);

        $this->assertSame('returning', $this->card($booking)['stage']);
    }

    public function test_midnight_still_closes_the_card_when_nobody_is_being_driven_home(): void
    {
        [$schedule, , $booking] = $this->round('2026-10-11 23:50');
        $this->assertSame('trip_day', $this->card($booking)['stage']);

        $this->at('2026-10-12 00:01');
        $this->assertNull($this->card($booking));

        // รถจอดอยู่กับที่ ถึงยังแชร์อยู่ก็ไม่ใช่ขากลับ
        $this->headingHome($schedule, 100, 100, 100);
        $this->assertNull($this->card($booking));
    }

    public function test_after_midnight_the_card_closes_once_the_van_goes_silent_or_morning_comes(): void
    {
        [$schedule, , $booking] = $this->round('2026-10-11 23:30');
        $this->headingHome($schedule, 340, 320, 300);
        $this->card($booking);

        $this->at('2026-10-12 00:25');
        $this->assertSame('returning', $this->card($booking)['stage']);
        $this->at('2026-10-12 00:31');
        $this->assertNull($this->card($booking));

        $this->at('2026-10-12 05:59');
        $this->pin($schedule, 60);
        $this->assertSame('returning', $this->card($booking)['stage']);
        $this->at('2026-10-12 06:00');
        $this->assertNull($this->card($booking));
    }

    public function test_the_minute_sync_updates_the_card_after_midnight_and_ends_it_when_dropped(): void
    {
        [$schedule, , $booking] = $this->round('2026-10-11 23:30');
        $this->headingHome($schedule, 140, 120, 100);
        $this->card($booking);
        LiveActivity::create([
            'booking_id' => $booking->id, 'schedule_id' => $schedule->id, 'user_id' => $booking->user_id,
            'platform' => 'ios', 'push_token' => 'tok', 'started_at' => now(), 'stage' => 'returning',
        ]);

        $ended = 0;
        $updated = [];
        $this->mock(ApnsLiveActivityService::class, function ($m) use (&$ended, &$updated) {
            $m->shouldReceive('update')->andReturnUsing(function ($a, $state) use (&$updated) {
                $updated[] = $state['stage'];

                return true;
            });
            $m->shouldReceive('end')->andReturnUsing(function ($a) use (&$ended) {
                $a->forceFill(['ended_at' => now()])->save();
                $ended++;

                return true;
            });
        });

        $this->at('2026-10-12 00:40');
        $this->pin($schedule, 40);
        $this->artisan('trip-activity:sync')->assertSuccessful();
        $this->assertSame([['returning'], 0], [$updated, $ended]);

        $this->at('2026-10-12 01:20');
        $this->pin($schedule, 0.1);
        $this->artisan('trip-activity:sync')->assertSuccessful();
        $this->at('2026-10-12 01:51');
        $this->artisan('trip-activity:sync')->assertSuccessful();
        $this->assertSame([['returning', 'dropoff'], 1], [$updated, $ended]);
    }

    public function test_a_card_swiped_away_on_the_last_evening_stays_away_after_midnight(): void
    {
        [, , $booking] = $this->round('2026-10-11 22:00');
        $activities = app(TripActivityService::class);
        $activities->markDismissed($booking->id, $booking->user_id);
        $dismissed = fn () => (fn () => $this->wasDismissed($booking->id, $booking->user_id))->call($activities);

        $this->at('2026-10-12 01:00');
        $this->assertTrue($dismissed());
        $this->at('2026-10-12 06:01');
        $this->assertFalse($dismissed());
    }

    // ── helpers ──────────────────────────────────────────────────────────

    private function at(string $bangkok): void
    {
        Carbon::setTestNow(Carbon::parse($bangkok, 'Asia/Bangkok'));
    }

    /** @return array{0: TripSchedule, 1: User, 2: Booking, 3: array} */
    private function round(string $now): array
    {
        $this->at('2026-10-10 05:00');

        $van = Vehicle::create(['name' => 'รถตู้ 1', 'type' => 'van', 'capacity' => 12, 'license_plate' => 'กข 1234', 'status' => 'active']);
        $schedule = $this->tripSchedule(['vehicle_id' => $van->id, 'departs_at' => '2026-10-10 06:00:00']);
        $point = SchedulePickupPoint::create([
            'schedule_id' => $schedule->id, 'region' => 'central', 'region_label' => 'ภาคกลาง',
            'price' => 0, 'pickup_location' => 'ปั๊ม ปตท. รังสิต', 'latitude' => self::LAT, 'longitude' => self::LNG,
        ]);
        [, $booking, $people] = $this->party($schedule, ['พ่อ ใจดี', 'แม่ ใจดี'], ['pickup_point_id' => $point->id]);

        $this->at('2026-10-10 06:00');
        $booking->forceFill(['checked_in' => true, 'checked_in_at' => now()])->saveQuietly();
        foreach ($people as $person) {
            $person->forceFill(['checked_in_at' => now()])->saveQuietly();
        }

        $this->at($now);

        return [$schedule->fresh(), $this->staffOf($schedule), $booking, $people];
    }

    private function choose(TripSchedule $schedule, User $staff, Booking $booking, array $people, string $label, ?float $km): ChatDropoffRound
    {
        $service = app(ChatDropoffService::class);

        return $service->choose(
            $booking->user,
            $service->open($staff, $schedule),
            array_map(fn ($p) => $p->id, $people),
            null,
            $label,
            $km === null ? null : self::LAT + $km * self::KM,
            $km === null ? null : self::LNG,
            null,
            false,
        );
    }

    private function headingHome(TripSchedule $schedule, float $old, float $mid, float $now): void
    {
        $this->pin($schedule, $old, 40);
        $this->pin($schedule, $mid, 20);
        $this->pin($schedule, $now);
    }

    private function pin(TripSchedule $schedule, float $km, int $minutesAgo = 0): void
    {
        VehicleLocation::create([
            'vehicle_id' => $schedule->vehicle_id,
            'latitude' => self::LAT + $km * self::KM,
            'longitude' => self::LNG,
            'speed' => 80,
            'recorded_at' => now()->subMinutes($minutesAgo),
        ]);
    }

    /** @return array<string, mixed>|null */
    private function card(Booking $booking, int|false|null $viewer = false): ?array
    {
        $activities = app()->make(TripActivityService::class);

        return $activities->stateFor(
            Booking::with($activities->relations())->find($booking->id),
            $viewer === false ? $booking->user_id : $viewer,
        );
    }
}
