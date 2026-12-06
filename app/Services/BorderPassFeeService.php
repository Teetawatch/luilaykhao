<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Support\SiteSettings;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ค่าทำ Border Pass — ที่เดียวที่คิด หัก และล็อก
 *
 * ที่มา (2026-12-06): ลูกค้าเลือก Border Pass แนบบัตรมา ทีมงานยื่นทำให้แล้ว ถึงวัน
 * ลูกค้าบอกว่าไปทำพาสปอร์ตมาแล้ว — ระบบไม่เคยบวกค่าทำ 100 บาทเข้ายอดจองเลย และ
 * ไม่มีอะไรกันลูกค้าเปลี่ยนเอกสารหลังทีมงานยื่นไปแล้ว
 *
 * กติกา:
 * - ทริปตั้ง `border_pass_fee` ต่อคน คนที่เลือก Border Pass ถูกคิดเงินทันที (ตอนจอง
 *   หรือตอนเปลี่ยนมาเป็น Border Pass ทีหลัง) ยอดแช่ไว้ที่ผู้เดินทาง และอยู่ใน
 *   total_amount ของใบจอง → ใบที่ยืนยันแล้วกลายเป็น "ยอดเพิ่มเติม" (extra_due)
 *   จ่ายผ่านทางเดิมทั้งหมด
 * - เลิกใช้ Border Pass: หักค่าทำออกให้เฉพาะเมื่อทีมงานยังไม่ได้ยื่น และเงินก้อนนั้น
 *   ยังไม่ได้จ่าย — ยื่นแล้ว/จ่ายแล้ว = ไม่คืน (ค่าทำคือค่าแรงที่ทีมงานลงไปแล้ว)
 * - ลูกค้าเปลี่ยนเอกสารเองไม่ได้เมื่อทีมงานกด "ยื่นทำแล้ว" หรือถึงวันล็อก
 *   (`border_pass_lock_days` ก่อนเดินทาง) — กันทั้งเลิกใช้หลังทีมงานยื่นไปแล้ว และขอ
 *   Border Pass กระชั้นชิดจนยื่นไม่ทัน ทีมงานยังแก้ให้ได้เสมอ
 *
 * ตัวคิดเงินผูกกับ BookingPassenger::saved — ทุกช่องทางที่เปลี่ยนเอกสาร (แอป,
 * /booking-passport/, /p/, ส่งต่อที่นั่ง, แอดมิน) จึงคิดเงินตรงกันโดยไม่ต้องจำ
 * ส่วนการล็อกเป็นของช่องทางฝั่งลูกค้า (lockReason) เพราะทีมงานต้องแก้ได้
 */
class BorderPassFeeService
{
    /** ใบจองที่จบไปแล้ว ไม่ขยับยอดเงินย้อนหลัง */
    private const FROZEN_STATUSES = ['cancelled', 'refunded', 'expired'];

    public static function lockDays(): int
    {
        return max(0, SiteSettings::int('border_pass_lock_days'));
    }

    /** วันแรกที่ลูกค้าเปลี่ยนเอกสารเองไม่ได้ (00:00 เวลาไทย) — null เมื่อรอบยังไม่มีวันเดินทาง */
    public static function lockStartsAt(Booking $booking): ?Carbon
    {
        $departure = $booking->schedule?->departure_date;

        return $departure
            ? Carbon::parse($departure->toDateString(), 'Asia/Bangkok')->subDays(self::lockDays())
            : null;
    }

    public static function isPastLockDate(Booking $booking): bool
    {
        $start = self::lockStartsAt($booking);

        return $start !== null && Carbon::now('Asia/Bangkok')->gte($start);
    }

    /**
     * เหตุผลที่ลูกค้าเปลี่ยนเอกสารของคนนี้ไปเป็น `$newChoice` เองไม่ได้ — null = เปลี่ยนได้
     *
     * ไม่ได้เปลี่ยนจริง (เลือกเหมือนเดิม) ไม่นับว่าล็อก ฟอร์มที่ส่งทั้งใบจะได้บันทึกช่องอื่นผ่าน
     */
    public function lockReason(BookingPassenger $passenger, ?string $newChoice): ?string
    {
        $booking = $passenger->booking;
        $trip = $booking?->schedule?->trip;

        if (! $trip?->offersBorderPass()) {
            return null;
        }

        $current = $trip->resolveTravelDocument($passenger->travel_document, $passenger->nationality);
        $next = $trip->resolveTravelDocument($newChoice, $passenger->nationality);

        if ($current === $next) {
            return null;
        }

        if ($current === Trip::DOC_BORDER_PASS && $passenger->border_pass_submitted_at) {
            return __('ทีมงานยื่นทำ Border Pass ให้แล้ว จึงเปลี่ยนเป็นพาสปอร์ตเองไม่ได้ และค่าทำ Border Pass ไม่คืน หากมีเหตุจำเป็นกรุณาติดต่อทีมงาน');
        }

        if (self::isPastLockDate($booking)) {
            return __('ใกล้วันเดินทางแล้ว เปลี่ยนเอกสารเดินทางเองไม่ได้ กรุณาติดต่อทีมงาน');
        }

        return null;
    }

