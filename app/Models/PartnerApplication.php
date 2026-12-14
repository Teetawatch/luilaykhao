<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ใบสมัครพาร์ทเนอร์ช่วยขาย — ดู App\Services\PartnerApplicationService
 *
 * pending → approved (เปิดบัญชีพาร์ทเนอร์) · pending → needs_info → (ผู้สมัครแก้แล้วส่งใหม่) → pending
 * pending/needs_info → rejected (ทีมงาน) · pending/needs_info → withdrawn (ผู้สมัครถอนเอง)
 */
class PartnerApplication extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_NEEDS_INFO = 'needs_info';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_WITHDRAWN = 'withdrawn';

    public const STATUSES = [
        self::STATUS_PENDING, self::STATUS_NEEDS_INFO, self::STATUS_APPROVED,
        self::STATUS_REJECTED, self::STATUS_WITHDRAWN,
    ];

    /** ใบที่ยังรอผล — มีได้ใบเดียวต่อบัญชี */
    public const OPEN_STATUSES = [self::STATUS_PENDING, self::STATUS_NEEDS_INFO];

    /** ไม่ผ่านแล้วสมัครใหม่ได้หลังจากนี้ */
    public const REAPPLY_AFTER_DAYS = 30;

    /** ช่องทางที่จะเอาลิงก์ไปขาย */
    public const CHANNEL_TYPES = [
        'facebook' => 'เพจ/กลุ่ม Facebook',
        'instagram' => 'Instagram',
        'tiktok' => 'TikTok',
        'youtube' => 'YouTube',
        'line' => 'LINE OA / กลุ่ม LINE',
        'website' => 'เว็บไซต์ / บล็อก',
        'other' => 'อื่น ๆ (เช่น ขายให้คนรู้จัก บริษัท ชมรม)',
    ];

    public const MAX_CHANNELS = 6;

    protected $fillable = [
        'user_id', 'status', 'display_name', 'phone', 'desired_code', 'channels', 'plan', 'experience',
        'payout_account', 'terms_accepted_at', 'review_message', 'reviewed_by_id', 'reviewed_at',
        'admin_note', 'partner_id', 'id_card_image', 'bank_book_image', 'terms_version', 'terms_snapshot', 'terms_ip',
    ];

    protected $hidden = ['payout_account', 'id_card_image', 'bank_book_image'];

    protected function casts(): array
    {
        return [
            'channels' => 'array',
            'payout_account' => 'encrypted:array',
            'terms_accepted_at' => 'datetime',
            'terms_snapshot' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }
}
