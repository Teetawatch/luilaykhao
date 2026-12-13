<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * คำขอเหมารถตู้หนึ่งใบ — ดู [VanHireService]
 *
 * requested → awaiting_payment (ทีมงานยืนยันรถว่าง + ราคา) → payment_review (แนบสลิป)
 * → confirmed (ตรวจสลิปผ่าน หรือจ่ายผ่าน Beam) → completed
 * ทางออก: declined (รถไม่ว่าง) · expired (ไม่จ่ายทัน / ไม่มีใครตอบก่อนวันใช้รถ) · cancelled
 *
 * start_date / end_date เก็บเป็น Y-m-d เปล่า ๆ (mutator) เพื่อเทียบเป็นสตริงได้ เหมือนที่พัก
 */
class VanHire extends Model
{
    public const STATUS_REQUESTED = 'requested';

    public const STATUS_AWAITING_PAYMENT = 'awaiting_payment';

    public const STATUS_PAYMENT_REVIEW = 'payment_review';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    /** ยังเป็นงานที่ต้องตามต่อ */
    public const OPEN_STATUSES = [
        self::STATUS_REQUESTED, self::STATUS_AWAITING_PAYMENT, self::STATUS_PAYMENT_REVIEW, self::STATUS_CONFIRMED,
    ];

    /** ใบที่จองรถคันนั้นไว้แล้ว — ใช้กันรถชนวัน */
    public const HOLDING_STATUSES = [self::STATUS_PAYMENT_REVIEW, self::STATUS_CONFIRMED];

    public const REFUND_PENDING = 'pending';

    public const REFUND_DONE = 'refunded';

    protected $fillable = [
        'ref', 'van_hire_package_id', 'user_id', 'start_date', 'end_date', 'days', 'start_time',
        'pickup_name', 'pickup_address', 'pickup_lat', 'pickup_lng', 'itinerary', 'passengers', 'luggage',
        'vehicle_key', 'vehicle_label', 'price_per_day', 'price_per_day_max', 'overnight_nights', 'overnight_fee', 'total_amount', 'contact_name', 'contact_phone', 'note',
        'status', 'quote_note', 'decline_reason', 'quoted_at', 'payment_due_at', 'payment_method', 'payment_ref',
        'slip_path', 'slip_status', 'slip_uploaded_at', 'slip_reject_reason', 'paid_amount', 'paid_at',
        'payment_reviewed_by_id', 'vehicle_id', 'driver_id', 'provider_name', 'provider_license_no',
        'vehicle_plate', 'vehicle_desc', 'vehicle_photo', 'driver_name', 'driver_phone', 'driver_photo', 'cost', 'admin_note', 'assigned_at',
        'completed_at', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'refund_amount', 'refund_status',
        'refunded_at', 'refund_note',
    ];

    /**
     * ยอดสูงสุดของช่วงราคา (ราคาสูงสุดต่อวัน × วัน + ค่าค้างคืน) — เฉพาะใบที่ยังรอทีมงานยืนยันราคา
     * ทีมงานยืนยันแล้ว (หรือแก้ยอด) = ยอดเดียวใน total_amount
     */
    public function totalAmountMax(): ?float
    {
        if ($this->status !== self::STATUS_REQUESTED || $this->price_per_day_max === null) {
            return null;
        }
        $max = (float) $this->price_per_day_max * (int) $this->days
            + (int) $this->overnight_nights * (float) ($this->overnight_fee ?? 0);

        return $max > (float) $this->total_amount ? round($max, 2) : null;
    }

