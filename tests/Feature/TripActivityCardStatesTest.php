<?php

namespace Tests\Feature;

use App\Models\PublicHoliday;
use App\Models\ScheduleAnnouncement;
use App\Models\ScheduleItineraryItem;
use App\Models\User;
use App\Services\TripActivityCard;
use App\Services\TripActivityService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Tests\Concerns\TripActivityFixtures;
use Tests\TestCase;

/** แต่ละช่วงของการ์ดวันเดินทางโชว์อะไร — หนึ่งเทสต์ต่อหนึ่งแถวของตารางใน spec */
class TripActivityCardStatesTest extends TestCase
{
    use RefreshDatabase;
    use TripActivityFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTripActivity('Mo Chit');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_preparing_shows_the_pickup_time(): void
    {
        $this->vehicle();

        $state = $this->assertCard('preparing', [
            'caption' => 'รถมารับ',
            'title' => '20:00 น.',
            'note' => 'VIP Van',
            'place' => 'Mo Chit',
            'countdown_to' => '2026-09-05T13:00:00+00:00',
            'step_labels' => ['เตรียมตัว', 'รถกำลังมา', 'รถถึง', 'ขึ้นรถ'],
            'step_total' => 4,
            'step_index' => 0,
            'seat_label' => 'ที่นั่ง A1',
            'pass_label' => 'QR ขึ้นรถ',
            'minute_unit' => 'นาที',
            'short_text' => '20:00',
        ]);

        // ข้อความเดิมยังอยู่ครบสำหรับแอปรุ่นเก่าและแอนดรอยด์
        $this->assertSame('รถมารับเวลา 20:00 น.', $state['headline']);
        $this->assertSame('เตรียมตัวไปที่จุดรับ Mo Chit', $state['detail']);
    }

    public function test_the_night_before_says_tomorrow(): void
    {
        $this->travelToThai('2026-09-04 23:30');
        $this->point->update(['pickup_time' => '05:00']);
        $this->schedule->update(['departs_at' => '2026-09-05 05:00:00']);

        $this->assertCard('countdown', [
            'caption' => 'รถมารับพรุ่งนี้', 'title' => '05:00 น.', 'step_index' => 0, 'step_total' => 4,
            'pass_label' => 'QR ขึ้นรถ', 'countdown_to' => '2026-09-04T22:00:00+00:00',
        ]);
    }

    public function test_a_point_without_a_time_uses_the_departure_time(): void
    {
        $this->point->update(['pickup_time' => null]);

        $this->assertCard('preparing', ['caption' => 'รถออก', 'title' => '20:00 น.', 'step_index' => 0]);
    }

    public function test_a_round_without_a_time_never_prints_midnight(): void
    {
        $this->point->update(['pickup_time' => null]);
        $this->schedule->update(['departs_at' => null]);
        $this->travelToThai('2026-09-04 20:00');

        $state = $this->assertCard('countdown', [
            'caption' => null, 'title' => null, 'countdown_to' => null, 'short_text' => null,
            'step_index' => 0, 'step_total' => 4, 'pass_label' => 'QR ขึ้นรถ', 'place' => 'Mo Chit',
        ]);
        $this->assertSame('พรุ่งนี้ออกเดินทาง', $state['headline']);
    }

    public function test_a_van_on_its_way_shows_minutes(): void
    {
        $this->vehicle();
        $this->vanAt(13.8020 + 0.06, 100.5530);

        $state = $this->assertCard('approaching', [
            'title' => '10 นาที', 'step_index' => 1, 'step_total' => 4, 'pass_label' => 'QR ขึ้นรถ',
            'countdown_to' => null, 'short_text' => null,
            // บรรทัดเล็กคือ kicker ที่ส่งอยู่แล้ว — ไม่ส่งประโยคเดียวกันสองช่อง
            'caption' => null,
        ]);
        $this->assertSame('รถจะถึงจุดรับภายใน', $state['kicker']);
    }

