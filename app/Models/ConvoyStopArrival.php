<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * คันนี้ถึงจุดรวมขบวนนี้แล้ว — source 'gps' (ระบบเห็นรถอยู่ในรัศมี) หรือ 'staff' (สตาฟกดเอง)
 */
class ConvoyStopArrival extends Model
{
    public const SOURCE_GPS = 'gps';

    public const SOURCE_STAFF = 'staff';

    protected $fillable = ['convoy_stop_id', 'schedule_id', 'arrived_at', 'source', 'user_id'];

    protected function casts(): array
    {
        return ['arrived_at' => 'datetime'];
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(ConvoyStop::class, 'convoy_stop_id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'schedule_id');
    }
}
