<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * สตาฟขอรับงานจากกระดานงาน — pending → confirmed (เข้ารอบ) | declined | withdrawn (ถอนเอง)
 */
class StaffJobRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_WITHDRAWN = 'withdrawn';

    /** ได้งานแล้วถอนตัวเอง / ทีมงานเอาออกตามคำขอ "ไปไม่ได้" */
    public const STATUS_DROPPED = 'dropped';

    /** ทีมงานเอาชื่อออกจากรอบเอง (หน้าสตาฟประจำรอบ) */
    public const STATUS_REMOVED = 'removed';

    protected $fillable = [
        'opening_id', 'user_id', 'status', 'note', 'pay_total', 'pay_days',
        'decided_by_id', 'decided_at', 'decline_reason',
    ];

    protected function casts(): array
    {
        return [
            'pay_total' => 'decimal:2',
            'pay_days' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    public function opening(): BelongsTo
    {
        return $this->belongsTo(StaffJobOpening::class, 'opening_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }
}