    /** ลูกค้าแก้เอกสารของคนนี้เองได้ไหม (ไว้บอก client ให้ปิดตัวเลือก) */
    public function isLocked(BookingPassenger $passenger): bool
    {
        $trip = $passenger->booking?->schedule?->trip;
        if (! $trip?->offersBorderPass()) {
            return false;
        }

        $current = $trip->resolveTravelDocument($passenger->travel_document, $passenger->nationality);
        $other = $current === Trip::DOC_BORDER_PASS ? Trip::DOC_PASSPORT : Trip::DOC_BORDER_PASS;

        return $this->lockReason($passenger, $other) !== null;
    }

    /**
     * ค่าทำของผู้เดินทางชุดใหม่ (ยังไม่มีใบจอง) — ใช้ตอนคิดยอดจอง
     *
     * @param  iterable<array<string, mixed>>  $passengers  แถวผู้เดินทางที่ผ่าน applyTravelDocument แล้วหรือยังก็ได้
     * @return array<int|string, float> index → ค่าทำของคนนั้น (0 = ไม่ต้องจ่าย)
     */
    public function feesForNewPassengers(Trip $trip, iterable $passengers): array
    {
        $fee = $trip->borderPassFee();
        $fees = [];

        foreach ($passengers as $index => $passenger) {
            $fees[$index] = $fee > 0 && $trip->resolveTravelDocument(
                $passenger['travel_document'] ?? null,
                $passenger['nationality'] ?? null,
            ) === Trip::DOC_BORDER_PASS ? $fee : 0.0;
        }

        return $fees;
    }

    /**
     * ทำยอดค่าทำของคนนี้ให้ตรงกับเอกสารที่เลือกอยู่ — เรียกจาก BookingPassenger::saved
     *
     * - เป็น Border Pass แต่ยังไม่ได้คิด → คิดตามราคาทริปตอนนี้
     * - ไม่ใช่ Border Pass แล้วแต่มีค่าทำค้าง → หักออกถ้ายังหักได้ (ดู refundablePart)
     */
    public function reconcile(BookingPassenger $passenger): void
    {
        $booking = $passenger->booking;
        $trip = $booking?->schedule?->trip;

        if (! $booking || ! $trip || in_array($booking->status, self::FROZEN_STATUSES, true)) {
            return;
        }

        $isBorderPass = $trip->resolveTravelDocument($passenger->travel_document, $passenger->nationality) === Trip::DOC_BORDER_PASS;
        $charged = round((float) $passenger->border_pass_fee, 2);

        if ($isBorderPass && $charged <= 0) {
            $this->charge($booking, $passenger, $trip->borderPassFee());

            return;
        }

        if (! $isBorderPass && $charged > 0 && ! $passenger->border_pass_submitted_at) {
            $this->releaseIfUnpaid($booking, $passenger, $charged);
        }
    }

    /**
     * แอดมินเรียกเก็บค่าทำย้อนหลังให้ผู้เดินทางที่เลือก (เคสทีมงานยื่นทำไปแล้วแต่ยอด
     * จองไม่เคยมีค่าทำ — รวมถึงคนที่เปลี่ยนเป็นพาสปอร์ตไปแล้วหลังทีมงานยื่น)
     *
     * คนที่มีค่าทำอยู่แล้วข้ามไป · ส่ง push ถึงเจ้าของใบจองหนึ่งครั้ง
     *
     * @param  array<int>  $passengerIds
     * @return Collection<int, BookingPassenger> คนที่ถูกคิดเงินรอบนี้
     */
    public function chargeManually(Booking $booking, array $passengerIds, float $amount, ?int $actorId = null, bool $notify = true): Collection
    {
        $amount = round(max(0.0, $amount), 2);
        if ($amount <= 0) {
            throw new \InvalidArgumentException('ค่าทำ Border Pass ต้องมากกว่า 0 บาท');
        }

        if (in_array($booking->status, self::FROZEN_STATUSES, true)) {
            throw new \InvalidArgumentException('ใบจองนี้ยกเลิก/คืนเงินไปแล้ว เรียกเก็บเพิ่มไม่ได้');
        }

        $charged = DB::transaction(function () use ($booking, $passengerIds, $amount, $actorId) {
            $charged = collect();

            $passengers = $booking->passengers()
                ->whereIn('id', $passengerIds)
                ->lockForUpdate()
                ->get();

            foreach ($passengers as $passenger) {
                if ((float) $passenger->border_pass_fee > 0) {
                    continue;
                }

                $this->charge($booking, $passenger, $amount);

                // เรียกเก็บย้อนหลัง = ทีมงานยื่นไปแล้วแน่ ๆ — ล็อกไว้ด้วย
                if (! $passenger->border_pass_submitted_at) {
                    $passenger->forceFill([
                        'border_pass_submitted_at' => now(),
                        'border_pass_submitted_by' => $actorId,
                    ])->saveQuietly();
                }

                $charged->push($passenger);
            }

            return $charged;
        });

        if ($notify && $charged->isNotEmpty() && $booking->user_id) {
            $this->notifyCharged($booking->fresh(), $charged);
        }

        return $charged;
    }

