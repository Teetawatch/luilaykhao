<?php

namespace App\Models;

use App\Models\Concerns\HasContentTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * คอลเลกชันทริปพิเศษ — ชุดทริปตามเทศกาล/ธีมที่แอดมินจัดเอง (เคาท์ดาวน์ สงกรานต์ …)
 *
 * ต่างจากหมวดหมู่ (Category): ทริปหนึ่งอยู่ได้หลายชุดโดยหมวดเดิมไม่เปลี่ยน และชุดขึ้น/
 * หายจากแอปเองตามช่วงวันที่ตั้งไว้ (วันไทย รวมวันสุดท้ายทั้งวัน)
 */
class TripCollection extends Model
{
    use HasContentTranslations;

    /** ช่องที่ระบบแปลให้ลูกค้าต่างชาติ (ดู ContentTranslationService) */
    protected array $translatableContent = ['name', 'badge_label', 'subtitle'];

    protected $fillable = [
        'name', 'badge_label', 'subtitle', 'slug', 'image_url',
        'starts_on', 'ends_on', 'sort_order', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function trips(): BelongsToMany
    {
        return $this->belongsToMany(Trip::class, 'trip_collection_trip');
    }

    private static function today(): string
    {
        return now('Asia/Bangkok')->toDateString();
    }

    /** Scope: ชุดที่ลูกค้าเห็นวันนี้ */
    public function scopeLive(Builder $query): Builder
    {
        $today = self::today();

        return $query->where('trip_collections.is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today));
    }

    /** สถานะสำหรับแอดมิน: off | scheduled | live | ended */
    public function state(): string
    {
        $today = self::today();

        return match (true) {
            ! $this->is_active => 'off',
            $this->ends_on !== null && $this->ends_on->toDateString() < $today => 'ended',
            $this->starts_on !== null && $this->starts_on->toDateString() > $today => 'scheduled',
            default => 'live',
        };
    }

    /** ป้ายบนการ์ดทริป — ไม่ได้ตั้งป้ายสั้นไว้ก็ใช้ชื่อชุด (ในภาษาของ request) */
    public function badgeText(): string
    {
        return (string) (filled($this->badge_label) ? $this->tr('badge_label') : $this->tr('name'));
    }
}
