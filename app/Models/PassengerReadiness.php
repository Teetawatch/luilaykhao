<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** คำตอบของผู้เดินทางหนึ่งคนต่อเรื่องหนึ่งเรื่องในรอบหนึ่งรอบ (TravelReadinessService) */
class PassengerReadiness extends Model
{
    protected $table = 'passenger_readiness';

    protected $fillable = [
        'booking_passenger_id', 'schedule_id', 'item', 'status', 'note', 'by_team', 'updated_by',
    ];

    protected function casts(): array
    {
        return ['by_team' => 'boolean'];
    }

    public function passenger(): BelongsTo
    {
        return $this->belongsTo(BookingPassenger::class, 'booking_passenger_id');
    }
}
