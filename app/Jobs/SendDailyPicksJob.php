<?php

namespace App\Jobs;

use App\Services\DailyPickService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * ข่าวประจำวัน — ตั้งเวลาไว้ 12:00 (midday) และ 19:30 (evening) ดู DailyPickService
 *
 * ไม่ retry: งานที่ล้มกลางทางส่งให้บางคนไปแล้ว ส่วน run() ก็กันรอบซ้ำในวันเดียวกันอยู่แล้ว
 */
class SendDailyPicksJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $slot) {}

    public function handle(DailyPickService $picks): void
    {
        $picks->run($this->slot);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('SendDailyPicksJob failed', [
            'slot' => $this->slot,
            'error' => $exception->getMessage(),
        ]);
    }
}
