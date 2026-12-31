<?php

namespace App\Http\Requests\Admin;

use App\Models\Trip;
use App\Rules\KnownCountry;
use App\Support\MedalDesign;
use App\Support\PickupZone;
use App\Support\ThaiProvinces;
use App\Support\TripDocumentRequirements;
use App\Support\TripItinerary;
use App\Support\TripLodgingPlan;
use App\Support\TripMealPlan;
use App\Support\TripWaterPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTripRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', 'exists:categories,slug'],
            'location' => ['required', 'string', 'max:255'],
            // ภาคเป็นของประเทศไทย — ทริปต่างประเทศระบุประเทศแทน
            'region' => ['required_if:destination_type,domestic', 'nullable', 'string', 'max:50'],
            // จังหวัด (คีย์ ThaiProvinces) — ว่างได้ ระบบเดาจากช่องสถานที่ให้
            'province' => ['nullable', 'string', Rule::in(array_keys(ThaiProvinces::ALL))],
            'destination_type' => ['nullable', 'in:domestic,international'],
            'country_code' => [
                'required_if:destination_type,international',
                'nullable',
                'string',
                'size:2',
                new KnownCountry,
            ],
            'timezone' => ['nullable', 'string', 'max:64', 'timezone'],
            'travel_document_mode' => ['nullable', Rule::in(Trip::TRAVEL_DOCUMENT_MODES)],
            // ค่าทำ Border Pass ต่อคน — ใช้เฉพาะโหมด passport_or_border_pass
            'border_pass_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'description' => ['nullable', 'string'],
            'difficulty' => ['required', 'in:easy,medium,hard'],
            'duration_days' => ['required', 'integer', 'min:1'],
            // ทัวร์ครึ่งวัน/เดย์ทริป — ระยะเวลาเป็นชั่วโมง ("6–8 ชม.") ว่าง = ทริปปกติ
            'duration_hours_min' => ['nullable', 'integer', 'min:1', 'max:24'],
            // ห้ามน้อยกว่า "ตั้งแต่" — เทียบเฉพาะตอนกรอกทั้งสองช่อง (gte ล้มเมื่ออีกช่องว่าง)
            'duration_hours_max' => ['nullable', 'integer', 'min:1', 'max:24', function (string $attribute, mixed $value, \Closure $fail) {
                $min = $this->input('duration_hours_min');
                if ($value !== null && is_numeric($min) && (int) $value < (int) $min) {
                    $fail('ชั่วโมง "ถึง" ต้องไม่น้อยกว่า "ตั้งแต่"');
                }
            }],
            // รับที่โรงแรม: โซนรับฟรีวาดบนแผนที่ (รายการ [lat, lng]) + ค่ารับนอกโซนต่อการจอง
            // (ว่าง = ไม่รับนอกโซน) — โซนที่ไม่ถึง 3 จุด Trip เก็บเป็น null = รับฟรีทุกที่
            'pickup_mode' => ['nullable', Rule::in(Trip::PICKUP_MODES)],
            'pickup_zone' => ['nullable', 'array', 'max:'.PickupZone::MAX_POINTS],
            'pickup_zone.*' => ['array', 'size:2'],
            'pickup_zone.*.*' => ['numeric'],
            'pickup_outside_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            // ทัวร์ส่วนตัว — ราคาต่อคนตามขนาดกลุ่ม + เวลาออกที่ให้เลือก
            'private_enabled' => ['sometimes', 'boolean'],
            'private_price_tiers' => ['nullable', 'array', 'max:10'],
            'private_price_tiers.*.min_people' => ['required', 'integer', 'min:1', 'max:60'],
            'private_price_tiers.*.price' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'private_max_people' => ['nullable', 'integer', 'min:1', 'max:60'],
            'private_departure_times' => ['nullable', 'array', 'max:8'],
            'private_departure_times.*' => ['string', 'date_format:H:i'],
            'private_daily_limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'private_min_days_ahead' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'guide_languages' => ['nullable', 'array'],
            'guide_languages.*' => ['string', Rule::in(Trip::GUIDE_LANGUAGES)],
            // แพ็กเกจ: ทริปที่ใส่กลุ่มเดียวกันขึ้นเป็นปุ่มสลับกันในหน้าตัวเลือก
            'package_group' => ['nullable', 'string', 'max:60'],
            'package_label' => ['nullable', 'string', 'max:120'],
            'package_sort' => ['nullable', 'integer', 'min:0', 'max:999'],
            'distance_km' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'elevation_gain_m' => ['nullable', 'integer', 'min:0', 'max:99999'],
            // เหรียญพิชิต — เว้นว่างทุกช่องได้ ระบบเดาค่าให้ (ดู MedalDesign)
            'medal_name' => ['nullable', 'string', 'max:'.MedalDesign::NAME_MAX],
            'medal_icon' => ['nullable', 'string', Rule::in(array_keys(MedalDesign::ICONS))],
            'medal_color' => ['nullable', 'string', 'regex:/^#?[0-9A-Fa-f]{6}$/'],
            'medal_image' => ['nullable', 'string', 'max:2048'],
            'max_participants' => ['required', 'integer', 'min:1'],
            'price_per_person' => ['required', 'numeric', 'min:0'],
            'departure_point' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'status' => ['nullable', 'in:active,inactive,full'],
            'cover_image' => ['nullable', 'string'],
            'cover_video' => ['nullable', 'string', 'max:1024'],
            'thumbnail_image' => ['nullable', 'string'],
            'is_featured' => ['nullable', 'boolean'],
            'is_women_only' => ['nullable', 'boolean'],
            'gallery' => ['nullable', 'array'],
            'gallery.*' => ['string'],
            'videos' => ['nullable', 'array'],
            'videos.*' => ['string'],
            'inclusions' => ['nullable', 'array'],
            'inclusions.*' => ['string'],
            'exclusions' => ['nullable', 'array'],
            'exclusions.*' => ['string'],
            'highlights' => ['nullable', 'array'],
            'highlights.*.title' => ['required_with:highlights', 'string', 'max:255'],
            'highlights.*.desc' => ['required_with:highlights', 'string', 'max:500'],
            'highlights.*.icon' => ['required_with:highlights', 'string', 'max:100'],
            'must_know' => ['nullable', 'array'],
            'must_know.items' => ['nullable', 'array'],
            'must_know.items.*.name' => ['required_with:must_know.items', 'string', 'max:255'],
            'must_know.items.*.price' => ['required_with:must_know.items', 'numeric', 'min:0'],
            'must_know.items.*.price_type' => ['nullable', 'in:per_booking,per_person'],
            'must_know.items.*.image_url' => ['nullable', 'string', 'max:2048'],
            'must_know.remarks' => ['nullable', 'string', 'max:1000'],
            'itinerary' => ['nullable', 'array'],
            'itinerary.*.sector' => ['nullable', 'string', 'max:255'],
            'itinerary.*.items' => ['required_with:itinerary', 'array'],
            'itinerary.*.items.*.day' => ['required', 'integer'],
            'itinerary.*.items.*.title' => ['required', 'string', 'max:255'],
            // วันที่แตกเป็นจุดแวะแล้วไม่จำเป็นต้องมีย่อหน้าบรรยายรวมอีก
            'itinerary.*.items.*.description' => ['nullable', 'string'],
            // จุดแวะในวันนั้น — เวลา + ชื่อสถานที่ + รายละเอียด + รูปของสถานที่
            'itinerary.*.items.*.stops' => ['nullable', 'array', 'max:'.TripItinerary::MAX_STOPS],
            'itinerary.*.items.*.stops.*.time' => ['nullable', 'date_format:H:i'],
            'itinerary.*.items.*.stops.*.title' => ['required', 'string', 'max:255'],
            'itinerary.*.items.*.stops.*.detail' => ['nullable', 'string', 'max:2000'],
            'itinerary.*.items.*.stops.*.images' => ['nullable', 'array', 'max:'.TripItinerary::MAX_IMAGES],
            'itinerary.*.items.*.stops.*.images.*' => ['string', 'max:2048'],
            'preparations' => ['nullable', 'array'],
            'preparations.*' => ['string'],
            'faqs' => ['nullable', 'array'],
            'faqs.*.question' => ['required_with:faqs', 'string', 'max:255'],
            'faqs.*.answer' => ['required_with:faqs', 'string', 'max:2000'],
            'rental_items' => ['nullable', 'array'],
            // key มาจากเซิร์ฟเวอร์ ฟอร์มแค่ส่งกลับมาให้เหมือนเดิม (ดู TripRentalItems)
            'rental_items.*.key' => ['nullable', 'string', 'max:64'],
            'rental_items.*.name' => ['required_with:rental_items', 'string', 'max:255'],
            'rental_items.*.price' => ['required_with:rental_items', 'numeric', 'min:0'],
            'rental_items.*.image_url' => ['nullable', 'string', 'max:2048'],
            'rental_items.*.description' => ['nullable', 'string', 'max:1000'],
            'rental_items.*.sleeps' => ['nullable', 'integer', 'min:0', 'max:99'],
            'rental_items.*.weight' => ['nullable', 'string', 'max:60'],
            'rental_items.*.size' => ['nullable', 'string', 'max:120'],
            'rental_items.*.specs' => ['nullable', 'array', 'max:8'],
            'rental_items.*.specs.*.label' => ['nullable', 'string', 'max:40'],
            'rental_items.*.specs.*.value' => ['nullable', 'string', 'max:120'],
            // ของที่อยู่ในชุด เช่น "ชุดเต็นท์" = เต็นท์ 1 + ถุงนอน 1 + แผ่นรองนอน 1
            // ใช้แตกเป็นชิ้นในใบเตรียมของ ไม่มีผลกับราคา (คิดตามราคาชุด)
            'rental_items.*.parts' => ['nullable', 'array', 'max:20'],
            'rental_items.*.parts.*.name' => ['required_with:rental_items.*.parts', 'string', 'max:255'],
            'rental_items.*.parts.*.quantity' => ['required_with:rental_items.*.parts', 'integer', 'min:1', 'max:99'],
            // เอกสารที่ทริปนี้ขอให้ลูกค้าแนบ — `note` คือช่อง "ใช้สำหรับ..."
            // ที่แอดมินพิมพ์เอง `key` มาจากของเดิมเมื่อแก้แถวที่มีไฟล์แนบแล้ว
            'document_requirements' => ['nullable', 'array', 'max:20'],
            'document_requirements.*.key' => ['nullable', 'string', 'max:64'],
            'document_requirements.*.label' => ['required_with:document_requirements', 'string', 'max:255'],
            'document_requirements.*.note' => ['nullable', 'string', 'max:500'],
            'document_requirements.*.guide' => ['nullable', 'string', 'max:'.TripDocumentRequirements::GUIDE_MAX],
            'document_requirements.*.example_image_url' => ['nullable', 'string', 'max:2048'],
            'document_requirements.*.required' => ['nullable', 'boolean'],
            // สิ่งที่ต้องพกวันเดินทาง — เว้นว่างแปลว่าไม่ต้องพกอะไร ไม่ใช่ยังไม่ได้ตั้ง
            'checkin_bring' => ['nullable', 'string', 'max:255'],
            // มื้ออาหารรายวัน — null = ยังไม่ระบุ (หน้าทริปไม่โชว์) ดู TripMealPlan
            'meal_plan' => ['nullable', 'array'],
            'meal_plan.days' => ['required_with:meal_plan', 'array', 'min:1', 'max:'.TripMealPlan::MAX_DAYS],
            'meal_plan.days.*' => ['array'],
            ...collect(array_keys(TripMealPlan::MEALS))->flatMap(fn (string $meal) => [
                "meal_plan.days.*.{$meal}" => ['nullable', 'array'],
                "meal_plan.days.*.{$meal}.status" => ['nullable', Rule::in(TripMealPlan::STATUSES)],
                "meal_plan.days.*.{$meal}.note" => ['nullable', 'string', 'max:'.TripMealPlan::NOTE_MAX],
            ])->all(),
            'meal_plan.note' => ['nullable', 'string', 'max:'.TripMealPlan::GENERAL_NOTE_MAX],
            // น้ำดื่มที่แจก (ค่าเริ่มต้นของทุกรอบ) — null = ยังไม่ระบุ ดู TripWaterPlan
            ...TripWaterPlan::rules(),
            // ที่พักรายคืน (ค่าเริ่มต้นของทุกรอบ) — null = ยังไม่ระบุ ดู TripLodgingPlan
            ...TripLodgingPlan::rules(),
            // ใช้กติกา "รถรอที่จุดรับได้ไม่เกิน N นาที" กับทริปนี้ไหม ดู PickupWaitPolicy
            'pickup_wait_enabled' => ['sometimes', 'boolean'],
        ];
    }
}
