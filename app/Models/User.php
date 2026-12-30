<?php

namespace App\Models;

use App\Models\Concerns\HasNameParts;
use App\Services\MailService;
use App\Support\LoyaltyTier;
use App\Support\MediaDisk;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'first_name', 'last_name', 'first_name_en', 'last_name_en', 'email', 'phone', 'password', 'driver_pin_hash', 'staff_day_rate', 'staff_trusted_override', 'staff_paid_outside', 'staff_payout_account', 'staff_bio', 'staff_trails', 'staff_skills', 'avatar', 'title', 'nickname', 'public_handle', 'public_profile_enabled', 'public_bio', 'id_card', 'name_en', 'nationality', 'locale', 'passport_no', 'passport_expires_at', 'birth_date', 'birthdate_token', 'blood_group', 'emergency_contact', 'emergency_relation', 'emergency_phone', 'allergies', 'health_notes', 'self_reported_max_distance_km', 'self_reported_max_elevation_m', 'hiking_baseline_updated_at', 'social_provider', 'social_id', 'referral_code', 'referred_by', 'social_handles'])]
// social_handles แสดงเฉพาะคนที่แลกคอนแทคกันแล้ว (TripContactService) — ห้ามหลุดไปกับ toArray()
#[Hidden(['password', 'driver_pin_hash', 'remember_token', 'social_handles', 'receive_promptpay_id', 'staff_payout_account', 'cover_photo'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasNameParts, HasRoles, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'id_card' => 'encrypted',
            'passport_no' => 'encrypted',
            'passport_expires_at' => 'date',
            'birth_date' => 'date',
            'allergies' => 'encrypted',
            'health_notes' => 'encrypted',
            // พร้อมเพย์รับเงินคืนจากเพื่อนร่วมทริป (SharedExpenseService) — ส่งให้เฉพาะคนที่ติดเงินเรา
            'receive_promptpay_id' => 'encrypted',
            'self_reported_max_distance_km' => 'decimal:1',
            'self_reported_max_elevation_m' => 'integer',
            'hiking_baseline_updated_at' => 'datetime',
            'marketing_push_enabled' => 'boolean',
            // หมวดแจ้งเตือนที่ลูกค้าปิดเอง (booking/payment/reminder/tracking) — ดู NotificationPreferenceService
            'notification_preferences' => 'array',
            'public_profile_enabled' => 'boolean',
            // แชทแปลอัตโนมัติ — ปิดแล้วห้องไม่แปลเผื่อคนนี้ (ยังกดแปลทีละข้อความได้)
            'chat_auto_translate' => 'boolean',
            'is_shadow' => 'boolean',
            'claim_token_sent_at' => 'datetime',
            // วันที่ LINE ตอบว่าส่งหาคนนี้ไม่ได้ (บล็อก OA / ยังไม่ได้เพิ่มเพื่อน)
            'line_blocked_at' => 'datetime',
            'app_seen_at' => 'datetime',
            // ค่าตอบแทนต่อวันของทีมงาน — ใช้ลงรายการค่าจ้างตอนปิดงบรอบ
            'staff_day_rate' => 'decimal:2',
            'staff_trusted_override' => 'boolean',
            'staff_paid_outside' => 'boolean',
            'staff_payout_account' => 'encrypted:array',
            // การ์ดแนะนำทีมงานในห้องแชท — ดู StaffIntroService
            'staff_trails' => 'array',
            'staff_skills' => 'array',
            'social_handles' => 'array',
        ];
    }

    /**
     * รูปเดียวของอีเมลที่ระบบเก็บและใช้ค้น: ตัดช่องว่างหัวท้าย + พิมพ์เล็กทั้งหมด
     *
     * MySQL (utf8mb4_unicode_ci) เทียบ `=` แบบไม่สนตัวพิมพ์ให้เอง แต่ Postgres/SQLite
     * ไม่ — ถ้าไม่ normalize ทั้งตอนเก็บและตอนค้น คนที่สมัครไว้เป็น "Somchai@…"
     * หรือคีย์บอร์ดมือถือขึ้นตัวใหญ่ให้ จะล็อกอินบัญชีตัวเองไม่ได้
     */
    public static function normalizeEmail(?string $email): string
    {
        return mb_strtolower(trim((string) $email));
    }

    /** หาบัญชีจากอีเมลแบบไม่สนตัวพิมพ์ (ใช้ index ได้ เพราะทุกแถวเก็บเป็นตัวเล็กแล้ว) */
    public static function findByEmail(?string $email): ?self
    {
        $normalized = self::normalizeEmail($email);

        return $normalized === '' ? null : self::where('email', $normalized)->first();
    }

    /** ทุกเส้นทางที่เขียนอีเมลผ่าน Eloquent (สมัคร, social login, แอดมิน, บัญชีเงา) ได้ตัวเล็กเสมอ */
    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = $value === null ? null : self::normalizeEmail($value);
    }

    /**
     * อีเมลที่ระบบกรอกให้เองตอนแอดมินเปิดใบจองแทนลูกค้า (manual_...@luilaykhao.com)
     * ส่งเมลไปไม่มีวันถึงใคร — เช็คก่อนทุกครั้งที่จะส่งอีเมลหาบัญชีที่ไม่ได้สมัครเอง
     */
    public function hasPlaceholderEmail(): bool
    {
        return str_starts_with((string) $this->email, 'manual_')
            && str_ends_with((string) $this->email, '@luilaykhao.com');
    }

    /** Age in whole years, computed live from birth_date; null when unknown. */
    public function getAgeAttribute(): ?int
    {
        return $this->birth_date?->age;
    }

    /**
     * Lazily mint a unique token for the public "fill in your birth date" link,
     * reusing the existing one so a customer's link stays stable across sends.
     */
    public function ensureBirthdateToken(): string
    {
        if (! $this->birthdate_token) {
            $this->forceFill(['birthdate_token' => Str::random(16)])->save();
        }

        return $this->birthdate_token;
    }

    public function birthdateUrl(): string
    {
        return url('/birthdate/'.$this->ensureBirthdateToken());
    }

    /**
     * Route the framework's password-reset broker through our own mail stack.
     *
     * Password::sendResetLink() calls this with the token it just stored, so the
     * broker keeps owning token creation, hashing, expiry and the one-a-minute
     * throttle — we only replace the plain Laravel notification with the Thai
     * branded Mailable everything else in this app sends.
     */
    public function sendPasswordResetNotification($token): void
    {
        app(MailService::class)->sendPasswordResetEmail($this, $token);
    }

    /**
     * Lazily reserve the handle behind /u/{handle}. Derived from the nickname or
     * name when those give us usable latin characters (Thai names usually don't),
     * otherwise a random one; either way a numeric suffix breaks collisions. The
     * handle is minted once and never changes, so shared links keep resolving.
     */
    public function ensurePublicHandle(): string
    {
        if ($this->public_handle) {
            return $this->public_handle;
        }

        $base = Str::of($this->nickname ?: $this->name)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '')
            ->limit(16, '')
            ->value();

        if (strlen($base) < 3) {
            $base = 'trekker';
        }

        $handle = $base;

        while (static::where('public_handle', $handle)->exists()) {
            $handle = $base.random_int(100, 9999);
        }

        $this->forceFill(['public_handle' => $handle])->save();

        return $handle;
    }

    /**
     * ระดับสมาชิกสำหรับแสดงป้ายในที่ที่คนอื่นเห็น (แชท รีวิว ฟีดรูป โปรไฟล์สาธารณะ)
     *
     * อ่านจาก relation ที่โหลดมาแล้วเสมอเมื่อมี — ผู้เรียกที่ดึงเป็นรายการควร
     * eager load `loyaltyAccount` มาด้วย ไม่งั้นจะยิงคิวรีต่อหนึ่งแถว
     */
    public function tierBadge(): array
    {
        $tier = $this->relationLoaded('loyaltyAccount')
            ? ($this->loyaltyAccount?->tier ?? LoyaltyTier::FRIEND)
            : LoyaltyAccount::tierForUser($this->id);

        return [
            'tier' => $tier,
            'tier_label' => LoyaltyTier::label($tier),
        ];
    }

    public function publicProfileUrl(): string
    {
        return url('/u/'.$this->ensurePublicHandle());
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function bookingMemberships(): HasMany
    {
        return $this->hasMany(BookingMember::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function loyaltyAccount(): HasOne
    {
        return $this->hasOne(LoyaltyAccount::class);
    }

    public function loyaltyTransactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class);
    }

    /** Referrals this user created by inviting friends. */
    public function referralsMade(): HasMany
    {
        return $this->hasMany(Referral::class, 'referrer_id');
    }

    /** The user who invited this account, if any. */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by');
    }

    /** บัญชีพาร์ทเนอร์ช่วยขาย (ถ้าทีมงานเปิดให้) */
    public function partner(): HasOne
    {
        return $this->hasOne(Partner::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(SmartNotification::class);
    }

    public function fcmTokens(): HasMany
    {
        return $this->hasMany(FcmToken::class);
    }

    /**
     * ทุกรอบที่เคยรับผิดชอบ (รวมรอบที่จบและถูกปลดแล้ว) — ตัวนับผลงานของสตาฟ
     */
    public function assignedSchedules(): BelongsToMany
    {
        return $this->belongsToMany(TripSchedule::class, 'schedule_staff_assignments', 'user_id', 'schedule_id')
            ->withPivot(['assigned_by', 'created_at', 'released_at'])
            ->withTimestamps();
    }

    /**
     * เฉพาะรอบที่ยังรับผิดชอบอยู่ — ใช้กับงานที่ต้องทำจริง (staff hub)
     */
    public function activeAssignedSchedules(): BelongsToMany
    {
        return $this->assignedSchedules()->wherePivotNull('released_at');
    }

    public function staffReviewsReceived(): HasMany
    {
        return $this->hasMany(StaffReview::class, 'staff_user_id');
    }

    public function staffReviewsGiven(): HasMany
    {
        return $this->hasMany(StaffReview::class, 'reviewer_user_id');
    }

    /** รูปปกโปรไฟล์ที่เจ้าตัวตั้งเอง — null = ยังไม่ได้ตั้ง */
    public function coverPhotoUrl(): ?string
    {
        return MediaDisk::url($this->cover_photo);
    }

    public function getAvatarUrlAttribute(): string
    {
        if (! $this->avatar) {
            return 'https://ui-avatars.com/api/?name='.urlencode($this->name).'&background=2D7A4F&color=fff';
        }

        if (str_starts_with($this->avatar, 'http')) {
            return $this->avatar;
        }

        // Legacy avatars written straight into the public web root were saved
        // with a leading slash (/avatars/…); serve those from the app URL.
        if (str_starts_with($this->avatar, '/avatars')) {
            return url(ltrim($this->avatar, '/'));
        }

        // Everything else is a disk-relative path (avatars/… on the media disk).
        return MediaDisk::url($this->avatar) ?? '';
    }
}
