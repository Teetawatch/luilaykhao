<?php

namespace App\Services;

use App\Jobs\NotifyStaffJobOpeningJob;
use App\Models\SmartNotification;
use App\Models\StaffApplication;
use App\Models\StaffJobOpening;
use App\Models\StaffJobRequest;
use App\Models\StaffReview;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\MediaDisk;
use App\Support\StaffTeamNotifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * กระดานงานสตาฟ (เฟส 2 ของระบบสตาฟฟรีแลนซ์)
 *
 * แอดมินเปิดรับคนต่อรอบต่อตำแหน่ง → สตาฟเห็นงาน (ยังไม่เห็นข้อมูลลูกค้า) และกดขอรับ →
 * แอดมินยืนยัน = เข้ารอบผ่าน StaffAssignmentService (push สตาฟ แจ้งลูกค้า แนะนำตัวในแชท
 * เหมือนใส่ชื่อเอง) ยืนยันครบจำนวนแล้วงานปิดรับเอง และคนที่ยังรอได้แจ้งว่าเต็มแล้ว
 *
 * ทุกการเปลี่ยนสถานะตรวจใต้ lock ของแถวงาน — สองแอดมินกดยืนยันพร้อมกันจึงไม่เกินจำนวน
 *
 * เฟส 3: ขาประจำ (StaffTrustService) กด "รับงานนี้เลย" ในงานที่เปิด instant_claim แล้วเข้ารอบทันที
 * คนที่ถูกงดรับงาน (ใบเตือนถึงเกณฑ์) ขอรับงานไม่ได้ · ถอนตัวหลังได้งาน = StaffDropoutService
 */
class StaffJobBoardService
{
    public function __construct(
        private StaffAssignmentService $assignments,
        private StaffTrustService $trust,
    ) {}

    // ── แอดมิน ──────────────────────────────────────────────────────

    /**
     * @param  array{position: string, slots: int, pay_type: string, pay_amount: float|int|string, required_skills?: ?array, note?: ?string, closes_at?: ?string}  $data
     */
    public function open(TripSchedule $schedule, User $admin, array $data): StaffJobOpening
    {
        if ($schedule->status === 'cancelled') {
            throw new \Exception('รอบนี้ถูกยกเลิกแล้ว');
        }
        if ($schedule->hasDeparted()) {
            throw new \Exception('รอบนี้ออกเดินทางไปแล้ว เปิดรับสตาฟไม่ได้');
        }

        $opening = StaffJobOpening::create([
            'schedule_id' => $schedule->id,
            'position' => $data['position'],
            'slots' => (int) $data['slots'],
            'pay_type' => $data['pay_type'],
            'pay_amount' => round((float) $data['pay_amount'], 2),
            'required_skills' => array_values(array_unique($data['required_skills'] ?? [])) ?: null,
            'note' => self::clean($data['note'] ?? null),
            'closes_at' => $data['closes_at'] ?? null,
            'instant_claim' => (bool) ($data['instant_claim'] ?? true),
            'status' => StaffJobOpening::STATUS_OPEN,
            'created_by_id' => $admin->id,
        ]);

        NotifyStaffJobOpeningJob::dispatch($opening->id);

        return $opening->fresh(['schedule.trip']);
    }

    /**
     * แก้จำนวน/ค่าตอบแทน/รายละเอียด — คนที่ยืนยันไปแล้วได้ค่าตอบแทนตามที่บันทึกไว้ตอนยืนยัน
     */
    public function update(StaffJobOpening $opening, array $data): StaffJobOpening
    {
        return DB::transaction(function () use ($opening, $data) {
            $locked = StaffJobOpening::lockForUpdate()->findOrFail($opening->id);
            $confirmed = $this->confirmedCount($locked);

            if (isset($data['slots']) && (int) $data['slots'] < $confirmed) {
                throw new \Exception("ยืนยันไปแล้ว {$confirmed} คน ลดจำนวนต่ำกว่านี้ไม่ได้ — เอาคนออกจากรอบก่อน");
            }

            $fields = array_intersect_key($data, array_flip(['slots', 'pay_type', 'pay_amount', 'closes_at', 'instant_claim']));
            if (array_key_exists('required_skills', $data)) {
                $fields['required_skills'] = array_values(array_unique($data['required_skills'] ?? [])) ?: null;
            }
            if (array_key_exists('note', $data)) {
                $fields['note'] = self::clean($data['note']);
            }
            $locked->fill($fields);

            // เพิ่มจำนวนหลังเต็มแล้ว = กลับมาเปิดรับ · ลดลงจนเท่าที่ยืนยัน = เต็ม
            if ($locked->status !== StaffJobOpening::STATUS_CLOSED) {
                $locked->status = $confirmed >= $locked->slots ? StaffJobOpening::STATUS_FILLED : StaffJobOpening::STATUS_OPEN;
            }
            $locked->save();

            return $locked;
        })->fresh(['schedule.trip']);
    }

