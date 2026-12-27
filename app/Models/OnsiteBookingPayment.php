<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * เงินค้างของใบจองที่สตาฟรับหน้างาน — ใครรับ เมื่อไร เท่าไร ปิดยอดอะไรไปบ้าง
 *
 * ตัวเงินลงใบจองผ่าน service ชำระเงินเดิมแล้ว แถวนี้เป็นหลักฐานและที่มาของยอด
 * "เงินสดอยู่กับใคร" ใน OnsiteMoneyService
 */
class OnsiteBookingPayment extends Model
{
    public const METHOD_CASH = 'cash';

    public const METHOD_TRANSFER = 'transfer';

    public const METHODS = [self::METHOD_CASH, self::METHOD_TRANSFER];

    protected $fillable = [
        'booking_id', 'schedule_id', 'amount', 'method', 'slip_path', 'note', 'breakdown',
        'collected_by_id', 'collected_at', 'client_request_id',
        'voided_at', 'voided_by_id', 'void_reason',
    ];

    protected $hidden = ['client_request_id', 'slip_path'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'breakdown' => 'array',
            'collected_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'schedule_id');
    }

    public function collectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_id');
    }
}
