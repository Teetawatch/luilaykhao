<?php

namespace App\Services;

use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ทัวร์ส่วนตัว (เฟส 3 ของทัวร์ครึ่งวัน) — ลูกค้าเลือกวัน เวลา จำนวนคน แล้วจองได้ทันทีในราคา
 * ต่อคนตามขนาดกลุ่มที่แอดมินตั้ง ต่างจากคำขอเหมาทริป (CharterRequestService) ที่ต้องรอ
 * ทีมงานเสนอราคา
 *
 * กดจอง = ระบบเปิด "รอบเหมา" (is_charter) ให้ลูกค้าคนเดียว (private_user_id) แล้วส่งเข้า
 * หน้าจองปกติด้วยรอบนั้น รอบที่ยังไม่มีการจองถูกกันคิวไว้ HOLD_MINUTES แล้วลบทิ้ง
 * (cleanup) — คิวต่อวันของทริป (private_daily_limit) นับเฉพาะรอบที่มีการจองที่ยังไม่ยกเลิก
 * หรือยังอยู่ในเวลากันคิว
 */
class PrivateTourService
{
    public const HOLD_MINUTES = 30;

    /** จองล่วงหน้าได้ไกลสุดกี่วัน */
    public const MAX_DAYS_AHEAD = 180;

    private const ACTIVE_BOOKING_STATUSES = ['pending', 'confirmed', 'completed'];

    /**
     * เวลาออกแต่ละรอบของวันนั้นยังรับได้ไหม — ใช้ตอนลูกค้าเลือกวัน
     *
     * @return array{date: string, bookable: bool, reason: ?string, slots: list<array{time: string, available: bool}>}
     */
    public function availability(Trip $trip, string $date): array
    {
        $reason = $this->dateProblem($trip, $date);
        $full = $reason === null && $this->takenCount($trip, $date) >= $this->dailyLimit($trip);

        return [
            'date' => $date,
            'bookable' => $reason === null && ! $full,
            'reason' => $reason ?? ($full ? __('วันที่เลือกทัวร์ส่วนตัวเต็มแล้ว กรุณาเลือกวันอื่น') : null),
            'slots' => array_map(fn (string $time) => [
                'time' => $time,
                'available' => $reason === null && ! $full,
            ], $trip->privateDepartureTimes()),
        ];
    }

    /**
     * กันคิวทัวร์ส่วนตัวให้ลูกค้า แล้วคืนรอบที่จะใช้จอง — กดซ้ำวัน/เวลาเดิมได้รอบเดิม
     * (ปรับจำนวนคน/ราคาให้) กดวันอื่นแทน = คืนคิวเดิมที่ยังไม่ได้จอง
     */
    public function hold(User $user, Trip $trip, string $date, string $time, int $people): TripSchedule
    {
        if (! $trip->offersPrivateTour() || $trip->status !== 'active') {
            throw new \Exception(__('ทริปนี้ยังไม่เปิดจองแบบส่วนตัว'));
        }
        if (! in_array($time, $trip->privateDepartureTimes(), true)) {
            throw new \Exception(__('ไม่มีเวลาออกนี้สำหรับทัวร์ส่วนตัว กรุณาเลือกเวลาใหม่'));
        }
        $price = $trip->privatePricePerPerson($people);
        if ($price === null) {
            throw new \Exception(__('ทัวร์ส่วนตัวรับกลุ่มละ :min–:max คน', [
                'min' => $trip->privateMinPeople(),
                'max' => (int) $trip->private_max_people,
            ]));
        }
        if ($problem = $this->dateProblem($trip, $date)) {
            throw new \Exception($problem);
        }

        return DB::transaction(function () use ($user, $trip, $date, $time, $people, $price) {
            // ล็อกแถวทริป — สองคนกดวันเดียวกันพร้อมกันต้องไม่ได้คิวเกินจำนวนต่อวัน
            Trip::whereKey($trip->id)->lockForUpdate()->first();

            $mine = TripSchedule::where('trip_id', $trip->id)
                ->where('private_user_id', $user->id)
                ->where('status', '!=', 'cancelled')
                ->whereDoesntHave('bookings', fn ($q) => $q->whereIn('status', self::ACTIVE_BOOKING_STATUSES))
                ->get();

            $departsAt = "{$date} {$time}:00";
            $reuse = $mine->first(fn (TripSchedule $s) => $s->departure_date?->toDateString() === $date
                && $s->departs_at?->format('H:i') === $time);

            // คิวอื่นของคนนี้ที่ยังไม่ได้จอง — เปลี่ยนใจไปวัน/เวลาอื่นแล้ว คืนคิวให้คนอื่น
            $mine->reject(fn (TripSchedule $s) => $reuse && $s->is($reuse))
                ->each(fn (TripSchedule $s) => $this->release($s));

            if (! $reuse && $this->takenCount($trip, $date) >= $this->dailyLimit($trip)) {
                throw new \Exception(__('วันที่เลือกทัวร์ส่วนตัวเต็มแล้ว กรุณาเลือกวันอื่น'));
            }

            $attributes = [
                'total_seats' => $people,
                'min_seats' => $people,
                'price_override' => $price,
                'private_hold_until' => now()->addMinutes(self::HOLD_MINUTES),
            ];

            if ($reuse) {
                $reuse->update($attributes);

                return $reuse->fresh('trip');
            }

            [$returnDate, $returnTime] = $this->returnAt($trip, $date, $time);

            return TripSchedule::create($attributes + [
                'trip_id' => $trip->id,
                'departure_date' => $date,
                'departs_at' => $departsAt,
                'return_date' => $returnDate,
                'return_time' => $returnTime,
                'booked_seats' => 0,
                'transport_type' => TripSchedule::where('trip_id', $trip->id)
                    ->orderByDesc('departure_date')
                    ->value('transport_type') ?? 'van',
                'status' => 'open',
                'is_charter' => true,
                'private_user_id' => $user->id,
            ])->fresh('trip');
        });
    }

