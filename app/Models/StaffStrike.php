<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ใบเตือนสตาฟ — ถอนตัวหลังเส้นตาย (1 แต้ม) หรือไม่มาทำงานโดยไม่แจ้ง (2 แต้ม)
 * มีผลจนถึง expires_at; แอดมินยกเลิกได้ (revoked_at)
 */
class StaffStrike extends Model
{
    public const REASON_LATE_DROP = 'late_drop';

    public const REASON_NO_SHOW = 'no_show';

    public const POINTS = [
        self::REASON_LATE_DROP => 1,
        self::REASON_NO_SHOW => 2,
    ];

    public const LABELS = [
        self::REASON_LATE_DROP => 'ถอนตัวหลังเส้นตาย',
        self::REASON_NO_SHOW => 'ไม่มาทำงานโดยไม่แจ้ง',
    ];

    protected $fillable = [
        'user_id', 'schedule_id', 'reason', 'points', 'note',
        'created_by_id', 'expires_at', 'revoked_at', 'revoked_by_id',
    ];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && $this->expires_at?->isFuture();
    }

    public function label(): string
    {
        return self::LABELS[$this->reason] ?? $this->reason;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'schedule_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
