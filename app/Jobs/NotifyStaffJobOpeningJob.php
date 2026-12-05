<?php

namespace App\Jobs;

use App\Models\SmartNotification;
use App\Models\StaffJobOpening;
use App\Services\StaffJobBoardService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * แจ้งงานใหม่บนกระดานงานสตาฟ — เฉพาะคนที่ตำแหน่ง/ภาคตรงกับใบสมัคร
 * (สตาฟประจำที่ไม่มีใบสมัครได้ทุกงาน) ไม่แจ้งคนที่อยู่ในรอบนั้นแล้ว
 */
class NotifyStaffJobOpeningJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 30;

    /**
     * @param  array<int>  $excludeUserIds  คนที่ไม่ต้องแจ้ง — คนที่เพิ่งถอนตัวจากงานที่กลับมาเปิดรับ
     */
    public function __construct(public readonly int $openingId, public readonly array $excludeUserIds = []) {}

    public function handle(StaffJobBoardService $board): void
    {
        $opening = StaffJobOpening::with('schedule.trip')->find($this->openingId);
        if (! $opening || ! $opening->acceptsRequests()) {
            return;
        }

        $userIds = $board->matchingStaff($opening)
            ->pluck('id')
            ->reject(fn ($id) => (int) $id === (int) $opening->created_by_id
                || in_array((int) $id, array_map('intval', $this->excludeUserIds), true))
            ->values()
            ->all();
        if ($userIds === []) {
            return;
        }

        $schedule = $opening->schedule;
        $pay = number_format($opening->payTotal()).' บาท'
            .($opening->pay_type === StaffJobOpening::PAY_PER_DAY && $opening->days() > 1 ? " ({$opening->days()} วัน)" : '');

        SmartNotification::sendMany(
            $userIds,
            'staff_job_new',
            ($this->excludeUserIds ? '🧭 งานว่างอีกครั้ง: ' : '🧭 งานใหม่: ').$opening->positionLabel(),
            ($schedule->trip?->title ?? 'ทริป').' · '.$schedule->dateRangeLabelThai().' · '.$pay,
            ['opening_id' => $opening->id, 'route' => 'staff_jobs'],
        );
    }
}
