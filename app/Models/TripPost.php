<?php

namespace App\Models;

use App\Services\CreatorService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * โพสต์ในฟีดรูปหลังทริป — ลูกค้าที่เคยเดินทางจริงแชร์รูป + แคปชัน
 * เป็นฟีดสาธารณะต่อทริป (social proof / UGC)
 */
class TripPost extends Model
{
    public const STATUS_PUBLISHED = 'published';

    public const STATUS_HIDDEN = 'hidden';

    /** โพสต์สั้น — รูป + แคปชัน */
    public const KIND_MOMENT = 'moment';

    /** เรื่องเล่า — หัวข้อ + เนื้อหายาวสลับข้อความกับรูป */
    public const KIND_STORY = 'story';

    public const KINDS = [self::KIND_MOMENT, self::KIND_STORY];

    /** จำนวน report ที่ทำให้โพสต์ถูกซ่อนอัตโนมัติระหว่างรอแอดมินตรวจ */
    public const AUTO_HIDE_REPORTS = 5;

    protected $fillable = [
        'trip_id', 'schedule_id', 'user_id', 'kind', 'title', 'caption', 'blocks',
        'photos', 'cover_index', 'place_name',
        'likes_count', 'comments_count', 'reports_count', 'views_count', 'trip_clicks_count',
        'status', 'hidden_at', 'hidden_by', 'featured_at', 'featured_by',
    ];

    protected function casts(): array
    {
        return [
            'photos' => 'array',
            'blocks' => 'array',
            'cover_index' => 'integer',
            'likes_count' => 'integer',
            'comments_count' => 'integer',
            'reports_count' => 'integer',
            'hidden_at' => 'datetime',
            'featured_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // ลบไฟล์รูปบน storage เมื่อโพสต์ถูกลบจริง
        static::deleting(function (TripPost $post) {
            // โบนัสครีเอเตอร์ที่ยังไม่โอนของโพสต์ที่ถูกลบ — ตัดทิ้งก่อน FK จะปล่อยเป็น null
            app(CreatorService::class)->postRemoved($post, 'โพสต์ถูกลบ');

            foreach ($post->photos ?? [] as $photo) {
                $path = is_array($photo) ? ($photo['path'] ?? null) : null;
                $disk = is_array($photo) ? ($photo['disk'] ?? null) : null;
                if ($path && $disk) {
                    Storage::disk($disk)->delete($path);
                }
            }
        });
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'schedule_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function likes(): HasMany
    {
        return $this->hasMany(TripPostLike::class, 'post_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TripPostComment::class, 'post_id')->orderBy('id');
    }

    /** โบนัสครีเอเตอร์ของโพสต์นี้ (แถว partner_commissions type=bonus) */
    public function bonuses(): HasMany
    {
        return $this->hasMany(PartnerCommission::class, 'trip_post_id')
            ->where('type', PartnerCommission::TYPE_BONUS);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(TripPostReport::class, 'post_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function isStory(): bool
    {
        return $this->kind === self::KIND_STORY;
    }

    /**
     * รูปปก — เรื่องเล่าเลือกได้ โพสต์สั้นใช้รูปแรก
     *
     * @return array<string, mixed>|null
     */
    public function coverPhoto(): ?array
    {
        $photos = array_values($this->photos ?? []);

        return $photos[$this->cover_index] ?? $photos[0] ?? null;
    }

    /** ข้อความทั้งหมดของโพสต์ (เรื่องเล่า = ทุกบล็อกข้อความต่อกัน) */
    public function plainText(): string
    {
        if (! $this->isStory()) {
            return trim((string) $this->caption);
        }

        return collect($this->blocks ?? [])
            ->where('type', 'text')
            ->pluck('text')
            ->map(fn ($text) => trim((string) $text))
            ->filter()
            ->implode("\n\n");
    }

    /** ย่อหน้าแรก ๆ ไว้โชว์ในการ์ดฟีด / คำโปรยตอนแชร์ */
    public function excerpt(int $length = 160): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $this->plainText()));

        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length - 1)).'…' : $text;
    }
}
