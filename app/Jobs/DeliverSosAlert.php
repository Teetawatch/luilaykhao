<?php

namespace App\Jobs;

use App\Events\SosTriggered;
use App\Models\SmartNotification;
use App\Models\SosAlert;
use App\Models\User;
use App\Services\ConvoyService;
use App\Services\SosParticipantService;
use App\Support\Countries;
use App\Support\MediaDisk;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * ส่งสัญญาณ SOS ให้ผู้รับ "หนึ่งคน"
 *
 * แยกออกมาเป็นงานต่อคนเพราะการยิง FCM เรียงกันในงานเดียวทำให้คนท้ายแถวของรอบ
 * 30 คนอาจรอหลายสิบวินาทีกว่าเครื่องจะดัง และถ้าคนกลางแถวพัง งานทั้งก้อนต้อง
 * retry ใหม่ทั้งหมด แยกแล้ว worker หลายตัวยิงขนานกันและ retry เฉพาะคนที่พลาด
 */
class DeliverSosAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 5;

    public function __construct(private int $sosAlertId, private int $recipientUserId) {}

    public function handle(): void
    {
        $alert = SosAlert::with(['user', 'schedule.trip'])->find($this->sosAlertId);

        if (! $alert || ! $alert->schedule || ! $alert->user) {
            return;
        }

        $sender = $alert->user;
        $tripTitle = $alert->schedule->trip?->title ?? 'ทริป';
        $photoUrl = MediaDisk::url($alert->photo_path);

        // เบอร์ฉุกเฉินท้องถิ่นเดินทางไปกับสัญญาณด้วย — คนที่ได้รับ SOS ที่เนปาล
        // ต้องเห็นเบอร์รถพยาบาลของเนปาล ไม่ใช่ 1669 FCM ส่งได้แต่สตริง จึงเข้ารหัส
        // เป็น JSON ก้อนเดียว (ฝั่งแอปถอดกลับใน SosAlert.fromNotificationData)
        $emergency = Countries::emergency(
            $alert->schedule->trip?->isInternational()
                ? $alert->schedule->trip->country_code
                : null,
        );

        $title = '🆘 ขอความช่วยเหลือ SOS';
        $body = $sender->name.' ขอความช่วยเหลือในทริป '.$tripTitle;

        // ทีมงานคันอื่นในขบวน — บอกให้รู้ว่าเหตุอยู่คันไหน ไม่ใช่คันของตัวเอง
        if (! app(SosParticipantService::class)->includes($alert->schedule, $this->recipientUserId)
            && ! User::find($this->recipientUserId)?->hasAnyRole(['admin', 'operator'])) {
            $convoys = app(ConvoyService::class);
            $position = $convoys->positionOf($convoys->vans($alert->schedule), (int) $alert->schedule_id);
            if ($position !== null) {
                $title = "🆘 SOS ขบวน · คัน {$position}";
            }
        }
        if ($alert->message) {
            $body .= ' — '.$alert->message;
        }

        SmartNotification::send($this->recipientUserId, 'sos_alert', $title, $body, [
            'sos_id' => (string) $alert->id,
            'schedule_id' => (string) $alert->schedule_id,
            'sos_user_name' => (string) $sender->name,
            'contact_phone' => (string) ($alert->contact_phone ?? ''),
            'latitude' => $alert->latitude !== null ? (string) $alert->latitude : '',
            'longitude' => $alert->longitude !== null ? (string) $alert->longitude : '',
            'sos_message' => (string) ($alert->message ?? ''),
            'photo_url' => (string) ($photoUrl ?? ''),
            'emergency_numbers' => $emergency
                ? json_encode($emergency, JSON_UNESCAPED_UNICODE)
                : '',
        ]);

        broadcast(new SosTriggered(
            recipientUserId: $this->recipientUserId,
            sosId: $alert->id,
            scheduleId: $alert->schedule_id,
            userName: $sender->name,
            message: $alert->message,
            contactPhone: $alert->contact_phone,
            latitude: $alert->latitude,
            longitude: $alert->longitude,
            photoUrl: $photoUrl,
        ));
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('DeliverSosAlert failed permanently', [
            'sos_alert_id' => $this->sosAlertId,
            'recipient_user_id' => $this->recipientUserId,
            'error' => $exception->getMessage(),
        ]);
    }
}
