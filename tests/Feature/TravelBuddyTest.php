<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\SupportMessage;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\Buddy\TripCatalogForAi;
use App\Services\OpsHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * น้องนำทาง (ผู้ช่วย AI ปุ่มลอย) — การ์ดทริปมาจากฐานข้อมูลจริงเท่านั้น, ปุ่มของสมาชิก
 * ผูกกับใบจองของคนนั้นเท่านั้น, มิเตอร์ค่าใช้จ่าย + เพดานรายเดือน, ส่งต่อทีมงาน
 */
class TravelBuddyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Cache::forget(TripCatalogForAi::CACHE_KEY);
        config([
            'services.anthropic.key' => 'test-key',
            'travel_buddy.enabled' => true,
            'travel_buddy.model' => 'claude-haiku-5-5',
            'travel_buddy.monthly_cap_thb' => 1000,
            'travel_buddy.usd_thb' => 36,
        ]);
    }

    private function trip(string $title = 'ภูกระดึง', string $slug = 'phu-kradueng'): Trip
    {
        $trip = Trip::create([
            'title' => $title,
            'slug' => $slug,
            'type' => 'trekking',
            'location' => 'เลย',
            'region' => 'northeast',
            'difficulty' => 'medium',
            'duration_days' => 3,
            'max_participants' => 20,
            'price_per_person' => 3900,
            'status' => 'active',
        ]);

        TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now('Asia/Bangkok')->addDays(10)->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDays(12)->toDateString(),
            'total_seats' => 20,
            'booked_seats' => 17,
            'transport_type' => 'van',
            'status' => 'open',
        ]);

        return $trip;
    }

    private function booking(User $user, Trip $trip): Booking
    {
        return Booking::create([
            'booking_ref' => 'LLK-20261220-'.strtoupper(substr(uniqid(), -4)),
            'user_id' => $user->id,
            'schedule_id' => $trip->schedules()->first()->id,
            'status' => 'confirmed',
            'total_amount' => 7800,
            'paid_amount' => 3900,
            'payment_type' => 'deposit',
            'balance_due_at' => now('Asia/Bangkok')->addDays(2)->toDateString(),
        ]);
    }

    /** ปลอมคำตอบของโมเดลในรูปแบบเดียวกับที่ structured output คืนมาจริง (พร้อม usage) */
    private function fakeAnswer(array $answer, array $usage = ['input_tokens' => 10000, 'output_tokens' => 2000]): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'stop_reason' => 'end_turn',
                'model' => 'claude-haiku-5-5',
                'usage' => $usage,
                'content' => [
                    ['type' => 'thinking', 'thinking' => ''],
                    ['type' => 'text', 'text' => json_encode($answer + [
                        'reply' => 'ได้เลย',
                        'trip_slugs' => [],
                        'actions' => [],
                        'follow_ups' => [],
                        'needs_human' => false,
                    ], JSON_UNESCAPED_UNICODE)],
                ],
            ]),
        ]);
    }

    public function test_hello_greets_guests_without_calling_the_model(): void
    {
        Http::fake();

        $this->getJson('/api/v1/buddy/hello')
            ->assertOk()
            ->assertJsonPath('data.name', 'น้องนำทาง')
            ->assertJsonPath('data.signed_in', false)
            ->assertJsonCount(4, 'data.suggestions');

        Http::assertNothingSent();
    }

    public function test_hello_on_a_trip_page_suggests_questions_about_that_trip(): void
    {
        $this->trip();

        $this->getJson('/api/v1/buddy/hello?page=trip&trip_slug=phu-kradueng')
            ->assertOk()
            ->assertJsonPath('data.trip_title', 'ภูกระดึง')
            ->assertJsonPath('data.suggestions.0', 'ทริปนี้เหมาะกับมือใหม่ไหม');
    }

    public function test_guest_answer_only_carries_cards_for_real_open_trips(): void
    {
        $this->trip();
        $this->fakeAnswer([
            'reply' => 'ลอง **ภูกระดึง** ดูนะ',
            'trip_slugs' => ['phu-kradueng', 'made-up-trip'],
            'actions' => [['type' => 'payment', 'booking_ref' => 'LLK-X']],
            'follow_ups' => ['ต้องเตรียมอะไร'],
        ]);

        $response = $this->postJson('/api/v1/buddy/ask', ['message' => 'ไปไหนดี', 'page' => 'home'])
            ->assertOk()
            ->assertJsonPath('data.reply', 'ลอง **ภูกระดึง** ดูนะ')
            ->assertJsonCount(1, 'data.trips')
            ->assertJsonPath('data.trips.0.slug', 'phu-kradueng')
            ->assertJsonPath('data.trips.0.price_from', 3900)
            // เหลือ 3 ที่ — การ์ดบอกว่าใกล้เต็ม
            ->assertJsonPath('data.trips.0.seats_left', 3)
            // คนไม่ล็อกอินกดปุ่มจ่ายเงินไม่ได้ — ปุ่มที่ไม่อยู่ในชุดของแขกถูกตัดทิ้ง
            ->assertJsonCount(0, 'data.actions')
            ->assertJsonPath('data.follow_ups.0', 'ต้องเตรียมอะไร');

        $this->assertNotEmpty($response->json('data.steps'));
    }

    public function test_catalog_is_cached_in_the_system_prompt_and_page_context_is_not(): void
    {
        $this->trip();
        $this->fakeAnswer([]);

        $this->postJson('/api/v1/buddy/ask', ['message' => 'เหมาะกับมือใหม่ไหม', 'page' => 'trip', 'trip_slug' => 'phu-kradueng'])
            ->assertOk()
            ->assertJsonPath('data.steps.1', 'อ่านรายละเอียดทริป ภูกระดึง');

        Http::assertSent(function ($request) {
            $system = $request['system'];

            return count($system) === 2
                && isset($system[0]['cache_control'])
                && str_contains($system[0]['text'], 'phu-kradueng')
                && ! isset($system[1]['cache_control'])
                && $request['model'] === 'claude-haiku-5-5'
                && $request['output_config']['effort'] === 'low';
        });
    }

    public function test_member_actions_are_tied_to_their_own_bookings(): void
    {
        $trip = $this->trip();
        $user = User::factory()->create();
        $booking = $this->booking($user, $trip);
        $stranger = $this->booking(User::factory()->create(), $trip);

        $this->fakeAnswer([
            'reply' => 'เหลือ 3,900 บาท',
            'actions' => [
                // เลขใบจองของคนอื่น → ใช้ใบเดียวของผู้ถามแทน ไม่ใช่ใบของคนอื่น
                ['type' => 'payment', 'booking_ref' => $stranger->booking_ref],
                ['type' => 'chat', 'booking_ref' => null],
                ['type' => 'delete_everything', 'booking_ref' => null],
            ],
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/buddy/ask', ['message' => 'ยอดคงเหลือเท่าไหร่'])
            ->assertOk()
            ->assertJsonCount(2, 'data.actions')
            ->assertJsonPath('data.actions.0.type', 'payment')
            ->assertJsonPath('data.actions.0.booking_ref', $booking->booking_ref)
            ->assertJsonPath('data.actions.1.type', 'chat')
            ->assertJsonPath('data.actions.1.schedule_id', $booking->schedule_id);

        Http::assertSent(fn ($request) => str_contains($request['system'][1]['text'], $booking->booking_ref)
            && ! str_contains($request['system'][1]['text'], $stranger->booking_ref));
    }

    /** เจ้าของขอ 2027-01-01: น้องนำทางต้องพูดสุภาพ ทั้งข้อความสำเร็จรูปและคำสั่งที่ส่งให้โมเดล */
    public function test_it_speaks_politely(): void
    {
        $this->assertStringEndsWith('ครับ', $this->getJson('/api/v1/buddy/hello')->assertOk()->json('data.greeting'));

        $this->fakeAnswer(['reply' => 'สวัสดีครับ']);
        $this->postJson('/api/v1/buddy/ask', ['message' => 'สวัสดี'])->assertOk();

        Http::assertSent(fn ($request) => str_contains($request['system'][0]['text'], 'สุภาพทุกคำตอบ')
            && str_contains($request['system'][1]['text'], 'ลงท้ายด้วย "ครับ"'));
    }

    public function test_needs_human_always_offers_the_support_button(): void
    {
        $this->fakeAnswer(['reply' => 'เรื่องคืนเงินขอส่งต่อทีมงานนะ', 'needs_human' => true]);

        $this->postJson('/api/v1/buddy/ask', ['message' => 'ขอคืนเงิน'])
            ->assertOk()
            ->assertJsonPath('data.needs_human', true)
            ->assertJsonPath('data.actions.0.type', 'support');
    }

    public function test_usage_is_metered_from_the_real_token_counts(): void
    {
        $this->fakeAnswer([], ['input_tokens' => 1_000_000, 'output_tokens' => 1_000_000]);

        $this->postJson('/api/v1/buddy/ask', ['message' => 'สวัสดี'])->assertOk();

        $row = DB::table('travel_buddy_usage')->first();
        $this->assertSame(1, (int) $row->calls);
        $this->assertSame(1_000_000, (int) $row->input_tokens);
        // Haiku 5.5: $0.10 + $0.50 ต่อล้านโทเคน
        $this->assertEqualsWithDelta(0.60, (float) $row->cost_usd, 0.0001);
    }

    public function test_over_the_monthly_cap_it_rests_without_calling_the_model(): void
    {
        DB::table('travel_buddy_usage')->insert([
            'date' => now('Asia/Bangkok')->toDateString(),
            'model' => 'claude-haiku-5-5',
            'calls' => 100,
            'input_tokens' => 0,
            'output_tokens' => 0,
            // 30 USD × 36 = 1,080 บาท > เพดาน 1,000
            'cost_usd' => 30,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::fake();

        $this->postJson('/api/v1/buddy/ask', ['message' => 'ไปไหนดี'])
            ->assertOk()
            ->assertJsonPath('data.resting', true)
            ->assertJsonPath('data.actions.0.type', 'support');

        Http::assertNothingSent();

        $check = collect(app(OpsHealthService::class)->checks())->firstWhere('key', 'travel_buddy_budget');
        $this->assertSame('fail', $check['status']);
    }

    public function test_without_an_api_key_it_says_it_is_not_ready(): void
    {
        config(['services.anthropic.key' => null]);

        $this->postJson('/api/v1/buddy/ask', ['message' => 'สวัสดี'])->assertStatus(422);
    }

    public function test_rejects_an_unknown_page(): void
    {
        $this->postJson('/api/v1/buddy/ask', ['message' => 'สวัสดี', 'page' => 'admin'])
            ->assertStatus(422);
    }

    public function test_handoff_needs_sign_in(): void
    {
        $this->postJson('/api/v1/buddy/handoff', [])->assertStatus(401);
    }

    public function test_handoff_posts_the_transcript_into_the_support_inbox(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/buddy/handoff', [
                'transcript' => [
                    ['role' => 'user', 'content' => 'ขอคืนเงินทริปภูกระดึง'],
                    ['role' => 'assistant', 'content' => 'เรื่องคืนเงินขอส่งต่อทีมงานนะ'],
                ],
            ])
            ->assertStatus(201);

        $message = SupportMessage::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('customer', $message->sender_role);
        $this->assertStringContainsString('ส่งต่อจากน้องนำทาง', $message->body);
        $this->assertStringContainsString('ลูกค้า: ขอคืนเงินทริปภูกระดึง', $message->body);
        $this->assertSame(1, (int) DB::table('travel_buddy_usage')->sum('handoffs'));
    }

    public function test_admin_sees_the_usage_card_and_customers_do_not(): void
    {
        Role::findOrCreate('admin');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/support/buddy-usage')
            ->assertOk()
            ->assertJsonPath('data.cap_thb', 1000)
            ->assertJsonPath('data.model', 'claude-haiku-5-5');

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson('/api/v1/admin/support/buddy-usage')
            ->assertStatus(403);
    }

    public function test_private_and_charter_rounds_never_reach_the_ai_catalog(): void
    {
        $trip = $this->trip();
        $trip->schedules()->update(['is_charter' => true]);

        $this->assertTrue(app(TripCatalogForAi::class)->all()->isEmpty());
    }
}