    public function test_an_arrived_van_without_a_plate(): void
    {
        $this->vehicle();
        $this->vanAt(13.8020, 100.5530, 0);

        $state = $this->assertCard('arrived', [
            'caption' => null, 'title' => null, 'step_index' => 2, 'step_total' => 4,
            'pass_label' => 'QR ขึ้นรถ', 'place' => 'Mo Chit',
        ]);
        $this->assertSame('รถถึงจุดรับแล้ว', $state['headline']);
    }

    public function test_just_boarded(): void
    {
        $this->checkIn('2026-09-05 17:55');

        $state = $this->assertCard('onboard', [
            'caption' => null, 'title' => null, 'note' => null, 'place' => null,
            'step_index' => 3, 'step_total' => 4, 'pass_label' => null, 'countdown_to' => null,
        ]);
        $this->assertSame('ขึ้นรถเรียบร้อยแล้ว', $state['headline']);
    }

    public function test_the_plan_counts_stops(): void
    {
        $this->checkIn('2026-09-05 16:00');
        $this->item('First', '17:00');
        $this->item('Viewpoint', '19:00');
        $this->item('Camp', '21:00');

        $state = $this->assertCard('itinerary', [
            'caption' => 'ถัดไปตามแผน', 'title' => null, 'note' => 'จุดที่ 2 จาก 3',
            'step_labels' => null, 'step_total' => 3, 'step_index' => 1, 'pass_label' => null,
            'short_text' => '19:00',
        ]);
        $this->assertSame('19:00 น. · Viewpoint', $state['headline']);
    }

    public function test_confirmed_stops_say_next(): void
    {
        $this->checkIn('2026-09-05 16:00');
        $this->item('First', '17:00', reached: true);
        $this->item('Viewpoint', '19:00');

        $this->assertCard('itinerary', [
            'caption' => 'ถัดไป', 'note' => 'ผ่านมาแล้ว 1 จาก 2 จุด', 'step_total' => 2, 'step_index' => 1,
        ]);
    }

    public function test_a_long_plan_uses_the_plain_bar(): void
    {
        $this->checkIn('2026-09-05 16:00');
        foreach (range(1, 11) as $n) {
            $this->item("Stop {$n}", '19:'.str_pad((string) $n, 2, '0', STR_PAD_LEFT));
        }

        $this->assertCard('itinerary', ['step_total' => null, 'step_index' => null, 'caption' => 'ถัดไปตามแผน']);
    }

    public function test_the_trip_day_counts_days(): void
    {
        $this->checkIn('2026-09-05 20:00');
        $this->travelToThai('2026-09-06 12:00');

        $state = $this->assertCard('trip_day', [
            'caption' => null, 'title' => null, 'step_labels' => null,
            'step_total' => 3, 'step_index' => 1, 'pass_label' => null,
        ]);
        $this->assertSame('ทริปวันที่ 2 จาก 3', $state['headline']);
    }

    public function test_the_way_back_shows_the_arrival_time(): void
    {
        $this->onTheWayBack(13.8020 + 0.5);

        $state = $this->assertCard('returning', [
            'caption' => 'ขากลับ · ถึงราว', 'place' => 'Mo Chit', 'note' => 'เวลาถึงขยับได้ตามสภาพจราจร',
            'step_labels' => ['ขึ้นรถ', 'ระหว่างทริป', 'ขากลับ', 'ถึงจุดส่ง'], 'step_index' => 2, 'step_total' => 4,
            'pass_label' => null,
        ]);
        $this->assertMatchesRegularExpression('/^\d\d:\d[05] น\.$/u', $state['title']);
        $this->assertSame('ขากลับ · ถึงราว '.$state['title'], $state['headline']);
        $this->assertSame(substr($state['title'], 0, 5), $state['short_text']);
    }