    /** ปิดรับ — คำขอที่ยังรออยู่ได้แจ้งว่าปิดรับแล้ว */
    public function close(StaffJobOpening $opening, User $admin): StaffJobOpening
    {
        $declined = DB::transaction(function () use ($opening, $admin) {
            $locked = StaffJobOpening::lockForUpdate()->findOrFail($opening->id);
            $locked->update(['status' => StaffJobOpening::STATUS_CLOSED, 'closed_at' => now()]);

            return $this->declinePending($locked, $admin, 'ทีมงานปิดรับงานนี้แล้ว');
        });

        $this->notifyDeclined($declined);

        return $opening->fresh(['schedule.trip']);
    }

    /** เปิดรับอีกครั้งหลังปิด */
    public function reopen(StaffJobOpening $opening): StaffJobOpening
    {
        return DB::transaction(function () use ($opening) {
            $locked = StaffJobOpening::lockForUpdate()->with('schedule')->findOrFail($opening->id);
            if ($locked->schedule?->hasDeparted()) {
                throw new \Exception('รอบนี้ออกเดินทางไปแล้ว');
            }
            $locked->update([
                'status' => $this->confirmedCount($locked) >= $locked->slots ? StaffJobOpening::STATUS_FILLED : StaffJobOpening::STATUS_OPEN,
                'closed_at' => null,
            ]);

            return $locked;
        })->fresh(['schedule.trip']);
    }

    public function confirm(StaffJobRequest $request, User $admin): StaffJobRequest
    {
        [$confirmed, $declined] = DB::transaction(function () use ($request, $admin) {
            $locked = StaffJobRequest::lockForUpdate()->findOrFail($request->id);
            $opening = StaffJobOpening::lockForUpdate()->with('schedule.trip')->findOrFail($locked->opening_id);

            if ($locked->status !== StaffJobRequest::STATUS_PENDING) {
                throw new \Exception('คำขอนี้ไม่ได้รอยืนยันแล้ว');
            }
            if ($opening->status === StaffJobOpening::STATUS_CLOSED) {
                throw new \Exception('งานนี้ปิดรับแล้ว');
            }
            if ($opening->schedule?->hasDeparted()) {
                throw new \Exception('รอบนี้ออกเดินทางไปแล้ว');
            }
            if ($this->confirmedCount($opening) >= $opening->slots) {
                throw new \Exception('ตำแหน่งนี้ได้คนครบแล้ว — เพิ่มจำนวนก่อนถ้าต้องการรับเพิ่ม');
            }

            $user = User::findOrFail($locked->user_id);
            if (! $user->hasRole('staff')) {
                throw new \Exception('บัญชีนี้ไม่มีสิทธิ์สตาฟแล้ว');
            }
            if ($clash = $this->conflictFor($user, $opening->schedule)) {
                throw new \Exception('ติดงานรอบ '.($clash->trip?->title ?? '').' '.$clash->dateRangeLabelThai().' อยู่แล้ว');
            }

            return [$locked, $this->takeSlot($locked, $opening, $admin)];
        });

        $this->joinRound($confirmed, $admin);
        $this->pushConfirmed($confirmed);
        $this->notifyDeclined($declined);

        return $confirmed->fresh(['opening.schedule.trip', 'user']);
    }

