<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Promotion;
use App\Models\SavedPromotion;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * กติกาของโค้ดโปรโมชัน (ตาราง promotions) ที่เดียว — ทั้งปุ่ม "ใช้โค้ด"
 * (PromotionController::validateCode) และตอนจองจริง (BookingService) ถามที่นี่
 * เดิมสองที่เขียนแยกกันแล้วเพี้ยน (ตอนจองไม่เช็ค ends_at ของ Flash Sale)
 *
 * คูปองแจกจำนวนจำกัด (`claim_limit`): ลูกค้ากด "เก็บ" = ได้ใบหนึ่งจากโควตา
 * (saved_promotions.claimed_at) เก็บครบแล้วคนอื่นเก็บไม่ได้ ส่วนคนที่ถือใบใช้ได้
 * จนหมดอายุแม้โควตาเต็มแล้ว กรอกโค้ดตอนจองโดยยังไม่เคยเก็บ (เว็บ/LIFF ไม่มีกระเป๋า
 * คูปอง) = เก็บให้ตอนนั้นถ้ายังเหลือ
 *
 * จำนวนครั้งต่อคน (`per_user_limit`) นับจากใบจองที่ยังไม่ถูกยกเลิก — ใบที่ยกเลิก/
 * คืนเงินคืนสิทธิ์ให้เอง ส่วน used_count ลดตามใน BookingObserver
 */
class PromotionService
{
    /** ใบจองสถานะนี้ไม่นับว่าใช้โค้ดไปแล้ว — ตรงกับ BookingObserver::REVERSING_STATUSES */
    public const ENDED_STATUSES = ['cancelled', 'refunded'];

    /** วันนี้ตามเวลาไทย (Y-m-d) — วันเริ่ม/วันสิ้นสุดโปรโมชันเป็นวันตามปฏิทินไทย */
    public static function thaiToday(): string
    {
        return now('Asia/Bangkok')->toDateString();
    }

    /**
     * เหตุที่ใช้โค้ดนี้ไม่ได้ (ข้อความภาษาไทยผ่าน __()) หรือ null = ใช้ได้
     * `$tripId` null = ไม่ตรวจทริป (เช่น ตอนเก็บคูปองจากหน้าแรก)
     */
    public function problemFor(Promotion $promotion, ?int $userId, ?int $tripId): ?string
    {
        // start_date/end_date are Thai calendar days — compare against the Thai
        // date, not UTC (between 00:00–07:00 Thai time UTC is still yesterday,
        // so a code starting "today" was refused as not started yet).
        $today = self::thaiToday();

        return match (true) {
            ! $promotion->is_active => __('ไม่พบโค้ดส่วนลดนี้ หรือโค้ดถูกปิดใช้งานแล้ว'),
            $promotion->start_date && $today < $promotion->start_date->toDateString() => __('โค้ดส่วนลดนี้ยังไม่เริ่มใช้งาน'),
            $promotion->end_date && $today > $promotion->end_date->toDateString(),
            $promotion->ends_at && now()->gt($promotion->ends_at) => __('โค้ดส่วนลดนี้หมดอายุแล้ว'),
            $promotion->max_uses && $promotion->used_count >= $promotion->max_uses => __('โค้ดส่วนลดนี้ถูกใช้ครบจำนวนแล้ว'),
            $tripId !== null && ! $promotion->appliesToTrip($tripId) => __('โค้ดส่วนลดนี้ใช้กับทริปนี้ไม่ได้'),
            $userId === null && ($promotion->per_user_limit || $promotion->isClaimLimited()) => __('กรุณาเข้าสู่ระบบก่อนใช้โค้ดส่วนลดนี้'),
            $promotion->per_user_limit && $this->usesBy($promotion, $userId) >= $promotion->per_user_limit => __('คุณใช้โค้ดส่วนลดนี้ครบสิทธิ์แล้ว'),
            $promotion->isClaimLimited() && $promotion->claimsLeft() <= 0 && ! $this->holdsClaim($promotion, $userId) => __('คูปองนี้ถูกเก็บครบจำนวนแล้ว'),
            default => null,
        };
    }

