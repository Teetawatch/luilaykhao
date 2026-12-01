<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * จุดรวมขบวน (ปั๊มกลางทาง จุดพัก ร้านข้าว) — ของทุกคันในขบวนเดียวกัน จึงผูกกับ
 * (trip_id, departure_date) ไม่ใช่รอบ ดู ConvoyService
 */
class ConvoyStop extends Model
{
    protected $fillable = [
        'trip_id', 'departure_date', 'stop_date', 'time', 'title', 'note',
        'map_url', 'latitude', 'longitude', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'departure_date' => 'date',
            'stop_date' => 'date',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
}
