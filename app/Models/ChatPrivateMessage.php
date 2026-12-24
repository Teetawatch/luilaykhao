<?php

namespace App\Models;

use App\Support\MediaDisk;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * ข้อความในเธรดถามทีมงานแบบส่วนตัว — ตัวอักษร รูป หรือเสียง (อย่างใดอย่างหนึ่ง)
 */
class ChatPrivateMessage extends Model
{
    public const ROLE_CUSTOMER = 'customer';

    protected $fillable = [
        'thread_id', 'user_id', 'client_token', 'sender_role', 'body', 'image_path',
        'audio_path', 'audio_duration_ms', 'is_deleted', 'call_id',
    ];

    protected function casts(): array
    {
        return [
            'is_deleted' => 'boolean',
            'audio_duration_ms' => 'integer',
        ];
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(ChatPrivateThread::class, 'thread_id');
    }

    /** ผู้ส่ง (ลูกทริปเจ้าของเธรด หรือทีมงานคนใดคนหนึ่ง) */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** สายโทรในแอปที่ข้อความนี้บันทึกไว้ ("โทรด้วยเสียง 3:12") — ไม่มีตัวอักษร/รูป/เสียง */
    public function call(): BelongsTo
    {
        return $this->belongsTo(ChatCall::class, 'call_id');
    }

    /** คำแปลอัตโนมัติ ภาษาละแถว — ดู ChatTranslationService */
    public function translations(): MorphMany
    {
        return $this->morphMany(ConversationMessageTranslation::class, 'translatable');
    }

    public function getImageUrlAttribute(): ?string
    {
        return MediaDisk::url($this->image_path);
    }

    public function getAudioUrlAttribute(): ?string
    {
        return MediaDisk::url($this->audio_path);
    }

    public function fromCustomer(): bool
    {
        return $this->sender_role === self::ROLE_CUSTOMER;
    }

    /** ตัวอย่างข้อความสั้น ๆ สำหรับ push และรายการเธรด */
    public function preview(): string
    {
        return match (true) {
            $this->is_deleted => 'ข้อความถูกลบ',
            filled($this->body) => (string) $this->body,
            $this->audio_path !== null => ChatMessage::audioPreview($this->audio_duration_ms),
            $this->image_path !== null => '📷 รูปภาพ',
            $this->call_id !== null => $this->callPreview(),
            default => '',
        };
    }

    /** "📞 โทรด้วยเสียง 3:12" / "📞 สายที่ไม่ได้รับ" — ข้อความไทย แปลด้วย __() ตอนแสดง */
    public function callPreview(): string
    {
        $call = $this->call;
        if (! $call || $call->duration_seconds <= 0) {
            return __('📞 สายที่ไม่ได้รับ');
        }

        $seconds = (int) $call->duration_seconds;

        return __('📞 โทรด้วยเสียง :time', ['time' => sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60)]);
    }
}
