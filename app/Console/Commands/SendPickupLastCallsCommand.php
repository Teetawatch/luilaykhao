<?php

namespace App\Console\Commands;

use App\Services\PickupArrivalPromptService;
use App\Services\PickupWaitService;
use Illuminate\Console\Command;

/**
 * push "อีก 5 นาทีรถจะออก" ให้คนที่ยังไม่ขึ้นรถ ตามกติการถรอได้ไม่เกิน N นาที
 * (PickupWaitPolicy) — ทุกนาที ส่งครั้งเดียวต่อจุดต่อการกดถึง
 *
 * และถามสตาฟว่า "รถถึงแล้วหรือยัง" ที่จุดที่ยังไม่ได้กด (PickupArrivalPromptService)
 * — ไม่กด = นาฬิการอและปุ่มออกรถไม่ทำงาน
 */
class SendPickupLastCallsCommand extends Command
{
    protected $signature = 'pickups:last-call';

    protected $description = 'Warn travellers who have not boarded that the van leaves in a few minutes';

    public function handle(PickupWaitService $waits, PickupArrivalPromptService $prompts): int
    {
        $sent = $waits->sendLastCalls();

        if ($sent > 0) {
            $this->info("Sent {$sent} last-call push(es).");
        }

        $asked = $prompts->sendPrompts();

        if ($asked > 0) {
            $this->info("Asked staff {$asked} time(s) whether the van has arrived.");
        }

        return self::SUCCESS;
    }
}