    /**
     * ขาประจำกด "รับงานนี้เลย" — เข้ารอบทันทีไม่ต้องรอยืนยัน (เฉพาะงานที่เปิด instant_claim)
     * คำขอที่รออยู่ของตัวเองในงานเดียวกันเลื่อนเป็นได้งานเลย
     */
    public function claim(User $user, StaffJobOpening $opening): StaffJobRequest
    {
        if (! $user->hasRole('staff')) {
            throw new \Exception('เฉพาะทีมงานที่ได้รับอนุมัติแล้วเท่านั้น');
        }
        $standing = $this->trust->status($user);
        if ($standing['suspended']) {
            throw new \Exception('คุณถูกงดรับงานจากกระดานชั่วคราว');
        }
        if (! $standing['trusted']) {
            throw new \Exception('รับงานทันทีได้เฉพาะขาประจำ — กดขอรับงานแล้วรอทีมงานยืนยันได้');
        }

        [$claimed, $declined] = DB::transaction(function () use ($user, $opening) {
            $lockedOpening = StaffJobOpening::lockForUpdate()->with('schedule.trip')->findOrFail($opening->id);
            if (! $lockedOpening->instant_claim) {
                throw new \Exception('งานนี้ทีมงานขอเลือกคนเอง — กดขอรับงานแล้วรอยืนยัน');
            }
            $this->assertCanTake($user, $lockedOpening);
            if ($this->confirmedCount($lockedOpening) >= $lockedOpening->slots) {
                throw new \Exception('งานนี้ได้คนครบแล้ว');
            }

            $existing = $this->existingRequest($user, $lockedOpening, allowPending: true);
            $fields = ['status' => StaffJobRequest::STATUS_PENDING, 'decline_reason' => null];
            $row = $existing
                ? tap($existing)->update($fields)
                : StaffJobRequest::create($fields + ['opening_id' => $lockedOpening->id, 'user_id' => $user->id]);

            return [$row, $this->takeSlot($row, $lockedOpening, null)];
        });

        $this->joinRound($claimed, $user);
        $this->notifyDeclined($declined);

        $opening = $claimed->opening;
        StaffTeamNotifier::notify(
            'staff_job_claimed',
            'ขาประจำรับงานแล้ว',
            ($user->nickname ?: $user->name).' รับงาน'.$opening->positionLabel().' · '
                .($opening->schedule->trip?->title ?? '').' '.$opening->schedule->dateRangeLabelThai()
                .' (เข้าทีมของรอบแล้ว)',
            ['opening_id' => $opening->id],
        );

        return $claimed->fresh(['opening.schedule.trip', 'user']);
    }

    /**
     * ได้งาน: บันทึกค่าตอบแทนตอนนี้ (เฟส 4 จ่ายจากยอดนี้) · ครบจำนวนแล้วปิดรับและปฏิเสธคนที่ยังรอ
     * เรียกใต้ lock ของแถวงานเท่านั้น
     *
     * @return Collection<int, StaffJobRequest> คำขอที่ถูกปฏิเสธเพราะเต็ม
     */
    private function takeSlot(StaffJobRequest $request, StaffJobOpening $opening, ?User $decider): Collection
    {
        $request->update([
            'status' => StaffJobRequest::STATUS_CONFIRMED,
            'pay_total' => $opening->payTotal(),
            'pay_days' => $opening->pay_type === StaffJobOpening::PAY_PER_DAY ? $opening->days() : null,
            'decided_by_id' => $decider?->id,
            'decided_at' => now(),
        ]);

        if ($this->confirmedCount($opening) < $opening->slots) {
            return collect();
        }
        $opening->update(['status' => StaffJobOpening::STATUS_FILLED]);

        return $this->declinePending($opening, $decider, 'ตำแหน่งนี้ได้คนครบแล้ว');
    }

    /** เข้ารอบหลัง commit — push/แจ้งลูกค้าที่อ่านรายชื่อสตาฟจะเห็นคนนี้แน่นอน */
    private function joinRound(StaffJobRequest $request, User $actor): void
    {
        $request->loadMissing('opening.schedule.trip');
        $this->assignments->add($request->opening->schedule, [$request->user_id], $actor, notifyStaff: false);
    }

    private function pushConfirmed(StaffJobRequest $confirmed): void
    {
        $opening = $confirmed->opening;
        $schedule = $opening->schedule;
        StaffTeamNotifier::toStaff(
            $confirmed->user_id,
            'staff_job_confirmed',
            '✅ ได้งานแล้ว',
            $opening->positionLabel().' · '.($schedule->trip?->title ?? '').' '.$schedule->dateRangeLabelThai()
                .' · ค่าตอบแทน '.number_format((float) $confirmed->pay_total).' บาท',
            [
                'opening_id' => $opening->id,
                'schedule_id' => (string) $schedule->id,
                'route' => 'staff_assignment',
            ],
        );
    }

