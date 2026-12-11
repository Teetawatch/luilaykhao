<?php

namespace App\Jobs;

use App\Services\TransferBookingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * รถรับส่งที่สั่งแล้วไม่จ่าย (ค้างเกิน 24 ชม. หรือใกล้เวลารับเกินกว่าจะหารถทัน) — ถอดออก
 * จากใบจอง ดู TransferBookingService::expireOverdue
 */
class ExpireTransferBookingsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function handle(TransferBookingService $transfers): void
    {
        $result = $transfers->expireOverdue();

        if ($result['paid'] > 0 || $result['cancelled'] > 0) {
            Log::info('ExpireTransferBookingsJob completed', $result);
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('ExpireTransferBookingsJob failed', ['error' => $exception->getMessage()]);
    }
}
