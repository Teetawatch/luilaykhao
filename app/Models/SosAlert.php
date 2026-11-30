<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class SosAlert extends Model
{
    protected $fillable = [
        'user_id',
        'schedule_id',
        'latitude',
        'longitude',
        'accuracy',
        'last_latitude',
        'last_longitude',
        'last_accuracy',
        'last_located_at',
        'message',
        'photo_path',
        'contact_phone',
        'occurred_at',
        'client_token',
        'source',
        'admin_note',
        'status',
        'acknowledged_by',
        'acknowledged_at',
        'acknowledged_role',
        'resolved_by',
        'resolved_at',
    ];

    /** ส่งตรงจากแอปตอนมีสัญญาณ */
    public const SOURCE_APP = 'app';

    /** ค้างอยู่ในคิวบนเครื่องเพราะไม่มีสัญญาณ แล้วถูกส่งตามมาทีหลัง */
    public const SOURCE_OFFLINE_QUEUE = 'offline_queue';

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy' => 'float',
            'last_latitude' => 'float',
            'last_longitude' => 'float',
            'last_accuracy' => 'float',
            'last_located_at' => 'datetime',
            'occurred_at' => 'datetime',
            'resolved_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    /** เวลาที่ผู้ใช้กดจริง — เคสเก่าที่ยังไม่มีค่านี้ถือว่าเท่ากับเวลาที่ระบบรับ */
    public function happenedAt(): ?Carbon
    {
        return $this->occurred_at ?? $this->created_at;
    }

    /**
     * ช่องว่างระหว่าง "กด" กับ "ระบบได้รับ" เป็นนาที
     *
     * ตัวเลขนี้คือสิ่งที่บอกทีมค้นหาว่าพิกัดที่เห็นเก่าแค่ไหน — SOS ที่ค้างมา
     * 90 นาทีหมายถึงคนคนนั้นอาจเดินต่อไปแล้วหลายกิโลเมตร
     */
    public function delayMinutes(): int
    {
        $occurred = $this->occurred_at;

        if (! $occurred || ! $this->created_at) {
            return 0;
        }

        return max(0, (int) round($occurred->diffInMinutes($this->created_at, absolute: true)));
    }

    /**
     * ตำแหน่งที่ดีที่สุดที่รู้ตอนนี้ — ตำแหน่งสดล่าสุดถ้ามี ไม่งั้นจุดที่กด
     *
     * ทุกหน้าที่ส่งคนออกไปหา (แอปทีมงาน แอปคนขับ หน้าแอดมิน) ต้องการจุดนี้
     * ไม่ใช่จุดที่กด จึงเป็นค่าที่ latitude/longitude ใน response ใช้
     *
     * @return array{latitude: ?float, longitude: ?float, accuracy: ?float, at: ?Carbon, live: bool}
     */
    public function bestLocation(): array
    {
        if ($this->last_latitude !== null && $this->last_longitude !== null) {
            return [
                'latitude' => $this->last_latitude,
                'longitude' => $this->last_longitude,
                'accuracy' => $this->last_accuracy,
                'at' => $this->last_located_at,
                'live' => true,
            ];
        }

        return [
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'accuracy' => $this->accuracy,
            'at' => $this->latitude !== null ? $this->happenedAt() : null,
            'live' => false,
        ];
    }

    /**
     * ฟิลด์ตำแหน่งที่ทุก response ของ SOS ใช้ร่วมกัน (แอปและหน้าแอดมิน)
     *
     * @return array<string, mixed>
     */
    public function locationPayload(): array
    {
        $best = $this->bestLocation();

        return [
            'latitude' => $best['latitude'],
            'longitude' => $best['longitude'],
            'accuracy' => $best['accuracy'] !== null ? (int) round($best['accuracy']) : null,
            'located_at' => $best['at']?->toISOString(),
            // true = แอปของคนกดส่งตำแหน่งตามมาหลังกดแล้ว (ไม่ใช่จุดที่กด)
            'location_live' => $best['live'],
            'first_latitude' => $this->latitude,
            'first_longitude' => $this->longitude,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'schedule_id');
    }

    public const ACK_STAFF = 'staff';

    public const ACK_DRIVER = 'driver';

    public const ACK_OFFICE = 'office';

    /**
     * บันทึกว่าทีมรับเรื่องแล้ว — คนแรกเท่านั้น คืน true เมื่อเพิ่งรับครั้งนี้
     * (ผู้เรียกใช้ค่านี้ตัดสินว่าจะแจ้งคนกดหรือไม่ — ไม่แจ้งซ้ำทุกครั้งที่มีคนกด)
     */
    public function acknowledge(int $userId, string $role): bool
    {
        if ($this->acknowledged_at || $this->status !== 'active') {
            return false;
        }

        return static::where('id', $this->id)
            ->whereNull('acknowledged_at')
            ->update([
                'acknowledged_by' => $userId,
                'acknowledged_at' => now(),
                'acknowledged_role' => $role,
            ]) === 1;
    }

    /**
     * @return array<string, mixed>
     */
    public function acknowledgementPayload(): array
    {
        return [
            'acknowledged_at' => $this->acknowledged_at?->toISOString(),
            'acknowledged_by_name' => $this->acknowledged_at ? $this->acknowledger?->name : null,
            'acknowledged_role' => $this->acknowledged_role,
        ];
    }

    /** คนแรกจากทีมที่กด "รับเรื่อง" */
    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
