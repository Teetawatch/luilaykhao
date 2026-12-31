<?php

namespace App\Jobs;

use App\Models\FlightUpdate;
use App\Models\SmartNotification;
use App\Models\User;
use App\Services\FlightStatusService;
use App\Services\SosParticipantService;
use App\Services\TripActivityService;
use App\Support\AppLocale;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\App;

/**
 * แจ้งทุกคนในรอบเมื่อเที่ยวบินเปลี่ยน แล้วอัปเดตการ์ดหน้าจอล็อกทันที
 *
 * ประกอบข้อความแยกตามภาษาของผู้รับเอง ไม่รอตัวแปลอัตโนมัติ — ข่าวเปลี่ยนเกตที่มาช้า
 * ไปหนึ่งนาทีมีค่าน้อยลงทุกวินาที
 */
class SendFlightUpdateJob implements ShouldQueue
{
    use Queueable;

    public const TYPE = 'flight_update';

    /** ลองส่งซ้ำ = ลูกค้าได้ push ซ้ำ จึงลองครั้งเดียว */
    public int $tries = 1;

    public function __construct(public int $updateId) {}

    public function handle(FlightStatusService $flights, SosParticipantService $people, TripActivityService $activities): void
    {
        $update = FlightUpdate::with('schedule.trip')->find($this->updateId);
        $schedule = $update?->schedule;
        if (! $schedule || $schedule->status === 'cancelled') {
            return;
        }

        // การ์ดหน้าจอล็อกเปลี่ยนเสมอ แม้ผู้แจ้งเลือกไม่ส่งแจ้งเตือน
        try {
            $activities->syncSchedule($schedule);
        } catch (\Throwable $e) {
            report($e);
        }

        if (! $update->notified) {
            return;
        }

        $ids = $people->userIds($schedule)
            ->reject(fn (int $id) => $id === (int) $update->created_by)
            ->values();
        $locales = User::whereIn('id', $ids)->pluck('locale', 'id');
        $previous = App::getLocale();

        try {
            foreach ($ids->groupBy(fn (int $id) => AppLocale::normalise($locales[$id] ?? null) ?? AppLocale::THAI) as $locale => $group) {
                App::setLocale($locale);
                $text = $flights->pushText($schedule, $update);
                SmartNotification::sendMany($group->all(), self::TYPE, $text['title'], $text['body'], [
                    'route' => 'travel',
                    'schedule_id' => $schedule->id,
                    'leg_id' => $update->leg_id,
                ]);
            }
        } finally {
            App::setLocale($previous);
        }

        $update->update(['recipients' => $ids->count()]);
    }
}
