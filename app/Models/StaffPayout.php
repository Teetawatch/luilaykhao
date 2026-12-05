<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** การโอนค่าตอบแทนสตาฟหนึ่งครั้ง — กวาดรายได้ที่อนุมัติแล้ว หัก ณ ที่จ่าย และมีเลข 50 ทวิ */
class StaffPayout extends Model
{
    protected $fillable = [
        'user_id', 'gross_amount', 'withholding_percent', 'withholding_amount', 'net_amount',
        'earning_count', 'paid_at', 'reference', 'slip_path', 'note', 'certificate_no', 'paid_by_id',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'decimal:2',
            'withholding_percent' => 'decimal:2',
            'withholding_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(StaffEarning::class, 'payout_id');
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by_id');
    }
}
