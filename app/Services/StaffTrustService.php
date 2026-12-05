<?php

namespace App\Services;

use App\Models\ScheduleStaffAssignment;
use App\Models\StaffReview;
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
 * ขาประจำ + ใบเตือน (เฟส 3 ของระบบสตาฟฟรีแลนซ์)
 *
 * ขาประจำ = ทำงานจบมาแล้ว ≥ staff_trusted_min_jobs รอบ และรีวิวเฉลี่ย ≥ staff_trusted_min_rating
 * (นับคะแนนเมื่อมีรีวิว ≥ MIN_REVIEWS) และไม่มีใบเตือนที่ยังมีผล — แอดมินให้/ถอนเองได้
 * (users.staff_trusted_override) แต่ใบเตือนที่ยังมีผลชนะการให้เองเสมอ (ยกเลิกใบได้ถ้าไม่ยุติธรรม)
 *
 * ใบเตือน: ถอนหลังเส้นตาย 1 แต้ม · ไม่มา 2 แต้ม · มีผล staff_strike_days วัน
 * แต้มที่ยังมีผลถึง staff_suspend_points = งดขอรับงานจากกระดาน staff_suspend_days วัน
 * นับจากใบที่ทำให้ถึงเกณฑ์ (แอดมินยังใส่ชื่อเข้ารอบเองได้)
 */
class StaffTrustService
{
    public const MIN_REVIEWS = 3;

    /**
     * @return array{trusted: bool, source: string, completed_jobs: int, min_jobs: int, jobs_needed: int,
     *     rating_avg: ?float, rating_count: int, min_rating: float, active_points: int,
     *     suspended_until: ?string, suspended: bool, override: ?bool}
     */
    public function status(User $user): array
    {
        return $this->statuses(collect([$user]))[$user->id];
    }

    public function isTrusted(User $user): bool
    {
        return $this->status($user)['trusted'];
    }

    public function suspendedUntil(User $user): ?CarbonInterface
    {
        return $this->suspensionFrom($this->activeStrikes(collect([$user->id]))->get($user->id, collect()));
    }

    /**
     * หลายคนพร้อมกัน — หน้าแอดมินรายชื่อทีม (query เท่าเดิมไม่ว่ากี่คน)
     *
     * @param  Collection<int, User>  $users
     * @return array<int, array<string, mixed>>
     */
    public function statuses(Collection $users): array
    {
        $ids = $users->pluck('id')->map(fn ($id) => (int) $id);
        if ($ids->isEmpty()) {
            return [];
        }

        $minJobs = max(0, SiteSettings::int('staff_trusted_min_jobs'));
        $minRating = (float) SiteSettings::get('staff_trusted_min_rating');

        $completed = $this->completedJobCounts($ids);
        $ratings = StaffReview::whereIn('staff_user_id', $ids)
            ->selectRaw('staff_user_id, COUNT(*) as total, AVG(rating) as avg')
            ->groupBy('staff_user_id')
            ->get()
            ->keyBy('staff_user_id');
        $strikes = $this->activeStrikes($ids);

        $result = [];
        foreach ($users as $user) {
            $jobs = (int) ($completed[$user->id] ?? 0);
            $rating = $ratings->get($user->id);
            $ratingCount = (int) ($rating->total ?? 0);
            $ratingAvg = $rating && $rating->avg !== null ? round((float) $rating->avg, 2) : null;
            $userStrikes = $strikes->get($user->id, collect());
            $points = (int) $userStrikes->sum('points');
            $suspendedUntil = $this->suspensionFrom($userStrikes);

            $auto = $jobs >= $minJobs
                && ($ratingCount < self::MIN_REVIEWS || ($ratingAvg ?? 0) >= $minRating);
            $override = $user->staff_trusted_override;
            $trusted = ($override ?? $auto) && $points === 0;

            $result[$user->id] = [
                'trusted' => $trusted,
                'source' => $override === null ? 'auto' : ($override ? 'granted' : 'revoked'),
                'override' => $override,
                'completed_jobs' => $jobs,
                'min_jobs' => $minJobs,
                'jobs_needed' => max(0, $minJobs - $jobs),
                'rating_avg' => $ratingAvg,
                'rating_count' => $ratingCount,
                'min_rating' => $minRating,
                'min_reviews' => self::MIN_REVIEWS,
                'active_points' => $points,
                'suspended' => $suspendedUntil !== null,
                'suspended_until' => $suspendedUntil?->toISOString(),
            ];
        }

        return $result;
    }

