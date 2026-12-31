<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\SchedulePickupPoint;
use App\Models\SmartNotification;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\PickupWaitPolicy;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * บังคับใช้กติกา "รถรอที่จุดรับได้ไม่เกิน N นาที" ในวันเดินทาง (ชั้น 3)
 *
 *  - เวลาออกรถของจุด = max(เวลานัด, เวลาที่สตาฟกดว่ารถถึง) + N นาที
 *  - เหลือ LAST_CALL_MINUTES ก่อนรถออก → push เตือนคนที่ยังไม่ขึ้น (ครั้งเดียวต่อจุด)
 *  - ครบเวลา → แอปสตาฟขึ้นปุ่ม "ออกรถ" ระบบตัดสินแทนสตาฟ สตาฟไม่ต้องเป็นคนใจร้ายเอง
 *    กดแล้วคนที่ยังไม่ขึ้นรถ = ตกรถ (missed_pickup_at) + push บอกว่าต้องทำอะไรต่อ
 *
 * หลักฐานถ้ามีข้อโต้แย้ง: arrived_at (รถถึง) + departed_at (ออกรถ) บนจุดรับ
 * และ push ทุกฉบับอยู่ในกล่องแจ้งเตือนของลูกค้าพร้อมเวลา
 */
class PickupWaitService
{
    /** push เตือนครั้งสุดท้ายก่อนรถออกกี่นาที */
    public const LAST_CALL_MINUTES = 5;

    private const TIMEZONE = 'Asia/Bangkok';

    public function __construct(
        private PickupArrivalService $arrivals,
        private PickupCompletionService $completions,
    ) {}

    /** เวลานัดของจุดนี้เป็นเวลาจริง (pickupAt() คืนเวลาไทยที่อ่านเป็น UTC) */
    public function pickupInstant(TripSchedule $schedule, SchedulePickupPoint $point): ?Carbon
    {
        $pickupAt = $point->pickupAt($schedule);

        return $pickupAt ? Carbon::parse($pickupAt->format('Y-m-d H:i:s'), self::TIMEZONE)->utc() : null;
    }

    /**
     * เวลารถออกจากจุดนี้ตามกติกา — null = รถยังไม่ถึง (หรือที่กดไว้เก่าเกินจะเชื่อ)
     * หรือทริปนี้ไม่ได้ใช้กติกาเวลารอ
     */
    public function deadlineFor(TripSchedule $schedule, SchedulePickupPoint $point): ?Carbon
    {
        if (! PickupWaitPolicy::appliesTo($schedule)) {
            return null;
        }

        $fresh = $this->arrivals->freshArrivalOf($point, (int) $schedule->id);

        return PickupWaitPolicy::deadline(
            $this->pickupInstant($schedule, $point),
            $fresh?->arrived_at?->copy()->utc(),
        );
    }

    /**
     * เวลาเร็วที่สุดที่สตาฟออกรถได้ทั้งที่ยังมีคนไม่ขึ้น — null = รถยังไม่ถึงจุดนี้
     *
     * ทริปที่ใช้กติกา = ครบเวลารอ ทริปที่ไม่ใช้ = เลยเวลานัดแล้วสตาฟตัดสินใจเอง
     * (ห้ามล็อกไว้เฉย ๆ ไม่งั้นคนไม่มาคนเดียวรถทั้งคันไปต่อและปิดงานรับไม่ได้)
     */
    public function leavableAt(TripSchedule $schedule, SchedulePickupPoint $point): ?Carbon
    {
        if (PickupWaitPolicy::appliesTo($schedule)) {
            return $this->deadlineFor($schedule, $point);
        }

        $arrivedAt = $this->arrivals->freshArrivalOf($point, (int) $schedule->id)?->arrived_at?->copy()->utc();
        if (! $arrivedAt) {
            return null;
        }
        $pickupAt = $this->pickupInstant($schedule, $point);

        return $pickupAt && $pickupAt->gt($arrivedAt) ? $pickupAt : $arrivedAt;
    }

