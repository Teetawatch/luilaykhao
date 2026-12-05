<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduleCompensationRecipient extends Model
{
    protected $table = 'schedule_compensation_recipients';

    protected $fillable = [
        'schedule_compensation_id', 'booking_id', 'user_id', 'travellers', 'amount', 'gift_voucher_id',
    ];

    protected function casts(): array
    {
        return [
            'travellers' => 'integer',
            'amount' => 'decimal:2',
        ];
    }

    public function compensation(): BelongsTo
    {
        return $this->belongsTo(ScheduleCompensation::class, 'schedule_compensation_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function giftVoucher(): BelongsTo
    {
        return $this->belongsTo(GiftVoucher::class);
    }
}
