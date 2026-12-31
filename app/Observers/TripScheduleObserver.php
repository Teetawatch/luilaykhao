<?php

namespace App\Observers;

use App\Jobs\ProcessWaitlistJob;
use App\Models\TravelFile;
use App\Models\TripSchedule;
use App\Services\BroadcastNotificationService;
use App\Services\ConvoyService;
use App\Services\ForceMajeureService;
use App\Services\TripAlertService;
use Illuminate\Support\Facades\Log;

class TripScheduleObserver
{
    /** ฟิลด์ที่เปลี่ยนแล้วการนับขั้นต่ำรวมทั้งขบวนอาจเปลี่ยน — ดู ConvoyService::syncCoverage */
    private const CONVOY_FIELDS = [
        'booked_seats', 'status', 'departure_date', 'departs_at', 'trip_id', 'is_charter', 'min_seats',
    ];

    /** มากกว่า 0 = กำลังเปิดรอบแบบเงียบ — ดู [withoutNewRoundNotice] */
    private static int $quietDepth = 0;

    public function __construct(
        private TripAlertService $tripAlertService,
        private BroadcastNotificationService $broadcast,
    ) {}

    public function created(TripSchedule $schedule): void
    {
        $this->syncConvoyCoverage($schedule);

        if ($schedule->status === 'open') {
            $this->notifyNewRound($schedule);
        }

        if ($schedule->flash_sale_enabled) {
            $this->broadcast->broadcastFlashSale($schedule);
        }
    }

    public function updated(TripSchedule $schedule): void
    {
        if ($schedule->wasChanged(self::CONVOY_FIELDS)) {
            $this->syncConvoyCoverage($schedule);

            // ย้ายวัน/ทริป — ขบวนเดิมที่รอบนี้เพิ่งออกมาต้องคิดใหม่ด้วย
            if ($schedule->wasChanged(['trip_id', 'departure_date'])) {
                $this->syncConvoyCoverage($schedule, original: true);
            }
        }

        // Fire only when a draft/closed schedule transitions into being bookable.
        if ($schedule->wasChanged('status') && $schedule->status === 'open') {
            $this->notifyNewRound($schedule);
            // ที่นั่งที่ว่างระหว่างปิดรับจองยังไม่ได้แจกให้คิวรอ (WaitlistService::processSchedule)
            ProcessWaitlistJob::dispatch($schedule->id)->afterCommit();
        }

        // Announce when a flash sale is switched on, or its terms change while on.
        // broadcastFlashSale self-guards on flashSaleActive(), so a sale scheduled
        // to start later no-ops here and is announced by StartScheduledFlashSalesJob
        // once its start passes. The dedupe ledger keeps this to one push per sale.
        $flashTermsChanged = $schedule->wasChanged([
            'flash_sale_enabled', 'flash_sale_price', 'flash_sale_starts_at', 'flash_sale_ends_at',
        ]);
        if ($schedule->flash_sale_enabled && $flashTermsChanged) {
            $this->broadcast->broadcastFlashSale($schedule);
        }
    }

    /** แถวเอกสารหายตามรอบ (cascade) แต่ไฟล์ไม่หาย — ลบเองก่อน */
    public function deleting(TripSchedule $schedule): void
    {
        TravelFile::where('schedule_id', $schedule->id)->get()->each->delete();
    }

    public function deleted(TripSchedule $schedule): void
    {
        $this->syncConvoyCoverage($schedule);
    }

    private function syncConvoyCoverage(TripSchedule $schedule, bool $original = false): void
    {
        $tripId = $original ? $schedule->getOriginal('trip_id') : $schedule->trip_id;
        $date = $original ? $schedule->getOriginal('departure_date') : $schedule->departure_date;

        if (! $tripId || ! $date) {
            return;
        }

        try {
            app(ConvoyService::class)->syncCoverage(
                (int) $tripId,
                $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : substr((string) $date, 0, 10),
            );
        } catch (\Throwable $e) {
            // ธงนี้แค่ช่วยไม่ให้เตือนคนไม่ครบผิดคัน — พังแล้วต้องไม่ล้มการบันทึกรอบ/การจอง
            Log::warning('TripScheduleObserver: sync convoy coverage failed', [
                'schedule_id' => $schedule->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * เปิดรอบโดยไม่ประกาศ "เปิดรอบใหม่" ให้ลูกค้า — แอดมินเปิดรอบทีละเยอะ ๆ (ทั้งปี)
     * แล้วไม่อยากให้มือถือลูกค้าเด้งทีละรอบ จะประกาศรวมครั้งเดียวทีหลังก็ได้
     * (BroadcastNotificationService::broadcastNewRounds) คนที่รอเลือกรอบใหม่เพราะ
     * เหตุสุดวิสัยยังได้รับแจ้งตามปกติ เพราะนั่นคืองานบริการ ไม่ใช่การตลาด
     */
    public static function withoutNewRoundNotice(callable $callback): mixed
    {
        self::$quietDepth++;

        try {
            return $callback();
        } finally {
            self::$quietDepth--;
        }
    }

    /**
     * Alert subscribers of this trip and broadcast the new round to the whole
     * customer base. Both senders dedupe internally, so re-entry is safe.
     */
    private function notifyNewRound(TripSchedule $schedule): void
    {
        if (self::$quietDepth === 0) {
            $this->tripAlertService->notifyNewSchedule($schedule);
            $this->broadcast->broadcastNewSchedule($schedule);
        }

        // คนที่รอบเดิมถูกเลื่อนเพราะเหตุสุดวิสัยและยังรอเลือกรอบ — บอกเขาก่อนใคร
        try {
            app(ForceMajeureService::class)->announceNewRound($schedule);
        } catch (\Throwable $e) {
            Log::warning('Force majeure new-round notice failed', [
                'schedule_id' => $schedule->id,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
