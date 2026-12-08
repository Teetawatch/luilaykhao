<?php

namespace App\Jobs;

use App\Models\ChatCall;
use App\Services\ChatCallService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * ส่งสายเรียกเข้าไปเครื่องปลายทาง — ส่งด้วย dispatchAfterResponse (วิ่งในโปรเซสเดิม
 * ทันทีหลังตอบคนโทร ไม่รอคิว) คนโทรเห็นหน้า "กำลังโทร…" ก่อน แล้วปลายทางดังตามมา
 */
class RingChatCallJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $callId) {}

    public function handle(ChatCallService $calls): void
    {
        $call = ChatCall::find($this->callId);
        if ($call) {
            $calls->ring($call);
        }
    }
}
