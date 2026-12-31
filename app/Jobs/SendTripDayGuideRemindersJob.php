<?php

namespace App\Jobs;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\SmartNotification;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\PickupArrivalService;
use App\Services\TripActivityViewer;
use App\Support\AppLinks;
use App\Support\PickupWaitPolicy;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * "พรุ่งนี้เดินทางแล้ว" — คืนก่อนวันนัด แตะแล้วเปิดคู่มือวันเดินทางในแอป
 *
 * คู่มือ (แอป TripDayGuideScreen) บอกทีละขั้นว่าคืนนี้และพรุ่งนี้ต้องทำอะไร พร้อม
 * เวลารับ จุดรับ ทะเบียนรถของผู้ดูเอง แจ้งเตือนนี้คือประตูเข้าคู่มือตอนที่ลูกค้า
 * กำลังจัดกระเป๋า — เนื้อความบอกเวลาและจุดของแต่ละคนไว้เลย ไม่ต้องแตะก็ได้ใจความ
 *
 * - ส่งเฉพาะคนที่มีแอป (คู่มืออยู่ในแอปเท่านั้น) คนที่ไม่มีแอปยังได้ใบเดินทาง /t/
 *   และ "พรุ่งนี้รอรถตรงนี้" ทาง LINE ตามเดิม
 * - คนที่มีแอปได้ทั้งข้อความนี้และ "พรุ่งนี้รอรถตรงนี้" (SendMeetingSpotRemindersJob)
 *   ในคืนเดียวกัน — เจ้าของเลือกให้ได้ทั้งสอง
 * - ทุกแบบการเดินทาง: รถตู้ (จุดรับ/หมุดของที่นั่งตัวเอง) รอบบิน (จุดนัดสนามบิน)
 *   จอยทริป (เดินทางไปเอง)
 * - "วันนัด" = วันที่ต้องออกจากบ้านจริง ตรงกับแอป (TripDayGuide.meetDayOf):
 *   รอบบินใช้เวลานัดสนามบิน (ไฟลต์ดึกนัดคืนก่อนวันรถออก) ที่เหลือใช้ departs_at
 *   ไม่ตั้งไว้ใช้วันทริป
 * - ครั้งเดียวต่อคนต่อใบ (ใบที่ย้ายรอบนับใหม่) ปิดได้ในหมวด "เตือนความจำ"
 */
class SendTripDayGuideRemindersJob implements ShouldQueue
{
    use Queueable;

    public const TYPE = 'trip_day_guide';

    public const TITLE = 'พรุ่งนี้เดินทางแล้ว! ดูทีละขั้นว่าต้องทำอะไร 🎒';

    public int $tries = 3;

    public int $backoff = 60;

    public function handle(PickupArrivalService $arrivals): void
    {
        $tomorrow = now('Asia/Bangkok')->addDay()->startOfDay();
        $sent = 0;

        Booking::query()
            ->where('status', 'confirmed')
            ->whereNotNull('user_id')
            ->where(fn ($q) => $q->whereNull('force_majeure_at')->orWhereNotNull('force_majeure_resolved_at'))
            ->whereHas('schedule', fn ($q) => $q
                // วันนัดของรอบบินอาจเป็นคืนก่อนวันรถออก — ดึงมาสองวันแล้วคัดใน PHP
                ->where(fn ($q) => $q
                    ->departingOn($tomorrow)
                    ->orWhere(fn ($q) => $q->where('transport_type', TripSchedule::TRANSPORT_FLIGHT)
                        ->departingOn($tomorrow->copy()->addDay())))
                ->where('status', '!=', 'cancelled')
                ->travelMessagesAllowed())
            ->with(['schedule.trip', 'schedule.pickupPoints', 'passengers', 'members', 'pickupPoint'])
            ->orderBy('id')
            ->chunkById(200, function ($bookings) use ($arrivals, $tomorrow, &$sent) {
                foreach ($bookings as $booking) {
                    if (! $this->meetsOn($booking->schedule, $tomorrow)) {
                        continue;
                    }
                    $sent += $this->remind($booking, $arrivals);
                }
            });

        if ($sent > 0) {
            Log::info('SendTripDayGuideRemindersJob: sent '.$sent);
        }
    }