    /** รอบที่ทำงานจบแล้ว — รอบไม่ถูกยกเลิก วันกลับผ่านไปแล้ว และไม่มีใบเตือน "ไม่มา" ของรอบนั้น */
    private function completedJobCounts(Collection $ids): array
    {
        $today = now('Asia/Bangkok')->toDateString();

        $noShows = StaffStrike::whereIn('user_id', $ids)
            ->where('reason', StaffStrike::REASON_NO_SHOW)
            ->whereNull('revoked_at')
            ->whereNotNull('schedule_id')
            ->get(['user_id', 'schedule_id'])
            ->map(fn ($s) => $s->user_id.':'.$s->schedule_id)
            ->flip();

        return ScheduleStaffAssignment::query()
            ->whereIn('user_id', $ids)
            ->whereHas('schedule', fn ($q) => $q->where('status', '!=', 'cancelled')
                ->whereRaw('COALESCE(return_date, departure_date) < ?', [$today]))
            ->get(['user_id', 'schedule_id'])
            ->reject(fn ($a) => $noShows->has($a->user_id.':'.$a->schedule_id))
            ->countBy('user_id')
            ->all();
    }

    /** @return Collection<int, Collection<int, StaffStrike>> */
    private function activeStrikes(Collection $ids): Collection
    {
        return StaffStrike::active()
            ->whereIn('user_id', $ids)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy('user_id');
    }

    /** งดรับงานถึงเมื่อไร — นับจากใบที่ทำให้แต้มสะสมถึงเกณฑ์ */
    private function suspensionFrom(Collection $activeStrikes): ?CarbonInterface
    {
        $threshold = max(1, SiteSettings::int('staff_suspend_points'));
        $days = max(1, SiteSettings::int('staff_suspend_days'));

        $sum = 0;
        foreach ($activeStrikes as $strike) {
            $sum += $strike->points;
            if ($sum >= $threshold) {
                $until = Carbon::parse($strike->created_at)->addDays($days);

                return $until->isFuture() ? $until : null;
            }
        }

        return null;
    }

    // ── แอดมิน ──────────────────────────────────────────────────────

    /** @param  'auto'|'grant'|'revoke'  $mode */
    public function setOverride(User $user, string $mode): User
    {
        $value = match ($mode) {
            'grant' => true,
            'revoke' => false,
            default => null,
        };
        $before = $user->staff_trusted_override;
        $user->forceFill(['staff_trusted_override' => $value])->save();

        if ($value === true && $before !== true) {
            StaffTeamNotifier::toStaff(
                $user->id,
                'staff_trusted_granted',
                '⭐ คุณเป็นขาประจำแล้ว',
                'งานที่เปิดให้ขาประจำ กด "รับงานนี้เลย" แล้วเข้าทีมได้ทันที ไม่ต้องรอยืนยัน',
                ['route' => 'staff_jobs'],
            );
        }

        return $user;
    }

