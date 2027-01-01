<?php

namespace App\Models;

use App\Jobs\NotifyTripCrewAssignedJob;
use App\Jobs\SendDriverAssignmentPushJob;
use App\Models\Concerns\HasContentTranslations;
use App\Services\SaleCampaignService;
use App\Support\AppLocale;
use App\Support\FlightPlan;
use App\Support\LoyaltyTier;
use App\Support\SeatLayoutFactory;
use App\Support\SiteSettings;
use App\Support\ThaiDate;
use App\Support\TripLodgingPlan;
use App\Support\TripWaterPlan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class TripSchedule extends Model
{
    use HasContentTranslations, HasFactory;

    /** ช่องที่ระบบแปลให้ลูกค้าต่างชาติ (ดู ContentTranslationService) */
    protected array $translatableContent = ['meeting_point', 'baggage_allowance', 'force_majeure_reason', 'water_plan', 'lodging_plan'];

    public const ACTIVE_BOOKING_STATUSES = ['pending', 'confirmed'];

    /**
     * พาหนะที่รับได้ — ค่านี้คือแหล่งเดียวที่ validation ทุกที่อ้างถึง
     * (คอลัมน์ในฐานข้อมูลเป็น VARCHAR แล้ว ไม่ได้บังคับค่าให้)
     */
    public const TRANSPORT_TYPES = ['van', 'boat', 'bus', 'flight'];

    public const TRANSPORT_FLIGHT = 'flight';

    /**
     * พาหนะ → วิธีไปที่ลูกค้าเข้าใจ (รถตู้กับรถบัสคือ "นั่งรถไป" เหมือนกัน)
     * ลำดับในนี้คือลำดับที่ป้ายเรียง: รถ เรือ เครื่องบิน
     */
    public const TRAVEL_MODES = [
        'road' => ['van', 'bus'],
        'boat' => ['boat'],
        'air' => [self::TRANSPORT_FLIGHT],
    ];

    /** ตัวกรอง "นั่งรถ / เครื่องบิน" ของทริปต่างประเทศ — เรือนับเป็นฝั่งที่ไม่ต้องบิน */
    public const TRAVEL_FILTERS = [
        'road' => ['van', 'bus', 'boat'],
        'air' => [self::TRANSPORT_FLIGHT],
    ];

    public const REVIEW_AVAILABLE_TIMEZONE = 'Asia/Bangkok';

    /** นาฬิกาที่ใช้ตัดสินว่ารถออกไปแล้วหรือยัง (ดู hasDeparted()) */
    public const BOOKING_TIMEZONE = 'Asia/Bangkok';

    /**
     * ระบบสถานะการันตีออกเดินทาง (Trip Status) — จำนวนที่นั่งที่จองแล้วเป็นตัวกำหนด
     * ว่ารอบนี้จะได้ออกเดินทางแน่นอนหรือยัง (สอดคล้องกับ MIN_SEATS ใน
     * SendUnderfilledTripWarningsJob):
     *   1-4  → waiting       🔴 ยังขาดเพื่อนร่วมทาง
     *   5-7  → almost_ready  🟡 ขาดอีกนิดเดียว รถตู้ออกชัวร์
     *   8+   → guaranteed    🟢 คอนเฟิร์มรถออกแน่นอน 100%
     *
     * ค่านี้เป็นค่าตั้งต้น — แอดมินปรับได้ที่หน้าตั้งค่าระบบ ใช้ผ่าน
     * [guaranteeMinSeats()] เสมอ อย่าอ่าน const ตรง ๆ
     */
    public const GUARANTEE_MIN_SEATS = 8;

    public const ALMOST_READY_MIN_SEATS = 5;

    public const STATUS_WAITING = 'waiting';

    public const STATUS_ALMOST_READY = 'almost_ready';

    public const STATUS_GUARANTEED = 'guaranteed';

    /**
     * เอกสารแนบ · พาสปอร์ต · เซ็นแบบฟอร์มอุทยาน ต้องเสร็จกี่วันก่อนวันเดินทาง (เจ้าของกำหนด
     * 2026-12-01) — แบบฟอร์มที่อุทยานปิดรับเร็วกว่านี้ใช้ของอุทยาน ดู PermitForm::signDueDays()
     */
    public const PAPERWORK_DUE_DAYS_BEFORE = 7;

    protected $table = 'trip_schedules';

    /**
     * Mirror the DB column default in-memory so a just-created schedule reports
     * 'open' even when the caller omits `status`. The observer that fires the
     * "new round" alert/broadcast reads `status` off the fresh instance.
     */
    protected $attributes = [
        'status' => 'open',
        // รอบที่เพิ่งสร้างต้องรายงาน 0 ไม่ใช่ null — หน้าอัลบั้มเอาไปแสดงตรง ๆ
        'photo_views_count' => 0,
    ];

    /**
     * กลุ่มตัวเลือกของรอบนี้พร้อมราคาและจำนวนที่เหลือ — null = ยังไม่ได้ถาม
     * (TripOptionService::attach เป็นคนใส่ ไม่ใช่คอลัมน์)
     *
     * @var list<array<string, mixed>>|null
     */
    public ?array $optionGroups = null;

    /** ทริปมีตัวเลือกไหม แม้รอบนี้จะปิดทุกข้อ — ปุ่มตั้งค่าในหน้ารอบของแอดมิน */
    public ?bool $tripHasOptions = null;

    protected $fillable = [
        'trip_id', 'departure_date', 'departs_at', 'return_date', 'return_time',
        'total_seats', 'booked_seats', 'min_seats', 'transport_type',
        'vehicle_id', 'status', 'booking_opens_at', 'price_override',
        'flash_sale_enabled', 'flash_sale_starts_at', 'flash_sale_price', 'flash_sale_ends_at',
        // เลิกใช้แล้ว: แผนผ่อนชำระคิดจากวันเดินทางที่ PaymentQuote ไม่มีใครเขียนสามคอลัมน์นี้
        // อีกแล้ว เหลือไว้เพื่อการจองเก่าที่อ้างอิงค่าตอนนั้น
        'installment_enabled', 'installment_count', 'installment_interval_days',
        'deposit_enabled', 'deposit_type', 'deposit_amount', 'deposit_percent',
        'join_trip_enabled', 'join_trip_price', 'join_trip_seats', 'join_trip_booked_seats',
        'is_charter', 'private_user_id', 'private_hold_until', 'photo_token', 'custom_route',
        // รอบที่บินไป — จุดนัดพบที่สนามบิน + ขาบิน + น้ำหนักกระเป๋า
        'meeting_point', 'meeting_map_url', 'meeting_time', 'baggage_allowance', 'flights',
        // โรงแรม + กรมธรรม์ของรอบ เห็นเฉพาะคนในรอบ (TravelHelpService) ห้ามใส่ใน resource สาธารณะ
        'travel_info',
        // งบค่าใช้จ่ายที่ตั้งไว้ต่อรอบ (การปิดงบไม่ mass-assign — ผ่าน ScheduleFinanceService)
        'finance_budget',
        // ลำดับคันในขบวน (ทริปเดียวกันวันเดียวกันหลายคัน) ดู ConvoyService
        'convoy_order',
        // น้ำดื่มเฉพาะรอบนี้ — null = ใช้ของทริป ดู waterPlan()
        'water_plan',
        // ที่พักเฉพาะรอบนี้ — null = ใช้ของทริป ดู lodging()
        'lodging_plan',
    ];

    protected function casts(): array
    {
        return [
            'departure_date' => 'date',
            'departs_at' => 'datetime',
            'booking_opens_at' => 'datetime',
            'return_date' => 'date',
            'total_seats' => 'integer',
            'booked_seats' => 'integer',
            'min_seats' => 'integer',
            'price_override' => 'decimal:2',
            'flash_sale_enabled' => 'boolean',
            'flash_sale_starts_at' => 'datetime',
            'flash_sale_price' => 'decimal:2',
            'flash_sale_ends_at' => 'datetime',
            'installment_enabled' => 'boolean',
            'installment_count' => 'integer',
            'installment_interval_days' => 'integer',
            'deposit_enabled' => 'boolean',
            'deposit_amount' => 'decimal:2',
            'deposit_percent' => 'integer',
            'join_trip_enabled' => 'boolean',
            'join_trip_price' => 'decimal:2',
            'join_trip_seats' => 'integer',
            'join_trip_booked_seats' => 'integer',
            'is_charter' => 'boolean',
            'private_user_id' => 'integer',
            'private_hold_until' => 'datetime',
            'driver_pin_cleared_at' => 'datetime',
            'rally_nudged_at' => 'datetime',
            'custom_route' => 'array',
            'flights' => 'array',
            'flight_status' => 'array',
            'travel_info' => 'encrypted:array',
            'finance_closed_at' => 'datetime',
            'finance_budget' => 'decimal:2',
            'photo_views_count' => 'integer',
            'convoy_order' => 'integer',
            'convoy_covered' => 'boolean',
            'shopping_seeded_at' => 'datetime',
            'force_majeure_at' => 'datetime',
            'departure_confirmed_at' => 'datetime',
            // ปุ่ม "ออกรถ" / "รับครบ" ของสตาฟ — ดู PickupRunService
            'pickup_run_started_at' => 'datetime',
            'pickup_run_finished_at' => 'datetime',
            'water_plan' => 'array',
            'lodging_plan' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // ทัวร์ส่วนตัวเป็นรอบเหมาเสมอ — ปลดเป็นรอบปกติ = คนอื่นเห็นและจองแทรกกลุ่มส่วนตัวได้
        static::saving(function (self $schedule) {
            if ($schedule->private_user_id !== null) {
                $schedule->is_charter = true;
            }

            // ทุกขาบินต้องมี id — สถานะไฟลต์ที่สตาฟแจ้งเกาะอยู่กับ id นี้ (FlightPlan)
            if ($schedule->isDirty('flights')) {
                $schedule->flights = FlightPlan::normalize(
                    $schedule->flights,
                    is_array($previous = $schedule->getOriginal('flights')) ? $previous : null,
                );
            }
        });

        // Notify the vehicle's driver when a vehicle is assigned to this round
        // (drivers are linked via the vehicle, not the staff pivot, so the
        // staff-assignment push never reaches them).
        static::saved(function (self $schedule) {
            if ($schedule->wasChanged('vehicle_id') && $schedule->vehicle_id) {
                // afterCommit — การเปลี่ยนรถที่ถูกย้อน (เช่น ผังใหม่ทำให้ที่นั่งหลุด
                // ดู SeatLayoutGuard) ต้องไม่ส่งข่าวว่าได้รถคันใหม่แล้ว
                SendDriverAssignmentPushJob::dispatch(
                    $schedule->id,
                    (int) $schedule->vehicle_id,
                )->afterCommit();

                // ลูกค้าก็ต้องรู้ด้วย — "ทะเบียนรถอะไร เบอร์คนขับ" คือคำถามยอดฮิต
                // ในห้องแชท และก่อนหน้านี้ไม่มีอะไรบอกเขาว่าข้อมูลมาแล้ว
                NotifyTripCrewAssignedJob::dispatch(
                    $schedule->id,
                    NotifyTripCrewAssignedJob::KIND_VEHICLE,
                )->afterCommit();
            }
        });
    }

    /**
     * วันสุดท้ายของรอบที่ควรส่งเอกสารแนบ/พาสปอร์ต (วันไทย) — ลูกค้าแต่ละใบใช้
     * Booking::paperworkDueDate() (คนที่จองหลังพ้นวันนี้ได้เวลาเพิ่ม) ไม่ได้ปิดรับ:
     * เลยกำหนดแล้วก็ยังแนบได้จนถึงวันเดินทาง
     */
    public function paperworkDueDate(): ?CarbonImmutable
    {
        if (! $this->departure_date) {
            return null;
        }

        return CarbonImmutable::parse($this->departure_date->toDateString(), self::BOOKING_TIMEZONE)
            ->subDays(self::PAPERWORK_DUE_DAYS_BEFORE);
    }

    /**
     * วัน-เวลาออกเดินทางจริง — ใช้ departs_at ถ้ากำหนดไว้ (เช่น รถออกคืนก่อนวันทริป)
     * ไม่งั้น fallback เป็นต้นวันของ departure_date
     */
    public function effectiveDepartsAt(): ?Carbon
    {
        if ($this->departs_at) {
            return $this->departs_at->copy();
        }

        return $this->departure_date?->copy()->startOfDay();
    }

    /**
     * วันที่ของการออกเดินทางจริง (ไม่รวมเวลา) — ฐานคำนวณเส้นตายแก้ไข/เลื่อนการจอง
     */
    public function effectiveDepartureDate(): ?Carbon
    {
        return $this->effectiveDepartsAt()?->startOfDay();
    }

    /**
     * รถออกไปแล้วหรือยัง — ถึงเวลา departs_at แล้ว หรือ (ไม่ได้ตั้งเวลาออก) ถึงต้นวัน
     * departure_date แล้ว รอบที่ออกไปแล้วปิดรับจองทันที ไม่ใช่รอจนหมดวันเดินทาง
     *
     * departs_at เก็บเวลาไทยในคอลัมน์ชนิด UTC จึงเทียบกับนาฬิกาไทยแบบตัวเลขตรง ๆ
     * ห้ามใช้ isPast()/isFuture() ที่เทียบกับ now() (UTC) — จะช้าไป 7 ชั่วโมง
     * กฎเดียวกับ scopeNotDeparted() และ `has_departed` ที่แอป/เว็บใช้
     */
    public function hasDeparted(): bool
    {
        $now = now(self::BOOKING_TIMEZONE);

        if ($this->departs_at) {
            return $this->departs_at->format('Y-m-d H:i:s') <= $now->format('Y-m-d H:i:s');
        }

        return $this->departure_date !== null
            && $this->departure_date->toDateString() <= $now->toDateString();
    }

    /**
     * Scope: รอบที่รถยังไม่ออก — ตัวกรองของทุกหน้าที่ลูกค้าเลือกรอบไปจอง
     * (เงื่อนไขเดียวกับ hasDeparted() ในรูป SQL)
     */
    public function scopeNotDeparted($query)
    {
        $now = now(self::BOOKING_TIMEZONE);

        return $query->where(function ($q) use ($now) {
            $q->where(fn ($q) => $q->whereNotNull('departs_at')
                ->where('departs_at', '>', $now->format('Y-m-d H:i:s')))
                ->orWhere(fn ($q) => $q->whereNull('departs_at')
                    ->whereDate('departure_date', '>', $now->toDateString()));
        });
    }

    /**
     * รอบนี้ "ออกก่อนวันทริป" ไหม — รถหลายรอบออกคืนก่อนเพื่อไปถึงตีนเขาตอนเช้า
     *
     * ลูกค้าที่อ่านแค่ช่วงวันเดินทางจะมาผิดวันเต็ม ๆ หน้าไหนที่พิมพ์วันออกเดินทาง
     * ให้ลูกค้าอ่านจึงต้องถามตัวนี้ก่อน แล้วพูดวัน-เวลาที่ออกจริงออกมาตรง ๆ
     *
     * เทียบกันเป็น "วัน" ไม่ใช่เวลา — departs_at เก็บเวลาไทยในคอลัมน์ชนิด UTC
     * การเทียบตรง ๆ จะเพี้ยนไป 7 ชั่วโมง (กฎเดียวกับ acceptsNewCustomers())
     */
    public function departsBeforeTripDay(): bool
    {
        return $this->departs_at !== null
            && $this->departure_date !== null
            && $this->departs_at->toDateString() < $this->departure_date->toDateString();
    }

    /** ออกก่อนวันทริปกี่วัน — 0 เมื่อออกวันเดียวกับวันทริป */
    public function daysDepartingEarly(): int
    {
        if (! $this->departsBeforeTripDay()) {
            return 0;
        }

        return (int) $this->departs_at->copy()->startOfDay()
            ->diffInDays($this->departure_date->copy()->startOfDay());
    }

    /**
     * บรรทัด "ขึ้นรถวันไหน" ของรอบที่ออกก่อนวันทริป — null เมื่อออกวันเดียวกับวันทริป
     *
     * เช่น "ขึ้นรถ ศุกร์ที่ 4 กันยายน 2569 เวลา 20:00 น. — รถออกก่อนวันทริป 1 วัน"
     * เขียนวันให้เต็มพร้อมชื่อวัน ไม่ใช่แค่เวลา — คนที่มาผิดวันคือคนที่อ่านเจอแค่
     * "20:00 น." แล้วเติมวันที่ของทริปให้เอง ส่งไปทั้ง API ให้หน้าจอที่ไม่มี
     * ตัวช่วยวันที่ไทย (LIFF) พิมพ์ตามได้เลย ไม่ต้องคิดวันเอง
     */
    public function earlyDepartureLabelThai(): ?string
    {
        if (! $this->departsBeforeTripDay()) {
            return null;
        }

        $departsAt = $this->departs_at;

        return 'ขึ้นรถ '.$departsAt->locale('th')->isoFormat('dddd').'ที่ '.ThaiDate::full($departsAt)
            .' เวลา '.$departsAt->format('H:i').' น. — รถออกก่อนวันทริป '.$this->daysDepartingEarly().' วัน';
    }

    /**
     * ข้อความวันเดินทางภาษาไทย เช่น "12 มิถุนายน 2026 เวลา 23:30 น."
     * ถ้าไม่ได้กำหนดเวลาออกรถ จะแสดงเฉพาะวันทริป
     */
    /**
     * วันเดินทางตามภาษาของข้อความ (อีเมล/push ถึงลูกค้า) — ไทยได้ข้อความเดิม
     * ของ departureLabelThai() ทุกตัวอักษร
     */
    public function departureLabel(): string
    {
        if (! AppLocale::isForeign()) {
            return $this->departureLabelThai();
        }

        if (! $this->departs_at) {
            return AppLocale::fullDate($this->departure_date);
        }

        // อังกฤษ "12 June 2026 at 23:30" · จีน "2026年6月12日 23:30"
        return AppLocale::fullDate($this->departs_at)
            .(AppLocale::isChinese() ? ' ' : ' at ')
            .$this->departs_at->format('H:i');
    }

    /** ช่วงวันเดินทางตามภาษาของข้อความ */
    public function dateRangeLabel(): string
    {
        return AppLocale::dateRange($this->departure_date, $this->return_date);
    }

    public function departureLabelThai(): string
    {
        if ($this->departs_at) {
            return ThaiDate::full($this->departs_at).' เวลา '.$this->departs_at->format('H:i').' น.';
        }

        return ThaiDate::full($this->departure_date);
    }

    /**
     * รอบนี้ยังรับคนใหม่ได้ไหม — ใช้กับลิงก์เก็บข้อมูลลูกค้าที่แปะค้างไว้ในไบโอ
     * หรือ auto-reply ไลน์ ลิงก์เดิมถูกเปิดต่อไปเรื่อย ๆ หลังรอบเต็มหรือออกไปแล้ว
     *
     * นับ bookable_seats จึงไม่กินที่ที่กันไว้ให้คนในคิวรอที่ได้รับสิทธิ์อยู่
     * รอบเหมาคันไม่ได้ขายรายที่นั่ง — แอดมินผูกลิงก์ไว้เพื่อเก็บข้อมูลคนในกลุ่ม
     * นั้นโดยเฉพาะ จึงไม่เอาที่นั่งมาตัดสิน
     */
    public function acceptsNewCustomers(bool $joinTrip = false): bool
    {
        if ($this->status !== 'open') {
            return false;
        }

        // รถออกไปแล้ว = ปิดรับ แม้ยังอยู่ในวันเดินทาง (hasDeparted() เทียบเวลาไทยให้)
        if ($this->hasDeparted()) {
            return false;
        }

        // คนจอยไม่ได้ขึ้นรถ ที่นั่งบนรถจึงไม่ใช่คำตอบว่ารับเพิ่มได้ไหม — รอบที่รถ
        // เต็มแล้วยังขายจอยได้อยู่ ตราบใดที่โควตาจอยยังเหลือ
        if ($joinTrip) {
            return (bool) $this->join_trip_enabled && ! $this->joinTripIsFull();
        }

        return $this->is_charter || $this->bookable_seats > 0;
    }

    /** รอบนี้รับกลุ่มประเภทนี้เพิ่มได้ไหม — 'normal' หรือ 'join' */
    public function acceptsBookingType(string $type): bool
    {
        return $this->acceptsNewCustomers($type === IntakeLink::TYPE_JOIN);
    }

    /**
     * ช่วงวันเดินทางภาษาไทย เช่น "5 – 7 กันยายน 2569" — ใช้กับหน้าที่ลูกค้าอ่าน
     * แล้วต้องตอบตัวเองได้ว่า "รอบนี้คือวันไหนถึงวันไหน" ไม่ใช่แค่วันออกเดินทาง
     */
    public function dateRangeLabelThai(): string
    {
        return ThaiDate::range($this->departure_date, $this->return_date);
    }

    /**
     * ข้อความวันเดินทางแบบสั้น เช่น "12/06/2026 23:30 น." — ใช้ใน SMS
     */
    /** departureLabelShort() ตามภาษาของข้อความ (SMS ถึงลูกค้าภาษาอังกฤษ/จีน) */
    public function departureLabelShortLocalized(): string
    {
        if (! AppLocale::isForeign()) {
            return $this->departureLabelShort();
        }

        return $this->departs_at
            ? AppLocale::shortDateTime($this->departs_at)
            : AppLocale::shortDate($this->departure_date);
    }

    public function departureLabelShort(): string
    {
        if ($this->departs_at) {
            return ThaiDate::shortTime($this->departs_at).' น.';
        }

        return ThaiDate::short($this->departure_date);
    }

    /**
     * Scope: รอบที่ "ออกเดินทางจริง" ตรงกับวันที่กำหนด — เทียบ departs_at
     * ถ้ามี ไม่งั้นเทียบ departure_date (รองรับรอบที่รถออกคืนก่อนวันทริป)
     */
    public function scopeDepartingOn($query, \DateTimeInterface|string $date)
    {
        $dateString = $date instanceof \DateTimeInterface
            ? Carbon::instance($date)->toDateString()
            : Carbon::parse($date)->toDateString();

        return $query->where(function ($query) use ($dateString) {
            $query->whereDate('departs_at', $dateString)
                ->orWhere(function ($query) use ($dateString) {
                    $query->whereNull('departs_at')
                        ->whereDate('departure_date', $dateString);
                });
        });
    }

    /**
     * Scope: รอบที่มีลูกค้าเดินทางจริง — มีการจองที่ยืนยันแล้ว และในนั้นมีอย่างน้อย
     * หนึ่งคนที่ไม่ได้แจ้งว่าไม่ไป (หรือแจ้งแล้วแต่ขึ้นรถจริง)
     *
     * รอบที่เปิดไว้แต่ไม่มีใครจอง หรือทุกคนแจ้ง "ไปไม่ได้" คือรอบที่รถไม่ได้ออก —
     * งานที่ตามเรื่อง "รถออกแล้ว" ต้องไม่ดังกับรอบพวกนี้ การจองเก่าที่ไม่มีแถว
     * ผู้โดยสารนับเป็นมีคนไป เพื่อไม่ให้รอบจริงหลุดการติดตาม
     */
    public function scopeWithTravellers($query)
    {
        return $query->whereHas('bookings', fn ($booking) => $booking
            ->whereIn('status', ['confirmed', 'completed'])
            ->where(fn ($q) => $q
                ->whereHas('passengers', fn ($p) => $p
                    ->where(fn ($p2) => $p2->whereNull('not_going_at')->orWhereNotNull('checked_in_at')))
                ->orWhereDoesntHave('passengers')));
    }

    /**
     * Scope: รอบที่รถออกจริง — ถึงเกณฑ์ออกเดินทาง (จองครบขั้นต่ำ, แอดมินกด
     * "ยืนยันออกเดินทาง" หรือเป็นทริปเหมา) และยังมีลูกค้าเดินทางอยู่
     *
     * รอบที่คนไม่ครบและไม่มีใครยืนยันคือรอบที่ไม่ได้ออก งานที่ตามเรื่อง
     * "รถออกแล้ว" (ตำแหน่งรถ, แอปสตาฟเปิดแชร์เอง) ต้องไม่ดังกับรอบพวกนี้
     */
    public function scopeGoingAhead($query)
    {
        return $query->travelMessagesAllowed()->withTravellers();
    }

    /** คู่กับ scopeGoingAhead() สำหรับรอบที่โหลดมาแล้ว */
    public function goesAhead(): bool
    {
        return ! $this->holdsTravelMessages()
            && static::whereKey($this->id)->withTravellers()->exists();
    }

    /**
     * ที่นั่งขั้นต่ำฝั่งปฏิบัติการ — ต่ำกว่านี้ถือว่ารอบ "ยังไม่ครบ" (แจ้งลูกค้า,
     * ขึ้นเรดาร์รอบเสี่ยง, ระงับข้อความการเดินทาง) แอดมินปรับได้ที่หน้าตั้งค่าระบบ
     */
    public static function underfilledMinSeats(): int
    {
        return max(1, SiteSettings::int('underfilled_min_seats'));
    }

    /**
     * ขั้นต่ำของรอบนี้ฝั่งปฏิบัติการ — รอบที่ตั้ง min_seats เอง (เช่นทัวร์ครึ่งวัน
     * ออกได้ตั้งแต่ 4 คน) ใช้ค่าของรอบ ไม่งั้นค่ากลางในตั้งค่าระบบ
     * ทุกที่ที่ถามว่า "รอบนี้ครบหรือยัง" ต้องอ่านตัวนี้ ไม่ใช่ underfilledMinSeats()
     */
    public function underfilledThreshold(): int
    {
        return $this->min_seats ? max(1, (int) $this->min_seats) : self::underfilledMinSeats();
    }

    /** คู่กับ underfilledThreshold() ฝั่งป้าย "การันตีออกเดินทาง" */
    public function guaranteeThreshold(): int
    {
        return $this->min_seats ? max(1, (int) $this->min_seats) : self::guaranteeMinSeats();
    }

    /** Scope: รอบที่ที่นั่งยังไม่ถึงขั้นต่ำของตัวเอง (min_seats หรือค่ากลาง) */
    public function scopeBelowUnderfilledMinimum(Builder $query): Builder
    {
        return $query->whereRaw(
            $query->qualifyColumn('booked_seats').' < COALESCE('.$query->qualifyColumn('min_seats').', ?)',
            [self::underfilledMinSeats()],
        )
            // คันท้ายของขบวนที่คนรวมทั้งขบวนถึงขั้นต่ำแล้ว ไม่ใช่รอบคนไม่ครบ (ConvoyService::syncCoverage)
            ->where($query->qualifyColumn('convoy_covered'), false);
    }

    /** Scope: รอบที่ที่นั่งยังไม่ถึงเกณฑ์การันตีของตัวเอง (min_seats หรือค่ากลาง) */
    public function scopeBelowGuaranteeMinimum(Builder $query): Builder
    {
        return $query->whereRaw(
            $query->qualifyColumn('booked_seats').' < COALESCE('.$query->qualifyColumn('min_seats').', ?)',
            [self::guaranteeMinSeats()],
        );
    }

    /** Scope: รอบที่ที่นั่งถึงขั้นต่ำของตัวเองแล้ว */
    public function scopeMeetsUnderfilledMinimum(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereRaw(
            $q->qualifyColumn('booked_seats').' >= COALESCE('.$q->qualifyColumn('min_seats').', ?)',
            [self::underfilledMinSeats()],
        )->orWhere($q->qualifyColumn('convoy_covered'), true));
    }

    /** เวลาออก "05:30" — null เมื่อไม่ได้ตั้ง departs_at (อย่าพิมพ์เที่ยงคืนที่ระบบเติมให้) */
    public function departTimeHm(): ?string
    {
        return $this->departs_at?->format('H:i');
    }

    /** ช่วงเวลารอบ "05:30–13:30" (หรือแค่ "05:30") — null เมื่อไม่ได้ตั้งเวลาออก */
    public function timeRangeLabel(): ?string
    {
        $start = $this->departTimeHm();
        if ($start === null) {
            return null;
        }

        return $this->return_time ? $start.'–'.$this->return_time : $start;
    }

    /**
     * รอบนี้ยังไม่ครบขั้นต่ำและทีมงานยังไม่ได้ยืนยันว่าออก — ระหว่างนี้ห้ามส่งข้อความ
     * "เตรียมตัวเดินทาง" (ใบเดินทาง, SMS/push เตือนก่อนวันเดินทาง, ไทม์ไลน์ในแชท)
     * เพราะลูกค้าอ่านแล้วเข้าใจว่าทริปไปตามปกติ ทั้งที่รอบอาจไม่ได้ออก
     * ลูกค้าได้ข้อความ "คนยังไม่ครบ" แทน (SendUnderfilledTripWarningsJob)
     *
     * ครบเมื่อไหร่ หรือทีมงานกด "ยืนยันออกเดินทาง" ข้อความทั้งหมดกลับมาส่งตามปกติ
     */
    public function holdsTravelMessages(): bool
    {
        return ! $this->is_charter
            && $this->departure_confirmed_at === null
            && ! $this->convoy_covered
            && (int) $this->booked_seats < $this->underfilledThreshold();
    }

    /**
     * Scope คู่กับ holdsTravelMessages() — รอบที่ส่งข้อความการเดินทางได้
     */
    public function scopeTravelMessagesAllowed(Builder $query): Builder
    {
        return $query->where(function (Builder $query) {
            $query->where('is_charter', true)
                ->orWhereNotNull('departure_confirmed_at')
                ->orWhere(fn (Builder $query) => $query->meetsUnderfilledMinimum());
        });
    }

    /**
     * Scope: รอบที่ "กำลังเดินทางอยู่" ในวันที่กำหนด — ตั้งแต่วันออก (หรือคืนก่อน
     * หน้าถ้า departs_at ตั้งไว้) จนถึงวันกลับ ต่างจาก departingOn ที่จับเฉพาะ
     * วันออกเดินทางวันแรก ทำให้ทริปหลายวันหลุดหายไปตั้งแต่วันที่สอง
     */
    public function scopeInProgressOn($query, \DateTimeInterface|string $date)
    {
        $dateString = $date instanceof \DateTimeInterface
            ? Carbon::instance($date)->toDateString()
            : Carbon::parse($date)->toDateString();

        return $query->where(function ($query) use ($dateString) {
            // เริ่มแล้ว
            $query->where(function ($q) use ($dateString) {
                $q->whereDate('departs_at', '<=', $dateString)
                    ->orWhere(function ($q2) use ($dateString) {
                        $q2->whereNull('departs_at')
                            ->whereDate('departure_date', '<=', $dateString);
                    });
            })
                // ยังไม่จบ
                ->where(function ($q) use ($dateString) {
                    $q->whereDate('return_date', '>=', $dateString)
                        ->orWhere(function ($q2) use ($dateString) {
                            $q2->whereNull('return_date')
                                ->whereDate('departure_date', '>=', $dateString);
                        });
                });
        });
    }

    /**
     * Resolve the deposit amount for a given booking total.
     * For 'amount' type, the configured value is per-person and is multiplied by passengerCount.
     * Returns null when deposit is not enabled or amount cannot be determined.
     */
    /**
     * เวลาที่ผู้ใช้คนนี้เริ่มจองรอบนี้ได้ — null = จองได้เลย
     *
     * สมาชิกระดับสูงได้เริ่มก่อนเวลาเปิดจองสาธารณะตามชั่วโมงของระดับตัวเอง
     */
    public function bookingOpensAtFor(?int $userId): ?Carbon
    {
        if (! $this->booking_opens_at) {
            return null;
        }

        $hours = (int) LoyaltyTier::perk(
            LoyaltyAccount::tierForUser($userId),
            'early_access_hours',
        );

        return $this->booking_opens_at->copy()->subHours($hours);
    }

    /** แอดมินตั้งรอบเป็น "ปิดรับจอง" — ลูกค้าจองใหม่ไม่ได้ทุกทาง ใบจองเดิมยังจ่ายเงินได้ตามปกติ */
    public function bookingClosed(): bool
    {
        return $this->status === 'closed';
    }

    /** ข้อความเดียวที่ทุกทางใช้บอกลูกค้าว่ารอบนี้ปิดรับจอง */
    public static function bookingClosedMessage(): string
    {
        return __('รอบนี้ปิดรับจองแล้ว กรุณาเลือกรอบอื่น');
    }

    /** ผู้ใช้คนนี้จองรอบนี้ได้แล้วหรือยัง. */
    public function isBookableBy(?int $userId): bool
    {
        $opensAt = $this->bookingOpensAtFor($userId);

        return $opensAt === null || $opensAt->isPast();
    }

    /**
     * ยอดมัดจำของรอบนี้
     *
     * ระบุ $userId มาด้วยจะได้ส่วนลดมัดจำตามระดับสมาชิก — ลดเฉพาะ "ยอดที่ต้องวาง
     * ก่อน" ไม่ได้ลดราคาทริป ส่วนที่เหลือไปรวมกับยอดคงค้างตามเดิม
     */
    public function resolveDepositAmount(float $totalAmount, int $passengerCount = 1, ?int $userId = null): ?float
    {
        if (! $this->deposit_enabled) {
            return null;
        }

        if ($this->deposit_type === 'percent' && $this->deposit_percent) {
            $deposit = round($totalAmount * ((int) $this->deposit_percent) / 100, 2);
        } elseif ($this->deposit_type === 'amount' && $this->deposit_amount) {
            $deposit = round((float) $this->deposit_amount * max(1, $passengerCount), 2);
        } else {
            return null;
        }

        $discountPercent = (int) LoyaltyTier::perk(
            LoyaltyAccount::tierForUser($userId),
            'deposit_discount_percent',
        );

        if ($discountPercent > 0) {
            $deposit = round($deposit * (100 - $discountPercent) / 100, 2);
        }

        // Cap deposit at total amount, ensure positive
        $deposit = max(0.0, min($deposit, $totalAmount));

        return $deposit > 0 ? $deposit : null;
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /**
     * ค่าที่ส่งไปแปล — น้ำดื่มส่งรูปที่จัดระเบียบแล้ว (ตรงกับที่ลูกค้าเห็น)
     */
    public function translationSource(string $field): mixed
    {
        return match ($field) {
            'water_plan' => TripWaterPlan::normalize($this->water_plan),
            'lodging_plan' => TripLodgingPlan::normalize($this->lodging_plan),
            default => $this->getAttribute($field),
        };
    }

    /** รอบนี้พักคนละที่กับที่ตั้งไว้ในทริป */
    public function hasOwnLodgingPlan(): bool
    {
        return TripLodgingPlan::normalize($this->lodging_plan) !== null;
    }

    /**
     * ที่พักรายคืนของรอบนี้พร้อมวันที่จริง — ของรอบเองก่อน ไม่ตั้งไว้ใช้ของทริป
     *
     * @return array<string, mixed>|null
     */
    public function lodging(): ?array
    {
        $own = TripLodgingPlan::normalize($this->lodging_plan);

        return $own !== null
            ? TripLodgingPlan::present($this->tr('lodging_plan', $own), $this->departure_date)
            : $this->trip?->lodging($this->departure_date);
    }

    /** ที่พักเป็นข้อความหลายบรรทัด (แชท/ผู้ช่วย) — null เมื่อยังไม่ได้ระบุ */
    public function lodgingText(): ?string
    {
        $own = TripLodgingPlan::normalize($this->lodging_plan);

        return $own !== null
            ? TripLodgingPlan::text($this->tr('lodging_plan', $own), $this->departure_date)
            : $this->trip?->lodgingText($this->departure_date);
    }

    /** รอบนี้ตั้งน้ำดื่มของตัวเองไว้ (แก้ทับค่าของทริป) */
    public function hasOwnWaterPlan(): bool
    {
        return TripWaterPlan::normalize($this->water_plan) !== null;
    }

    /**
     * น้ำดื่มที่ลูกค้ารอบนี้ได้ — ของรอบเองก่อน ไม่ตั้งไว้ใช้ของทริป
     * null = ทั้งสองที่ยังไม่ได้ระบุ (หน้าจอซ่อน)
     *
     * @return array<string, mixed>|null
     */
    public function water(): ?array
    {
        $own = TripWaterPlan::normalize($this->water_plan);
        if ($own !== null) {
            return TripWaterPlan::present($this->tr('water_plan', $own));
        }

        return $this->trip?->water();
    }

    /**
     * ยอดน้ำที่สตาฟต้องแจกทั้งรอบ (ของรอบ > ของทริป) — null = ยังไม่ได้ระบุ
     *
     * @return array<string, mixed>|null
     */
    public function waterTally(int $people): ?array
    {
        $own = TripWaterPlan::normalize($this->water_plan);

        return TripWaterPlan::staffTally($own ?? $this->trip?->water_plan, $people, $own !== null);
    }

    /** น้ำดื่มเป็นข้อความหลายบรรทัด (แชท/ใบเดินทาง/ผู้ช่วย) — null เมื่อยังไม่ได้ระบุ */
    public function waterText(): ?string
    {
        $own = TripWaterPlan::normalize($this->water_plan);
        if ($own !== null) {
            return TripWaterPlan::text($this->tr('water_plan', $own));
        }

        return $this->trip?->waterText();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'schedule_id');
    }

    public function bookingSeats(): HasMany
    {
        return $this->hasMany(BookingSeat::class, 'schedule_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(ScheduleExpense::class, 'schedule_id')->orderBy('id');
    }

    public function financeAudits(): HasMany
    {
        return $this->hasMany(ScheduleExpenseAudit::class, 'schedule_id');
    }

    public function financeCloser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finance_closed_by');
    }

    /** ปิดงบไปแล้ว = ตัวเลขเงินของรอบนี้ล็อก แก้ได้เฉพาะแอดมินและต้องมีเหตุผล */
    public function financeClosed(): bool
    {
        return $this->finance_closed_at !== null;
    }

    public function pickupPoints(): HasMany
    {
        return $this->hasMany(SchedulePickupPoint::class, 'schedule_id')->orderBy('sort_order');
    }

    /**
     * ตัวเลือกยานพาหนะของรอบนี้ (รถบัส / รถตู้ / ...) — รอบที่ไม่ได้ตั้งไว้เลย
     * ทำงานเหมือนเดิมทุกอย่าง: มีพาหนะแบบเดียวคือ transport_type ของรอบ
     */
    public function vehicleOptions(): HasMany
    {
        return $this->hasMany(ScheduleVehicleOption::class, 'schedule_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function activeVehicleOptions(): HasMany
    {
        return $this->vehicleOptions()->where('is_active', true);
    }

    /**
     * คันของรอบนี้ที่ชื่อตรงกับใบจองที่ย้ายมา — ใบที่ย้ายรอบต้องเปลี่ยนไปชี้คันของ
     * รอบปลายทาง ไม่งั้นโควตาที่นั่งจะถูกนับข้ามรอบ ไม่เจอชื่อที่ตรงกันคืน null
     * (ราคายังคงเดิมตามกติกาการย้ายรอบ สำเนาบนใบจองยังอธิบายยอดเดิมได้)
     */
    public function vehicleOptionByLabel(?string $label): ?ScheduleVehicleOption
    {
        if (blank($label)) {
            return null;
        }

        return $this->activeVehicleOptions()->where('label', $label)->first();
    }

    /**
     * ลูกค้าต้องเลือกคันไหม — รอบที่มีตัวเลือกใช้งานอยู่ตั้งแต่สองแบบขึ้นไปเท่านั้น
     * (แบบเดียวไม่ใช่ตัวเลือก มันคือรถของรอบ)
     */
    public function offersVehicleChoice(): bool
    {
        if ($this->isFlight()) {
            return false;
        }

        return $this->relationLoaded('vehicleOptions')
            ? $this->vehicleOptions->where('is_active', true)->count() > 1
            : $this->activeVehicleOptions()->count() > 1;
    }

    /**
     * จุดพิกัดของเส้นทางเดินรถที่แอดมินวาดเอง (กรองเฉพาะรายการที่พิกัดใช้ได้)
     * — มีตั้งแต่ 2 จุดขึ้นไปเมื่อไหร่ เส้นนี้ override เส้นจาก Google Directions
     *
     * @return array<int, array{lat: float, lng: float}>
     */
    public function customRoutePoints(): array
    {
        $points = [];
        foreach (is_array($this->custom_route) ? $this->custom_route : [] as $point) {
            $lat = isset($point['lat']) && is_numeric($point['lat']) ? (float) $point['lat'] : null;
            $lng = isset($point['lng']) && is_numeric($point['lng']) ? (float) $point['lng'] : null;
            if ($lat !== null && $lng !== null && abs($lat) <= 90 && abs($lng) <= 180) {
                $points[] = ['lat' => $lat, 'lng' => $lng];
            }
        }

        return $points;
    }

    /**
     * ประกาศจากผู้จัดของรอบนี้ — ปักหมุดขึ้นก่อน แล้วใหม่สุดขึ้นก่อน ลำดับเดียวกับ
     * ที่ลูกค้าเห็นในแอป (AnnouncementService::list) เพื่อไม่ให้สองที่เรียงไม่ตรงกัน
     */
    public function announcements(): HasMany
    {
        return $this->hasMany(ScheduleAnnouncement::class, 'schedule_id')
            ->orderByDesc('is_pinned')
            ->orderByDesc('id');
    }

    /** ใบซื้อของของรอบ — เรียงตามลำดับที่ก๊อปมาจากทริป ของที่เพิ่มทีหลังต่อท้าย */
    public function shoppingItems(): HasMany
    {
        return $this->hasMany(ScheduleShoppingItem::class, 'schedule_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function shoppingReport(): HasOne
    {
        return $this->hasOne(ScheduleShoppingReport::class, 'schedule_id');
    }

    public function itineraryItems(): HasMany
    {
        return $this->hasMany(ScheduleItineraryItem::class, 'schedule_id')
            ->orderByRaw('item_date is null')
            ->orderBy('item_date')
            ->orderByRaw('time is null')
            ->orderBy('time')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * ทุกคนที่เคยถูกมอบหมายให้รอบนี้ รวมคนที่ถูกปลดหลังจบทริปแล้ว — ใช้กับสิทธิ์
     * ที่อิงประวัติ (ห้องแชท, SOS, รายงานอุบัติเหตุ) และการนับผลงานของสตาฟ
     */
    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'schedule_staff_assignments', 'schedule_id', 'user_id')
            ->withPivot(['assigned_by', 'created_at', 'released_at', 'is_lead'])
            ->withTimestamps();
    }

    /**
     * เฉพาะสตาฟที่ยังรับผิดชอบรอบนี้อยู่ — พอรอบจบ ReleaseEndedTripStaffJob จะปลด
     * ทุกคนออก ทำให้รอบเก่าไม่ค้างชื่อใครไว้ในหน้าจัดการ/ตารางงาน
     */
    public function activeStaff(): BelongsToMany
    {
        return $this->staff()->wherePivotNull('released_at');
    }

    public function releasedStaff(): BelongsToMany
    {
        return $this->staff()->wherePivotNotNull('released_at');
    }

    /** แบบฟอร์มอุทยานของสตาฟประจำรอบ ดู StaffPermitService */
    public function staffPermitSignatures(): HasMany
    {
        return $this->hasMany(StaffPermitSignature::class, 'schedule_id');
    }

    public function waitlistEntries(): HasMany
    {
        return $this->hasMany(WaitlistEntry::class, 'schedule_id');
    }

    /**
     * เติม held_seats = ที่นั่งที่กันไว้ให้คนในคิวรอที่ได้รับสิทธิ์แล้วและยังไม่หมดเวลา
     * ใช้ subquery ตัวเดียวเพื่อไม่ให้หน้าที่โหลดหลายรอบพร้อมกันยิงคิวรอบละครั้ง
     * (ที่นั่งเหล่านี้ยังนับเป็น available_seats อยู่ แต่คนทั่วไปจองไม่ได้)
     */
    public function scopeWithHeldSeats(Builder $query): Builder
    {
        return $query->withSum(
            ['waitlistEntries as held_seats' => fn ($q) => $q
                ->where('status', 'offered')
                ->where('expires_at', '>', now())],
            'seat_count'
        )->withSum(
            // กันไว้ให้คนที่รอบเดิมถูกเลื่อนเพราะเหตุสุดวิสัย — นับรวมเป็นที่ถูกกัน
            ['forceMajeureHolds as force_majeure_held_seats' => fn ($q) => $q->active()],
            'seat_count'
        );
    }

    public function forceMajeureHolds(): HasMany
    {
        return $this->hasMany(ForceMajeureSeatHold::class, 'schedule_id');
    }

    /** ที่นั่งที่ถูกกันไว้ทั้งหมด (คิวรอที่ได้สิทธิ์ + เหตุสุดวิสัย) — ต้องผ่าน scopeWithHeldSeats */
    public function totalHeldSeats(): int
    {
        return (int) ($this->held_seats ?? 0) + (int) ($this->force_majeure_held_seats ?? 0);
    }

    /**
     * ที่นั่งที่ "จองได้จริง" ตอนนี้ — ว่างทั้งหมดหักที่ที่ถูกกันไว้ให้คิวรอ
     * ต้องเรียกผ่าน scopeWithHeldSeats ก่อน ไม่งั้นจะถือว่าไม่มีที่นั่งถูกกันไว้
     */
    public function getBookableSeatsAttribute(): int
    {
        return max(0, $this->available_seats - $this->totalHeldSeats());
    }

    public function photos(): BelongsToMany
    {
        return $this->belongsToMany(SchedulePhoto::class, 'schedule_photo', 'schedule_id', 'photo_id')
            ->withPivot('sort_order')
            ->withTimestamps()
            ->orderByPivot('sort_order')
            ->orderBy('schedule_photos.id');
    }

    /**
     * Generate (or rotate) the public photo-album token. Pass $rotate to force a new one.
     */
    public function ensurePhotoToken(bool $rotate = false): string
    {
        if ($rotate || empty($this->photo_token)) {
            do {
                $token = Str::lower(Str::random(12));
            } while (static::where('photo_token', $token)->exists());

            $this->forceFill(['photo_token' => $token])->save();
        }

        return $this->photo_token;
    }

    public function revokePhotoToken(): void
    {
        $this->forceFill(['photo_token' => null])->save();
    }

    public function photoAlbumUrl(): ?string
    {
        return $this->photo_token ? url('/album/'.$this->photo_token) : null;
    }

    public function getAvailableSeatsAttribute(): int
    {
        return max(0, (int) $this->total_seats - (int) $this->booked_seats);
    }

    /**
     * ที่จอยทริปที่ยังว่าง — คนจอยไม่กินที่นั่งรถ (booked_seats ไม่นับให้)
     * จึงมีโควตาแยกของตัวเอง คืน null เมื่อแอดมินไม่ได้กำหนดเพดานไว้
     * ซึ่งแปลว่า "ไม่จำกัด" (พฤติกรรมเดิมก่อนมีฟีเจอร์นี้)
     */
    public function getJoinTripAvailableSeatsAttribute(): ?int
    {
        if ($this->join_trip_seats === null) {
            return null;
        }

        return max(0, (int) $this->join_trip_seats - (int) $this->join_trip_booked_seats);
    }

    /**
     * จอยทริปเต็มหรือยัง — รอบที่ไม่ได้กำหนดเพดานไว้ไม่มีวันเต็ม
     */
    public function joinTripIsFull(): bool
    {
        return $this->join_trip_available_seats !== null
            && $this->join_trip_available_seats <= 0;
    }

    /**
     * รับคนจอยเพิ่มอีก $count คนได้ไหม — ใช้ก่อนสร้าง/ย้ายการจองแบบจอยทริป
     */
    public function canFitJoinTrip(int $count): bool
    {
        $available = $this->join_trip_available_seats;

        return $available === null || $available >= $count;
    }

    public function getEffectivePriceAttribute(): float
    {
        $base = (float) ($this->price_override ?? $this->trip->price_per_person);

        // แคมเปญวันพิเศษ (9.9) กับ flash sale รายรอบอยู่ด้วยกันได้ — ไม่ทบกัน
        // แต่เอาราคาที่ถูกกว่าให้ลูกค้า ลูกค้าจึงไม่มีทางเจอราคาแพงกว่าเมื่อวาน
        // เพราะวันนี้เป็นวันแคมเปญ
        $campaignPrice = $this->campaignPriceFor($base);

        if ($this->flashSaleActive()) {
            return min((float) $this->flash_sale_price, $campaignPrice);
        }

        return $campaignPrice;
    }

    /**
     * ราคาต่ำสุดที่จองรอบนี้ได้จริง — รอบที่มีจุดขึ้นรถคิดราคาตามจุด ไม่ใช่ราคารอบ
     * (กติกาเดียวกับ min_price ของ TripResource) โหลด pickupPoints มาก่อนเมื่อถามหลายรอบ
     */
    public function lowestPrice(): float
    {
        $points = $this->pickupPoints->map(
            fn (SchedulePickupPoint $point) => $this->pickupPriceFor((float) $point->price),
        );

        return (float) ($points->min() ?? $this->effective_price);
    }

    /**
     * ราคาต่อคนของรอบนี้ถ้าไม่มีแคมเปญวันพิเศษ — ใช้บันทึกว่าแคมเปญลดไปเท่าไหร่
     * บนใบจอง (flash sale รายรอบยังนับเป็นราคาปกติของรอบ ไม่ใช่ส่วนลดแคมเปญ)
     */
    public function priceWithoutCampaign(): float
    {
        $base = (float) ($this->price_override ?? $this->trip->price_per_person);

        return $this->flashSaleActive() ? min((float) $this->flash_sale_price, $base) : $base;
    }

    /**
     * flash sale รายรอบลดไปกี่บาทต่อคน (0 เมื่อไม่มีดีล) — คิดจากราคารอบ
     * ก่อนลด ลบราคา flash ที่แอดมินกรอก
     */
    public function flashSaleDiscount(): float
    {
        if (! $this->flashSaleActive()) {
            return 0.0;
        }

        return max(0.0, (float) $this->original_price - (float) $this->flash_sale_price);
    }

    /**
     * ราคาจุดขึ้นรถหลัง flash sale แต่ก่อนแคมเปญวันพิเศษ
     *
     * ราคาจุดรับเป็นราคาเต็มต่อคน (ไม่ใช่ส่วนต่าง) เดิมมันจึงทับราคา flash
     * ทิ้ง — ลูกค้าที่เลือกจุดรับจ่ายราคาเต็มทั้งที่รอบนี้กำลังลดราคา ตอนนี้
     * ลดจุดรับด้วยจำนวนบาทเดียวกับที่ราคารอบลด ส่วนต่างระหว่างจุดใกล้/ไกล
     * ที่แอดมินตั้งไว้จึงยังอยู่ครบ (คู่กับ priceWithoutCampaign())
     */
    public function pickupPriceWithoutCampaign(float $price): float
    {
        if ($price <= 0) {
            return $price;
        }

        return max(0.0, $price - $this->flashSaleDiscount());
    }

    /**
     * ราคาที่ลูกค้าจ่ายจริงเมื่อขึ้นจุดรับราคา $price — กติกาเดียวกับ
     * effective_price: flash sale กับแคมเปญไม่ทบกัน เอาราคาที่ถูกกว่า
     */
    public function pickupPriceFor(float $price): float
    {
        $campaignPrice = $this->campaignPriceFor($price);

        if ($price > 0 && $this->flashSaleDiscount() > 0) {
            return min($this->pickupPriceWithoutCampaign($price), $campaignPrice);
        }

        return $campaignPrice;
    }

    /**
     * ราคาจอยทริปหลังหักแคมเปญ — join_trip_price เป็นราคาเต็มต่อคนของตัวเอง
     * (ไม่ใช่ส่วนต่าง) แคมเปญจึงต้องลดมันด้วย ไม่งั้นคนจอยจ่ายเท่าเดิมทั้งที่
     * หน้าเว็บประกาศว่า "ลดทั้งเว็บ"
     */
    public function getEffectiveJoinTripPriceAttribute(): ?float
    {
        if ($this->join_trip_price === null) {
            return null;
        }

        return $this->campaignPriceFor((float) $this->join_trip_price);
    }

    /**
     * ราคา $price หลังหักแคมเปญวันพิเศษ (คืนค่าเดิมถ้าไม่มีแคมเปญ)
     *
     * ใช้กับราคาต่อคนทุกชนิดของรอบนี้ — ราคารอบ ราคาจุดขึ้นรถ ราคาจอยทริป
     */
    public function campaignPriceFor(float $price): float
    {
        return $this->saleCampaign()?->priceFor($price) ?? $price;
    }

    /**
     * แคมเปญวันพิเศษที่มีผลกับรอบนี้จริง ๆ
     *
     * ลดเฉพาะรอบที่ยังขายได้ (เปิดอยู่ ยังไม่ออกเดินทาง ที่นั่งเหลือ) —
     * ถ้าลดรอบที่จบไปแล้วด้วย รายงานงบและ revenue-per-pax ที่อ่าน
     * effective_price ย้อนหลังจะเพี้ยนทันทีที่เปิดแคมเปญ
     */
    public function saleCampaign(): ?SaleCampaign
    {
        if (! $this->campaignEligible()) {
            return null;
        }

        return app(SaleCampaignService::class)->forTrip($this->trip_id);
    }

    /** รอบนี้ยังขายอยู่ไหม — เงื่อนไขเดียวกับที่ flash sale ใช้ */
    public function campaignEligible(): bool
    {
        // รอบเหมาใช้ราคาที่ตกลงกับกลุ่มไว้แล้ว (ใบเสนอราคา) — แคมเปญต้องไม่ไปลดให้เอง
        if ($this->is_charter) {
            return false;
        }

        if ($this->status !== 'open' || $this->available_seats <= 0) {
            return false;
        }

        return ! $this->hasDeparted();
    }

    /**
     * The pre-discount selling price for this round (round price override, else
     * the trip's base price). Shown struck-through beside the flash-sale price.
     */
    public function getOriginalPriceAttribute(): float
    {
        return $this->price_override ?? $this->trip->price_per_person;
    }

    /**
     * Whether a flash sale is currently live for this round: admin-enabled with
     * a price, past its (optional) scheduled start, still within the (optional)
     * end time, and the round is actually sellable — open, upcoming, with seats
     * left. Once any of those lapse the effective price falls back to the normal
     * price automatically.
     */
    public function flashSaleActive(): bool
    {
        if (! $this->flash_sale_enabled || $this->flash_sale_price === null) {
            return false;
        }

        // Scheduled to start later — configured but dormant until then.
        if ($this->flash_sale_starts_at !== null && $this->flash_sale_starts_at->isFuture()) {
            return false;
        }

        if ($this->flash_sale_ends_at !== null && $this->flash_sale_ends_at->isPast()) {
            return false;
        }

        if ($this->status !== 'open' || $this->available_seats <= 0) {
            return false;
        }

        return ! $this->hasDeparted();
    }

    /**
     * A flash sale that is enabled and priced but hasn't reached its scheduled
     * start yet — configured, waiting to go live. The customer UI keys off
     * flashSaleActive(), so these stay invisible until they start.
     */
    public function flashSaleUpcoming(): bool
    {
        return $this->flash_sale_enabled
            && $this->flash_sale_price !== null
            && $this->flash_sale_starts_at !== null
            && $this->flash_sale_starts_at->isFuture();
    }

    /**
     * Scope: rounds whose scheduled flash sale has just gone live (start passed,
     * still enabled). Used by StartScheduledFlashSalesJob to fire the launch push
     * the moment the sale begins; flashSaleActive() + the broadcast dedupe ledger
     * keep it to a single announcement.
     */
    public function scopeFlashSaleJustStarted($query)
    {
        return $query->where('flash_sale_enabled', true)
            ->whereNotNull('flash_sale_price')
            ->whereNotNull('flash_sale_starts_at')
            ->where('flash_sale_starts_at', '<=', now())
            ->where(function ($q) {
                $q->whereNull('flash_sale_ends_at')->orWhere('flash_sale_ends_at', '>', now());
            });
    }

    /** รอบนี้บินไปไหม. */
    public function isFlight(): bool
    {
        return $this->transport_type === self::TRANSPORT_FLIGHT;
    }

    /** วิธีไปของรอบนี้: road | boat | air (null = พาหนะที่ไม่รู้จัก) */
    public function travelMode(): ?string
    {
        foreach (self::TRAVEL_MODES as $mode => $types) {
            if (in_array($this->transport_type, $types, true)) {
                return $mode;
            }
        }

        return null;
    }

    /** Scope: รอบที่ลูกค้าจองได้ตอนนี้ — เปิดรับ ยังไม่ออก และไม่ใช่ทัวร์ส่วนตัวของคนอื่น */
    public function scopeOnSale(Builder $query): Builder
    {
        return $query->withoutPrivate()
            ->where($query->qualifyColumn('status'), 'open')
            ->notDeparted();
    }

    /**
     * เวลานัดพบที่สนามบิน เป็นเวลาไทย (wall-clock เหมือน departs_at)
     *
     * ผูกกับ "วันของเวลาออกเดินทางจริง" ไม่ใช่ departure_date เพราะไฟลต์ดึก
     * (ออก 00:30 ของวันที่ 5) นัดเจอกันตั้งแต่ 21:30 ของวันที่ 4 — ถ้าเอา
     * meeting_time ไปต่อกับ departure_date ตรง ๆ จะได้เวลานัดพบ *หลัง* เครื่องออก
     * กฎที่ใช้: ต่อกับวันของ departs_at ก่อน แล้วถ้าออกมาเลยเวลาเครื่องออกไปแล้ว
     * ให้ถอยหนึ่งวัน
     *
     * ดู [reference-departs-at-timezone] — คอลัมน์เก็บเวลาไทยในชนิด UTC
     */
    public function meetingAt(): ?Carbon
    {
        if (blank($this->meeting_time)) {
            return null;
        }

        [$hour, $minute] = array_pad(explode(':', (string) $this->meeting_time), 2, '0');

        $anchor = $this->departs_at ?? $this->departure_date;
        if (! $anchor) {
            return null;
        }

        $meeting = $anchor->copy()->setTime((int) $hour, (int) $minute);

        if ($this->departs_at && $meeting->gt($this->departs_at)) {
            $meeting->subDay();
        }

        return $meeting;
    }

    /**
     * วันแรกที่ทีมงานต้องออกไปทำงานของรอบนี้ (Y-m-d) — รถออกหรือนัดพบที่สนามบิน
     * คืนก่อนวันทริป คือวันก่อนหน้า ไม่ใช่ departure_date
     */
    public function crewStartsOn(): ?string
    {
        return collect([
            $this->departure_date,
            $this->effectiveDepartureDate(),
            $this->isFlight() ? $this->meetingAt() : null,
        ])
            ->filter()
            ->map(fn ($date) => $date->toDateString())
            ->min();
    }

    /**
     * ขาบินของรอบนี้ แยกเป็นขาไป/ขากลับ ในรูปที่ client เอาไปวาดได้เลย
     * พร้อมเขตเวลา เวลาต่อเครื่อง และสถานะสด ({@see FlightPlan::present()})
     *
     * @return array{outbound: list<array<string, mixed>>, return: list<array<string, mixed>>}
     */
    public function flightLegs(): array
    {
        return FlightPlan::present($this);
    }

    /**
     * จุดนัดพบที่สนามบิน + ขาบิน — ก้อนเดียวที่ทุก client วาด
     *
     * @return array<string, mixed>
     */
    public function flightPlan(): array
    {
        return [
            'meeting_point' => $this->tr('meeting_point'),
            'meeting_map_url' => $this->meeting_map_url,
            'meeting_time' => $this->meeting_time,
            // เวลานัดพบเต็มรูปแบบ (เวลาไทย) — client ไม่ต้องเดาว่า meeting_time
            // อยู่วันไหนเมื่อไฟลต์ออกหลังเที่ยงคืน
            'meeting_at' => $this->meetingAt()?->format('Y-m-d H:i:s'),
            'baggage_allowance' => $this->tr('baggage_allowance'),
            'legs' => $this->flightLegs(),
        ];
    }

    /**
     * เวลาเครื่องขาไปออกจริงตอนนี้ (เวลาไทย) — ดีเลย์แล้วใช้เวลาใหม่ ไม่ใช่เวลาในแผน
     * null = ยังไม่เคยกรอกเวลา ห้ามเติมเที่ยงคืนแทน
     */
    public function flightDepartsAt(): ?Carbon
    {
        $first = $this->flightLegs()['outbound'][0] ?? null;

        // เฉพาะตอนมีสถานะสดเท่านั้นที่ทับเวลาออกของรอบ: departs_at คือเวลาที่ทั้งระบบ
        // (เตือน แชท หน้าต่างการ์ด) ใช้ร่วมกัน เลขในขาบินที่กรอกไม่ตรงต้องไม่ชนะ
        if ($first && filled($first['status']['depart_at'] ?? null)) {
            return FlightPlan::thaiMoment($first, 'depart_at_thai') ?? $this->departs_at?->copy();
        }

        return $this->departs_at?->copy()
            ?? ($first ? FlightPlan::thaiMoment($first, 'depart_at_thai') : null);
    }

    /**
     * ลูกค้าเลือกที่นั่งเองได้ไหม
     *
     * ที่นั่งบนเครื่องบินสายการบินเป็นคนจัดตอนออกตั๋ว ผังของเราจึงไม่มีความหมาย
     * และการปล่อยให้ลูกค้าเลือกจะกลายเป็นคำสัญญาที่เราทำตามไม่ได้ — รอบแบบนี้
     * ทีมงานเป็นคนกรอกเลขที่นั่งจริงกลับเข้าไปในการจองทีหลัง (หน้าแก้ไขการจอง)
     */
    public function allowsSeatSelection(): bool
    {
        // ทัวร์ส่วนตัว: ทั้งคันเป็นของกลุ่มเดียว เลือกที่นั่งไม่มีความหมาย
        return ! $this->isFlight() && ! $this->isPrivate();
    }

    /** ทัวร์ส่วนตัวที่ระบบเปิดให้ลูกค้าคนเดียว (PrivateTourService) — เป็นรอบเหมาด้วยเสมอ */
    public function isPrivate(): bool
    {
        return $this->private_user_id !== null;
    }

    /** ซ่อนทัวร์ส่วนตัวของลูกค้าคนอื่นจากรายการรอบสาธารณะ */
    public function scopeWithoutPrivate(Builder $query): Builder
    {
        return $query->whereNull($query->qualifyColumn('private_user_id'));
    }

    /**
     * Resolve the vehicle's seat layout, falling back to a layout generated for
     * that kind of vehicle (van / bus / boat) when none is configured. Returns
     * the raw layout (seats carry id/row/column/label but no live status) so
     * callers can overlay their own per-seat data — booking availability or
     * staff occupancy.
     *
     * @see SeatLayoutFactory
     */
    public function resolveSeatLayout(?ScheduleVehicleOption $option = null): array
    {
        // รอบที่วิ่งหลายคัน — ผังเป็นของคันนั้น ๆ ไม่ใช่ของรอบ (ที่นั่งแยกตามคัน
        // ทั้งใน booking_seats และในคีย์ล็อก จึงวาดผังเดียวกันสองคันก็ไม่ชนกัน)
        $vehicle = $option?->seatLayoutVehicle($this) ?? $this->vehicle;
        $kind = SeatLayoutFactory::normaliseKind(
            $option?->transport_type ?? $vehicle?->type ?? $this->transport_type
        );

        $layout = $vehicle?->seat_layout;
        if ($layout && isset($layout['seats'])) {
            // ผังที่แอดมินวาดเองไม่ได้บอกว่าเป็นรถแบบไหน — เติมให้จากชนิดรถ
            // เพื่อให้ทุกหน้าจอวาดโครงรถ (คนขับ/ที่นั่งหน้า/แถวหลัง) ได้ถูกแบบ
            $layout['layout_kind'] ??= $kind;

            return $layout;
        }

        $total = $option?->seats ?: ($vehicle?->capacity ?: ($this->total_seats ?: 10));

        return SeatLayoutFactory::make($kind, (int) $total);
    }

    public function reviewAvailableAt(): CarbonImmutable
    {
        $reviewDate = $this->return_date ?? $this->departure_date;

        return CarbonImmutable::parse($reviewDate->toDateString(), self::REVIEW_AVAILABLE_TIMEZONE)
            ->setTime(20, 0);
    }

    public function isReviewAvailable(): bool
    {
        // รอบที่ยกเลิกไม่มีใครได้ไป — ใบจองที่ถูกเลื่อนเพราะเหตุสุดวิสัยยัง
        // confirmed ค้างอยู่บนรอบนี้จนกว่าลูกค้าจะเลือกรอบใหม่ ห้ามชวนรีวิว
        if ($this->status === 'cancelled') {
            return false;
        }

        return now(self::REVIEW_AVAILABLE_TIMEZONE)->greaterThanOrEqualTo($this->reviewAvailableAt());
    }

    /**
     * สถานะการันตีออกเดินทางของรอบนี้ ตามจำนวนที่นั่งที่จองแล้ว
     * คืน null สำหรับทริปเหมาคัน (is_charter) เพราะออกเดินทางแน่นอนอยู่แล้ว
     * ไม่ต้องพึ่งจำนวนผู้ร่วมทาง
     */
    /**
     * ที่นั่งขั้นต่ำที่การันตีออกเดินทาง — แอดมินปรับได้ที่หน้าตั้งค่าระบบ
     */
    public static function guaranteeMinSeats(): int
    {
        return max(1, SiteSettings::int('guarantee_min_seats'));
    }

    public function departureStatus(): ?string
    {
        if ($this->is_charter) {
            return null;
        }

        // ทีมงานยืนยันแล้วว่าออกแม้คนยังไม่ครบ — ป้ายต้องไม่บอกลูกค้าว่า "ยังลุ้น"
        if ($this->departure_confirmed_at !== null) {
            return self::STATUS_GUARANTEED;
        }

        $booked = (int) $this->booked_seats;

        if ($booked >= $this->guaranteeThreshold()) {
            return self::STATUS_GUARANTEED;
        }

        if ($booked >= self::ALMOST_READY_MIN_SEATS) {
            return self::STATUS_ALMOST_READY;
        }

        return self::STATUS_WAITING;
    }

    /**
     * จำนวนที่นั่งที่ยังขาดเพื่อให้รอบนี้การันตีออกเดินทาง (0 = ครบแล้ว)
     */
    public function seatsToGuarantee(): int
    {
        if ($this->departure_confirmed_at !== null) {
            return 0;
        }

        return max(0, $this->guaranteeThreshold() - (int) $this->booked_seats);
    }

    /**
     * Recalculate and sync the booked_seats counter from actual bookings.
     *
     * นับสองตัวในคิวรีเดียว: ที่นั่งบนรถ (จองปกติ) กับที่จอยทริป — สองอย่างนี้
     * แยกโควตากันคนละกอง แต่เปลี่ยนพร้อมกันเสมอ ทุกจุดที่เรียกเมธอดนี้อยู่แล้ว
     * จึงได้ตัวนับจอยทริปที่ตรงไปด้วยโดยไม่ต้องแก้อะไร
     *
     * คืนค่าจำนวนที่นั่งบนรถเหมือนเดิม (ผู้เรียกเดิมยังใช้ค่านี้อยู่)
     */
    /** หน้าผังที่นั่งนับที่นั่งใหม่จากตารางอย่างมากทุกกี่วินาทีต่อรอบ */
    public const SEAT_SYNC_THROTTLE_SECONDS = 10;

    /**
     * [syncBookedSeats] สำหรับหน้าที่ถูกถามซ้ำเป็นรอบ ๆ (ผังที่นั่งถามทุก 20 วินาทีต่อคน)
     * — นับใหม่อย่างมากหนึ่งครั้งต่อ [SEAT_SYNC_THROTTLE_SECONDS] ต่อรอบ
     *
     * ตัวเลขไม่ค้าง: การจองนับที่นั่งด้วย increment อยู่แล้ว และใบจอง/ผู้โดยสารของรอบนี้
     * เปลี่ยนเมื่อไหร่ ช่วงพักถูกยกเลิกทันที ([forgetSeatSyncThrottle], ผูกไว้ใน
     * AppServiceProvider) ช่วงพักนี้กันแค่ "นับซ้ำทั้งที่ไม่มีอะไรเปลี่ยน"
     */
    public function syncBookedSeatsThrottled(): void
    {
        if (Cache::add(self::seatSyncThrottleKey($this->id), true, self::SEAT_SYNC_THROTTLE_SECONDS)) {
            $this->syncBookedSeats();
        }
    }

    public static function forgetSeatSyncThrottle(?int $scheduleId): void
    {
        if ($scheduleId) {
            Cache::forget(self::seatSyncThrottleKey($scheduleId));
        }
    }

    private static function seatSyncThrottleKey(int $scheduleId): string
    {
        return "seat-sync:{$scheduleId}";
    }

    public function syncBookedSeats(): int
    {
        $activePassengers = fn () => BookingPassenger::query()
            ->join('bookings', 'bookings.id', '=', 'booking_passengers.booking_id')
            ->where('bookings.schedule_id', $this->id)
            ->whereIn('bookings.status', self::ACTIVE_BOOKING_STATUSES);

        $total = $activePassengers()->count();
        $joinCount = $activePassengers()->where('bookings.is_join_trip', true)->count();
        $count = $total - $joinCount;

        $this->update([
            'booked_seats' => $count,
            'join_trip_booked_seats' => $joinCount,
        ]);
        $this->booked_seats = $count;
        $this->join_trip_booked_seats = $joinCount;

        // ตัวนับของตัวเลือกยานพาหนะนับใหม่เฉพาะเมื่อมีคนโหลดตัวเลือกมาแล้ว —
        // เมธอดนี้ถูกเรียกวนทุกรอบในหน้ารายการทริป การยิงคิวรีเพิ่มรอบละครั้ง
        // ให้รอบส่วนใหญ่ที่ไม่มีตัวเลือกเลยไม่คุ้ม จุดที่ต้องการตัวเลขสด (หน้าจอง
        // และตอนสร้างการจอง) โหลดตัวเลือกหรือเรียกเมธอดนี้ตรง ๆ อยู่แล้ว
        if ($this->relationLoaded('vehicleOptions')) {
            $this->syncVehicleOptionSeats();
        }

        return $count;
    }

    /**
     * [syncBookedSeats] ของหลายรอบพร้อมกัน — หน้ารายการทริปเคยเรียกทีละรอบ
     * (2 COUNT + UPDATE ต่อรอบ ทริป 30 ใบ × หลายรอบ = หลายร้อยคิวรีต่อการเปิดหน้า)
     * ตรงนี้นับทุกรอบในคิวรีเดียว แล้วเขียนเฉพาะรอบที่ตัวเลขไม่ตรงจริง ผลลัพธ์บน
     * โมเดลเหมือนเรียกทีละรอบทุกอย่าง
     *
     * @param  iterable<TripSchedule>  $schedules
     */
    public static function syncBookedSeatsFor(iterable $schedules): void
    {
        $schedules = collect($schedules)->filter()->values();
        if ($schedules->isEmpty()) {
            return;
        }

        $counts = BookingPassenger::query()
            ->join('bookings', 'bookings.id', '=', 'booking_passengers.booking_id')
            ->whereIn('bookings.schedule_id', $schedules->pluck('id')->unique()->all())
            ->whereIn('bookings.status', self::ACTIVE_BOOKING_STATUSES)
            ->groupBy('bookings.schedule_id')
            ->selectRaw('bookings.schedule_id as schedule_id, COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN bookings.is_join_trip = ? THEN 1 ELSE 0 END) as joins', [true])
            ->get()
            ->keyBy('schedule_id');

        foreach ($schedules as $schedule) {
            $row = $counts->get($schedule->id);
            $join = (int) ($row->joins ?? 0);
            $count = (int) ($row->total ?? 0) - $join;

            if ((int) $schedule->booked_seats !== $count
                || (int) $schedule->join_trip_booked_seats !== $join) {
                $schedule->update([
                    'booked_seats' => $count,
                    'join_trip_booked_seats' => $join,
                ]);
            }
            $schedule->booked_seats = $count;
            $schedule->join_trip_booked_seats = $join;

            if ($schedule->relationLoaded('vehicleOptions')) {
                $schedule->syncVehicleOptionSeats();
            }
        }
    }

    /**
     * ตัวนับที่นั่งของแต่ละตัวเลือกยานพาหนะ นับใหม่จากใบจองจริง
     *
     * แยกเมธอดไว้เพื่อให้ syncBookedSeats() ยังอ่านง่าย และเพราะรอบส่วนใหญ่
     * ไม่มีตัวเลือกเลย — คิวรีนี้จึงข้ามไปทั้งก้อนโดยไม่แตะฐานข้อมูลเพิ่ม
     */
    public function syncVehicleOptionSeats(): void
    {
        $options = $this->relationLoaded('vehicleOptions')
            ? $this->vehicleOptions
            : $this->vehicleOptions()->get();

        if ($options->isEmpty()) {
            return;
        }

        $counts = BookingPassenger::query()
            ->join('bookings', 'bookings.id', '=', 'booking_passengers.booking_id')
            ->where('bookings.schedule_id', $this->id)
            ->whereIn('bookings.status', self::ACTIVE_BOOKING_STATUSES)
            ->whereNotNull('bookings.vehicle_option_id')
            ->groupBy('bookings.vehicle_option_id')
            ->selectRaw('bookings.vehicle_option_id as option_id, count(*) as seats')
            ->pluck('seats', 'option_id');

        foreach ($options as $option) {
            $booked = (int) ($counts[$option->id] ?? 0);
            if ((int) $option->booked_seats !== $booked) {
                // เขียนผ่านอินสแตนซ์ที่โหลดมา ค่าที่ resource เรนเดอร์ต่อจึงเป็นค่าสด
                $option->update(['booked_seats' => $booked]);
            }
        }
    }
}
