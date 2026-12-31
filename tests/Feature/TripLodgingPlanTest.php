<?php

namespace Tests\Feature;

use App\Mail\TripBriefMail;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\ChatAutoAnswerService;
use App\Services\TripBriefService;
use App\Services\TripFactsService;
use App\Support\TripLodgingPlan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ที่พักรายคืน — "คืนแรกนอนที่ไหน คืนที่สองนอนที่ไหน"
 *
 * กฎหมายธุรกิจนำเที่ยวให้บอกลักษณะและประเภทของที่พัก ทริปถือค่าเริ่มต้น รอบแก้ทับได้
 * คืนที่ยังไม่รู้ชื่อต้องบอกตรง ๆ ไม่ใช่เงียบ
 */
class TripLodgingPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-09-10 03:00:00', 'UTC'));
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        Category::create(['name' => 'เดินป่า', 'slug' => 'trekking']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function plan(): array
    {
        return [
            'nights' => [
                ['kind' => 'hotel', 'name' => 'โรงแรมริมโขง', 'standard' => '3 ดาว', 'area' => 'เวียงจันทน์', 'similar' => true],
                ['kind' => 'camp', 'standard' => 'เต็นท์ 2 คน/หลัง', 'area' => 'ลานกางเต็นท์ยอดภู'],
            ],
            'note' => 'พักห้องละ 2 ท่าน',
        ];
    }

    private function trip(array $overrides = []): Trip
    {
        return Trip::create(array_merge([
            'title' => 'ภูชี้ฟ้า',
            'slug' => 'lodging-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เชียงราย',
            'region' => 'north',
            'difficulty' => 'easy',
            'duration_days' => 3,
            'max_participants' => 12,
            'price_per_person' => 3200,
            'status' => 'active',
        ], $overrides));
    }

    private function schedule(Trip $trip, array $overrides = []): TripSchedule
    {
        return TripSchedule::create(array_merge([
            'trip_id' => $trip->id,
            'departure_date' => '2026-09-12',
            'return_date' => '2026-09-14',
            'total_seats' => 12,
            'booked_seats' => 2,
            'transport_type' => 'van',
            'status' => 'open',
        ], $overrides));
    }

    private function booking(TripSchedule $schedule, ?User $owner = null): Booking
    {
        return Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => ($owner ?? User::factory()->create())->id,
            'schedule_id' => $schedule->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'confirmed',
            'total_amount' => 3200,
            'paid_amount' => 3200,
        ]);
    }

    public function test_names_each_night_with_its_type_and_date(): void
    {
        $lodging = TripLodgingPlan::present($this->plan(), Carbon::parse('2026-09-12'));

        $this->assertSame(2, $lodging['nights_count']);
        $this->assertSame('พัก 2 คืน', $lodging['label']);
        $this->assertSame('คืนที่ 1', $lodging['stays'][0]['label']);
        $this->assertSame('โรงแรมริมโขง หรือเทียบเท่า', $lodging['stays'][0]['title']);
        $this->assertSame('โรงแรม · 3 ดาว · เวียงจันทน์', $lodging['stays'][0]['detail']);
        $this->assertSame('2026-09-12', $lodging['stays'][0]['date']);
        // กางเต็นท์ไม่ต้องมีชื่อก็ครบ — ไม่ใช่ "รอแจ้ง"
        $this->assertSame('กางเต็นท์', $lodging['stays'][1]['title']);
        $this->assertFalse($lodging['stays'][1]['pending']);
        $this->assertSame('2026-09-13', $lodging['stays'][1]['date']);
        $this->assertFalse($lodging['has_pending']);
    }

    public function test_consecutive_nights_at_one_place_become_one_card(): void
    {
        $hotel = ['kind' => 'hotel', 'name' => 'โรงแรมริมโขง'];
        $lodging = TripLodgingPlan::present(['nights' => [$hotel, $hotel, ['kind' => 'boat'], $hotel]]);

        $this->assertSame(4, $lodging['nights_count']);
        $this->assertCount(3, $lodging['stays']);
        $this->assertSame('คืนที่ 1–2', $lodging['stays'][0]['label']);
        $this->assertSame(2, $lodging['stays'][0]['nights']);
        $this->assertSame('คืนที่ 4', $lodging['stays'][2]['label']);
    }

    public function test_a_night_without_a_name_says_so_and_keeps_its_number(): void
    {
        $lodging = TripLodgingPlan::present(['nights' => [
            ['kind' => 'hotel', 'name' => 'โรงแรมริมโขง'],
            [],
            ['kind' => 'resort'],
        ]]);

        $this->assertSame('คืนที่ 2', $lodging['stays'][1]['label']);
        $this->assertTrue($lodging['stays'][1]['pending']);
        $this->assertSame('ทีมงานจะแจ้งชื่อที่พักก่อนเดินทาง', $lodging['stays'][1]['pending_label']);
        $this->assertSame('รีสอร์ต', $lodging['stays'][2]['title']);
        $this->assertTrue($lodging['has_pending']);
        $this->assertSame('พัก 3 คืน · โรงแรมริมโขง', $lodging['summary']);
    }

    public function test_an_empty_plan_is_not_stored(): void
    {
        $this->assertNull(TripLodgingPlan::normalize(null));
        $this->assertNull(TripLodgingPlan::normalize(['nights' => [[], ['note' => 'x']], 'note' => 'y']));
    }

    public function test_only_web_links_survive(): void
    {
        $plan = TripLodgingPlan::normalize(['nights' => [
            ['kind' => 'castle', 'name' => 'x', 'map_url' => 'javascript:alert(1)'],
        ]]);

        $this->assertSame('', $plan['nights'][0]['map_url']);
        $this->assertSame('', $plan['nights'][0]['kind']);
    }

    public function test_wording_follows_the_language(): void
    {
        app()->setLocale('en');
        $en = TripLodgingPlan::present($this->plan());
        $this->assertSame('2 nights', $en['label']);
        $this->assertSame('Night 1', $en['stays'][0]['label']);
        $this->assertSame('Tent camping', $en['stays'][1]['title']);

        app()->setLocale('zh');
        $this->assertSame('第 1 晚', TripLodgingPlan::present($this->plan())['stays'][0]['label']);
    }

    public function test_admin_saves_the_trip_plan_and_a_round_overrides_it(): void
    {
        $trip = $this->trip();
        $schedule = $this->schedule($trip);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/trips/{$trip->id}", ['lodging_plan' => $this->plan()] + $trip->only([
                'title', 'type', 'location', 'region', 'difficulty', 'duration_days', 'max_participants', 'price_per_person',
            ]))
            ->assertOk()
            ->assertJsonPath('data.lodging_plan.nights.0.name', 'โรงแรมริมโขง')
            ->assertJsonPath('data.lodging.label', 'พัก 2 คืน');

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/schedules/{$schedule->id}", [
                'lodging_plan' => ['nights' => [['kind' => 'resort', 'name' => 'รีสอร์ตบนดอย']]],
            ])
            ->assertOk()
            ->assertJsonPath('data.lodging.stays.0.title', 'รีสอร์ตบนดอย');

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/schedules/{$schedule->id}", ['lodging_plan' => null])
            ->assertOk()
            ->assertJsonPath('data.lodging_plan', null)
            ->assertJsonPath('data.lodging.stays.0.title', 'โรงแรมริมโขง หรือเทียบเท่า');
    }

    public function test_an_unknown_type_is_rejected(): void
    {
        $schedule = $this->schedule($this->trip());

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/schedules/{$schedule->id}", [
                'lodging_plan' => ['nights' => [['kind' => 'castle', 'name' => 'x']]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('lodging_plan.nights.0.kind');
    }

    public function test_customers_see_it_on_the_trip_the_round_and_their_booking(): void
    {
        $owner = User::factory()->create();
        $trip = $this->trip(['lodging_plan' => $this->plan()]);
        $schedule = $this->schedule($trip);
        $booking = $this->booking($schedule, $owner);

        $this->getJson("/api/v1/trips/{$trip->slug}")
            ->assertOk()
            ->assertJsonPath('data.lodging.stays.0.date', null)
            ->assertJsonPath('data.schedules.0.lodging.stays.0.date', '2026-09-12');

        $this->actingAs($owner, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}")
            ->assertOk()
            ->assertJsonPath('data.schedule.lodging.stays.1.date', '2026-09-13');
    }

    public function test_the_trip_brief_page_and_email_show_it_only_when_set(): void
    {
        $booking = $this->booking($this->schedule($this->trip(['lodging_plan' => $this->plan()])));

        $this->get('/t/'.$booking->ensureBriefToken())
            ->assertOk()
            ->assertSee('ที่พักระหว่างทริป')
            ->assertSee('โรงแรมริมโขง หรือเทียบเท่า');
        $this->assertStringContainsString('โรงแรมริมโขง', (new TripBriefMail($booking->fresh()))->render());

        $plain = $this->booking($this->schedule($this->trip()));
        $this->assertNull(app(TripBriefService::class)->payload($plain)['trip']['lodging']);
        $this->get('/t/'.$plain->ensureBriefToken())->assertOk()->assertDontSee('ที่พักระหว่างทริป');
    }

    public function test_the_chat_bot_knows_the_answer_only_when_it_is_set(): void
    {
        $schedule = $this->schedule($this->trip(['lodging_plan' => $this->plan()]));
        $facts = app(TripFactsService::class);

        $this->assertStringContainsString('คืนที่ 1', $facts->lodgingSummaryText($schedule));
        $this->assertStringContainsString('พักห้องละ 2 ท่าน', $facts->lodgingSummaryText($schedule));
        $this->assertNull($facts->lodgingSummaryText($this->schedule($this->trip())));

        $bot = app(ChatAutoAnswerService::class);
        $this->assertSame('lodging', $bot->topicFor('คืนแรกพักที่ไหนคะ'));
        $this->assertNotSame('lodging', $bot->topicFor('แวะพักรถที่ไหนบ้างคะ'));
    }
}
