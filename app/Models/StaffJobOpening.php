<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * งานที่เปิดรับสตาฟในรอบหนึ่ง ตำแหน่งหนึ่ง — ดู App\Services\StaffJobBoardService
 *
 * open → filled (ยืนยันครบจำนวน, เพิ่มจำนวนแล้วกลับเป็น open) · open/filled → closed (แอดมินปิด)
 */
class StaffJobOpening extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_FILLED = 'filled';

    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [self::STATUS_OPEN, self::STATUS_FILLED, self::STATUS_CLOSED];

    public const PAY_FLAT = 'flat';

    public const PAY_PER_DAY = 'per_day';

    public const PAY_TYPES = [self::PAY_FLAT, self::PAY_PER_DAY];

    public const MAX_SLOTS = 20;

    protected $fillable = [
        'schedule_id', 'position', 'slots', 'pay_type', 'pay_amount', 'required_skills', 'note',
        'closes_at', 'status', 'created_by_id', 'closed_at', 'instant_claim',
    ];

    protected function casts(): array
    {
        return [
            'slots' => 'integer',
            'pay_amount' => 'decimal:2',
            'required_skills' => 'array',
            'closes_at' => 'datetime',
            'instant_claim' => 'boolean',
            'closed_at' => 'datetime',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(StaffJobRequest::class, 'opening_id');
    }

    public function positionLabel(): string
    {
        return StaffApplication::POSITIONS[$this->position] ?? $this->position;
    }

    /** จำนวนวันของรอบ — ฐานคิดค่าตอบแทนแบบต่อวัน */
    public function days(): int
    {
        $schedule = $this->schedule;
        if (! $schedule?->departure_date) {
            return 1;
        }
        $end = $schedule->return_date ?? $schedule->departure_date;

        return max(1, (int) $schedule->departure_date->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);
    }

    /** ค่าตอบแทนทั้งงานต่อคน */
    public function payTotal(): float
    {
        $amount = (float) $this->pay_amount;

        return round($this->pay_type === self::PAY_PER_DAY ? $amount * $this->days() : $amount, 2);
    }

    /** ยังรับคำขอใหม่อยู่ไหม — เปิดอยู่ ยังไม่ถึงวันปิดรับ และรถยังไม่ออก */
    public function acceptsRequests(): bool
    {
        return $this->status === self::STATUS_OPEN
            && ($this->closes_at === null || $this->closes_at->isFuture())
            && $this->schedule !== null
            && $this->schedule->status !== 'cancelled'
            && ! $this->schedule->hasDeparted();
    }
}
