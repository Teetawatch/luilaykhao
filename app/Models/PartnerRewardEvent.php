<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * รายได้จากกิจกรรมหนึ่งรายการ (คลิกคุณภาพ / หัวใจ / เริ่มจอง) — ดู App\Services\PartnerRewardService
 *
 * จำนวนเงินเป็นสตางค์ และเป็นอัตรา ณ ตอนได้สิทธิ์ (แก้อัตราทีหลังไม่ย้อนมาเปลี่ยน)
 */
class PartnerRewardEvent extends Model
{
    public const KIND_CLICK = 'click';

    public const KIND_FAVORITE = 'favorite';

    public const KIND_BOOKING_START = 'booking_start';

    public const KINDS = [self::KIND_CLICK, self::KIND_FAVORITE, self::KIND_BOOKING_START];

    /** รอครบช่วงตรวจสอบ */
    public const STATUS_PENDING = 'pending';

    /** ความเสี่ยงสูง — พักไว้ให้ทีมงานตัดสิน */
    public const STATUS_HELD = 'held';

    /** ผ่านแล้ว รวมเข้า partner_commissions (ยอดรอโอน) */
    public const STATUS_APPROVED = 'approved';

    /** ไม่ได้รับ — คืนงบ */
    public const STATUS_REJECTED = 'rejected';

    /** สถานะที่ยังกินงบ/เพดานอยู่ */
    public const LIVE_STATUSES = [self::STATUS_PENDING, self::STATUS_HELD, self::STATUS_APPROVED];

    protected $fillable = [
        'partner_id', 'kind', 'status', 'amount_satang', 'day', 'trip_id', 'partner_link_id',
        'partner_link_event_id', 'booking_id', 'user_id', 'visitor_hash', 'idempotency_key',
        'risk_score', 'risk_reasons', 'validate_after', 'decided_at', 'decided_by_id',
        'reject_reason', 'partner_commission_id', 'partner_campaign_id', 'campaign_extra_satang',
    ];

    protected function casts(): array
    {
        return [
            'day' => 'date',
            'amount_satang' => 'integer',
            'campaign_extra_satang' => 'integer',
            'risk_score' => 'integer',
            'risk_reasons' => 'array',
            'validate_after' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(PartnerLink::class, 'partner_link_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(PartnerCampaign::class, 'partner_campaign_id');
    }

    public function commission(): BelongsTo
    {
        return $this->belongsTo(PartnerCommission::class, 'partner_commission_id');
    }

    public function amountBaht(): float
    {
        return round($this->amount_satang / 100, 2);
    }
}