    /** วันที่ลูกค้าต้องออกไปเจอทริป — ตรงกับ TripDayGuide.meetDayOf ในแอป */
    public static function meetDay(TripSchedule $schedule): ?Carbon
    {
        $at = ($schedule->isFlight() ? $schedule->meetingAt() : null)
            ?? $schedule->departs_at
            ?? $schedule->departure_date;

        return $at ? Carbon::parse($at->format('Y-m-d'), 'Asia/Bangkok')->startOfDay() : null;
    }

    private function meetsOn(?TripSchedule $schedule, Carbon $day): bool
    {
        $meet = $schedule ? self::meetDay($schedule) : null;

        return $meet !== null && $meet->toDateString() === $day->toDateString();
    }

    private function remind(Booking $booking, PickupArrivalService $arrivals): int
    {
        $userIds = $booking->members
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->pluck('user_id')
            ->push($booking->user_id)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique();

        $users = User::whereIn('id', $userIds)->get()->keyBy('id');
        $sent = 0;

        foreach ($userIds as $userId) {
            if (! AppLinks::hasApp($users->get($userId))) {
                continue;
            }
            $viewer = TripActivityViewer::resolve($booking, $userId, $arrivals);
            // ทุกที่นั่งของคนนี้แจ้งว่าไม่ไป / ขึ้นรถไปแล้ว — ไม่มีอะไรต้องเตรียม
            if ($viewer === null || $viewer->boarded) {
                continue;
            }
            if ($this->alreadySent($booking, $userId)) {
                continue;
            }

            SmartNotification::send(
                $userId,
                self::TYPE,
                self::TITLE,
                self::bodyFor($booking, $viewer),
                [
                    'booking_ref' => $booking->booking_ref,
                    'schedule_id' => $booking->schedule_id,
                    'route' => 'trip_day_guide',
                ],
            );
            $sent++;
        }

        return $sent;
    }

    /**
     * ใจความของคนนี้: นัดกี่โมง ที่ไหน รอตรงไหน — แล้วชวนแตะเปิดคู่มือ
     * (ภาษาอื่นแปลตอนส่งโดย NotificationTranslator)
     */
    public static function bodyFor(Booking $booking, TripActivityViewer $viewer): string
    {
        $schedule = $booking->schedule;
        $tail = 'แตะดูทีละขั้นว่าคืนนี้และพรุ่งนี้ต้องทำอะไร';

        if ($schedule?->isFlight()) {
            $time = $schedule->meetingAt()?->format('H:i');
            $place = trim((string) $schedule->meeting_point);
            $lead = 'นัดพบทีมงาน'
                .($time ? " {$time} น." : '')
                .($place !== '' ? " ที่ {$place}" : '');

            return "{$lead} — {$tail}";
        }

        if ($booking->is_join_trip) {
            return "จอยทริปเดินทางไปเจอกลุ่มที่จุดนัดเอง — {$tail}";
        }

        $point = $viewer->point;
        $time = $point?->pickup_time ? substr((string) $point->pickup_time, 0, 5) : null;
        if ($time === null && $schedule?->departs_at && $schedule->departs_at->format('H:i') !== '00:00') {
            $time = $schedule->departs_at->format('H:i');
        }

        // กติการถรอได้ไม่เกิน N นาที — บอกพร้อมเวลานัด ไม่ใช่ซ่อนไว้ในเงื่อนไข
        $wait = PickupWaitPolicy::appliesTo($schedule)
            ? ' · รถรอไม่เกิน '.PickupWaitPolicy::minutes().' นาที'
            : '';

        if ($point === null && $viewer->pin !== null) {
            return 'รถมารับตรงหมุดที่คุณปักไว้'.($time ? " {$time} น." : '')."{$wait} — {$tail}";
        }

        $place = trim((string) $point?->pickup_location);
        $landmark = trim((string) $point?->meeting_spot);
        $lead = 'รถมารับ'
            .($time ? " {$time} น." : '')
            .($place !== '' ? " ที่ {$place}" : '')
            .($landmark !== '' ? " (รอตรง {$landmark})" : '');

        return "{$lead}{$wait} — {$tail}";
    }

    /** ครั้งเดียวต่อคนต่อใบ — ใบที่ถูกย้ายรอบนับใหม่หลังย้าย */
    private function alreadySent(Booking $booking, int $userId): bool
    {
        return SmartNotification::where('user_id', $userId)
            ->where('type', self::TYPE)
            ->where('data->booking_ref', $booking->booking_ref)
            ->when($booking->roundChangedAt(), fn ($q, $since) => $q->where('created_at', '>=', $since))
            ->exists();
    }
}
