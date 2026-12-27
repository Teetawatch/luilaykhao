<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * คำขอ/การอนุญาตให้ใบจองที่ยังค้างชำระขึ้นรถได้ — ดู App\Services\BoardingPaymentService
 *
 * เก็บเป็นแถวแทนช่องในใบจอง เพื่อให้ย้อนดูได้ว่าใครขอ ใครอนุญาต เมื่อไร เพราะอะไร
 */
class BoardingAllowance extends Model
{
    public const STATUS_REQUESTED = 'requested';

    public const STATUS_ALLOWED = 'allowed';

    public const STATUS_DENIED = 'denied';

    public const STATUS_REVOKED = 'revoked';

    protected $fillable = [
        'booking_id', 'schedule_id', 'status', 'amount',
        'requested_by_id', 'requested_at', 'request_note',
        'decided_by_id', 'decided_at', 'reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'schedule_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }
}
