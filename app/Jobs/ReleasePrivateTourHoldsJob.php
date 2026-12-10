<?php

namespace App\Jobs;

use App\Services\PrivateTourService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * คืนคิวทัวร์ส่วนตัวที่กดจองแล้วไม่จองต่อ (หรือการจองถูกยกเลิกหมด) — ดู PrivateTourService
 */
class ReleasePrivateTourHoldsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function handle(PrivateTourService $privateTours): void
    {
        $released = $privateTours->cleanup();

        if ($released > 0) {
            Log::info('ReleasePrivateTourHoldsJob released holds', ['count' => $released]);
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('ReleasePrivateTourHoldsJob failed', ['error' => $exception->getMessage()]);
    }
}
