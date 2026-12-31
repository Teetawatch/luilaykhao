<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** ราคา/จำนวน/เปิดปิดของตัวเลือกเฉพาะรอบ — ช่องที่เป็น null ใช้ค่าของทริป */
class ScheduleOptionOverride extends Model
{
    protected $fillable = ['schedule_id', 'choice_id', 'price', 'capacity', 'is_available'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'capacity' => 'integer',
            'is_available' => 'boolean',
        ];
    }
}