    public function decline(StaffJobRequest $request, User $admin, ?string $reason): StaffJobRequest
    {
        $declined = DB::transaction(function () use ($request, $admin, $reason) {
            $locked = StaffJobRequest::lockForUpdate()->findOrFail($request->id);
            if ($locked->status !== StaffJobRequest::STATUS_PENDING) {
                throw new \Exception('คำขอนี้ไม่ได้รอยืนยันแล้ว');
            }
            $locked->update([
                'status' => StaffJobRequest::STATUS_DECLINED,
                'decided_by_id' => $admin->id,
                'decided_at' => now(),
                'decline_reason' => self::clean($reason),
            ]);

            return $locked;
        });

        $this->notifyDeclined(collect([$declined]));

        return $declined->fresh(['opening.schedule.trip', 'user']);
    }

    // ── สตาฟ ────────────────────────────────────────────────────────

    public function request(User $user, StaffJobOpening $opening, ?string $note): StaffJobRequest
    {
        if (! $user->hasRole('staff')) {
            throw new \Exception('เฉพาะทีมงานที่ได้รับอนุมัติแล้วเท่านั้น');
        }

        if ($this->trust->suspendedUntil($user)) {
            throw new \Exception('คุณถูกงดรับงานจากกระดานชั่วคราว');
        }

        $request = DB::transaction(function () use ($user, $opening, $note) {
            $lockedOpening = StaffJobOpening::lockForUpdate()->with('schedule.trip')->findOrFail($opening->id);
            $this->assertCanTake($user, $lockedOpening);

            $existing = $this->existingRequest($user, $lockedOpening, allowPending: false);
            $fields = [
                'status' => StaffJobRequest::STATUS_PENDING,
                'note' => self::clean($note),
                'decided_by_id' => null,
                'decided_at' => null,
                'decline_reason' => null,
            ];

            if ($existing) {
                $existing->update($fields);

                return $existing;
            }

            return StaffJobRequest::create($fields + ['opening_id' => $lockedOpening->id, 'user_id' => $user->id]);
        });

        $request->load('opening.schedule.trip');
        StaffTeamNotifier::notify(
            'staff_job_request',
            'มีสตาฟขอรับงาน',
            ($user->nickname ?: $user->name).' ขอรับงาน'.$request->opening->positionLabel().' · '
                .($request->opening->schedule->trip?->title ?? '').' '.$request->opening->schedule->dateRangeLabelThai(),
            ['opening_id' => $request->opening_id],
        );

        return $request;
    }

    public function withdraw(StaffJobRequest $request): StaffJobRequest
    {
        return DB::transaction(function () use ($request) {
            $locked = StaffJobRequest::lockForUpdate()->findOrFail($request->id);
            if ($locked->status !== StaffJobRequest::STATUS_PENDING) {
                throw new \Exception($locked->status === StaffJobRequest::STATUS_CONFIRMED
                    ? 'ยืนยันงานแล้ว ถ้าไปไม่ได้กรุณาติดต่อทีมงาน'
                    : 'คำขอนี้ปิดไปแล้ว');
            }
            $locked->update(['status' => StaffJobRequest::STATUS_WITHDRAWN]);

            return $locked;
        })->fresh(['opening.schedule.trip']);
    }

    /** งานยังรับคนอยู่ ไม่อยู่ในรอบนี้แล้ว และวันไม่ชน — ใช้ทั้งขอรับและกดรับทันที (ใต้ lock) */
    private function assertCanTake(User $user, StaffJobOpening $opening): void
    {
        if (! $opening->acceptsRequests()) {
            throw new \Exception($opening->status === StaffJobOpening::STATUS_FILLED
                ? 'งานนี้ได้คนครบแล้ว'
                : 'งานนี้ปิดรับแล้ว');
        }
        $schedule = $opening->schedule;
        if ($schedule->activeStaff()->where('users.id', $user->id)->exists()) {
            throw new \Exception('คุณอยู่ในทีมของรอบนี้แล้ว');
        }
        if ($clash = $this->conflictFor($user, $schedule)) {
            throw new \Exception('วันชนกับงาน '.($clash->trip?->title ?? '').' '.$clash->dateRangeLabelThai().' ที่รับไว้แล้ว');
        }
    }

