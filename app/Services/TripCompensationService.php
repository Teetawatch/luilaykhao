<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Promotion;
use App\Models\SavedPromotion;
use App\Models\ScheduleCompensation;
use App\Models\ScheduleCompensationRecipient;
use App\Models\SmartNotification;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\AppLocale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ชดเชยลูกค้าทั้งรอบ — รถมาช้า รถเสีย ทริปเลททั้งวัน แอดมินกดครั้งเดียวที่รอบนั้น
 * แล้วทุกการจองที่เลือกได้ของเข้าบัญชีทันที (ไม่ต้องกรอกรหัส) พร้อมแจ้งเตือน
 *
 * สองแบบ:
 * - `voucher` บัตรแทนเงินสด = บัตรของขวัญแบบทีมงานออก (is_complimentary) หนึ่งใบต่อ
 *   ใบจอง ผูกกับบัญชีเจ้าของใบจองตั้งแต่ออก มูลค่า = ฿ต่อคน × คนที่ไป (หรือ ฿ต่อใบ)
 *   ใช้แบบบัตรของขวัญทุกอย่าง (หักหลังส่วนลด ใช้ไม่หมดเก็บยอดไว้ได้)
 * - `discount` โค้ดส่วนลด % หรือ ฿ สำหรับการจองครั้งถัดไป = โปรโมชันหนึ่งโค้ดต่อครั้งที่
 *   แจก เป็นคูปองจำนวนจำกัดที่ "เก็บ" ให้ทุกคนแล้ว (claim_limit = claimed_count =
 *   จำนวนคน) คนนอกที่รู้โค้ดจึงใช้ไม่ได้ ใช้ได้คนละครั้ง กติกาที่เหลืออยู่ใน PromotionService
 *
 * ผู้ได้รับ = เจ้าของใบจองที่ยืนยันแล้ว/จบทริปแล้วของรอบนั้น "คนที่ไป" ไม่นับผู้โดยสาร
 * ที่แจ้งไม่ไปแล้วไม่ได้มาขึ้นรถ ใบจองที่เคยได้ชดเชยในรอบนี้แล้วไม่ถูกเลือกให้เอง
 * (แอดมินติ๊กเพิ่มเองได้)
 */
class TripCompensationService
{
    public const ELIGIBLE_STATUSES = ['confirmed', 'completed'];

    public const MAX_VOUCHER_PER_UNIT = 10000;

    public const MAX_FIXED_DISCOUNT = 10000;

    public const MIN_VALID_DAYS = 7;

    public const MAX_VALID_DAYS = 730;

    public function __construct(private GiftVoucherService $vouchers) {}

    /**
     * หน้าต่างแจกของแอดมิน — ใครจะได้บ้าง + ประวัติที่เคยแจกในรอบนี้
     *
     * @return array{bookings: list<array<string, mixed>>, history: list<array<string, mixed>>}
     */
    public function overview(TripSchedule $schedule): array
    {
        $previous = $this->previousKindsByBooking($schedule);

        $bookings = $this->eligibleBookings($schedule)->map(fn (Booking $b) => [
            'id' => $b->id,
            'booking_ref' => $b->booking_ref,
            'user_id' => $b->user_id,
            'status' => $b->status,
            'customer_name' => $b->user?->name,
            'customer_phone' => $b->user?->phone,
            'is_shadow' => (bool) $b->user?->is_shadow,
            'travellers' => $this->travellersOf($b),
            'checked_in' => (bool) $b->checked_in,
            'compensated' => $previous[$b->id] ?? [],
        ])->values()->all();

        $history = ScheduleCompensation::where('trip_schedule_id', $schedule->id)
            ->with(['createdBy:id,name', 'promotion:id,code'])
            ->latest('id')
            ->get()
            ->map(fn (ScheduleCompensation $c) => $this->present($c))
            ->all();

        return ['bookings' => $bookings, 'history' => $history];
    }