    /**
     * ทีมงานยื่นทำ Border Pass ของคนเหล่านี้แล้ว (หรือยกเลิกการทำเครื่องหมาย)
     *
     * @param  Collection<int, BookingPassenger>  $passengers
     */
    public function markSubmitted(Collection $passengers, bool $submitted, ?int $actorId): int
    {
        $count = 0;

        foreach ($passengers as $passenger) {
            if ($submitted === (bool) $passenger->border_pass_submitted_at) {
                continue;
            }

            $passenger->forceFill([
                'border_pass_submitted_at' => $submitted ? now() : null,
                'border_pass_submitted_by' => $submitted ? $actorId : null,
            ])->saveQuietly();
            $count++;
        }

        return $count;
    }

    /**
     * ยอดเงินที่ยังไม่ได้จ่ายของใบนี้ ที่หักออกได้โดยไม่ต้องคืนเงิน
     *
     * @return array{unscheduled: float, balance: float}
     */
    private function unpaidParts(Booking $booking): array
    {
        $balance = $booking->payment_type === 'deposit'
            && $booking->balance_paid_at === null
            && (float) $booking->balance_amount > 0
                ? (float) $booking->balance_amount
                : 0.0;

        $installments = $booking->payment_type === 'installment'
            ? (float) $booking->installmentPayments()->where('status', '!=', 'paid')->sum('amount')
            : 0.0;

        $unscheduled = (float) $booking->total_amount
            - (float) $booking->paid_amount
            - (float) $booking->waived_amount
            - $balance
            - $installments;

        return ['unscheduled' => round(max(0.0, $unscheduled), 2), 'balance' => round($balance, 2)];
    }

    private function charge(Booking $booking, BookingPassenger $passenger, float $fee): void
    {
        if ($fee <= 0) {
            return;
        }

        DB::transaction(function () use ($booking, $passenger, $fee) {
            $passenger->forceFill(['border_pass_fee' => $fee])->saveQuietly();

            Booking::whereKey($booking->id)->update([
                'total_amount' => DB::raw('total_amount + '.$fee),
                'border_pass_total' => DB::raw('border_pass_total + '.$fee),
            ]);
        });

        $booking->refresh();
    }

    /**
     * หักค่าทำออกเมื่อเงินก้อนนั้นยังไม่ได้จ่าย — จ่ายแล้วคงไว้ (ไม่คืน)
     *
     * ยอดลอย (ยังไม่ได้นัดจ่าย) หักได้ตรง ๆ · ยอดคงเหลือของมัดจำที่ยังไม่จ่ายหักจาก
     * balance_amount ด้วย ไม่งั้นลูกค้าถูกทวงยอดคงเหลือเกินจริง · งวดผ่อนไม่แตะ
     * (ต้องเกลี่ยใหม่ทั้งตาราง) คงค่าทำไว้แล้วให้ทีมงานตัดสินเอง
     */
    private function releaseIfUnpaid(Booking $booking, BookingPassenger $passenger, float $fee): void
    {
        $parts = $this->unpaidParts($booking);

        $fromBalance = 0.0;
        if ($fee > $parts['unscheduled'] + 0.009) {
            if ($fee > $parts['balance'] + 0.009) {
                return;
            }
            $fromBalance = $fee;
        }

        DB::transaction(function () use ($booking, $passenger, $fee, $fromBalance) {
            $passenger->forceFill(['border_pass_fee' => null])->saveQuietly();

            Booking::whereKey($booking->id)->update([
                'total_amount' => DB::raw('total_amount - '.$fee),
                'border_pass_total' => DB::raw('CASE WHEN border_pass_total > '.$fee.' THEN border_pass_total - '.$fee.' ELSE 0 END'),
                ...($fromBalance > 0 ? ['balance_amount' => DB::raw('balance_amount - '.$fromBalance)] : []),
            ]);
        });

        $booking->refresh();
    }

    /** @param  Collection<int, BookingPassenger>  $passengers */
    private function notifyCharged(Booking $booking, Collection $passengers): void
    {
        $total = (float) $passengers->sum(fn ($p) => (float) $p->border_pass_fee);
        $names = $passengers->pluck('name')->filter()->implode(', ');

        SmartNotification::send(
            $booking->user_id,
            'border_pass_fee_added',
            'ค่าทำ Border Pass',
            sprintf('ทีมงานเพิ่มค่าทำ Border Pass %s บาท (%s) เข้ายอดการจอง %s แล้ว เปิดดูและชำระได้ที่หน้าการจอง',
                number_format($total, 0), $names, $booking->booking_ref),
            ['booking_ref' => $booking->booking_ref, 'route' => 'booking'],
        );
    }
}
