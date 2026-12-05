<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ScheduleStaffAssignment;
use App\Models\Setting;
use App\Models\SmartNotification;
use App\Models\StaffJobOpening;
use App\Models\StaffJobRequest;
use App\Models\StaffReview;
use App\Models\StaffStrike;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** กระดานงานเฟส 3 — ขาประจำกดรับทันที ถอนตัวก่อน/หลังเส้นตาย ใบเตือน งดรับงาน */
class StaffTrustDropoutTest extends TestCase
{
    use RefreshDatabase;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'operator', 'customer', 'staff'] as $role) {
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

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function staff(): User
    {
        $user = User::factory()->create(['nickname' => 'ชาย'.uniqid()]);
        $user->assignRole('staff');

        return $user;
    }

    /** ทำงานจบมาแล้ว N รอบ (รอบในอดีต) */
    private function veteran(int $jobs = 3): User
    {
        $user = $this->staff();
        for ($i = 0; $i < $jobs; $i++) {
            $past = $this->round(-30 - ($i * 7));
            ScheduleStaffAssignment::create(['schedule_id' => $past->id, 'user_id' => $user->id, 'released_at' => now()->subDays(20)]);
        }

        return $user;
    }

    private function review(User $staff, int $rating): void
    {
        $schedule = $this->round(-60);
        $reviewer = User::factory()->create();
        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $reviewer->id,
            'schedule_id' => $schedule->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'completed',
            'total_amount' => 2200,
            'paid_amount' => 2200,
            'payment_type' => 'full',
        ]);
        StaffReview::create([
            'booking_id' => $booking->id,
            'schedule_id' => $schedule->id,
            'reviewer_user_id' => $reviewer->id,
            'staff_user_id' => $staff->id,
            'rating' => $rating,
        ]);
    }

    private function opening(TripSchedule $schedule, array $overrides = [], ?User $admin = null): int
    {
        return $this->actingAs($admin ?? $this->admin())->postJson("/api/v1/admin/schedules/{$schedule->id}/staff-jobs", array_merge([
            'position' => 'leader',
            'slots' => 1,
            'pay_type' => 'flat',
            'pay_amount' => 2500,
        ], $overrides))->assertCreated()->json('data.id');
    }

    private function settings(array $values): void
    {
        $stored = Setting::get(SiteSettings::KEY, []);
        Setting::put(SiteSettings::KEY, array_merge(is_array($stored) ? $stored : [], $values));
    }

    public function test_veteran_is_trusted_and_claims_instantly(): void
    {
        $admin = $this->admin();
        $vet = $this->veteran();
        $schedule = $this->round(30);
        $openingId = $this->opening($schedule, [], $admin);

        $board = $this->actingAs($vet)->getJson('/api/v1/staff/jobs')->assertOk();
        $this->assertTrue($board->json('meta.standing.trusted'));
        $this->assertSame(3, $board->json('meta.standing.completed_jobs'));
        $this->assertTrue($board->json('data.0.can_claim'));

        $this->actingAs($vet)->postJson("/api/v1/staff/jobs/{$openingId}/claim")->assertCreated()
            ->assertJsonPath('data.my_request.status', 'confirmed');

        $this->assertTrue($schedule->activeStaff()->where('users.id', $vet->id)->exists());
        $this->assertSame(2500.0, (float) StaffJobRequest::where('user_id', $vet->id)->value('pay_total'));
        $this->assertSame('filled', StaffJobOpening::find($openingId)->status);
        $this->assertTrue(SmartNotification::where('user_id', $admin->id)->where('type', 'staff_job_claimed')->exists());
    }

    public function test_newcomer_and_admin_only_jobs_cannot_be_claimed(): void
    {
        $newcomer = $this->veteran(2);
        $vet = $this->veteran();
        $openingId = $this->opening($this->round(30));
        $pickOwn = $this->opening($this->round(40), ['instant_claim' => false]);

        $this->actingAs($newcomer)->getJson('/api/v1/staff/jobs')->assertJsonPath('meta.standing.jobs_needed', 1)
            ->assertJsonPath('data.0.can_claim', false)
            ->assertJsonPath('data.0.can_request', true);
        $this->actingAs($newcomer)->postJson("/api/v1/staff/jobs/{$openingId}/claim")->assertStatus(422);
        $this->actingAs($vet)->postJson("/api/v1/staff/jobs/{$pickOwn}/claim")->assertStatus(422);
        $this->assertSame(0, StaffJobRequest::where('status', 'confirmed')->count());
    }

    public function test_low_rating_blocks_trust_until_admin_grants_and_strike_beats_grant(): void
    {
        $admin = $this->admin();
        $vet = $this->veteran();
        foreach ([3, 4, 4] as $rating) {
            $this->review($vet, $rating);
        }

        $this->actingAs($vet)->getJson('/api/v1/staff/standing')->assertOk()
            ->assertJsonPath('data.standing.trusted', false)
            ->assertJsonPath('data.rules.drop_cutoff_days', 7);

        $this->actingAs($admin)->putJson("/api/v1/admin/staff-team/{$vet->id}/trust", ['mode' => 'grant'])->assertOk()
            ->assertJsonPath('data.trusted', true)
            ->assertJsonPath('data.source', 'granted');
        $this->assertTrue(SmartNotification::where('user_id', $vet->id)->where('type', 'staff_trusted_granted')->exists());

        $past = $this->round(-5);
        ScheduleStaffAssignment::create(['schedule_id' => $past->id, 'user_id' => $vet->id]);
        $this->actingAs($admin)->postJson("/api/v1/admin/staff-team/{$vet->id}/no-show", ['schedule_id' => $past->id])->assertOk()
            ->assertJsonPath('data.trusted', false)
            ->assertJsonPath('data.active_points', 2);
    }

    public function test_drop_before_cutoff_reopens_slot_and_tells_others(): void
    {
        $admin = $this->admin();
        $leaver = $this->staff();
        $other = $this->staff();
        $schedule = $this->round(20);
        $openingId = $this->opening($schedule, [], $admin);
        $this->actingAs($leaver)->postJson("/api/v1/staff/jobs/{$openingId}/request")->assertCreated();
        $req = StaffJobRequest::where('user_id', $leaver->id)->first();
        $this->actingAs($admin)->postJson("/api/v1/admin/staff-job-requests/{$req->id}/confirm")->assertOk();
        SmartNotification::query()->delete();

        $mine = $this->actingAs($leaver)->getJson('/api/v1/staff/schedules/my')->assertOk();
        $this->assertTrue($mine->json('data.schedules.0.drop.can_drop_self'));

        $this->actingAs($leaver)->postJson("/api/v1/staff/schedules/{$schedule->id}/drop")->assertOk()
            ->assertJsonPath('data.dropped', true);

        $this->assertFalse($schedule->activeStaff()->where('users.id', $leaver->id)->exists());
        $this->assertSame('dropped', $req->fresh()->status);
        $this->assertSame('open', StaffJobOpening::find($openingId)->status);
        $this->assertTrue(SmartNotification::where('user_id', $admin->id)->where('type', 'staff_job_dropped')->exists());
        $this->assertTrue(SmartNotification::where('user_id', $other->id)->where('type', 'staff_job_new')->exists());
        $this->assertFalse(SmartNotification::where('user_id', $leaver->id)->where('type', 'staff_job_new')->exists());
        $this->assertSame(0, StaffStrike::count());

        // ออกจากงานนี้แล้วขอกลับเองไม่ได้ — ต้องคุยกับทีมงาน
        $this->actingAs($leaver)->postJson("/api/v1/staff/jobs/{$openingId}/request")->assertStatus(422);
    }

    public function test_after_cutoff_needs_reason_then_admin_decides(): void
    {
        $admin = $this->admin();
        $staff = $this->veteran();
        $schedule = $this->round(5);
        ScheduleStaffAssignment::create(['schedule_id' => $schedule->id, 'user_id' => $staff->id]);

        $this->actingAs($staff)->postJson("/api/v1/staff/schedules/{$schedule->id}/drop")->assertStatus(422);
        $this->actingAs($staff)->postJson("/api/v1/staff/schedules/{$schedule->id}/drop", ['reason' => 'แม่ป่วยเข้าโรงพยาบาล'])->assertOk()
            ->assertJsonPath('data.requested', true);
        $this->assertTrue($schedule->activeStaff()->where('users.id', $staff->id)->exists());
        $this->assertTrue(SmartNotification::where('user_id', $admin->id)->where('type', 'staff_drop_request')->exists());

        $this->actingAs($admin)->getJson('/api/v1/admin/staff-jobs/summary')->assertJsonPath('data.drop_requests', 1);
        $list = $this->actingAs($admin)->getJson('/api/v1/admin/staff-drop-requests')->assertOk();
        $assignmentId = $list->json('data.0.id');
        $this->assertSame('แม่ป่วยเข้าโรงพยาบาล', $list->json('data.0.reason'));

        // ขอให้ไปตามเดิมก่อน แล้วสตาฟแจ้งใหม่ ทีมงานเอาออกพร้อมใบเตือน
        $this->actingAs($admin)->postJson("/api/v1/admin/staff-drop-requests/{$assignmentId}/keep", ['message' => 'หาคนแทนไม่ได้จริง ๆ'])->assertOk();
        $this->assertNull(ScheduleStaffAssignment::find($assignmentId)->drop_requested_at);
        $this->assertTrue(SmartNotification::where('user_id', $staff->id)->where('type', 'staff_drop_kept')->exists());

        $this->actingAs($staff)->postJson("/api/v1/staff/schedules/{$schedule->id}/drop", ['reason' => 'ติดงานด่วนที่บริษัท'])->assertOk();
        $this->actingAs($admin)->postJson("/api/v1/admin/staff-drop-requests/{$assignmentId}/release", ['strike' => true])->assertOk();

        $this->assertFalse($schedule->activeStaff()->where('users.id', $staff->id)->exists());
        $strike = StaffStrike::where('user_id', $staff->id)->first();
        $this->assertSame('late_drop', $strike->reason);
        $this->assertSame(1, $strike->points);
        $this->actingAs($staff)->getJson('/api/v1/staff/standing')->assertJsonPath('data.standing.trusted', false)
            ->assertJsonPath('data.standing.active_points', 1);
    }

    public function test_staff_can_cancel_their_drop_request(): void
    {
        $staff = $this->staff();
        $schedule = $this->round(3);
        ScheduleStaffAssignment::create(['schedule_id' => $schedule->id, 'user_id' => $staff->id]);
        $this->actingAs($staff)->postJson("/api/v1/staff/schedules/{$schedule->id}/drop", ['reason' => 'ยังไม่แน่ใจว่าลางานได้'])->assertOk();
        $this->actingAs($staff)->postJson("/api/v1/staff/schedules/{$schedule->id}/drop", ['reason' => 'ซ้ำอีกที'])->assertStatus(422);

        $this->actingAs($staff)->postJson("/api/v1/staff/schedules/{$schedule->id}/drop/cancel")->assertOk();
        $this->assertNull(ScheduleStaffAssignment::where('user_id', $staff->id)->value('drop_requested_at'));
    }

    public function test_cutoff_days_come_from_settings(): void
    {
        $staff = $this->staff();
        $schedule = $this->round(5);
        ScheduleStaffAssignment::create(['schedule_id' => $schedule->id, 'user_id' => $staff->id]);
        $this->settings(['staff_drop_cutoff_days' => 3]);

        $this->actingAs($staff)->postJson("/api/v1/staff/schedules/{$schedule->id}/drop")->assertOk()
            ->assertJsonPath('data.dropped', true);
    }

    public function test_three_points_suspend_board_until_strike_revoked(): void
    {
        $admin = $this->admin();
        $staff = $this->staff();
        $openingId = $this->opening($this->round(30), [], $admin);
        foreach ([-3, -10] as $days) {
            $past = $this->round($days, 1);
            ScheduleStaffAssignment::create(['schedule_id' => $past->id, 'user_id' => $staff->id]);
            if ($days === -3) {
                $this->actingAs($admin)->postJson("/api/v1/admin/staff-team/{$staff->id}/no-show", ['schedule_id' => $past->id])->assertOk();
                $this->actingAs($admin)->postJson("/api/v1/admin/staff-team/{$staff->id}/no-show", ['schedule_id' => $past->id])->assertStatus(422);
            }
        }
        $late = $this->round(4);
        ScheduleStaffAssignment::create(['schedule_id' => $late->id, 'user_id' => $staff->id]);
        $this->actingAs($staff)->postJson("/api/v1/staff/schedules/{$late->id}/drop", ['reason' => 'ติดสอบที่มหาวิทยาลัย'])->assertOk();
        $assignmentId = ScheduleStaffAssignment::where('schedule_id', $late->id)->value('id');
        $this->actingAs($admin)->postJson("/api/v1/admin/staff-drop-requests/{$assignmentId}/release", ['strike' => true])->assertOk();

        $this->actingAs($staff)->getJson('/api/v1/staff/standing')->assertJsonPath('data.standing.suspended', true);
        $this->actingAs($staff)->postJson("/api/v1/staff/jobs/{$openingId}/request")->assertStatus(422);

        $strike = StaffStrike::where('reason', 'late_drop')->first();
        $this->actingAs($admin)->postJson("/api/v1/admin/staff-strikes/{$strike->id}/revoke")->assertOk()
            ->assertJsonPath('data.suspended', false);
        $this->actingAs($staff)->postJson("/api/v1/staff/jobs/{$openingId}/request")->assertCreated();
    }

    public function test_admin_removing_board_staff_reopens_slot(): void
    {
        $admin = $this->admin();
        $vet = $this->veteran();
        $schedule = $this->round(30);
        $openingId = $this->opening($schedule, [], $admin);
        $this->actingAs($vet)->postJson("/api/v1/staff/jobs/{$openingId}/claim")->assertCreated();

        $this->actingAs($admin)->putJson("/api/v1/admin/schedules/{$schedule->id}/staff", ['staff_ids' => []])->assertOk();

        $this->assertSame('removed', StaffJobRequest::where('user_id', $vet->id)->value('status'));
        $this->assertSame('open', StaffJobOpening::find($openingId)->status);
    }

    public function test_admin_team_list_and_settings_save(): void
    {
        $admin = $this->admin();
        $this->veteran();
        $this->staff();

        $rows = $this->actingAs($admin)->getJson('/api/v1/admin/staff-team')->assertOk()->json('data');
        $this->assertCount(2, $rows);
        $this->assertTrue(collect($rows)->firstWhere('completed_jobs', 3)['trusted']);

        $current = $this->actingAs($admin)->getJson('/api/v1/admin/settings/site')->json('data.settings');
        $this->actingAs($admin)->putJson('/api/v1/admin/settings/site', array_merge($current, ['staff_drop_cutoff_days' => 10]))->assertOk();
        $this->assertSame(10, SiteSettings::int('staff_drop_cutoff_days'));
        $this->assertSame(4.5, (float) SiteSettings::get('staff_trusted_min_rating'));
    }
}
