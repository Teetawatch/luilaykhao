<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ที่พักที่ลูกค้ากดหัวใจไว้ — เก็บไว้เทียบหลายที่ก่อนตัดสินใจ
 */
class SavedStay extends Model
{
    /** เก็บได้ไม่เกินเท่านี้ต่อบัญชี */
    public const MAX_PER_USER = 200;

    protected $fillable = ['user_id', 'stay_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class);
    }
}
