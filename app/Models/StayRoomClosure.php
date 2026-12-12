<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** ห้องหนึ่งถูกเจ้าของปิดในคืนหนึ่ง (ขายช่องทางอื่น/ซ่อม) */
class StayRoomClosure extends Model
{
    protected $fillable = ['stay_room_id', 'night'];

    protected function casts(): array
    {
        return ['night' => 'date'];
    }

    /** เก็บเป็น Y-m-d ล้วน — เทียบช่วงคืนเป็นสตริงเหมือน stay_room_nights */
    protected function night(): Attribute
    {
        return Attribute::make(set: fn ($value) => $value === null ? null : Carbon::parse($value)->toDateString());
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(StayRoom::class, 'stay_room_id');
    }
}
