<?php

namespace App\Models;

use App\Models\Concerns\HasContentTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** คำถามที่ผู้เดินทางแต่ละคนเลือกได้หนึ่งข้อ (ไม่เลือกก็ได้) เช่น "ตั๋วเครื่องบิน" (ดู TripOptionService) */
class TripOptionGroup extends Model
{
    use HasContentTranslations, SoftDeletes;

    /** ช่องที่ระบบแปลให้ลูกค้าต่างชาติ (ดู ContentTranslationService) */
    protected array $translatableContent = ['name', 'description'];

    protected $fillable = ['trip_id', 'name', 'description', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function choices(): HasMany
    {
        return $this->hasMany(TripOptionChoice::class, 'group_id')->orderBy('sort_order')->orderBy('id');
    }
}
