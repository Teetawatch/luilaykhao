<?php

namespace App\Models;

use App\Models\Concerns\HasContentTranslations;
use App\Support\PickupZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * บริการรถรับส่งที่แอดมินตั้ง — ปลายทางคงที่หนึ่งจุด (สถานที่ท่องเที่ยว จุดนัด หรือสนามบิน)
 * อีกฝั่งคือโรงแรม/ที่พักที่ลูกค้าปักหมุดเอง ดู [TransferBookingService]
 *
 * สนามบินกับโรงแรมใช้โครงเดียวกัน: kind `airport` เพิ่มแค่เลขเที่ยวบิน เวลาเครื่องลง/ออก
 * และคำแนะนำจุดนัดตามกติกาของสนามบินนั้น (meeting_instructions)
 */
class TransferService extends Model
{
    use HasContentTranslations;

    public const KIND_PLACE = 'place';

    public const KIND_AIRPORT = 'airport';

    public const KINDS = [self::KIND_PLACE, self::KIND_AIRPORT];

    /** ไปปลายทาง (ที่พัก → ปลายทาง) */
    public const DIRECTION_TO = 'to';

    /** กลับจากปลายทาง (ปลายทาง → ที่พัก) — สนามบินคือขาเครื่องลง */
    public const DIRECTION_FROM = 'from';

    public const DIRECTIONS = [self::DIRECTION_TO, self::DIRECTION_FROM];

    /** ช่องที่ระบบแปลให้ลูกค้าต่างชาติ (ดู ContentTranslationService) */
    protected array $translatableContent = ['title', 'description', 'destination_name', 'meeting_instructions', 'vehicle_tiers'];

    protected $fillable = [
        'kind', 'title', 'description', 'area', 'destination_name', 'destination_lat', 'destination_lng',
        'airport_code', 'meeting_instructions', 'directions', 'pickup_zone', 'vehicle_tiers',
        'free_wait_minutes', 'min_hours_ahead', 'duration_minutes', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'directions' => 'array',
            'pickup_zone' => 'array',
            'vehicle_tiers' => 'array',
            'destination_lat' => 'float',
            'destination_lng' => 'float',
            'free_wait_minutes' => 'integer',
            'min_hours_ahead' => 'integer',
            'duration_minutes' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** แปลรูปที่ลูกค้าเห็น (แถวที่จัดระเบียบแล้ว) ให้ path ตรงกับที่ tr() ได้รับ */
    public function translationSource(string $field): mixed
    {
        return $field === 'vehicle_tiers' ? $this->vehicleTiers() : $this->getAttribute($field);
    }

    public function trips(): BelongsToMany
    {
        return $this->belongsToMany(Trip::class, 'transfer_service_trip');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(TransferBooking::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isAirport(): bool
    {
        return $this->kind === self::KIND_AIRPORT;
    }

    /** @return list<string> ทิศที่ขาย — ว่าง = ทั้งไปและกลับ */
    public function allowedDirections(): array
    {
        $directions = array_values(array_intersect(self::DIRECTIONS, (array) $this->directions));

        return $directions === [] ? self::DIRECTIONS : $directions;
    }

    /** @return list<array{key: string, label: string, max_passengers: int, max_luggage: ?int, price: float}> */
    public function vehicleTiers(): array
    {
        return self::normalizeVehicleTiers($this->vehicle_tiers);
    }

    /**
     * ตัดแถวที่ไม่ครบ เรียงจากรถเล็กไปใหญ่ — key ซ้ำเอาแถวแรก
     *
     * @return list<array{key: string, label: string, max_passengers: int, max_luggage: ?int, price: float}>
     */
    public static function normalizeVehicleTiers(mixed $raw, bool $withRange = false): array
    {
        $tiers = [];
        $seen = [];

        foreach ((array) $raw as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $label = trim((string) ($row['label'] ?? ''));
            $seats = (int) ($row['max_passengers'] ?? 0);
            $price = $row['price'] ?? null;
            if ($label === '' || $seats < 1 || ! is_numeric($price) || (float) $price < 0) {
                continue;
            }

            $key = trim((string) ($row['key'] ?? ''));
            $key = $key !== '' ? substr(preg_replace('/[^a-z0-9_-]/', '', strtolower($key)) ?: '', 0, 40) : '';
            if ($key === '') {
                $key = 'v'.($index + 1);
            }
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $luggage = $row['max_luggage'] ?? null;

            $tier = [
                'key' => $key,
                'label' => $label,
                'max_passengers' => min(60, $seats),
                'max_luggage' => is_numeric($luggage) && (int) $luggage >= 0 ? (int) $luggage : null,
                'price' => round((float) $price, 2),
            ];
            // ช่วงราคา (เหมารถตู้รายวัน): "2,000–2,500" — ราคาสูงสุดต้องมากกว่าราคาต่ำสุด ไม่งั้นเป็นราคาเดียว
            if ($withRange) {
                $max = $row['price_max'] ?? null;
                $tier['price_max'] = is_numeric($max) && (float) $max > (float) $price ? round((float) $max, 2) : null;
            }
            $tiers[] = $tier;
        }

        usort($tiers, fn (array $a, array $b) => [$a['max_passengers'], $a['price']] <=> [$b['max_passengers'], $b['price']]);

        return $tiers;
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

    /** หมุดฝั่งที่พักอยู่ในเขตที่รับ-ส่งได้ไหม — ไม่ได้วาดเขต = ได้ทุกที่ */
    public function serves(float $lat, float $lng): bool
    {
        $zone = PickupZone::normalize($this->pickup_zone);

        return $zone === null || PickupZone::contains($zone, $lat, $lng);
    }
}
