<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * สรุปรีวิวด้วย AI ของหนึ่งทริป — สร้าง/อ่านผ่าน ReviewSummaryService เท่านั้น
 */
class TripReviewSummary extends Model
{
    protected $fillable = [
        'trip_id', 'content', 'review_count', 'source_signature', 'model',
        'input_tokens', 'output_tokens', 'cost_usd', 'is_hidden', 'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'review_count' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cost_usd' => 'float',
            'is_hidden' => 'boolean',
            'generated_at' => 'datetime',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
}
