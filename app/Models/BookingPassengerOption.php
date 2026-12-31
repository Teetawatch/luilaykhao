<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ตัวเลือกที่ผู้เดินทางคนนี้เลือก — ชื่อและราคาแช่ไว้ตอนเลือก */
class BookingPassengerOption extends Model
{
    protected $fillable = ['booking_passenger_id', 'group_id', 'choice_id', 'group_name', 'choice_name', 'price'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'group_id' => 'integer', 'choice_id' => 'integer'];
    }

    public function passenger(): BelongsTo
    {
        return $this->belongsTo(BookingPassenger::class, 'booking_passenger_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(TripOptionGroup::class, 'group_id');
    }

    public function choice(): BelongsTo
    {
        return $this->belongsTo(TripOptionChoice::class, 'choice_id');
    }

    /**
     * รูปที่ส่งออก API — ชื่อในภาษาของ request (คำแปลหาจากข้อความไทย ถ้าแอดมินแก้
     * ชื่อตัวเลือกไปแล้วจะได้ชื่อไทยที่แช่ไว้)
     *
     * @return array{group_id: ?int, choice_id: ?int, group_name: string, choice_name: string, price: float}
     */
    public function present(): array
    {
        return [
            'group_id' => $this->group_id,
            'choice_id' => $this->choice_id,
            'group_name' => $this->group ? $this->group->tr('name', $this->group_name) : $this->group_name,
            'choice_name' => $this->choice ? $this->choice->tr('name', $this->choice_name) : $this->choice_name,
            'price' => (float) $this->price,
        ];
    }
}
