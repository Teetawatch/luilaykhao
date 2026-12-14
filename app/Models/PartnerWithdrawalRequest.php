<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * คำขอถอนเงินของพาร์ทเนอร์ — ดู App\Services\PartnerWithdrawalService
 */
class PartnerWithdrawalRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    /** ทีมงานบันทึกการโอนแล้ว (payout_id) */
    public const STATUS_PAID = 'paid';

    /** ทีมงานยังโอนไม่ได้ (เช่น บัญชีผิด) — ขอใหม่ได้ทันทีหลังแก้ */
    public const STATUS_REJECTED = 'rejected';

    /** พาร์ทเนอร์ยกเลิกเอง */
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'partner_id', 'amount', 'status', 'note', 'reject_reason', 'payout_id',
        'decided_by_id', 'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'decided_at' => 'datetime',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(PartnerPayout::class, 'payout_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }
}