    public function test_close_to_the_drop_off(): void
    {
        $this->onTheWayBack(13.8020 + 0.03);

        $state = $this->assertCard('dropoff_soon', [
            'caption' => 'ถึงจุดส่งใน', 'step_index' => 2, 'place' => 'Mo Chit', 'note' => 'เก็บของให้พร้อม 🎒',
        ]);
        $this->assertSame($state['eta_minutes'].' นาที', $state['title']);
    }

    public function test_dropped_off(): void
    {
        $this->onTheWayBack(13.8020);

        $state = $this->assertCard('dropoff', ['caption' => null, 'title' => null, 'step_index' => 3, 'step_total' => 4]);
        $this->assertSame('ถึงจุดส่งแล้ว', $state['headline']);
    }

    public function test_a_missed_van_keeps_the_old_words_only(): void
    {
        $this->ownerSeat->forceFill(['missed_pickup_at' => now()])->save();

        $state = $this->state();

        $this->assertSame('รถออกจากจุดรับแล้ว', $state['headline']);
        $this->assertSame(
            [...TripActivityCard::EMPTY, 'seat_label' => 'ที่นั่ง A1', 'minute_unit' => 'นาที'],
            array_intersect_key($state, TripActivityCard::EMPTY),
        );
    }

    public function test_holiday_warning_replaces_the_vehicle_note(): void
    {
        $this->vehicle();
        foreach (['2026-09-04', '2026-09-07'] as $date) {
            PublicHoliday::create(['date' => $date, 'name' => 'ทดสอบ', 'source' => 'manual', 'is_active' => true]);
        }

        $note = $this->state()['note'];

        $this->assertStringContainsString('หยุดยาว', $note);
        $this->assertStringNotContainsString('VIP Van', $note);
    }

    public function test_announcement_does_not_repeat_its_text(): void
    {
        $this->vehicle(['license_plate' => 'ฮก 8899']);
        $this->announce('Van delayed', 'Please wait at the meeting point');

        $state = $this->assertCard('announcement', [
            'caption' => 'ประกาศจากทีมงาน', 'title' => null, 'note' => null, 'place' => null,
            'step_total' => null, 'countdown_to' => null, 'pass_label' => null, 'short_text' => null,
        ]);
        $this->assertSame('📢 Van delayed', $state['headline']);
    }

    public function test_flight_counts_down_to_the_meeting_time(): void
    {
        $this->flight();

        $this->assertCard('preparing', [
            'caption' => 'เจอทีมงาน', 'title' => '20:00 น.', 'countdown_to' => '2026-09-05T13:00:00+00:00',
            'step_labels' => ['เตรียมตัว', 'เจอทีมงาน', 'ขึ้นเครื่อง', 'ออกเดินทาง'], 'step_index' => 0,
            'place' => 'Gate 4', 'note' => 'เครื่องออก 23:00 น.', 'pass_label' => 'QR เช็คอิน', 'short_text' => '20:00',
        ]);
    }

    public function test_flight_meetup_boarding_and_after_check_in(): void
    {
        $this->flight();

        $this->travelToThai('2026-09-05 19:40');
        $this->assertCard('meetup', ['caption' => 'เจอทีมงาน', 'title' => '20:00 น.', 'step_index' => 1, 'pass_label' => 'QR เช็คอิน']);

        $this->travelToThai('2026-09-05 22:10');
        $this->assertCard('boarding', [
            'caption' => 'เครื่องออก', 'title' => '23:00 น.', 'step_index' => 2, 'pass_label' => 'QR เช็คอิน',
            'place' => null, 'note' => 'ไปที่ประตูขึ้นเครื่องได้เลย', 'countdown_to' => '2026-09-05T16:00:00+00:00',
        ]);

        // เช็คอินกับทีมงานแล้วแต่เครื่องยังไม่ออก — ขั้นที่กำลังรอคือขึ้นเครื่อง
        $this->checkIn('2026-09-05 22:08');
        $this->assertCard('onboard', ['caption' => null, 'title' => null, 'step_index' => 2, 'pass_label' => null]);
    }

