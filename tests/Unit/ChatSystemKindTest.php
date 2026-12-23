<?php

namespace Tests\Unit;

use App\Models\ChatMessage;
use App\Services\ChatService;
use App\Services\TripDepartureService;
use Tests\TestCase;

/**
 * หมวดของข้อความระบบในห้องแชท (system_kind) — แอปเลือกไอคอน/รูปแบบจากหมวด:
 * คนเข้าห้องเป็นแถวเหตุการณ์กลางจอ ประกาศอื่นเป็นการ์ด "ข้อความจากระบบ"
 */
class ChatSystemKindTest extends TestCase
{
    private function message(string $role, ?string $key, string $body = 'x'): ChatMessage
    {
        return (new ChatMessage)->forceFill([
            'sender_role' => $role,
            'system_key' => $key,
            'body' => $body,
        ]);
    }

    public function test_people_events_are_their_own_kind(): void
    {
        $this->assertSame('people', ChatService::systemKindFor($this->message('system', 'member_joined:5')));
        $this->assertSame('people', ChatService::systemKindFor($this->message('system', 'member_replaced:5:9')));
        $this->assertSame('people', ChatService::systemKindFor($this->message('system', 'seat_handover:3')));
    }

    public function test_keys_map_by_prefix(): void
    {
        $this->assertSame('alert', ChatService::systemKindFor($this->message('system', 'sos:4')));
        $this->assertSame('status', ChatService::systemKindFor($this->message('system', 'force_majeure_resumed:1')));
        $this->assertSame('alert', ChatService::systemKindFor($this->message('system', 'force_majeure:1')));
        $this->assertSame('vehicle', ChatService::systemKindFor($this->message('system', TripDepartureService::CHAT_KEY)));
        $this->assertSame('vehicle', ChatService::systemKindFor($this->message('system', 'pickup_arrived_12')));
        $this->assertSame('itinerary', ChatService::systemKindFor($this->message('system', 'day_brief_2')));
        $this->assertSame('weather', ChatService::systemKindFor($this->message('system', 'weather_2d')));
        $this->assertSame('help', ChatService::systemKindFor($this->message('system', 'auto_answer_pickup_20261223')));
    }

    public function test_welcome_without_key_and_unknown_keys(): void
    {
        $this->assertSame('welcome', ChatService::systemKindFor(
            $this->message('system', null, 'ยินดีต้อนรับเข้าสู่ห้องแชท “เขาช้างเผือก” 🎉'),
        ));
        $this->assertSame('general', ChatService::systemKindFor($this->message('system', null, 'สรุปการเดินทาง')));
        $this->assertSame('general', ChatService::systemKindFor($this->message('system', 'something_new')));
    }

    public function test_non_system_messages_have_no_kind(): void
    {
        $this->assertNull(ChatService::systemKindFor($this->message('customer', null)));
        $this->assertNull(ChatService::systemKindFor($this->message('staff', 'member_joined:5')));
    }
}
