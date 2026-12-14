<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * แคมเปญของพาร์ทเนอร์ — ดู App\Services\PartnerCampaignService
 */
class PartnerCampaign extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAUSED = 'paused';

    protected $fillable = [
        'name', 'note', 'starts_on', 'ends_on', 'status', 'partner_kind', 'partner_ids', 'trip_ids',
        'click_multiplier', 'booking_bonus', 'budget', 'spent_satang', 'created_by_id',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'partner_ids' => 'array',
            'trip_ids' => 'array',
            'click_multiplier' => 'decimal:2',
            'booking_bonus' => 'decimal:2',
            'budget' => 'decimal:2',
            'spent_satang' => 'integer',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /** เปิดอยู่และวันนี้ (เวลาไทย) อยู่ในช่วง */
    public function scopeLiveOn(Builder $query, Carbon $now): Builder
    {
        $day = $now->copy()->setTimezone('Asia/Bangkok')->toDateString();

        return $query->where('status', self::STATUS_ACTIVE)
            ->whereDate('starts_on', '<=', $day)
            ->whereDate('ends_on', '>=', $day);
    }

    public function appliesTo(Partner $partner, ?int $tripId): bool
    {
        if ($this->partner_kind && $this->partner_kind !== $partner->kind) {
            return false;
        }
        if ($this->partner_ids && ! in_array($partner->id, array_map('intval', $this->partner_ids), true)) {
            return false;
        }
        if ($this->trip_ids && ($tripId === null || ! in_array($tripId, array_map('intval', $this->trip_ids), true))) {
            return false;
        }

        return true;
    }

    public function budgetSatang(): ?int
    {
        return $this->budget === null ? null : (int) round((float) $this->budget * 100);
    }

    public function hasRoomFor(int $satang): bool
    {
        $budget = $this->budgetSatang();

        return $budget === null || $this->spent_satang + $satang <= $budget;
    }
}