    public function test_check_in_without_a_flight_time_is_not_take_off(): void
    {
        $this->flight();
        $this->schedule->update(['departs_at' => null]);

        $this->travelToThai('2026-09-05 19:45');
        $this->checkIn('2026-09-05 19:44');
        $this->assertCard('onboard', ['step_index' => 2]);
    }

    public function test_every_stage_carries_all_the_card_keys(): void
    {
        $this->assertSame([], array_diff_key(TripActivityCard::EMPTY, $this->state()));
        $this->flight();
        $this->assertSame([], array_diff_key(TripActivityCard::EMPTY, $this->state()));
    }

    public function test_seats_survive_the_columns_the_round_sync_loads(): void
    {
        // syncSchedule โหลดผู้โดยสารแค่บางคอลัมน์ — ไม่มีชื่อ = จับคู่ที่นั่งไม่ได้เงียบ ๆ
        $state = app(TripActivityService::class)->stateFor($this->freshBooking(), $this->friend->id);

        $this->assertSame('ที่นั่ง A2', $state['seat_label']);
    }

    public function test_english_viewer_gets_no_thai(): void
    {
        $this->owner->forceFill(['locale' => 'en'])->save();

        $seen = $this->walkEveryStage();

        $this->assertSame('Van picks you up', $seen['preparing']['caption']);
        $this->assertSame('20:00', $seen['preparing']['title']);
        $this->assertSame('min', $seen['approaching']['minute_unit']);
        $this->assertSame('Seat A1', $seen['preparing']['seat_label']);
    }

    public function test_chinese_viewer_gets_no_thai(): void
    {
        $this->owner->forceFill(['locale' => 'zh'])->save();

        $seen = $this->walkEveryStage();

        $this->assertSame('座位 A1', $seen['preparing']['seat_label']);
        $this->assertSame('分钟', $seen['approaching']['minute_unit']);
    }

    public function test_two_viewers_of_one_booking_keep_their_own_language(): void
    {
        $this->owner->forceFill(['locale' => 'en'])->save();
        $service = app(TripActivityService::class);
        $booking = $this->freshBooking();

        $owner = $service->stateFor($booking, $this->owner->id);
        $friend = $service->stateFor($booking, $this->friend->id);

        $this->assertSame('20:00', $owner['title']);
        $this->assertSame('20:00 น.', $friend['title']);
        $this->assertSame('รถมารับเวลา 20:00 น.', $friend['headline']);
        $this->assertSame('th', app()->getLocale());
    }

    public function test_no_user_id_stays_thai(): void
    {
        app()->setLocale('en');

        $state = app(TripActivityService::class)->stateFor($this->freshBooking());

        $this->assertSame('รถมารับเวลา 20:00 น.', $state['headline']);
        $this->assertSame('en', app()->getLocale());
    }

    /** @return array<string, mixed> */
    private function state(?User $user = null): array
    {
        $state = app(TripActivityService::class)->stateFor($this->freshBooking(), ($user ?? $this->owner)->id);
        $this->assertNotNull($state);

        return $state;
    }

    /** @return array<string, mixed> */
    private function assertCard(string $stage, array $expected): array
    {
        $state = $this->state();

        $this->assertSame($stage, $state['stage']);
        foreach ($expected as $key => $value) {
            $this->assertSame($value, $state[$key], "{$stage}.{$key}");
        }

        return $state;
    }

