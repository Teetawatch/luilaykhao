<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ลิงก์ติดตามของพาร์ทเนอร์ — ดู App\Services\PartnerLinkTracker
 */
class PartnerLink extends Model
{
    protected $fillable = [
        'partner_id', 'token', 'path', 'trip_id', 'label', 'archived_at',
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_content',
    ];

    public const UTM_FIELDS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PartnerLinkEvent::class);
    }

    /** ลิงก์ที่พาร์ทเนอร์เอาไปโพสต์ — โค้ด + token ของลิงก์นี้ */
    public function url(?Partner $partner = null): string
    {
        $partner ??= $this->partner;
        $base = rtrim((string) config('app.frontend_url', config('app.url')), '/');

        return $base.'/'.ltrim($this->path ?: '/', '/').'?'.http_build_query($this->landingQuery($partner));
    }

    /**
     * ลิงก์สั้น /go/{token} — มีแอปก็เปิดหน้าทริปในแอป (universal link) ไม่มีก็ไปหน้าเว็บ
     * ไม่มีโค้ดพาร์ทเนอร์หรือข้อมูลส่วนตัวใน URL
     */
    public function shortUrl(): string
    {
        $base = rtrim((string) config('app.frontend_url', config('app.url')), '/');

        return $base.'/go/'.$this->token;
    }

    /** query ของหน้าปลายทาง: โค้ด + token ลิงก์ + UTM ที่พาร์ทเนอร์ตั้ง */
    public function landingQuery(?Partner $partner = null): array
    {
        $partner ??= $this->partner;
        $query = ['partner' => $partner->code, 'pl' => $this->token];
        foreach (self::UTM_FIELDS as $field) {
            if (filled($this->{$field})) {
                $query[$field] = $this->{$field};
            }
        }

        return $query;
    }
}
