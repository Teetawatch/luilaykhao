<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ห้องจริงที่ใบจองที่พักถือ — room_label แช่ชื่อห้อง ณ วันจอง */
class StayBookingRoom extends Model
{
    protected $fillable = ['stay_booking_id', 'stay_room_id', 'room_label'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(StayBooking::class, 'stay_booking_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(StayRoom::class, 'stay_room_id');
    }
}
