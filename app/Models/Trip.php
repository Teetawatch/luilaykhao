<?php

namespace App\Models;

use App\Models\Concerns\HasContentTranslations;
use App\Support\Countries;
use App\Support\MedalDesign;
use App\Support\PickupZone;
use App\Support\ThaiProvinces;
use App\Support\TripDocumentRequirements;
use App\Support\TripLodgingPlan;
use App\Support\TripMealPlan;
use App\Support\TripRentalItems;
use App\Support\TripWaterPlan;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Trip extends Model
{
    use HasContentTranslations, HasFactory;

    /** ช่องที่ระบบแปลให้ลูกค้าต่างชาติ (ดู ContentTranslationService) */
    protected array $translatableContent = ['title', 'location', 'description', 'departure_point', 'checkin_bring', 'highlights', 'inclusions', 'exclusions', 'must_know', 'itinerary', 'preparations', 'faqs', 'rental_items', 'document_requirements', 'meal_plan', 'water_plan', 'lodging_plan', 'package_label'];

    /**
     * Match the DB column default in-memory too, so freshly-created models
     * report 'active' before a refresh. Observers (e.g. the new-trip broadcast)
     * read `status` straight off the just-created instance, which would
     * otherwise be null when the caller omits it.
     */
    protected $attributes = [
        'status' => 'active',
        'views_count' => 0,
        'destination_type' => 'domestic',
        'pickup_mode' => 'points',
        'private_enabled' => false,
        'pickup_wait_enabled' => true,
        'private_daily_limit' => 1,
        'private_min_days_ahead' => 1,
    ];

    protected $fillable = [
        'title', 'slug', 'type', 'location', 'region', 'province', 'description',
        'destination_type', 'country_code', 'timezone', 'travel_document_mode', 'border_pass_fee',
        'difficulty', 'duration_days', 'duration_hours_min', 'duration_hours_max', 'guide_languages',
        'package_group', 'package_label', 'package_sort',
        'distance_km', 'elevation_gain_m', 'max_participants',
        'medal_name', 'medal_icon', 'medal_color', 'medal_image',
        'price_per_person', 'departure_point', 'latitude', 'longitude',
        'pickup_mode', 'pickup_zone', 'pickup_outside_fee',
        'private_enabled', 'private_price_tiers', 'private_max_people', 'private_departure_times',
        'private_daily_limit', 'private_min_days_ahead',
        'status', 'cover_image', 'cover_video', 'thumbnail_image', 'gallery', 'videos', 'inclusions', 'exclusions', 'is_featured',
        'highlights', 'is_women_only', 'must_know', 'itinerary', 'preparations', 'faqs', 'rental_items',
        'document_requirements', 'checkin_bring', 'meal_plan', 'water_plan',
        'lodging_plan', 'pickup_wait_enabled',
        'route_track', 'permit_form_id',
        // ทริปต่างประเทศต้องเตรียมอะไรบ้าง (วีซ่า ประกัน บัตรขาเข้า) — TravelReadinessService
        'travel_prep',
    ];

    protected static function booted(): void
    {
        // จังหวัด (ตัวกรอง "เลือกตามจังหวัด") — แอดมินไม่ได้เลือกก็เดาจากช่องสถานที่ให้
        // ทริปต่างประเทศไม่มีจังหวัด. ไม่เติม region ให้ — ภาคที่ว่างมีความหมายอยู่แล้ว
        // (กระดานงานสตาฟแจ้งสตาฟทุกภาคเมื่อทริปไม่มีภาค)
        static::saving(function (Trip $trip) {
            if ($trip->destination_type === 'international') {
                $trip->province = null;

                return;
            }
            if (! ThaiProvinces::exists($trip->province)) {
                $trip->province = ThaiProvinces::detect($trip->location);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'price_per_person' => 'decimal:2',
            'travel_prep' => 'array',
            'border_pass_fee' => 'decimal:2',
            'duration_days' => 'integer',
            'duration_hours_min' => 'integer',
            'duration_hours_max' => 'integer',
            'guide_languages' => 'array',
            'hero_images' => 'array',
            'pickup_zone' => 'array',
            'pickup_outside_fee' => 'decimal:2',
            'private_enabled' => 'boolean',
            'private_price_tiers' => 'array',
            'private_max_people' => 'integer',
            'private_departure_times' => 'array',
            'private_daily_limit' => 'integer',
            'private_min_days_ahead' => 'integer',
            'distance_km' => 'decimal:2',
            'elevation_gain_m' => 'integer',
            'route_track' => 'array',
            'max_participants' => 'integer',
            'latitude' => 'float',
            'longitude' => 'float',
            'is_featured' => 'boolean',
            'views_count' => 'integer',
            'gallery' => 'array',
            'videos' => 'array',
            'inclusions' => 'array',
            'exclusions' => 'array',
            'highlights' => 'array',
            'is_women_only' => 'boolean',
            'must_know' => 'array',
            'itinerary' => 'array',
            'preparations' => 'array',
            'faqs' => 'array',
            'rental_items' => 'array',
            'document_requirements' => 'array',
            'meal_plan' => 'array',
            'water_plan' => 'array',
            'lodging_plan' => 'array',
            'pickup_wait_enabled' => 'boolean',
        ];
    }

    /**
     * ค่าที่ส่งไปแปล = รูปเดียวกับที่ API ส่งให้ลูกค้า — อุปกรณ์เช่าและเอกสารผ่าน
     * การจัดระเบียบ (ตัดแถวเสีย เติมคำอธิบายมาตรฐาน) มื้ออาหารตัดตามจำนวนวัน
     */
    public function translationSource(string $field): mixed
    {
        return match ($field) {
            'rental_items' => $this->rentalItems(),
            'document_requirements' => $this->documentRequirements(),
            'meal_plan' => TripMealPlan::normalize($this->meal_plan, $this->duration_days),
            'water_plan' => TripWaterPlan::normalize($this->water_plan),
            'lodging_plan' => TripLodgingPlan::normalize($this->lodging_plan),
            default => $this->getAttribute($field),
        };
    }

    /**
     * เอกสารที่ทริปนี้ขอให้ลูกค้าแนบ — จัดระเบียบแล้ว พร้อมวิธีแนบ ส่งให้ทุกหน้าจอ
     *
     * @return array<int, array<string, mixed>>
     */
    public function documentRequirements(): array
    {
        return TripDocumentRequirements::forCustomers($this->document_requirements);
    }

    /**
     * มื้ออาหารที่ลูกค้าเห็น — null เมื่อแอดมินยังไม่ได้ระบุ ใส่วันออกเดินทางของ
     * รอบมาด้วยเมื่อรู้แล้ว แต่ละวันจะได้วันที่จริงติดไป
     *
     * @return array<string, mixed>|null
     */
    public function meals(?CarbonInterface $startDate = null): ?array
    {
        return TripMealPlan::present($this->meal_plan, $this->duration_days, $startDate);
    }

    /** มื้ออาหารเป็นข้อความหลายบรรทัด (แชท/อีเมล/ผู้ช่วย) — null เมื่อยังไม่ได้ระบุ */
    public function mealsText(?CarbonInterface $startDate = null): ?string
    {
        return TripMealPlan::text($this->meal_plan, $this->duration_days, $startDate);
    }

    /**
     * น้ำดื่มค่าเริ่มต้นของทุกรอบ — รอบแก้ทับได้ ถามรอบผ่าน TripSchedule::water()
     * เสมอเมื่อรู้รอบแล้ว null = ยังไม่ได้ระบุ
     *
     * @return array<string, mixed>|null
     */
    public function water(): ?array
    {
        $plan = TripWaterPlan::normalize($this->water_plan);

        return $plan === null ? null : TripWaterPlan::present($this->tr('water_plan', $plan));
    }

    public function waterText(): ?string
    {
        $plan = TripWaterPlan::normalize($this->water_plan);

        return $plan === null ? null : TripWaterPlan::text($this->tr('water_plan', $plan));
    }

    /**
     * ที่พักรายคืนค่าเริ่มต้นของทุกรอบ — รู้รอบแล้วให้ถาม TripSchedule::lodging()
     * null = แอดมินยังไม่ได้ระบุ
     *
     * @return array<string, mixed>|null
     */
    public function lodging(?CarbonInterface $startDate = null): ?array
    {
        $plan = TripLodgingPlan::normalize($this->lodging_plan);

        return $plan === null ? null : TripLodgingPlan::present($this->tr('lodging_plan', $plan), $startDate);
    }

    public function lodgingText(?CarbonInterface $startDate = null): ?string
    {
        $plan = TripLodgingPlan::normalize($this->lodging_plan);

        return $plan === null ? null : TripLodgingPlan::text($this->tr('lodging_plan', $plan), $startDate);
    }

    /**
     * อุปกรณ์ให้เช่าของทริปนี้ — จัดระเบียบแล้ว มี key ถาวรทุกแถว
     *
     * ทุกฝั่งต้องอ่านผ่านตัวนี้ ไม่ใช่ `$trip->rental_items` ดิบ ๆ ไม่อย่างนั้น
     * ลำดับแถว (ที่ฝั่งจองส่งมาเป็น index) จะไม่ตรงกันเมื่อมีแถวเสียปนอยู่
     *
     * @return array<int, array<string, mixed>>
     */
    public function rentalItems(): array
    {
        return TripRentalItems::normalize($this->rental_items);
    }

    /**
     * "สิ่งที่ต้องพกวันเดินทาง" ที่แอดมินพิมพ์ไว้ — null เมื่อไม่ต้องพกอะไรเป็นพิเศษ
     *
     * เว้นว่างแล้วต้องหมายถึง "ไม่ต้องใช้" จริง ๆ ไม่ใช่ "ยังไม่ได้ตั้งค่า" มิฉะนั้น
     * ทริปที่ไม่ขอเอกสารจะไม่มีทางปิดประโยคนั้นในห้องแชทได้เลย
     */
    public function checkinBringNote(): ?string
    {
        $note = trim((string) $this->checkin_bring);

        return $note !== '' ? $note : null;
    }

    /** แบบฟอร์มขออนุญาตของอุทยานที่ต้องกรอกต่อผู้เดินทาง (ถ้าทริปนี้ต้องยื่น) */
    public function permitForm(): BelongsTo
    {
        return $this->belongsTo(PermitForm::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(TripSchedule::class);
    }

    /** ของที่ต้องซื้อทุกรอบ — แต่ละรอบก๊อปไปเป็นใบซื้อของของตัวเอง */
    public function shoppingItems(): HasMany
    {
        return $this->hasMany(TripShoppingItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function medals(): HasMany
    {
        return $this->hasMany(TripMedal::class);
    }

    /** เก็บสีเหรียญในรูปเดียวเสมอ ("#15803D") ไม่ว่าฟอร์มจะส่งตัวเล็ก/ไม่มี # มา */
    public function setMedalColorAttribute(?string $value): void
    {
        $this->attributes['medal_color'] = MedalDesign::normalizeColor($value);
    }

    /**
     * ทริปนี้ออกนอกประเทศไหม — ตัวตัดสินใจเดียวที่ทุกที่ควรถาม
     *
     * ผูกกับ `destination_type` ไม่ใช่ `country_code` เพราะรอบที่แอดมินยังไม่ได้
     * เลือกประเทศก็ยังต้องบังคับเก็บพาสปอร์ตอยู่ดี ปลอดภัยกว่าเดาจากรหัสว่าง
     */
    public function isInternational(): bool
    {
        return $this->destination_type === 'international';
    }

    /**
     * ทริปต่างประเทศนี้ไปยังไง — สรุปจากรอบที่เปิดขายอยู่ ไม่มีช่องให้กรอก
     * เพราะพาหนะเป็นเรื่องของรอบ และประเทศเดียวกันมีทั้งนั่งรถและบิน (ลาว)
     *
     * ต้องโหลด `schedules` มาก่อน (ไม่ lazy-load เพราะถูกเรียกในรายการ)
     *
     * @return list<string> คีย์ของ TripSchedule::TRAVEL_MODES ตามลำดับ — ว่าง = ทริปในประเทศ
     *                      หรือยังไม่มีรอบเปิด (ไม่ต้องขึ้นป้าย ห้ามเดา)
     */
    public function travelModes(): array
    {
        if (! $this->isInternational() || ! $this->relationLoaded('schedules')) {
            return [];
        }

        $modes = $this->schedules
            ->filter(fn (TripSchedule $s) => $s->status === 'open' && ! $s->isPrivate() && ! $s->hasDeparted())
            ->map(fn (TripSchedule $s) => $s->travelMode())
            ->all();

        return array_values(array_intersect(array_keys(TripSchedule::TRAVEL_MODES), $modes));
    }

    /** จุดรับแบบเดิม — ลูกค้าเลือกจากจุดรับที่ตั้งไว้ในแต่ละรอบ */
    public const PICKUP_POINTS = 'points';

    /** รับที่โรงแรม — ลูกค้าค้น/ปักหมุดโรงแรมเอง ทุกการจองต้องมีหมุด */
    public const PICKUP_HOTEL = 'hotel';

    public const PICKUP_MODES = [self::PICKUP_POINTS, self::PICKUP_HOTEL];

    public function isHotelPickup(): bool
    {
        return $this->pickup_mode === self::PICKUP_HOTEL;
    }

    /** เก็บโซนเป็นรูปที่จัดแล้วเสมอ — วาดไม่ถึง 3 จุด = ไม่มีโซน (รับฟรีทุกที่) */
    public function setPickupZoneAttribute(mixed $value): void
    {
        $zone = PickupZone::normalize($value);
        $this->attributes['pickup_zone'] = $zone === null ? null : json_encode($zone);
    }

    /**
     * หมุดนี้รับได้ไหม และต้องจ่ายค่ารับนอกโซนเท่าไหร่ (ต่อการจอง)
     * — ไม่มีโซน = ในโซนเสมอ; นอกโซนแต่ไม่ได้ตั้งค่ารับนอกโซน = รับไม่ได้
     *
     * @return array{inside: bool, allowed: bool, fee: float}
     */
    public function pickupZoneCheck(float $lat, float $lng): array
    {
        $zone = PickupZone::normalize($this->pickup_zone);
        $inside = $zone === null || PickupZone::contains($zone, $lat, $lng);

        if ($inside) {
            return ['inside' => true, 'allowed' => true, 'fee' => 0.0];
        }

        $fee = $this->pickup_outside_fee;

        return [
            'inside' => false,
            'allowed' => $fee !== null,
            'fee' => $fee !== null ? round((float) $fee, 2) : 0.0,
        ];
    }

    /**
     * ราคาทัวร์ส่วนตัวต่อคนตามขนาดกลุ่ม เรียงจากกลุ่มเล็กไปใหญ่
     * [{min_people: 2, price: 1500}, {min_people: 4, price: 1100}] = 2–3 คน ฿1,500/คน, 4 คนขึ้นไป ฿1,100/คน
     *
     * @return list<array{min_people: int, price: float}>
     */
    public function privatePriceTiers(): array
    {
        return self::normalizePrivatePriceTiers($this->private_price_tiers);
    }

    /** @return list<array{min_people: int, price: float}> ตัดแถวว่าง เรียงตามจำนวนคน คนเท่ากันเอาแถวหลัง */
    public static function normalizePrivatePriceTiers(mixed $raw): array
    {
        $raw = is_string($raw) ? json_decode($raw, true) : $raw;
        $tiers = [];
        foreach (is_array($raw) ? $raw : [] as $tier) {
            if (! is_array($tier)) {
                continue;
            }
            $min = (int) ($tier['min_people'] ?? 0);
            $price = is_numeric($tier['price'] ?? null) ? round((float) $tier['price'], 2) : null;
            if ($min < 1 || $price === null || $price <= 0) {
                continue;
            }
            $tiers[$min] = ['min_people' => $min, 'price' => $price];
        }
        ksort($tiers);

        return array_values($tiers);
    }

    public function setPrivatePriceTiersAttribute(mixed $value): void
    {
        $tiers = self::normalizePrivatePriceTiers($value);
        $this->attributes['private_price_tiers'] = $tiers === [] ? null : json_encode($tiers);
    }

    /** เวลาออกของทัวร์ส่วนตัว "HH:MM" เรียงเช้าไปบ่าย ไม่ซ้ำ */
    public function privateDepartureTimes(): array
    {
        return self::normalizePrivateDepartureTimes($this->private_departure_times);
    }

    /** @return list<string> */
    public static function normalizePrivateDepartureTimes(mixed $raw): array
    {
        $raw = is_string($raw) ? json_decode($raw, true) : $raw;
        $times = [];
        foreach (is_array($raw) ? $raw : [] as $time) {
            $time = trim((string) $time);
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
                $times[$time] = $time;
            }
        }
        ksort($times);

        return array_values($times);
    }

    public function setPrivateDepartureTimesAttribute(mixed $value): void
    {
        $times = self::normalizePrivateDepartureTimes($value);
        $this->attributes['private_departure_times'] = $times === [] ? null : json_encode($times);
    }

    /**
     * id ของทริปที่เปิดขายและขายแบบส่วนตัวได้จริง (แท็บ "ทัวร์ส่วนตัว")
     * กรองด้วย offersPrivateTour() ใน PHP เพราะเงื่อนไขอยู่ใน JSON — ทริปที่เปิดสวิตช์มีไม่กี่ทริป
     *
     * @return list<int>
     */
    public static function privateTourIds(): array
    {
        return static::query()->where('status', 'active')->where('private_enabled', true)->get()
            ->filter(fn (Trip $trip) => $trip->offersPrivateTour())
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** ขายแบบส่วนตัวได้จริงไหม — เปิดสวิตช์ มีราคา มีเวลาออก และกำหนดจำนวนคนสูงสุด */
    public function offersPrivateTour(): bool
    {
        return (bool) $this->private_enabled
            && $this->privatePriceTiers() !== []
            && $this->privateDepartureTimes() !== []
            && (int) $this->private_max_people >= $this->privateMinPeople();
    }

    /** กลุ่มเล็กสุดที่จองแบบส่วนตัวได้ = ขั้นราคาแรก */
    public function privateMinPeople(): int
    {
        return $this->privatePriceTiers()[0]['min_people'] ?? 1;
    }

    /** ราคาต่อคนของกลุ่มขนาดนี้ — null = จำนวนคนอยู่นอกช่วงที่ขาย */
    public function privatePricePerPerson(int $people): ?float
    {
        if ($people < $this->privateMinPeople() || $people > (int) $this->private_max_people) {
            return null;
        }

        $price = null;
        foreach ($this->privatePriceTiers() as $tier) {
            if ($people >= $tier['min_people']) {
                $price = $tier['price'];
            }
        }

        return $price;
    }

    /** ภาษาที่ไกด์พูดได้ — แอดมินติ๊กได้หลายภาษา ลูกค้าเห็นเป็นชิปบนหน้าทริป */
    public const GUIDE_LANGUAGES = ['th', 'en', 'zh', 'ja', 'ko'];

    /**
     * ทัวร์ครึ่งวัน/เดย์ทริปที่ตั้งระยะเวลาเป็นชั่วโมง — "6–8 ชม." ในภาษาของคำขอ
     * null = ทริปปกติ (หน้าจอพูดเป็น "N วัน" ตามเดิม)
     */
    public function durationHoursLabel(): ?string
    {
        $min = (int) $this->duration_hours_min;
        $max = (int) $this->duration_hours_max;

        if ($min <= 0 && $max <= 0) {
            return null;
        }

        if ($min <= 0 || $max <= 0 || $min === $max) {
            return __(':hours ชม.', ['hours' => max($min, $max)]);
        }

        return __(':min–:max ชม.', ['min' => min($min, $max), 'max' => max($min, $max)]);
    }

    /** @return array<int, string> รหัสภาษาที่ถูกต้อง เรียงตาม GUIDE_LANGUAGES */
    public function guideLanguages(): array
    {
        $chosen = array_map('strval', (array) ($this->guide_languages ?? []));

        return array_values(array_filter(self::GUIDE_LANGUAGES, fn ($code) => in_array($code, $chosen, true)));
    }

    /**
     * ทัวร์ครึ่งวัน/เดย์ทริป — หน้าเว็บ/แอปเปิดหน้าตัวเลือกแบบ Klook (วันที่ ภาษาไกด์
     * รอบเวลา แพ็กเกจ) แทนปฏิทินรอบปกติ
     */
    public function isHalfDay(): bool
    {
        return (int) $this->duration_hours_min > 0 || (int) $this->duration_hours_max > 0;
    }

    /**
     * แพ็กเกจอื่นในกลุ่มเดียวกัน (รวมทริปนี้) ที่ยังเปิดขาย เรียงตาม package_sort
     * — ว่างเมื่อไม่ได้อยู่ในกลุ่มหรือกลุ่มมีทริปเดียว
     *
     * @return Collection<int, Trip>
     */
    public function packageSiblings(): Collection
    {
        $group = trim((string) $this->package_group);
        if ($group === '') {
            return collect();
        }

        $trips = self::query()
            ->where('package_group', $group)
            ->where(fn ($q) => $q->where('status', 'active')->orWhere('id', $this->id))
            ->orderBy('package_sort')
            ->orderBy('price_per_person')
            ->orderBy('id')
            ->get();

        return $trips->count() > 1 ? $trips : collect();
    }

    /** ต้องกรอกพาสปอร์ตตอนจอง — ค่าเดิมของทุกทริปต่างประเทศ */
    public const DOCS_PASSPORT = 'passport';

    /** ให้ผู้เดินทางเลือก: มีพาสปอร์ต หรือให้ทีมงานทำ Border Pass (ลาว/กัมพูชาทางบก) */
    public const DOCS_PASSPORT_OR_BORDER_PASS = 'passport_or_border_pass';

    /** ไม่ต้องกรอกล่วงหน้า — ทีมงานดูเอกสารฉบับจริงหน้างาน */
    public const DOCS_ON_SITE = 'on_site';

    public const TRAVEL_DOCUMENT_MODES = [
        self::DOCS_PASSPORT,
        self::DOCS_PASSPORT_OR_BORDER_PASS,
        self::DOCS_ON_SITE,
    ];

    /** คำตอบรายคนของ [DOCS_PASSPORT_OR_BORDER_PASS] */
    public const DOC_PASSPORT = 'passport';

    public const DOC_BORDER_PASS = 'border_pass';

    /**
     * ทริปนี้เก็บเอกสารเดินทางแบบไหน — null สำหรับทริปในประเทศ
     *
     * ทริปต่างประเทศที่ยังไม่เคยตั้งค่า (null ในคอลัมน์) = กรอกพาสปอร์ต เหมือน
     * ก่อนมีตัวเลือกนี้ ทริปเก่าจึงทำงานเหมือนเดิมทุกอย่าง
     */
    public function travelDocumentMode(): ?string
    {
        if (! $this->isInternational()) {
            return null;
        }

        return in_array($this->travel_document_mode, self::TRAVEL_DOCUMENT_MODES, true)
            ? $this->travel_document_mode
            : self::DOCS_PASSPORT;
    }

    /** มีช่องพาสปอร์ตให้กรอกในฟอร์มไหม (บังคับกับทุกคน หรือกับคนที่เลือกพาสปอร์ต) */
    public function collectsPassport(): bool
    {
        return in_array($this->travelDocumentMode(), [self::DOCS_PASSPORT, self::DOCS_PASSPORT_OR_BORDER_PASS], true);
    }

    public function offersBorderPass(): bool
    {
        return $this->travelDocumentMode() === self::DOCS_PASSPORT_OR_BORDER_PASS;
    }

    /**
     * ค่าทำ Border Pass ต่อคน — 0 เมื่อทริปไม่ได้ให้เลือก Border Pass หรือไม่เก็บ
     * (ดู BorderPassFeeService ที่คิดเงินจริง)
     */
    public function borderPassFee(): float
    {
        return $this->offersBorderPass() ? round(max(0.0, (float) $this->border_pass_fee), 2) : 0.0;
    }

    /**
     * เอกสารที่ผู้เดินทางคนนี้ใช้จริง หลังกรองคำตอบที่ทริปไม่ได้เปิดให้เลือก
     *
     * Border Pass ออกให้คนสัญชาติไทยเท่านั้น ชาวต่างชาติจึงตกเป็นพาสปอร์ตเสมอ
     * คืน null เมื่อทริปไม่ได้ให้เลือก (ไม่มีอะไรต้องจำ)
     */
    public function resolveTravelDocument(?string $choice, ?string $nationality): ?string
    {
        if (! $this->offersBorderPass()) {
            return null;
        }

        return $choice === self::DOC_BORDER_PASS && ($nationality ?: Countries::HOME) === Countries::HOME
            ? self::DOC_BORDER_PASS
            : self::DOC_PASSPORT;
    }

    /** คนนี้ต้องมีข้อมูลพาสปอร์ตในระบบไหม — ตัวตัดสินเดียวของทุกช่องทางที่กรอก */
    public function needsPassportFor(?string $choice, ?string $nationality): bool
    {
        if (! $this->collectsPassport()) {
            return false;
        }

        return $this->resolveTravelDocument($choice, $nationality) !== self::DOC_BORDER_PASS;
    }

    /**
     * กฎ "ต้องมี" ของช่องพาสปอร์ตในฟอร์มที่กรอกทีละคน (ลิงก์กรอกเอง, ลิงก์รับ
     * ข้อมูล, ส่งต่อที่นั่ง) — ทริปที่ให้เลือกบังคับเฉพาะคนที่ไม่ได้เลือก Border Pass
     */
    public function passportRule(string $choiceField = 'travel_document'): string
    {
        return match (true) {
            ! $this->collectsPassport() => 'nullable',
            $this->offersBorderPass() => "required_unless:{$choiceField},".self::DOC_BORDER_PASS,
            default => 'required',
        };
    }

    /**
     * ปรับข้อมูลเอกสารของผู้เดินทางหนึ่งคนให้ตรงกับโหมดของทริป ก่อนบันทึก
     *
     * ทุกช่องทางที่สร้าง/แก้ผู้เดินทางเรียกตัวนี้ (จอง, ลิงก์กรอกเอง, ส่งต่อที่นั่ง,
     * ลิงก์รับข้อมูล) — คำตอบ Border Pass เก็บเฉพาะทริปที่ให้เลือก และคนที่ไม่ต้อง
     * ใช้พาสปอร์ตก็ไม่เก็บเลขพาสปอร์ตไว้ (ทีมงานจะไม่สับสนว่าใช้เอกสารไหน และไม่
     * ถือข้อมูลที่ไม่ได้ใช้)
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function applyTravelDocument(array $data): array
    {
        $data['travel_document'] = $this->resolveTravelDocument(
            $data['travel_document'] ?? null,
            $data['nationality'] ?? null,
        );

        if ($this->isInternational() && ! $this->needsPassportFor($data['travel_document'], $data['nationality'] ?? null)) {
            $data['name_en'] = null;
            $data['passport_no'] = null;
            $data['passport_expires_at'] = null;
        }

        return $data;
    }

    /** "🇳🇵 เนปาล" สำหรับติดป้ายบนการ์ดทริป; null เมื่อเป็นทริปในประเทศ */
    public function countryLabel(): ?string
    {
        return $this->isInternational() ? Countries::label($this->country_code) : null;
    }

    /**
     * เขตเวลาปลายทาง ใช้กำกับกำหนดการรายวันว่าเป็นเวลาท้องถิ่น
     *
     * ค่าที่แอดมินกรอกเองมาก่อน แล้วค่อยถอยไปใช้เขตเวลามาตรฐานของประเทศ
     * ประเทศกว้าง ๆ อย่างสหรัฐฯ จึงแก้ให้ตรงรัฐได้โดยไม่ต้องแตะทะเบียนประเทศ
     */
    public function destinationTimezone(): ?string
    {
        if (! $this->isInternational()) {
            return null;
        }

        return $this->timezone ?: Countries::timezone($this->country_code);
    }

    /**
     * ปลายทางเวลาต่างจากไทยกี่นาที (บวก = ปลายทางเร็วกว่าไทย)
     *
     * คิดจาก "ตอนนี้" เพราะประเทศที่มี DST (ยุโรป/สหรัฐฯ) ต่างจากไทยไม่เท่ากัน
     * ทั้งปี — ค่าที่ hardcode ไว้จะผิดครึ่งปี
     *
     * มีไว้ให้ฝั่งแอปโดยเฉพาะ: แอปไม่ได้ลงฐานข้อมูลเขตเวลา IANA จึงแปลงจากชื่อ
     * เขตเวลาเองไม่ได้ ส่งเป็นนาทีให้บวกลบตรง ๆ
     */
    public function destinationOffsetMinutes(): ?int
    {
        $timezone = $this->destinationTimezone();
        if (! $timezone) {
            return null;
        }

        try {
            $now = now();
            $home = $now->copy()->setTimezone(Countries::timezone(Countries::HOME));
            $there = $now->copy()->setTimezone($timezone);

            return (int) round(($there->getOffset() - $home->getOffset()) / 60);
        } catch (\Throwable) {
            // เขตเวลาที่แอดมินกรอกผิด ไม่ควรทำให้หน้าทริปพัง
            return null;
        }
    }

    /** สถานที่ที่ทริปนี้พาไป — ข้อมูลของสถานที่อยู่ต่อได้แม้ทริปนี้จะปิดขาย */
    public function places(): BelongsToMany
    {
        return $this->belongsToMany(Place::class, 'place_trip');
    }

    /** คอลเลกชันพิเศษที่ลูกค้าเห็นวันนี้ — ป้ายบนการ์ดทริป (โหลดเฉพาะรายการสาธารณะ) */
    public function liveCollections(): BelongsToMany
    {
        return $this->belongsToMany(TripCollection::class, 'trip_collection_trip')
            ->live()
            ->orderBy('sort_order')
            ->orderBy('trip_collections.id');
    }

    /** ที่พักชุมชนใกล้ทริปนี้ — App\Services\StayBookingService */
    /** บริการรถรับส่งที่ขายคู่กับทริปนี้ */
    public function transferServices(): BelongsToMany
    {
        return $this->belongsToMany(TransferService::class, 'transfer_service_trip');
    }

    public function stays(): BelongsToMany
    {
        return $this->belongsToMany(Stay::class, 'stay_trip')->withPivot('distance_note')->withTimestamps();
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function expenseTemplates(): HasMany
    {
        return $this->hasMany(ExpenseTemplate::class)->orderBy('sort_order')->orderBy('id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(TripPhoto::class)->orderBy('sort_order')->orderBy('id');
    }

    public function getConfirmedPassengersCountAttribute(): int
    {
        if ($this->listStats !== null) {
            return (int) $this->listStats['confirmed_passengers'];
        }

        return BookingPassenger::whereHas('booking', function ($q) {
            $q->where('status', 'completed')
                ->whereHas('schedule', function ($sq) {
                    $sq->where('trip_id', $this->id);
                });
        })->count();
    }

    /**
     * Total successful bookings (confirmed or completed) across this trip's
     * schedules. Powers the home "ยอดการจอง" trust stat.
     */
    public function getBookingsCountAttribute(): int
    {
        if ($this->listStats !== null) {
            return (int) $this->listStats['bookings'];
        }

        return Booking::whereIn('status', ['confirmed', 'completed'])
            ->whereHas('schedule', function ($sq) {
                $sq->where('trip_id', $this->id);
            })->count();
    }

    /**
     * Head-count of travellers across this trip's successful bookings
     * (confirmed or completed) — i.e. how many people have booked, not how
     * many booking records exist. Powers the home "คนจองแล้ว" trust stat.
     */
    public function getBookedPassengersCountAttribute(): int
    {
        if ($this->listStats !== null) {
            return (int) $this->listStats['booked_passengers'];
        }

        return BookingPassenger::whereHas('booking', function ($q) {
            $q->whereIn('status', ['confirmed', 'completed'])
                ->whereHas('schedule', function ($sq) {
                    $sq->where('trip_id', $this->id);
                });
        })->count();
    }

    /**
     * คนที่จองทริปนี้ใน 7 วันที่ผ่านมา (หัวคน ไม่ใช่จำนวนใบจอง) — บรรทัด
     * "N คนจองในสัปดาห์นี้" บนการ์ดทริปในแอป นับเฉพาะใบที่ยืนยันแล้ว
     * ใบที่ยังไม่จ่าย/ยกเลิกไม่นับ ตัวเลขจึงไม่พองจากคนที่กดจองทิ้งไว้
     */
    public function getBookedThisWeekCountAttribute(): int
    {
        if ($this->listStats !== null) {
            return (int) $this->listStats['booked_this_week'];
        }

        return BookingPassenger::whereHas('booking', function ($q) {
            $q->whereIn('status', ['confirmed', 'completed'])
                ->where('created_at', '>=', now()->subDays(7))
                ->whereHas('schedule', function ($sq) {
                    $sq->where('trip_id', $this->id);
                });
        })->count();
    }

    /** รูปที่การ์ดทริปใช้ — thumbnail ที่แอดมินตั้ง หรือรูปปก */
    public function cardImageSource(): ?string
    {
        return $this->thumbnail_image ?: ($this->cover_image ?: null);
    }

    /**
     * รูปการ์ดที่ย่อแล้ว (GenerateTripCardImageJob) — null ระหว่างที่รูปใหม่ยังย่อไม่เสร็จ
     * หรือรูปอยู่นอก storage ของเรา ผู้เรียกใช้รูปเต็มแทน
     */
    public function cardImageUrl(): ?string
    {
        $source = $this->cardImageSource();

        return $source && $this->card_image && $this->card_image_source === $source
            ? $this->card_image
            : null;
    }

    /**
     * รูปปกหลายขนาด (GenerateTripHeroImagesJob) เรียงจากเล็กไปใหญ่ [{w, url}] — ว่าง
     * ระหว่างที่รูปปกใหม่ยังย่อไม่เสร็จ หรือรูปอยู่นอก storage ของเรา ผู้เรียกใช้ cover_image แทน
     *
     * @return array<int, array{w: int, url: string}>
     */
    public function heroImageSet(): array
    {
        $images = $this->hero_images;
        if (! $this->cover_image || $this->hero_image_source !== $this->cover_image || ! is_array($images)) {
            return [];
        }

        return collect($images)
            ->map(fn ($url, $width) => ['w' => (int) $width, 'url' => (string) $url])
            ->filter(fn (array $image) => $image['w'] > 0 && $image['url'] !== '')
            ->sortBy('w')
            ->values()
            ->all();
    }

    /** ค่า srcset ของ <img> — null = ไม่มีรูปย่อ ใช้ src รูปเต็มอย่างเดียว */
    public function heroSrcset(): ?string
    {
        $set = $this->heroImageSet();

        return $set ? collect($set)->map(fn (array $image) => $image['url'].' '.$image['w'].'w')->implode(', ') : null;
    }

    /**
     * สถิติที่การ์ดทริปใช้ (ยอดจอง/คนจอง/รีวิว) ที่นับไว้ล่วงหน้าทั้งหน้าด้วย
     * [loadListStats] — null = ยังไม่ได้นับ accessor แต่ละตัวถามฐานข้อมูลเองเหมือนเดิม
     *
     * เป็น property ธรรมดา ไม่ใช่ attribute จึงไม่มีวันถูกเขียนลงตาราง
     *
     * @var array<string, mixed>|null
     */
    public ?array $listStats = null;

    /**
     * นับสถิติการ์ดของทริปทั้งชุดในคิวรีไม่กี่ตัว แทนที่ทริปละ 7 คิวรี
     * (4 accessor ยอดจอง + รีวิว 3 ตัว) — รายการทริป 30 ใบเคยยิงราว 210 คิวรี
     *
     * @param  iterable<Trip>  $trips
     */
    public static function loadListStats(iterable $trips): void
    {
        // ทริปเดียวกันอาจมาเป็นคนละ instance (เช่นใบจองสองใบในรอบต่างกันของทริปเดียว)
        // — นับครั้งเดียวต่อ id แล้วใส่ให้ทุก instance
        $trips = collect($trips)->filter()->values();
        if ($trips->isEmpty()) {
            return;
        }
        $ids = $trips->pluck('id')->unique()->values()->all();
        $weekAgo = now()->subDays(7);

        $passengers = BookingPassenger::query()
            ->join('bookings', 'bookings.id', '=', 'booking_passengers.booking_id')
            ->join('trip_schedules', 'trip_schedules.id', '=', 'bookings.schedule_id')
            ->whereIn('trip_schedules.trip_id', $ids)
            ->whereIn('bookings.status', ['confirmed', 'completed'])
            ->groupBy('trip_schedules.trip_id')
            ->selectRaw('trip_schedules.trip_id as trip_id')
            ->selectRaw("SUM(CASE WHEN bookings.status = 'completed' THEN 1 ELSE 0 END) as confirmed_passengers")
            ->selectRaw('COUNT(*) as booked_passengers')
            ->selectRaw('SUM(CASE WHEN bookings.created_at >= ? THEN 1 ELSE 0 END) as booked_this_week', [$weekAgo])
            ->get()
            ->keyBy('trip_id');

        $bookings = Booking::query()
            ->join('trip_schedules', 'trip_schedules.id', '=', 'bookings.schedule_id')
            ->whereIn('trip_schedules.trip_id', $ids)
            ->whereIn('bookings.status', ['confirmed', 'completed'])
            ->groupBy('trip_schedules.trip_id')
            ->selectRaw('trip_schedules.trip_id as trip_id, COUNT(*) as total')
            ->pluck('total', 'trip_id');

        $reviews = self::reviewStatsQuery()
            ->whereIn('trip_id', $ids)
            ->groupBy('trip_id')
            ->addSelect('trip_id')
            ->get()
            ->keyBy('trip_id');

        foreach ($trips as $trip) {
            $id = $trip->id;
            $p = $passengers->get($id);
            $trip->listStats = [
                'confirmed_passengers' => (int) ($p->confirmed_passengers ?? 0),
                'booked_passengers' => (int) ($p->booked_passengers ?? 0),
                'booked_this_week' => (int) ($p->booked_this_week ?? 0),
                'bookings' => (int) ($bookings->get($id) ?? 0),
                'reviews' => self::formatReviewStats($reviews->get($id)),
            ];

            // รอบที่โหลดมาพร้อมทริปถาม $schedule->trip (ราคา, แคมเปญ) ซึ่งเดิมโหลดทริป
            // ซ้ำทีละรอบ แล้ว TripScheduleResource ก็วาดทริปนั้นซ้อนเข้าไปพร้อมนับสถิติ
            // ใหม่ทั้งชุด — ผูกสำเนาของทริปนี้ (ไม่มีรายการรอบ เหมือนตัวที่โหลดเองเดิม
            // และพกสถิติที่เพิ่งนับไปด้วย) ให้ทุกรอบแทน
            if ($trip->relationLoaded('schedules')) {
                $lite = $trip->withoutRelations();
                $trip->schedules->each(fn ($schedule) => $schedule->setRelation('trip', $lite));
            }
        }
    }

    /**
     * คะแนนรีวิวที่อนุมัติแล้ว: เฉลี่ย, จำนวน และคะแนนย่อย 4 ด้าน — คิวรีเดียว
     * (เดิม TripResource ถามแยก 3 ครั้งต่อทริป)
     *
     * @return array{rating: mixed, count: int, breakdown: array<string, float|null>}
     */
    public function reviewStats(): array
    {
        if ($this->listStats !== null) {
            return $this->listStats['reviews'];
        }

        return self::formatReviewStats(self::reviewStatsQuery()->where('trip_id', $this->id)->first());
    }

    private static function reviewStatsQuery(): Builder
    {
        return Review::query()
            ->where('is_approved', true)
            // ห้ามตั้งชื่อว่า rating: Review cast คอลัมน์นั้นเป็นจำนวนเต็ม 4.9 จะกลายเป็น 4
            ->selectRaw('AVG(rating) as rating_avg, COUNT(*) as review_count')
            ->selectRaw('AVG(rating_guide) as guide, AVG(rating_vehicle) as vehicle, AVG(rating_food) as food, AVG(rating_value) as value');
    }

    private static function formatReviewStats(?Model $row): array
    {
        $round = fn ($v) => $v === null ? null : round((float) $v, 1);

        return [
            'rating' => $round($row?->rating_avg) ?? 0,
            'count' => (int) ($row?->review_count ?? 0),
            'breakdown' => [
                'guide' => $round($row?->guide),
                'vehicle' => $round($row?->vehicle),
                'food' => $round($row?->food),
                'value' => $round($row?->value),
            ],
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
