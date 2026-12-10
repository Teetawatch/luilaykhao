<?php

namespace App\Services;

use App\Jobs\NotifyStaffJobOpeningJob;
use App\Jobs\NotifyTripCrewAssignedJob;
use App\Jobs\SendStaffAssignmentPushJob;
use App\Models\ScheduleStaffAssignment;
use App\Models\StaffJobOpening;
use App\Models\StaffJobRequest;
use App\Models\TripSchedule;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ใส่สตาฟเข้ารอบ — ทางเดียวที่ทุกช่องทางใช้ (แอดมินเลือกเอง / ยืนยันจากกระดานงาน)
 *
 * การเข้ารอบไม่ได้มีแค่แถวใน schedule_staff_assignments: สตาฟได้ push, ลูกค้าทั้งรอบ
 * ได้รู้ว่ามีสตาฟแล้ว (พร้อมเบอร์ในใบจอง) และห้องแชทแนะนำตัว ถ้าแต่ละช่องทางเขียนเอง
 * ช่องทางใหม่จะลืมสักอย่างแน่นอน — จึงรวมไว้ที่นี่
 */
class StaffAssignmentService
{
    /**
     * เพิ่มคนที่ยังไม่อยู่ในรอบ (คนที่ถูกปลดแล้วกลับเข้าได้ — ล้าง released_at)
     *
     * @param  iterable<int>  $userIds
     * @param  bool  $notifyStaff  false = ผู้เรียกส่ง push ของตัวเองให้สตาฟ (กระดานงานแจ้งพร้อมค่าตอบแทน)
     * @return Collection<int, int> id ที่เพิ่มเข้ารอบจริง
     */
    public function add(TripSchedule $schedule, iterable $userIds, ?User $actor, bool $notifyStaff = true): Collection
    {
        $existing = $schedule->activeStaff()->pluck('users.id')->map(fn ($id) => (int) $id);
        $added = collect($userIds)->map(fn ($id) => (int) $id)->unique()->diff($existing)->values();

        foreach ($added as $staffId) {
            ScheduleStaffAssignment::updateOrCreate(
                ['schedule_id' => $schedule->id, 'user_id' => $staffId],
                ['assigned_by' => $actor?->id, 'released_at' => null],
            );
        }

        if ($added->isNotEmpty()) {
            $this->announce($schedule, $added, $actor, $notifyStaff);
        }

        return $added;
    }

    /**
     * เอาคนออกจากรอบ (แถวที่ยัง active เท่านั้น — แถวที่ปลดหลังจบทริปคือประวัติการทำงาน)
     *
     * ถ้าคนนั้นได้งานจากกระดานงาน: คำขอเปลี่ยนเป็น $requestStatus และตำแหน่งที่ว่างกลับมาเปิดรับ
     * พร้อมแจ้งสตาฟที่ตรงเงื่อนไขอีกครั้ง (ไม่แจ้งคนที่เพิ่งออก) — ลูกค้าไม่ได้แจ้ง
     * ใบจองแค่แสดงรายชื่อที่เหลือ คนใหม่เข้ามาแทนเมื่อไรลูกค้าได้แจ้งตามปกติ
     *
     * @param  iterable<int>  $userIds
     * @return Collection<int, int> id ที่ออกจากรอบจริง
     */
    public function remove(TripSchedule $schedule, iterable $userIds, string $requestStatus = StaffJobRequest::STATUS_REMOVED): Collection
    {
        $active = $schedule->activeStaff()->pluck('users.id')->map(fn ($id) => (int) $id);
        $removed = collect($userIds)->map(fn ($id) => (int) $id)->unique()->intersect($active)->values();
        if ($removed->isEmpty()) {
            return $removed;
        }

        $schedule->activeStaff()->detach($removed->all());

        $chatEvents = app(ChatRoomEventService::class);
        foreach (User::whereIn('id', $removed->all())->get() as $staff) {
            $chatEvents->staffRemoved($schedule, $staff);
        }

        $reopened = DB::transaction(function () use ($schedule, $removed, $requestStatus) {
            $requests = StaffJobRequest::whereIn('user_id', $removed->all())
                ->where('status', StaffJobRequest::STATUS_CONFIRMED)
                ->whereHas('opening', fn ($q) => $q->where('schedule_id', $schedule->id))
                ->lockForUpdate()
                ->get();

            $reopened = [];
            foreach ($requests as $request) {
                $request->update(['status' => $requestStatus]);
                $opening = StaffJobOpening::lockForUpdate()->find($request->opening_id);
                if ($opening && $opening->status === StaffJobOpening::STATUS_FILLED) {
                    $opening->update(['status' => StaffJobOpening::STATUS_OPEN]);
                    $reopened[$opening->id] = true;
                }
            }

            return array_keys($reopened);
        });

        if (! $schedule->hasDeparted()) {
            foreach ($reopened as $openingId) {
                NotifyStaffJobOpeningJob::dispatch($openingId, $removed->all());
            }
        }

        return $removed;
    }

