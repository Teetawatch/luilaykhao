<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\StayBooking;
use App\Models\TripSchedule;
use App\Models\VanHire;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * "การจองของฉัน" บนเว็บ — ทุกการจองของผู้ใช้ในรายการเดียว (ทริป เที่ยวบิน ที่พัก และ
 * ประเภทที่จะเพิ่มในอนาคต) แบ่งหน้าที่เซิร์ฟเวอร์
 *
 * กติกาแท็บต้องตรงกับแอป (`luilaykhao-app/lib/utils/booking_kinds.dart` + `_bucketOf`):
 * - refund   = ยกเลิกแล้วและมีเรื่องคืนเงิน (ทริป: RefundService::stateOf ไม่เป็น null ·
 *              ที่พัก/เหมารถตู้: มี refund_status) — ยกเลิกที่ไม่มีเงินคืนอยู่ "ที่ผ่านมา"
 * - upcoming = ทริปที่ยังไม่จบ (whereStillCurrent) · ที่พัก/ใบเหมารถที่ยังเดินอยู่
 * - past     = ที่เหลือ
 *
 * สองตารางแบ่งหน้าด้วยกันไม่ได้ตรง ๆ จึงดึงแค่แถวเบา ๆ (id/สถานะ/วันที่) ของทุกใบ
 * มาจัดกลุ่ม เรียง และตัดหน้าใน PHP แล้วค่อยโหลดเต็มเฉพาะใบในหน้านั้น — ใบจองของคน
 * หนึ่งคนมีหลักสิบถึงหลักร้อย
 */
class MyBookingsFeedService
{
    public const TABS = ['all', 'upcoming', 'past', 'refund'];

    public const KINDS = ['trip', 'flight', 'stay', 'van'];

    /** สถานะใบจองที่พักที่ยังเดินอยู่ — ตรงกับ stayActiveStatuses ของแอป */
    public const STAY_ACTIVE_STATUSES = [
        StayBooking::STATUS_REQUESTED,
        StayBooking::STATUS_AWAITING_PAYMENT,
        StayBooking::STATUS_PAYMENT_REVIEW,
        StayBooking::STATUS_CONFIRMED,
    ];

    /** ใบเหมารถตู้ที่ยังเดินอยู่ — ตรงกับ vanHireActiveStatuses ของแอป */
    public const VAN_ACTIVE_STATUSES = [
        VanHire::STATUS_REQUESTED,
        VanHire::STATUS_AWAITING_PAYMENT,
        VanHire::STATUS_PAYMENT_REVIEW,
        VanHire::STATUS_CONFIRMED,
    ];

    private const CANCELLED_STATUSES = ['cancelled', 'refunded'];

