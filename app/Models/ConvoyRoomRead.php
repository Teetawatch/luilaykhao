<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** อ่านห้องสตาฟของขบวนถึงข้อความไหนแล้ว — ต่อคน ต่อทริป+วันออก */
class ConvoyRoomRead extends Model
{
    protected $fillable = ['user_id', 'trip_id', 'departure_date', 'last_read_id'];

    protected function casts(): array
    {
        return ['last_read_id' => 'integer'];
    }

    /** เก็บเป็น Y-m-d เปล่า ๆ เพื่อให้ firstOrNew/unique จับแถวเดิมได้ทุกฐานข้อมูล */
    protected function departureDate(): Attribute
    {
        return Attribute::make(
            set: fn ($value) => $value === null ? null : Carbon::parse($value)->toDateString(),
        );
    }
}
