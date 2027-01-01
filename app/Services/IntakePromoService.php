<?php

namespace App\Services;

use App\Models\CustomerIntake;
use App\Models\GiftVoucher;
use App\Models\LoyaltyRedemption;
use App\Models\LoyaltyReward;
use App\Models\Promotion;

/**
 * โค้ดส่วนลดบนหน้ากลุ่ม (/g/{token}) — โค้ดโปรโมชัน คูปองสมาชิก หรือบัตรของขวัญ
 *
 * หน้านี้ไม่มีใครล็อกอิน สิทธิ์ของโค้ดจึงเทียบกับบัญชีที่ใบจองจะไปอยู่ (เบอร์/อีเมล
 * ของคนเปิดกลุ่ม) ตัวเดียวกับที่ {@see IntakeBookingService} ใช้ตอนกดจอง
 *
 * ที่นี่แค่ตรวจและประมาณส่วนลดให้เห็นก่อน ยอดจริงและการตัดสิทธิ์เกิดใน BookingService
 */
class IntakePromoService
{
    public function __construct(
        private readonly PromotionService $promotions,
        private readonly CustomerAccountService $accounts,
    ) {}

    /**
     * เก็บโค้ดไว้กับกลุ่ม — ใช้จริงตอนกดจอง
     *
     * @throws \Exception ข้อความที่แสดงให้ลูกค้าได้ตรง ๆ
     */
    public function apply(CustomerIntake $intake, string $code): void
    {
        if (blank($code)) {
            throw new \Exception(__('กรุณากรอกโค้ดส่วนลด'));
        }

        if ($problem = $this->problem($intake, $code)) {
            throw new \Exception($problem);
        }

        $stored = $this->find($code) instanceof GiftVoucher
            ? GiftVoucher::normalizeCode($code)
            : Promotion::normalizeCode($code);

        $intake->forceFill(['promotion_code' => $stored])->save();
    }

    public function remove(CustomerIntake $intake): void
    {
        $intake->forceFill(['promotion_code' => null])->save();
    }

    /** เหตุที่ใช้โค้ดนี้ไม่ได้ หรือ null = ใช้ได้ */
    public function problem(CustomerIntake $intake, string $code): ?string
    {
        $found = $this->find($code);
        $userId = $this->ownerId($intake);

        if ($found instanceof GiftVoucher) {
            return match (true) {
                $found->status === GiftVoucher::STATUS_UNDER_REVIEW => __('บัตรของขวัญนี้กำลังรอยืนยันการชำระเงิน ยังใช้ไม่ได้ครับ'),
                $found->status !== GiftVoucher::STATUS_ACTIVE => __('ไม่พบบัตรของขวัญนี้ กรุณาตรวจสอบรหัสอีกครั้ง'),
                ! $found->canBeUsedBy($userId) => __('บัตรของขวัญนี้เป็นของบัญชีอื่น'),
                $found->isExpired() => __('บัตรของขวัญนี้หมดอายุแล้ว'),
                (float) $found->balance <= 0 => __('บัตรของขวัญนี้ใช้ครบยอดแล้ว'),
                default => null,
            };
        }

        if ($found instanceof LoyaltyRedemption) {
            return $found->isUsableBy($userId)
                ? null
                : __('คูปองนี้ใช้ไม่ได้ (อาจถูกใช้ไปแล้ว หมดอายุ หรือไม่ใช่ของบัญชีนี้)');
        }

        if (! $found) {
            return __('ไม่พบโค้ดส่วนลดนี้');
        }

        // 0 = ลูกค้าใหม่ที่ยังไม่มีบัญชี: ใบจองจะเปิดบัญชีให้เอง จึงไม่ตอบว่า "เข้าสู่ระบบก่อน"
        return $this->promotions->problemFor($found, $userId ?? 0, $intake->schedule?->trip_id);
    }

    /**
     * ส่วนลดโดยประมาณของโค้ดที่กลุ่มนี้ใส่ไว้ — ลำดับเดียวกับ BookingService:
     * โค้ด/คูปองหักจากค่าทริปกับค่าเช่า บัตรของขวัญหักจากยอดทั้งหมดเป็นลำดับสุดท้าย
     *
     * @param  float  $discountable  ค่าทริป + ค่าเช่าอุปกรณ์
     * @param  float  $fees  ค่าบริการที่ไม่ร่วมส่วนลด (Border Pass, ค่ารับนอกเขต)
     * @return array{code: string, is_voucher: bool, amount: float, problem: ?string}|null
     */
    public function preview(CustomerIntake $intake, float $discountable, float $rentals, float $fees): ?array
    {
        $code = (string) $intake->promotion_code;
        if ($code === '') {
            return null;
        }

        $found = $this->find($code);
        $problem = $this->problem($intake, $code);
        $amount = 0.0;

        if ($problem === null) {
            $amount = match (true) {
                $found instanceof GiftVoucher => min((float) $found->balance, $discountable + $fees),
                $found instanceof LoyaltyRedemption => $found->discountFor($discountable, $rentals),
                $found->type === 'percent' => min($discountable * (float) $found->value / 100, $discountable),
                default => min((float) $found->value, $discountable),
            };

            if ($found instanceof LoyaltyRedemption && $amount <= 0) {
                $problem = $found->rewardType() === LoyaltyReward::TYPE_FREE_RENTAL
                    ? __('คูปองนี้ใช้กับค่าเช่าอุปกรณ์ กรุณาเลือกอุปกรณ์ที่ต้องการเช่าก่อน')
                    : __('คูปองนี้ไม่มีส่วนลดเหลืออยู่');
            }
        }

        return [
            // ลิงก์กลุ่มอยู่ในแชท ใครก็เปิดได้ และรหัสบัตรของขวัญใช้แทนเงินได้ จึงปิดไว้
            'code' => $found instanceof GiftVoucher ? 'GV-••••'.substr($code, -4) : $code,
            'is_voucher' => $found instanceof GiftVoucher,
            'amount' => round($amount, 2),
            'problem' => $problem,
        ];
    }

    /** ลำดับเดียวกับ BookingService: บัตรของขวัญ → คูปองสมาชิก → โค้ดโปรโมชัน */
    private function find(string $code): GiftVoucher|LoyaltyRedemption|Promotion|null
    {
        $voucher = GiftVoucher::looksLikeCode($code)
            ? GiftVoucher::where('code', GiftVoucher::normalizeCode($code))->first()
            : null;
        $code = Promotion::normalizeCode($code);

        return $voucher
            ?? LoyaltyRedemption::with('reward')->where('coupon_code', $code)->first()
            ?? Promotion::where('code', $code)->first();
    }

    /** บัญชีที่ใบจองของกลุ่มนี้จะไปอยู่ — null = ลูกค้าใหม่ */
    private function ownerId(CustomerIntake $intake): ?int
    {
        $lead = $intake->people()->where('is_lead', true)->first() ?? $intake->people()->first();

        return $this->accounts->find(
            (string) ($lead?->phone ?: $intake->contact_phone),
            $lead?->email ?: $intake->contact_email,
        )?->id;
    }
}
