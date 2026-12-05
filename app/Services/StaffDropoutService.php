<?php

namespace App\Services;

use App\Models\ScheduleStaffAssignment;
use App\Models\StaffJobRequest;
use App\Models\StaffStrike;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\SiteSettings;
use App\Support\StaffTeamNotifier;
use App\Support\ThaiDate;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ถอนตัวจากงาน — ใช้กับทุกงานที่สตาฟได้รับ ทั้งจากกระดานงานและที่แอดมินใส่ชื่อให้
 *
 * ก่อนเส้นตาย (staff_drop_cutoff_days วันก่อนออกเดินทาง, ค่าตั้งต้น 7): ถอนเองได้ ไม่มีโทษ
 * ชื่อออกจากรอบทันที ตำแหน่งบนกระดานกลับมาเปิดรับเอง (StaffAssignmentService::remove)
 * หลังเส้นตาย: ถอนเองไม่ได้ — แจ้ง "ไปไม่ได้" พร้อมเหตุผล ทีมงานตัดสินว่าเอาออก (ให้ใบเตือน
 * หรือไม่ — ป่วย/เหตุในครอบครัวไม่ควรโดน) หรือขอให้ไปตามเดิม
 */
class StaffDropoutService
{
    public function __construct(
        private StaffAssignmentService $assignments,
        private StaffTrustService $trust,
    ) {}

    public static function cutoffDays(): int
    {
        return max(0, SiteSettings::int('staff_drop_cutoff_days'));
    }

    /** เส้นตาย = เที่ยงคืนต้นวัน "N วันก่อนออกเดินทาง" (เวลาไทย) ถอนเองได้ถึงสิ้นวันก่อนหน้านั้น */
    public function cutoffAt(TripSchedule $schedule): ?CarbonInterface
    {
        if (! $schedule->departure_date) {
            return null;
        }

        return Carbon::parse($schedule->departure_date->toDateString(), 'Asia/Bangkok')
            ->startOfDay()
            ->subDays(self::cutoffDays());
    }

    public function canDropSelf(TripSchedule $schedule): bool
    {
        $cutoff = $this->cutoffAt($schedule);

        return $cutoff !== null && now('Asia/Bangkok')->lt($cutoff);
    }

    /** สถานะการถอนตัวของสตาฟคนนี้ในรอบนี้ — แนบไปกับตารางงาน (staff/schedules/my) */
    public function infoFor(TripSchedule $schedule, ?ScheduleStaffAssignment $assignment): array
    {
        $cutoff = $this->cutoffAt($schedule);
        $departed = $schedule->hasDeparted();

        return [
            'can_drop_self' => ! $departed && $this->canDropSelf($schedule),
            'can_request' => ! $departed && ! $this->canDropSelf($schedule),
            'self_drop_until' => $cutoff?->copy()->subDay()->toDateString(),
            'self_drop_until_label' => $cutoff ? ThaiDate::short($cutoff->copy()->subDay()) : null,
            'cutoff_days' => self::cutoffDays(),
            'requested_at' => $assignment?->drop_requested_at?->toISOString(),
            'request_reason' => $assignment?->drop_reason,
        ];
    }

    /**
     * สตาฟกดถอนตัว — ก่อนเส้นตายออกทันที หลังเส้นตายกลายเป็นคำขอให้ทีมงานตัดสิน
     *
     * @return array{dropped: bool, requested: bool}
     */
    public function drop(User $user, TripSchedule $schedule, ?string $reason): array
    {
        $assignment = $this->activeAssignment($user, $schedule);
        if ($schedule->hasDeparted()) {
            throw new \Exception('รอบนี้ออกเดินทางแล้ว ติดต่อทีมงานโดยตรง');
        }

        $reason = trim((string) $reason) ?: null;
        $label = ($schedule->trip?->title ?? '').' '.$schedule->dateRangeLabelThai();
        $who = $user->nickname ?: $user->name;

        if ($this->canDropSelf($schedule)) {
            $this->assignments->remove($schedule, [$user->id], StaffJobRequest::STATUS_DROPPED);
            StaffTeamNotifier::notify(
                'staff_job_dropped',
                'สตาฟถอนตัวจากงาน',
                "{$who} ถอนตัวจาก {$label}".($reason ? " — {$reason}" : '').' (ตำแหน่งบนกระดานงานเปิดรับใหม่แล้ว)',
                ['schedule_id' => $schedule->id],
            );

            return ['dropped' => true, 'requested' => false];
        }

        if ($assignment->drop_requested_at) {
            throw new \Exception('แจ้งทีมงานไว้แล้ว รอทีมงานติดต่อกลับ');
        }
        if ($reason === null || mb_strlen($reason) < 5) {
            throw new \Exception('เลยเส้นตายถอนตัวแล้ว — กรุณาบอกเหตุผลให้ทีมงาน');
        }

        $assignment->update(['drop_requested_at' => now(), 'drop_reason' => mb_substr($reason, 0, 500)]);
        StaffTeamNotifier::notify(
            'staff_drop_request',
            '⚠️ สตาฟแจ้งไปไม่ได้',
            "{$who} แจ้งว่าไปไม่ได้ · {$label} — {$reason}",
            ['schedule_id' => $schedule->id],
        );

        return ['dropped' => false, 'requested' => true];
    }

