<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * share / preview / click ของลิงก์พาร์ทเนอร์ — ดู App\Services\PartnerLinkTracker
 */
class PartnerLinkEvent extends Model
{
    public const KIND_SHARE = 'share';

    public const KIND_PREVIEW = 'preview';

    public const KIND_CLICK = 'click';

    public const FLAG_SELF = 'self';

    public const FLAG_SUSPECT = 'suspect';

    protected $fillable = [
        'partner_id', 'partner_link_id', 'kind', 'day', 'platform', 'visitor_hash', 'ip_hash',
        'referrer_host', 'client', 'user_id', 'flag', 'hits',
    ];

    protected function casts(): array
    {
        return ['day' => 'date', 'hits' => 'integer'];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(PartnerLink::class, 'partner_link_id');
    }
}