    /**
     * เดินทุกช่วงของทริปแล้วเช็กว่าไม่มีอักษรไทยหลุดมาในช่องไหนเลย
     *
     * @return array<string, array<string, mixed>>
     */
    private function walkEveryStage(): array
    {
        $seen = [];
        $look = function (string $stage) use (&$seen) {
            $state = $this->state();
            $this->assertSame($stage, $state['stage']);
            array_walk_recursive($state, fn ($value, $key) => $this->assertDoesNotMatchRegularExpression(
                '/[\x{0E00}-\x{0E7F}]/u', (string) $value, "{$stage}.{$key}",
            ));
            $seen[$stage] = $state;
        };

        $van = ['lat' => null, 'speed' => 40];
        Redis::shouldReceive('get')->andReturnUsing(function () use (&$van) {
            return $van['lat'] === null ? null : json_encode([
                'latitude' => $van['lat'], 'longitude' => 100.5530, 'speed' => $van['speed'],
                'recorded_at' => now()->toIso8601String(),
            ]);
        });

        $this->vehicle(['license_plate' => 'AB 1234', 'color' => 'ขาว', 'model' => 'Commuter']);

        $this->travelToThai('2026-09-05 05:00');
        $look('countdown');
        $this->travelToThai('2026-09-05 18:00');
        $look('preparing');
        foreach (['enroute' => 0.3, 'approaching' => 0.06, 'arriving' => 0.02, 'arrived' => 0.0] as $stage => $offset) {
            $van['lat'] = 13.8020 + $offset;
            $look($stage);
        }
        $van['lat'] = null;

        $this->ownerSeat->forceFill(['missed_pickup_at' => now()])->save();
        $look('preparing');
        $seen['missed'] = $seen['preparing'];
        $this->ownerSeat->forceFill(['missed_pickup_at' => null])->save();
        $look('preparing');

        $this->checkIn('2026-09-05 17:55');
        $look('onboard');
        $this->checkIn('2026-09-05 16:00');
        $look('trip_day');
        $this->travelToThai('2026-09-06 12:00');
        $look('trip_day');
        $this->travelToThai('2026-09-07 12:00');
        $look('trip_day');

        $this->travelToThai('2026-09-05 18:00');
        $item = $this->item('Viewpoint', '19:00');
        $look('itinerary');
        $item->update(['item_date' => '2026-09-06']);
        $look('itinerary');
        $item->update(['reached_at' => now()]);
        $look('itinerary');
        $item->delete();

        $this->announce('Van delayed', '');
        $look('announcement');
        ScheduleAnnouncement::query()->delete();

        $this->travelToThai('2026-09-07 15:00');
        $key = "trip_return_leg:{$this->booking->id}:point:{$this->point->id}:2026-09-07";
        foreach (['returning' => 0.5, 'dropoff_soon' => 0.03, 'dropoff' => 0.0] as $stage => $offset) {
            Cache::put($key, ['start_km' => 100.0, 'closest_km' => 100.0, 'dropped_at' => null], 3600);
            $van['lat'] = 13.8020 + $offset;
            $look($stage);
        }

        return $seen;
    }

    private function onTheWayBack(float $lat): void
    {
        Http::fake(['*' => Http::response([], 500)]);
        $this->vehicle();
        $this->checkIn('2026-09-05 20:00');
        $this->travelToThai('2026-09-07 15:00');
        Cache::put(
            "trip_return_leg:{$this->booking->id}:point:{$this->point->id}:2026-09-07",
            ['start_km' => 100.0, 'closest_km' => 100.0, 'dropped_at' => null],
            3600,
        );
        $this->vanAt($lat, 100.5530);
    }

    private function flight(): void
    {
        $this->schedule->update([
            'transport_type' => 'flight', 'departs_at' => '2026-09-05 23:00:00',
            'meeting_time' => '20:00', 'meeting_point' => 'Gate 4',
        ]);
    }

    private function item(string $title, string $time, bool $reached = false): ScheduleItineraryItem
    {
        return ScheduleItineraryItem::create([
            'schedule_id' => $this->schedule->id, 'item_date' => '2026-09-05', 'time' => $time, 'title' => $title,
            'sort_order' => ScheduleItineraryItem::count(), 'reached_at' => $reached ? now() : null,
        ]);
    }

    private function announce(string $title, string $body): void
    {
        ScheduleAnnouncement::create([
            'schedule_id' => $this->schedule->id, 'category' => 'general', 'title' => $title, 'body' => $body,
        ]);
    }
}
