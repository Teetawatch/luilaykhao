<?php

namespace App\Jobs;

use App\Models\SmartNotification;
use App\Models\SosAlert;
use App\Support\AppLocale;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * บอกคนที่กด SOS ว่ามีคนจากทีมรับเรื่องแล้ว — ส่งหาเจ้าของเคสคนเดียว
 *
 * ข้อความสร้างในภาษาของคนรับเอง (AppLocale::withUser) เพราะ type `sos_*`
 * ข้ามคิวแปลของ NotificationTranslator โดยตั้งใจ (ต้องถึงทันที) — คนต่างชาติที่
 * กด SOS คือคนที่อ่านข้อความไทยไม่ออกในตอนที่ต้องการคำตอบที่สุด
 */
class NotifySosAcknowledged implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 5;

    public function __construct(private int $sosAlertId) {}

    public function handle(): void
    {
        $alert = SosAlert::with(['user', 'acknowledger'])->find($this->sosAlertId);

        if (! $alert || ! $alert->user || ! $alert->acknowledged_at) {
            return;
        }

        [$title, $body] = AppLocale::withUser($alert->user, function () use ($alert) {
            $name = $alert->acknowledger?->name ?: __('ทีมงาน');

            $body = match ($alert->acknowledged_role) {
                SosAlert::ACK_OFFICE => __('ทีมงานออฟฟิศ (:name) รับเรื่องแล้ว กำลังประสานความช่วยเหลือ — อยู่ในที่ปลอดภัยและเปิดแอปค้างไว้', ['name' => $name]),
                SosAlert::ACK_DRIVER => __('คนขับ (:name) รับเรื่องแล้ว กำลังช่วยคุณ — อยู่ในที่ปลอดภัยและเปิดแอปค้างไว้', ['name' => $name]),
                default => __('สตาฟ (:name) รับเรื่องแล้ว กำลังช่วยคุณ — อยู่ในที่ปลอดภัยและเปิดแอปค้างไว้', ['name' => $name]),
            };

            return [__('✋ ทีมงานรับเรื่อง SOS ของคุณแล้ว'), $body];
        });

        SmartNotification::send($alert->user_id, 'sos_acknowledged', $title, $body, [
            'sos_id' => (string) $alert->id,
            'schedule_id' => (string) $alert->schedule_id,
        ]);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('NotifySosAcknowledged failed permanently', [
            'sos_alert_id' => $this->sosAlertId,
            'error' => $exception->getMessage(),
        ]);
    }
}
