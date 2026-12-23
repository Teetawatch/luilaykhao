<?php

namespace App\Console\Commands;

use App\Services\PickupArrivalStatsService;
use Illuminate\Console\Command;

/**
 * บันทึกเวลารถถึงจุดรับจริงเทียบนัดของรอบที่จบแล้ว (คืนละครั้ง) — ใช้เตือนแอดมินตอนเปิด
 * รอบช่วงหยุดยาว ดู PickupArrivalStatsService
 */
class RecordPickupArrivalsCommand extends Command
{
    protected $signature = 'pickup-arrivals:record';

    protected $description = 'บันทึกเวลารถถึงจุดรับจริงของรอบที่จบแล้ว (สถิติวันปกติ/หยุดยาว)';

    public function handle(PickupArrivalStatsService $stats): int
    {
        $count = $stats->recordEnded();
        $this->info("บันทึกแล้ว {$count} จุด");

        return self::SUCCESS;
    }
}
