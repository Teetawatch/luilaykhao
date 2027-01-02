<?php

namespace App\Jobs;

use App\Models\Booking;
use App\Models\Review;
use App\Models\ReviewReminderOptOut;
use App\Models\SmartNotification;
use App\Models\TripSchedule;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * เตือนซ้ำคนที่ยังไม่รีวิว หลังคำชวนแรกตอน 20:00 ของวันสุดท้าย (SendReviewInvitesJob)
 * — วันที่ 1 และวันที่ 4 หลังจบทริป แล้วหยุด รวมคำชวนแรกไม่เกิน 3 ครั้งต่อคนต่อใบจอง
 *
 * ไม่เตือน: คนที่รีวิวแล้ว, คนที่กด "ไม่ต้องถามอีก" (ReviewReminderOptOut), ใบที่ไม่มีใคร
 * ได้ไปจริง และแอดมิน/โอเปอเรเตอร์ที่จองแทนลูกค้าจากบัญชีตัวเอง คนเดียวมีหลายทริปค้าง
 * ได้วันละข้อความเดียว
 *
 * ใช้ type `review_invite` เดิม แอปทุกรุ่นจึงเปิดหน้ารีวิวให้เมื่อแตะ และลูกค้าปิดได้ที่
 * หมวดเดียวกัน แยกแต่ละรอบด้วย `data.reminder`
 */
class SendReviewRemindersJob implements ShouldQueue
{
    use Queueable;

    /** จำนวนวันหลังวันสุดท้ายของทริป => ชื่อรอบที่เก็บใน data.reminder */
    private const STEPS = [
        1 => 'day1',
        4 => 'day4',
    ];

    public int $tries = 3;

    public int $backoff = 60;

    public function handle(): void
    {
        $today = now(TripSchedule::REVIEW_AVAILABLE_TIMEZONE);
        $sent = 0;
        /** @var array<int, true> $handled คนที่ได้ข้อความเตือนของวันนี้แล้ว */
        $handled = [];

        foreach (self::STEPS as $days => $step) {
            $bookings = $this->bookingsEndedOn($today->copy()->subDays($days)->toDateString());
            if ($bookings->isEmpty()) {
                continue;
            }

            $skip = $this->settledTravellers($bookings->modelKeys());
            $recipients = $bookings->mapWithKeys(fn (Booking $b) => [$b->id => $b->accessUserIds()]);
            $users = User::with('roles')->findMany($recipients->flatten()->unique())->keyBy('id');

            foreach ($bookings as $booking) {
                foreach ($recipients[$booking->id] as $userId) {
                    if (isset($handled[$userId])
                        || isset($skip["{$booking->id}:{$userId}"])
                        || $booking->isBookedOnBehalfBy($users->get($userId))) {
                        continue;
                    }

                    $handled[$userId] = true;
                    if ($this->alreadyReminded($booking, $userId, $step)) {
                        continue;
                    }

                    [$title, $body] = $this->message($step, $booking->schedule->trip?->title ?? 'ทริปของคุณ');
                    SmartNotification::send($userId, 'review_invite', $title, $body, [
                        'booking_ref' => $booking->booking_ref,
                        'trip_id' => $booking->schedule->trip_id,
                        'schedule_id' => $booking->schedule_id,
                        'route' => 'booking',
                        'reminder' => $step,
                    ]);
                    $sent++;
                }
            }
        }

        Log::info('SendReviewRemindersJob completed', ['sent' => $sent]);
    }

    /** @return Collection<int, Booking> */
    private function bookingsEndedOn(string $date): Collection
    {
        return Booking::query()
            ->where('status', 'confirmed')
            ->whereHas('schedule', fn ($query) => $query
                ->where('status', '!=', 'cancelled')
                ->whereDate('return_date', $date))
            // ทุกคนในใบแจ้งว่าไม่ไปหรือไม่ทันรถ = ไม่มีทริปให้รีวิว (ใบที่ไม่มีรายชื่อยังเตือนตามปกติ)
            ->where(fn ($query) => $query
                ->whereDoesntHave('passengers')
                ->orWhereHas('passengers', fn ($q) => $q
                    ->whereNotNull('checked_in_at')
                    ->orWhere(fn ($q2) => $q2->whereNull('not_going_at')->whereNull('missed_pickup_at'))))
            ->with('schedule.trip')
            ->orderBy('id')
            ->get();
    }

    /**
     * คนที่ไม่ต้องเตือนแล้ว: รีวิวไปแล้ว หรือกด "ไม่ต้องถามอีก"
     *
     * @param  array<int, int>  $bookingIds
     * @return array<string, true> คีย์ "booking:user"
     */
    private function settledTravellers(array $bookingIds): array
    {
        $settled = [];
        foreach ([Review::class, ReviewReminderOptOut::class] as $model) {
            foreach ($model::whereIn('booking_id', $bookingIds)->get(['booking_id', 'user_id']) as $row) {
                $settled["{$row->booking_id}:{$row->user_id}"] = true;
            }
        }

        return $settled;
    }

    private function alreadyReminded(Booking $booking, int $userId, string $step): bool
    {
        return SmartNotification::where('user_id', $userId)
            ->where('type', 'review_invite')
            ->where('data->booking_ref', $booking->booking_ref)
            ->where('data->reminder', $step)
            ->exists();
    }

    /** @return array{0: string, 1: string} หัวข้อมีคำแปลใน lang/{en,zh}.json */
    private function message(string $step, string $tripTitle): array
    {
        return $step === 'day1'
            ? [
                'เล่าเรื่องทริปให้เราฟังหน่อยครับ',
                "{$tripTitle} เป็นอย่างไรบ้างครับ ใช้เวลาสัก 1 นาที รีวิวของคุณช่วยให้คนที่กำลังเลือกทริปตัดสินใจได้ง่ายขึ้นครับ",
            ]
            : [
                'ยังรอฟังเรื่องทริปของคุณอยู่ครับ',
                "{$tripTitle} เป็นอย่างไรบ้างครับ เลือกดาวกับคำรีวิวสั้น ๆ ก็ส่งได้เลย นี่เป็นข้อความเตือนครั้งสุดท้ายของทริปนี้ครับ",
            ];
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('SendReviewRemindersJob failed permanently', [
            'error' => $exception->getMessage(),
        ]);
    }
}