    /** ใบจองของลูกค้าที่ใช้โค้ดนี้และยังไม่ถูกยกเลิก */
    public function usesBy(Promotion $promotion, ?int $userId): int
    {
        if ($userId === null) {
            return 0;
        }

        return Booking::where('user_id', $userId)
            ->where('promotion_id', $promotion->id)
            ->whereNotIn('status', self::ENDED_STATUSES)
            ->count();
    }

    /** เหมือน usesBy แต่ทีละหลายโค้ด — [promotion_id => จำนวนครั้ง] */
    public function usesByMany(int $userId, Collection $promotionIds): Collection
    {
        if ($promotionIds->isEmpty()) {
            return collect();
        }

        return Booking::where('user_id', $userId)
            ->whereIn('promotion_id', $promotionIds)
            ->whereNotIn('status', self::ENDED_STATUSES)
            ->groupBy('promotion_id')
            ->selectRaw('promotion_id, COUNT(*) as uses')
            ->pluck('uses', 'promotion_id')
            ->map(fn ($n) => (int) $n);
    }

    /** วันที่จองล่าสุดด้วยแต่ละโค้ด (ใบที่ยังไม่ถูกยกเลิก) — [promotion_id => Carbon] */
    public function lastUsedByMany(int $userId, Collection $promotionIds): Collection
    {
        if ($promotionIds->isEmpty()) {
            return collect();
        }

        return Booking::where('user_id', $userId)
            ->whereIn('promotion_id', $promotionIds)
            ->whereNotIn('status', self::ENDED_STATUSES)
            ->groupBy('promotion_id')
            ->selectRaw('promotion_id, MAX(created_at) as last_used_at')
            ->pluck('last_used_at', 'promotion_id')
            ->map(fn ($at) => Carbon::parse($at));
    }

    /**
     * สถานะของคูปองที่ลูกค้าเก็บไว้ สำหรับหน้า "คูปองของฉัน"
     *
     * `usable` = ใช้จองได้ตอนนี้ / `used` = ลูกค้าใช้ไปแล้วและใช้ซ้ำไม่ได้ /
     * `expired` = ใช้ไม่ได้ทั้งที่ยังไม่เคยใช้ พร้อม `reason`: expired | used_up | closed
     * โค้ดที่เคยใช้แล้วหมดอายุทีหลังนับเป็น used — ลูกค้าไม่ได้เสียสิทธิ์อะไร
     *
     * null = แอดมินเลื่อนวันเริ่มออกไป ยังไม่ถึงวันใช้ (ถึงวันแล้วกลับมาเอง)
     *
     * @return array{status: string, reason: ?string, ended_at: ?CarbonInterface}|null
     */
    public function walletState(Promotion $promotion, int $uses, bool $holdsClaim): ?array
    {
        $expiredAt = $this->expiredAt($promotion);
        $reason = match (true) {
            $expiredAt !== null => 'expired',
            ! $promotion->is_active => 'closed',
            $promotion->max_uses && $promotion->used_count >= $promotion->max_uses,
            $promotion->isClaimLimited() && ! $holdsClaim && $promotion->claimsLeft() <= 0 => 'used_up',
            default => null,
        };

        if ($uses > 0 && ($reason !== null || ($promotion->per_user_limit && $uses >= $promotion->per_user_limit))) {
            return ['status' => 'used', 'reason' => null, 'ended_at' => null];
        }
        if ($reason !== null) {
            // ปิด/สิทธิ์เต็มไม่มีเวลาบันทึกไว้ตรง ๆ — ใช้เวลาที่แถวถูกแก้ล่าสุดแทน
            return ['status' => 'expired', 'reason' => $reason, 'ended_at' => $expiredAt ?? $promotion->updated_at];
        }
        if ($promotion->start_date && self::thaiToday() < $promotion->start_date->toDateString()) {
            return null;
        }

        return ['status' => 'usable', 'reason' => null, 'ended_at' => null];
    }

