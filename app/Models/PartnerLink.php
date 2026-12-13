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
    protected $fillable = ['partner_id', 'token', 'path', 'trip_id', 'label', 'archived_at'];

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

        return $base.'/'.ltrim($this->path ?: '/', '/').'?partner='.$partner->code.'&pl='.$this->token;
    }
}
