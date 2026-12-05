<?php

namespace Tests\Feature;

use App\Models\ScheduleExpense;
use App\Models\ScheduleStaffAssignment;
use App\Models\Setting;
use App\Models\StaffEarning;
use App\Models\StaffJobOpening;
use App\Models\StaffJobRequest;
use App\Models\StaffPayout;
use App\Models\StaffStrike;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\ScheduleFinanceService;
use App\Services\StaffPayService;
use App\Support\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** ค่าตอบแทนสตาฟ (เฟส 4) — สร้างรายได้หลังทริปจบ อนุมัติ กำหนดจ่าย โอน หัก ณ ที่จ่าย 50 ทวิ */
class StaffPayTest extends TestCase
{
    use RefreshDatabase;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'operator', 'customer', 'staff', 'finance'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $this->trip = Trip::create([
            'title' => 'เดินป่าดอยหลวงเชียงดาว',
            'slug' => 'trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เชียงใหม่',
            'region' => 'north',
            'difficulty' => 'easy',
            'duration_days' => 3,
            'max_participants' => 12,
            'price_per_person' => 3500,
            'status' => 'active',
        ]);
    }

    private function round(int $daysAhead, int $length = 3): TripSchedule
    {
        return TripSchedule::create([
            'trip_id' => $this->trip->id,
            'departure_date' => now('Asia/Bangkok')->addDays($daysAhead)->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDays($daysAhead + $length - 1)->toDateString(),
            'total_seats' => 12,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
    }

    private function user(string $role, array $attrs = []): User
    {
        $user = User::factory()->create($attrs);
        $user->assignRole($role);

        return $user;
    }

    private function assign(TripSchedule $schedule, User $user): void
    {
        ScheduleStaffAssignment::create(['schedule_id' => $schedule->id, 'user_id' => $user->id]);
    }

    /** งานจากกระดานที่ยืนยันแล้ว พร้อมยอดที่บันทึกไว้ */
    private function boardJob(TripSchedule $schedule, User $user, float $total, int $days): void
    {
        $opening = StaffJobOpening::create([
            'schedule_id' => $schedule->id,
            'position' => 'leader',
            'slots' => 1,
            'pay_type' => 'per_day',
            'pay_amount' => 999,
            'status' => 'filled',
        ]);
        StaffJobRequest::create([
            'opening_id' => $opening->id,
            'user_id' => $user->id,
            'status' => StaffJobRequest::STATUS_CONFIRMED,
            'pay_total' => $total,
            'pay_days' => $days,
        ]);
    }

    public function test_ended_round_creates_earnings_from_board_snapshot_and_day_rate(): void
    {
        $schedule = $this->round(-5); // จบไปแล้ว 3 วัน
        $board = $this->user('staff');
        $manual = $this->user('staff', ['staff_day_rate' => 800]);
        $noRate = $this->user('staff');
        $salaried = $this->user('staff', ['staff_day_rate' => 1000, 'staff_paid_outside' => true]);
        foreach ([$board, $manual, $noRate, $salaried] as $u) {
            $this->assign($schedule, $u);
        }
        $this->boardJob($schedule, $board, 3600, 3);
        // รอบที่ยังไม่จบ และรอบที่จบเก่ากว่า 30 วัน ไม่สร้าง
        $this->assign($this->round(2), $manual);
        $this->assign($this->round(-40), $manual);

        $created = app(StaffPayService::class)->syncEnded();
        $this->assertSame(3, $created);
        $this->assertSame(0, app(StaffPayService::class)->syncEnded(), 'เรียกซ้ำต้องไม่สร้างซ้ำ');

        $b = StaffEarning::where('user_id', $board->id)->sole();
        $this->assertSame(StaffEarning::SOURCE_BOARD, $b->source);
        $this->assertSame(3600.0, $b->amount());
        $m = StaffEarning::where('user_id', $manual->id)->sole();
        $this->assertSame(StaffEarning::SOURCE_MANUAL, $m->source);
        $this->assertSame(2400.0, $m->amount());
        $this->assertSame(0.0, StaffEarning::where('user_id', $noRate->id)->sole()->amount());
        $this->assertFalse(StaffEarning::where('user_id', $salaried->id)->exists());
    }

    public function test_approve_requires_amount_and_due_date_follows_payout_mode(): void
    {
        $schedule = $this->round(-5);
        $a = $this->user('staff', ['staff_day_rate' => 500]);
        $zero = $this->user('staff');
        $this->assign($schedule, $a);
        $this->assign($schedule, $zero);
        app(StaffPayService::class)->syncEnded();
        $admin = $this->user('admin');
        $ea = StaffEarning::where('user_id', $a->id)->sole();
        $ez = StaffEarning::where('user_id', $zero->id)->sole();

        $this->actingAs($admin)->postJson('/api/v1/admin/staff-earnings/approve', ['ids' => [$ea->id, $ez->id]])
            ->assertStatus(422);

        // ใส่ยอดให้คนที่ไม่มีเรต แล้วอนุมัติได้
        $this->actingAs($admin)->putJson("/api/v1/admin/staff-earnings/{$ez->id}", ['base_amount' => 1500])->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00', 'Asia/Bangkok'));
        $this->actingAs($admin)->postJson('/api/v1/admin/staff-earnings/approve', ['ids' => [$ea->id]])->assertOk();
        $this->assertSame('2026-12-03', $ea->fresh()->due_on->toDateString(), 'จ่ายทีละทริป = ถึงกำหนดทันที');

        Setting::put(SiteSettings::KEY, array_merge(SiteSettings::all(), ['staff_payout_mode' => 'semi_monthly']));
        $this->actingAs($admin)->postJson('/api/v1/admin/staff-earnings/approve', ['ids' => [$ez->id]])->assertOk();
        $this->assertSame('2026-12-15', $ez->fresh()->due_on->toDateString(), 'รวมจ่ายเดือนละ 2 ครั้ง = วันที่ 15');
        $this->assertSame('2026-12-31', app(StaffPayService::class)->dueDate(Carbon::parse('2026-12-16')));
        Carbon::setTestNow();
    }

    public function test_board_base_is_locked_but_adjustment_needs_a_note(): void
    {
        $schedule = $this->round(-5);
        $u = $this->user('staff');
        $this->assign($schedule, $u);
        $this->boardJob($schedule, $u, 3000, 3);
        app(StaffPayService::class)->syncEnded();
        $e = StaffEarning::sole();
        $admin = $this->user('admin');

        $this->actingAs($admin)->putJson("/api/v1/admin/staff-earnings/{$e->id}", ['base_amount' => 5000])->assertStatus(422);
        $this->actingAs($admin)->putJson("/api/v1/admin/staff-earnings/{$e->id}", ['adjustment' => 300])->assertStatus(422);
        $this->actingAs($admin)->putJson("/api/v1/admin/staff-earnings/{$e->id}", ['adjustment' => 300, 'adjustment_note' => 'ค่าล่วงเวลา'])
            ->assertOk()
            ->assertJsonPath('data.amount', 3300);
    }

    public function test_payout_withholds_three_percent_and_issues_certificate(): void
    {
        // ค่าตั้งต้นไม่หัก (ผู้ประกอบการบุคคลธรรมดา) — นิติบุคคลตั้ง 3% เอง
        Setting::put(SiteSettings::KEY, array_merge(SiteSettings::all(), ['staff_withholding_percent' => 3]));
        $u = $this->user('staff', ['staff_day_rate' => 1000, 'id_card' => '1103700000001']);
        $u->forceFill(['staff_payout_account' => ['bank' => 'กสิกรไทย', 'number' => '1234567890', 'name' => 'นายชาย ใจดี', 'promptpay' => '', 'address' => 'เชียงใหม่']])->save();
        foreach ([-5, -10] as $d) {
            $this->assign($s = $this->round($d), $u);
        }
        $pay = app(StaffPayService::class);
        $pay->syncEnded();
        $admin = $this->user('admin');
        $pay->approve(StaffEarning::pluck('id')->all(), $admin);

        $this->actingAs($admin)->postJson("/api/v1/admin/staff-pay/payees/{$u->id}/payouts", ['reference' => 'KBANK-1'])
            ->assertOk()
            ->assertJsonPath('data.gross_amount', 6000)
            ->assertJsonPath('data.withholding_amount', 180)
            ->assertJsonPath('data.net_amount', 5820);

        $payout = StaffPayout::sole();
        $this->assertSame((now('Asia/Bangkok')->year + 543).'/0001', $payout->certificate_no);
        $this->assertSame(2, StaffEarning::where('status', StaffEarning::STATUS_PAID)->where('payout_id', $payout->id)->count());
        $this->assertDatabaseHas('smart_notifications', ['user_id' => $u->id, 'type' => 'staff_payout']);

        // สตาฟเห็นรายได้ + ขอลิงก์ 50 ทวิ ของตัวเองได้ ลิงก์ลงนามเปิดหน้าได้ ไม่ลงนาม = 403
        $this->actingAs($u)->getJson('/api/v1/staff/earnings')
            ->assertOk()
            ->assertJsonPath('data.payouts.0.net_amount', 5820)
            ->assertJsonPath('data.account.number_masked', '••••••7890');
        $url = $this->actingAs($u)->getJson("/api/v1/staff/payouts/{$payout->id}/certificate")->assertOk()->json('data.url');
        $this->get($url)->assertOk()->assertSee('50 ทวิ')->assertSee('1 1037 00000 00 1')->assertSee('180.00');
        $this->get('/staff/tax-certificate/'.$payout->id)->assertForbidden();

        // คนอื่นขอลิงก์ของการโอนนี้ไม่ได้
        $other = $this->user('staff');
        $this->actingAs($other)->getJson("/api/v1/staff/payouts/{$payout->id}/certificate")->assertNotFound();
    }

    public function test_default_pays_in_full_without_certificate(): void
    {
        $this->assertSame(0, (int) SiteSettings::get('staff_withholding_percent'));
        $u = $this->user('staff', ['staff_day_rate' => 2000]);
        $this->assign($this->round(-5), $u);
        $pay = app(StaffPayService::class);
        $pay->syncEnded();
        $pay->approve(StaffEarning::pluck('id')->all(), $admin = $this->user('admin'));

        $payout = $pay->payout($u, $admin, []);
        $this->assertSame(6000.0, (float) $payout->net_amount);
        $this->assertSame(0.0, (float) $payout->withholding_amount);
        $this->assertNull($payout->certificate_no);
    }

    public function test_small_payout_is_not_withheld(): void
    {
        $u = $this->user('staff', ['staff_day_rate' => 300]);
        $this->assign($this->round(-5, 1), $u);
        $pay = app(StaffPayService::class);
        $pay->syncEnded();
        $pay->approve(StaffEarning::pluck('id')->all(), $admin = $this->user('admin'));

        $payout = $pay->payout($u, $admin, []);
        $this->assertSame(0.0, (float) $payout->withholding_amount);
        $this->assertNull($payout->certificate_no);
        $this->assertSame(300.0, (float) $payout->net_amount);
    }

    public function test_operator_without_finance_cannot_approve_or_pay(): void
    {
        $u = $this->user('staff', ['staff_day_rate' => 500]);
        $this->assign($this->round(-5), $u);
        app(StaffPayService::class)->syncEnded();
        $operator = $this->user('operator');

        $this->actingAs($operator)->getJson('/api/v1/admin/staff-pay')->assertOk()->assertJsonCount(1, 'data.awaiting');
        $this->actingAs($operator)->postJson('/api/v1/admin/staff-earnings/approve', ['ids' => StaffEarning::pluck('id')->all()])->assertForbidden();
        $this->actingAs($operator)->postJson("/api/v1/admin/staff-pay/payees/{$u->id}/payouts")->assertForbidden();

        $operator->assignRole('finance');
        $this->actingAs($operator->fresh())->postJson('/api/v1/admin/staff-earnings/approve', ['ids' => StaffEarning::pluck('id')->all()])->assertOk();
    }

    public function test_no_show_voids_earning_and_revoking_restores_it(): void
    {
        $u = $this->user('staff', ['staff_day_rate' => 500]);
        $schedule = $this->round(-5);
        $this->assign($schedule, $u);
        app(StaffPayService::class)->syncEnded();
        $admin = $this->user('admin');

        $this->actingAs($admin)->postJson("/api/v1/admin/staff-team/{$u->id}/no-show", ['schedule_id' => $schedule->id])->assertOk();
        $this->assertSame(StaffEarning::STATUS_VOID, StaffEarning::sole()->status);

        $strikeId = StaffStrike::sole()->id;
        $this->actingAs($admin)->postJson("/api/v1/admin/staff-strikes/{$strikeId}/revoke")->assertOk();
        $this->assertSame(StaffEarning::STATUS_AWAITING, StaffEarning::sole()->status);
    }

    public function test_paid_outside_voids_unpaid_and_finance_uses_real_amounts(): void
    {
        $board = $this->user('staff', ['staff_day_rate' => 100]);
        $salaried = $this->user('staff', ['staff_day_rate' => 700]);
        $schedule = $this->round(-5);
        $this->assign($schedule, $board);
        $this->assign($schedule, $salaried);
        $this->boardJob($schedule, $board, 4000, 3);
        app(StaffPayService::class)->syncEnded();
        $admin = $this->user('admin');

        $this->actingAs($admin)->putJson("/api/v1/admin/staff-team/{$salaried->id}/paid-outside", ['paid_outside' => true])
            ->assertOk()
            ->assertJsonPath('data.paid_outside', true);
        $this->assertSame(StaffEarning::STATUS_VOID, StaffEarning::where('user_id', $salaried->id)->sole()->status);

        // ลงค่าตอบแทนในงบรอบ: งานกระดานใช้ยอดจริง 4,000 (ไม่ใช่เรต 100×3), คนจ่ายนอกระบบไม่ลง
        app(ScheduleFinanceService::class)->applyStaffCost($schedule->fresh(), $admin);
        $rows = ScheduleExpense::where('schedule_id', $schedule->id)->where('category', 'staff')->get();
        $this->assertCount(1, $rows);
        $this->assertSame(4000.0, (float) $rows->first()->amount);
    }

    public function test_staff_saves_payout_account_and_sees_upcoming_estimate(): void
    {
        $u = $this->user('staff', ['staff_day_rate' => 900]);
        $upcoming = $this->round(5);
        $this->assign($upcoming, $u);

        $this->actingAs($u)->putJson('/api/v1/staff/payout-account', ['name' => 'นายชาย', 'bank' => 'SCB'])->assertStatus(422);
        $this->actingAs($u)->putJson('/api/v1/staff/payout-account', ['name' => 'นายชาย', 'promptpay' => '081-234-5678'])
            ->assertOk()
            ->assertJsonPath('data.account.promptpay_masked', '••••••5678');
        $this->assertSame('0812345678', $u->fresh()->staff_payout_account['promptpay']);
        $this->assertArrayNotHasKey('staff_payout_account', $u->fresh()->toArray());

        $this->actingAs($u)->getJson('/api/v1/staff/earnings')
            ->assertOk()
            ->assertJsonPath('data.upcoming.0.estimate', 2700)
            ->assertJsonPath('data.payout_mode', 'per_trip');

        $customer = $this->user('customer');
        $this->actingAs($customer)->getJson('/api/v1/staff/earnings')->assertForbidden();
    }
}