    /**
     * @param  array{kind: string, basis?: ?string, discount_type?: ?string, value: int|float, reason: string, expires_on: string, booking_ids?: ?list<int>}  $data
     *
     * @throws \Exception ข้อความภาษาไทยบอกแอดมินได้ตรง ๆ
     */
    public function issue(TripSchedule $schedule, User $admin, array $data): ScheduleCompensation
    {
        $kind = $data['kind'];
        $value = round((float) $data['value'], 2);
        $reason = trim((string) $data['reason']);
        $expiresOn = CarbonImmutable::parse($data['expires_on'], 'Asia/Bangkok')->startOfDay();
        $basis = $kind === ScheduleCompensation::KIND_VOUCHER
            ? ($data['basis'] ?? ScheduleCompensation::BASIS_PER_TRAVELLER)
            : null;
        $discountType = $kind === ScheduleCompensation::KIND_DISCOUNT ? ($data['discount_type'] ?? 'percent') : null;

        $this->guard($kind, $value, $discountType, $expiresOn, $reason);

        $compensation = DB::transaction(function () use ($schedule, $admin, $data, $kind, $value, $reason, $expiresOn, $basis, $discountType) {
            // กันแอดมินกดซ้ำ/สองคนกดพร้อมกัน — คนที่สองรอจนคนแรกเสร็จ แล้วเห็นประวัติ
            TripSchedule::whereKey($schedule->id)->lockForUpdate()->first();

            $bookings = $this->eligibleBookings($schedule);
            $ids = $data['booking_ids'] ?? null;
            if (is_array($ids)) {
                $wanted = array_map('intval', $ids);
                $bookings = $bookings->filter(fn (Booking $b) => in_array($b->id, $wanted, true))->values();
            } else {
                $previous = $this->previousKindsByBooking($schedule);
                $bookings = $bookings->reject(fn (Booking $b) => isset($previous[$b->id]))->values();
            }

            if ($bookings->isEmpty()) {
                throw new \Exception('ไม่มีการจองที่จะได้รับการชดเชย (ต้องเป็นการจองที่ยืนยันแล้วของรอบนี้)');
            }

            $compensation = ScheduleCompensation::create([
                'trip_schedule_id' => $schedule->id,
                'kind' => $kind,
                'basis' => $basis ?? ScheduleCompensation::BASIS_PER_BOOKING,
                'discount_type' => $discountType,
                'value' => $value,
                'reason' => $reason,
                'expires_on' => $expiresOn->toDateString(),
                'created_by_id' => $admin->id,
            ]);

            $kind === ScheduleCompensation::KIND_VOUCHER
                ? $this->issueVouchers($compensation, $schedule, $admin, $bookings, $expiresOn)
                : $this->issueDiscount($compensation, $schedule, $bookings, $expiresOn);

            return $compensation;
        });

        $this->notify($compensation->fresh(['recipients.giftVoucher', 'promotion', 'schedule.trip']));

        return $compensation->fresh(['createdBy:id,name', 'promotion:id,code']);
    }

    /** @return array<string, mixed> */
    public function present(ScheduleCompensation $c): array
    {
        return [
            'id' => $c->id,
            'kind' => $c->kind,
            'basis' => $c->basis,
            'discount_type' => $c->discount_type,
            'value' => (float) $c->value,
            'reason' => $c->reason,
            'expires_on' => $c->expires_on?->toDateString(),
            'recipients_count' => $c->recipients_count,
            'total_value' => $c->total_value !== null ? (float) $c->total_value : null,
            'promotion_code' => $c->promotion?->code,
            'created_by' => $c->createdBy?->name,
            'created_at' => $c->created_at?->toIso8601String(),
        ];
    }

    // ── ภายใน ──────────────────────────────────────────────────────

    /** @return Collection<int, Booking> */
    private function eligibleBookings(TripSchedule $schedule): Collection
    {
        return Booking::where('schedule_id', $schedule->id)
            ->whereIn('status', self::ELIGIBLE_STATUSES)
            ->whereNotNull('user_id')
            ->with(['user:id,name,phone,is_shadow', 'passengers:id,booking_id,not_going_at,checked_in_at'])
            ->orderBy('id')
            ->get();
    }

    /** คนที่ไปจริงของใบจอง — ไม่นับคนที่แจ้งไม่ไปแล้วไม่ได้มาขึ้นรถ อย่างน้อย 1 */
    private function travellersOf(Booking $booking): int
    {
        $going = $booking->passengers->reject(fn ($p) => $p->isNotGoing())->count();

        return max(1, $going);
    }