    /**
     * ลบคิวที่หมดเวลาและไม่มีการจอง — รอบที่เคยมีการจองแต่ยกเลิกหมดแล้วปิดเป็น cancelled
     * แทนการลบ (การจองเก่ายังชี้มาที่รอบนี้)
     */
    public function cleanup(): int
    {
        $count = 0;

        TripSchedule::whereNotNull('private_user_id')
            ->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->whereNull('private_hold_until')->orWhere('private_hold_until', '<', now()))
            ->whereDoesntHave('bookings', fn ($q) => $q->whereIn('status', self::ACTIVE_BOOKING_STATUSES))
            ->each(function (TripSchedule $schedule) use (&$count) {
                $this->release($schedule);
                $count++;
            });

        return $count;
    }

    private function release(TripSchedule $schedule): void
    {
        if ($schedule->bookings()->exists()) {
            $schedule->update(['status' => 'cancelled', 'private_hold_until' => null]);

            return;
        }

        $schedule->delete();
    }

    /** คิวที่ถูกใช้แล้วของวันนั้น: มีการจองที่ยังไม่ยกเลิก หรือยังอยู่ในเวลากันคิว */
    private function takenCount(Trip $trip, string $date): int
    {
        return TripSchedule::where('trip_id', $trip->id)
            ->whereNotNull('private_user_id')
            ->whereDate('departure_date', $date)
            ->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q
                ->where('private_hold_until', '>', now())
                ->orWhereHas('bookings', fn ($b) => $b->whereIn('status', self::ACTIVE_BOOKING_STATUSES)))
            ->count();
    }

    private function dailyLimit(Trip $trip): int
    {
        return max(1, (int) ($trip->private_daily_limit ?? 1));
    }

    /** วันนี้จองได้ไหม (นับวันตามเวลาไทย) — null = ได้ */
    private function dateProblem(Trip $trip, string $date): ?string
    {
        try {
            $day = Carbon::createFromFormat('Y-m-d', $date, 'Asia/Bangkok')->startOfDay();
        } catch (\Throwable) {
            return __('วันที่ไม่ถูกต้อง');
        }

        $today = now('Asia/Bangkok')->startOfDay();
        $ahead = max(0, (int) ($trip->private_min_days_ahead ?? 1));

        if ($day->lt($today->copy()->addDays($ahead))) {
            return $ahead === 0
                ? __('วันที่เลือกผ่านไปแล้ว กรุณาเลือกวันใหม่')
                : __('ทัวร์ส่วนตัวต้องจองล่วงหน้าอย่างน้อย :days วัน', ['days' => $ahead]);
        }
        if ($day->gt($today->copy()->addDays(self::MAX_DAYS_AHEAD))) {
            return __('จองล่วงหน้าได้ไม่เกิน :days วัน', ['days' => self::MAX_DAYS_AHEAD]);
        }

        return null;
    }

    /**
     * วันและเวลากลับ — ทัวร์รายชั่วโมงบวกชั่วโมงสูงสุด ทริปหลายวันกลับตามจำนวนวัน
     *
     * @return array{0: string, 1: ?string}
     */
    private function returnAt(Trip $trip, string $date, string $time): array
    {
        $start = Carbon::createFromFormat('Y-m-d H:i', "{$date} {$time}", 'UTC');
        $hours = (int) ($trip->duration_hours_max ?: $trip->duration_hours_min);

        if ($hours > 0) {
            $end = $start->copy()->addHours($hours);

            return [$end->toDateString(), $end->format('H:i')];
        }

        $days = max(1, (int) $trip->duration_days);

        return [$start->copy()->addDays($days - 1)->toDateString(), null];
    }
}