    /** คำขอเดิมของคนนี้ในงานนี้ (ใช้แถวเดิมซ้ำ) — สถานะที่ขอใหม่ไม่ได้ throw */
    private function existingRequest(User $user, StaffJobOpening $opening, bool $allowPending): ?StaffJobRequest
    {
        $existing = StaffJobRequest::where('opening_id', $opening->id)
            ->where('user_id', $user->id)
            ->lockForUpdate()
            ->first();

        $reusable = [StaffJobRequest::STATUS_WITHDRAWN, ...($allowPending ? [StaffJobRequest::STATUS_PENDING] : [])];
        if ($existing && ! in_array($existing->status, $reusable, true)) {
            throw new \Exception(match ($existing->status) {
                StaffJobRequest::STATUS_PENDING => 'ขอรับงานนี้ไว้แล้ว รอทีมงานยืนยัน',
                StaffJobRequest::STATUS_CONFIRMED => 'คุณได้งานนี้แล้ว',
                StaffJobRequest::STATUS_DROPPED, StaffJobRequest::STATUS_REMOVED => 'คุณออกจากงานนี้ไปแล้ว — ติดต่อทีมงานถ้าต้องการกลับมา',
                default => 'ทีมงานพิจารณาคำขอนี้ไปแล้ว',
            });
        }

        return $existing;
    }

    /**
     * งานบนกระดานของสตาฟคนนี้ — งานที่เปิดรับ + งานที่ตัวเองขอไว้ (แม้เต็ม/ปิดแล้ว)
     * เฉพาะรอบที่ยังไม่ออกเดินทาง เรียงตามวันออกเดินทาง
     *
     * @return array<int, array<string, mixed>>
     */
    public function board(User $user): array
    {
        $myRequests = StaffJobRequest::where('user_id', $user->id)->get()->keyBy('opening_id');

        $openings = StaffJobOpening::query()
            ->with(['schedule.trip'])
            ->withCount(['requests as confirmed_count' => fn ($q) => $q->where('status', StaffJobRequest::STATUS_CONFIRMED)])
            ->whereHas('schedule', fn ($q) => $q->notDeparted()->where('status', '!=', 'cancelled'))
            ->where(fn ($q) => $q->where('status', StaffJobOpening::STATUS_OPEN)
                ->orWhereIn('id', $myRequests->keys()->all()))
            ->get()
            ->sortBy(fn (StaffJobOpening $o) => $o->schedule->departure_date?->toDateString().'-'.$o->id)
            ->values();

        $profile = $this->applicationFor($user);
        $onRounds = $user->assignedSchedules()->wherePivotNull('released_at')->pluck('trip_schedules.id')->all();
        $standing = $this->trust->status($user);

        return $openings->map(function (StaffJobOpening $o) use ($user, $myRequests, $profile, $onRounds, $standing) {
            $mine = $myRequests->get($o->id);
            $onRound = in_array($o->schedule_id, $onRounds, true);
            $clash = $onRound ? null : $this->conflictFor($user, $o->schedule);
            $open = $o->acceptsRequests() && ! $onRound && ! $clash && ! $standing['suspended']
                && (! $mine || in_array($mine->status, [StaffJobRequest::STATUS_WITHDRAWN, StaffJobRequest::STATUS_PENDING], true));

            return $this->openingPayload($o) + [
                'my_request' => $mine ? [
                    'id' => $mine->id,
                    'status' => $mine->status,
                    'decline_reason' => $mine->decline_reason,
                    'pay_total' => $mine->pay_total !== null ? (float) $mine->pay_total : null,
                ] : null,
                'on_round' => $onRound,
                'matches_me' => $this->matches($o, $profile),
                // ขาประจำ + งานเปิดให้กดรับทันที → ปุ่ม "รับงานนี้เลย" (คนอื่นเห็นปุ่มขอรับตามเดิม)
                'can_claim' => $open && $o->instant_claim && $standing['trusted'],
                'can_request' => $open && (! $mine || $mine->status === StaffJobRequest::STATUS_WITHDRAWN),
                'conflict' => $clash ? [
                    'schedule_id' => $clash->id,
                    'trip_title' => $clash->trip?->title,
                    'date_label' => $clash->dateRangeLabelThai(),
                ] : null,
            ];
        })->all();
    }

    // ── ใครเหมาะกับงาน ──────────────────────────────────────────────

