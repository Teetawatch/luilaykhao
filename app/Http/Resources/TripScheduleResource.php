<?php

namespace App\Http\Resources;

use App\Models\BookingPassenger;
use App\Models\TripSchedule;
use App\Support\PaymentQuote;
use App\Support\TranslationStore;
use App\Support\TripLodgingPlan;
use App\Support\TripWaterPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Illuminate\Support\Str;

class TripScheduleResource extends JsonResource
{
    /** ซ้อนอยู่ใต้ TripResource ของทริปเดียวกันแล้ว — ผู้อ่านมีทริปแม่อยู่ในมือ */
    protected bool $withoutTrip = false;

    public function withoutTrip(): static
    {
        $this->withoutTrip = true;

        return $this;
    }

    /** รายการรอบยาว ๆ (หน้าแอดมิน) — ทริปที่แนบมาไม่ต้องพกเนื้อหายาว ดู TripResource::brief() */
    protected bool $briefTrip = false;

    public function briefTrip(bool $brief = true): static
    {
        $this->briefTrip = $brief;

        return $this;
    }

    /**
     * ส่งเบอร์คนขับในบล็อก vehicle — ปิดเป็นค่าเริ่มต้นเพราะรอบส่วนใหญ่ออกทาง
     * endpoint สาธารณะ (trips/{slug}, trips/{slug}/schedules, schedules/{id})
     * เปิดเฉพาะใบจองของลูกค้าเอง (BookingResource) และหน้าแอดมิน
     */
    protected bool $withDriverContact = false;

    public function withDriverContact(bool $on = true): static
    {
        $this->withDriverContact = $on;

        return $this;
    }

    /**
     * นำเสนอชื่อผู้ร่วมเดินทางแบบสั้น: ชื่อเล่นถ้ามี ไม่งั้นใช้ชื่อต้นคำเดียว
     * เพื่อไม่เปิดเผยชื่อ-นามสกุลเต็มของลูกค้าคนอื่นในรอบ
     */
    protected function travelerDisplayName(BookingPassenger $passenger): string
    {
        $nickname = trim((string) $passenger->nickname);
        if ($nickname !== '') {
            return $nickname;
        }

        return Str::of((string) $passenger->name)->trim()->explode(' ')->first() ?: 'ผู้ร่วมเดินทาง';
    }

