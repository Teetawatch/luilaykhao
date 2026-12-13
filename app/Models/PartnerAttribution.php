<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ลิงก์พาร์ทเนอร์ล่าสุดที่บัญชีนี้กด (ตอนล็อกอินอยู่) — หนึ่งแถวต่อบัญชี คลิกใหม่ทับคลิกเก่า
 * ให้การจองจากเครื่องหรือแอปอื่นภายในช่วง attribution ยังผูกกับพาร์ทเนอร์คนนั้นได้
 */
class PartnerAttribution extends Model
{
    protected $fillable = ['user_id', 'partner_id', 'partner_link_id', 'clicked_at'];

    protected function casts(): array
    {
        return ['clicked_at' => 'datetime'];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(PartnerLink::class, 'partner_link_id');
    }
}
