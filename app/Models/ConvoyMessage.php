<?php

namespace App\Models;

use App\Support\MediaDisk;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ข้อความในห้องสตาฟของขบวน — ดู ConvoyRoomService
 *
 * kind: text (พิมพ์), status (ปุ่มสถานะกดครั้งเดียว), voice (กดค้างพูด),
 * system (ระบบแจ้งเอง: ทุกคันออกแล้ว / ครบทุกคันที่จุดรวม / SOS คันอื่น),
 * broadcast (หัวหน้าทริปประกาศถึงลูกค้าทุกคัน — เก็บไว้ให้สตาฟเห็นว่าประกาศอะไรไป)
 */
class ConvoyMessage extends Model
{
    public const KIND_TEXT = 'text';

    public const KIND_STATUS = 'status';

    public const KIND_VOICE = 'voice';

    public const KIND_SYSTEM = 'system';

    public const KIND_BROADCAST = 'broadcast';

    protected $fillable = [
        'schedule_id', 'user_id', 'kind', 'status_code', 'body', 'audio_path',
        'audio_duration_ms', 'latitude', 'longitude', 'system_key', 'meta',
    ];

    protected function casts(): array
    {
        return [
            'audio_duration_ms' => 'integer',
            'latitude' => 'float',
            'longitude' => 'float',
            'meta' => 'array',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'schedule_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getAudioUrlAttribute(): ?string
    {
        return MediaDisk::url($this->audio_path);
    }
}
