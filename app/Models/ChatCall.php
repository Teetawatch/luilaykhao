<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * สายโทรในแอปหนึ่งสาย (เสียง) ระหว่างลูกทริปกับทีมงานของรอบ — ดู ChatCallService
 *
 * ringing → active → ended, หรือจบตอนยังดังอยู่: missed (ไม่มีใครรับ) /
 * declined (ปลายทางกดปฏิเสธ) / cancelled (คนโทรวางก่อน)
 *
 * สาย "โทรหาทีมงาน" ดังหลายคนพร้อมกัน ([ring_user_ids]) — callee_id ว่างจนมีคนรับ
 */
class ChatCall extends Model
{
    public const RINGING = 'ringing';

    public const ACTIVE = 'active';

    public const ENDED = 'ended';

    public const MISSED = 'missed';

    public const DECLINED = 'declined';

    public const CANCELLED = 'cancelled';

    public const OPEN_STATUSES = [self::RINGING, self::ACTIVE];

    protected $fillable = [
        'uuid', 'channel', 'schedule_id', 'customer_id', 'caller_id', 'callee_id',
        'ring_user_ids', 'declined_user_ids', 'status', 'end_reason', 'answered_at', 'ended_at', 'last_seen_at', 'duration_seconds',
    ];

    protected function casts(): array
    {
        return [
            'answered_at' => 'datetime',
            'ended_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'duration_seconds' => 'integer',
            'ring_user_ids' => 'array',
            'declined_user_ids' => 'array',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'schedule_id');
    }

    public function caller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caller_id');
    }

    public function callee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'callee_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /** สายที่ดังหลายคนพร้อมกัน ("โทรหาทีมงาน") */
    public function isTeamRing(): bool
    {
        return is_array($this->ring_user_ids) && count($this->ring_user_ids) > 0;
    }

    /**
     * ทุกคนที่สายนี้ไปดัง
     *
     * @return array<int, int>
     */
    public function ringIds(): array
    {
        if ($this->isTeamRing()) {
            return array_values(array_map('intval', $this->ring_user_ids));
        }

        return $this->callee_id ? [(int) $this->callee_id] : [];
    }

    /**
     * คนที่ยังดังอยู่ (ยังไม่ปฏิเสธ)
     *
     * @return array<int, int>
     */
    public function stillRingingIds(): array
    {
        $declined = array_map('intval', $this->declined_user_ids ?? []);

        return array_values(array_diff($this->ringIds(), $declined));
    }

    public function involves(User|int $user): bool
    {
        $id = (int) ($user instanceof User ? $user->id : $user);

        return (int) $this->caller_id === $id
            || (int) $this->callee_id === $id
            || in_array($id, $this->ringIds(), true);
    }

    /** อีกฝั่งของสายเมื่อมองจาก [$user] — 0 = ยังไม่มีใครรับ (สายโทรหาทีมงาน) */
    public function peerId(User|int $user): int
    {
        $id = $user instanceof User ? $user->id : $user;

        return (int) $this->caller_id === (int) $id ? (int) $this->callee_id : (int) $this->caller_id;
    }

    /** นาทีที่ Agora คิด: ต่อคน ปัดขึ้นเป็นนาที × 2 คน (สายที่ไม่ได้รับ = 0) */
    public function billableMinutes(): int
    {
        if ($this->duration_seconds <= 0) {
            return 0;
        }

        return (int) ceil($this->duration_seconds / 60) * 2;
    }
}
