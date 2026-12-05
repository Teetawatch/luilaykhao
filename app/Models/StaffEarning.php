<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * รายได้ของสตาฟหนึ่งคนในหนึ่งรอบ — เกิดเมื่อทริปจบ (StaffPayService::syncEnded)
 *
 * ยอดตั้งต้น: งานจากกระดาน = ยอดที่บันทึกตอนได้งาน · ใส่ชื่อเอง = ค่าแรงต่อวัน × จำนวนวัน
 * ยอดจริง = base_amount + adjustment (ค่าล่วงเวลา/คืนเงินสำรองจ่าย/หัก) · หัก ณ ที่จ่ายคิดตอนโอน
 */
class StaffEarning extends Model
{
    public const STATUS_AWAITING = 'awaiting_approval';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PAID = 'paid';

    public const STATUS_VOID = 'void';

    public const SOURCE_BOARD = 'board';

    public const SOURCE_MANUAL = 'manual';

    protected $fillable = [
        'user_id', 'schedule_id', 'source', 'job_request_id', 'days', 'rate',
        'base_amount', 'adjustment', 'adjustment_note', 'status', 'void_reason',
        'due_on', 'approved_by_id', 'approved_at', 'payout_id',
    ];

    protected function casts(): array
    {
        return [
            'days' => 'integer',
            'rate' => 'decimal:2',
            'base_amount' => 'decimal:2',
            'adjustment' => 'decimal:2',
            'due_on' => 'date',
            'approved_at' => 'datetime',
        ];
    }

    public function amount(): float
    {
        return round((float) $this->base_amount + (float) $this->adjustment, 2);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'schedule_id');
    }

    public function jobRequest(): BelongsTo
    {
        return $this->belongsTo(StaffJobRequest::class, 'job_request_id');
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(StaffPayout::class, 'payout_id');
    }
}
