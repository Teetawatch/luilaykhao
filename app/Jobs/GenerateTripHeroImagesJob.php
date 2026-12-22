<?php

namespace App\Jobs;

use App\Models\Trip;
use App\Support\MediaDisk;
use App\Support\Thumbnailer;
use App\Support\TripListCache;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

/**
 * ย่อรูปปกของทริปเป็นหลายความกว้าง ([WIDTHS]) สำหรับ srcset ของ hero หน้าทริปและสไลด์หน้าแรก
 * — เดิมโหลดรูปปกขนาดเต็มที่แอดมินอัปโหลด (หลาย MB) แม้บนมือถือ ซึ่งเป็นรูปแรกที่ต้องขึ้น
 *
 * ย่อเฉพาะรูปที่อยู่บน storage ของเราเอง (เหมือน GenerateTripCardImageJob) — รูปจากที่อื่น
 * ใช้ cover_image เดิมต่อไป
 */
class GenerateTripHeroImagesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** มือถือ 2x (414×2) / แท็บเล็ต-โน้ตบุ๊ก / จอใหญ่ — ใหญ่กว่า 1920 ได้ประโยชน์น้อยแต่ไฟล์โตมาก */
    public const WIDTHS = [828, 1280, 1920];

    public int $tries = 3;

    public int $timeout = 180;

    public function __construct(public int $tripId) {}

    public function handle(): void
    {
        $trip = Trip::find($this->tripId);
        if (! $trip) {
            return;
        }

        $source = $trip->cover_image;
        if (! $source || $trip->hero_image_source === $source) {
            return; // ไม่มีรูปปก หรือย่อรูปนี้ไว้แล้ว
        }

        $disk = Storage::disk(MediaDisk::name());
        $path = GenerateTripCardImageJob::diskPathFor($source, $disk->url(''));
        if ($path === null || ! $disk->exists($path)) {
            return;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'hero_');
        if ($tmp === false) {
            return;
        }

        try {
            $stream = $disk->readStream($path);
            if (! $stream) {
                return;
            }
            $local = fopen($tmp, 'w');
            stream_copy_to_stream($stream, $local);
            fclose($local);
            fclose($stream);

            $result = Thumbnailer::widths($tmp, self::WIDTHS);
            if (! $result) {
                return; // GD อ่านไม่ออก (เช่น HEIC) — hero ใช้รูปเต็มต่อไป
            }

            $hash = substr(md5($source), 0, 12);
            $contentType = $result['format'] === 'webp' ? 'image/webp' : 'image/jpeg';
            $urls = [];
            foreach ($result['images'] as $width => $data) {
                $heroPath = "trips/{$trip->id}/hero-{$hash}-{$width}.{$result['format']}";
                $disk->put($heroPath, $data, ['visibility' => 'public', 'ContentType' => $contentType]);
                $urls[(string) $width] = $disk->url($heroPath);
            }

            // แอดมินอาจเปลี่ยนรูปปกระหว่างย่อ — บันทึกเฉพาะเมื่อยังเป็นรูปเดิม (job รอบใหม่จะทำรูปใหม่)
            if ($trip->fresh()?->cover_image !== $source) {
                return;
            }

            $trip->forceFill([
                'hero_images' => $urls,
                'hero_image_source' => $source,
            ])->saveQuietly();
            // saveQuietly ไม่ยิง event — ทิ้งแคชรายการทริปเองให้สไลด์หน้าแรกได้รูปใหม่ทันที
            TripListCache::flush();
        } finally {
            @unlink($tmp);
        }
    }
}
