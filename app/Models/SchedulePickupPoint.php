<?php

namespace App\Models;

use App\Jobs\ResolvePickupPointCoordinates;
use App\Models\Concerns\HasContentTranslations;
use App\Support\GoogleMapsUrl;
use App\Support\MediaDisk;
use App\Support\TransitLines;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchedulePickupPoint extends Model
{
    use HasContentTranslations;

    /** ช่องที่ระบบแปลให้ลูกค้าต่างชาติ (ดู ContentTranslationService) */
    protected array $translatableContent = ['region_label', 'pickup_location', 'notes', 'meeting_spot', 'meeting_steps', 'transit'];

    /**
     * ช่องของคู่มือ "รอตรงไหน" — คัดลอกไปรอบใหม่/ทริปอื่นเป็นชุดเดียวกันเสมอ
     * (transit = BTS/MRT ใกล้จุด ลงสถานีไหน ทางออกไหน — ของสถานที่เหมือนจุดยืนจริง)
     */
    public const MEETING_FIELDS = ['meeting_spot', 'meeting_map_url', 'meeting_latitude', 'meeting_longitude', 'meeting_steps', 'transit'];

    /** รูปนำทางทีละขั้นได้ไม่เกินเท่านี้ — เกินนี้ลูกค้าไม่ไล่ดูจนจบ */
    public const MAX_MEETING_STEPS = 4;

    protected $table = 'schedule_pickup_points';

    protected $fillable = [
        'schedule_id', 'region', 'region_label', 'pickup_location',
        'price', 'map_url', 'image_url', 'latitude', 'longitude', 'notes', 'pickup_time', 'sort_order',
        'completed_at', 'arrived_at', 'arrival_photo_path', 'arrival_note', 'arrived_by_id',
        'departed_at', 'departed_by_id',
        // ตำแหน่งรถตอนกด "ถึงจุดรับ" (PickupRunService)
        'parked_latitude', 'parked_longitude',
        'meeting_spot', 'meeting_map_url', 'meeting_latitude', 'meeting_longitude', 'meeting_steps',
        'transit',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'latitude' => 'float',
            'longitude' => 'float',
            'meeting_latitude' => 'float',
            'meeting_longitude' => 'float',
            'meeting_steps' => 'array',
            'transit' => 'array',
            'sort_order' => 'integer',
            'completed_at' => 'datetime',
            'arrived_at' => 'datetime',
            'departed_at' => 'datetime',
            'parked_latitude' => 'float',
            'parked_longitude' => 'float',
            // สถิติรถถึงจริงเทียบนัด (PickupArrivalStatsService) — บันทึกหลังรอบจบ
            'actual_arrived_at' => 'datetime',
            'arrival_recorded_at' => 'datetime',
            'late_minutes' => 'integer',
            'holiday_rush' => 'boolean',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'schedule_id');
    }

    /**
     * pickup_time ที่เช้ากว่าเวลารถออกของรอบเกินนี้ = เป็นของวันถัดไป (รอบที่ออก
     * สี่ทุ่มแล้วแวะจุดสุดท้ายตีครึ่ง) — ไม่มีจุดไหนรับก่อนรถออกครึ่งวัน
     */
    public const NEXT_DAY_THRESHOLD_HOURS = 6;

    /** [ชั่วโมง, นาที] ของ pickup_time — null เมื่อไม่ได้ตั้งหรือกรอกมาผิดรูป */
    public function pickupTimeParts(): ?array
    {
        if (! preg_match('/^\s*(\d{1,2})[:.](\d{2})\s*$/', (string) $this->pickup_time, $m)) {
            return null;
        }

        $h = (int) $m[1];
        $i = (int) $m[2];

        return $h < 24 && $i < 60 ? [$h, $i] : null;
    }

    /**
     * เวลารถมารับที่จุดนี้จริง (ตัวเลขนาฬิกาไทยในกรอบ UTC แบบเดียวกับ departs_at)
     * — null เมื่อจุดนี้ไม่ได้ตั้งเวลา หรือรอบไม่มีวันเดินทาง
     */
    public function pickupAt(TripSchedule $schedule): ?Carbon
    {
        $time = $this->pickupTimeParts();
        $date = $schedule->effectiveDepartureDate();

        if (! $time || ! $date) {
            return null;
        }

        $pickupAt = Carbon::parse($date->format('Y-m-d'))->setTime($time[0], $time[1]);
        $departsAt = $schedule->departs_at ? Carbon::parse($schedule->departs_at->format('Y-m-d H:i:s')) : null;

        if ($departsAt && $pickupAt->lt($departsAt->copy()->subHours(self::NEXT_DAY_THRESHOLD_HOURS))) {
            $pickupAt->addDay();
        }

        return $pickupAt;
    }

    /** สตาฟที่กดว่ารถถึงจุดนี้แล้ว */
    public function arrivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'arrived_by_id');
    }

    /** รูปที่สตาฟถ่ายตรงที่จอด — null เมื่อกดถึงแล้วแต่ไม่ได้ถ่ายรูป */
    public function getArrivalPhotoUrlAttribute(): ?string
    {
        return MediaDisk::url($this->arrival_photo_path);
    }

    /**
     * ราคาที่ลูกค้าจ่ายจริงเมื่อเลือกจุดนี้ — price เป็นราคาเต็มต่อคน (ไม่ใช่
     * ค่าส่วนต่าง) แคมเปญวันพิเศษจึงต้องลดมันด้วย ไม่งั้นลูกค้าที่เลือกจุดขึ้นรถ
     * จะไม่ได้ส่วนลดเลยทั้งที่หน้าเว็บบอกว่าลดทั้งเว็บ — flash sale รายรอบ
     * ก็ลดจุดนี้ด้วยเหตุผลเดียวกัน (ดู TripSchedule::pickupPriceFor())
     *
     * ผู้เรียกควร setRelation('schedule', ...) ไว้ก่อนเมื่ออยู่ในลูป — ตัวรอบรู้
     * อยู่แล้วว่าจุดนี้เป็นของมัน ไม่ต้องยิง query ซ้ำทีละจุด
     */
    public function getEffectivePriceAttribute(): float
    {
        return $this->schedule?->pickupPriceFor((float) $this->price) ?? (float) $this->price;
    }

    protected static function booted(): void
    {
        // Auto-fill coordinates from the pasted Google Maps URL so a point
        // pinned only with a share link still shows on the driver map. An
        // explicit lat/lng always wins; short links are resolved in the
        // background (they need a network round-trip).
        // จุดใหม่ที่ไม่ได้กรอกคู่มือมา (สร้างหลายรอบ เทมเพลต ทริปใหม่) รับคู่มือ
        // ล่าสุดของสถานที่ชื่อเดียวกันไปเลย — กรอกครั้งเดียว ทุกทริปได้ใช้
        static::creating(function (self $point) {
            $point->inheritMeetingGuide();
        });

        static::saving(function (self $point) {
            $point->fillMeetingCoordinates();

            if (! $point->map_url) {
                return;
            }
            if ($point->isDirty('latitude') || $point->isDirty('longitude')) {
                return;
            }
            if ($coords = GoogleMapsUrl::parse($point->map_url)) {
                $point->latitude = $coords['lat'];
                $point->longitude = $coords['lng'];
            }
        });

        static::saved(function (self $point) {
            $place = $point->map_url && GoogleMapsUrl::isShortLink($point->map_url)
                && ($point->latitude === null || $point->wasChanged('map_url'));
            // ลิงก์จุดยืนจริงที่เป็นลิงก์สั้นก็ต้องขยายเบื้องหลังเหมือนกัน
            $meeting = $point->meeting_map_url && GoogleMapsUrl::isShortLink($point->meeting_map_url)
                && ($point->meeting_latitude === null || $point->wasChanged('meeting_map_url'));

            // Resolve when we still have no coordinates, or the link just
            // changed to a new short link we couldn't read inline.
            if ($place || $meeting) {
                ResolvePickupPointCoordinates::dispatch($point->id);
            }
        });
    }

    private function inheritMeetingGuide(): void
    {
        foreach (self::MEETING_FIELDS as $field) {
            if (filled($this->getAttribute($field))) {
                return;
            }
        }

        $location = trim((string) $this->pickup_location);
        if ($location === '') {
            return;
        }

        $donor = self::query()
            ->where('pickup_location', $location)
            ->where(fn ($q) => $q->whereNotNull('meeting_spot')
                ->orWhereNotNull('meeting_latitude')
                ->orWhereNotNull('meeting_steps')
                ->orWhereNotNull('transit'))
            ->latest('updated_at')
            ->latest('id')
            ->first();

        if ($donor?->hasMeetingGuide()) {
            $this->fill($donor->meetingAttributes());
        }
    }

    /**
     * พิกัดจุดยืนจริงตามลิงก์ที่แอดมินวาง — พิกัดที่ส่งมาตรง ๆ ชนะเสมอ
     * ลบลิงก์ = ลบพิกัดด้วย (ไม่งั้นนำทางไปจุดเก่าที่ไม่มีใครเห็นในฟอร์มแล้ว)
     */
    private function fillMeetingCoordinates(): void
    {
        if (! $this->isDirty('meeting_map_url')
            || $this->isDirty('meeting_latitude') || $this->isDirty('meeting_longitude')) {
            return;
        }

        // ลิงก์สั้นอ่านพิกัดเองไม่ได้ — ล้างของเก่าไว้ให้งานเบื้องหลังเติมพิกัดใหม่
        $coords = self::parseMeetingPin($this->meeting_map_url);
        $this->meeting_latitude = $coords['lat'] ?? null;
        $this->meeting_longitude = $coords['lng'] ?? null;
    }

    /**
     * ลิงก์ Google Maps หรือพิกัดดิบ "13.7563, 100.5018" ที่ก๊อปจากแอปแผนที่
     *
     * @return array{lat: float, lng: float}|null
     */
    public static function parseMeetingPin(?string $text): ?array
    {
        $text = trim((string) $text);
        if ($text === '') {
            return null;
        }

        if (preg_match('/^\s*(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)\s*$/', $text, $m)) {
            $lat = (float) $m[1];
            $lng = (float) $m[2];

            return abs($lat) <= 90 && abs($lng) <= 180 ? ['lat' => round($lat, 7), 'lng' => round($lng, 7)] : null;
        }

        return GoogleMapsUrl::parse($text);
    }

    /**
     * รูปนำทางทีละขั้นที่ใช้ได้จริง — แถวที่ไม่มีทั้งรูปและคำบรรยายถูกตัดทิ้ง
     *
     * @return list<array{image_url: string|null, caption: string|null}>
     */
    public static function cleanMeetingSteps(mixed $steps): array
    {
        if (! is_array($steps)) {
            return [];
        }

        $clean = [];
        foreach ($steps as $step) {
            if (! is_array($step)) {
                continue;
            }
            $image = trim((string) ($step['image_url'] ?? '')) ?: null;
            $caption = trim((string) ($step['caption'] ?? '')) ?: null;
            if ($image === null && $caption === null) {
                continue;
            }
            $clean[] = ['image_url' => $image, 'caption' => $caption];
            if (count($clean) >= self::MAX_MEETING_STEPS) {
                break;
            }
        }

        return $clean;
    }

    /** แอดมินกรอกคู่มือ "รอตรงไหน" (รวมรถไฟฟ้าใกล้จุด) ไว้แล้วอย่างน้อยหนึ่งอย่าง */
    public function hasMeetingGuide(): bool
    {
        return filled($this->meeting_spot)
            || ($this->meeting_latitude !== null && $this->meeting_longitude !== null)
            || self::cleanMeetingSteps($this->meeting_steps) !== []
            || TransitLines::clean($this->transit) !== [];
    }

    /** ค่าคู่มือชุดเดียวกันสำหรับคัดลอกไปจุดอื่น */
    public function meetingAttributes(): array
    {
        return [
            'meeting_spot' => $this->meeting_spot,
            'meeting_map_url' => $this->meeting_map_url,
            'meeting_latitude' => $this->meeting_latitude,
            'meeting_longitude' => $this->meeting_longitude,
            'meeting_steps' => self::cleanMeetingSteps($this->meeting_steps) ?: null,
            'transit' => TransitLines::clean($this->transit) ?: null,
        ];
    }

    /**
     * รถไฟฟ้าใกล้จุดนี้ฉบับที่ไคลเอนต์วาด (ชื่อสถานีตามภาษาเนื้อหา + สีสาย)
     *
     * @return list<array<string, mixed>>
     */
    public function transitForCustomer(): array
    {
        return TransitLines::presentList($this->tr('transit'));
    }

    /**
     * "รอตรงไหน" ฉบับที่ลูกค้าเห็น — แอป หน้าใบเดินทาง /t/ ข้อความในแชท ใช้ชุดนี้ชุดเดียว
     * null = แอดมินยังไม่ได้กรอกคู่มือ (ไคลเอนต์ใช้ชื่อจุด/หมายเหตุ/รูปเดิมไปก่อน)
     *
     * นำทางไปจุดยืนจริงเมื่อมี ไม่งั้นไปหมุดของสถานที่
     */
    public function meetingGuide(): ?array
    {
        if (! $this->hasMeetingGuide()) {
            return null;
        }

        $exact = $this->meeting_latitude !== null && $this->meeting_longitude !== null;
        $lat = $exact ? $this->meeting_latitude : $this->latitude;
        $lng = $exact ? $this->meeting_longitude : $this->longitude;
        $steps = self::cleanMeetingSteps($this->tr('meeting_steps'));

        return [
            'point_id' => $this->id,
            'pickup_location' => $this->tr('pickup_location'),
            'region_label' => $this->tr('region_label'),
            'pickup_time' => $this->pickup_time,
            'landmark' => filled($this->meeting_spot) ? trim((string) $this->tr('meeting_spot')) : null,
            'exact' => $exact,
            'latitude' => $lat,
            'longitude' => $lng,
            // เดินไปถึงตัวจุด — ลิงก์นำทางแบบเดินเท้าเมื่อรู้พิกัด ไม่งั้นลิงก์ที่แอดมินวาง
            'directions_url' => $lat !== null && $lng !== null
                ? 'https://www.google.com/maps/dir/?api=1&travelmode=walking&destination='.$lat.','.$lng
                : ($this->meeting_map_url ?: $this->map_url),
            'map_url' => $this->meeting_map_url ?: $this->map_url,
            'image_url' => $this->image_url,
            'notes' => $this->tr('notes'),
            'steps' => $steps,
            // นั่ง BTS/MRT มา — ลงสถานีไหน ทางออกไหน (ว่าง = ไม่มีสถานีใกล้/ยังไม่กรอก)
            'transit' => $this->transitForCustomer(),
        ];
    }
}
