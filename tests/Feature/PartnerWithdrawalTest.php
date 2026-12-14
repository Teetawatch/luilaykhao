<?php

namespace Tests\Feature;

use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\PartnerLink;
use App\Models\PartnerPayout;
use App\Models\PartnerRewardEvent;
use App\Models\PartnerWithdrawalRequest;
use App\Models\Trip;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Creator Partner เฟส 2 — แดชบอร์ดรายได้ ตัวสร้างลิงก์ และคำขอถอนเงิน
 */
class PartnerWithdrawalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('operator', 'web');
        Role::findOrCreate('finance', 'web');
        config(['app.frontend_url' => 'https://luilaykhao.test']);
    }

    private function admin(string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /** operator ที่มีบทบาท finance ด้วย — หลังบ้านต้อง admin|operator ก่อน */
    private function financeOperator(): User
    {
        $user = $this->admin('operator');
        $user->assignRole('finance');

        return $user;
    }

    private function partner(string $kind = Partner::KIND_PARTNER, bool $account = true, ?bool $documents = null): Partner
    {
        $documents ??= $account;

        return Partner::create([
            'user_id' => User::factory()->create()->id,
            'kind' => $kind,
            'code' => 'WD'.random_int(1000, 9999),
            'display_name' => 'เพจเที่ยว',
            'commission_type' => Partner::TYPE_PERCENT,
            'commission_rate' => 10,
            'status' => Partner::STATUS_ACTIVE,
            'payout_account' => $account ? ['bank' => 'กสิกรไทย', 'number' => '1234567890', 'name' => 'สมชาย'] : null,
            // บัตร + หน้าสมุดบัญชี (พาร์ทเนอร์ช่วยขายต้องมีก่อนขอถอน) — ไฟล์ไม่ต้องมีจริง
            'id_card_image' => $documents ? 'partner-documents/test/id.jpg' : null,
            'bank_book_image' => $documents ? 'partner-documents/test/book.jpg' : null,
        ]);
    }

    private function earn(Partner $partner, float $amount, string $type = PartnerCommission::TYPE_COMMISSION, string $status = PartnerCommission::STATUS_APPROVED): PartnerCommission
    {
        return PartnerCommission::create([
            'partner_id' => $partner->id,
            'type' => $type,
            'status' => $status,
            'seats' => $type === PartnerCommission::TYPE_CLICK ? 40 : 2,
            'base_amount' => 0,
            'rate_type' => Partner::TYPE_PERCENT,
            'rate' => 10,
            'amount' => $amount,
            'approved_at' => $status === PartnerCommission::STATUS_APPROVED ? now() : null,
        ]);
    }

    private function trip(string $slug = 'doi-luang', string $status = 'active', int $views = 0): Trip
    {
        $trip = Trip::create([
            'title' => 'ทริป '.$slug,
            'slug' => $slug,
            'type' => 'trekking',
            'location' => 'เชียงใหม่',
            'difficulty' => 'easy',
            'duration_days' => 2,
            'max_participants' => 10,
            'price_per_person' => 2000,
            'status' => $status,
        ]);
        $trip->forceFill(['views_count' => $views])->saveQuietly();

        return $trip;
    }

    // ── ถอนเงิน ──────────────────────────────────────────────────

    public function test_withdrawal_needs_the_minimum_and_a_payout_account(): void
    {
        $partner = $this->partner(account: false, documents: true);
        $this->earn($partner, 250);

        $this->actingAs($partner->user, 'sanctum')->getJson('/api/v1/partner')
            ->assertOk()
            ->assertJsonPath('data.withdrawal.available', 250)
            ->assertJsonPath('data.withdrawal.minimum', 300)
            ->assertJsonPath('data.withdrawal.can_request', false)
            ->assertJsonPath('data.withdrawal.block_code', 'no_account');

        $partner->update(['payout_account' => ['bank' => 'กสิกรไทย', 'number' => '1234567890', 'name' => 'สมชาย']]);
        $partner->user->unsetRelation('partner');

        $this->actingAs($partner->user, 'sanctum')->getJson('/api/v1/partner')
            ->assertJsonPath('data.withdrawal.block_code', 'below_minimum');
        $this->actingAs($partner->user, 'sanctum')->postJson('/api/v1/partner/withdrawals')
            ->assertStatus(422);

        // ค่าคลิกที่ผ่านตรวจแล้ว + ยอดหักคืน นับรวมในยอดถอนได้
        $this->earn($partner, 80, PartnerCommission::TYPE_CLICK);
        $this->earn($partner, -20, PartnerCommission::TYPE_CLAWBACK);
        // ยังรอเดินทาง = ไม่นับ
        $this->earn($partner, 500, status: PartnerCommission::STATUS_PENDING);

        $this->actingAs($partner->user, 'sanctum')->getJson('/api/v1/partner')
            ->assertJsonPath('data.withdrawal.available', 310)
            ->assertJsonPath('data.withdrawal.can_request', true)
            ->assertJsonPath('data.withdrawal.block_code', null);
    }

    public function test_partner_requests_once_and_the_finance_team_is_told(): void
    {
        $partner = $this->partner();
        $this->earn($partner, 450);
        $admin = $this->admin();
        $finance = $this->admin('finance');
        $operator = $this->admin('operator');

        $this->actingAs($partner->user, 'sanctum')
            ->postJson('/api/v1/partner/withdrawals', ['note' => 'ขอบคุณครับ'])
            ->assertOk()
            ->assertJsonPath('data.pending.amount', 450)
            ->assertJsonPath('data.block_code', 'pending');

        $this->assertDatabaseHas('partner_withdrawal_requests', [
            'partner_id' => $partner->id, 'status' => 'pending', 'amount' => 450, 'note' => 'ขอบคุณครับ',
        ]);
        $this->assertDatabaseHas('smart_notifications', ['user_id' => $admin->id, 'type' => 'partner_withdrawal_requested']);
        $this->assertDatabaseHas('smart_notifications', ['user_id' => $finance->id, 'type' => 'partner_withdrawal_requested']);
        $this->assertDatabaseMissing('smart_notifications', ['user_id' => $operator->id, 'type' => 'partner_withdrawal_requested']);

        $this->actingAs($partner->user, 'sanctum')->postJson('/api/v1/partner/withdrawals')->assertStatus(422);
        $this->assertSame(1, PartnerWithdrawalRequest::count());
    }

    public function test_partner_can_cancel_a_waiting_request(): void
    {
        $partner = $this->partner();
        $this->earn($partner, 400);

        $this->actingAs($partner->user, 'sanctum')->postJson('/api/v1/partner/withdrawals')->assertOk();
        $this->actingAs($partner->user, 'sanctum')->postJson('/api/v1/partner/withdrawals/cancel')
            ->assertOk()
            ->assertJsonPath('data.pending', null)
            ->assertJsonPath('data.can_request', true)
            ->assertJsonPath('data.last.status', 'cancelled');

        $this->actingAs($partner->user, 'sanctum')->postJson('/api/v1/partner/withdrawals/cancel')->assertStatus(422);
    }

    public function test_recording_the_transfer_closes_the_request(): void
    {
        $partner = $this->partner();
        $this->earn($partner, 400);
        $this->actingAs($partner->user, 'sanctum')->postJson('/api/v1/partner/withdrawals')->assertOk();

        // ระหว่างรอ มียอดอนุมัติเพิ่ม — โอนจริงกวาดทั้งหมด
        $this->earn($partner, 100);

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/partners/'.$partner->id.'/payouts', ['reference' => 'KBANK'])
            ->assertOk()
            ->assertJsonPath('data.payout.amount', 500);

        $request = PartnerWithdrawalRequest::firstOrFail();
        $this->assertSame('paid', $request->status);
        $this->assertSame(PartnerPayout::firstOrFail()->id, $request->payout_id);

        $this->actingAs($partner->user, 'sanctum')->getJson('/api/v1/partner')
            ->assertJsonPath('data.withdrawal.available', 0)
            ->assertJsonPath('data.withdrawal.block_code', 'nothing')
            ->assertJsonPath('data.withdrawal.last.status', 'paid');
    }

    public function test_team_can_reject_with_a_reason_the_partner_sees(): void
    {
        $partner = $this->partner();
        $this->earn($partner, 400);
        $this->actingAs($partner->user, 'sanctum')->postJson('/api/v1/partner/withdrawals')->assertOk();
        $request = PartnerWithdrawalRequest::firstOrFail();

        $this->actingAs($this->admin('operator'), 'sanctum')
            ->postJson('/api/v1/admin/partner-withdrawals/'.$request->id.'/reject', ['reason' => 'เลขบัญชีไม่ตรงชื่อ'])
            ->assertForbidden();

        $this->actingAs($this->financeOperator(), 'sanctum')
            ->postJson('/api/v1/admin/partner-withdrawals/'.$request->id.'/reject', [])
            ->assertStatus(422);

        $this->actingAs($this->financeOperator(), 'sanctum')
            ->postJson('/api/v1/admin/partner-withdrawals/'.$request->id.'/reject', ['reason' => 'เลขบัญชีไม่ตรงชื่อ'])
            ->assertOk()
            ->assertJsonPath('data.withdrawal.status', 'rejected');

        $this->assertDatabaseHas('smart_notifications', ['user_id' => $partner->user_id, 'type' => 'partner_withdrawal_rejected']);

        // ยอดยังอยู่ ขอใหม่ได้ และเห็นเหตุผลของครั้งก่อน
        $this->actingAs($partner->user, 'sanctum')->getJson('/api/v1/partner')
            ->assertJsonPath('data.withdrawal.available', 400)
            ->assertJsonPath('data.withdrawal.can_request', true)
            ->assertJsonPath('data.withdrawal.last.reject_reason', 'เลขบัญชีไม่ตรงชื่อ');
    }

    public function test_admin_list_puts_requests_in_the_due_tab_and_the_nav_badge(): void
    {
        $asking = $this->partner();
        $this->earn($asking, 350);
        $quiet = $this->partner();
        $this->actingAs($asking->user, 'sanctum')->postJson('/api/v1/partner/withdrawals')->assertOk();

        $res = $this->actingAs($this->admin(), 'sanctum')->getJson('/api/v1/admin/partners?due=1')
            ->assertOk()
            ->assertJsonPath('data.summary.withdrawals', 1);
        $ids = collect($res->json('data.partners'))->pluck('id');
        $this->assertTrue($ids->contains($asking->id));
        $this->assertFalse($ids->contains($quiet->id));
        $this->assertSame(350, (int) collect($res->json('data.partners'))->firstWhere('id', $asking->id)['withdrawal_request']['amount']);

        $this->actingAs($this->admin(), 'sanctum')->getJson('/api/v1/admin/partner-applications/summary')
            ->assertJsonPath('data.withdrawals', 1);
        $this->actingAs($this->admin(), 'sanctum')->getJson('/api/v1/admin/partners/'.$asking->id)
            ->assertJsonPath('data.withdrawals.0.status', 'pending');
    }

    public function test_creator_page_carries_the_withdrawal_state(): void
    {
        $creator = $this->partner(Partner::KIND_CREATOR);
        $this->earn($creator, 320, PartnerCommission::TYPE_BONUS);

        $this->actingAs($creator->user, 'sanctum')->getJson('/api/v1/me/creator')
            ->assertOk()
            ->assertJsonPath('data.withdrawal.available', 320)
            ->assertJsonPath('data.withdrawal.can_request', true);
    }

    public function test_non_partners_cannot_use_the_new_endpoints(): void
    {
        $user = User::factory()->create();

        foreach (['partner/earnings', 'partner/activity', 'partner/link-options', 'partner/withdrawals'] as $path) {
            $this->actingAs($user, 'sanctum')->getJson('/api/v1/'.$path)->assertNotFound();
        }
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/partner/withdrawals')->assertNotFound();
    }

    // ── ตัวสร้างลิงก์ ────────────────────────────────────────────

    public function test_link_generator_builds_a_trip_link_with_channel_utm(): void
    {
        $partner = $this->partner();
        $trip = $this->trip('phu-kradueng');

        $res = $this->actingAs($partner->user, 'sanctum')
            ->postJson('/api/v1/partner/links', ['trip_id' => $trip->id, 'channel' => 'facebook'])
            ->assertCreated()
            ->assertJsonPath('data.channel', 'facebook')
            ->assertJsonPath('data.trip_title', 'ทริป phu-kradueng')
            ->assertJsonPath('data.label', 'Facebook · ทริป phu-kradueng');

        $link = PartnerLink::firstOrFail();
        $this->assertSame('/trips/phu-kradueng', $link->path);
        $this->assertSame('social', $link->utm_medium);
        $this->assertSame('https://luilaykhao.test/go/'.$link->token, $res->json('data.short_url'));
        $this->assertStringContainsString('utm_source=facebook', $res->json('data.url'));

        // ตั้งชื่อเอง/UTM เองชนะค่าที่เติมให้
        $this->actingAs($partner->user, 'sanctum')
            ->postJson('/api/v1/partner/links', ['trip_id' => $trip->id, 'channel' => 'line', 'label' => 'กลุ่มเดินป่า', 'utm_medium' => 'group'])
            ->assertCreated()
            ->assertJsonPath('data.label', 'กลุ่มเดินป่า')
            ->assertJsonPath('data.utm_medium', 'group')
            ->assertJsonPath('data.utm_source', 'line');
    }

    public function test_link_generator_refuses_closed_trips_and_unknown_channels(): void
    {
        $partner = $this->partner();
        $closed = $this->trip('closed-trip', 'inactive');

        $this->actingAs($partner->user, 'sanctum')
            ->postJson('/api/v1/partner/links', ['trip_id' => $closed->id])
            ->assertStatus(422);
        $this->actingAs($partner->user, 'sanctum')
            ->postJson('/api/v1/partner/links', ['channel' => 'myspace'])
            ->assertStatus(422);
        $this->assertSame(0, PartnerLink::count());
    }

    public function test_link_options_list_popular_open_trips_and_search(): void
    {
        $partner = $this->partner();
        $this->trip('doi-inthanon', views: 5);
        $this->trip('koh-tao', views: 50);
        $this->trip('closed-one', 'inactive', views: 999);

        $res = $this->actingAs($partner->user, 'sanctum')->getJson('/api/v1/partner/link-options')->assertOk();
        $this->assertSame(['koh-tao', 'doi-inthanon'], collect($res->json('data.trips'))->pluck('slug')->all());
        $this->assertContains('tiktok', collect($res->json('data.channels'))->pluck('key')->all());

        $res = $this->actingAs($partner->user, 'sanctum')->getJson('/api/v1/partner/link-options?q=inthanon')->assertOk();
        $this->assertSame(['doi-inthanon'], collect($res->json('data.trips'))->pluck('slug')->all());
    }

    // ── แดชบอร์ดรายได้ ───────────────────────────────────────────

    public function test_earnings_dashboard_adds_up_clicks_and_sales_by_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-14 10:00', 'Asia/Bangkok'));
        $partner = $this->partner();
        $trip = $this->trip();

        $event = fn (string $status, string $day, int $satang = 5) => PartnerRewardEvent::create([
            'partner_id' => $partner->id,
            'kind' => PartnerRewardEvent::KIND_CLICK,
            'status' => $status,
            'amount_satang' => $satang,
            'day' => $day,
            'trip_id' => $trip->id,
            'idempotency_key' => uniqid('k', true),
            'reject_reason' => $status === 'rejected' ? 'shared_ip' : null,
            'validate_after' => Carbon::parse($day)->addDays(14),
        ]);

        $event('pending', '2026-12-14');
        $event('approved', '2026-12-14');
        $event('held', '2026-12-13');
        $event('rejected', '2026-12-13');
        $event('approved', '2026-10-01'); // นอกช่วง 30 วัน

        $this->earn($partner, 200, status: PartnerCommission::STATUS_PENDING);
        $this->earn($partner, 60, PartnerCommission::TYPE_BONUS);
        $this->earn($partner, 99, status: PartnerCommission::STATUS_VOID);

        $res = $this->actingAs($partner->user, 'sanctum')->getJson('/api/v1/partner/earnings?days=30')
            ->assertOk()
            ->assertJsonPath('data.days', 30)
            ->assertJsonPath('data.period.qualified_clicks', 3)
            ->assertJsonPath('data.period.not_counted', 1)
            ->assertJsonPath('data.period.sales', 1)
            ->assertJsonPath('data.period.sales_amount', 200)
            ->assertJsonPath('data.period.bonus_amount', 60)
            ->assertJsonPath('data.lifetime.commission', 200)
            ->assertJsonPath('data.lifetime.bonus', 60);

        $this->assertEqualsWithDelta(0.15, $res->json('data.period.click_amount'), 0.001);
        $this->assertEqualsWithDelta(260.15, $res->json('data.period.total'), 0.001);
        $daily = collect($res->json('data.daily'));
        $this->assertCount(30, $daily);
        $this->assertSame(2, $daily->firstWhere('date', '2026-12-14')['clicks']);
        $this->assertSame(1, $daily->firstWhere('date', '2026-12-14')['sales']);
        $this->assertSame(1, $daily->firstWhere('date', '2026-12-13')['clicks']);

        // รายการค่าคลิก: บอกสถานะ ไม่บอกเหตุผลที่ไม่นับ
        $rows = collect($this->actingAs($partner->user, 'sanctum')->getJson('/api/v1/partner/activity')
            ->assertOk()->json('data.rows'));
        $this->assertSame(['credited', 'not_counted', 'review', 'credited', 'waiting'], $rows->pluck('state')->all());
        $this->assertSame('2026-12-28', $rows->last()['ready_on']);
        $this->assertStringNotContainsString('shared_ip', json_encode($rows));
    }
}
