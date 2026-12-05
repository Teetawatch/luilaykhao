<?php

namespace App\Jobs;

use App\Services\StaffPayService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * ทุกเช้าหลังปลดสตาฟจากทริปที่จบ (03:40) — สร้างรายได้ "รออนุมัติ" ให้ทีมของรอบที่จบแล้ว
 * เรียกซ้ำได้ไม่สร้างซ้ำ (หน้าแอดมินค่าตอบแทนเรียก syncEnded() เองด้วยทุกครั้งที่เปิด)
 */
class SyncStaffEarningsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(StaffPayService $pay): int
    {
        return $pay->syncEnded();
    }
}
