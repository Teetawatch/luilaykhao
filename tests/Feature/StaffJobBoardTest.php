<?php

namespace Tests\Feature;

use App\Models\ScheduleStaffAssignment;
use App\Models\SmartNotification;
use App\Models\StaffApplication;
use App\Models\StaffJobOpening;
use App\Models\StaffJobRequest;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffJobBoardTest extends TestCase
{
    use RefreshDatabase;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'operator', 'customer', 'staff'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $this->trip = $this->makeTrip('north');
    }

    private function makeTrip(?string $region): Trip
    {
        return Trip::create([
            'title' => 'เดินป่าดอยหลวงเชียงดาว',
            'slug' => 'trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เชียงใหม่',
            'region' => $region,
            'difficulty' => 'easy',
            'duration_days' => 3,
            'max_participants' => 12,
            'price_per_person' => 3500,
            'status' => 'active',
        ]);
    }

    private function round(array $overrides = [], ?Trip $trip = null): TripSchedule
    {
        return TripSchedule::create(array_merge([
            'trip_id' => ($trip ?? $this->trip)->id,
            'departure_date' => now()->addMonth()->toDateString(),
            'return_date' => now()->addMonth()->addDays(2)->toDateString(),
            'total_seats' => 12,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ], $overrides));
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function staff(?array $positions = null, ?array $regions = null, array $skills = []): User
    {
        $user = User::factory()->create(['nickname' => 'ชาย'.uniqid()]);
        $user->assignRole('staff');

        if ($positions !== null) {
            StaffApplication::create([
                'user_id' => $user->id,
                'status' => StaffApplication::STATUS_APPROVED,
                'full_name' => 'ฟรีแลนซ์ ทดสอบ',
                'phone' => '0812345678',
                'birth_date' => '1995-01-01',
                'positions' => $positions,
                'skills' => $skills,
                'regions' => $regions ?? [],
                'availability' => 'weekends',
                'experience' => 'นำเที่ยวมาหลายปี',
                'emergency_contact_name' => 'แม่',
                'emergency_contact_phone' => '0899999999',
                'consented_at' => now(),
                'submitted_at' => now(),
            ]);
        }

        return $user;
    }

    private function open(TripSchedule $schedule, array $overrides = [], ?User $admin = null)
    {
        return $this->actingAs($admin ?? $this->admin())->postJson("/api/v1/admin/schedules/{$schedule->id}/staff-jobs", array_merge([
            'position' => 'leader',
            'slots' => 1,
            'pay_type' => 'per_day',
            'pay_amount' => 1200,
            'required_skills' => ['first_aid'],
            'note' => 'ต้องเดินขึ้นดอยได้',
        ], $overrides));
    }

    private function requestJob(User $staff, int $openingId, ?string $note = null)
    {
        return $this->actingAs($staff)->postJson("/api/v1/staff/jobs/{$openingId}/request", ['note' => $note]);
    }

    public function test_opening_notifies_only_matching_staff(): void
    {
        $north = $this->staff(['leader'], ['north']);
        $south = $this->staff(['leader'], ['south']);
        $photographer = $this->staff(['photographer'], ['north']);
        $inHouse = $this->staff();
        $onRound = $this->staff();
        $schedule = $this->round();
        ScheduleStaffAssignment::create(['schedule_id' => $schedule->id, 'user_id' => $onRound->id]);

        $res = $this->open($schedule)->assertCreated();

        $this->assertSame(3600.0, (float) $res->json('data.pay_total'));
        $this->assertSame(3, $res->json('data.days'));
        $notified = SmartNotification::where('type', 'staff_job_new')->pluck('user_id')->all();
        $this->assertEqualsCanonicalizing([$north->id, $inHouse->id], $notified);
        $this->assertNotContains($south->id, $notified);
        $this->assertNotContains($photographer->id, $notified);
        $this->assertNotContains($onRound->id, $notified);
    }

    public function test_bangkok_trip_counts_as_central_and_international_matches_everyone(): void
    {
        $central = $this->staff(['leader'], ['central']);
        $north = $this->staff(['leader'], ['north']);

        $this->open($this->round([], $this->makeTrip('bangkok')))->assertCreated();
        $this->assertSame([$central->id], SmartNotification::where('type', 'staff_job_new')->pluck('user_id')->all());

        SmartNotification::query()->delete();
        $this->open($this->round([], $this->makeTrip(null)))->assertCreated();
        $this->assertEqualsCanonicalizing([$central->id, $north->id], SmartNotification::where('type', 'staff_job_new')->pluck('user_id')->all());
    }

    public function test_cannot_open_departed_or_cancelled_round(): void
    {
        $this->open($this->round(['departure_date' => now()->subDay()->toDateString(), 'return_date' => now()->addDay()->toDateString()]))
            ->assertStatus(422);
        $this->open($this->round(['status' => 'cancelled']))->assertStatus(422);
        $this->open($this->round(), ['position' => 'chef'])->assertStatus(422);
    }

    public function test_board_hides_customer_data_and_flags_match(): void
    {
        $staff = $this->staff(['photographer'], ['south']);
        $this->open($this->round())->assertCreated();

        $res = $this->actingAs($staff)->getJson('/api/v1/staff/jobs')->assertOk();

        $job = $res->json('data.0');
        $this->assertSame('หัวหน้าทริป', $job['position_label']);
        $this->assertFalse($job['matches_me']);
        $this->assertNull($job['my_request']);
        $this->assertArrayNotHasKey('bookings', $job);
        $this->assertArrayNotHasKey('passengers', $job['schedule']);

        $customer = User::factory()->create();
        $customer->assignRole('customer');
        $this->actingAs($customer)->getJson('/api/v1/staff/jobs')->assertForbidden();
    }

    public function test_request_then_confirm_joins_round_and_snapshots_pay(): void
    {
        $admin = $this->admin();
        $staff = $this->staff(['leader'], ['north'], ['first_aid']);
        $other = $this->staff(['leader'], ['north']);
        $schedule = $this->round();
        $openingId = $this->open($schedule, [], $admin)->json('data.id');

        $this->requestJob($staff, $openingId, 'เคยนำทริปนี้ 5 รอบ')->assertCreated()
            ->assertJsonPath('data.my_request.status', 'pending');
        $this->requestJob($staff, $openingId)->assertStatus(422);
        $this->requestJob($other, $openingId)->assertCreated();
        $this->assertSame(2, SmartNotification::where('type', 'staff_job_request')->where('user_id', $admin->id)->count());

        $detail = $this->actingAs($admin)->getJson("/api/v1/admin/staff-jobs/{$openingId}")->assertOk();
        $mine = collect($detail->json('data.requests'))->firstWhere('user.id', $staff->id);
        $this->assertTrue($mine['skills_match']);
        $this->assertFalse(collect($detail->json('data.requests'))->firstWhere('user.id', $other->id)['skills_match']);

        // ราคาเปลี่ยนหลังยืนยัน ไม่กระทบยอดที่บันทึกไว้แล้ว
        $this->actingAs($admin)->postJson("/api/v1/admin/staff-job-requests/{$mine['id']}/confirm")->assertOk()
            ->assertJsonPath('data.status', 'filled');
        $this->actingAs($admin)->putJson("/api/v1/admin/staff-jobs/{$openingId}", ['pay_amount' => 2000])->assertOk();

        $row = StaffJobRequest::find($mine['id']);
        $this->assertSame('confirmed', $row->status);
        $this->assertSame(3600.0, (float) $row->pay_total);
        $this->assertSame(3, $row->pay_days);
        $this->assertTrue($schedule->activeStaff()->where('users.id', $staff->id)->exists());

        // คนที่ยังรอได้แจ้งว่าเต็มแล้ว · คนได้งานได้ push ที่มีค่าตอบแทน ไม่ใช่ push มอบหมายงานทั่วไป
        $this->assertSame('declined', StaffJobRequest::where('user_id', $other->id)->value('status'));
        $this->assertTrue(SmartNotification::where('user_id', $other->id)->where('type', 'staff_job_declined')->exists());
        $push = SmartNotification::where('user_id', $staff->id)->where('type', 'staff_job_confirmed')->first();
        $this->assertStringContainsString('3,600', $push->body);
        $this->assertFalse(SmartNotification::where('user_id', $staff->id)->where('type', 'staff_assignment')->exists());
    }

    public function test_full_opening_and_slot_rules(): void
    {
        $admin = $this->admin();
        $a = $this->staff();
        $b = $this->staff();
        $openingId = $this->open($this->round(), ['slots' => 1], $admin)->json('data.id');
        $this->requestJob($a, $openingId)->assertCreated();
        $reqA = StaffJobRequest::where('user_id', $a->id)->first();
        $this->actingAs($admin)->postJson("/api/v1/admin/staff-job-requests/{$reqA->id}/confirm")->assertOk();

        $this->requestJob($b, $openingId)->assertStatus(422)->assertJsonPath('message', 'งานนี้ได้คนครบแล้ว');
        $this->actingAs($admin)->putJson("/api/v1/admin/staff-jobs/{$openingId}", ['slots' => 0])->assertStatus(422);

        // เพิ่มจำนวน = กลับมาเปิดรับ
        $this->actingAs($admin)->putJson("/api/v1/admin/staff-jobs/{$openingId}", ['slots' => 2])->assertOk()
            ->assertJsonPath('data.status', 'open');
        $this->requestJob($b, $openingId)->assertCreated();
    }

    public function test_date_conflict_blocks_request(): void
    {
        $staff = $this->staff();
        $busy = $this->round();
        ScheduleStaffAssignment::create(['schedule_id' => $busy->id, 'user_id' => $staff->id]);
        $overlapping = $this->round([
            'departure_date' => now()->addMonth()->addDays(2)->toDateString(),
            'return_date' => now()->addMonth()->addDays(4)->toDateString(),
        ], $this->makeTrip('north'));
        $openingId = $this->open($overlapping)->json('data.id');

        $board = $this->actingAs($staff)->getJson('/api/v1/staff/jobs')->assertOk();
        $this->assertSame($busy->id, $board->json('data.0.conflict.schedule_id'));
        $this->requestJob($staff, $openingId)->assertStatus(422);

        // คนที่อยู่ในรอบนั้นอยู่แล้วขอซ้ำไม่ได้
        $own = $this->open($busy)->json('data.id');
        $this->requestJob($staff, $own)->assertStatus(422)->assertJsonPath('message', 'คุณอยู่ในทีมของรอบนี้แล้ว');
    }

    public function test_withdraw_and_request_again(): void
    {
        $staff = $this->staff();
        $openingId = $this->open($this->round())->json('data.id');
        $this->requestJob($staff, $openingId)->assertCreated();
        $req = StaffJobRequest::where('user_id', $staff->id)->first();

        $this->actingAs($this->staff())->postJson("/api/v1/staff/job-requests/{$req->id}/withdraw")->assertNotFound();
        $this->actingAs($staff)->postJson("/api/v1/staff/job-requests/{$req->id}/withdraw")->assertOk()
            ->assertJsonPath('data.my_request.status', 'withdrawn');
        $this->requestJob($staff, $openingId)->assertCreated();
        $this->assertSame(1, StaffJobRequest::where('user_id', $staff->id)->count());
    }

    public function test_declined_request_cannot_be_resent_and_close_declines_pending(): void
    {
        $admin = $this->admin();
        $a = $this->staff();
        $b = $this->staff();
        $openingId = $this->open($this->round(), ['slots' => 3], $admin)->json('data.id');
        $this->requestJob($a, $openingId)->assertCreated();
        $this->requestJob($b, $openingId)->assertCreated();

        $reqA = StaffJobRequest::where('user_id', $a->id)->first();
        $this->actingAs($admin)->postJson("/api/v1/admin/staff-job-requests/{$reqA->id}/decline", ['reason' => 'ต้องการคนมีประสบการณ์ภาคเหนือ'])->assertOk();
        $this->requestJob($a, $openingId)->assertStatus(422);
        $this->assertStringContainsString('ต้องการคนมีประสบการณ์ภาคเหนือ', SmartNotification::where('user_id', $a->id)->where('type', 'staff_job_declined')->value('body'));

        $this->actingAs($admin)->postJson("/api/v1/admin/staff-jobs/{$openingId}/close")->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertSame('declined', StaffJobRequest::where('user_id', $b->id)->value('status'));
        $this->assertSame(StaffJobOpening::STATUS_CLOSED, StaffJobOpening::find($openingId)->status);

        $this->actingAs($admin)->postJson("/api/v1/admin/staff-jobs/{$openingId}/reopen")->assertOk()->assertJsonPath('data.status', 'open');
    }

    public function test_confirm_refuses_staff_who_lost_the_role(): void
    {
        $admin = $this->admin();
        $staff = $this->staff();
        $openingId = $this->open($this->round(), [], $admin)->json('data.id');
        $this->requestJob($staff, $openingId)->assertCreated();
        $staff->removeRole('staff');

        $req = StaffJobRequest::where('user_id', $staff->id)->first();
        $this->actingAs($admin)->postJson("/api/v1/admin/staff-job-requests/{$req->id}/confirm")->assertStatus(422);
        $this->assertSame('pending', $req->fresh()->status);
    }

    public function test_admin_summary_and_lists(): void
    {
        $admin = $this->admin();
        $openingId = $this->open($this->round(), [], $admin)->json('data.id');
        $this->requestJob($this->staff(), $openingId)->assertCreated();

        $this->actingAs($admin)->getJson('/api/v1/admin/staff-jobs/summary')->assertOk()->assertJsonPath('data.pending', 1);
        $this->actingAs($admin)->getJson('/api/v1/admin/staff-jobs')->assertOk()
            ->assertJsonPath('data.0.pending_count', 1)
            ->assertJsonPath('meta.options.positions.0.key', 'leader');
        $this->actingAs($admin)->getJson('/api/v1/admin/staff-jobs/schedules')->assertOk()
            ->assertJsonPath('data.0.open_jobs', 1);

        $this->actingAs($this->staff())->getJson('/api/v1/admin/staff-jobs')->assertForbidden();
    }
}
