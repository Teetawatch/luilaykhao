<?php

namespace App\Models;

use App\Models\Concerns\HasContentTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** ข้อให้เลือกในกลุ่มตัวเลือกของทริป — ราคาบวกเพิ่มต่อคนจากค่าทริป */
class TripOptionChoice extends Model
{
    use HasContentTranslations, SoftDeletes;

    /** ช่องที่ระบบแปลให้ลูกค้าต่างชาติ (ดู ContentTranslationService) */
    protected array $translatableContent = ['name', 'note'];

    protected $fillable = ['group_id', 'name', 'note', 'price', 'capacity', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'capacity' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(TripOptionGroup::class, 'group_id');
    }
}
