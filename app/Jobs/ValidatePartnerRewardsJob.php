<?php

namespace App\Jobs;

use App\Services\PartnerRewardService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * รายได้จากกิจกรรม (คลิกคุณภาพ/หัวใจ/เริ่มจอง) ที่ครบช่วงตรวจสอบ → ยอดรอโอน
 * ดู PartnerRewardService::validateDue()
 */
class ValidatePartnerRewardsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function handle(PartnerRewardService $rewards): void
    {
        $result = $rewards->validateDue();

        if ($result['approved'] > 0 || $result['rejected'] > 0) {
            Log::info('ValidatePartnerRewardsJob completed', $result);
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('ValidatePartnerRewardsJob failed', ['error' => $exception->getMessage()]);
    }
}