    /** @return array<int, list<string>> [booking_id => ['voucher', 'discount']] */
    private function previousKindsByBooking(TripSchedule $schedule): array
    {
        return ScheduleCompensationRecipient::query()
            ->join('schedule_compensations', 'schedule_compensations.id', '=', 'schedule_compensation_recipients.schedule_compensation_id')
            ->where('schedule_compensations.trip_schedule_id', $schedule->id)
            ->get(['schedule_compensation_recipients.booking_id', 'schedule_compensations.kind'])
            ->groupBy('booking_id')
            ->map(fn (Collection $rows) => $rows->pluck('kind')->unique()->values()->all())
            ->all();
    }

    private function guard(string $kind, float $value, ?string $discountType, CarbonImmutable $expiresOn, string $reason): void
    {
        $today = CarbonImmutable::now('Asia/Bangkok')->startOfDay();

        throw_if($reason === '', new \Exception('กรุณาเขียนข้อความถึงลูกค้า (เช่น ขออภัยที่รถเสียระหว่างทาง)'));
        throw_if($value <= 0, new \Exception('กรุณาระบุมูลค่าที่จะชดเชย'));
        throw_if($expiresOn->lt($today->addDays(self::MIN_VALID_DAYS)), new \Exception('วันหมดอายุต้องห่างจากวันนี้อย่างน้อย '.self::MIN_VALID_DAYS.' วัน ลูกค้าจะได้มีเวลาใช้'));
        throw_if($expiresOn->gt($today->addDays(self::MAX_VALID_DAYS)), new \Exception('วันหมดอายุไกลเกินไป (ไม่เกิน 2 ปี)'));

        if ($kind === ScheduleCompensation::KIND_VOUCHER) {
            throw_if($value > self::MAX_VOUCHER_PER_UNIT, new \Exception('มูลค่าบัตรต่อคน/ต่อใบต้องไม่เกิน ฿'.number_format(self::MAX_VOUCHER_PER_UNIT)));

            return;
        }

        throw_if($discountType === 'percent' && $value > 100, new \Exception('ส่วนลดเป็นเปอร์เซ็นต์ต้องไม่เกิน 100%'));
        throw_if($discountType === 'fixed' && $value > self::MAX_FIXED_DISCOUNT, new \Exception('ส่วนลดต้องไม่เกิน ฿'.number_format(self::MAX_FIXED_DISCOUNT)));
    }

    /** @param  Collection<int, Booking>  $bookings */
    private function issueVouchers(ScheduleCompensation $compensation, TripSchedule $schedule, User $admin, Collection $bookings, CarbonImmutable $expiresOn): void
    {
        // สิ้นวันตามเวลาไทย แปลงเป็นเขตเวลาของแอปก่อนเก็บ (Eloquent ไม่แปลงให้)
        $expiresAt = $expiresOn->endOfDay()->setTimezone(config('app.timezone'));
        $total = 0.0;

        foreach ($bookings as $booking) {
            $travellers = $this->travellersOf($booking);
            $amount = round($compensation->basis === ScheduleCompensation::BASIS_PER_TRAVELLER
                ? (float) $compensation->value * $travellers
                : (float) $compensation->value, 2);
            $amount = min($amount, (float) GiftVoucherService::maxAmount());

            $voucher = $this->vouchers->issueComplimentary($admin, [
                'amount' => $amount,
                'owner_user_id' => $booking->user_id,
                'recipient_name' => $booking->user?->name,
                'from_name' => 'ทีมงานลุยเลเขา',
                'message' => mb_substr($compensation->reason, 0, 300),
                'note' => "ชดเชยรอบ #{$schedule->id} ({$booking->booking_ref}): {$compensation->reason}",
                'expires_at' => $expiresAt,
            ]);

            ScheduleCompensationRecipient::create([
                'schedule_compensation_id' => $compensation->id,
                'booking_id' => $booking->id,
                'user_id' => $booking->user_id,
                'travellers' => $travellers,
                'amount' => $amount,
                'gift_voucher_id' => $voucher->id,
            ]);

            $total += $amount;
        }

        $compensation->update(['recipients_count' => $bookings->count(), 'total_value' => round($total, 2)]);
    }

