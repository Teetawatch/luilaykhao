<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * บัตรที่ลูกค้าบันทึกไว้ — เก็บแค่ token ของ Beam กับข้อมูลไว้โชว์
 *
 * เลขบัตรเต็มและ CVV ไม่เคยถึงเซิร์ฟเวอร์เรา token ไม่เคยออกไปหา client (hidden)
 * ฝั่ง client อ้างบัตรด้วย id ของแถวนี้เท่านั้น
 */
class SavedCard extends Model
{
    /** บัตรต่อบัญชี — เกินนี้ต้องลบใบเก่าก่อน. */
    public const MAX_PER_USER = 5;

    public const BRANDS = ['visa', 'mastercard', 'jcb', 'amex', 'unionpay', 'other'];

    protected $fillable = [
        'user_id', 'card_token', 'card_token_hash', 'brand', 'last4',
        'expiry_month', 'expiry_year', 'holder_name', 'last_used_at',
    ];

    protected $hidden = ['card_token', 'card_token_hash'];

    protected function casts(): array
    {
        return [
            'card_token' => 'encrypted',
            'expiry_month' => 'integer',
            'expiry_year' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** บัตรหมดอายุเมื่อสิ้นเดือนที่พิมพ์บนบัตร (เวลาไทย). */
    public function isExpired(?Carbon $now = null): bool
    {
        $now ??= now('Asia/Bangkok');
        $endOfExpiry = Carbon::create($this->expiry_year, $this->expiry_month, 1, 0, 0, 0, 'Asia/Bangkok')
            ->endOfMonth();

        return $now->gt($endOfExpiry);
    }

    /** @return array<string, mixed> */
    public function toClientArray(): array
    {
        return [
            'id' => $this->id,
            'brand' => $this->brand,
            'last4' => $this->last4,
            'expiry_month' => $this->expiry_month,
            'expiry_year' => $this->expiry_year,
            'holder_name' => $this->holder_name,
            'expired' => $this->isExpired(),
            'last_used_at' => $this->last_used_at?->toISOString(),
        ];
    }
}
