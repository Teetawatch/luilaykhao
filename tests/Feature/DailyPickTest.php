<?php

namespace Tests\Feature;

use App\Jobs\SyncPublicHolidaysJob;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\BroadcastDispatch;
use App\Models\DailyPickSend;
use App\Models\FcmToken;
use App\Models\PublicHoliday;
use App\Models\Setting;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\WishlistItem;
use App\Services\DailyPickService;
use App\Support\SiteSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ข่าวประจำวัน — push การตลาดที่ระบบเลือกให้แต่ละคน 12:00 / 19:30
 */
class DailyPickTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // จันทร์ 2 พ.ย. 2569 เที่ยงตรง
        $this->travelTo(Carbon::parse('2026-11-02 12:00', 'Asia/Bangkok'));
        Cache::flush();
        Bus::fake([SyncPublicHolidaysJob::class]);
    }

    private function trip(string $title, array $extra = []): Trip
    {
        return Trip::create(array_merge([
            'title' => $title,
            'slug' => 'trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เชียงใหม่',
            'difficulty' => 'medium',
            'duration_days' => 2,
            'max_participants' => 12,
            'price_per_person' => 1990,
            'status' => 'active',
        ], $extra));
    }

    /** รอบที่มีคนจองจริง $taken ที่ (ที่นั่งนับใหม่จากผู้โดยสารจริง) */
    private function round(Trip $trip, int $daysAhead, int $total = 10, int $taken = 0): TripSchedule
    {
        $date = now('Asia/Bangkok')->addDays($daysAhead);
        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => $date->toDateString(),
            'return_date' => $date->copy()->addDay()->toDateString(),
            'total_seats' => $total,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
        if ($taken > 0) {
            $this->book(User::factory()->create(), $schedule, $taken);
        }

        return $schedule;
    }

    private function book(User $user, TripSchedule $schedule, int $people = 1): Booking
    {
        $booking = Booking::create([
            'booking_ref' => 'LLK-'.strtoupper(uniqid()),
            'user_id' => $user->id,
            'schedule_id' => $schedule->id,
            'status' => 'confirmed',
            'total_amount' => 1990 * $people,
        ]);
        foreach (range(1, $people) as $i) {
            BookingPassenger::create([
                'booking_id' => $booking->id,
                'name' => "ผู้โดยสาร {$i}",
                'phone' => '0800000000',
            ]);
        }

        return $booking;
    }

    /** ลูกค้าที่เปิดรับข่าวโปรโมชันและมีเครื่องรับ push — สร้างหลังทริป จะได้ไม่โดนประกาศทริปใหม่ */
    private function customer(bool $marketing = true): User
    {
        $user = User::factory()->create(['marketing_push_enabled' => $marketing]);
        FcmToken::create([
            'user_id' => $user->id,
            'token' => 'tok-'.uniqid(),
            'platform' => 'android',
            'is_active' => true,
        ]);

        return $user;
    }

    private function picksOf(User $user)
    {
        return SmartNotification::where('user_id', $user->id)->where('type', DailyPickService::TYPE)->get();
    }

    private function runSlot(string $slot = 'midday'): array
    {
        return app(DailyPickService::class)->run($slot);
    }

    public function test_an_almost_full_round_goes_out_once_and_a_second_run_does_nothing(): void
    {
        $hot = $this->trip('ภูกระดึง');
        $this->round($hot, 10, total: 10, taken: 8); // เหลือ 2
        $this->round($this->trip('ดอยหลวง', ['is_featured' => true]), 20);
        $user = $this->customer();

        $result = $this->runSlot();

        $this->assertSame('sent', $result['status']);
        $picks = $this->picksOf($user);
        $this->assertCount(1, $picks);
        $this->assertSame('low_seats', $picks[0]->data['kind']);
        $this->assertSame($hot->slug, $picks[0]->data['trip_slug']);
        $this->assertStringContainsString('ภูกระดึง', $picks[0]->body);
        $this->assertStringContainsString('เหลือเพียง 2 ที่นั่ง', $picks[0]->body);
        $this->assertDatabaseHas('daily_pick_sends', ['user_id' => $user->id, 'slot' => 'midday', 'trip_id' => $hot->id]);
        $this->assertSame(1, BroadcastDispatch::where('event_type', DailyPickService::TYPE)->value('recipients_count'));

        $this->assertSame('already_ran', $this->runSlot()['status']);
        $this->assertCount(1, $this->picksOf($user));
    }

    public function test_a_booked_trip_is_never_pushed_and_the_wishlist_wins_over_a_featured_trip(): void
    {
        $hot = $this->trip('ภูกระดึง');
        $hotRound = $this->round($hot, 10, total: 10, taken: 8);
        $loved = $this->trip('ม่อนแจ่ม');
        $this->round($loved, 30);
        $this->round($this->trip('ดอยหลวง', ['is_featured' => true]), 20);

        $booked = $this->customer();
        $this->book($booked, $hotRound);
        WishlistItem::create(['user_id' => $booked->id, 'trip_id' => $loved->id]);
        $other = $this->customer();

        $this->runSlot();

        $mine = $this->picksOf($booked)->first();
        $this->assertSame('wishlist', $mine->data['kind']);
        $this->assertSame($loved->id, $mine->data['trip_id']);
        $this->assertSame('ทริปที่คุณถูกใจ ❤️', $mine->title);

        $this->assertSame('low_seats', $this->picksOf($other)->first()->data['kind']);
    }

    public function test_the_evening_slot_only_sends_real_news_not_a_generic_recommendation(): void
    {
        $this->round($this->trip('ดอยหลวง', ['is_featured' => true]), 20);
        $this->round($this->trip('ดอยม่อนจอง', ['is_featured' => true]), 25);
        $user = $this->customer();

        $this->runSlot('midday');
        $this->assertSame('featured', $this->picksOf($user)->first()->data['kind']);

        $this->travelTo(Carbon::parse('2026-11-02 19:30', 'Asia/Bangkok'));
        $this->runSlot('evening');

        $this->assertCount(1, $this->picksOf($user));
    }

    public function test_daily_cap_and_minimum_gap_between_marketing_pushes(): void
    {
        $this->round($this->trip('ภูกระดึง'), 10, total: 10, taken: 8);
        $full = $this->customer();
        $recent = $this->customer();
        $morning = $this->customer();

        $note = fn (User $u, string $at) => SmartNotification::create([
            'user_id' => $u->id, 'type' => 'new_trip', 'title' => 't', 'body' => 'b', 'data' => [],
        ])->forceFill(['created_at' => Carbon::parse($at, 'Asia/Bangkok')->utc()])->save();

        $note($full, '2026-11-02 08:30');
        $note($full, '2026-11-02 09:00');   // ครบ 2 แล้ว
        $note($recent, '2026-11-02 11:00'); // เพิ่งได้เมื่อชั่วโมงก่อน
        $note($morning, '2026-11-02 08:00');

        $this->runSlot();

        $this->assertCount(0, $this->picksOf($full));
        $this->assertCount(0, $this->picksOf($recent));
        $this->assertCount(1, $this->picksOf($morning));
    }

    public function test_a_review_reminder_just_before_noon_holds_the_midday_pick_but_not_the_evening_one(): void
    {
        $this->round($this->trip('ภูกระดึง'), 10, total: 10, taken: 8);
        $reminded = $this->customer();
        $other = $this->customer();
        SmartNotification::create([
            'user_id' => $reminded->id, 'type' => 'review_invite', 'title' => 't', 'body' => 'b', 'data' => [],
        ])->forceFill(['created_at' => Carbon::parse('2026-11-02 11:55', 'Asia/Bangkok')->utc()])->save();

        $this->runSlot();
        $this->assertCount(0, $this->picksOf($reminded));
        $this->assertCount(1, $this->picksOf($other));

        $this->travelTo(Carbon::parse('2026-11-02 19:30', 'Asia/Bangkok'));
        $this->runSlot('evening');
        $this->assertCount(1, $this->picksOf($reminded));
    }

    public function test_the_same_trip_is_not_pushed_again_within_a_week(): void
    {
        $hot = $this->trip('ภูกระดึง');
        $this->round($hot, 10, total: 10, taken: 8);
        $featured = $this->trip('ดอยหลวง', ['is_featured' => true]);
        $this->round($featured, 20);
        $user = $this->customer();

        $this->runSlot();
        $this->assertSame($hot->id, $this->picksOf($user)->first()->data['trip_id']);

        $this->travelTo(Carbon::parse('2026-11-03 12:00', 'Asia/Bangkok'));
        $this->runSlot();

        $picks = $this->picksOf($user)->sortBy('id')->values();
        $this->assertCount(2, $picks);
        $this->assertSame($featured->id, $picks[1]->data['trip_id']);
    }

    public function test_opted_out_customers_get_nothing_and_the_switch_turns_it_all_off(): void
    {
        $this->round($this->trip('ภูกระดึง'), 10, total: 10, taken: 8);
        $optedOut = $this->customer(marketing: false);

        $this->runSlot();
        $this->assertCount(0, $this->picksOf($optedOut));

        Setting::put(SiteSettings::KEY, ['daily_picks_enabled' => false]);
        $this->customer();
        $this->travelTo(Carbon::parse('2026-11-03 12:00', 'Asia/Bangkok'));

        $this->assertSame('disabled', $this->runSlot()['status']);
        $this->assertSame(0, DailyPickSend::whereDate('sent_on', '2026-11-03')->count());
    }

    public function test_an_upcoming_long_weekend_opens_the_long_weekend_screen(): void
    {
        $this->travelTo(Carbon::parse('2026-11-20 12:00', 'Asia/Bangkok'));
        foreach (['2026-12-05' => 'วันพ่อแห่งชาติ', '2026-12-07' => 'ชดเชยวันพ่อแห่งชาติ'] as $date => $name) {
            PublicHoliday::create([
                'date' => $date, 'name' => $name, 'name_en' => $name,
                'source' => PublicHoliday::SOURCE_MANUAL, 'is_active' => true,
            ]);
        }
        $trip = $this->trip('ภูชี้ฟ้า');
        TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => '2026-12-05',
            'return_date' => '2026-12-06',
            'total_seats' => 10,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
        $user = $this->customer();

        $this->runSlot();

        $pick = $this->picksOf($user)->first();
        $this->assertSame('long_weekend', $pick->data['kind']);
        $this->assertSame('long_weekends', $pick->data['route']);
        $this->assertSame('2026-12-05', $pick->data['focus_key']);
        $this->assertStringContainsString('หยุดยาว 3 วัน', $pick->title);
    }

    public function test_valentines_day_pushes_trips_departing_around_it(): void
    {
        $this->travelTo(Carbon::parse('2027-02-04 12:00', 'Asia/Bangkok'));
        $trip = $this->trip('เกาะหลีเป๊ะ');
        TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => '2027-02-13',
            'return_date' => '2027-02-15',
            'total_seats' => 10,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
        $user = $this->customer();

        $this->runSlot();

        $pick = $this->picksOf($user)->first();
        $this->assertSame('special_day', $pick->data['kind']);
        $this->assertStringContainsString('วาเลนไทน์', $pick->title);
        $this->assertSame($trip->slug, $pick->data['trip_slug']);
    }

    public function test_admin_can_preview_what_would_go_out(): void
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'operator', 'guard_name' => 'web']);
        $this->round($this->trip('ภูกระดึง'), 10, total: 10, taken: 8);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/settings/daily-picks')
            ->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.daily_cap', 2)
            ->assertJsonPath('data.slots.midday', '12:00')
            ->assertJsonPath('data.slots.evening', '19:30')
            ->assertJsonPath('data.candidates.0.kind', 'low_seats')
            ->assertJsonPath('data.candidates.0.kind_label', 'ใกล้เต็ม');
    }

    public function test_a_round_a_few_people_short_of_departing_is_pushed_first(): void
    {
        $short = $this->trip('ภูชี้ดาว');
        $this->round($short, 12, total: 10, taken: 6); // ขาดอีก 2 คนก็ครบ 8
        $this->round($this->trip('ดอยหลวง', ['is_featured' => true]), 20);
        $user = $this->customer();

        $this->runSlot();

        $pick = $this->picksOf($user)->first();
        $this->assertSame('needs_people', $pick->data['kind']);
        $this->assertSame($short->slug, $pick->data['trip_slug']);
        $this->assertSame('🚐 ขาดอีก 2 คน รอบนี้ออกเดินทางแน่นอน', $pick->title);
        $this->assertStringContainsString('มีคนจองแล้ว 6 คน', $pick->body);
        $this->assertArrayNotHasKey('_type', $pick->data);
    }

    public function test_a_trip_like_ones_the_customer_went_on_before_comes_first(): void
    {
        $this->round($this->trip('เดินป่าดอยหลวง', ['is_featured' => true, 'type' => 'trekking', 'location' => 'เชียงใหม่']), 20);
        $dive = $this->trip('ดำน้ำเกาะเต่า', ['is_featured' => true, 'type' => 'diving', 'location' => 'สุราษฎร์ธานี']);
        $this->round($dive, 20);

        $past = $this->trip('ดำน้ำสิมิลัน', ['type' => 'diving', 'location' => 'พังงา']);
        $pastRound = TripSchedule::create([
            'trip_id' => $past->id,
            'departure_date' => '2026-03-01',
            'return_date' => '2026-03-02',
            'total_seats' => 10,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'completed',
        ]);
        $user = $this->customer();
        $this->book($user, $pastRound)->update(['status' => 'completed']);

        $this->runSlot();

        $this->assertSame($dive->id, $this->picksOf($user)->first()->data['trip_id']);
    }

    public function test_admin_sees_bookings_that_followed_a_push(): void
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'operator', 'guard_name' => 'web']);
        $short = $this->trip('ภูชี้ดาว');
        $round = $this->round($short, 12, total: 10, taken: 6);
        $user = $this->customer();
        $this->runSlot();

        $this->travelTo(Carbon::parse('2026-11-02 20:00', 'Asia/Bangkok'));
        $this->book($user, $round, 2);

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/settings/daily-picks')
            ->assertOk()
            ->assertJsonPath('data.recent.0.bookings', 1)
            ->assertJsonPath('data.bookings_total', 1);
    }

    public function test_new_year_greeting_goes_out_at_noon_and_the_evening_still_sells(): void
    {
        $this->travelTo(Carbon::parse('2027-01-01 12:00', 'Asia/Bangkok'));
        $short = $this->trip('ภูชี้ดาว');
        $this->round($short, 12, total: 10, taken: 6);
        $user = $this->customer();

        $this->runSlot('midday');
        $this->assertSame('🎉 สวัสดีปีใหม่', $this->picksOf($user)->first()->title);

        $this->travelTo(Carbon::parse('2027-01-01 19:30', 'Asia/Bangkok'));
        $this->runSlot('evening');

        $kinds = $this->picksOf($user)->pluck('data.kind')->all();
        $this->assertSame(['greeting', 'needs_people'], $kinds);
    }
}
