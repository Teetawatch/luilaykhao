<?php

namespace App\Http\Resources;

use App\Models\SaleCampaign;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Support\CancellationPolicy;
use App\Support\Countries;
use App\Support\MedalDesign;
use App\Support\PaymentGateway;
use App\Support\PickupWaitPolicy;
use App\Support\ThaiProvinces;
use App\Support\TranslationStore;
use App\Support\TravelPacking;
use App\Support\TripDocumentRequirements;
use App\Support\TripLodgingPlan;
use App\Support\TripMealPlan;
use App\Support\TripWaterPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TripResource extends JsonResource
{
    /**
     * เนื้อหายาวของหน้าทริป — รายการที่แนบทริปไว้กับทุกแถว (เช่นรอบเดินทางของแอดมิน
     * ทีละ 500 รอบ) ไม่มีใครอ่าน แต่หนักหลายสิบ KB ต่อแถว
     */
    public const LONG_FORM_KEYS = [
        'description', 'route_track', 'gallery', 'videos', 'photos', 'inclusions',
        'exclusions', 'highlights', 'must_know', 'cancellation_policy', 'itinerary',
        'preparations', 'faqs', 'rental_items', 'document_requirements',
        'border_pass_documents', 'permit_notice', 'checkin_bring', 'meal_plan', 'meals',
        'water_plan', 'water', 'lodging_plan', 'lodging', 'pickup_wait',
        'visa', 'emergency_numbers',
    ];

    protected bool $brief = false;

    public function brief(bool $brief = true): static
    {
        $this->brief = $brief;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $data = $this->fullArray($request);

        return $this->brief ? array_diff_key($data, array_flip(self::LONG_FORM_KEYS)) : $data;
    }

    private function fullArray(Request $request): array
    {
        $prices = collect();
        $originalPrices = collect();
        if ($this->relationLoaded('schedules') && $this->schedules->isNotEmpty()) {
            foreach ($this->schedules as $s) {
                if ($s->relationLoaded('pickupPoints') && $s->pickupPoints->isNotEmpty()) {
                    foreach ($s->pickupPoints as $pt) {
                        // ราคาจุดขึ้นรถเป็นราคาเต็มต่อคน แคมเปญวันพิเศษลดมันด้วย
                        // จึงต้องถามผ่านรอบ ไม่ใช่อ่านคอลัมน์ตรง ๆ
                        $pt->setRelation('schedule', $s);
                        $prices->push((float) $pt->effective_price);
                        $originalPrices->push((float) $pt->price);
                    }
                } else {
                    // effective_price already reflects an active flash sale, so the
                    // "from ฿…" price on cards drops during a sale.
                    $prices->push((float) $s->effective_price);
                    $originalPrices->push((float) $s->original_price);
                }
            }
        }

        if ($prices->isEmpty()) {
            $prices->push((float) $this->price_per_person);
            $originalPrices->push((float) $this->price_per_person);
        }

        $campaign = $this->activeCampaign();

        $seatsLeft = $this->lowestOpenSeats();

        // คิวรีเดียว — หรือไม่มีเลยถ้ารายการนับไว้ทั้งหน้าแล้ว (Trip::loadListStats)
        $reviewStats = $this->resource->reviewStats();

        // หน้าอังกฤษ: โหลดคำแปลของทริป + รอบ + จุดรับที่ติดมาทีเดียว (หน้าไทยไม่ทำอะไร)
        app(TranslationStore::class)->primeTree($this->resource);
        $trip = $this->resource;
        $mealPlan = TripMealPlan::normalize($this->meal_plan, $this->duration_days);

        return [
            'id' => $this->id,
            'title' => $trip->tr('title'),
            'slug' => $this->slug,
            'type' => $this->type,
            'location' => $trip->tr('location'),
            'region' => $this->region,
            // จังหวัด (คีย์คงที่ + ชื่อตามภาษา) — ป้ายที่ไปบนการ์ด และตัวกรองเลือกตามจังหวัด
            'province' => $this->province,
            'province_label' => ThaiProvinces::label($this->province),
            // ปลายทาง — ทริปเก่าทุกทริปเป็น 'domestic' โดยค่าเริ่มต้น
            'destination_type' => $this->destination_type,
            'is_international' => $this->isInternational(),
            // เอกสารเดินทางที่ฟอร์มจองต้องถาม: passport | passport_or_border_pass |
            // on_site (null = ทริปในประเทศ) — ทุกฟอร์มอ่านค่านี้ ไม่ต้องเดาจาก is_international
            'travel_document_mode' => $this->travelDocumentMode(),
            // ค่าทำ Border Pass ต่อคน (null = ไม่เก็บ) — ฟอร์มจองบวกเข้ายอดเมื่อเลือก Border Pass
            'border_pass_fee' => $this->border_pass_fee !== null ? (float) $this->border_pass_fee : null,
            'country_code' => $this->country_code,
            'country_label' => $this->countryLabel(),
            // ไปยังไง: ["road"] นั่งรถ, ["air"] บิน, ["road","air"] มีทั้งสองแบบ — สรุปจาก
            // รอบที่เปิดอยู่ เฉพาะทริปต่างประเทศ (ว่าง = ไม่ต้องขึ้นป้าย)
            'travel_modes' => $this->whenLoaded('schedules', fn () => $this->resource->travelModes()),
            'destination_timezone' => $this->destinationTimezone(),
            // ต่างจากไทยกี่นาที (บวก = ปลายทางเร็วกว่า) — แอปไม่มีฐานข้อมูล
            // เขตเวลา IANA ติดมาด้วย (ไม่ได้ลง package timezone) จะคำนวณจากชื่อ
            // เขตเวลาเองไม่ได้ ส่งตัวเลขไปให้เลยดีกว่า แล้วแอปแค่บวกลบ
            'destination_offset_minutes' => $this->destinationOffsetMinutes(),
            // วีซ่า + เบอร์ฉุกเฉินท้องถิ่นของปลายทาง (null/ว่างสำหรับทริปในประเทศ)
            // — "ต้องขอวีซ่าไหม" เป็นคำถามแรกที่ลูกค้าถามก่อนตัดสินใจจอง และ 191
            // ของไทยใช้ที่ต่างประเทศไม่ได้
            'visa' => $this->isInternational() ? Countries::visa($this->country_code) : null,
            'emergency_numbers' => $this->isInternational()
                ? Countries::emergency($this->country_code)
                : [],
            // ปลั๊ก แรงดันไฟ และของห้ามนำเข้า สำหรับหน้าจัดกระเป๋า (null = ทริปในประเทศ)
            'packing_guide' => $this->isInternational()
                ? TravelPacking::for($this->country_code, $this->travel_prep['packing_notes'] ?? null)
                : null,
            'description' => $trip->tr('description'),
            'difficulty' => $this->difficulty,
            'duration_days' => $this->duration_days,
            // ทัวร์ครึ่งวัน: ระยะเวลาเป็นชั่วโมง — ตั้งไว้เมื่อไหร่หน้าจอใช้ duration_hours_label
            // ("6–8 ชม." ในภาษาของคำขอ) แทน "1 วัน" ทุกที่ (null = ทริปปกติ)
            'duration_hours_min' => $this->duration_hours_min,
            'duration_hours_max' => $this->duration_hours_max,
            'duration_hours_label' => $this->resource->durationHoursLabel(),
            // ภาษาที่ไกด์พูดได้ (รหัส th/en/zh/ja/ko) — ว่าง = ไม่ระบุ ไม่ต้องแสดง
            'guide_languages' => $this->resource->guideLanguages(),
            // ทัวร์ครึ่งวัน → หน้าเว็บ/แอปเปิดหน้าตัวเลือกแบบ Klook แทนปฏิทินรอบปกติ
            'is_half_day' => $this->resource->isHalfDay(),
            // แพ็กเกจ: กลุ่ม/ชื่อปุ่ม/ลำดับ (ฟอร์มแอดมิน) + `packages` = ปุ่มสลับแพ็กเกจ
            // มีเฉพาะหน้าทริปเดี่ยว (TripController::show โหลดให้) และกลุ่มที่มี ≥ 2 ทริป
            'package_group' => $this->package_group,
            'package_label' => $this->package_label ? $trip->tr('package_label') : null,
            'package_sort' => (int) $this->package_sort,
            // วิธีจ่ายตอนนี้ (beam = QR/แอปธนาคาร/บัตร ยืนยันทันทีเมื่อเงินเข้า, manual = โอน
            // แล้วอัปสลิป) — กล่องจองบนหน้าทริปเขียนตามนี้ ไม่ใช่ข้อความตายตัว เพื่อให้สลับ
            // PAYMENT_PROVIDER แล้วทุกหน้าพูดตรงกัน. มีเฉพาะหน้าทริปเดี่ยว (ตัวเดียวกับ packages)
            'payment_gateway' => $this->when(
                $this->resource->relationLoaded('packageSiblings'),
                fn () => PaymentGateway::publicConfig(),
            ),
            'packages' => $this->when(
                $this->resource->relationLoaded('packageSiblings'),
                fn () => $this->resource->getRelation('packageSiblings')->map(fn (Trip $p) => [
                    'id' => $p->id,
                    'slug' => $p->slug,
                    'label' => $p->package_label ? $p->tr('package_label') : $p->tr('title'),
                    'title' => $p->tr('title'),
                    'from_price' => $p->getAttribute('package_from_price'),
                    'is_current' => $p->id === $this->id,
                ])->values(),
            ),
            // รับที่โรงแรม — แอป/เว็บบังคับปักหมุดโรงแรม วาดโซนรับฟรีบนแผนที่ และพรีวิว
            // ค่ารับนอกโซน (null = ไม่รับนอกโซน) เซิร์ฟเวอร์ตัดสินจริงตอนจอง
            'pickup_mode' => $this->pickup_mode ?: Trip::PICKUP_POINTS,
            'pickup_zone' => $this->pickup_zone,
            'pickup_outside_fee' => $this->pickup_outside_fee !== null ? (float) $this->pickup_outside_fee : null,
            // ทัวร์ส่วนตัว — ค่าดิบสำหรับฟอร์มแอดมิน + private_tour ที่ลูกค้าใช้ (null = ไม่เปิดขาย)
            'private_enabled' => (bool) $this->private_enabled,
            'private_price_tiers' => $this->resource->privatePriceTiers(),
            'private_max_people' => $this->private_max_people,
            'private_departure_times' => $this->resource->privateDepartureTimes(),
            'private_daily_limit' => (int) ($this->private_daily_limit ?? 1),
            'private_min_days_ahead' => (int) ($this->private_min_days_ahead ?? 1),
            'private_tour' => $this->resource->offersPrivateTour() ? [
                'tiers' => $this->resource->privatePriceTiers(),
                'min_people' => $this->resource->privateMinPeople(),
                'max_people' => (int) $this->private_max_people,
                'times' => $this->resource->privateDepartureTimes(),
                'min_days_ahead' => (int) ($this->private_min_days_ahead ?? 1),
                'from_price' => min(array_column($this->resource->privatePriceTiers(), 'price')),
            ] : null,
            'distance_km' => $this->distance_km !== null ? (float) $this->distance_km : null,
            'elevation_gain_m' => $this->elevation_gain_m,
            // เหรียญพิชิต — ค่าที่แอดมินกรอกไว้ดิบ ๆ (ฟอร์มแก้ทริปอ่านกลับ) กับ
            // หน้าตาที่ใช้จริงหลังเติมค่าเดาแล้ว (แอปวาดตัวนี้)
            'medal_name' => $this->medal_name,
            'medal_icon' => $this->medal_icon,
            'medal_color' => $this->medal_color,
            'medal_image' => $this->medal_image,
            'medal' => MedalDesign::forTrip($this->resource),
            // เส้นทางจริงจาก GPX (ลดรูปแล้ว) — ใช้วาดกราฟความชันบนหน้าทริป
            'route_track' => $this->route_track,
            'max_participants' => $this->max_participants,
            'price_per_person' => $this->price_per_person,
            'min_price' => $prices->min(),
            'max_price' => $prices->max(),
            'departure_point' => $trip->tr('departure_point'),
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'status' => $this->status,
            'cover_image' => $this->cover_image,
            // คลิปที่แอปเล่นวนแบบปิดเสียงแทนรูปปก — null = ใช้รูปปก
            'cover_video' => $this->cover_video ?: null,
            'thumbnail_image' => $this->thumbnail_image,
            // รูปการ์ดที่ย่อเหลือ 1200px — null = ยังไม่มี ให้ใช้ thumbnail_image/cover_image
            'card_image' => $this->resource->cardImageUrl(),
            // รูปปกย่อหลายขนาดสำหรับ srcset ของ hero/สไลด์ [{w, url}] — ว่าง = ใช้ cover_image
            'hero_images' => $this->resource->heroImageSet(),
            'gallery' => $this->gallery ?? [],
            'videos' => $this->videos ?? [],
            'photos' => TripPhotoResource::collection($this->whenLoaded('photos')),
            'inclusions' => $trip->tr('inclusions', $this->inclusions ?? []),
            'exclusions' => $trip->tr('exclusions', $this->exclusions ?? []),
            'highlights' => $trip->tr('highlights', $this->highlights ?? []),
            'is_featured' => (bool) $this->is_featured,
            // คอลเลกชันพิเศษที่เปิดอยู่ (เคาท์ดาวน์ ฯลฯ) — ป้ายบนการ์ด มีเฉพาะรายการสาธารณะ
            'collections' => $this->whenLoaded('liveCollections', fn () => $this->liveCollections
                ->map(fn ($collection) => ['slug' => $collection->slug, 'label' => $collection->badgeText()])
                ->values()),
            'views_count' => (int) $this->views_count,
            'is_women_only' => (bool) $this->is_women_only,
            'must_know' => $trip->tr('must_know', $this->must_know ?? null),
            // ทริปต่างประเทศใช้นโยบายยกเลิกคนละชุด — ตั๋วเครื่องบินคืนเงินไม่ได้
            // และเปลี่ยนชื่อบนตั๋วไม่ได้ ต่างจากทริปในประเทศที่เลื่อนรอบได้จริง
            // ส่งมาที่คีย์เดิม เพื่อให้ทุกหน้าจอที่วาดนโยบายอยู่แล้วถูกต้องทันที
            // โดยไม่ต้องรอปล่อยแอปรุ่นใหม่ (บินไปกับนั่งรถไปคนละข้อความ — CancellationPolicy)
            'cancellation_policy' => self::translatedPolicy(CancellationPolicy::forTrip($trip)),
            'itinerary' => $trip->tr('itinerary', $this->itinerary ?? []),
            'preparations' => $trip->tr('preparations', $this->preparations ?? []),
            'faqs' => $trip->tr('faqs', $this->faqs ?? []),
            'rental_items' => $trip->tr('rental_items', $this->rentalItems()),
            // เอกสารที่ทริปนี้ขอให้แนบตอนจอง — ส่งชุดที่จัดระเบียบแล้วเสมอ
            // หน้าจอจะได้ไม่ต้องเดาว่าแถวไหนใช้ได้
            'document_requirements' => $trip->tr('document_requirements', $this->documentRequirements()),
            // บัตรประชาชนหน้า/หลัง — ขอเฉพาะคนที่เลือก Border Pass จึงแยกจากรายการ
            // ของทุกคน (แอปรุ่นเก่าที่ไม่รู้จักคีย์นี้จะได้ไม่บังคับทุกคนแนบบัตร)
            'border_pass_documents' => $this->offersBorderPass()
                ? TripDocumentRequirements::borderPass()
                : [],
            // แจ้งในหน้าจองว่าหลังจองต้องเซ็นแบบฟอร์มอุทยาน (+ ที่อยู่ที่อุทยานขอ) — null = ไม่มี
            // ทริปส่วนใหญ่ไม่มีแบบฟอร์ม จึงโหลดฟอร์มเฉพาะทริปที่ผูกไว้
            'permit_notice' => $this->permit_form_id ? $this->permitForm?->customerNotice() : null,
            'checkin_bring' => $trip->tr('checkin_bring', $this->checkinBringNote()),
            // มื้ออาหาร: `meal_plan` คือค่าที่แอดมินแก้ (ฟอร์มแก้ทริปอ่านกลับ) ส่วน `meals`
            // คือฉบับที่นับและเรียงคำให้แล้ว ทุกหน้าจอลูกค้าวาดตัวนี้ — null ทั้งคู่ = ยังไม่ระบุ
            'meal_plan' => $trip->tr('meal_plan', $mealPlan),
            'meals' => TripMealPlan::present($trip->tr('meal_plan', $mealPlan), $this->duration_days),
            // น้ำดื่มค่าเริ่มต้นของทริป (`water_plan` = ฟอร์มแอดมิน, `water` = ฉบับลูกค้า)
            // แต่ละรอบแก้ทับได้ — หน้าจอที่รู้รอบแล้วอ่าน `schedule.water` ก่อนเสมอ
            // หน้าทริปไม่วาดก้อนนี้ (เจ้าของอยากให้หน้าทริปบอกแค่มื้ออาหาร)
            'water_plan' => TripWaterPlan::normalize($this->water_plan),
            'water' => $trip->water(),
            // ที่พักรายคืน (`lodging_plan` = ฟอร์มแอดมิน, `lodging` = ฉบับลูกค้า) — รอบแก้ทับได้
            // หน้าจอที่รู้รอบแล้วอ่าน `schedule.lodging` ก่อนเสมอ
            'lodging_plan' => TripLodgingPlan::normalize($this->lodging_plan),
            'lodging' => $trip->lodging(),
            // กติกา "รถรอที่จุดรับได้ไม่เกิน N นาที" — หน้าทริปขึ้นใน "ข้อควรรู้"
            // null = ทริปนี้แอดมินไม่ได้ใช้กติกา (ทุกหน้าจอต้องไม่พูดถึง)
            'pickup_wait' => PickupWaitPolicy::payloadFor($trip),
            'pickup_wait_enabled' => (bool) $this->pickup_wait_enabled,
            'rating' => $reviewStats['rating'],
            'review_count' => $reviewStats['count'],
            'rating_breakdown' => $reviewStats['breakdown'],
            'confirmed_passengers_count' => $this->confirmed_passengers_count,
            'bookings_count' => $this->bookings_count,
            'booked_passengers_count' => $this->booked_passengers_count,
            'booked_this_week' => $this->booked_this_week_count,
            'seats_left' => $seatsLeft,
            'is_almost_full' => $seatsLeft !== null && $seatsLeft <= 5,
            'almost_full_date' => $this->lowestOpenSeatsDate(),
            'is_flash_sale' => $this->activeFlashSaleSchedule() !== null,
            'flash_sale_ends_at' => $this->activeFlashSaleSchedule()?->flash_sale_ends_at?->toISOString(),
            // ราคาก่อนลด — ขีดฆ่าบนการ์ดทริปเมื่อมีแคมเปญวันพิเศษหรือ flash sale
            'min_original_price' => $originalPrices->min(),
            'campaign' => $campaign ? [
                'id' => $campaign->id,
                'name' => $campaign->tr('name'),
                'badge_label' => $campaign->tr('badge_label'),
                'discount_label' => $campaign->discountLabel(),
                'theme_color' => $campaign->theme_color,
                'ends_at' => $campaign->ends_at?->toISOString(),
            ] : null,
            // รอบที่ซ้อนอยู่ใต้ทริปของมันเองไม่ต้องวาดทริปแม่ซ้ำ — loadListStats()
            // ผูกทริปไว้กับทุกรอบเพื่อกันคิวรีซ้ำ ถ้าปล่อยให้ serialize ด้วย ลิสต์
            // 12 ทริปจะหนัก ~4 MB (ทริปเต็มตัวซ้ำทุกรอบ) และแอปค้างที่ "กำลังค้นหาทริป…"
            'schedules' => $this->whenLoaded('schedules', fn () => tap(
                TripScheduleResource::collection($this->schedules),
                fn ($collection) => $collection->collection->each->withoutTrip(),
            )),
            // จำนวนรอบ — หน้าแอดมินใช้บอกว่าทริปนี้ยังมีรอบให้ลูกค้าจองอยู่ไหม
            // (ทริปสถานะ "ใช้งาน" ที่ไม่เหลือรอบเปิดเลย ขายไม่ได้จริง)
            'schedules_count' => $this->whenCounted('schedules'),
            'open_schedules_count' => $this->whenCounted('open_schedules'),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    /**
     * แคมเปญวันพิเศษที่กำลังลดราคาทริปนี้อยู่ — ถามจากรอบที่โหลดมา เพราะแคมเปญ
     * ลดเฉพาะรอบที่ยังขายได้ ทริปที่มีแต่รอบที่ปิด/เต็มจึงไม่ควรติดป้าย 9.9
     */
    private function activeCampaign(): ?SaleCampaign
    {
        if (! $this->relationLoaded('schedules')) {
            return null;
        }

        return $this->schedules->map(fn ($s) => $s->saleCampaign())->filter()->first();
    }

    /**
     * The loaded schedule with a live flash sale that ends soonest — drives the
     * trip-card ⚡ badge and countdown. Null when schedules aren't loaded or none
     * is on flash sale.
     */
    private function activeFlashSaleSchedule(): ?TripSchedule
    {
        if (! $this->relationLoaded('schedules')) {
            return null;
        }

        return $this->schedules
            ->filter(fn ($s) => $s->flashSaleActive())
            ->sortBy(fn ($s) => $s->flash_sale_ends_at ?? '9999-12-31')
            ->first();
    }

    /**
     * Lowest available-seat count across this trip's OPEN, upcoming schedules —
     * the basis for the "almost full / last seats" scarcity cue. Null when the
     * schedules relation isn't loaded or no open upcoming round exists.
     */
    private function lowestOpenSeats(): ?int
    {
        if (! $this->relationLoaded('schedules')) {
            return null;
        }

        $open = $this->schedules->filter(
            fn ($s) => $s->status === 'open'
                && $s->available_seats > 0
                && $s->departure_date
                && ! $s->hasDeparted()
        );

        if ($open->isEmpty()) {
            return null;
        }

        return (int) $open->min(fn ($s) => $s->available_seats);
    }

    /**
     * Departure date (Y-m-d) of the OPEN, upcoming schedule with the fewest
     * available seats — the round driving the "almost full" cue. Null when the
     * schedules relation isn't loaded or no eligible round exists.
     */
    private function lowestOpenSeatsDate(): ?string
    {
        if (! $this->relationLoaded('schedules')) {
            return null;
        }

        $schedule = $this->schedules
            ->filter(
                fn ($s) => $s->status === 'open'
                    && $s->available_seats > 0
                    && $s->departure_date
                    && ! $s->hasDeparted()
            )
            ->sortBy(fn ($s) => $s->available_seats)
            ->first();

        return $schedule?->departure_date?->toDateString();
    }

    /**
     * ข้อความนโยบายยกเลิกใน config เป็นภาษาไทย — แปลตามภาษาของ request
     * (X-App-Language) ผ่าน lang/en.json ตัวเลขและเปอร์เซ็นต์ผ่านไปตามเดิม
     *
     * @param  array<string, mixed>|null  $policy
     * @return array<string, mixed>|null
     */
    private static function translatedPolicy(?array $policy): ?array
    {
        if (! $policy) {
            return $policy;
        }

        $policy['tiers'] = array_map(fn (array $tier) => array_merge($tier, [
            'range' => __($tier['range'] ?? ''),
            'detail' => __($tier['detail'] ?? ''),
        ]), $policy['tiers'] ?? []);

        if (isset($policy['note'])) {
            $policy['note'] = __($policy['note']);
        }

        if (isset($policy['note_road'])) {
            $policy['note'] = trim(($policy['note'] ?? '').' '.__($policy['note_road']));
            unset($policy['note_road']);
        }
        unset($policy['mixed_note']);

        // ป้ายสั้นบนหน้าตัวเลือก ("ยกเลิกฟรี (ล่วงหน้า 45 วัน)") — มาจากขั้นแรกของ
        // นโยบายชุดเดียวกับที่หน้าทริปแสดง null = ขั้นแรกไม่ได้คืนเต็มจำนวน
        $first = $policy['tiers'][0] ?? null;
        $days = (int) ($policy['free_change_days'] ?? 0);
        $policy['summary'] = ($first && (int) ($first['percent'] ?? 0) >= 100 && $days > 0)
            ? __('ยกเลิกฟรี (ล่วงหน้า :days วัน)', ['days' => $days])
            : null;

        return $policy;
    }
}