    /** "06:15" — เวลาไทยสำหรับข้อความ */
    public static function clock(Carbon $instant): string
    {
        return $instant->copy()->setTimezone(self::TIMEZONE)->format('H:i');
    }

    /**
     * ฟิลด์ที่แอปสตาฟใช้วาดนาฬิกาและปุ่ม "ออกรถ" ต่อหนึ่งจุด
     *
     * @return array<string, mixed>
     */
    public function staffFields(TripSchedule $schedule, SchedulePickupPoint $point, int $waiting, int $missed = 0): array
    {
        $deadline = $point->departed_at ? null : $this->deadlineFor($schedule, $point);
        $leavable = $point->departed_at ? null : $this->leavableAt($schedule, $point);

        return [
            // null = ทริปนี้ไม่ใช้กติกาเวลารอ
            'wait_minutes' => PickupWaitPolicy::appliesTo($schedule) ? PickupWaitPolicy::minutes() : null,
            'wait_deadline' => $deadline?->toIso8601String(),
            'wait_deadline_label' => $deadline ? self::clock($deadline) : null,
            // ออกได้เมื่อครบเวลาแล้วและยังมีคนไม่ขึ้น — ไม่มีใครรอแล้วไม่ต้องกดอะไร
            'can_depart' => $leavable !== null && $waiting > 0 && ! now()->lt($leavable),
            'departed_at' => $point->departed_at?->toIso8601String(),
            'missed_count' => $missed,
        ];
    }

    /** ข้อความต่อท้าย push "รถถึงจุดรับแล้ว" */
    public function arrivalSuffix(TripSchedule $schedule, SchedulePickupPoint $point): ?string
    {
        $deadline = $this->deadlineFor($schedule, $point);

        return $deadline
            ? __('รถรอได้ถึง :time น. (:minutes นาที) แล้วจะออกทันที', [
                'time' => self::clock($deadline),
                'minutes' => PickupWaitPolicy::minutes(),
            ])
            : null;
    }

    /**
     * ลูกค้ากด "อาจมาสาย" — ตอบกลับทันทีว่ารถรอได้ถึงกี่โมง เป็นนาฬิกาจริงของจุดนั้น
     * รถถึงแล้ว = เวลาออกจริง ยังไม่ถึง = เวลานัด + N (รถมาช้ากว่านั้นก็ได้เวลาเพิ่ม)
     */
    public function lateNote(Booking $booking): ?string
    {
        $schedule = $booking->schedule;
        if (! PickupWaitPolicy::appliesTo($schedule) || $booking->is_join_trip) {
            return null;
        }

        $point = $booking->pickupPoint
            ?? $booking->passengers->first(fn (BookingPassenger $p) => $p->pickup_point_id !== null)?->pickupPoint;
        if (! $point || (int) $point->schedule_id !== (int) $schedule->id) {
            return __('รถรอที่จุดรับได้ไม่เกิน :minutes นาทีหลังเวลานัด หลังจากนั้นรถจะออกทันที', ['minutes' => PickupWaitPolicy::minutes()]);
        }

        $deadline = $this->deadlineFor($schedule, $point)
            ?? $this->pickupInstant($schedule, $point)?->addMinutes(PickupWaitPolicy::minutes());

        return $deadline
            ? __('รถรอได้ถึง :time น. หลังจากนั้นรถจะออกทันที ถ้ามาไม่ทันจะไม่ได้รับเงินคืน', ['time' => self::clock($deadline)])
            : __('รถรอที่จุดรับได้ไม่เกิน :minutes นาทีหลังเวลานัด หลังจากนั้นรถจะออกทันที', ['minutes' => PickupWaitPolicy::minutes()]);
    }

