<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ประวัติการแจ้งไฟลต์หนึ่งครั้ง — ใครแจ้ง เปลี่ยนอะไร แจ้งลูกค้ากี่คน */
class FlightUpdate extends Model
{
    protected $fillable = [
        'schedule_id', 'leg_id', 'flight_label', 'changes', 'message',
        'notified', 'recipients', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'notified' => 'boolean',
            'recipients' => 'integer',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'schedule_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
