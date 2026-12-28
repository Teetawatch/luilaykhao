<?php

namespace App\Models;

use App\Models\Concerns\HasContentTranslations;
use App\Support\ThaiProvinces;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * อุทยานแห่งชาติ/วนอุทยานหนึ่งแห่งในสมุดตรา — ชื่อเก็บโดยไม่มีคำนำหน้า
 * ("เขาใหญ่") แอปเติม "อุทยานแห่งชาติ"/"วนอุทยาน" ตามภาษาเอง
 */
class NationalPark extends Model
{
    use HasContentTranslations;

    /** key => ชื่อประเภทสำหรับหน้าแอดมิน */
    public const KINDS = [
        'national' => 'อุทยานแห่งชาติ',
        'preparing' => 'อุทยานแห่งชาติ (เตรียมการ)',
        'forest' => 'วนอุทยาน',
    ];

    /** ประเภทที่นับในยอดหลัก — วนอุทยานนับแยก */
    public const MAIN_KINDS = ['national', 'preparing'];

    protected array $translatableContent = ['name'];

    protected $fillable = ['code', 'name', 'kind', 'provinces', 'aliases', 'is_active'];

    protected function casts(): array
    {
        return [
            'provinces' => 'array',
            'aliases' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // ภาคตามจังหวัดแรกเสมอ — อุทยานหนึ่งอยู่ได้หลายจังหวัดแต่อยู่ในสมุดหน้าเดียว
        static::saving(function (NationalPark $park) {
            $first = $park->provinces[0] ?? null;
            $park->region = ThaiProvinces::ALL[$first][3] ?? $park->region ?? 'central';
        });
    }

    public function stamps(): HasMany
    {
        return $this->hasMany(ParkStamp::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isForest(): bool
    {
        return $this->kind === 'forest';
    }
}