    /** เวลาที่โค้ดหมดอายุไปแล้ว หรือ null = ยังไม่หมด (end_date นับถึงสิ้นวันตามเวลาไทย) */
    private function expiredAt(Promotion $promotion): ?CarbonInterface
    {
        $endOfLastDay = $promotion->end_date
            ? Carbon::parse($promotion->end_date->toDateString(), 'Asia/Bangkok')->endOfDay()
            : null;

        return collect([$promotion->ends_at, $endOfLastDay])
            ->filter(fn ($at) => $at !== null && now()->gt($at))
            ->sortBy(fn ($at) => $at->getTimestamp())
            ->first();
    }

    public function holdsClaim(Promotion $promotion, ?int $userId): bool
    {
        return $userId !== null && SavedPromotion::where('user_id', $userId)
            ->where('promotion_id', $promotion->id)
            ->whereNotNull('claimed_at')
            ->exists();
    }

    /**
     * เก็บคูปองเข้าบัญชี — คูปองจำนวนจำกัดได้ใบจากโควตาด้วย (ถ้ายังไม่เคยได้)
     * เก็บซ้ำ = ดันขึ้นเป็นตัวล่าสุด โควตาเต็มแล้วโยน RuntimeException ข้อความไทย
     *
     * ล็อกแถว promotions ก่อนนับ คนกดพร้อมกันจึงไม่แจกเกิน — เรียกจากใน
     * transaction ของ BookingService ได้ (กลายเป็น savepoint)
     */
    public function claim(Promotion $promotion, int $userId): SavedPromotion
    {
        return DB::transaction(function () use ($promotion, $userId) {
            $locked = Promotion::whereKey($promotion->id)->lockForUpdate()->firstOrFail();
            $row = SavedPromotion::firstOrNew(['user_id' => $userId, 'promotion_id' => $locked->id]);

            if ($locked->isClaimLimited() && ! $row->claimed_at) {
                if ($locked->claimsLeft() <= 0) {
                    throw new \RuntimeException(__('คูปองนี้ถูกเก็บครบจำนวนแล้ว'));
                }
                $locked->increment('claimed_count');
                $row->claimed_at = now();
            }

            // ให้ผู้เรียกเห็นยอดล่าสุด (เช่น ตอบ claims_left หลังกดเก็บ)
            $promotion->claimed_count = $locked->claimed_count;

            if ($row->exists && ! $row->isDirty()) {
                $row->touch();
            } else {
                $row->save();
            }

            return $row;
        });
    }

    /**
     * เอาคูปองออกจากบัญชี — ใบที่ยังไม่เคยใช้คืนโควตาให้คนอื่นเก็บต่อ ใบที่ใช้ไป
     * แล้วยังนับว่าแจกไปแล้ว (ไม่งั้นแจกได้เกินจำนวน)
     */
    public function release(SavedPromotion $row): void
    {
        DB::transaction(function () use ($row) {
            $promotion = Promotion::whereKey($row->promotion_id)->lockForUpdate()->first();
            if ($promotion && $row->claimed_at && $this->usesBy($promotion, $row->user_id) === 0) {
                Promotion::whereKey($promotion->id)->where('claimed_count', '>', 0)->decrement('claimed_count');
            }
            $row->delete();
        });
    }

    /** ใบจองที่ใช้โค้ดนี้ถูกยกเลิก/คืนเงิน — คืนจำนวนครั้งให้โค้ด (เรียกครั้งเดียวต่อใบ) */
    public function restoreForBooking(Booking $booking): void
    {
        if (! $booking->promotion_id) {
            return;
        }

        Promotion::whereKey($booking->promotion_id)
            ->where('used_count', '>', 0)
            ->decrement('used_count');
    }
}
