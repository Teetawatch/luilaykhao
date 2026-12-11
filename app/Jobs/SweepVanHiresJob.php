<?php

namespace App\Jobs;

use App\Services\VanHireService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * เหมารถตู้: ใบรอจ่ายที่เลยเวลา, คำขอที่ไม่มีใครตอบจนถึงวันใช้รถ, ปิดงานที่จบแล้ว
 * ดู VanHireService::sweep
 */
class SweepVanHiresJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function handle(VanHireService $hires): void
    {
        $result = $hires->sweep();

        if (array_sum($result) > 0) {
            Log::info('SweepVanHiresJob completed', $result);
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('SweepVanHiresJob failed', ['error' => $exception->getMessage()]);
    }
}
