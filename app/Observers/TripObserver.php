<?php

namespace App\Observers;

use App\Jobs\GenerateTripCardImageJob;
use App\Jobs\GenerateTripHeroImagesJob;
use App\Models\Trip;
use App\Services\BroadcastNotificationService;

class TripObserver
{
    /** มากกว่า 0 = กำลังบันทึกทริปแบบไม่ประกาศ "ทริปใหม่" — ดู [withoutNewTripNotice] */
    private static int $quietDepth = 0;

    public function __construct(
        private BroadcastNotificationService $broadcast,
    ) {}

    public function created(Trip $trip): void
    {
        $this->queueCardImage($trip);
        $this->queueHeroImages($trip);

        // A trip created already-live → announce it.
        if ($trip->status === 'active' && self::$quietDepth === 0) {
            $this->broadcast->broadcastNewTrip($trip);
        }
    }

    public function updated(Trip $trip): void
    {
        if ($trip->wasChanged(['thumbnail_image', 'cover_image'])) {
            $this->queueCardImage($trip);
        }
        if ($trip->wasChanged('cover_image')) {
            $this->queueHeroImages($trip);
        }

        // Fire only when a draft/hidden trip is published. The dedupe ledger
        // makes sure toggling status back and forth never re-announces.
        if ($trip->wasChanged('status') && $trip->status === 'active' && self::$quietDepth === 0) {
            $this->broadcast->broadcastNewTrip($trip);
        }
    }

    /**
     * สร้าง/เปิดใช้ทริปโดยไม่ยิง push "ทริปใหม่เปิดให้จองแล้ว" ถึงลูกค้าทุกคน — แอดมิน
     * ปิดสวิตช์ไว้ในหน้าแก้ไขทริป (เช่น ยังไม่มีรอบ อยากประกาศทีหลังด้วยปุ่ม
     * "แจ้งลูกค้าตอนนี้" = POST admin/trips/{id}/announce). ไม่เขียนคีย์กันซ้ำ
     * จึงประกาศทีหลังได้เสมอ
     */
    public static function withoutNewTripNotice(callable $callback): mixed
    {
        self::$quietDepth++;

        try {
            return $callback();
        } finally {
            self::$quietDepth--;
        }
    }

    /** ย่อรูปการ์ดใหม่เมื่อรูปเปลี่ยน — หลัง commit เพื่อให้ job เห็นแถวที่บันทึกแล้ว */
    private function queueCardImage(Trip $trip): void
    {
        if ($trip->cardImageSource() && $trip->cardImageUrl() === null) {
            GenerateTripCardImageJob::dispatch($trip->id)->afterCommit();
        }
    }

    /** ย่อรูปปกหลายขนาดสำหรับ hero/สไลด์ เมื่อรูปปกเปลี่ยน */
    private function queueHeroImages(Trip $trip): void
    {
        if ($trip->cover_image && $trip->heroImageSet() === []) {
            GenerateTripHeroImagesJob::dispatch($trip->id)->afterCommit();
        }
    }
}
