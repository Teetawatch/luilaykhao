<?php

namespace App\Models;

use App\Models\Concerns\HasContentTranslations;
use App\Support\PickupZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * แพ็กเกจเหมารถตู้พร้อมคนขับรายวัน — ดู [VanHireService]
 *
 * vehicle_tiers ใช้รูปเดียวกับรถรับส่ง ([TransferService::normalizeVehicleTiers]) แต่ price คือราคาต่อวัน
 * และมี price_max ได้ (ช่วงราคา "2,000–2,500" — ทีมงานยืนยันราคาสุดท้ายตอนรับคำขอ)
 * driver_overnight_fee = ค่าค้างคืนคนขับต่อคืน (ตั้งต้น 500, ว่าง = ไม่คิด)
 * service_zone = เขตที่รับลูกค้าได้ (ว่าง = รับทุกที่ ทีมงานดูเองตอนยืนยัน)
 */
class VanHirePackage extends Model
{
    use HasContentTranslations;

    /** ช่องที่ระบบแปลให้ลูกค้าต่างชาติ (ดู ContentTranslationService) */
    protected array $translatableContent = ['title', 'description', 'area', 'vehicle_tiers', 'includes', 'excludes'];

    protected $fillable = [
        'title', 'description', 'area', 'base_lat', 'base_lng', 'service_zone', 'hours_per_day', 'vehicle_tiers',
        'overtime_per_hour', 'driver_overnight_fee', 'includes', 'excludes', 'min_days', 'max_days', 'min_days_ahead', 'cover_image',
        'vehicle_photos', 'driver_ids', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'service_zone' => 'array',
            'vehicle_tiers' => 'array',
            'includes' => 'array',
            'excludes' => 'array',
            'vehicle_photos' => 'array',
            'driver_ids' => 'array',
            'base_lat' => 'float',
            'base_lng' => 'float',
            'hours_per_day' => 'integer',
            'overtime_per_hour' => 'decimal:2',
            'driver_overnight_fee' => 'decimal:2',
            'min_days' => 'integer',
            'max_days' => 'integer',
            'min_days_ahead' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** แปลรูปที่ลูกค้าเห็น (แถวที่จัดระเบียบแล้ว) ให้ path ตรงกับที่ tr() ได้รับ */
    public function translationSource(string $field): mixed
    {
        return match ($field) {
            'vehicle_tiers' => $this->vehicleTiers(),
            'includes' => $this->listOf('includes'),
            'excludes' => $this->listOf('excludes'),
            default => $this->getAttribute($field),
        };
    }

    public function hires(): HasMany
    {
        return $this->hasMany(VanHire::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** @return list<array{key: string, label: string, max_passengers: int, max_luggage: ?int, price: float}> price = ต่อวัน */
    public function vehicleTiers(): array
    {
        return TransferService::normalizeVehicleTiers($this->vehicle_tiers, withRange: true);
    }

    /** @return array{key: string, label: string, max_passengers: int, max_luggage: ?int, price: float}|null */
    public function tier(string $key): ?array
    {
        foreach ($this->vehicleTiers() as $tier) {
            if ($tier['key'] === $key) {
                return $tier;
            }
        }

        return null;
    }

    public function fromPrice(): ?float
    {
        $prices = array_column($this->vehicleTiers(), 'price');

        return $prices === [] ? null : (float) min($prices);
    }

    /** ราคาสูงสุดของขนาดรถที่ถูกที่สุด (ช่วงราคาบนการ์ด "฿2,000–2,500") — null = ราคาเดียว */
    public function fromPriceMax(): ?float
    {
        $from = $this->fromPrice();
        if ($from === null) {
            return null;
        }
        $maxes = array_filter(array_map(
            fn (array $t) => (float) $t['price'] === $from ? $t['price_max'] : null,
            $this->vehicleTiers(),
        ), fn ($v) => $v !== null);

        return $maxes === [] ? null : (float) max($maxes);
    }

    /** ค่าค้างคืนคนขับต่อคืน — null/0 = ไม่คิด */
    public function overnightFee(): ?float
    {
        $fee = $this->driver_overnight_fee;

        return $fee !== null && (float) $fee > 0 ? (float) $fee : null;
    }

    /** @return list<string> บรรทัดที่ไม่ว่าง */
    public function listOf(string $field): array
    {
        return array_values(array_filter(
            array_map(fn ($line) => trim((string) $line), (array) $this->getAttribute($field)),
            fn (string $line) => $line !== '',
        ));
    }

    /** จำนวนรูปรถสูงสุดต่อแพ็กเกจ */
    public const MAX_VEHICLE_PHOTOS = 12;

    /** จำนวนคนขับที่โชว์ได้ต่อแพ็กเกจ */
    public const MAX_DRIVERS = 12;

    /** @return list<string> รูปรถ (URL) เรียงตามที่แอดมินจัด */
    public function vehiclePhotos(): array
    {
        $urls = array_map(fn ($url) => trim((string) $url), (array) $this->vehicle_photos);

        return array_slice(array_values(array_unique(array_filter($urls, fn (string $url) => $url !== ''))), 0, self::MAX_VEHICLE_PHOTOS);
    }

    /** @return list<int> */
    public function driverIds(): array
    {
        return array_slice(array_values(array_unique(array_filter(
            array_map('intval', (array) $this->driver_ids),
            fn (int $id) => $id > 0,
        ))), 0, self::MAX_DRIVERS);
    }

    /**
     * คนขับที่โชว์ให้ลูกค้าเห็นก่อนจอง — เฉพาะคนที่ยังทำงานอยู่และมีรูป
     * ลูกค้าเห็นแค่ชื่อต้นกับรูป ไม่เห็นเบอร์/นามสกุล (เบอร์ขึ้นหลังจัดรถแล้วเท่านั้น)
     *
     * @return list<array{name: string, photo: string}>
     */
    public function showcaseDrivers(): array
    {
        $ids = $this->driverIds();
        if ($ids === []) {
            return [];
        }

        $drivers = Driver::whereIn('id', $ids)->where('is_active', true)->whereNotNull('photo')->where('photo', '!=', '')
            ->get(['id', 'name', 'photo'])->keyBy('id');

        $out = [];
        foreach ($ids as $id) {
            if ($driver = $drivers->get($id)) {
                $out[] = ['name' => Driver::firstName($driver->name), 'photo' => (string) $driver->photo];
            }
        }

        return $out;
    }

    /** จุดรับอยู่ในเขตที่รับได้ไหม — ไม่ได้วาดเขต = ได้ทุกที่ */
    public function serves(float $lat, float $lng): bool
    {
        $zone = PickupZone::normalize($this->service_zone);

        return $zone === null || PickupZone::contains($zone, $lat, $lng);
    }
}
