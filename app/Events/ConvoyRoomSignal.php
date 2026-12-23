<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * ข้อความใหม่ในห้องสตาฟของขบวน — ส่งเข้าช่องของทุกคันในขบวน (`convoy.{scheduleId}`)
 * แอปฟังช่องของคันตัวเอง จึงไม่ต้องรู้ว่าขบวนมีคันไหนบ้าง ช่องเป็น private:
 * สิทธิ์เดียวกับการ์ดขบวน (ConvoyService::canView) ลูกค้าฟังไม่ได้
 */
class ConvoyRoomSignal implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public const MESSAGE = 'convoy.message';

    /**
     * @param  array<int, int>  $scheduleIds
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public array $scheduleIds,
        public string $name,
        public array $payload,
    ) {}

    public static function channel(int $scheduleId): string
    {
        return "convoy.{$scheduleId}";
    }

    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel(self::channel($id)), $this->scheduleIds);
    }

    public function broadcastAs(): string
    {
        return $this->name;
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
