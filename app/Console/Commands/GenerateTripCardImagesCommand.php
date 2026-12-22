<?php

namespace App\Console\Commands;

use App\Jobs\GenerateTripCardImageJob;
use App\Jobs\GenerateTripHeroImagesJob;
use App\Models\Trip;
use Illuminate\Console\Command;

/**
 * ย่อรูปการ์ดของทริปที่มีอยู่แล้วก่อนมีฟีเจอร์นี้ — ทริปใหม่/รูปที่เปลี่ยนทีหลัง
 * TripObserver สั่งย่อให้เอง รันครั้งเดียวหลัง deploy (รันซ้ำได้ ข้ามทริปที่ย่อแล้ว)
 */
class GenerateTripCardImagesCommand extends Command
{
    protected $signature = 'trips:card-images {--sync : ย่อในคำสั่งนี้เลย ไม่ส่งเข้าคิว}';

    protected $description = 'Generate downscaled card images for trips that do not have one for their current picture.';

    public function handle(): int
    {
        $queued = 0;
        $heroes = 0;
        Trip::query()->orderBy('id')->each(function (Trip $trip) use (&$queued, &$heroes) {
            if ($trip->cardImageSource() && $trip->cardImageUrl() === null) {
                $this->option('sync')
                    ? GenerateTripCardImageJob::dispatchSync($trip->id)
                    : GenerateTripCardImageJob::dispatch($trip->id);
                $queued++;
            }
            // รูปปกหลายขนาดของ hero/สไลด์หน้าแรก (เพิ่มทีหลัง — คำสั่งเดียวกันทำให้ครบ)
            if ($trip->cover_image && $trip->heroImageSet() === []) {
                $this->option('sync')
                    ? GenerateTripHeroImagesJob::dispatchSync($trip->id)
                    : GenerateTripHeroImagesJob::dispatch($trip->id);
                $heroes++;
            }
        });

        $verb = $this->option('sync') ? 'ย่อแล้ว ' : 'ส่งเข้าคิว ';
        $this->info($verb."รูปการ์ด {$queued} ทริป · รูปปกหลายขนาด {$heroes} ทริป");

        return self::SUCCESS;
    }
}