    /**
     * push "อีก 5 นาทีรถออก" ให้คนที่ยังไม่ขึ้นรถ — เรียกทุกนาทีจาก pickups:last-call
     *
     * @return int จำนวน push ที่ส่ง
     */
    public function sendLastCalls(): int
    {
        $sent = 0;
        $now = now();

        $points = SchedulePickupPoint::query()
            ->whereNotNull('arrived_at')
            ->whereNull('departed_at')
            ->whereNull('completed_at')
            ->where('arrived_at', '>=', $now->copy()->subMinutes(PickupArrivalService::TRUST_MINUTES))
            ->with('schedule.vehicle', 'schedule.pickupPoints')
            ->get();

        foreach ($points as $point) {
            $schedule = $point->schedule;
            if (! $schedule || $schedule->status === 'cancelled') {
                continue;
            }

            $deadline = $this->deadlineFor($schedule, $point);
            if (! $deadline || $now->gte($deadline) || $now->lt($deadline->copy()->subMinutes(self::LAST_CALL_MINUTES))) {
                continue;
            }

            if (! Cache::add("pickup_last_call:{$point->id}:".$point->arrived_at->timestamp, true, now()->addHours(6))) {
                continue;
            }

            $left = max(1, (int) ceil($now->diffInSeconds($deadline) / 60));

            foreach ($this->arrivals->bookingsWaitingAt($schedule, $point) as $booking) {
                foreach ($this->arrivals->recipientsOf($booking) as $userId) {
                    SmartNotification::send(
                        $userId,
                        'pickup_last_call',
                        __('อีก :minutes นาทีรถจะออก ⏱', ['minutes' => $left]),
                        __('รถรอคุณอยู่ที่:place ถึง :time น. หลังจากนั้นรถจะออกทันทีเพื่อไม่ให้ผู้เดินทางท่านอื่นต้องรอ', [
                            'place' => $this->arrivals->label($point),
                            'time' => self::clock($deadline),
                        ]),
                        [
                            'booking_ref' => $booking->booking_ref,
                            'schedule_id' => $schedule->id,
                            'pickup_point_id' => $point->id,
                            'route' => 'booking',
                        ],
                    );
                    $sent++;
                }
            }
        }

        return $sent;
    }

    /**
     * สตาฟกด "ออกรถ" — คนที่ยังไม่ขึ้นรถที่จุดนี้ = ตกรถ แล้วบอกจุดถัดไปว่ารถกำลังไป
     *
     * ขึ้นครบทุกคนแล้วออกได้ทันที ไม่ต้องรอให้ครบเวลา
     *
     * @return array{missed: int, notified: int}
     *
     * @throws \RuntimeException ยังไม่ครบเวลารอ / รถยังไม่ได้กดว่าถึง / ออกไปแล้ว
     */
    public function depart(TripSchedule $schedule, SchedulePickupPoint $point, User $staff): array
    {
        if ($point->departed_at) {
            throw new \RuntimeException('จุดนี้กดออกรถไปแล้ว');
        }

        $applies = PickupWaitPolicy::appliesTo($schedule);
        $leavable = $this->leavableAt($schedule, $point);
        if (! $leavable) {
            throw new \RuntimeException('กด "รถถึงแล้ว" ที่จุดนี้ก่อน'.($applies ? ' ระบบจึงจะเริ่มนับเวลารอ' : 'จึงจะออกรถได้'));
        }

        $validIds = $schedule->pickupPoints->pluck('id')->map(fn ($id) => (int) $id)->all();
        $bookings = $this->arrivals->bookingsWaitingAt($schedule, $point);

        if ($bookings->isNotEmpty() && now()->lt($leavable)) {
            throw new \RuntimeException(($applies ? 'ยังไม่ครบเวลารอ' : 'ยังไม่ถึงเวลานัด')
                .' — ออกได้ตั้งแต่ '.self::clock($leavable).' น.');
        }

        $missedIds = [];
        foreach ($bookings as $booking) {
            foreach ($booking->passengers as $passenger) {
                if ($passenger->isWaitingAtPickup()
                    && $this->arrivals->passengerPointId($booking, $passenger, $validIds) === (int) $point->id) {
                    $missedIds[] = (int) $passenger->id;
                }
            }
        }

        DB::transaction(function () use ($point, $staff, $missedIds) {
            $point->forceFill([
                'departed_at' => now(),
                'departed_by_id' => $staff->id,
            ])->save();

            if ($missedIds !== []) {
                BookingPassenger::whereIn('id', $missedIds)
                    ->whereNull('checked_in_at')
                    ->update(['missed_pickup_at' => now()]);
            }
        });

        $notified = 0;
        foreach ($bookings as $booking) {
            $names = $booking->passengers
                ->whereIn('id', $missedIds)
                ->map(fn (BookingPassenger $p) => trim((string) ($p->nickname ?: $p->first_name ?: $p->name)))
                ->filter()
                ->values();

            foreach ($this->arrivals->recipientsOf($booking) as $userId) {
                SmartNotification::send(
                    $userId,
                    'pickup_missed',
                    __('รถออกจากจุดรับแล้ว'),
                    $this->missedBody($point, $names->all(), $applies),
                    [
                        'booking_ref' => $booking->booking_ref,
                        'schedule_id' => $schedule->id,
                        'pickup_point_id' => $point->id,
                        'route' => 'booking',
                    ],
                );
                $notified++;
            }
        }

        // คนสุดท้ายเช็คอินแล้วระบบปิดจุดและบอกจุดถัดไปไปแล้ว — ไม่ต้องบอกซ้ำ
        if (! $point->completed_at) {
            if ($bookings->isEmpty()) {
                $this->completions->complete($schedule, $point);
            } else {
                $this->completions->announceNext($schedule, $this->completions->nextStop($schedule));
            }
        }

        return ['missed' => count($missedIds), 'notified' => $notified];
    }

