<?php

namespace App\Jobs;

use App\Models\TravelFile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * ลบเอกสารเดินทางของทริปที่จบไปนานแล้ว — ในไฟล์มีชื่อเต็ม เลขพาสปอร์ต เลขกรมธรรม์
 *
 * เก็บไว้ {@see RETENTION_DAYS} วันหลังวันกลับ เผื่อเคลมประกันหรือขอคืนภาษี
 * ใบจองที่ยกเลิกแล้วลบรอบถัดไปเลย
 */
class PurgeTravelFilesJob implements ShouldQueue
{
    use Queueable;

    public const RETENTION_DAYS = 90;

    public int $tries = 1;

    public int $timeout = 300;

    public function handle(): void
    {
        $cutoff = now('Asia/Bangkok')->subDays(self::RETENTION_DAYS)->toDateString();
        $deleted = 0;

        TravelFile::query()
            ->where(fn (Builder $q) => $q
                ->whereHas('booking', fn (Builder $booking) => $booking->whereIn('status', ['cancelled', 'refunded']))
                ->orWhereHas('schedule', fn (Builder $schedule) => $schedule
                    ->whereDate('return_date', '<', $cutoff)
                    ->orWhere(fn (Builder $oneDay) => $oneDay
                        ->whereNull('return_date')
                        ->whereDate('departure_date', '<', $cutoff))))
            ->orderBy('id')
            ->chunkById(200, function ($files) use (&$deleted) {
                foreach ($files as $file) {
                    $file->delete();
                    $deleted++;
                }
            });

        if ($deleted > 0) {
            Log::info('PurgeTravelFilesJob: ลบเอกสารเดินทางของทริปที่จบแล้ว', ['files' => $deleted]);
        }
    }
}
