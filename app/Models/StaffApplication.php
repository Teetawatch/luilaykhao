<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ใบสมัครสตาฟฟรีแลนซ์ — ดู App\Services\StaffApplicationService
 *
 * pending → approved (ได้สิทธิ์ staff) · pending → needs_info → (ผู้สมัครแก้แล้วส่งใหม่) → pending
 * pending/needs_info → rejected (ทีมงาน) · pending/needs_info → withdrawn (ผู้สมัครถอนเอง)
 */
class StaffApplication extends Model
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

    /** ใบที่ยังรอผลอยู่ — มีได้ใบเดียวต่อบัญชี */
    public const OPEN_STATUSES = [self::STATUS_PENDING, self::STATUS_NEEDS_INFO];

    public const POSITIONS = [
        'leader' => 'หัวหน้าทริป',
        'assistant' => 'ผู้ช่วยสตาฟ',
        'photographer' => 'ช่างภาพ',
        'driver' => 'คนขับรถ',
    ];

    public const SKILLS = [
        'first_aid' => 'ปฐมพยาบาล / CPR',
        'english' => 'สื่อสารภาษาอังกฤษ',
        'chinese' => 'สื่อสารภาษาจีน',
        'swimming' => 'ว่ายน้ำแข็ง',
        'diving' => 'ดำน้ำ (มีบัตร)',
        'cooking' => 'ทำอาหารในทริป',
    ];

    /** ภาคเดียวกับ Place::REGIONS */
    public const REGIONS = Place::REGIONS;

    public const AVAILABILITY = [
        'weekends' => 'เสาร์–อาทิตย์และวันหยุด',
        'weekdays' => 'วันธรรมดา',
        'anytime' => 'ได้ทุกวัน',
    ];

    /** สมัครได้ตั้งแต่อายุเท่านี้ */
    public const MIN_AGE = 18;

    /** ไม่ผ่านแล้วสมัครใหม่ได้เมื่อครบกี่วัน */
    public const REAPPLY_AFTER_DAYS = 30;

    protected $fillable = [
        'user_id', 'status', 'full_name', 'nickname', 'phone', 'line_id', 'birth_date', 'province',
        'id_card_number', 'id_card_image', 'photo', 'positions', 'skills', 'regions', 'availability',
        'experience_years', 'experience', 'emergency_contact_name', 'emergency_contact_phone',
        'consented_at', 'consent_ip', 'submitted_at', 'reviewed_by_id', 'reviewed_at',
        'review_message', 'admin_note',
    ];

    protected $hidden = ['id_card_number', 'consent_ip'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'id_card_number' => 'encrypted',
            'positions' => 'array',
            'skills' => 'array',
            'regions' => 'array',
            'experience_years' => 'integer',
            'consented_at' => 'datetime',
            'submitted_at' => 'datetime',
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

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /** เลขบัตรแบบปิดบัง ให้ผู้สมัครเห็นว่ากรอกไว้แล้ว — x-xxxx-xxxxx-12-3 */
    public function maskedIdCard(): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $this->id_card_number);

        return strlen($digits) === 13 ? 'x-xxxx-xxxxx-'.substr($digits, 10, 2).'-'.substr($digits, 12, 1) : null;
    }
}
