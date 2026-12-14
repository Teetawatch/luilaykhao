<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Partner;
use App\Models\PartnerAuditLog;
use App\Models\PartnerCampaign;
use App\Models\PartnerCommission;
use App\Models\PartnerRewardEvent;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\BookingService;
use App\Services\PartnerRewardService;
use App\Services\PartnerService;
use App\Services\PartnerWithdrawalService;
use App\Support\PartnerRewardSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Creator Partner เฟส 3 — แคมเปญ, อัตราเฉพาะคน, คิวตรวจรวม + ตัดสินหลายรายการ, ภาพรวม, ส่งออก CSV
 */
class PartnerCampaignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('operator', 'web');
        Role::findOrCreate('finance', 'web');

        PartnerRewardSettings::save(['click_enabled' => true]);
    }

    // ── helpers ─────────────────────────────────────────────────────

    private function user(string ...$roles): User
    {
        $user = User::factory()->create();
        foreach ($roles as $role) {
            $user->assignRole($role);
        }

        return $user;
    }

    private function partner(string $code = 'FRIEND1', string $kind = Partner::KIND_PARTNER): Partner
    {
        return Partner::create([
            'user_id' => User::factory()->create()->id,
            'kind' => $kind,
            'code' => $code,
            'display_name' => 'เพจ '.$code,
            'commission_type' => Partner::TYPE_PERCENT,
            'commission_rate' => 10,
            'status' => Partner::STATUS_ACTIVE,
            'payout_account' => ['bank' => 'กสิกรไทย', 'number' => '1234567890', 'name' => 'สมชาย'],
        ]);
    }

    private function schedule(int $departInDays = 30): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'ทริปแคมเปญ',
            'slug' => 'campaign-trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เลย',
            'difficulty' => 'easy',
            'duration_days' => 2,
            'max_participants' => 10,
            'price_per_person' => 2000,
            'status' => 'active',
        ]);

        return TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now('Asia/Bangkok')->addDays($departInDays)->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDays($departInDays + 1)->toDateString(),
            'total_seats' => 10,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
    }

    private function bookViaPartner(TripSchedule $schedule, string $code = 'FRIEND1'): Booking
    {
        $response = $this->actingAs(User::factory()->create(), 'sanctum')->postJson('/api/v1/bookings', [
            'schedule_id' => $schedule->id,
            'partner_code' => $code,
            'passengers' => [[
                'title' => 'นาย',
                'name' => 'ผู้เดินทาง ทดสอบ',
                'nickname' => 'ทด',
                'id_card' => '1234567890121',
                'phone' => '0812345678',
                'blood_group' => 'O',
                'halal_food' => false,
                'emergency_contact' => 'แม่',
                'emergency_phone' => '0898765432',
            ]],
        ])->assertCreated();

        $booking = Booking::where('booking_ref', $response->json('data.booking_ref'))->firstOrFail();
        $booking->update(['status' => 'confirmed', 'paid_amount' => $booking->total_amount, 'paid_at' => now()]);

        return $booking->fresh();
    }

    private function campaign(array $overrides = []): PartnerCampaign
    {
        return PartnerCampaign::create(array_merge([
            'name' => 'ดันทริปหน้าฝน',
            'starts_on' => now('Asia/Bangkok')->subDay()->toDateString(),
            'ends_on' => now('Asia/Bangkok')->addDays(7)->toDateString(),
            'status' => PartnerCampaign::STATUS_ACTIVE,
            'click_multiplier' => 1,
            'booking_bonus' => 0,
        ], $overrides));
    }

    /** ค่าคลิกหนึ่งรายการ (เลี่ยงขั้นเปิดลิงก์ — เฟส 1 ทดสอบแล้ว) */
    private function click(Partner $partner, ?int $tripId = null, string $visitor = 'v1'): ?PartnerRewardEvent
    {
        // fresh(): ค่าตั้งต้นของคอลัมน์ (click_rewards_enabled) มาจากฐานข้อมูล
        [$event] = app(PartnerRewardService::class)->grant('click', $partner->fresh(), 'test:'.uniqid(), [
            'trip_id' => $tripId,
            'visitor_hash' => $visitor,
        ]);

        return $event;
    }

    private function heldEvent(Partner $partner, int $satang = 5, array $reasons = ['shared_ip']): PartnerRewardEvent
    {
        return PartnerRewardEvent::create([
            'partner_id' => $partner->id,
            'kind' => PartnerRewardEvent::KIND_CLICK,
            'status' => PartnerRewardEvent::STATUS_HELD,
            'amount_satang' => $satang,
            'day' => now('Asia/Bangkok')->toDateString(),
            'idempotency_key' => 'held:'.uniqid(),
            'risk_score' => 80,
            'risk_reasons' => $reasons,
            'validate_after' => now()->addDays(15),
        ]);
    }

    private function afterTrip(): Carbon
    {
        return Carbon::now('Asia/Bangkok')->addDays(40);
    }

    // ── แคมเปญคูณค่าคลิก ────────────────────────────────────────────

    public function test_a_click_campaign_pays_extra_from_its_own_budget_then_falls_back_to_the_normal_rate(): void
    {
        $partner = $this->partner();
        // 0.05 × 3 = 0.15 → ส่วนเพิ่ม 10 สตางค์ต่อคลิก งบแคมเปญ 0.20 = สองคลิก
        $campaign = $this->campaign(['click_multiplier' => 3, 'budget' => 0.20]);

        $first = $this->click($partner, visitor: 'a');
        $this->assertSame(15, $first->amount_satang);
        $this->assertSame(10, $first->campaign_extra_satang);
        $this->assertSame($campaign->id, $first->partner_campaign_id);

        $this->click($partner, visitor: 'b');
        $this->assertSame(20, $campaign->fresh()->spent_satang);

        // งบแคมเปญหมด — ยังได้ค่าคลิกปกติ
        $third = $this->click($partner, visitor: 'c');
        $this->assertSame(5, $third->amount_satang);
        $this->assertNull($third->partner_campaign_id);
    }

    public function test_campaigns_only_apply_to_their_trips_partner_kind_and_while_active(): void
    {
        $partner = $this->partner();
        $creator = $this->partner('CREATOR1', Partner::KIND_CREATOR);
        $trip = $this->schedule()->trip_id;
        $other = $this->schedule()->trip_id;
        $campaign = $this->campaign(['click_multiplier' => 2, 'trip_ids' => [$trip], 'partner_kind' => Partner::KIND_CREATOR]);

        $this->assertSame(5, $this->click($partner, $trip, 'a')->amount_satang);
        $this->assertSame(5, $this->click($creator, $other, 'b')->amount_satang);
        $this->assertSame(10, $this->click($creator, $trip, 'c')->amount_satang);

        $campaign->update(['status' => PartnerCampaign::STATUS_PAUSED]);
        $this->assertSame(5, $this->click($creator, $trip, 'd')->amount_satang);
    }

    public function test_the_daily_cap_counts_only_the_normal_part_of_boosted_clicks(): void
    {
        PartnerRewardSettings::save(['click_daily_max_amount' => 0.10]);
        $partner = $this->partner();
        $this->campaign(['click_multiplier' => 4]);

        // ปกติ 5 + แคมเปญ 15 — เพดาน ฿0.10 นับแค่ส่วนปกติ จึงได้สองคลิก
        $this->assertSame(20, $this->click($partner, visitor: 'a')->amount_satang);
        $this->assertSame(20, $this->click($partner, visitor: 'b')->amount_satang);
        $this->assertNull($this->click($partner, visitor: 'c'));
    }

    public function test_rejecting_a_boosted_click_returns_the_campaign_budget(): void
    {
        $partner = $this->partner();
        $campaign = $this->campaign(['click_multiplier' => 2]);
        $event = $this->click($partner);
        $this->assertSame(5, $campaign->fresh()->spent_satang);

        app(PartnerRewardService::class)->reject($event, $this->user('admin'), 'ทดสอบ');

        $this->assertSame(0, $campaign->fresh()->spent_satang);
    }

    // ── โบนัสต่อการจอง ──────────────────────────────────────────────

    public function test_a_booking_sold_during_a_campaign_earns_its_bonus_when_the_commission_is_approved(): void
    {
        $partner = $this->partner();
        $campaign = $this->campaign(['booking_bonus' => 50, 'budget' => 1000]);
        $booking = $this->bookViaPartner($this->schedule());

        $commission = PartnerCommission::where('booking_id', $booking->id)->where('type', 'commission')->sole();
        $this->assertSame($campaign->id, $commission->partner_campaign_id);
        $this->assertFalse(PartnerCommission::where('type', PartnerCommission::TYPE_CAMPAIGN_BONUS)->exists());

        app(PartnerService::class)->approveDue($this->afterTrip());
        // รอบอนุมัติซ้ำไม่ให้โบนัสซ้ำ
        app(PartnerService::class)->approveDue($this->afterTrip());

        $bonus = PartnerCommission::where('type', PartnerCommission::TYPE_CAMPAIGN_BONUS)->sole();
        $this->assertEquals(50, (float) $bonus->amount);
        $this->assertSame(PartnerCommission::STATUS_APPROVED, $bonus->status);
        $this->assertSame(5000, $campaign->fresh()->spent_satang);
        $this->assertEquals(250, app(PartnerWithdrawalService::class)->available($partner));

        $this->actingAs($partner->user, 'sanctum')->getJson('/api/v1/partner')
            ->assertJsonPath('data.summary.bonus_total', 50)
            ->assertJsonPath('data.campaigns.0.name', 'ดันทริปหน้าฝน');
    }

    public function test_cancelling_before_payout_voids_the_bonus_and_returns_the_campaign_budget(): void
    {
        $this->partner();
        $campaign = $this->campaign(['booking_bonus' => 50]);
        $booking = $this->bookViaPartner($this->schedule());
        app(PartnerService::class)->approveDue($this->afterTrip());
        $this->assertSame(5000, $campaign->fresh()->spent_satang);

        $booking->update(['status' => 'cancelled']);

        $this->assertSame(0, PartnerCommission::where('booking_id', $booking->id)->where('status', '!=', 'void')->count());
        $this->assertSame(0, $campaign->fresh()->spent_satang);
    }

    public function test_a_refund_after_payout_claws_back_commission_and_bonus_in_one_row(): void
    {
        $partner = $this->partner();
        $this->campaign(['booking_bonus' => 50]);
        $booking = $this->bookViaPartner($this->schedule());
        $service = app(PartnerService::class);
        $service->approveDue($this->afterTrip());
        $payout = $service->recordPayout($partner, $this->user('admin'), []);
        $this->assertEquals(250, (float) $payout->amount);

        app(BookingService::class)->processRefund($booking->fresh(), 2000, 'ชดเชย');

        $clawback = PartnerCommission::where('booking_id', $booking->id)->where('type', PartnerCommission::TYPE_CLAWBACK)->sole();
        $this->assertEquals(-250, (float) $clawback->amount);
    }

    // ── อัตราเฉพาะคน ────────────────────────────────────────────────

    public function test_admin_sets_a_per_partner_click_rate_and_caps_and_it_is_logged(): void
    {
        $partner = $this->partner();

        $this->actingAs($this->user('admin'), 'sanctum')
            ->putJson('/api/v1/admin/partners/'.$partner->id, [
                'click_reward_override' => 0.20,
                'click_daily_max_count_override' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('data.click_overrides.reward', 0.2)
            ->assertJsonPath('data.click_overrides.effective_reward', 0.2)
            ->assertJsonPath('data.click_overrides.effective_daily_max_count', 1);

        $this->assertSame(20, $this->click($partner, visitor: 'a')->amount_satang);
        $this->assertNull($this->click($partner, visitor: 'b'));
        $this->assertTrue(PartnerAuditLog::where('action', 'rate_override_updated')->where('partner_id', $partner->id)->exists());

        // ล้างค่า = กลับไปใช้ตัวเลขกลาง
        $this->actingAs($this->user('admin'), 'sanctum')
            ->putJson('/api/v1/admin/partners/'.$partner->id, ['click_reward_override' => null])
            ->assertOk()
            ->assertJsonPath('data.click_overrides.reward', null)
            ->assertJsonPath('data.click_overrides.effective_reward', 0.05);
    }

    // ── หน้าแคมเปญหลังบ้าน ──────────────────────────────────────────

    public function test_finance_manages_campaigns_operators_only_view_them(): void
    {
        $trip = $this->schedule()->trip_id;
        $payload = [
            'name' => 'สงกรานต์',
            'starts_on' => now('Asia/Bangkok')->toDateString(),
            'ends_on' => now('Asia/Bangkok')->addDays(5)->toDateString(),
            'trip_ids' => [$trip],
            'click_multiplier' => 2,
            'budget' => 500,
        ];

        $this->actingAs($this->user('operator'), 'sanctum')
            ->postJson('/api/v1/admin/partner-campaigns', $payload)->assertForbidden();

        $finance = $this->user('operator', 'finance');
        $this->actingAs($finance, 'sanctum')
            ->postJson('/api/v1/admin/partner-campaigns', array_merge($payload, ['click_multiplier' => 1]))
            ->assertStatus(422);

        $id = $this->actingAs($finance, 'sanctum')
            ->postJson('/api/v1/admin/partner-campaigns', $payload)
            ->assertCreated()
            ->assertJsonPath('data.state', 'live')
            ->assertJsonPath('data.trips.0.id', $trip)
            ->json('data.id');

        $this->actingAs($this->user('operator'), 'sanctum')
            ->getJson('/api/v1/admin/partner-campaigns')
            ->assertOk()
            ->assertJsonPath('data.campaigns.0.name', 'สงกรานต์');

        $this->actingAs($finance, 'sanctum')
            ->postJson('/api/v1/admin/partner-campaigns/'.$id.'/status', ['status' => 'paused'])
            ->assertOk()
            ->assertJsonPath('data.state', 'paused');

        // ใช้เงินไปแล้วลบไม่ได้
        PartnerCampaign::find($id)->update(['spent_satang' => 10]);
        $this->actingAs($finance, 'sanctum')
            ->deleteJson('/api/v1/admin/partner-campaigns/'.$id)->assertStatus(422);

        PartnerCampaign::find($id)->update(['spent_satang' => 0]);
        $this->actingAs($finance, 'sanctum')
            ->deleteJson('/api/v1/admin/partner-campaigns/'.$id)->assertOk();
        $this->assertSame(0, PartnerCampaign::count());
    }

    // ── คิวตรวจรวม ──────────────────────────────────────────────────

    public function test_the_review_queue_groups_held_clicks_by_partner_with_flags_and_withdrawals(): void
    {
        $a = $this->partner('AAA');
        $b = $this->partner('BBB');
        $this->heldEvent($a, 5, ['shared_ip']);
        $this->heldEvent($a, 5, ['shared_ip', 'no_device_id']);
        $this->heldEvent($b, 5);
        PartnerCommission::create([
            'partner_id' => $b->id, 'type' => 'commission', 'status' => 'pending', 'seats' => 1,
            'base_amount' => 2000, 'rate_type' => 'percent', 'rate' => 10, 'amount' => 200,
            'booking_ref' => 'LLK-TEST-0001', 'review_flag' => 'เบอร์ของผู้จองตรงกับเบอร์ครีเอเตอร์',
        ]);

        $response = $this->actingAs($this->user('operator'), 'sanctum')
            ->getJson('/api/v1/admin/partner-review')
            ->assertOk()
            ->assertJsonPath('data.counts.held', 3)
            ->assertJsonPath('data.counts.flagged', 1)
            ->assertJsonPath('data.flagged.0.booking_ref', 'LLK-TEST-0001');

        $groupA = collect($response->json('data.held'))->firstWhere('partner.code', 'AAA');
        $this->assertSame(2, $groupA['count']);
        $this->assertSame('shared_ip', $groupA['reasons'][0]['code']);
        $this->assertSame(2, $groupA['reasons'][0]['count']);
        $this->assertCount(2, $groupA['event_ids']);

        $this->actingAs($this->user('admin'), 'sanctum')
            ->getJson('/api/v1/admin/partner-applications/summary')
            ->assertJsonPath('data.review', 4);
    }

    public function test_bulk_decisions_need_finance_and_skip_rows_already_decided(): void
    {
        $partner = $this->partner();
        $one = $this->heldEvent($partner);
        $two = $this->heldEvent($partner);
        $done = $this->heldEvent($partner);
        $done->update(['status' => PartnerRewardEvent::STATUS_REJECTED]);

        $this->actingAs($this->user('operator'), 'sanctum')
            ->postJson('/api/v1/admin/partner-rewards/events/bulk', ['ids' => [$one->id], 'action' => 'clear'])
            ->assertForbidden();

        $finance = $this->user('operator', 'finance');
        $this->actingAs($finance, 'sanctum')
            ->postJson('/api/v1/admin/partner-rewards/events/bulk', ['ids' => [$one->id], 'action' => 'reject'])
            ->assertStatus(422);

        $this->actingAs($finance, 'sanctum')
            ->postJson('/api/v1/admin/partner-rewards/events/bulk', [
                'ids' => [$one->id, $two->id, $done->id],
                'action' => 'reject',
                'reason' => 'ปั่นคลิก',
            ])
            ->assertOk()
            ->assertJsonPath('data.done', 2)
            ->assertJsonCount(1, 'data.skipped');

        $this->assertSame(PartnerRewardEvent::STATUS_REJECTED, $one->fresh()->status);
        $this->assertSame('ปั่นคลิก', $two->fresh()->reject_reason);
        $this->assertTrue(PartnerAuditLog::where('action', 'reward_bulk_reject')->exists());
    }

    // ── ภาพรวม + ส่งออก ─────────────────────────────────────────────

    public function test_analytics_adds_up_clicks_bookings_and_cost_per_booking(): void
    {
        $partner = $this->partner();
        $this->click($partner, visitor: 'a');
        $this->click($partner, visitor: 'b');
        $this->bookViaPartner($this->schedule());

        $this->actingAs($this->user('operator'), 'sanctum')
            ->getJson('/api/v1/admin/partner-analytics?days=7')
            ->assertOk()
            ->assertJsonPath('data.days', 7)
            ->assertJsonCount(7, 'data.daily')
            ->assertJsonPath('data.totals.bookings_confirmed', 1)
            ->assertJsonPath('data.totals.activity_cost', 0.1)
            ->assertJsonPath('data.totals.commission_cost', 200)
            ->assertJsonPath('data.totals.cost_per_booking', 200.1)
            ->assertJsonPath('data.top_partners.0.code', 'FRIEND1')
            ->assertJsonPath('data.top_trips.0.bookings', 1);
    }

    public function test_export_is_a_utf8_csv_for_finance_only_and_defuses_formulas(): void
    {
        $partner = $this->partner();
        $partner->update(['display_name' => '=HYPERLINK("x")']);
        PartnerCommission::create([
            'partner_id' => $partner->id, 'type' => 'commission', 'status' => 'approved', 'seats' => 1,
            'base_amount' => 2000, 'rate_type' => 'percent', 'rate' => 10, 'amount' => 400,
            'approved_at' => now(),
        ]);

        $this->actingAs($this->user('operator'), 'sanctum')
            ->get('/api/v1/admin/partner-export?type=due')
            ->assertForbidden();

        $response = $this->actingAs($this->user('admin'), 'sanctum')
            ->get('/api/v1/admin/partner-export?type=due')
            ->assertOk();

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('1234567890', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('400', $csv);

        foreach (['commissions', 'rewards', 'partners'] as $type) {
            $this->actingAs($this->user('admin'), 'sanctum')
                ->get('/api/v1/admin/partner-export?type='.$type)
                ->assertOk();
        }
        $this->assertTrue(PartnerAuditLog::where('action', 'export_due')->exists());
    }
}