    /** @param  array<int, string>  $names */
    private function missedBody(SchedulePickupPoint $point, array $names, bool $applies): string
    {
        $who = $names !== [] ? implode(', ', $names).' ' : '';

        // ทริปที่ไม่ได้ประกาศกติกาไว้ ต้องไม่อ้างเวลารอหรือการไม่คืนเงินกับลูกค้า
        if (! $applies) {
            return Str::squish(__(':whoยังไม่ได้ขึ้นรถที่:place และรถออกเดินทางแล้ว กรุณาติดต่อทีมงานในแชทของทริปเพื่อนัดจุดสมทบ', [
                'who' => $who,
                'place' => $this->arrivals->label($point),
            ]));
        }

        return __(':whoไม่ได้ขึ้นรถที่:place รถรอครบ :minutes นาทีตามกติกาแล้วจึงออกเดินทาง หากยังต้องการไปต่อ กรุณาติดต่อทีมงานในแชทของทริปเพื่อเดินทางไปสมทบที่จุดถัดไปด้วยตนเอง (ค่าใช้จ่ายของผู้เดินทาง) กรณีนี้ไม่คืนเงินค่าทริป', [
            'who' => $who,
            'place' => $this->arrivals->label($point),
            'minutes' => PickupWaitPolicy::minutes(),
        ]);
    }

    /**
     * คนตกรถจุดละกี่คน (ยังไม่ได้ตามไปขึ้นที่จุดอื่น) — แอปสตาฟโชว์ใต้จุดที่ออกรถแล้ว
     *
     * @return array<int, int> pointId => จำนวนคน
     */
    public function missedCounts(TripSchedule $schedule): array
    {
        $validIds = $schedule->pickupPoints->pluck('id')->map(fn ($id) => (int) $id)->all();
        $counts = [];

        Booking::with('passengers:'.PickupArrivalService::PASSENGER_PICKUP_COLUMNS)
            ->where('schedule_id', $schedule->id)
            ->where('status', 'confirmed')
            ->whereHas('passengers', fn ($q) => $q->whereNotNull('missed_pickup_at')->whereNull('checked_in_at'))
            ->get()
            ->each(function (Booking $booking) use ($validIds, &$counts) {
                foreach ($booking->passengers as $passenger) {
                    if ($passenger->missed_pickup_at === null || $passenger->checked_in_at !== null) {
                        continue;
                    }
                    $pointId = $this->arrivals->passengerPointId($booking, $passenger, $validIds);
                    if ($pointId !== null) {
                        $counts[$pointId] = ($counts[$pointId] ?? 0) + 1;
                    }
                }
            });

        return $counts;
    }
}
