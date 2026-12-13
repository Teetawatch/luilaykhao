<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * บันทึกว่าทีมงานทำอะไรกับรายได้/การตั้งค่าของพาร์ทเนอร์ — เขียนอย่างเดียว ไม่แก้ไม่ลบ
 */
class PartnerAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['actor_id', 'partner_id', 'action', 'subject_type', 'subject_id', 'data'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public static function record(string $action, ?int $actorId, ?int $partnerId = null, ?Model $subject = null, array $data = []): self
    {
        return self::create([
            'actor_id' => $actorId,
            'partner_id' => $partnerId,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'data' => $data ?: null,
        ]);
    }
}