    /** สตาฟเปลี่ยนใจ ไปได้แล้ว — ถอนคำขอ "ไปไม่ได้" */
    public function cancelRequest(User $user, TripSchedule $schedule): void
    {
        $assignment = $this->activeAssignment($user, $schedule);
        if (! $assignment->drop_requested_at) {
            throw new \Exception('ไม่มีคำขอที่รออยู่');
        }
        $assignment->update(['drop_requested_at' => null, 'drop_reason' => null]);

        StaffTeamNotifier::notify(
            'staff_drop_request_cancelled',
            'สตาฟไปได้ตามเดิม',
            ($user->nickname ?: $user->name).' ยกเลิกคำขอไปไม่ได้ · '.($schedule->trip?->title ?? '').' '.$schedule->dateRangeLabelThai(),
            ['schedule_id' => $schedule->id],
        );
    }

    // ── แอดมิน ──────────────────────────────────────────────────────

    /** @return Collection<int, ScheduleStaffAssignment> */
    public function pendingRequests(): Collection
    {
        return ScheduleStaffAssignment::with(['user', 'schedule.trip'])
            ->whereNull('released_at')
            ->whereNotNull('drop_requested_at')
            ->orderBy('drop_requested_at')
            ->get();
    }

    /** เอาออกตามคำขอ — ให้ใบเตือน "ถอนตัวหลังเส้นตาย" หรือไม่ก็ได้ */
    public function release(ScheduleStaffAssignment $assignment, User $admin, bool $strike, ?string $note): void
    {
        $assignment = $this->pending($assignment);
        $schedule = $assignment->schedule;
        $user = $assignment->user;

        $this->assignments->remove($schedule, [$user->id], StaffJobRequest::STATUS_DROPPED);
        if ($strike) {
            $this->trust->addStrike($user, StaffStrike::REASON_LATE_DROP, $schedule, $admin, $note);
        }

        StaffTeamNotifier::toStaff(
            $user->id,
            'staff_drop_released',
            'ทีมงานรับทราบแล้ว',
            'เอาชื่อคุณออกจาก '.($schedule->trip?->title ?? '').' '.$schedule->dateRangeLabelThai().' แล้ว'
                .($strike ? '' : ' (ไม่มีใบเตือน)'),
            ['schedule_id' => (string) $schedule->id, 'route' => 'staff_jobs'],
        );
    }

    /** ขอให้ไปตามเดิม — ล้างคำขอ แจ้งสตาฟพร้อมข้อความ */
    public function keep(ScheduleStaffAssignment $assignment, ?string $message): void
    {
        $assignment = $this->pending($assignment);
        $assignment->update(['drop_requested_at' => null, 'drop_reason' => null]);
        $schedule = $assignment->schedule;

        StaffTeamNotifier::toStaff(
            $assignment->user_id,
            'staff_drop_kept',
            'ทีมงานขอให้ไปตามเดิม',
            ($schedule->trip?->title ?? '').' '.$schedule->dateRangeLabelThai()
                .((trim((string) $message) !== '') ? ' — '.trim($message) : ' — ติดต่อทีมงานถ้ายังไปไม่ได้จริง ๆ'),
            ['schedule_id' => (string) $schedule->id, 'route' => 'staff_assignment'],
        );
    }

    public function requestPayload(ScheduleStaffAssignment $a): array
    {
        $status = $a->user ? $this->trust->status($a->user) : null;

        return [
            'id' => $a->id,
            'requested_at' => $a->drop_requested_at?->toISOString(),
            'reason' => $a->drop_reason,
            'user' => $a->user ? [
                'id' => $a->user->id,
                'name' => $a->user->name,
                'nickname' => $a->user->nickname,
                'phone' => $a->user->phone,
                'avatar_url' => $a->user->avatar_url,
                'active_points' => $status['active_points'] ?? 0,
            ] : null,
            'schedule' => $a->schedule ? [
                'id' => $a->schedule->id,
                'trip_title' => $a->schedule->trip?->title,
                'date_label' => $a->schedule->dateRangeLabelThai(),
                'departure_date' => $a->schedule->departure_date?->toDateString(),
            ] : null,
        ];
    }

    private function activeAssignment(User $user, TripSchedule $schedule): ScheduleStaffAssignment
    {
        $assignment = ScheduleStaffAssignment::where('schedule_id', $schedule->id)
            ->where('user_id', $user->id)
            ->whereNull('released_at')
            ->first();
        if (! $assignment) {
            throw new \Exception('คุณไม่ได้อยู่ในทีมของรอบนี้');
        }

        return $assignment;
    }

    private function pending(ScheduleStaffAssignment $assignment): ScheduleStaffAssignment
    {
        $assignment = ScheduleStaffAssignment::with(['user', 'schedule.trip'])->findOrFail($assignment->id);
        if (! $assignment->drop_requested_at || $assignment->released_at) {
            throw new \Exception('คำขอนี้ถูกจัดการไปแล้ว');
        }

        return $assignment;
    }
}