    public function toArray(Request $request): array
    {
        // ผ่อนชำระคิดอัตโนมัติจากวันเดินทาง ไม่มีค่าที่ตั้งไว้ที่รอบให้อ่านอีกแล้ว
        // คอลัมน์ installment_* ยังอยู่เพื่อการจองเก่า แต่ไม่ใช่แหล่งความจริงแล้ว
        $installmentCount = PaymentQuote::maxInstallmentCount($this->resource);

        // แคมเปญวันพิเศษที่ลดราคารอบนี้อยู่ — null เมื่อไม่มีแคมเปญ ทริปถูกยกเว้น
        // หรือรอบนี้ขายไม่ได้แล้ว (ปิด/เต็ม/ออกเดินทางไปแล้ว)
        $campaign = $this->saleCampaign();

        // หน้าอังกฤษ: คำแปลของรอบ + จุดรับ + ตัวเลือกรถ ทีเดียว (หน้าไทยไม่ทำอะไร)
        app(TranslationStore::class)->primeTree($this->resource);

        return [
            'id' => $this->id,
            'trip_id' => $this->trip_id,
            'trip' => $this->withoutTrip
                ? new MissingValue
                : (new TripResource($this->whenLoaded('trip')))->brief($this->briefTrip),
            'departure_date' => $this->departure_date?->toDateString(),
            // เวลาออกเดินทางจริง (เวลาท้องถิ่นไทย ไม่แปลง timezone) — อาจอยู่ก่อน
            // departure_date เช่น รถออกคืนวันศุกร์ 23:30 สำหรับทริปวันเสาร์
            'departs_at' => $this->departs_at?->format('Y-m-d H:i:s'),
            // รถออกคืนก่อนวันทริป — หน้าจอต้องพูดวันขึ้นรถจริงออกมาเป็นบรรทัดของ
            // ตัวเอง ไม่งั้นคนอ่านช่วงวันทริปแล้วมาผิดวันเต็ม ๆ (null = ออกวันทริป)
            'departs_before_trip_day' => $this->departsBeforeTripDay(),
            // รถออกไปแล้ว (ถึง departs_at หรือต้นวันเดินทางเมื่อไม่ได้ตั้งเวลา) —
            // แอป/เว็บปิดการจองรอบนี้ทันที ไม่ต้องรอให้วันเดินทางผ่านไป
            'has_departed' => $this->hasDeparted(),
            'early_departure_label' => $this->earlyDepartureLabelThai(),
            'return_date' => $this->return_date?->toDateString(),
            // เวลากลับถึงโดยประมาณ "13:30" (เวลาไทย) + ช่วงเวลารอบ "05:30–13:30"
            // สำหรับทัวร์ครึ่งวันที่มีหลายรอบในวันเดียว — null เมื่อไม่ได้ตั้งเวลาออก
            'return_time' => $this->return_time,
            'time_label' => $this->timeRangeLabel(),
            // น้ำดื่มเฉพาะรอบนี้ (ฟอร์มแอดมิน) — null = ใช้ค่าของทริป
            'water_plan' => TripWaterPlan::normalize($this->water_plan),
            // น้ำดื่มที่ลูกค้ารอบนี้ได้จริง (ของรอบ > ของทริป) — ไม่มีคีย์นี้เมื่อรอบไม่ได้
            // ตั้งเองและไม่ได้โหลดทริปมา ผู้อ่านถอยไปใช้ `trip.water` ห้ามสั่งโหลดทริปที่นี่
            // (รายการรอบยาว ๆ จะยิง query ทีละแถว)
            'water' => $this->when(
                $this->resource->hasOwnWaterPlan() || $this->resource->relationLoaded('trip'),
                fn () => $this->resource->water(),
            ),
            // ที่พักรายคืน — กติกาเดียวกับน้ำดื่มข้างบน (ถอยไปใช้ `trip.lodging`)
            'lodging_plan' => TripLodgingPlan::normalize($this->lodging_plan),
            'lodging' => $this->when(
                $this->resource->hasOwnLodgingPlan() || $this->resource->relationLoaded('trip'),
                fn () => $this->resource->lodging(),
            ),
            'review_available_at' => ($this->return_date || $this->departure_date)
                ? $this->reviewAvailableAt()->toISOString()
                : null,
            'total_seats' => $this->total_seats,
            'booked_seats' => $this->booked_seats,
            'available_seats' => $this->available_seats,
            // ที่นั่งที่จองได้จริงตอนนี้ = ว่างทั้งหมด − ที่กันไว้ให้คิวรอที่ได้รับสิทธิ์
            // (เท่ากับ available_seats เสมอถ้าไม่มีใครถือสิทธิ์อยู่) UI ควรอ่านค่านี้
            // เพื่อไม่ให้ลูกค้ากดจนถึงขั้นตอนสุดท้ายแล้วค่อยถูกปฏิเสธ
            'bookable_seats' => $this->bookable_seats,
            'held_seats' => $this->totalHeldSeats(),
            // ระบบสถานะการันตีออกเดินทาง — waiting / almost_ready / guaranteed
            // (null สำหรับทริปเหมาคัน) พร้อมเกณฑ์ที่นั่งเพื่อให้แอปเรนเดอร์
            // "ขาดอีก X ที่นั่ง" ได้เองโดยไม่ต้อง hardcode
            'departure_status' => $this->departureStatus(),
            'seats_to_guarantee' => $this->seatsToGuarantee(),
            'guarantee_min_seats' => $this->guaranteeThreshold(),
            // ขั้นต่ำที่ตั้งเฉพาะรอบนี้ (null = ใช้ค่ากลาง) — ฟอร์มแอดมินอ่านกลับ
            'min_seats' => $this->min_seats,
            'almost_ready_min_seats' => TripSchedule::ALMOST_READY_MIN_SEATS,
            'active_bookings_count' => $this->when(
                isset($this->active_bookings_count),
                fn () => (int) $this->active_bookings_count
            ),
            'assigned_staff_count' => $this->when(
                isset($this->assigned_staff_count),
                fn () => (int) $this->assigned_staff_count
            ),
            'photos_count' => $this->when(
                isset($this->photos_count),
                fn () => (int) $this->photos_count
            ),
            // มีลิงก์อัลบั้มสาธารณะเปิดอยู่หรือไม่ — เฉพาะฝั่งแอดมินเท่านั้น
            // (ส่งแค่สถานะ ไม่ส่งตัว token)
            'photos_shared' => $this->when(
                (bool) $request->user()?->hasAnyRole(['admin', 'operator']),
                fn () => filled($this->photo_token)
            ),
            'transport_type' => $this->transport_type,
            // รอบที่บินไปไม่มีผังที่นั่งให้เลือก — สายการบินจัดที่นั่งเอง แล้วทีมงาน
            // ค่อยกรอกเลขที่นั่งจริงกลับเข้าการจอง
            'allows_seat_selection' => $this->allowsSeatSelection(),
            // รอบที่บินไปไม่มีจุดขึ้นรถ — จุดนัดพบที่สนามบิน + ขาบินคือสิ่งที่มาแทน
            // ส่งเป็นก้อนเดียวเพื่อให้ client เช็คที่เดียวว่ามีข้อมูลนี้ไหม
            'flight_plan' => $this->when(
                $this->isFlight(),
                fn () => $this->resource->flightPlan(),
            ),
            'vehicle' => (new VehicleResource($this->whenLoaded('vehicle')))->withDriverContact($this->withDriverContact),
            'status' => $this->status,
            // เวลาที่ "ผู้ชมคนนี้" เริ่มจองได้ (สมาชิกระดับสูงได้ก่อนตามชั่วโมงของระดับ)
            // แอปใช้ปิดปุ่มจองไว้จนถึงเวลา ไม่งั้นลูกค้ากรอกฟอร์มจนจบแล้วค่อยโดน
            // BookingService ปฏิเสธ — null = เปิดจองแล้ว/ไม่ได้ตั้งเวลา
            // ใช้ guard sanctum ตรง ๆ เพราะ endpoint รายการรอบเป็น route สาธารณะ
            'booking_opens_at' => $this->booking_opens_at
                ? $this->bookingOpensAtFor($request->user('sanctum')?->id)?->toISOString()
                : null,
            // ยกเลิกเพราะเหตุสุดวิสัย — ลูกค้าในรอบได้สิทธิ์เลือกรอบใหม่ (ForceMajeureService)
            'force_majeure_at' => $this->force_majeure_at?->toISOString(),
            'force_majeure_reason' => $this->resource->tr('force_majeure_reason'),
            // force_majeure | underfilled (ยกเลิกเพราะผู้ร่วมทริปไม่ครบ)
            'postpone_kind' => $this->force_majeure_at ? ($this->postpone_kind ?: 'force_majeure') : null,
            'price' => $this->effective_price,
            // Pre-discount price (struck through in the UI) and the live flash-sale
            // block, present only when the admin has enabled a flash sale.
            'original_price' => $this->original_price,
            'flash_sale' => $this->when(
                (bool) $this->flash_sale_enabled,
                fn () => [
                    'active' => $this->flashSaleActive(),
                    // Waiting for its scheduled start; the customer UI keys off
                    // `active`, so an upcoming sale renders as the normal price.
                    'upcoming' => $this->flashSaleUpcoming(),
                    'price' => (float) $this->flash_sale_price,
                    'starts_at' => $this->flash_sale_starts_at?->toISOString(),
                    'ends_at' => $this->flash_sale_ends_at?->toISOString(),
                    'discount_percent' => $this->original_price > 0
                        ? (int) round(($this->original_price - (float) $this->flash_sale_price) / $this->original_price * 100)
                        : 0,
                ]
            ),
            // แคมเปญวันพิเศษ (9.9/10.10) ที่กำลังลดราคารอบนี้อยู่ — ไม่มีคีย์นี้
            // แปลว่ารอบนี้ขายราคาปกติ ไคลเอนต์เช็คที่เดียวว่าจะติดป้ายไหม
            'campaign' => $this->when(
                $campaign !== null,
                fn () => [
                    'id' => $campaign->id,
                    'name' => $campaign->tr('name'),
                    'badge_label' => $campaign->tr('badge_label'),
                    'tagline' => $campaign->tr('tagline'),
                    'discount_label' => $campaign->discountLabel(),
                    'theme_color' => $campaign->theme_color,
                    'ends_at' => $campaign->ends_at?->toISOString(),
                ],
            ),
            'installment_enabled' => $installmentCount >= 2,
            'installment_count' => $installmentCount,
            'installment_interval_days' => PaymentQuote::installmentIntervalDays($this->resource, $installmentCount),
            'installment_lead_days' => PaymentQuote::INSTALLMENT_LEAD_DAYS,
            // วันที่งวดสุดท้ายครบกำหนด = วันเดินทาง - lead — หน้าจอที่มีแค่รอบ (ยังไม่มีการจอง)
            // ใช้ค่านี้กระจายงวดเองให้ตรงกับที่เซิร์ฟเวอร์จะตั้งจริง
            'installment_final_due_date' => $installmentCount >= 2
                ? PaymentQuote::installmentDueDates($this->resource, $installmentCount)[$installmentCount - 1]
                : null,
            'deposit_enabled' => (bool) $this->deposit_enabled,
            'deposit_type' => $this->deposit_type,
            'deposit_amount' => $this->deposit_amount,
            'deposit_percent' => $this->deposit_percent,
            'join_trip_enabled' => (bool) $this->join_trip_enabled,
            'join_trip_price' => $this->effective_join_trip_price,
            // ราคาจอยก่อนหักแคมเปญ ไว้ขีดฆ่าให้เห็นว่าลดจากเท่าไหร่
            'join_trip_original_price' => $this->join_trip_price !== null ? (float) $this->join_trip_price : null,
            // โควตาจอยทริปแยกจากที่นั่งบนรถคนละกอง — join_trip_seats = null
            // แปลว่าแอดมินไม่ได้กำหนดเพดาน (รับได้ไม่จำกัด) UI ต้องเช็ค null
            // ก่อนจะขึ้นข้อความ "ว่าง N ที่"
            'join_trip_seats' => $this->join_trip_seats,
            'join_trip_booked_seats' => (int) $this->join_trip_booked_seats,
            'join_trip_available_seats' => $this->join_trip_available_seats,
            'is_charter' => (bool) $this->is_charter,
            // ทัวร์ส่วนตัวของผู้ใช้คนนี้ — รอบเหมาที่จองได้ (หน้าจองไม่ต้องกันออกเหมือนรอบเหมาทั่วไป)
            'is_private' => $this->private_user_id !== null,
            // ยังไม่มีการจอง = กันคิวไว้ถึงเวลานี้ แล้วระบบคืนคิว (หน้ารอบของแอดมินบอกสถานะ)
            'private_hold_until' => $this->private_hold_until?->toISOString(),
            'weather' => $this->when(
                isset($this->weather_forecast),
                fn () => $this->weather_forecast
            ),
            // อากาศทุกวันของทริปต่างประเทศ — แนบเฉพาะใบจองของลูกค้า
            'weather_days' => $this->when(
                isset($this->trip_weather),
                fn () => $this->trip_weather
            ),
            // ตำแหน่งคันในขบวน — แนบเฉพาะหน้ารายละเอียดใบจอง (BookingController::show)
            'convoy' => $this->when(
                isset($this->convoy_card),
                fn () => $this->convoy_card
            ),
            // ผู้ร่วมเดินทางทั้งหมดในรอบนี้ (ทุกการจองที่ยัง active) — ใช้แสดง
            // อวาตาร์ผู้ร่วมทริปบนการ์ดการจอง เปิดเผยเฉพาะชื่อเล่น/ชื่อต้นเพื่อความเป็นส่วนตัว
            'travelers' => $this->when(
                $this->relationLoaded('bookings'),
                fn () => $this->bookings
                    ->flatMap(fn ($booking) => $booking->relationLoaded('passengers')
                        ? $booking->passengers->map(fn ($p) => [
                            'name' => $this->travelerDisplayName($p),
                            'is_self' => $request->user() !== null
                                && $booking->user_id === $request->user()->id,
                        ])
                        : [])
                    ->values()
            ),
            // ตัวเลือกยานพาหนะของรอบ (รถบัส / รถตู้) พร้อมส่วนต่างราคาต่อคน —
            // มีมากกว่าหนึ่งรายการเมื่อไหร่ หน้าจองต้องให้ลูกค้าเลือกก่อนไปต่อ
            'vehicle_options' => $this->whenLoaded(
                'vehicleOptions',
                fn () => $this->vehicleOptions
                    ->where('is_active', true)
                    ->values()
                    ->map(fn ($option) => (new ScheduleVehicleOptionResource($option))
                        ->forSchedule($this->resource)
                        ->toArray($request))
            ),
            'offers_vehicle_choice' => $this->when(
                $this->relationLoaded('vehicleOptions'),
                fn () => $this->offersVehicleChoice()
            ),
            // กลุ่มตัวเลือกที่ผู้เดินทางแต่ละคนต้องเลือก (ตั๋วเครื่องบิน / เอทีวี) — ราคาบวก
            // เพิ่มต่อคน หลังทับค่าเฉพาะรอบแล้ว · ว่าง = ทริปนี้ไม่มีอะไรให้เลือก
            'option_groups' => $this->when(
                $this->resource->optionGroups !== null,
                fn () => $this->resource->optionGroups
            ),
            'has_trip_options' => $this->when($this->resource->tripHasOptions !== null, fn () => $this->resource->tripHasOptions),
            // ผูกรอบกลับเข้าไปในแต่ละจุดขึ้นรถก่อน เพื่อให้ราคาหลังหักแคมเปญ
            // คิดได้โดยไม่ต้องยิง query ถามรอบซ้ำทีละจุด
            'pickup_points' => $this->whenLoaded(
                'pickupPoints',
                fn () => SchedulePickupPointResource::collection(
                    $this->pickupPoints->each(fn ($point) => $point->setRelation('schedule', $this->resource))
                ),
            ),
            // เส้นทางเดินรถที่แอดมินวาดเอง (จุดดิบสำหรับ editor; ลูกค้าได้ polyline
            // ที่ encode แล้วผ่าน /schedules/{id}/route อยู่แล้ว จึงไม่ใช่ความลับ)
            'custom_route' => $this->custom_route,
            'waitlist_count' => $this->when(
                isset($this->waitlist_count),
                fn () => (int) $this->waitlist_count
            ),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