    public function addStrike(User $user, string $reason, ?TripSchedule $schedule, ?User $admin, ?string $note = null): StaffStrike
    {
        if (! array_key_exists($reason, StaffStrike::POINTS)) {
            throw new \Exception('ประเภทใบเตือนไม่ถูกต้อง');
        }

        $strike = StaffStrike::create([
            'user_id' => $user->id,
            'schedule_id' => $schedule?->id,
            'reason' => $reason,
            'points' => StaffStrike::POINTS[$reason],
            'note' => trim((string) $note) ?: null,
            'created_by_id' => $admin?->id,
            'expires_at' => now()->addDays(max(1, SiteSettings::int('staff_strike_days'))),
        ]);

        $suspended = $this->suspendedUntil($user);
        $where = $schedule ? ' · '.($schedule->trip?->title ?? '').' '.$schedule->dateRangeLabelThai() : '';
        StaffTeamNotifier::toStaff(
            $user->id,
            'staff_strike_added',
            'ได้รับใบเตือน: '.$strike->label(),
            $strike->points.' แต้ม มีผลถึง '.ThaiDate::short($strike->expires_at->copy()->timezone('Asia/Bangkok')).$where
                .' — ระหว่างนี้ยังไม่เป็นขาประจำ'
                .($suspended ? ' และงดขอรับงานจากกระดานถึง '.ThaiDate::short($suspended->copy()->timezone('Asia/Bangkok')) : ''),
            ['route' => 'staff_jobs'],
        );

        return $strike;
    }

    /** บันทึก "ไม่มาทำงาน" — เฉพาะรอบที่ออกเดินทางไปแล้ว และคนนี้อยู่ในทีมของรอบ */
    public function markNoShow(User $user, TripSchedule $schedule, User $admin, ?string $note): StaffStrike
    {
        if (! $schedule->hasDeparted()) {
            throw new \Exception('รอบนี้ยังไม่ออกเดินทาง — ถ้าสตาฟไปไม่ได้ให้เอาชื่อออกจากรอบแทน');
        }
        if (! ScheduleStaffAssignment::where('schedule_id', $schedule->id)->where('user_id', $user->id)->exists()) {
            throw new \Exception('คนนี้ไม่ได้อยู่ในทีมของรอบนี้');
        }
        $exists = StaffStrike::where('user_id', $user->id)
            ->where('schedule_id', $schedule->id)
            ->where('reason', StaffStrike::REASON_NO_SHOW)
            ->whereNull('revoked_at')
            ->exists();
        if ($exists) {
            throw new \Exception('บันทึกไม่มาของรอบนี้ไว้แล้ว');
        }

        $strike = $this->addStrike($user, StaffStrike::REASON_NO_SHOW, $schedule, $admin, $note);
        app(StaffPayService::class)->voidForNoShow($user, $schedule);

        return $strike;
    }

    public function revokeStrike(StaffStrike $strike, User $admin): StaffStrike
    {
        if ($strike->revoked_at) {
            throw new \Exception('ยกเลิกใบเตือนนี้ไปแล้ว');
        }
        $strike->update(['revoked_at' => now(), 'revoked_by_id' => $admin->id]);
        if ($strike->reason === StaffStrike::REASON_NO_SHOW && $strike->schedule_id) {
            app(StaffPayService::class)->restoreAfterNoShowRevoked($strike->user_id, $strike->schedule_id);
        }

        StaffTeamNotifier::toStaff(
            $strike->user_id,
            'staff_strike_revoked',
            'ยกเลิกใบเตือนแล้ว',
            'ทีมงานยกเลิกใบเตือน "'.$strike->label().'" ของคุณแล้ว',
            ['route' => 'staff_jobs'],
        );

        return $strike;
    }

    public function strikePayload(StaffStrike $s): array
    {
        return [
            'id' => $s->id,
            'reason' => $s->reason,
            'label' => $s->label(),
            'points' => $s->points,
            'note' => $s->note,
            'active' => $s->isActive(),
            'revoked' => $s->revoked_at !== null,
            'expires_at' => $s->expires_at?->toISOString(),
            'created_at' => $s->created_at?->toISOString(),
            'schedule' => $s->schedule ? [
                'id' => $s->schedule->id,
                'trip_title' => $s->schedule->trip?->title,
                'date_label' => $s->schedule->dateRangeLabelThai(),
            ] : null,
        ];
    }
}
