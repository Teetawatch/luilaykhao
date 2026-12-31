<?php

namespace App\Jobs;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\BookingPassenger;
use App\Models\SmartNotification;
use App\Models\TravelFile;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\TravelReadinessService;
use App\Support\AppLocale;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;

/**
 * เตือนสิ่งที่ลูกค้ายังต้องทำก่อนบิน (วีซ่า ประกันที่ซื้อเอง บัตรขาเข้า พาสปอร์ต)
 *
 * ส่งวันที่เหลือ 14, 7, 3, 1 วัน และวันแรกที่กรอกบัตรขาเข้าได้ เฉพาะคนที่ยังขาด
 * พาสปอร์ตที่ยังไม่กรอกมีงานเตือนของตัวเองจนถึงวันที่ 10 ก่อนเดินทาง จึงพูดซ้ำที่นี่
 * เฉพาะเมื่อเหลือไม่เกินสัปดาห์
 */
class SendTravelReadinessRemindersJob implements ShouldQueue
{
    use Queueable;

    public const TYPE = 'travel_readiness_reminder';

    public const DAYS = [14, 7, 3, 1];

    public int $tries = 1;

    public int $timeout = 600;

    public function handle(TravelReadinessService $readiness): void
    {
        $today = now('Asia/Bangkok')->startOfDay();

        TripSchedule::with('trip')
            ->where('status', '!=', 'cancelled')
            ->whereDate('departure_date', '>', $today->toDateString())
            ->whereDate('departure_date', '<=', $today->copy()->addDays(31)->toDateString())
            ->where(fn ($q) => $q->where('transport_type', TripSchedule::TRANSPORT_FLIGHT)
                ->orWhereHas('trip', fn ($trip) => $trip->where('destination_type', 'international')))
            ->get()
            ->reject(fn (TripSchedule $schedule) => $schedule->holdsTravelMessages())
            ->each(function (TripSchedule $schedule) use ($readiness, $today) {
                $days = (int) $today->diffInDays($schedule->departure_date->copy()->shiftTimezone('Asia/Bangkok')->startOfDay());
                $card = $readiness->requirements($schedule)['arrival_card'];
                $opensToday = $card && $readiness->arrivalCardOpensOn($schedule, $card['days'])?->toDateString() === $today->toDateString();

                if (in_array($days, self::DAYS, true) || $opensToday) {
                    $this->remindRound($readiness, $schedule, $days);
                }
            });
    }

    private function remindRound(TravelReadinessService $readiness, TripSchedule $schedule, int $days): void
    {
        $bookings = Booking::with(['passengers', 'members'])
            ->where('schedule_id', $schedule->id)
            ->where('status', 'confirmed')
            ->get()
            ->each(fn (Booking $booking) => $booking->setRelation('schedule', $schedule));
        $files = TravelFile::where('schedule_id', $schedule->id)->get();
        $answers = $readiness->answers($schedule, $bookings->flatMap(fn (Booking $b) => $b->passengers->pluck('id')));

        foreach ($bookings as $booking) {
            $linked = $booking->members
                ->where('status', BookingMember::STATUS_ACTIVE)
                ->whereNotNull('user_id')
                ->whereNotNull('passenger_id')
                ->keyBy(fn (BookingMember $member) => (int) $member->passenger_id);

            // เพื่อนที่ผูกชื่อแล้วดูแลของตัวเอง ที่เหลือเป็นของคนจอง
            $booking->passengers
                ->reject(fn (BookingPassenger $p) => $p->isNotGoing())
                ->groupBy(fn (BookingPassenger $p) => (int) ($linked->get((int) $p->id)?->user_id ?? $booking->user_id))
                ->each(function (Collection $people, int $userId) use ($readiness, $schedule, $booking, $files, $answers, $days) {
                    if ($userId > 0) {
                        $this->remindUser($readiness, $schedule, $booking, $people, $userId, $files, $answers, $days);
                    }
                });
        }
    }

    private function remindUser(
        TravelReadinessService $readiness,
        TripSchedule $schedule,
        Booking $booking,
        Collection $people,
        int $userId,
        Collection $files,
        Collection $answers,
        int $days,
    ): void {
        AppLocale::withUser(User::find($userId), function () use ($readiness, $schedule, $booking, $people, $userId, $files, $answers, $days) {
            $todo = $people->flatMap(fn (BookingPassenger $passenger) => $readiness
                ->actionable($readiness->itemsFor($booking, $passenger, $files, $answers->get($passenger->id, collect())))
                ->reject(fn (array $item) => $item['item'] === 'passport' && $days > 7)
                ->map(fn (array $item) => ['label' => $item['label'], 'name' => $passenger->displayName()]));

            if ($todo->isEmpty()) {
                return;
            }

            $lines = $todo->groupBy('label')
                ->map(fn (Collection $rows, string $label) => $people->count() > 1
                    ? $label.' ('.$rows->pluck('name')->implode(', ').')'
                    : $label);

            SmartNotification::send(
                $userId,
                self::TYPE,
                AppLocale::choice('อีก :count วันเดินทาง ยังเหลือเรื่องที่ต้องทำ', $days),
                $lines->implode(' · '),
                ['route' => 'travel', 'booking_ref' => $booking->booking_ref, 'schedule_id' => $schedule->id],
            );
        });
    }
}
