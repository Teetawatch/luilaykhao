<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * สถานะสายโทรเปลี่ยน (รับ/ปฏิเสธ/วาง/ไม่มีคนรับ) — ส่งถึงทั้งสองฝั่งทางช่องส่วนตัว
 * ของแต่ละคน ส่งทันที (ไม่เข้าคิว) เพราะคนโทรนั่งรอฟังเสียงตอบรับอยู่
 *
 * ไม่ใช่ทางเดียวที่สถานะไปถึง: แอปถามซ้ำผ่าน heartbeat/GET ด้วย เผื่อ Reverb หลุด
 */
class ChatCallSignal implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public const NAME = 'call.updated';

    /**
     * @param  array<int, int>  $userIds
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public array $userIds,
        public array $payload,
    ) {}

    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel("user.{$id}"), $this->userIds);
    }

    public function broadcastAs(): string
    {
        return self::NAME;
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