    /** @param  Collection<int, Booking>  $bookings */
    private function issueDiscount(ScheduleCompensation $compensation, TripSchedule $schedule, Collection $bookings, CarbonImmutable $expiresOn): void
    {
        $userIds = $bookings->pluck('user_id')->unique()->values();
        $schedule->loadMissing('trip:id,title');

        $promotion = Promotion::create([
            'code' => $this->uniquePromotionCode(),
            'name' => mb_substr('ชดเชย · '.($schedule->trip?->title ?? 'ทริป').' '.$schedule->departure_date?->format('j/n/Y'), 0, 190),
            'type' => $compensation->discount_type,
            'value' => (float) $compensation->value,
            'trip_ids' => null,
            'is_active' => true,
            'is_flash_sale' => false,
            'start_date' => now('Asia/Bangkok')->toDateString(),
            'end_date' => $expiresOn->toDateString(),
            // แจกเท่าจำนวนคนและเก็บให้ครบแล้ว — คนนอกที่รู้โค้ดเก็บ/ใช้ไม่ได้
            'claim_limit' => $userIds->count(),
            'per_user_limit' => 1,
        ]);
        $promotion->forceFill(['claimed_count' => $userIds->count()])->save();

        foreach ($userIds as $userId) {
            $row = SavedPromotion::firstOrNew(['user_id' => $userId, 'promotion_id' => $promotion->id]);
            $row->claimed_at = now();
            $row->save();
        }

        foreach ($bookings as $booking) {
            ScheduleCompensationRecipient::create([
                'schedule_compensation_id' => $compensation->id,
                'booking_id' => $booking->id,
                'user_id' => $booking->user_id,
                'travellers' => $this->travellersOf($booking),
            ]);
        }

        $compensation->update(['promotion_id' => $promotion->id, 'recipients_count' => $bookings->count()]);
    }

    private function uniquePromotionCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $code = 'SORRY';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (Promotion::where('code', $code)->exists());

        return $code;
    }

    private function notify(ScheduleCompensation $compensation): void
    {
        $schedule = $compensation->schedule;
        $tripTitle = $schedule?->trip?->title ?? 'ทริป';
        $until = AppLocale::fullDate($compensation->expires_on);
        $data = ['schedule_id' => $compensation->trip_schedule_id, 'compensation_id' => $compensation->id];

        try {
            if ($compensation->kind === ScheduleCompensation::KIND_VOUCHER) {
                foreach ($compensation->recipients as $recipient) {
                    $voucher = $recipient->giftVoucher;
                    if (! $voucher) {
                        continue;
                    }
                    SmartNotification::send(
                        $recipient->user_id,
                        'trip_compensation',
                        'ทีมงานขอมอบบัตรแทนเงินสดให้คุณ 🙏',
                        $compensation->reason.' — ทีมงานขอมอบบัตรแทนเงินสด ฿'.number_format((float) $recipient->amount)
                            ." จากทริป{$tripTitle} เข้าบัญชีของคุณแล้ว ใช้จองทริปถัดไปได้ถึง {$until} (รหัส {$voucher->displayCode()})",
                        $data + ['voucher_id' => $voucher->id, 'route' => 'gift_voucher'],
                    );
                }

                return;
            }

            $code = $compensation->promotion?->code;
            $label = $compensation->discount_type === 'percent'
                ? rtrim(rtrim(number_format((float) $compensation->value, 2), '0'), '.').'%'
                : '฿'.number_format((float) $compensation->value);

            foreach ($compensation->recipients->pluck('user_id')->unique() as $userId) {
                SmartNotification::send(
                    $userId,
                    'trip_compensation',
                    'ทีมงานขอมอบโค้ดส่วนลดให้คุณ 🙏',
                    $compensation->reason." — ทีมงานขอมอบโค้ดส่วนลด {$label} สำหรับการจองทริปครั้งถัดไป เก็บไว้ในคูปองของคุณแล้ว ใช้ได้ถึง {$until} (โค้ด {$code})",
                    $data + ['promo_code' => $code, 'route' => 'coupons'],
                );
            }
        } catch (\Throwable $e) {
            // ของเข้าบัญชีแล้ว — แจ้งเตือนพลาดบางคนไม่ควรทำให้แอดมินเห็นว่าแจกไม่สำเร็จ
            Log::warning('Trip compensation notify failed', ['compensation_id' => $compensation->id, 'error' => $e->getMessage()]);
        }
    }
}