    protected function casts(): array
    {
        return [
            'pickup_lat' => 'float',
            'pickup_lng' => 'float',
            'days' => 'integer',
            'passengers' => 'integer',
            'luggage' => 'integer',
            'price_per_day' => 'decimal:2',
            'price_per_day_max' => 'decimal:2',
            'overnight_nights' => 'integer',
            'overnight_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'cost' => 'decimal:2',
            'refund_amount' => 'decimal:2',
            'quoted_at' => 'datetime',
            'payment_due_at' => 'datetime',
            'slip_uploaded_at' => 'datetime',
            'paid_at' => 'datetime',
            'assigned_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    protected function startDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value === null ? null : Carbon::parse($value)->startOfDay(),
            set: fn ($value) => $value === null ? null : Carbon::parse($value)->toDateString(),
        );
    }

    protected function endDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value === null ? null : Carbon::parse($value)->startOfDay(),
            set: fn ($value) => $value === null ? null : Carbon::parse($value)->toDateString(),
        );
    }

    public static function generateRef(): string
    {
        do {
            $ref = 'LLK-VAN-'.now('Asia/Bangkok')->format('ymd').'-'.strtoupper(Str::random(4));
        } while (self::where('ref', $ref)->exists());

        return $ref;
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(VanHirePackage::class, 'van_hire_package_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /**
     * รูปรถของงานนี้ — รูปที่แนบตอนจัดรถมาก่อน แล้วตามด้วยรูปในทะเบียนรถ
     *
     * @return list<string>
     */
    public function vehiclePhotos(): array
    {
        $urls = [$this->vehicle_photo];
        if ($this->vehicle) {
            array_push($urls, ...array_values((array) $this->vehicle->images));
        }
        $urls = array_map(fn ($url) => trim((string) $url), $urls);

        return array_slice(array_values(array_unique(array_filter($urls, fn (string $url) => $url !== ''))), 0, 6);
    }

    /** รูปคนขับของงานนี้ — ที่แนบตอนจัดรถ → ทะเบียนคนขับ → รูปคนขับในทะเบียนรถ */
    public function driverPhoto(): ?string
    {
        foreach ([$this->driver_photo, $this->driver?->photo, $this->vehicle?->driver_photo] as $url) {
            if (filled($url)) {
                return (string) $url;
            }
        }

        return null;
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    public function isAssigned(): bool
    {
        return $this->assigned_at !== null && filled($this->vehicle_plate);
    }

    public function canPay(): bool
    {
        return $this->status === self::STATUS_AWAITING_PAYMENT
            && ($this->payment_due_at === null || $this->payment_due_at->isFuture());
    }

    /** ลูกค้ายกเลิกเองได้จนถึงวันก่อนวันใช้รถ — วันใช้รถแล้วต้องคุยกับทีมงาน */
    public function canCancel(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true)
            && $this->start_date->toDateString() > now('Asia/Bangkok')->toDateString();
    }

    /**
     * เหตุที่ยังลบใบนี้ไม่ได้ (null = ลบได้) — กติกาเดียวกับใบจองที่พัก:
     * ใบที่ยังไม่จบต้องยกเลิกก่อน, เงินคืนค้างต้องบันทึกโอนคืนก่อน,
     * เงิน Beam ที่เข้ามาหลังใบปิด (van_hire_not_payable) ต้องคืนลูกค้าก่อน ไม่งั้นร่องรอยหาย
     */
    public function deletionProblem(): ?string
    {
        if (in_array($this->status, self::OPEN_STATUSES, true)) {
            return 'ใบ '.$this->ref.' ยังไม่จบ กรุณายกเลิกหรือปฏิเสธก่อนลบ';
        }

        if ($this->refund_status === self::REFUND_PENDING) {
            return 'ใบ '.$this->ref.' ยังมีเงินคืนลูกค้าค้างอยู่ กรุณาบันทึกการคืนเงินก่อนลบ';
        }

        if ($this->payments()->where('failure_code', 'van_hire_not_payable')->exists()) {
            return 'ใบ '.$this->ref.' มีเงินผ่าน Beam ที่ต้องคืนลูกค้า กรุณาคืนเงินให้เรียบร้อยก่อนลบ';
        }

        return null;
    }

    public function webUrl(): string
    {
        return url('/van-hire/bookings/'.$this->ref);
    }
}
