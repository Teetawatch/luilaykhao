<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ScheduleStaffAssignment;
use App\Models\StaffApplication;
use App\Models\StaffStrike;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\StaffDropoutService;
use App\Services\StaffTrustService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * หลังบ้าน "ทีมสตาฟ" ของกระดานงาน — สถานะขาประจำ (ให้/ถอนเอง) ใบเตือน บันทึกไม่มา
 * และคำขอ "ไปไม่ได้" หลังเส้นตายถอนตัว (เอาออก ± ใบเตือน / ขอให้ไปตามเดิม)
 */
class AdminStaffTeamController extends Controller
{
    use ApiResponse;

    public function __construct(
        private StaffTrustService $trust,
        private StaffDropoutService $dropouts,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        try {
            $users = User::role('staff')
                ->when($data['q'] ?? null, fn ($q, $term) => $q->where(fn ($inner) => $inner
                    ->where('name', 'like', '%'.$term.'%')
                    ->orWhere('nickname', 'like', '%'.$term.'%')
                    ->orWhere('phone', 'like', '%'.$term.'%')))
                ->orderBy('name')
                ->limit(300)
                ->get();
        } catch (\Throwable) {
            $users = collect();
        }

        $statuses = $this->trust->statuses($users);
        $freelance = StaffApplication::where('status', StaffApplication::STATUS_APPROVED)
            ->whereIn('user_id', $users->modelKeys())
            ->pluck('user_id')
            ->flip();

        $rows = $users->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'nickname' => $u->nickname,
            'phone' => $u->phone,
            'avatar_url' => $u->avatar_url,
            'freelance' => $freelance->has($u->id),
            'paid_outside' => (bool) $u->staff_paid_outside,
            ...$statuses[$u->id],
        ])
            // ต้องดูก่อน: ถูกงด/มีใบเตือน แล้วขาประจำ แล้วตามชื่อ
            ->sortBy(fn ($r) => [$r['suspended'] ? 0 : ($r['active_points'] > 0 ? 1 : ($r['trusted'] ? 2 : 3)), $r['name']])
            ->values();

        return $this->success($rows->all());
    }

    public function show(int $user): JsonResponse
    {
        return $this->success($this->detail(User::findOrFail($user)));
    }

    public function trust(Request $request, int $user): JsonResponse
    {
        $data = $request->validate(['mode' => ['required', Rule::in(['auto', 'grant', 'revoke'])]]);
        $target = User::findOrFail($user);
        $this->trust->setOverride($target, $data['mode']);

        return $this->success($this->detail($target->fresh()), match ($data['mode']) {
            'grant' => 'ให้เป็นขาประจำแล้ว',
            'revoke' => 'ถอนสถานะขาประจำแล้ว',
            default => 'กลับไปให้ระบบคำนวณเองแล้ว',
        });
    }

    public function noShow(Request $request, int $user): JsonResponse
    {
        $data = $request->validate([
            'schedule_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $target = User::findOrFail($user);

        try {
            $this->trust->markNoShow($target, TripSchedule::with('trip')->findOrFail($data['schedule_id']), $request->user(), $data['note'] ?? null);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->detail($target->fresh()), 'บันทึกไม่มาแล้ว — ให้ใบเตือน 2 แต้ม');
    }

    public function revokeStrike(Request $request, int $strike): JsonResponse
    {
        $row = StaffStrike::findOrFail($strike);

        try {
            $this->trust->revokeStrike($row, $request->user());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->detail(User::findOrFail($row->user_id)), 'ยกเลิกใบเตือนแล้ว');
    }

    public function dropRequests(): JsonResponse
    {
        return $this->success($this->dropouts->pendingRequests()
            ->map(fn (ScheduleStaffAssignment $a) => $this->dropouts->requestPayload($a))
            ->values()
            ->all());
    }

    public function releaseDrop(Request $request, int $assignment): JsonResponse
    {
        $data = $request->validate([
            'strike' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->dropouts->release(ScheduleStaffAssignment::findOrFail($assignment), $request->user(), (bool) $data['strike'], $data['note'] ?? null);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(null, $data['strike']
            ? 'เอาออกจากรอบแล้ว ให้ใบเตือน 1 แต้ม — ตำแหน่งบนกระดานเปิดรับใหม่แล้ว'
            : 'เอาออกจากรอบแล้ว (ไม่มีใบเตือน) — ตำแหน่งบนกระดานเปิดรับใหม่แล้ว');
    }

    public function keepDrop(Request $request, int $assignment): JsonResponse
    {
        $data = $request->validate(['message' => ['nullable', 'string', 'max:500']]);

        try {
            $this->dropouts->keep(ScheduleStaffAssignment::findOrFail($assignment), $data['message'] ?? null);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(null, 'แจ้งสตาฟให้ไปตามเดิมแล้ว');
    }

    private function detail(User $user): array
    {
        $strikes = StaffStrike::with('schedule.trip')
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(50)
            ->get();

        // รอบที่ออกไปแล้วใน 60 วัน — ให้เลือกตอนบันทึก "ไม่มา"
        $recent = TripSchedule::with('trip:id,title')
            ->whereHas('staff', fn ($q) => $q->where('users.id', $user->id))
            ->whereDate('departure_date', '<=', now('Asia/Bangkok')->toDateString())
            ->whereDate('departure_date', '>=', now('Asia/Bangkok')->subDays(60)->toDateString())
            ->orderByDesc('departure_date')
            ->get();

        $upcoming = TripSchedule::with('trip:id,title')
            ->whereHas('activeStaff', fn ($q) => $q->where('users.id', $user->id))
            ->notDeparted()
            ->orderBy('departure_date')
            ->get();

        $round = fn (TripSchedule $s) => [
            'id' => $s->id,
            'trip_title' => $s->trip?->title,
            'date_label' => $s->dateRangeLabelThai(),
        ];

        return [
            'id' => $user->id,
            'name' => $user->name,
            'nickname' => $user->nickname,
            'phone' => $user->phone,
            'avatar_url' => $user->avatar_url,
            'paid_outside' => (bool) $user->staff_paid_outside,
            'day_rate' => $user->staff_day_rate !== null ? (float) $user->staff_day_rate : null,
            ...$this->trust->status($user),
            'strikes' => $strikes->map(fn (StaffStrike $s) => $this->trust->strikePayload($s))->all(),
            'recent_rounds' => $recent->map($round)->all(),
            'upcoming_rounds' => $upcoming->map($round)->all(),
        ];
    }
}