    /**
     * @param  callable(Builder): Builder  $whereStillCurrent  เงื่อนไข "ยังไม่จบ" ของ BookingController
     * @return array{entries: Collection<int, array>, counts: array<string, int>, kinds: array<string, int>}
     */
    public function entries(int $userId, callable $whereStillCurrent, ?string $kind, string $tab): array
    {
        $memberBookingIds = BookingMember::where('user_id', $userId)
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->pluck('booking_id');

        $mine = fn () => Booking::query()->where(fn ($q) => $q
            ->where('bookings.user_id', $userId)
            ->orWhereIn('bookings.id', $memberBookingIds));

        $currentIds = $whereStillCurrent($mine())->pluck('bookings.id')->flip();

        $trips = $mine()
            ->select('bookings.id', 'bookings.status', 'bookings.refund_status', 'bookings.schedule_id', 'bookings.created_at')
            ->with(['schedule' => fn ($q) => $q->select('id', 'departure_date', 'transport_type')])
            ->get()
            ->map(fn (Booking $b) => [
                'type' => 'trip',
                'id' => $b->id,
                'kind' => $b->schedule?->transport_type === TripSchedule::TRANSPORT_FLIGHT ? 'flight' : 'trip',
                'bucket' => $this->tripBucket($b, $currentIds->has($b->id)),
                'date' => $b->schedule?->departure_date?->toDateString(),
                'created_at' => $b->created_at?->toISOString(),
            ]);

        $stays = StayBooking::where('user_id', $userId)
            ->select('id', 'status', 'refund_status', 'check_in', 'created_at')
            ->get()
            ->map(fn (StayBooking $b) => [
                'type' => 'stay',
                'id' => $b->id,
                'kind' => 'stay',
                'bucket' => filled($b->refund_status)
                    ? 'refund'
                    : (in_array($b->status, self::STAY_ACTIVE_STATUSES, true) ? 'upcoming' : 'past'),
                'date' => $b->check_in?->toDateString(),
                'created_at' => $b->created_at?->toISOString(),
            ]);

        // เหมารถตู้รายวัน — กติกาแท็บเดียวกับที่พัก (refund_status = แท็บคืนเงิน)
        $vans = VanHire::where('user_id', $userId)
            ->select('id', 'status', 'refund_status', 'start_date', 'created_at')
            ->get()
            ->map(fn (VanHire $h) => [
                'type' => 'van',
                'id' => $h->id,
                'kind' => 'van',
                'bucket' => filled($h->refund_status)
                    ? 'refund'
                    : (in_array($h->status, self::VAN_ACTIVE_STATUSES, true) ? 'upcoming' : 'past'),
                'date' => $h->start_date?->toDateString(),
                'created_at' => $h->created_at?->toISOString(),
            ]);

        $everything = $trips->concat($stays)->concat($vans)->values();
        $kinds = collect(self::KINDS)
            ->mapWithKeys(fn ($k) => [$k => $everything->where('kind', $k)->count()])
            ->all();

        $ofKind = $kind ? $everything->where('kind', $kind)->values() : $everything;
        $counts = [
            'all' => $ofKind->count(),
            'upcoming' => $ofKind->where('bucket', 'upcoming')->count(),
            'past' => $ofKind->where('bucket', 'past')->count(),
            'refund' => $ofKind->where('bucket', 'refund')->count(),
        ];

        $inTab = $tab === 'all' ? $ofKind : $ofKind->where('bucket', $tab);

        return ['entries' => $this->sort($inTab), 'counts' => $counts, 'kinds' => $kinds];
    }

    private function tripBucket(Booking $b, bool $current): string
    {
        if (in_array($b->status, self::CANCELLED_STATUSES, true)) {
            $refunding = in_array($b->refund_status, [...RefundService::OPEN_STATES, RefundService::REFUNDED], true)
                || ($b->refund_status === null && $b->status === 'refunded');

            return $refunding ? 'refund' : 'past';
        }

        return $current ? 'upcoming' : 'past';
    }

    /**
     * เร็ว ๆ นี้: ใกล้ถึงก่อน (ไม่มีวันไว้ท้าย) · ที่จบแล้ว: ล่าสุดก่อน — แท็บ "ทั้งหมด" เอา
     * ที่ยังไม่จบขึ้นก่อน เหมือนแอป
     *
     * @param  Collection<int, array>  $entries
     * @return Collection<int, array>
     */
    private function sort(Collection $entries): Collection
    {
        return $entries->sort(function (array $a, array $b) {
            $aDone = $a['bucket'] !== 'upcoming';
            $bDone = $b['bucket'] !== 'upcoming';
            if ($aDone !== $bDone) {
                return $aDone ? 1 : -1;
            }

            $aDate = $a['date'] ?? ($aDone ? '0000-00-00' : '9999-99-99');
            $bDate = $b['date'] ?? ($bDone ? '0000-00-00' : '9999-99-99');
            $byDate = $aDone ? strcmp($bDate, $aDate) : strcmp($aDate, $bDate);

            return $byDate !== 0 ? $byDate : strcmp((string) $b['created_at'], (string) $a['created_at']);
        })->values();
    }
}
