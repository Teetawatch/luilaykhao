<?php

namespace Tests\Feature;

use App\Jobs\PostChatAutoAnswerJob;
use App\Mail\TripBriefMail;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Category;
use App\Models\ChatMessage;
use App\Models\ScheduleStaffAssignment;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\ChatAutoAnswerService;
use App\Services\TripBriefService;
use App\Services\TripFactsService;
use App\Support\TripWaterPlan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * น้ำดื่มที่แจก — "ให้น้ำกี่ขวด ขวดละเท่าไหร่ แจกตอนไหน"
 *
 * ลูกค้าเคยเข้าใจว่าน้ำมีให้ไม่จำกัด ทุกหน้าจอจึงต้องบอกตัวเลขพร้อมประโยค
 * "ไม่ได้มีให้ไม่จำกัด" เสมอ ทริปถือค่าเริ่มต้น รอบแก้ทับได้
 */
class TripWaterPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-09-10 03:00:00', 'UTC'));
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        Category::create(['name' => 'เดินป่า', 'slug' => 'trekking']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function plan(array $overrides = []): array
    {
        return array_merge([
            'handouts' => [
                ['when' => 'ตอนขึ้นรถ', 'bottles' => 1, 'ml' => 600],
                ['when' => 'ก่อนเริ่มเดิน', 'bottles' => 1, 'ml' => 600],
            ],
            'refill' => 'none',
            'bring_ml' => 1000,
            'note' => 'ขวดเปล่าเก็บลงถุงขยะบนรถ',
        ], $overrides);
    }

    private function trip(array $overrides = []): Trip
    {
        return Trip::create(array_merge([
            'title' => 'ดอยหลวงเชียงดาว',
            'slug' => 'water-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เชียงใหม่',
            'region' => 'north',
            'difficulty' => 'hard',
            'duration_days' => 2,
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
            'return_date' => '2026-09-13',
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

    // ── ตัวนับและคำ ───────────────────────────────────────────────────────

    public function test_says_how_many_bottles_per_person_and_that_it_is_not_unlimited(): void
    {
        $water = TripWaterPlan::present($this->plan());

        $this->assertSame(2, $water['total_bottles']);
        $this->assertSame(1200, $water['total_ml']);
        $this->assertSame('น้ำดื่ม 2 ขวด', $water['label']);
        $this->assertSame('แจกน้ำดื่มคนละ 2 ขวด · ขวดละ 600 ml', $water['summary']);
        $this->assertSame('แจกตามจำนวนนี้เท่านั้น ไม่ได้มีให้ไม่จำกัด', $water['limited_notice']);
        $this->assertSame('ตอนขึ้นรถ', $water['handouts'][0]['when']);
        $this->assertSame('1 ขวด × 600 ml', $water['handouts'][0]['amount_label']);
        $this->assertSame('ไม่มีจุดเติมน้ำระหว่างทาง', $water['refill_label']);
        $this->assertSame('แนะนำพกน้ำเพิ่มเองอย่างน้อย 1 ลิตร', $water['bring_label']);
    }

    public function test_mixed_bottle_sizes_show_the_total_in_litres(): void
    {
        $water = TripWaterPlan::present($this->plan(['handouts' => [
            ['when' => 'ตอนขึ้นรถ', 'bottles' => 1, 'ml' => 600],
            ['when' => 'ที่แคมป์', 'bottles' => 1, 'ml' => 1500],
        ]]));

        $this->assertSame('แจกน้ำดื่มคนละ 2 ขวด · รวม 2.1 ลิตร', $water['summary']);
        $this->assertSame('1 ขวด × 1.5 ลิตร', $water['handouts'][1]['amount_label']);
    }

    public function test_no_handouts_means_no_water_not_hidden(): void
    {
        $water = TripWaterPlan::present(['handouts' => []]);

        $this->assertFalse($water['has_water']);
        $this->assertSame('ไม่มีน้ำดื่มแจก', $water['label']);
        $this->assertSame('ทริปนี้ไม่ได้แจกน้ำดื่ม กรุณาเตรียมมาเอง', $water['limited_notice']);
    }

    public function test_unset_plan_is_null(): void
    {
        $this->assertNull(TripWaterPlan::present(null));
        $this->assertNull(TripWaterPlan::present(['note' => 'x']));
    }

    public function test_rows_without_numbers_are_dropped_and_sizes_clamped(): void
    {
        $plan = TripWaterPlan::normalize(['handouts' => [
            ['when' => 'ตอนขึ้นรถ', 'bottles' => 0, 'ml' => 600],
            ['when' => 'แจกน้ำ', 'bottles' => 2],
            ['when' => 'ที่แคมป์', 'bottles' => '3', 'ml' => '50000'],
        ], 'refill' => 'maybe']);

        $this->assertCount(1, $plan['handouts']);
        $this->assertSame(['when' => 'ที่แคมป์', 'bottles' => 3, 'ml' => TripWaterPlan::MAX_ML], $plan['handouts'][0]);
        $this->assertSame('', $plan['refill']);
    }

    public function test_english_wording(): void
    {
        app()->setLocale('en');

        $water = TripWaterPlan::present($this->plan());

        $this->assertSame('2 bottles of water per person · 600 ml each', $water['summary']);
        $this->assertSame('Only this amount is provided — water is not unlimited', $water['limited_notice']);
        $this->assertSame('1 bottle × 600 ml', $water['handouts'][0]['amount_label']);
    }

    // ── ทริปเป็นค่าเริ่มต้น รอบแก้ทับได้ ─────────────────────────────────────

    public function test_a_round_without_its_own_plan_uses_the_trip(): void
    {
        $schedule = $this->schedule($this->trip(['water_plan' => $this->plan()]));

        $this->assertSame('น้ำดื่ม 2 ขวด', $schedule->water()['label']);
        $this->assertFalse($schedule->hasOwnWaterPlan());
    }

    public function test_a_round_can_hand_out_more_than_the_trip(): void
    {
        $trip = $this->trip(['water_plan' => $this->plan()]);
        $hot = $this->schedule($trip, ['water_plan' => $this->plan(['handouts' => [
            ['when' => 'ตอนขึ้นรถ', 'bottles' => 2, 'ml' => 600],
            ['when' => 'ก่อนเริ่มเดิน', 'bottles' => 2, 'ml' => 600],
        ]])]);
        $normal = $this->schedule($trip, ['departure_date' => '2026-09-19', 'return_date' => '2026-09-20']);

        $this->assertSame(4, $hot->water()['total_bottles']);
        $this->assertSame(2, $normal->water()['total_bottles']);
    }

    public function test_a_round_can_say_no_water_while_the_trip_has_some(): void
    {
        $schedule = $this->schedule(
            $this->trip(['water_plan' => $this->plan()]),
            ['water_plan' => ['handouts' => []]],
        );

        $this->assertFalse($schedule->water()['has_water']);
    }

    // ── แอดมิน ───────────────────────────────────────────────────────────

    public function test_admin_saves_the_trip_default_and_reads_it_back(): void
    {
        $trip = $this->trip();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/trips/{$trip->id}", [
                'title' => $trip->title,
                'type' => 'trekking',
                'location' => $trip->location,
                'region' => 'north',
                'difficulty' => 'hard',
                'duration_days' => 2,
                'max_participants' => 12,
                'price_per_person' => 3200,
                'water_plan' => $this->plan(),
            ])
            ->assertOk()
            ->assertJsonPath('data.water_plan.handouts.1.when', 'ก่อนเริ่มเดิน')
            ->assertJsonPath('data.water_plan.bring_ml', 1000)
            ->assertJsonPath('data.water.summary', 'แจกน้ำดื่มคนละ 2 ขวด · ขวดละ 600 ml');

        $this->assertSame(2, $trip->fresh()->water()['total_bottles']);
    }

    public function test_admin_sets_and_clears_a_round_override(): void
    {
        $schedule = $this->schedule($this->trip(['water_plan' => $this->plan()]));

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/schedules/{$schedule->id}", [
                'water_plan' => ['handouts' => [['when' => 'ตอนขึ้นรถ', 'bottles' => 3, 'ml' => 1500]]],
            ])
            ->assertOk()
            ->assertJsonPath('data.water_plan.handouts.0.bottles', 3)
            ->assertJsonPath('data.water.summary', 'แจกน้ำดื่มคนละ 3 ขวด · ขวดละ 1.5 ลิตร');

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/schedules/{$schedule->id}", ['water_plan' => null])
            ->assertOk()
            ->assertJsonPath('data.water_plan', null)
            ->assertJsonPath('data.water.total_bottles', 2);
    }

    public function test_bad_numbers_are_rejected(): void
    {
        $schedule = $this->schedule($this->trip());

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/schedules/{$schedule->id}", [
                'water_plan' => ['handouts' => [['when' => 'ตอนขึ้นรถ', 'bottles' => 0, 'ml' => 600]]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('water_plan.handouts.0.bottles');
    }

    // ── ที่ลูกค้าเห็น ─────────────────────────────────────────────────────

    public function test_booking_detail_carries_the_rounds_water(): void
    {
        $owner = User::factory()->create();
        $trip = $this->trip(['water_plan' => $this->plan()]);
        $booking = $this->booking($this->schedule($trip, ['water_plan' => ['handouts' => [
            ['when' => 'ตอนขึ้นรถ', 'bottles' => 3, 'ml' => 600],
        ]]]), $owner);

        $this->actingAs($owner, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}")
            ->assertOk()
            ->assertJsonPath('data.schedule.water.total_bottles', 3)
            ->assertJsonPath('data.schedule.water.limited_notice', 'แจกตามจำนวนนี้เท่านั้น ไม่ได้มีให้ไม่จำกัด');
    }

    public function test_trip_schedules_list_carries_each_rounds_water(): void
    {
        $trip = $this->trip(['water_plan' => $this->plan()]);
        $this->schedule($trip, ['water_plan' => ['handouts' => [['when' => '', 'bottles' => 4, 'ml' => 600]]]]);

        $this->getJson("/api/v1/trips/{$trip->slug}")
            ->assertOk()
            ->assertJsonPath('data.water.total_bottles', 2)
            ->assertJsonPath('data.schedules.0.water.total_bottles', 4);
    }

    public function test_trip_brief_page_and_email_show_the_water(): void
    {
        $booking = $this->booking($this->schedule($this->trip(['water_plan' => $this->plan()])));

        $this->get('/t/'.$booking->ensureBriefToken())
            ->assertOk()
            ->assertSee('แจกน้ำดื่มคนละ 2 ขวด · ขวดละ 600 ml')
            ->assertSee('ก่อนเริ่มเดิน')
            ->assertSee('แจกตามจำนวนนี้เท่านั้น ไม่ได้มีให้ไม่จำกัด');

        $html = (new TripBriefMail($booking->fresh()))->render();
        $this->assertStringContainsString('แจกน้ำดื่มคนละ 2 ขวด', $html);
        $this->assertStringContainsString('ไม่ได้มีให้ไม่จำกัด', $html);
    }

    public function test_trips_without_water_keep_their_old_brief_digest(): void
    {
        $booking = $this->booking($this->schedule($this->trip()));
        $briefs = app(TripBriefService::class);
        $payload = $briefs->payload($booking);

        $legacy = sha1(json_encode([
            Arr::except($payload['when'], ['days_left', 'countdown_label']),
            $payload['pickup'],
            $payload['meetup'],
            $payload['vehicle'],
            $payload['crew'],
            $payload['itinerary'],
            $payload['announcements'],
        ], JSON_UNESCAPED_UNICODE));

        $this->assertSame($legacy, $briefs->digest($booking));
        $this->get('/t/'.$booking->ensureBriefToken())->assertOk()->assertDontSee('น้ำดื่ม');
    }

    public function test_chat_trip_info_carries_the_water(): void
    {
        $schedule = $this->schedule($this->trip(['water_plan' => $this->plan()]));

        $info = app(TripFactsService::class)->forUser(User::factory()->create(), $schedule);

        $this->assertSame(2, $info['water']['total_bottles']);
    }

    // ── บอทในห้องแชท ──────────────────────────────────────────────────────

    private function ask(TripSchedule $schedule, string $body): ChatMessage
    {
        return ChatMessage::create([
            'schedule_id' => $schedule->id,
            'user_id' => User::factory()->create()->id,
            'sender_role' => 'customer',
            'body' => $body,
        ]);
    }

    public function test_water_questions_are_recognised(): void
    {
        $auto = app(ChatAutoAnswerService::class);

        $this->assertSame('water', $auto->topicFor('ทริปนี้ได้น้ำกี่ขวดครับ'));
        $this->assertSame('water', $auto->topicFor('มีน้ำดื่มให้ไหมคะ'));
        $this->assertSame('water', $auto->topicFor('ต้องพกน้ำไปเองไหม'));
        $this->assertNull($auto->topicFor('ขอน้ำดื่มเพิ่มอีกขวดได้ไหมครับ'));
        $this->assertNull($auto->topicFor('น้ำตกสวยมากเลย'));
    }

    public function test_bot_answers_water_questions_from_the_round(): void
    {
        Bus::fake();
        $schedule = $this->schedule($this->trip(['water_plan' => $this->plan()]));

        (new PostChatAutoAnswerJob($this->ask($schedule, 'น้ำให้กี่ขวดครับ')->id))->handle(app(ChatAutoAnswerService::class));

        $body = ChatMessage::where('schedule_id', $schedule->id)->where('sender_role', 'system')->value('body');
        $this->assertStringContainsString('💧 น้ำดื่ม: แจกน้ำดื่มคนละ 2 ขวด · ขวดละ 600 ml', $body);
        $this->assertStringContainsString('• ตอนขึ้นรถ: 1 ขวด × 600 ml', $body);
        $this->assertStringContainsString('ไม่ได้มีให้ไม่จำกัด', $body);
    }

    public function test_bot_stays_quiet_when_water_is_not_set(): void
    {
        Bus::fake();
        $schedule = $this->schedule($this->trip());

        (new PostChatAutoAnswerJob($this->ask($schedule, 'น้ำให้กี่ขวดครับ')->id))->handle(app(ChatAutoAnswerService::class));

        $this->assertFalse(ChatMessage::where('schedule_id', $schedule->id)->where('sender_role', 'system')->exists());
    }

    // ── สตาฟ: ยอดน้ำที่ต้องแจกทั้งรอบ ─────────────────────────────────────

    public function test_staff_tally_multiplies_per_person_bottles_by_people(): void
    {
        $tally = TripWaterPlan::staffTally($this->plan(['handouts' => [
            ['when' => 'ตอนขึ้นรถ', 'bottles' => 1, 'ml' => 600],
            ['when' => 'ก่อนเริ่มเดิน', 'bottles' => 2, 'ml' => 600],
            ['when' => 'ที่แคมป์', 'bottles' => 1, 'ml' => 1500],
        ]]), 12);

        $this->assertSame(48, $tally['total_bottles']);
        $this->assertSame(4, $tally['per_person']);
        $this->assertSame('12 คน × 2 ขวด = 24 ขวด', $tally['handouts'][1]['line']);
        $this->assertSame('600 ml 36 ขวด · 1.5 ลิตร 12 ขวด', $tally['sizes_line']);
        $this->assertSame('ต้องแจกน้ำรวม 48 ขวด · คนละ 4 ขวด × 12 คน', $tally['summary']);
    }

    public function test_staff_tally_for_a_no_water_round(): void
    {
        $tally = TripWaterPlan::staffTally(['handouts' => []], 10);

        $this->assertSame(0, $tally['total_bottles']);
        $this->assertSame('รอบนี้ไม่แจกน้ำ', $tally['label']);
        $this->assertNull(TripWaterPlan::staffTally(null, 10));
    }

    public function test_staff_schedule_list_counts_only_travellers_still_going(): void
    {
        $schedule = $this->schedule($this->trip(['water_plan' => $this->plan()]));
        $booking = $this->booking($schedule);
        foreach (['เอ', 'บี', 'ซี'] as $i => $name) {
            $passenger = BookingPassenger::create([
                'booking_id' => $booking->id,
                'name' => $name,
                'phone' => '081000000'.$i,
            ]);
            if ($i === 2) {
                // แจ้งว่าไปไม่ได้ — ไม่ต้องเตรียมน้ำให้
                $passenger->forceFill(['not_going_at' => now()])->save();
            }
        }
        $staff = User::factory()->create();
        $staff->assignRole('staff');
        ScheduleStaffAssignment::create(['schedule_id' => $schedule->id, 'user_id' => $staff->id]);

        $row = collect($this->actingAs($staff, 'sanctum')
            ->getJson('/api/v1/staff/schedules/my')
            ->assertOk()
            ->json('data.schedules'))->firstWhere('id', $schedule->id);

        $this->assertSame(2, $row['water']['people']);
        $this->assertSame(4, $row['water']['total_bottles']);
        $this->assertSame('น้ำดื่ม 4 ขวด', $row['water']['label']);
        $this->assertFalse($row['water']['round_override']);
    }

    public function test_staff_see_the_round_override(): void
    {
        $schedule = $this->schedule(
            $this->trip(['water_plan' => $this->plan()]),
            ['water_plan' => ['handouts' => [['when' => 'ตอนขึ้นรถ', 'bottles' => 3, 'ml' => 600]]]],
        );

        $tally = $schedule->waterTally(5);

        $this->assertSame(15, $tally['total_bottles']);
        $this->assertTrue($tally['round_override']);
    }
}
