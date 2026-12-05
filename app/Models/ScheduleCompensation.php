<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** แอดมินแจกของชดเชยให้ลูกค้าทั้งรอบหนึ่งครั้ง — ดู TripCompensationService */
class ScheduleCompensation extends Model
{
    /** ตั้งเอง — Laravel ถือว่า "compensation" นับไม่ได้ จะเดาเป็น schedule_compensation */
    protected $table = 'schedule_compensations';

    public const KIND_VOUCHER = 'voucher';

    public const KIND_DISCOUNT = 'discount';

    public const BASIS_PER_TRAVELLER = 'per_traveller';

    public const BASIS_PER_BOOKING = 'per_booking';

    protected $fillable = [
        'trip_schedule_id', 'kind', 'basis', 'discount_type', 'value', 'reason',
        'expires_on', 'promotion_id', 'recipients_count', 'total_value', 'created_by_id',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'total_value' => 'decimal:2',
            'recipients_count' => 'integer',
            'expires_on' => 'date',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'trip_schedule_id');
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(ScheduleCompensationRecipient::class);
    }
}
