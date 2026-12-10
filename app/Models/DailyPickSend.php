<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * ข่าวประจำวันที่ส่งให้ใครไปแล้ว — ดู [\App\Services\DailyPickService]
 */
class DailyPickSend extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'sent_on', 'slot', 'kind', 'topic', 'trip_id'];

    protected function casts(): array
    {
        return [
            'sent_on' => 'date',
            'created_at' => 'datetime',
        ];
    }
}
