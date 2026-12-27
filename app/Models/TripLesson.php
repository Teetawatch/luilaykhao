<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * บทเรียนของทริป — เรื่องหน้างานที่ทีมรอบก่อนเจอ ส่งต่อให้ทีมรอบถัดไปในบรีฟสตาฟ
 *
 * ผูกกับทริป ไม่ใช่รอบ ทุกรอบและทุกคันของทริปจึงเห็นร่วมกัน เป็นเรื่องภายในทีม
 * ห้ามส่งให้ลูกค้าเห็น
 */
class TripLesson extends Model
{
    public const CATEGORIES = ['pickup', 'route', 'stay', 'food', 'other'];

    public const MAX_LENGTH = 200;

    /** บรีฟแสดงไม่เกินกี่ข้อ */
    public const BRIEF_LIMIT = 5;

    protected $fillable = [
        'trip_id', 'category', 'body', 'is_pinned', 'is_hidden', 'last_confirmed_at', 'created_by_id',
    ];

    protected $attributes = ['is_pinned' => false, 'is_hidden' => false];

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'is_hidden' => 'boolean',
            'last_confirmed_at' => 'datetime',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /** @return Collection<int, self> ปักหมุดก่อน แล้วตามด้วยข้อที่ยืนยันล่าสุด */
    public static function forBrief(int $tripId): Collection
    {
        return self::where('trip_id', $tripId)
            ->where('is_hidden', false)
            ->orderByDesc('is_pinned')
            ->orderByDesc('last_confirmed_at')
            ->orderByDesc('id')
            ->limit(self::BRIEF_LIMIT)
            ->get();
    }

    /** วันไทยที่ยืนยันล่าสุด "2026-12-20" */
    public function confirmedOn(): string
    {
        return $this->last_confirmed_at->copy()->timezone('Asia/Bangkok')->toDateString();
    }
}
