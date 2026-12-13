<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * share / preview / click ของลิงก์พาร์ทเนอร์ — ดู App\Services\PartnerLinkTracker
 */
class PartnerLinkEvent extends Model
{
    public const KIND_SHARE = 'share';

    public const KIND_PREVIEW = 'preview';

    public const KIND_CLICK = 'click';

    public const FLAG_SELF = 'self';

    public const FLAG_SUSPECT = 'suspect';

    // ผลตรวจ "คลิกคุณภาพ" (QualifiedClickService) — null = ยังรอสัญญาณจากหน้าทริป
    /** ผ่านเกณฑ์ แต่ไม่ได้เงิน (ดู quality_note: เพดาน งบ ปิดอยู่ คนเดิมทริปเดิม) */
    public const QUALITY_QUALIFIED = 'qualified';

    /** ผ่านเกณฑ์และได้รายได้ (รอตรวจสอบ) */
    public const QUALITY_REWARDED = 'rewarded';

    /** ผ่านเกณฑ์ แต่ความเสี่ยงสูง — รายได้พักไว้ให้ทีมงานดู */
    public const QUALITY_REVIEW = 'review';

    public const QUALITY_REJECTED = 'rejected';

    protected $fillable = [
        'partner_id', 'partner_link_id', 'kind', 'day', 'platform', 'visitor_hash', 'ip_hash',
        'referrer_host', 'client', 'user_id', 'flag', 'hits', 'trip_id', 'ua_hash', 'quality',
        'quality_note', 'risk_score', 'engaged_at',
    ];

    protected function casts(): array
    {
        return ['day' => 'date', 'hits' => 'integer', 'risk_score' => 'integer', 'engaged_at' => 'datetime'];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(PartnerLink::class, 'partner_link_id');
    }
}