    /**
     * ตั้งรายชื่อสตาฟของรอบให้ตรงกับ $wanted ทั้งชุด — หน้าจัดสตาฟและแผง "เตรียมรถและทีม"
     * ใช้ทางเดียวกัน คนที่หลุดจากชุด = remove(), คนใหม่ = add()
     *
     * ตรวจสิทธิ์สตาฟก่อนด้วย missingStaffRole() — ที่นี่ไม่ตรวจซ้ำ
     *
     * @param  iterable<int>  $wanted
     * @return array{added: Collection<int, int>, removed: Collection<int, int>}
     */
    public function sync(TripSchedule $schedule, iterable $wanted, ?User $actor): array
    {
        $wanted = collect($wanted)->map(fn ($id) => (int) $id)->unique()->values();
        $existing = $schedule->activeStaff()->pluck('users.id')->map(fn ($id) => (int) $id);

        $removed = $this->remove($schedule, $existing->diff($wanted));
        $added = $this->add($schedule, $wanted->diff($existing), $actor);

        return ['added' => $added, 'removed' => $removed];
    }

    /**
     * คนที่ "กำลังจะเพิ่ม" เข้ารอบแต่ไม่มีสิทธิ์ staff — คนที่อยู่ในรอบอยู่แล้วแล้วเพิ่งถูก
     * เปลี่ยนสิทธิ์ไม่นับ (แอดมินต้องยังเห็นและเอาออกได้ ไม่ใช่โดนล็อกทั้งรอบ)
     * เทียบด้วยชื่อสิทธิ์ ไม่ผูก guard — ระบบเก่าบางเครื่องตั้ง staff ไว้คนละ guard
     *
     * @param  iterable<int>  $wanted
     * @return Collection<int, User>
     */
    public function missingStaffRole(TripSchedule $schedule, iterable $wanted): Collection
    {
        $existing = $schedule->activeStaff()->pluck('users.id')->map(fn ($id) => (int) $id);
        $adding = collect($wanted)->map(fn ($id) => (int) $id)->unique()->diff($existing)->values();

        if ($adding->isEmpty()) {
            return collect();
        }

        return User::whereIn('id', $adding)
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'staff'))
            ->get(['id', 'name']);
    }

    /** @param  Collection<int, int>  $staffIds */
    private function announce(TripSchedule $schedule, Collection $staffIds, ?User $actor, bool $notifyStaff): void
    {
        if ($notifyStaff) {
            SendStaffAssignmentPushJob::dispatch($schedule->id, $staffIds->all(), $actor?->id);
        }

        // ลูกค้าในรอบก็ควรรู้ว่ามีสตาฟประจำรอบแล้ว (พร้อมเบอร์ในใบจอง)
        NotifyTripCrewAssignedJob::dispatch($schedule->id, NotifyTripCrewAssignedJob::KIND_STAFF);

        // แนะนำตัวทีมงานในห้องแชทของรอบด้วย ลูกค้าจะได้รู้ว่าทักใครได้
        $chatEvents = app(ChatRoomEventService::class);
        foreach (User::whereIn('id', $staffIds->all())->get() as $staff) {
            $chatEvents->staffAssigned($schedule, $staff);
        }
    }
}
