<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ห้องแชทลูกค้าหนึ่งคนกับที่พักหนึ่งแห่ง — ดู App\Services\StayMessageService
 */
class StayThread extends Model
{
    protected $fillable = [
        'stay_id', 'user_id', 'stay_booking_id', 'last_message_at', 'last_message_preview',
        'last_sender_role', 'customer_last_read_id', 'host_last_read_id',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'customer_last_read_id' => 'integer',
            'host_last_read_id' => 'integer',
        ];
    }

    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(StayBooking::class, 'stay_booking_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(StayMessage::class);
    }
}
