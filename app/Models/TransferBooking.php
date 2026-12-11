<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * รถรับส่งหนึ่งเที่ยว ผูกกับใบจองทริปเสมอ — ดู [TransferBookingService]
 *
 * service_date + pickup_time เป็นเวลาไทยแบบ wall-clock (เหมือน departs_at)
 * ยอด price ถูกรวมเข้า bookings.transfers_total + total_amount ตั้งแต่ตอนสั่ง
 * เที่ยวที่ยกเลิกตอนยังไม่จ่ายจึงต้องถอดยอดออกจากใบจองด้วย
 */
class TransferBooking extends Model
{
    public const STATUS_AWAITING = 'awaiting_payment';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** สถานะที่ยังเป็นงานที่ต้องวิ่ง */
    public const OPEN_STATUSES = [self::STATUS_AWAITING, self::STATUS_CONFIRMED];

    protected $fillable = [
        'ref', 'transfer_service_id', 'booking_id', 'user_id', 'direction', 'service_date', 'pickup_time',
        'place_name', 'place_address', 'place_lat', 'place_lng', 'flight_number', 'flight_time',
        'passengers', 'luggage', 'vehicle_key', 'vehicle_label', 'price', 'contact_name', 'contact_phone',
        'note', 'status', 'vehicle_id', 'driver_id', 'provider_name', 'provider_license_no', 'vehicle_plate',
        'vehicle_desc', 'driver_name', 'driver_phone', 'cost', 'admin_note', 'paid_at', 'assigned_at',
        'completed_at', 'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'service_date' => 'date:Y-m-d',
            'place_lat' => 'float',
            'place_lng' => 'float',
            'passengers' => 'integer',
            'luggage' => 'integer',
            'price' => 'decimal:2',
            'cost' => 'decimal:2',
            'paid_at' => 'datetime',
            'assigned_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(TransferService::class, 'transfer_service_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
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

    public static function generateRef(): string
    {
        do {
            $ref = 'LLK-TR-'.now('Asia/Bangkok')->format('ymd').'-'.strtoupper(Str::random(4));
        } while (self::where('ref', $ref)->exists());

        return $ref;
    }

    /** เวลารับจริง (เวลาไทย) */
    public function pickupAt(): Carbon
    {
        return Carbon::parse($this->service_date->toDateString().' '.$this->pickup_time, 'Asia/Bangkok');
    }

    public function isAssigned(): bool
    {
        return $this->assigned_at !== null;
    }
}