    /**
     * สตาฟที่ควรได้แจ้งเตือนงานใหม่: ตำแหน่งตรง และภาคตรง (ทริปต่างประเทศ = ทุกภาค)
     * สตาฟประจำที่ไม่ได้สมัครผ่านใบสมัคร (ไม่มีข้อมูลตำแหน่ง/ภาค) ได้ทุกงาน
     *
     * @return Collection<int, User>
     */
    public function matchingStaff(StaffJobOpening $opening): Collection
    {
        $opening->loadMissing('schedule.trip');
        $onRound = $opening->schedule->activeStaff()->pluck('users.id')->all();

        try {
            $staff = User::role('staff')->whereNotIn('id', $onRound)->get();
        } catch (\Throwable) {
            return collect();
        }

        $profiles = StaffApplication::where('status', StaffApplication::STATUS_APPROVED)
            ->whereIn('user_id', $staff->modelKeys())
            ->orderBy('id')
            ->get()
            ->keyBy('user_id'); // ใบล่าสุดทับใบเก่า

        return $staff->filter(fn (User $u) => $this->matches($opening, $profiles->get($u->id)))->values();
    }

    private function matches(StaffJobOpening $opening, ?StaffApplication $profile): bool
    {
        if (! $profile) {
            return true;
        }
        if (! in_array($opening->position, $profile->positions ?? [], true)) {
            return false;
        }
        $region = self::regionKey($opening->schedule?->trip?->region);

        return $region === null || in_array($region, $profile->regions ?? [], true);
    }

    /** ภาคของทริปในรูปเดียวกับใบสมัคร — กรุงเทพฯ นับเป็นภาคกลาง ต่างประเทศ/ไม่ระบุ = null */
    public static function regionKey(?string $region): ?string
    {
        if ($region === 'bangkok') {
            return 'central';
        }

        return array_key_exists((string) $region, StaffApplication::REGIONS) ? $region : null;
    }

    private function applicationFor(User $user): ?StaffApplication
    {
        return StaffApplication::where('user_id', $user->id)
            ->where('status', StaffApplication::STATUS_APPROVED)
            ->latest('id')
            ->first();
    }

    /** รอบอื่นที่คนนี้อยู่ในทีมแล้วและวันทับกับรอบนี้ */
    public function conflictFor(User $user, TripSchedule $schedule): ?TripSchedule
    {
        $start = $schedule->departure_date?->toDateString();
        $end = ($schedule->return_date ?? $schedule->departure_date)?->toDateString();
        if (! $start) {
            return null;
        }

        return TripSchedule::with('trip:id,title')
            ->whereKeyNot($schedule->id)
            ->where('status', '!=', 'cancelled')
            ->whereHas('activeStaff', fn ($q) => $q->where('users.id', $user->id))
            ->whereDate('departure_date', '<=', $end)
            ->where(fn ($q) => $q->whereDate('return_date', '>=', $start)
                ->orWhere(fn ($q) => $q->whereNull('return_date')->whereDate('departure_date', '>=', $start)))
            ->orderBy('departure_date')
            ->first();
    }

    // ── หน้าตาข้อมูล ────────────────────────────────────────────────

    public function openingPayload(StaffJobOpening $o): array
    {
        $schedule = $o->schedule;
        $trip = $schedule?->trip;
        $confirmed = $o->confirmed_count ?? $this->confirmedCount($o);

        return [
            'id' => $o->id,
            'status' => $o->status,
            'accepts_requests' => $o->acceptsRequests(),
            'position' => $o->position,
            'position_label' => $o->positionLabel(),
            'slots' => $o->slots,
            'confirmed_count' => (int) $confirmed,
            'remaining' => max(0, $o->slots - (int) $confirmed),
            'pay_type' => $o->pay_type,
            'pay_amount' => (float) $o->pay_amount,
            'days' => $o->days(),
            'pay_total' => $o->payTotal(),
            'required_skills' => collect($o->required_skills ?? [])
                ->map(fn ($k) => ['key' => $k, 'label' => StaffApplication::SKILLS[$k] ?? $k])->values()->all(),
            'note' => $o->note,
            'instant_claim' => (bool) $o->instant_claim,
            'closes_at' => $o->closes_at?->toISOString(),
            'schedule' => $schedule ? [
                'id' => $schedule->id,
                'departure_date' => $schedule->departure_date?->toDateString(),
                'return_date' => $schedule->return_date?->toDateString(),
                'date_label' => $schedule->dateRangeLabelThai(),
            ] : null,
            'trip' => $trip ? [
                'id' => $trip->id,
                'title' => $trip->title,
                'location' => $trip->location,
                'region_label' => StaffApplication::REGIONS[self::regionKey($trip->region) ?? ''] ?? null,
                'image_url' => MediaDisk::url($trip->card_image ?: ($trip->thumbnail_image ?: $trip->cover_image)),
            ] : null,
        ];
    }

