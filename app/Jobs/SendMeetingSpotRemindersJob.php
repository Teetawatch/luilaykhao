<?php

namespace App\Jobs;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\SmartNotification;
use App\Services\PickupArrivalService;
use App\Services\TripActivityViewer;
use App\Support\PickupWaitPolicy;
use App\Support\TransitLines;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * "พรุ่งนี้รอรถตรงนี้" — คืนก่อนวันรถออก ส่งคู่มือจุดนัดของที่นั่งแต่ละคน
 *
 * ลูกค้าถามในแชทว่า "รอตรงไหน" ทั้งที่อยู่ที่จุดรับแล้ว เพราะชื่อจุดบอกแค่ตัวสถานที่
 * ข้อความนี้ส่งเฉพาะจุดที่แอดมินกรอกคู่มือ (จุดสังเกต/รูปทีละขั้น) ไว้แล้วเท่านั้น
 * จุดที่ยังไม่มีคู่มือไม่ส่ง — ข้อความที่บอกแค่ชื่อจุดซ้ำกับเตือนวันเดินทางที่มีอยู่แล้ว
 *
 * คนละคนในใบเดียวกันขึ้นคนละจุดได้: เจ้าของได้จุดของที่นั่งที่ไม่มีเพื่อนถือ
 * เพื่อนที่ผูกที่นั่งได้จุดของตัวเอง (TripActivityViewer ตัวเดียวกับการ์ดหน้าจอล็อก)
 * คนที่ไม่มีแอปได้ทาง LINE พร้อมลิงก์ใบเดินทาง /t/ ซึ่งมีรูปทีละขั้นอยู่ในนั้น
 *
 * คนที่มีแอปได้ทั้งข้อความนี้และ "พรุ่งนี้เดินทางแล้ว" (SendTripDayGuideRemindersJob
 * เปิดคู่มือวันเดินทาง) ในคืนเดียวกัน — เจ้าของเลือกให้ได้ทั้งสอง (2026-12-05)
 */
class SendMeetingSpotRemindersJob implements ShouldQueue
{
    use Queueable;

    public const TYPE = 'meeting_spot_reminder';

    public int $tries = 3;

    public int $backoff = 60;

    public function handle(PickupArrivalService $arrivals): void
    {
        $sent = 0;

        Booking::query()
            ->where('status', 'confirmed')
            ->whereNotNull('user_id')
            ->where('is_join_trip', false)
            ->where(fn ($q) => $q->whereNull('force_majeure_at')->orWhereNotNull('force_majeure_resolved_at'))
            ->whereHas('schedule', fn ($q) => $q
                // เวลาไทย — ดู AskTripAttendanceJob
                ->departingOn(now('Asia/Bangkok')->addDay())
                ->where('status', '!=', 'cancelled')
                ->travelMessagesAllowed())
            ->with(['schedule.trip', 'schedule.pickupPoints', 'passengers', 'members', 'pickupPoint'])
            ->orderBy('id')
            ->chunkById(200, function ($bookings) use ($arrivals, &$sent) {
                foreach ($bookings as $booking) {
                    if ($booking->schedule?->isFlight()) {
                        continue;
                    }
                    $sent += $this->remind($booking, $arrivals);
                }
            });

        if ($sent > 0) {
            Log::info('SendMeetingSpotRemindersJob: sent '.$sent);
        }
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

        $sent = 0;

        foreach ($userIds as $userId) {
            $guide = TripActivityViewer::resolve($booking, $userId, $arrivals)?->point?->meetingGuide();
            if ($guide === null || ($guide['landmark'] === null && $guide['steps'] === [] && $guide['transit'] === [])) {
                continue;
            }
            if ($this->alreadySent($booking, $userId)) {
                continue;
            }

            $booking->ensureBriefToken();
            $time = $guide['pickup_time'] ? ' เวลา '.substr((string) $guide['pickup_time'], 0, 5).' น.' : '';
            // กติการถรอได้ไม่เกิน N นาที — ข้อความนี้ไปถึง LINE ด้วย (คนไม่มีแอป)
            if (PickupWaitPolicy::appliesTo($booking->schedule)) {
                $time .= ' (รถรอไม่เกิน '.PickupWaitPolicy::minutes().' นาที)';
            }
            // นั่งรถไฟฟ้ามา — "ลง BTS อโศก ทางออก 3" บอกไปพร้อมกันเลย
            $transit = TransitLines::summary($guide['transit']);
            $train = $transit !== null ? " ลง {$transit}" : '';
            $body = match (true) {
                $guide['landmark'] !== null => "{$guide['pickup_location']}{$time}{$train} — รอตรง {$guide['landmark']} แตะเพื่อดูรูปทางเดินไปจุดรอรถ",
                $guide['steps'] !== [] => "{$guide['pickup_location']}{$time}{$train} — แตะเพื่อดูรูปทางเดินไปจุดรอรถทีละขั้น",
                default => "{$guide['pickup_location']}{$time} — นั่งรถไฟฟ้ามา{$train} แตะเพื่อดูทางไปจุดรอรถ",
            };

            SmartNotification::send(
                $userId,
                self::TYPE,
                'พรุ่งนี้รอรถตรงนี้ 📍',
                $body,
                [
                    'booking_ref' => $booking->booking_ref,
                    'schedule_id' => $booking->schedule_id,
                    'pickup_point_id' => $guide['point_id'],
                    'route' => 'trip_day',
                    // คนที่ได้ทาง LINE — ใบเดินทางมีรูปทีละขั้นและปุ่มนำทาง
                    'web_url' => $booking->briefUrl(),
                ],
            );
            $sent++;
        }

        return $sent;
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
