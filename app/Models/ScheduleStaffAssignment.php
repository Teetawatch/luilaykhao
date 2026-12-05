<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduleStaffAssignment extends Model
{
    protected $fillable = [
        'schedule_id',
        'user_id',
        'assigned_by',
        'released_at',
        // หัวหน้าทริปของทั้งขบวน — ตั้งผ่าน ConvoyService::setLead เท่านั้น
        'is_lead',
        // แจ้ง "ไปไม่ได้" หลังเส้นตายถอนตัว — StaffDropoutService
        'drop_requested_at',
        'drop_reason',
    ];

    protected $casts = [
        'released_at' => 'datetime',
        'is_lead' => 'boolean',
        'drop_requested_at' => 'datetime',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'schedule_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