    /** คนที่ขอรับงาน พร้อมข้อมูลช่วยตัดสินใจ — หน้าแอดมิน */
    public function requestPayload(StaffJobRequest $r, StaffJobOpening $opening): array
    {
        $user = $r->user;
        $profile = $user ? $this->applicationFor($user) : null;
        $required = $opening->required_skills ?? [];
        $skills = $profile?->skills ?? [];

        $rating = null;
        if ($user && Schema::hasTable('staff_reviews')) {
            $stats = StaffReview::where('staff_user_id', $user->id)
                ->selectRaw('COUNT(*) as total, AVG(rating) as avg')
                ->first();
            $rating = ['count' => (int) ($stats->total ?? 0), 'avg' => $stats->avg !== null ? round((float) $stats->avg, 1) : null];
        }

        $clash = $user && $r->status === StaffJobRequest::STATUS_PENDING ? $this->conflictFor($user, $opening->schedule) : null;

        return [
            'id' => $r->id,
            'status' => $r->status,
            'note' => $r->note,
            'decline_reason' => $r->decline_reason,
            'pay_total' => $r->pay_total !== null ? (float) $r->pay_total : null,
            'requested_at' => $r->updated_at?->toISOString(),
            'decided_at' => $r->decided_at?->toISOString(),
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'nickname' => $user->nickname,
                'phone' => $user->phone,
                'avatar_url' => $user->avatar_url,
                'trips_worked' => $user->assignedSchedules()->count(),
            ] : null,
            'rating' => $rating,
            'trust' => $user ? array_intersect_key($this->trust->status($user), array_flip(['trusted', 'source', 'completed_jobs', 'active_points', 'suspended'])) : null,
            'application' => $profile ? [
                'id' => $profile->id,
                'positions' => collect($profile->positions)->map(fn ($k) => StaffApplication::POSITIONS[$k] ?? $k)->implode(', '),
                'skills' => collect($skills)->map(fn ($k) => StaffApplication::SKILLS[$k] ?? $k)->implode(', '),
                'experience_years' => $profile->experience_years,
            ] : null,
            // null = ไม่มีใบสมัคร (สตาฟประจำ) ตัดสินจากที่รู้จักกันเอง
            'skills_match' => $profile && $required ? array_diff($required, $skills) === [] : null,
            'conflict' => $clash ? $clash->trip?->title.' '.$clash->dateRangeLabelThai() : null,
        ];
    }

    // ── ภายใน ──────────────────────────────────────────────────────

    private function confirmedCount(StaffJobOpening $opening): int
    {
        return StaffJobRequest::where('opening_id', $opening->id)
            ->where('status', StaffJobRequest::STATUS_CONFIRMED)
            ->count();
    }

    /** @return Collection<int, StaffJobRequest> */
    private function declinePending(StaffJobOpening $opening, ?User $admin, string $reason): Collection
    {
        $pending = StaffJobRequest::where('opening_id', $opening->id)
            ->where('status', StaffJobRequest::STATUS_PENDING)
            ->lockForUpdate()
            ->get();

        foreach ($pending as $request) {
            $request->update([
                'status' => StaffJobRequest::STATUS_DECLINED,
                'decided_by_id' => $admin?->id,
                'decided_at' => now(),
                'decline_reason' => $reason,
            ]);
        }

        return $pending;
    }

    /** @param  Collection<int, StaffJobRequest>  $requests */
    private function notifyDeclined(Collection $requests): void
    {
        foreach ($requests as $request) {
            $request->loadMissing('opening.schedule.trip');
            $opening = $request->opening;
            try {
                SmartNotification::send(
                    $request->user_id,
                    'staff_job_declined',
                    'งานนี้ยังไม่ได้รับเลือก',
                    $opening->positionLabel().' · '.($opening->schedule->trip?->title ?? '').' '
                        .$opening->schedule->dateRangeLabelThai()
                        .($request->decline_reason ? ' — '.$request->decline_reason : ''),
                    ['opening_id' => $opening->id, 'route' => 'staff_jobs'],
                );
            } catch (\Throwable $e) {
                Log::warning('StaffJobBoardService notifyDeclined failed — '.$e->getMessage());
            }
        }
    }

    private static function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
