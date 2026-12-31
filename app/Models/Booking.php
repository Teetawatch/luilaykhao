<?php

namespace App\Models;

use App\Services\ForceMajeureService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Booking extends Model
{
    use HasFactory;

    // สถานะที่ลูกค้าแก้ไขการจอง (ย้ายวัน/เปลี่ยนจุดรับ) ได้
    public const MODIFIABLE_STATUSES = ['pending', 'confirmed'];

    // สถานะจุดรับแบบ custom ที่ลูกค้าปักหมุดเอง รอแอดมินยืนยัน
    public const CUSTOM_PICKUP_PENDING = 'pending';

    public const CUSTOM_PICKUP_APPROVED = 'approved';

    public const CUSTOM_PICKUP_REJECTED = 'rejected';

    // เปลี่ยนวันเดินทางได้ก่อนเดินทางอย่างน้อยกี่วัน
    public const RESCHEDULE_LEAD_DAYS = 20;

    // การจองสถานะ pending ที่ยังไม่ชำระเงินจะถูกยกเลิกอัตโนมัติหลังกี่นาที เพื่อคืนที่นั่ง
    public const PENDING_TTL_MINUTES = 10;

    // "ล็อกที่นั่งไว้ก่อน" ที่แอดมินกันไว้ให้ลูกค้า — นานกี่วันถ้าแอดมินไม่ระบุเอง
    // และเพดานที่ยอมให้ล็อกได้ (กันที่นั่งจมโดยไม่มีใครกลับมาดู)
    public const HOLD_DEFAULT_DAYS = 3;

    public const HOLD_MAX_DAYS = 30;

    // ใบจองที่แอดมินยืนยันเองโดยข้ามการชำระเงิน — ไม่มีเงินเข้า paid_amount จึงเป็น 0
    // ใช้แยกใบพวกนี้ออกจากยอดที่โอนเข้ามาจริงเวลาไล่บัญชี
    public const PAYMENT_METHOD_ADMIN_SKIP = 'admin_skip';

    /** ยอดทั้งหมดถูกจ่ายด้วยบัตรของขวัญ — ไม่มีเงินเข้าเพิ่มตอนจอง */
    public const PAYMENT_METHOD_GIFT_VOUCHER = 'gift_voucher';

    // สถานะที่ลูกค้ากดบอกเองว่าตอนนี้อยู่ตรงไหนของการนัดเจอที่จุดรับ
    public const PICKUP_STATUS_ON_THE_WAY = 'on_the_way';

    public const PICKUP_STATUS_ARRIVED = 'arrived';

    public const PICKUP_STATUS_LATE = 'late';

    public const PICKUP_STATUSES = [
        self::PICKUP_STATUS_ON_THE_WAY,
        self::PICKUP_STATUS_ARRIVED,
        self::PICKUP_STATUS_LATE,
    ];

    // สถานะที่ลูกค้ากดไว้ "เมื่อวาน" ไม่ได้แปลว่าวันนี้เขามาถึงแล้ว — เกินเท่านี้
    // ถือว่าหมดอายุ และรายชื่อของสตาฟจะไม่แสดงมันอีก ดู [freshPickupStatus]
    public const PICKUP_STATUS_TTL_HOURS = 12;

    protected $fillable = [
        'booking_ref', 'client_request_id', 'user_id', 'schedule_id', 'pickup_region', 'pickup_point_id', 'status', 'source',
        'vehicle_option_id', 'vehicle_option_label', 'vehicle_option_adjustment', 'guide_language',
        'custom_pickup_label', 'custom_pickup_lat', 'custom_pickup_lng', 'custom_pickup_note',
        'custom_pickup_status', 'custom_pickup_price', 'custom_pickup_reject_reason', 'custom_pickup_resolved_at',
        'is_group', 'group_name', 'group_notes',
        'qr_code', 'share_token', 'story_token', 'payment_token', 'birthdate_token', 'passport_token',
        'brief_token', 'brief_sent_at', 'brief_digest', 'brief_read_at', 'brief_ack_at',
        'checked_in', 'checked_in_at',
        'pickup_status', 'pickup_status_at', 'pickup_status_eta_minutes',
        'pickup_note', 'pickup_note_at', 'pickup_mates_hidden',
        'terms_accepted_at', 'terms_version',
        'total_amount', 'selected_addons', 'addons_total', 'options_total', 'selected_rentals', 'rentals_total', 'transfers_total', 'border_pass_total', 'paid_amount', 'waived_amount', 'payment_method',
        'payment_type', 'installment_count', 'installment_interval_days',
        'deposit_amount', 'balance_amount', 'balance_due_at', 'balance_paid_at',
        'balance_payment_ref', 'balance_slip_path', 'balance_transfer_datetime',
        'balance_slip_ocr_status', 'balance_slip_ocr_result',
        'payment_ref', 'paid_at', 'slip_path', 'transfer_datetime',
        'slip_ocr_status', 'slip_ocr_result',
        'cancellation_reason', 'cancelled_at', 'rescheduled_at',
        'force_majeure_at', 'force_majeure_reason', 'force_majeure_until',
        'force_majeure_schedule_id', 'force_majeure_resolved_at',
        'postpone_kind', 'postpone_decide_by',
        'was_auto_expired', 'winback_sent_at',
        'hold_until', 'hold_note', 'hold_by_id',
        'refund_status', 'refund_amount', 'refunded_at', 'refund_slip_path', 'refund_account',
        'refund_opened_at', 'refund_account_at', 'refund_processing_at', 'refund_note', 'refund_full',
        'promotion_id', 'promotion_code', 'discount_amount', 'coins_used', 'points_used', 'points_discount',
        'gift_voucher_id', 'voucher_amount', 'voucher_restored_amount',
        'sale_campaign_id', 'campaign_discount',
        'partner_id', 'partner_source', 'partner_link_id',
        'is_join_trip', 'flexi_surcharge',
        'is_gift', 'gift_code', 'gift_from_name', 'gift_message',
        'gifted_by_user_id', 'gift_claimed_at',
    ];

    /** บัญชีรับเงินคืนอ่านผ่าน refundAccountSummary() / ภาพรวมของทีมงานเท่านั้น */
    protected $hidden = ['refund_account', 'client_request_id'];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'addons_total' => 'decimal:2',
            'options_total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'waived_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'coins_used' => 'integer',
            'points_used' => 'integer',
            'points_discount' => 'decimal:2',
            'voucher_amount' => 'decimal:2',
            'voucher_restored_amount' => 'decimal:2',
            'campaign_discount' => 'decimal:2',
            'flexi_surcharge' => 'decimal:2',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'rescheduled_at' => 'datetime',
            'force_majeure_at' => 'datetime',
            // แบบฟอร์มอุทยาน: แจ้งครั้งแรก/เตือนล่าสุด — ดู PermitSignatureService
            'permit_requested_at' => 'datetime',
            'permit_reminded_at' => 'datetime',
            'permit_reminder_count' => 'integer',
            'force_majeure_until' => 'date',
            'force_majeure_resolved_at' => 'datetime',
            'postpone_decide_by' => 'date',
            // เลขบัญชีรับเงินคืน {bank, number, name} — ข้อมูลการเงินส่วนตัว เข้ารหัสไว้
            'refund_account' => 'encrypted:array',
            'was_auto_expired' => 'boolean',
            'winback_sent_at' => 'datetime',
            'hold_until' => 'datetime',
            'refund_amount' => 'decimal:2',
            'refunded_at' => 'datetime',
            'refund_opened_at' => 'datetime',
            'refund_account_at' => 'datetime',
            'refund_processing_at' => 'datetime',
            'refund_full' => 'boolean',
            'checked_in_at' => 'datetime',
            'attendance_asked_at' => 'datetime',
            'rental_reminder_sent_at' => 'datetime',
            'attendance_confirmed_at' => 'datetime',
            'pickup_status_at' => 'datetime',
            'pickup_note_at' => 'datetime',
            'pickup_mates_hidden' => 'boolean',
            'pickup_status_eta_minutes' => 'integer',
            'brief_sent_at' => 'datetime',
            'brief_read_at' => 'datetime',
            'brief_ack_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'is_group' => 'boolean',
            'checked_in' => 'boolean',
            'is_join_trip' => 'boolean',
            'is_gift' => 'boolean',
            'gift_claimed_at' => 'datetime',
            'installment_count' => 'integer',
            'installment_interval_days' => 'integer',
            'transfer_datetime' => 'datetime',
            'selected_addons' => 'array',
            'selected_rentals' => 'array',
            'rentals_total' => 'decimal:2',
            'transfers_total' => 'decimal:2',
            'border_pass_total' => 'decimal:2',
            'deposit_amount' => 'decimal:2',
            'balance_amount' => 'decimal:2',
            'balance_due_at' => 'datetime',
            'balance_paid_at' => 'datetime',
            'balance_transfer_datetime' => 'datetime',
            'balance_slip_ocr_result' => 'array',
            'slip_ocr_result' => 'array',
            'custom_pickup_lat' => 'float',
            'custom_pickup_lng' => 'float',
            'custom_pickup_price' => 'decimal:2',
            'vehicle_option_adjustment' => 'decimal:2',
            'custom_pickup_resolved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function giftVoucher(): BelongsTo
    {
        return $this->belongsTo(GiftVoucher::class);
    }

    /** ยอดที่จ่ายด้วยบัตรของขวัญและยังไม่ได้คืนกลับเข้าบัตร */
    public function netVoucherAmount(): float
    {
        return round(max(0.0, (float) $this->voucher_amount - (float) $this->voucher_restored_amount), 2);
    }

    /** แคมเปญวันพิเศษที่ใบจองนี้จองเข้ามาระหว่างที่มันเปิดอยู่ (ถ้ามี) */
    public function saleCampaign(): BelongsTo
    {
        return $this->belongsTo(SaleCampaign::class, 'sale_campaign_id');
    }

    /** พาร์ทเนอร์ที่ขายใบนี้ (ลิงก์/โค้ด/ทีมงานผูกให้) — ดู PartnerService */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** ลิงก์ติดตามของพาร์ทเนอร์ที่พาใบนี้มา (PartnerLinkTracker) */
    public function partnerLink(): BelongsTo
    {
        return $this->belongsTo(PartnerLink::class);
    }

    /**
     * รถที่ลูกค้าเลือกตอนจอง (รอบที่วิ่งหลายแบบ) — อาจถูกลบทิ้งภายหลัง
     * ชื่อและส่วนต่างราคาที่ใช้จริงอ่านจากคอลัมน์สำเนาบนใบจองเสมอ
     */
    public function vehicleOption(): BelongsTo
    {
        return $this->belongsTo(ScheduleVehicleOption::class, 'vehicle_option_id');
    }

    /**
     * แอดมินที่กดล็อกที่นั่งใบนี้ไว้ให้ลูกค้า
     */
    public function holdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hold_by_id');
    }

    /**
     * ที่นั่งถูกทีมงานกันไว้ให้ ยังไม่ถึงเวลาปล่อย — ระหว่างนี้ ExpirePendingBookingsJob
     * จะไม่แตะใบนี้ และหน้าชำระเงินก็ไม่ต้องนับถอยหลังสิบนาทีของตัวเอง
     */
    public function isOnHold(): bool
    {
        return $this->status === 'pending'
            && $this->hold_until !== null
            && $this->hold_until->isFuture();
    }

    /**
     * เส้นตายเริ่มต้นของการล็อกที่นั่ง: HOLD_DEFAULT_DAYS วันนับจากนี้ แต่ไม่เลยเวลารถออก
     */
    public static function defaultHoldUntil(?TripSchedule $schedule = null): Carbon
    {
        return self::capHoldUntil(now()->addDays(self::HOLD_DEFAULT_DAYS), $schedule);
    }

    /**
     * ตัดเส้นตายล็อกที่นั่งไม่ให้เลยเวลาออกเดินทาง (ล็อกข้ามวันเดินทางไม่มีความหมาย)
     * และไม่ให้สั้นกว่าหนึ่งชั่วโมง เผื่อรอบที่กำลังจะออกเดินทางอยู่แล้ว
     */
    public static function capHoldUntil(Carbon|\DateTimeInterface|string $until, ?TripSchedule $schedule = null): Carbon
    {
        $until = $until instanceof Carbon ? $until->copy() : Carbon::parse($until);
        $departsAt = $schedule?->effectiveDepartsAt();

        // departs_at เก็บเวลานาฬิกาไทยไว้ในคอลัมน์ที่ระบบมองเป็น UTC — ต้องอ่านกลับ
        // เป็นเวลาไทยก่อนถึงจะเทียบกับ hold_until ที่เป็นเวลาจริงได้
        if ($departsAt) {
            $departureInstant = Carbon::parse($departsAt->format('Y-m-d H:i:s'), 'Asia/Bangkok')->utc();
            if ($departureInstant->lt($until)) {
                $until = $departureInstant;
            }
        }

        return $until->greaterThan(now()) ? $until : now()->addHour();
    }

    /**
     * ผู้ซื้อของขวัญคนเดิม — เซ็ตหลังผู้รับกดรับ (ก่อนรับ ผู้ซื้อคือ user_id)
     */
    public function giftedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'gifted_by_user_id');
    }

    /**
     * user id ของ "ผู้ให้ของขวัญ" ณ ปัจจุบัน — ก่อนรับคือเจ้าของการจอง (ผู้ซื้อ)
     * หลังรับ ownership ย้ายไปผู้รับแล้ว ผู้ให้อยู่ที่ gifted_by_user_id
     */
    public function giftGiverUserId(): ?int
    {
        if (! $this->is_gift) {
            return null;
        }

        return $this->gift_claimed_at !== null
            ? $this->gifted_by_user_id
            : $this->user_id;
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'schedule_id');
    }

    public function pickupPoint(): BelongsTo
    {
        return $this->belongsTo(SchedulePickupPoint::class, 'pickup_point_id');
    }

    public function seats(): HasMany
    {
        return $this->hasMany(BookingSeat::class);
    }

    /** สถานะแจก/รับคืนอุปกรณ์เช่า — ผูกกับ selected_rentals ด้วยชื่อรายการ */
    public function rentalHandouts(): HasMany
    {
        return $this->hasMany(BookingRentalHandout::class);
    }

    /** อุปกรณ์ที่ลูกค้าสั่งเช่าเพิ่มเองหลังจอง — ดู RentalOrderService */
    public function rentalOrders(): HasMany
    {
        return $this->hasMany(BookingRentalOrder::class);
    }

    /** รถรับส่งที่สั่งเพิ่ม (สนามบิน/โรงแรม) — ยอดรวมอยู่ใน transfers_total */
    public function transferBookings(): HasMany
    {
        return $this->hasMany(TransferBooking::class);
    }

    public function passengers(): HasMany
    {
        return $this->hasMany(BookingPassenger::class);
    }

    /** ไฟล์เอกสารที่ลูกค้าแนบมาตามที่ทริปขอ (ผูกรายผู้เดินทาง) */
    public function documents(): HasMany
    {
        return $this->hasMany(BookingDocument::class);
    }

    /**
     * หลักฐานการกดยอมรับเงื่อนไขตอนจอง — มีได้ใบละหนึ่งแถว และห้ามแก้
     * (ใบจองก่อน 2026-09-29 และใบที่ไม่ได้กดยอมรับจะไม่มี)
     */
    public function termAcceptance(): HasOne
    {
        return $this->hasOne(BookingTermAcceptance::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(BookingMember::class);
    }

    public function seatHandovers(): HasMany
    {
        return $this->hasMany(SeatHandover::class);
    }

    /**
     * user id ที่เข้าถึงการจองนี้ได้ผ่านแอป = เจ้าของ + สมาชิกที่รับคำเชิญแล้ว (active)
     *
     * @return list<int>
     */
    public function accessUserIds(): array
    {
        $ids = $this->members()
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->whereNotNull('user_id')
            ->pluck('user_id')
            ->all();

        if ($this->user_id !== null) {
            $ids[] = $this->user_id;
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * แอดมิน/โอเปอเรเตอร์จองให้ลูกค้าจากบัญชีตัวเอง (เช่น จองในแอปแล้วข้ามจ่ายเงิน)
     * — ใบนี้เป็นของลูกค้า ไม่ใช่ของบัญชีที่จอง รีวิวของใบนี้จึงต้องออกเป็นชื่อ
     * ผู้เดินทาง ไม่ใช่ชื่อแอดมิน
     */
    public function isBookedOnBehalfBy(?User $user): bool
    {
        return $user !== null
            && $this->user_id === $user->id
            && $user->hasAnyRole(['admin', 'operator']);
    }

    /**
     * ผู้ใช้รายนี้เข้าถึงการจองนี้ได้หรือไม่ (เจ้าของหรือสมาชิก active)
     */
    /**
     * สิทธิ์สมาชิก (BookingMember ที่ active) ของผู้ดูที่ผู้เรียกโหลดมาให้ล่วงหน้า —
     * user id => แถว หรือ null (= ไม่ได้เป็นสมาชิก) ไม่ใช่ attribute จึงไม่ถูก serialize
     *
     * @var array<int, BookingMember|null>
     */
    private array $primedMemberships = [];

    /**
     * บอกล่วงหน้าว่าผู้ใช้คนนี้เป็นสมาชิกของใบนี้ด้วยแถวไหน (null = ไม่ได้เป็น) — รายการจอง
     * โหลดสมาชิกภาพของผู้ดูมาทีเดียวแล้วส่งให้ทุกใบ แทนที่ BookingResource จะถามใบละ
     * 2 คิวรี (บัตรขึ้นรถ + ส่งต่อที่นั่ง)
     */
    public function primeMembership(int $userId, ?BookingMember $member): void
    {
        $this->primedMemberships[$userId] = $member;
    }

    /** BookingMember ที่ active ของผู้ใช้ในใบนี้ — ใช้ค่าที่ prime ไว้ถ้ามี ไม่งั้นถามฐานข้อมูล */
    public function activeMembershipOf(int $userId): ?BookingMember
    {
        if (array_key_exists($userId, $this->primedMemberships)) {
            return $this->primedMemberships[$userId];
        }

        return BookingMember::where('booking_id', $this->id)
            ->where('user_id', $userId)
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->first();
    }

    public function isAccessibleByUser(int $userId): bool
    {
        if ($this->user_id === $userId) {
            return true;
        }

        return $this->members()
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->where('user_id', $userId)
            ->exists();
    }

    /**
     * สถานะจุดนัดที่ยัง "ใช้ได้อยู่" — null เมื่อไม่เคยกด หรือกดไว้นานเกิน
     * [PICKUP_STATUS_TTL_HOURS]
     *
     * รายชื่อของสตาฟอ่านผ่านตัวนี้เสมอ ไม่อ่านคอลัมน์ตรง ๆ เพราะป้าย "ถึงแล้ว"
     * ที่ค้างจากรอบก่อนหน้าอันตรายกว่าการไม่มีป้ายเลย: มันทำให้รถออกโดยเชื่อว่า
     * คนคนนั้นอยู่บนรถแล้ว
     */
    public function freshPickupStatus(): ?string
    {
        if ($this->pickup_status === null || $this->pickup_status_at === null) {
            return null;
        }

        return $this->pickup_status_at->greaterThan(now()->subHours(self::PICKUP_STATUS_TTL_HOURS))
            ? $this->pickup_status
            : null;
    }

    /**
     * หมุดจุดรับระดับใบจองที่ "ใช้อยู่จริง" — null เมื่อใบนี้ใช้จุดรับตายตัว ไม่ได้ปัก
     * หรือหมุดถูกปฏิเสธ (กติกาเดียวกับที่หน้าสตาฟจัดกลุ่ม: จุดตายตัวชนะหมุดเสมอ)
     *
     * @return array{scope: string, label: ?string, lat: float, lng: float, note: ?string, map_url: string}|null
     */
    public function pickupPin(): ?array
    {
        if ($this->pickup_point_id
            || $this->custom_pickup_lat === null
            || $this->custom_pickup_lng === null
            || $this->custom_pickup_status === self::CUSTOM_PICKUP_REJECTED) {
            return null;
        }

        return self::pinPayload('booking', $this->custom_pickup_label, $this->custom_pickup_lat, $this->custom_pickup_lng, $this->custom_pickup_note);
    }

    /** รูปเดียวกันทั้งหมุดของใบจองและหมุดรายคน — หน้าสตาฟจะได้ไม่ต้องแยกสองแบบ */
    public static function pinPayload(string $scope, ?string $label, mixed $lat, mixed $lng, ?string $note): array
    {
        return [
            'scope' => $scope,
            'label' => $label,
            'lat' => (float) $lat,
            'lng' => (float) $lng,
            'note' => $note,
            'map_url' => sprintf('https://www.google.com/maps/search/?api=1&query=%s,%s', $lat, $lng),
        ];
    }

    public function installmentPayments(): HasMany
    {
        return $this->hasMany(InstallmentPayment::class)->orderBy('installment_no');
    }

    /**
     * แอดมินจองผ่านแอปแล้วข้ามขั้นชำระ (payment_method = admin_skip) — ใบจอง
     * อยู่ในบัญชีของแอดมินเอง ชื่อบนใบเสร็จ/คำทักในอีเมลจึงต้องเป็นผู้เดินทาง
     * ไม่ใช่ชื่อแอดมิน (ถ้าโอนใบจองให้บัญชีลูกค้าแล้ว ก็ใช้ชื่อบัญชีตามปกติ)
     */
    public function isStaffBookedForCustomer(): bool
    {
        return $this->payment_method === self::PAYMENT_METHOD_ADMIN_SKIP
            && (bool) $this->user?->hasAnyRole(['admin', 'operator']);
    }

    /**
     * ช่องทางที่เงินเข้ามาจริง ไว้แสดงบนใบเสร็จ/อีเมล — ใบที่แอดมินข้ามขั้นชำระ
     * แล้วลูกค้ามาจ่ายยอดค้างทีหลัง เงินเข้าทางยอดเพิ่มเติม (ล่าสุด) ไม่ใช่ admin_skip
     */
    public function settledPaymentMethod(): ?string
    {
        if ($this->payment_method === self::PAYMENT_METHOD_ADMIN_SKIP && (float) $this->paid_amount > 0) {
            return $this->extraPayments()->value('payment_method') ?? $this->payment_method;
        }

        return $this->payment_method;
    }

    /** การจ่ายยอดเพิ่มเติมหลังยืนยันแล้ว — ดู [extraDueAmount]. */
    public function extraPayments(): HasMany
    {
        return $this->hasMany(BookingExtraPayment::class)->latest('id');
    }

    /** คำขอ/การอนุญาตให้ขึ้นรถทั้งที่ยังค้างชำระ — ดู BoardingPaymentService */
    public function boardingAllowances(): HasMany
    {
        return $this->hasMany(BoardingAllowance::class)->latest('id');
    }

    /** ยอดค้างที่สตาฟรับหน้างาน (เงินสด/โอน) */
    public function onsitePayments(): HasMany
    {
        return $this->hasMany(OnsiteBookingPayment::class)->latest('id');
    }

    public function splitShares(): HasMany
    {
        return $this->hasMany(BookingSplitShare::class)->orderBy('id');
    }

    /** รายการชำระเงินผ่านเกตเวย์ (Beam) — หลายแถวได้ เพราะจ่ายกันคนละยอดคนละเวลา. */
    /** เงินเข้า Beam แล้วแต่ยังลงยอดของใบไม่สำเร็จ */
    public function unappliedPayments(): HasMany
    {
        return $this->hasMany(Payment::class)->unapplied();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function smsLogs(): HasMany
    {
        return $this->hasMany(SmsLog::class);
    }

    public function staffReviews(): HasMany
    {
        return $this->hasMany(StaffReview::class);
    }

    /**
     * รูปแบบเลขที่จอง: LLK-YYYYMMDD-NNNN โดย NNNN นับ 1 ใหม่ทุกวัน
     */
    private const REF_PATTERN = '/^LLK-\d{8}-(\d{4})$/';

    public static function generateRef(): string
    {
        $date = now()->format('Ymd');

        // อ่านลำดับจากเลขที่จองที่ตรงรูปแบบเท่านั้น — เลขที่ผิดรูปแบบต้องไม่ลาก
        // ให้ทั้งวันออกเลขซ้ำหรือพัง (substr ดิบ ๆ เคยตีคำว่า "9e18" เป็น
        // ทศนิยมยกกำลังจนแคสต์เป็น int ไม่ได้)
        $seq = static::whereDate('created_at', today())
            ->pluck('booking_ref')
            ->map(fn (?string $ref) => preg_match(self::REF_PATTERN, (string) $ref, $m) ? (int) $m[1] : 0)
            ->max() ?? 0;

        return sprintf('LLK-%s-%04d', $date, $seq + 1);
    }

    public static function generateQrCode(): string
    {
        return 'QR-'.strtoupper(Str::random(16));
    }

    /**
     * โค้ดของขวัญแบบอ่านง่าย 8 ตัว — ตัดอักขระที่สับสนง่าย (0/O, 1/I/L)
     * เพราะผู้รับต้องพิมพ์ตามที่เห็นจากแชท/การ์ดอวยพร
     */
    public static function generateGiftCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (static::where('gift_code', $code)->exists());

        return $code;
    }

    /**
     * ลิงก์เว็บสาธารณะสำหรับหน้า reveal ของขวัญ — ผู้ให้ส่งลิงก์นี้ให้ผู้รับ
     * (กดแล้วเปิดหน้าเปิดของขวัญบนเว็บ + ปุ่มเปิดในแอปเพื่อกดรับ)
     */
    public function giftUrl(): ?string
    {
        if (! $this->is_gift || empty($this->gift_code)) {
            return null;
        }

        return url('/gift/'.$this->gift_code);
    }

    /** มีคนในใบนี้ที่ออกตั๋วเครื่องบินแล้ว — ขั้น "คืนเต็มจำนวน" ใช้ไม่ได้อีก */
    public function hasTicketedPassenger(): bool
    {
        return $this->passengers->contains(fn (BookingPassenger $p) => $p->isTicketed());
    }

    /**
     * ชำระเงินครบทั้งการจองแล้วหรือยัง — เงื่อนไขก่อนให้ผู้รับกดรับของขวัญ
     * (ห้ามส่งของขวัญที่ยังมียอดค้างไปให้ผู้รับแบกภาระ)
     */
    public function isFullyPaid(): bool
    {
        if ($this->status !== 'confirmed') {
            return false;
        }

        $scheduledPaid = match ($this->payment_type ?? 'full') {
            'deposit' => $this->balance_paid_at !== null,
            'installment' => ! $this->installmentPayments()->where('status', '!=', 'paid')->exists(),
            default => true,
        };

        return $scheduledPaid && $this->extraDueAmount() <= 0;
    }

    /**
     * ยอดเพิ่มเติมที่ลูกค้ายังต้องจ่าย บนใบที่ยืนยันแล้ว
     *
     * = ยอดรวม − ที่รับมาแล้ว − ที่แอดมินยกเว้น − ยอดที่นัดจ่ายไว้แล้ว (ยอดคงเหลือของ
     * มัดจำ/แบ่งจ่าย และงวดที่ยังไม่จ่าย) ยอดนัดจ่ายพวกนั้นมีทางจ่ายของมันอยู่แล้ว ที่นี่
     * จึงเหลือแค่ส่วนที่ "ไม่มีทางจ่าย": ใบที่แอดมินข้ามการชำระเงินแล้วให้ลูกค้าจ่ายทีหลัง
     * และยอดที่แอดมินเพิ่มของ/ปรับขึ้นหลังยืนยัน
     *
     * ต่ำกว่า 1 บาทถือว่าครบ — เศษสตางค์จากการปัดมัดจำรายคนไม่ควรกลายเป็นการทวงเงิน
     */
    public function extraDueAmount(): float
    {
        if ($this->status !== 'confirmed' || $this->awaitsNewRound()) {
            return 0.0;
        }

        $scheduled = 0.0;

        if ($this->balance_paid_at === null && (float) $this->balance_amount > 0
            && in_array($this->payment_type, ['deposit'], true)) {
            $scheduled += (float) $this->balance_amount;
        }

        if ($this->payment_type === 'installment') {
            $installments = $this->relationLoaded('installmentPayments')
                ? $this->installmentPayments
                : $this->installmentPayments()->get();
            $scheduled += (float) $installments->where('status', '!=', 'paid')->sum('amount');
        }

        $due = (float) $this->total_amount
            - (float) $this->paid_amount
            - (float) $this->waived_amount
            - $scheduled;

        return $due < 1 ? 0.0 : round($due, 2);
    }

    /**
     * คืนค่า share token สำหรับลิงก์ติดตามรถแบบสาธารณะ สร้างใหม่ถ้ายังไม่มี
     */
    public function ensureShareToken(): string
    {
        if (empty($this->share_token)) {
            do {
                $token = Str::lower(Str::random(12));
            } while (static::where('share_token', $token)->exists());

            $this->forceFill(['share_token' => $token])->save();
        }

        return $this->share_token;
    }

    public function shareUrl(): string
    {
        return url('/track/'.$this->ensureShareToken());
    }

    /**
     * คืนค่า token ของการ์ดนับถอยหลังที่เอาไว้แชร์ลงสตอรี่/ฟีด สร้างใหม่ถ้ายังไม่มี
     *
     * ห้ามใช้ [share_token] แทน — ตัวนั้นเปิดหน้าติดตามรถแบบเรียลไทม์ ถ้าเอาไป
     * แปะไว้ในโพสต์สาธารณะก็เท่ากับถ่ายทอดตำแหน่งผู้โดยสารให้คนทั้งอินเทอร์เน็ต
     */
    public function ensureStoryToken(): string
    {
        if (empty($this->story_token)) {
            do {
                $token = Str::lower(Str::random(12));
            } while (static::where('story_token', $token)->exists());

            $this->forceFill(['story_token' => $token])->save();
        }

        return $this->story_token;
    }

    public function storyUrl(): string
    {
        return url('/s/'.$this->ensureStoryToken());
    }

    /**
     * คืนค่า token สำหรับลิงก์กรอกวันเกิดของผู้เดินทางทั้งการจอง (กรณีจองแทนเพื่อน)
     * สร้างใหม่ถ้ายังไม่มี
     */
    public function ensureBirthdateToken(): string
    {
        if (empty($this->birthdate_token)) {
            do {
                $token = Str::lower(Str::random(16));
            } while (static::where('birthdate_token', $token)->exists());

            $this->forceFill(['birthdate_token' => $token])->save();
        }

        return $this->birthdate_token;
    }

    public function birthdateUrl(): string
    {
        return url('/booking-birthdate/'.$this->ensureBirthdateToken());
    }

    /**
     * คืนค่า token สำหรับลิงก์กรอกเอกสารเดินทางของผู้เดินทางทั้งการจอง
     * ใช้กับการจองทริปต่างประเทศที่เข้ามาจากช่องทางที่ยังถามพาสปอร์ตไม่ได้
     */
    public function ensurePassportToken(): string
    {
        if (empty($this->passport_token)) {
            do {
                $token = Str::lower(Str::random(16));
            } while (static::where('passport_token', $token)->exists());

            $this->forceFill(['passport_token' => $token])->save();
        }

        return $this->passport_token;
    }

    public function passportUrl(): string
    {
        return url('/booking-passport/'.$this->ensurePassportToken());
    }

    /**
     * โทเคนของ "ใบเดินทาง" — หน้าสรุปก่อนเดินทางที่เปิดได้โดยไม่ต้องล็อกอิน
     *
     * ห้ามใช้โทเคนตัวอื่นแทน: [share_token] เปิดตำแหน่งรถแบบเรียลไทม์,
     * [payment_token] เปิดหน้าจ่ายเงิน — ใบเดินทางถูกส่งต่อให้คนที่บ้านเป็นปกติ
     * จึงต้องเป็นโทเคนที่เพิกถอนแยกได้และไม่พ่วงสิทธิ์อะไรติดไปด้วย
     */
    public function ensureBriefToken(): string
    {
        if (empty($this->brief_token)) {
            do {
                $token = Str::lower(Str::random(14));
            } while (static::where('brief_token', $token)->exists());

            $this->forceFill(['brief_token' => $token])->save();
        }

        return $this->brief_token;
    }

    public function briefUrl(): string
    {
        return url('/t/'.$this->ensureBriefToken());
    }

    /**
     * ผู้เดินทางที่ยังขาดเอกสารเดินทาง — ว่างเสมอสำหรับทริปในประเทศ และทริปที่
     * ใช้เอกสารฉบับจริงหน้างาน คนที่เลือกให้ทีมงานทำ Border Pass ก็ไม่นับ
     *
     * ครบ = มีทั้งชื่อภาษาอังกฤษ เลขพาสปอร์ต และวันหมดอายุ ขาดอย่างใดอย่างหนึ่ง
     * ก็ออกตั๋วไม่ได้ จึงนับว่ายังไม่ครบทั้งคน
     */
    public function passengersMissingPassport(): Collection
    {
        $trip = $this->schedule?->trip;
        if (! $trip?->collectsPassport()) {
            return collect();
        }

        return $this->passengers
            ->filter(fn ($passenger) => $trip->needsPassportFor($passenger->travel_document, $passenger->nationality))
            ->filter(fn ($passenger) => blank($passenger->name_en)
            || blank($passenger->passport_no)
            || blank($passenger->passport_expires_at));
    }

    public function needsPassportInfo(): bool
    {
        return $this->passengersMissingPassport()->isNotEmpty();
    }

    /**
     * คืนค่า payment token สำหรับลิงก์ชำระค่างวดแบบสาธารณะ สร้างใหม่ถ้ายังไม่มี
     */
    public function ensurePaymentToken(): string
    {
        if (empty($this->payment_token)) {
            do {
                $token = Str::lower(Str::random(12));
            } while (static::where('payment_token', $token)->exists());

            $this->forceFill(['payment_token' => $token])->save();
        }

        return $this->payment_token;
    }

    public function payUrl(): string
    {
        return url('/pay/'.$this->ensurePaymentToken());
    }

    /**
     * โทเคนของหน้าเลือกรอบใหม่แบบไม่ต้องล็อกอิน (รอบเดิมถูกเลื่อนเพราะเหตุสุดวิสัย)
     * ยาวกว่าโทเคนจ่ายเงิน เพราะลิงก์นี้ย้ายใบจองได้จริงโดยไม่ต้องมีบัญชี
     */
    public function ensureRescheduleToken(): string
    {
        if (empty($this->reschedule_token)) {
            do {
                $token = Str::lower(Str::random(32));
            } while (static::where('reschedule_token', $token)->exists());

            $this->forceFill(['reschedule_token' => $token])->save();
        }

        return $this->reschedule_token;
    }

    public function rescheduleUrl(): string
    {
        return url('/reschedule/'.$this->ensureRescheduleToken());
    }

    /**
     * กำหนดเส้นตายสำหรับการแก้ไขการจอง — ก่อนวันออกเดินทางจริง 1 วัน (สิ้นสุดปลายวัน)
     * ใช้ departs_at ถ้ารอบนั้นรถออกคืนก่อนวันทริป
     */
    public function modificationDeadline(): ?Carbon
    {
        $schedule = $this->relationLoaded('schedule') ? $this->schedule : $this->schedule()->first();

        return $schedule?->effectiveDepartureDate()?->subDay()->endOfDay();
    }

    /**
     * ลูกค้าแก้ไขการจองได้หรือไม่ — สถานะต้อง active และยังไม่เลยเส้นตาย
     */
    public function canBeModified(): bool
    {
        if (! in_array($this->status, self::MODIFIABLE_STATUSES, true)) {
            return false;
        }

        $deadline = $this->modificationDeadline();

        return $deadline !== null && now()->lte($deadline);
    }

    /**
     * เส้นตายการเปลี่ยนวันเดินทาง — ก่อนวันออกเดินทางจริงอย่างน้อย RESCHEDULE_LEAD_DAYS วัน
     *
     * ใบที่ถูกเลื่อนเพราะเหตุสุดวิสัยใช้กรอบของสิทธิ์นั้นแทน: เลือกรอบที่ออกได้ถึง
     * `force_majeure_until` (ไม่ติดกติกา 20 วัน เพราะรอบเดิมไม่ได้ออกอยู่แล้ว)
     */
    public function rescheduleDeadline(): ?Carbon
    {
        if ($this->awaitsNewRound()) {
            return $this->forceMajeureDeadline();
        }

        $schedule = $this->relationLoaded('schedule') ? $this->schedule : $this->schedule()->first();

        return $schedule?->effectiveDepartureDate()?->subDays(self::RESCHEDULE_LEAD_DAYS)->endOfDay();
    }

    /**
     * เปลี่ยนวันเดินทางได้หรือไม่ — สถานะ active, ยังไม่เคยเปลี่ยน (ครั้งเดียว),
     * และยังไม่เลยเส้นตาย 20 วันก่อนเดินทาง
     */
    public function canBeRescheduled(): bool
    {
        if (! in_array($this->status, self::MODIFIABLE_STATUSES, true)) {
            return false;
        }

        // สิทธิ์เลือกรอบใหม่จากเหตุสุดวิสัยแยกขาดจากสิทธิ์เลื่อนปกติ (เงื่อนไขข้อ 6)
        // — ไม่นับรวมกับ "ได้ครั้งเดียว" และไม่ติดเส้นตาย 20 วัน
        if ($this->awaitsNewRound()) {
            return $this->canChooseForceMajeureRound();
        }

        if ($this->rescheduled_at !== null) {
            return false;
        }

        $deadline = $this->rescheduleDeadline();

        return $deadline !== null && now()->lte($deadline);
    }

    /**
     * ครั้งล่าสุดที่ใบนี้ถูกย้ายไปรอบอื่น (ลูกค้าเลื่อนวันเอง หรือเลือกรอบใหม่หลัง
     * เหตุสุดวิสัย) — การแจ้งเตือนก่อนเดินทางที่ส่งไปก่อนหน้านี้เป็นของรอบเดิม
     * จึงไม่นับเป็น "ส่งแล้ว" สำหรับรอบใหม่
     */
    public function roundChangedAt(): ?Carbon
    {
        $times = array_filter([$this->rescheduled_at, $this->force_majeure_resolved_at]);

        return $times ? max($times) : null;
    }

    // ── เลื่อนเพราะเหตุสุดวิสัย (น้ำป่า พายุ อุทยานสั่งปิด) ─────────────────────

    /**
     * รอบของใบนี้ถูกยกเลิกเพราะเหตุสุดวิสัย และลูกค้ายังไม่ได้เลือกรอบใหม่
     *
     * ไม่ดูเส้นตาย — ใบที่หมดสิทธิ์แล้วก็ยัง "รอ" อยู่ (ทีมงานต้องปิดเรื่องเอง)
     * แค่เลือกเองไม่ได้แล้ว ดู [canChooseForceMajeureRound]
     */
    public function awaitsNewRound(): bool
    {
        return $this->force_majeure_at !== null
            && $this->force_majeure_resolved_at === null
            && in_array($this->status, self::MODIFIABLE_STATUSES, true);
    }

    /**
     * เลือกรอบใหม่เองได้ถึงสิ้นวันนี้ (เวลาไทย)
     *
     * รอบที่ไม่ออกเพราะคนไม่ครบมีกำหนดตัดสินใจ (postpone_decide_by) ที่สั้นกว่ากรอบ
     * รอบใหม่ — ต้องตัดสินใจภายในวันนั้น แม้รอบที่เลือกจะออกหลังจากนั้นก็ได้
     */
    public function forceMajeureDeadline(): ?Carbon
    {
        $dates = array_filter([
            $this->force_majeure_until?->toDateString(),
            $this->postpone_decide_by?->toDateString(),
        ]);

        return $dates
            ? Carbon::parse(min($dates), 'Asia/Bangkok')->endOfDay()
            : null;
    }

    /**
     * การเลื่อนครั้งนี้เป็นแบบไหน — null เมื่อไม่เคยถูกเลื่อน
     * ใบเก่าก่อนมีคอลัมน์ postpone_kind เป็นเหตุสุดวิสัยทั้งหมด
     */
    public function postponeKind(): ?string
    {
        if ($this->force_majeure_at === null) {
            return null;
        }

        return $this->postpone_kind ?: ForceMajeureService::KIND_FORCE_MAJEURE;
    }

    /** รอบเดิมไม่ได้ออกเพราะผู้ร่วมทริปไม่ครบ (ไม่ใช่เหตุสุดวิสัย) */
    public function isUnderfilledPostponement(): bool
    {
        return $this->postponeKind() === ForceMajeureService::KIND_UNDERFILLED;
    }

    /**
     * ใบนี้มีสิทธิ์ได้เงินคืนเต็มจำนวน — รอบไม่ออกเพราะคนไม่ครบเป็นการตัดสินใจของเรา
     * จึงคืนทุกบาทที่จ่ายมา (รวมมัดจำ) ตราบใดที่ใบยังค้างอยู่บนรอบนั้น ใบที่เลือกรอบใหม่
     * ไปแล้วกลับไปใช้นโยบายยกเลิกปกติของรอบใหม่
     */
    public function owesUnderfilledFullRefund(): bool
    {
        return $this->isUnderfilledPostponement()
            && (int) $this->schedule_id === (int) $this->force_majeure_schedule_id;
    }

    /**
     * คืนทุกบาทที่จ่ายมา (รวมมัดจำและบัตรของขวัญ) — เราเป็นฝ่ายยกเลิก: ทริปไม่ออก
     * (RefundService::cancelSchedule) หรือรอบที่คนไม่ครบแล้วลูกค้ายังค้างอยู่บนรอบนั้น
     */
    public function owesFullRefund(): bool
    {
        return (bool) $this->refund_full || $this->owesUnderfilledFullRefund();
    }

    /** ขอรับเงินคืนเต็มจำนวนแทนการเลือกรอบใหม่ได้ไหม */
    public function canRequestUnderfilledRefund(): bool
    {
        return $this->isUnderfilledPostponement() && $this->awaitsNewRound();
    }

    /** บัญชีรับเงินคืนแบบปิดเลขกลาง สำหรับแสดงให้ลูกค้าเห็นว่ากรอกอะไรไว้ */
    public function refundAccountSummary(): ?string
    {
        $account = $this->refund_account;

        if (! is_array($account) || empty($account['number'])) {
            return null;
        }

        $number = (string) $account['number'];

        return trim(($account['bank'] ?? '').' ••••'.substr($number, -4));
    }

    /** ยังอยู่ในกรอบเวลาที่ลูกค้าเลือกรอบใหม่เองได้ไหม */
    public function canChooseForceMajeureRound(): bool
    {
        $deadline = $this->forceMajeureDeadline();

        return $this->awaitsNewRound()
            && $deadline !== null
            && now('Asia/Bangkok')->lte($deadline);
    }

    /**
     * ใบที่ยังรอลูกค้าเลือกรอบใหม่ — ระหว่างนี้หยุดทวงยอดค้างชำระไว้ก่อน
     * (วันครบกำหนดคิดจากวันเดินทางเดิมที่ไม่มีแล้ว) แล้วค่อยเลื่อนตามรอบใหม่
     */
    public function scopeAwaitingNewRound($query)
    {
        return $query->whereNotNull('bookings.force_majeure_at')
            ->whereNull('bookings.force_majeure_resolved_at');
    }

    public function scopeNotAwaitingNewRound($query)
    {
        return $query->where(fn ($q) => $q->whereNull('bookings.force_majeure_at')
            ->orWhereNotNull('bookings.force_majeure_resolved_at'));
    }

    public function forceMajeureSchedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'force_majeure_schedule_id');
    }

    /** ที่นั่งในรอบใหม่ที่กันไว้ให้ใบนี้ก่อนคนทั่วไป (ดู ForceMajeureSeatHold) */
    public function forceMajeureHolds(): HasMany
    {
        return $this->hasMany(ForceMajeureSeatHold::class);
    }

    /**
     * วันสุดท้ายที่ใบนี้ควรส่งเอกสาร/เซ็นแบบฟอร์ม (วันไทย) — [$roundDue] คือกำหนดของรอบ
     * (ไม่ส่ง = 7 วันก่อนเดินทาง) ใบที่จองเข้ามาตอนพ้นกำหนดของรอบไปแล้ว ได้เวลาถึง
     * พรุ่งนี้ (ไม่เลยวันก่อนเดินทาง) — ไม่งั้นลูกค้าเห็น "เลยกำหนด" สีแดงทันทีที่จองเสร็จ
     */
    public function paperworkDueDate(?CarbonInterface $roundDue = null): ?CarbonImmutable
    {
        $tz = TripSchedule::BOOKING_TIMEZONE;
        $due = $roundDue
            ? CarbonImmutable::parse($roundDue->toDateString(), $tz)
            : $this->schedule?->paperworkDueDate();

        if (! $due || ! $this->created_at) {
            return $due;
        }

        $booked = CarbonImmutable::parse($this->created_at->copy()->timezone($tz)->toDateString(), $tz);
        if ($booked->lt($due)) {
            return $due;
        }

        $grace = $booked->addDay();
        $departure = $this->schedule?->departure_date;
        if ($departure) {
            $lastDay = CarbonImmutable::parse($departure->toDateString(), $tz)->subDay();
            $grace = $grace->gt($lastDay) ? ($lastDay->lt($booked) ? $booked : $lastDay) : $grace;
        }

        return $grace;
    }
}
