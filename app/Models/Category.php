<?php

namespace App\Models;

use App\Models\Concerns\HasContentTranslations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasContentTranslations, HasFactory;

    /** ช่องที่ระบบแปลให้ลูกค้าต่างชาติ (ดู ContentTranslationService) */
    protected array $translatableContent = ['name', 'display_title', 'subtitle', 'cta_text'];

    protected $fillable = [
        'name',
        'display_title',
        'subtitle',
        'cta_text',
        'slug',
        'icon',
        'image_url',
        'color',
        'bg_color',
        'is_popular',
        'order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_popular' => 'boolean',
        'order' => 'integer',
    ];

    /**
     * หมวด "บริการรถตู้" เคยเป็นหมวดของทริปแบบรถตู้ — ตอนนี้บริการรถตู้เป็นสินค้า
     * แยก (เหมารถตู้รายวัน + รถรับส่ง) ไม่มีทริปอยู่ในหมวดนี้แล้ว กดหมวดนี้จึงต้อง
     * พาไปหน้าบริการรถตู้ ไม่ใช่กรองรายการทริป (เคยได้ "0 ทริปที่พบ")
     */
    public const VAN_SERVICE_SLUGS = ['van-service', 'van_service', 'van', 'van-hire', 'van-services'];

    /** `opens` บอกแอป/เว็บว่าหมวดนี้เปิดหน้าอื่น — null = หน้าทริปที่กรองหมวดนี้ */
    protected $appends = ['opens'];

    public function getOpensAttribute(): ?string
    {
        return in_array(strtolower((string) $this->slug), self::VAN_SERVICE_SLUGS, true)
            ? 'van_services'
            : null;
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class, 'type', 'slug');
    }
}
