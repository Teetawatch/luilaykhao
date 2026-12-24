<?php

namespace Tests\Feature;

use App\Events\ChatJoined;
use App\Jobs\SendChatPushJob;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\ChatMessage;
use App\Models\ChatRead;
use App\Models\ScheduleItineraryItem;
use App\Models\SchedulePickupPoint;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchedule(): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'Chat Trip',
            'slug' => 'chat-trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'Khao Yai',
            'difficulty' => 'easy',
            'duration_days' => 2,
            'max_participants' => 10,
            'price_per_person' => 1500,
            'status' => 'active',
        ]);

        return TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now()->addMonth()->toDateString(),
            'return_date' => now()->addMonth()->addDay()->toDateString(),
            'total_seats' => 10,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
    }

    private function bookOnto(User $user, TripSchedule $schedule, string $status = 'confirmed'): Booking
    {
        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $user->id,
            'schedule_id' => $schedule->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => $status,
            'total_amount' => 1500,
        ]);
        BookingPassenger::create([
            'booking_id' => $booking->id,
            'title' => 'Mr.',
            'name' => 'Passenger',
            'phone' => '0812345678',
        ]);

        return $booking;
    }

    public function test_customer_with_active_booking_can_post_and_read_messages(): void
    {
        Bus::fake();
        $schedule = $this->makeSchedule();
        $user = User::factory()->create();
        $this->bookOnto($user, $schedule);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages", [
                'body' => 'สวัสดีครับ ทริปนี้เจอกันกี่โมง',
            ])
            ->assertCreated()
            ->assertJsonPath('data.sender_role', 'customer')
            ->assertJsonPath('data.is_mine', true);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/messages")
            ->assertOk()
            ->assertJsonPath('data.messages.0.body', 'สวัสดีครับ ทริปนี้เจอกันกี่โมง');

        Bus::assertDispatched(SendChatPushJob::class);
    }

    public function test_customer_can_send_image_message(): void
    {
        Bus::fake();
        Storage::fake('public');
        $schedule = $this->makeSchedule();
        $user = User::factory()->create();
        $this->bookOnto($user, $schedule);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages", [
                'image' => UploadedFile::fake()->image('photo.jpg', 800, 600),
            ])
            ->assertCreated()
            ->assertJsonPath('data.body', null);

        $imageUrl = $response->json('data.image_url');
        $this->assertNotEmpty($imageUrl);

        $message = ChatMessage::firstOrFail();
        Storage::disk('public')->assertExists($message->image_path);
    }

    public function test_message_requires_body_or_image(): void
    {
        $schedule = $this->makeSchedule();
        $user = User::factory()->create();
        $this->bookOnto($user, $schedule);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages", [])
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('body');
    }

    /** เน็ตหลุดหลังข้อความถึงห้องแล้ว ผู้ส่งกด "ส่งใหม่" — ต้องไม่มีข้อความที่สองและไม่เด้งซ้ำ */
    public function test_resending_the_same_message_returns_the_first_one(): void
    {
        Bus::fake();
        Storage::fake('public');
        $schedule = $this->makeSchedule();
        $user = User::factory()->create();
        $this->bookOnto($user, $schedule);
        $url = "/api/v1/schedules/{$schedule->id}/chat/messages";
        $token = str_repeat('a1', 16);

        $first = $this->actingAs($user, 'sanctum')
            ->postJson($url, ['image' => UploadedFile::fake()->image('a.jpg'), 'client_token' => $token])
            ->assertCreated()
            ->assertJsonPath('data.client_token', $token);

        $this->actingAs($user, 'sanctum')
            ->postJson($url, ['image' => UploadedFile::fake()->image('a.jpg'), 'client_token' => $token])
            ->assertOk()
            ->assertJsonPath('data.id', $first->json('data.id'))
            ->assertJsonPath('data.is_mine', true);

        $this->assertSame(1, ChatMessage::where('client_token', $token)->count());
        $this->assertCount(1, Storage::disk('public')->allFiles('chat'));
        Bus::assertDispatchedTimes(SendChatPushJob::class, 1);

        // คนอื่นในห้องใช้รหัสเดียวกัน (บังเอิญ/ตั้งใจ) ต้องได้ข้อความของตัวเอง
        $friend = User::factory()->create();
        $this->bookOnto($friend, $schedule);
        $this->actingAs($friend, 'sanctum')
            ->postJson($url, ['body' => 'ของเพื่อน', 'client_token' => $token])
            ->assertCreated()
            ->assertJsonPath('data.body', 'ของเพื่อน');

        // แอปรุ่นเก่าไม่ส่งรหัส — พิมพ์ซ้ำได้ตามเดิม
        $this->actingAs($user, 'sanctum')->postJson($url, ['body' => '55'])->assertCreated();
        $this->actingAs($user, 'sanctum')->postJson($url, ['body' => '55'])->assertCreated();
        $this->assertSame(2, ChatMessage::where('body', '55')->count());
    }

    public function test_non_member_cannot_access_chat(): void
    {
        $schedule = $this->makeSchedule();
        $stranger = User::factory()->create();

        $this->actingAs($stranger, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/messages")
            ->assertStatus(403);

        $this->actingAs($stranger, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages", [
                'body' => 'hello',
            ])
            ->assertStatus(403);
    }

    public function test_assigned_staff_posts_with_staff_role(): void
    {
        Bus::fake();
        Role::findOrCreate('staff');
        $schedule = $this->makeSchedule();
        $staff = User::factory()->create();
        $staff->assignRole('staff');
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages", [
                'body' => 'เจอกัน 6 โมงเช้าที่ปั๊มนะครับ',
            ])
            ->assertCreated()
            ->assertJsonPath('data.sender_role', 'staff');
    }

    public function test_admin_posts_with_admin_role(): void
    {
        Bus::fake();
        Role::findOrCreate('admin');
        $schedule = $this->makeSchedule();
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages", [
                'body' => 'แจ้งเปลี่ยนแปลงกำหนดการเล็กน้อยครับ',
            ])
            ->assertCreated()
            ->assertJsonPath('data.sender_role', 'admin');
    }

    public function test_after_id_returns_only_newer_messages_oldest_first(): void
    {
        $schedule = $this->makeSchedule();
        $user = User::factory()->create();
        $this->bookOnto($user, $schedule);

        $first = ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $user->id, 'sender_role' => 'customer', 'body' => 'หนึ่ง']);
        ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $user->id, 'sender_role' => 'customer', 'body' => 'สอง']);
        ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $user->id, 'sender_role' => 'customer', 'body' => 'สาม']);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/messages?after_id={$first->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.messages')
            ->assertJsonPath('data.messages.0.body', 'สอง')
            ->assertJsonPath('data.messages.1.body', 'สาม')
            ->assertJsonPath('data.has_more', false);
    }

    public function test_unread_count_and_mark_read(): void
    {
        Bus::fake();
        $schedule = $this->makeSchedule();
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $this->bookOnto($alice, $schedule);
        $this->bookOnto($bob, $schedule);

        // Alice ส่ง 2 ข้อความ
        ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $alice->id, 'sender_role' => 'customer', 'body' => 'หนึ่ง']);
        ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $alice->id, 'sender_role' => 'customer', 'body' => 'สอง']);

        $this->actingAs($bob, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/unread-count")
            ->assertOk()
            ->assertJsonPath('data.count', 2);

        $this->actingAs($bob, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/read")
            ->assertOk();

        $this->actingAs($bob, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/unread-count")
            ->assertOk()
            ->assertJsonPath('data.count', 0);
    }

    public function test_first_page_carries_my_read_marker_for_opening_at_first_unread(): void
    {
        Bus::fake();
        $schedule = $this->makeSchedule();
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $this->bookOnto($alice, $schedule);
        $this->bookOnto($bob, $schedule);

        $first = ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $alice->id, 'sender_role' => 'customer', 'body' => 'หนึ่ง']);
        ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $alice->id, 'sender_role' => 'customer', 'body' => 'สอง']);

        // ยังไม่เคยอ่าน = 0
        $this->actingAs($bob, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/messages")
            ->assertOk()
            ->assertJsonPath('data.last_read_message_id', 0);

        $this->actingAs($bob, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/read", ['message_id' => $first->id])
            ->assertOk();

        $this->actingAs($bob, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/messages")
            ->assertOk()
            ->assertJsonPath('data.last_read_message_id', $first->id);

        // หน้าเก่ากว่า (เลื่อนขึ้น) ไม่ต้องส่งซ้ำ
        $this->actingAs($bob, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/messages?before_id=999999")
            ->assertOk()
            ->assertJsonMissingPath('data.last_read_message_id');
    }

    public function test_room_returns_members_vehicle_and_read_positions(): void
    {
        Bus::fake();
        Role::findOrCreate('staff');
        $schedule = $this->makeSchedule();

        $vehicle = Vehicle::create([
            'name' => 'รถตู้คันที่ 1',
            'type' => 'van',
            'capacity' => 10,
            'license_plate' => 'กข 1234',
            'driver_name' => 'พี่สมชาย',
            'driver_phone' => '0801112222',
        ]);
        $schedule->vehicle_id = $vehicle->id;
        $schedule->save();

        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $staff = User::factory()->create();
        $staff->assignRole('staff');
        $this->bookOnto($alice, $schedule);
        $this->bookOnto($bob, $schedule);
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        // Alice ส่ง 2 ข้อความ, Bob อ่านถึงข้อความแรกเท่านั้น
        $first = ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $alice->id, 'sender_role' => 'customer', 'body' => 'หนึ่ง']);
        $second = ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $alice->id, 'sender_role' => 'customer', 'body' => 'สอง']);

        $this->actingAs($bob, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/read", ['message_id' => $first->id])
            ->assertOk();

        $response = $this->actingAs($alice, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/room")
            ->assertOk()
            ->assertJsonPath('data.member_count', 3)
            ->assertJsonPath('data.vehicle.name', 'รถตู้คันที่ 1')
            ->assertJsonPath('data.vehicle.driver_name', 'พี่สมชาย');

        $members = collect($response->json('data.members'));
        $this->assertEqualsCanonicalizing(
            ['customer', 'customer', 'staff'],
            $members->pluck('role')->all(),
        );

        // Bob อ่านถึงข้อความแรก → last_read_message_id ตรงกับ id ข้อความแรก
        $bobMember = $members->firstWhere('id', $bob->id);
        $this->assertSame($first->id, $bobMember['last_read_message_id']);
        $this->assertLessThan($second->id, $bobMember['last_read_message_id']);

        // Alice เห็นตัวเองเป็น is_me
        $this->assertTrue($members->firstWhere('id', $alice->id)['is_me']);
    }

    public function test_room_exposes_trip_info_shortcuts(): void
    {
        Bus::fake();
        Role::findOrCreate('staff');
        $schedule = $this->makeSchedule();

        $alice = User::factory()->create();
        $this->bookOnto($alice, $schedule);

        $staff = User::factory()->create(['phone' => '0899998888']);
        $staff->assignRole('staff');
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        SchedulePickupPoint::create([
            'schedule_id' => $schedule->id,
            'region' => 'bkk',
            'region_label' => 'กรุงเทพฯ',
            'pickup_location' => 'ปั๊ม ปตท. พระราม 2',
            'price' => 0,
            'pickup_time' => '06:00',
            'notes' => 'ถึงก่อนเวลา 15 นาที',
            'map_url' => 'https://maps.google.com/?q=pickup',
            'sort_order' => 1,
        ]);

        ScheduleItineraryItem::create([
            'schedule_id' => $schedule->id,
            'created_by' => $staff->id,
            'item_date' => $schedule->departure_date->toDateString(),
            'time' => '08:00',
            'title' => 'อาหารเช้า',
        ]);

        $response = $this->actingAs($alice, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/room")
            ->assertOk()
            ->assertJsonPath('data.has_itinerary', true)
            ->assertJsonPath('data.pickup_points.0.pickup_location', 'ปั๊ม ปตท. พระราม 2')
            ->assertJsonPath('data.pickup_points.0.pickup_time', '06:00');

        $members = collect($response->json('data.members'));

        // เบอร์สตาฟเปิดให้ลูกค้าติดต่อได้ แต่เบอร์ลูกค้าด้วยกันถูกซ่อน (null)
        $this->assertSame('0899998888', $members->firstWhere('id', $staff->id)['phone']);
        $this->assertNull($members->firstWhere('id', $alice->id)['phone']);
    }

    public function test_room_forbidden_for_non_member(): void
    {
        $schedule = $this->makeSchedule();
        $outsider = User::factory()->create();

        $this->actingAs($outsider, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/room")
            ->assertForbidden();
    }

    /**
     * แถบติดต่อที่ปักไว้ด้านบนแชทต้องได้ชื่อ/รูป/เบอร์ของทั้งสตาฟและคนขับ
     * เบอร์ของลูกค้าต้องไม่หลุดออกไป
     */
    public function test_room_exposes_contact_details_for_staff_and_driver(): void
    {
        Bus::fake();
        Role::findOrCreate('staff');
        $schedule = $this->makeSchedule();

        $vehicle = Vehicle::create([
            'name' => 'รถตู้คันที่ 1',
            'type' => 'van',
            'capacity' => 10,
            'license_plate' => 'กข 1234',
            'driver_name' => 'พี่สมชาย',
            'driver_phone' => '0801112222',
            'driver_photo' => 'drivers/somchai.jpg',
        ]);
        $schedule->vehicle_id = $vehicle->id;
        $schedule->save();

        $customer = User::factory()->create(['phone' => '0899999999']);
        $this->bookOnto($customer, $schedule);

        $staff = User::factory()->create(['phone' => '0812223333']);
        $staff->assignRole('staff');
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        $response = $this->actingAs($customer, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/room")
            ->assertOk()
            ->assertJsonPath('data.vehicle.driver_name', 'พี่สมชาย')
            ->assertJsonPath('data.vehicle.driver_phone', '0801112222')
            ->assertJsonPath('data.vehicle.driver_photo', 'drivers/somchai.jpg');

        $members = collect($response->json('data.members'));

        $staffMember = $members->firstWhere('id', $staff->id);
        $this->assertSame('0812223333', $staffMember['phone']);
        $this->assertArrayHasKey('avatar_url', $staffMember);

        // เบอร์ลูกค้าไม่ถูกเปิดให้สมาชิกคนอื่นเห็น
        $customerMember = $members->firstWhere('id', $customer->id);
        $this->assertNull($customerMember['phone']);
    }

    private function makeStaff(TripSchedule $schedule): User
    {
        Role::findOrCreate('staff');
        $staff = User::factory()->create();
        $staff->assignRole('staff');
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        return $staff;
    }

    public function test_reply_stores_and_presents_excerpt(): void
    {
        Bus::fake();
        $schedule = $this->makeSchedule();
        $user = $this->bookOnto(User::factory()->create(), $schedule)->user;

        $original = ChatMessage::create([
            'schedule_id' => $schedule->id, 'user_id' => $user->id,
            'sender_role' => 'customer', 'body' => 'จุดนัดพบที่ไหนครับ',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages", [
                'body' => 'ปั๊ม ปตท. พระราม 2 ครับ',
                'reply_to_id' => $original->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.reply_to.id', $original->id)
            ->assertJsonPath('data.reply_to.body', 'จุดนัดพบที่ไหนครับ');
    }

    public function test_reply_to_message_from_another_schedule_is_rejected(): void
    {
        $scheduleA = $this->makeSchedule();
        $scheduleB = $this->makeSchedule();
        $user = User::factory()->create();
        $this->bookOnto($user, $scheduleA);

        $foreign = ChatMessage::create([
            'schedule_id' => $scheduleB->id, 'user_id' => $user->id,
            'sender_role' => 'customer', 'body' => 'ห้องอื่น',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/schedules/{$scheduleA->id}/chat/messages", [
                'body' => 'reply ข้ามห้อง',
                'reply_to_id' => $foreign->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('reply_to_id');
    }

    public function test_staff_can_pin_and_room_returns_pinned(): void
    {
        $schedule = $this->makeSchedule();
        $staff = $this->makeStaff($schedule);

        $message = ChatMessage::create([
            'schedule_id' => $schedule->id, 'user_id' => $staff->id,
            'sender_role' => 'staff', 'body' => 'นัดเจอ 6 โมงเช้า',
        ]);

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages/{$message->id}/pin")
            ->assertOk()
            ->assertJsonPath('data.pinned_message.id', $message->id);

        $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/room")
            ->assertOk()
            ->assertJsonPath('data.pinned_message.id', $message->id)
            ->assertJsonPath('data.can_moderate', true);
    }

    public function test_pinning_a_new_message_keeps_earlier_pins_and_shows_it_first(): void
    {
        $schedule = $this->makeSchedule();
        $staff = $this->makeStaff($schedule);

        $first = ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $staff->id, 'sender_role' => 'staff', 'body' => 'เก่า']);
        $second = ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $staff->id, 'sender_role' => 'staff', 'body' => 'ใหม่']);

        $this->actingAs($staff, 'sanctum')->postJson("/api/v1/schedules/{$schedule->id}/chat/messages/{$first->id}/pin")->assertOk();
        $this->travel(1)->minutes();
        // ปักได้หลายอัน (ChatService::MAX_PINS) — อันล่าสุดคือ pinned_message ของไคลเอนต์รุ่นเก่า
        $this->actingAs($staff, 'sanctum')->postJson("/api/v1/schedules/{$schedule->id}/chat/messages/{$second->id}/pin")
            ->assertOk()
            ->assertJsonPath('data.pinned_message.id', $second->id)
            ->assertJsonPath('data.pinned_messages.1.id', $first->id);

        $this->assertNotNull($first->fresh()->pinned_at);
        $this->assertNotNull($second->fresh()->pinned_at);
    }

    public function test_customer_cannot_pin(): void
    {
        $schedule = $this->makeSchedule();
        $customer = User::factory()->create();
        $this->bookOnto($customer, $schedule);

        $message = ChatMessage::create([
            'schedule_id' => $schedule->id, 'user_id' => $customer->id,
            'sender_role' => 'customer', 'body' => 'ขอปักหมุดเอง',
        ]);

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages/{$message->id}/pin")
            ->assertForbidden();
    }

    public function test_unpin_clears_pinned_message(): void
    {
        $schedule = $this->makeSchedule();
        $staff = $this->makeStaff($schedule);
        $message = ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $staff->id, 'sender_role' => 'staff', 'body' => 'หมุด']);

        $this->actingAs($staff, 'sanctum')->postJson("/api/v1/schedules/{$schedule->id}/chat/messages/{$message->id}/pin")->assertOk();
        $this->actingAs($staff, 'sanctum')
            ->deleteJson("/api/v1/schedules/{$schedule->id}/chat/messages/{$message->id}/pin")
            ->assertOk()
            ->assertJsonPath('data.pinned_message', null);

        $this->assertNull($message->fresh()->pinned_at);
    }

    public function test_reaction_toggles_on_and_off(): void
    {
        $schedule = $this->makeSchedule();
        $user = User::factory()->create();
        $this->bookOnto($user, $schedule);
        $message = ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $user->id, 'sender_role' => 'customer', 'body' => 'เย้']);

        // Add 👍
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages/{$message->id}/react", ['emoji' => '👍'])
            ->assertOk()
            ->assertJsonPath('data.reactions.0.emoji', '👍')
            ->assertJsonPath('data.reactions.0.count', 1);

        // Toggle off
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages/{$message->id}/react", ['emoji' => '👍'])
            ->assertOk()
            ->assertJsonCount(0, 'data.reactions');

        $this->assertDatabaseCount('chat_message_reactions', 0);
    }

    public function test_reaction_rejects_unknown_emoji(): void
    {
        $schedule = $this->makeSchedule();
        $user = User::factory()->create();
        $this->bookOnto($user, $schedule);
        $message = ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $user->id, 'sender_role' => 'customer', 'body' => 'x']);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages/{$message->id}/react", ['emoji' => '💩'])
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('emoji');
    }

    public function test_typing_ok_for_member_and_forbidden_for_stranger(): void
    {
        $schedule = $this->makeSchedule();
        $member = User::factory()->create();
        $this->bookOnto($member, $schedule);
        $stranger = User::factory()->create();

        $this->actingAs($member, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/typing")
            ->assertOk();

        $this->actingAs($stranger, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/typing")
            ->assertForbidden();
    }

    public function test_joined_broadcasts_for_member_and_forbidden_for_stranger(): void
    {
        Event::fake([ChatJoined::class]);

        $schedule = $this->makeSchedule();
        $member = User::factory()->create();
        $this->bookOnto($member, $schedule);
        $stranger = User::factory()->create();

        $this->actingAs($member, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/joined")
            ->assertOk();

        Event::assertDispatched(ChatJoined::class, fn ($e) => $e->scheduleId === $schedule->id
            && $e->userId === $member->id);

        $this->actingAs($stranger, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/joined")
            ->assertForbidden();
    }

    public function test_depart_posts_system_message_into_chat(): void
    {
        $schedule = $this->makeSchedule();
        $staff = $this->makeStaff($schedule);

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/v1/driver/schedules/{$schedule->id}/depart")
            ->assertOk();

        $this->assertDatabaseHas('chat_messages', [
            'schedule_id' => $schedule->id,
            'sender_role' => 'system',
        ]);
    }

    public function test_my_conversations_lists_member_rooms_with_unread(): void
    {
        $withChat = $this->makeSchedule();
        $noChat = $this->makeSchedule();

        $me = User::factory()->create();
        $other = User::factory()->create();
        $this->bookOnto($me, $withChat);
        $this->bookOnto($other, $withChat);
        $this->bookOnto($me, $noChat);

        // Other posts 2 messages in $withChat; $me has read none → unread 2.
        ChatMessage::create(['schedule_id' => $withChat->id, 'user_id' => $other->id, 'sender_role' => 'customer', 'body' => 'หนึ่ง']);
        ChatMessage::create(['schedule_id' => $withChat->id, 'user_id' => $other->id, 'sender_role' => 'customer', 'body' => 'สอง']);

        $response = $this->actingAs($me, 'sanctum')
            ->getJson('/api/v1/chat/my-conversations')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Room with activity sorts first and reports the unread count: the two
        // messages above plus the two system notices the second booking seeds
        // (welcome + "เพื่อนร่วมทริปเข้าร่วมแล้ว" — see ChatRoomEventService).
        $response->assertJsonPath('data.0.schedule_id', $withChat->id)
            ->assertJsonPath('data.0.unread_count', 4)
            ->assertJsonPath('data.1.schedule_id', $noChat->id)
            ->assertJsonPath('data.1.unread_count', 0);
    }

    public function test_my_conversations_counts_after_the_read_marker_and_skips_own_and_hidden(): void
    {
        $room = $this->makeSchedule();
        $other = $this->makeSchedule();
        $me = User::factory()->create();
        $friend = User::factory()->create();
        $this->bookOnto($me, $room);
        $this->bookOnto($friend, $room);
        $this->bookOnto($me, $other);

        $say = fn (TripSchedule $s, ?User $u, string $body) => ChatMessage::create([
            'schedule_id' => $s->id,
            'user_id' => $u?->id,
            'sender_role' => $u ? 'customer' : 'system',
            'body' => $body,
        ]);

        $seen = $say($room, $friend, 'อ่านแล้ว');
        ChatRead::updateOrCreate(
            ['schedule_id' => $room->id, 'user_id' => $me->id],
            ['last_read_message_id' => $seen->id],
        );
        $say($room, $friend, 'ใหม่ 1');
        $say($room, $me, 'ของฉันเอง ไม่นับ');
        $say($room, null, 'ข้อความระบบ นับ');
        $say($room, $friend, 'ล่าสุดที่เห็นได้');
        $say($room, $friend, 'ถูกซ่อน')->forceFill(['hidden_at' => now()])->save();
        $say($other, $friend, 'ห้องอื่น');

        $rows = collect($this->actingAs($me, 'sanctum')
            ->getJson('/api/v1/chat/my-conversations')
            ->assertOk()
            ->json('data'))
            ->keyBy('schedule_id');

        // ใหม่ 1 + ข้อความระบบ + ล่าสุดที่เห็นได้ (ข้อความของตัวเองและที่ถูกซ่อนไม่นับ)
        $this->assertSame(3, $rows[$room->id]['unread_count']);
        $this->assertSame('ล่าสุดที่เห็นได้', $rows[$room->id]['last_message']['body']);
        $this->assertSame($friend->nickname ?: $friend->name, $rows[$room->id]['last_message']['sender_name']);
        // ห้องที่ไม่เคยเปิดอ่าน นับทุกข้อความของคนอื่น (รวมข้อความระบบตอนมีคนเข้าห้อง)
        $this->assertSame(
            ChatMessage::where('schedule_id', $other->id)
                ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $me->id))
                ->whereNull('hidden_at')
                ->count(),
            $rows[$other->id]['unread_count'],
        );
        $this->assertSame('ห้องอื่น', $rows[$other->id]['last_message']['body']);
    }

    public function test_my_conversations_query_count_does_not_grow_with_messages(): void
    {
        $room = $this->makeSchedule();
        $me = User::factory()->create();
        $friend = User::factory()->create();
        $this->bookOnto($me, $room);
        $this->bookOnto($friend, $room);

        $count = function () use ($me) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($me, 'sanctum')->getJson('/api/v1/chat/my-conversations')->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $before = $count();
        for ($i = 0; $i < 30; $i++) {
            ChatMessage::create(['schedule_id' => $room->id, 'user_id' => $friend->id, 'sender_role' => 'customer', 'body' => "ข้อความ {$i}"]);
        }

        $this->assertSame($before, $count());
    }

    public function test_my_conversations_empty_for_non_member(): void
    {
        $this->makeSchedule();
        $outsider = User::factory()->create();

        $this->actingAs($outsider, 'sanctum')
            ->getJson('/api/v1/chat/my-conversations')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_first_room_open_seeds_a_welcome_system_message(): void
    {
        Bus::fake();
        $schedule = $this->makeSchedule();
        $user = User::factory()->create();
        $this->bookOnto($user, $schedule);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/messages")
            ->assertOk()
            ->assertJsonPath('data.messages.0.sender_role', 'system');

        // Idempotent — opening again does not add a second welcome.
        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/messages")
            ->assertOk()
            ->assertJsonCount(1, 'data.messages');

        $this->assertSame(
            1,
            ChatMessage::where('schedule_id', $schedule->id)->where('sender_role', 'system')->count(),
        );
    }

    public function test_author_can_edit_own_message(): void
    {
        Bus::fake();
        $schedule = $this->makeSchedule();
        $user = User::factory()->create();
        $this->bookOnto($user, $schedule);

        $id = $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages", ['body' => 'พิมพ์ผิด'])
            ->json('data.id');

        $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/schedules/{$schedule->id}/chat/messages/{$id}", ['body' => 'แก้ไขแล้ว'])
            ->assertOk()
            ->assertJsonPath('data.body', 'แก้ไขแล้ว')
            ->assertJsonPath('data.is_deleted', false);

        $this->assertNotNull(ChatMessage::find($id)->edited_at);
    }

    public function test_cannot_edit_someone_elses_message(): void
    {
        Bus::fake();
        $schedule = $this->makeSchedule();
        $author = User::factory()->create();
        $other = User::factory()->create();
        $this->bookOnto($author, $schedule);
        $this->bookOnto($other, $schedule);

        $id = $this->actingAs($author, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages", ['body' => 'ของฉัน'])
            ->json('data.id');

        $this->actingAs($other, 'sanctum')
            ->putJson("/api/v1/schedules/{$schedule->id}/chat/messages/{$id}", ['body' => 'แอบแก้'])
            ->assertStatus(403);
    }

    public function test_author_can_delete_and_staff_can_delete_any(): void
    {
        Bus::fake();
        Role::findOrCreate('staff');
        $schedule = $this->makeSchedule();
        $author = User::factory()->create();
        $staff = User::factory()->create();
        $staff->assignRole('staff');
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);
        $this->bookOnto($author, $schedule);

        $ownId = $this->actingAs($author, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages", ['body' => 'ลบเองได้'])
            ->json('data.id');

        $this->actingAs($author, 'sanctum')
            ->deleteJson("/api/v1/schedules/{$schedule->id}/chat/messages/{$ownId}")
            ->assertOk()
            ->assertJsonPath('data.is_deleted', true)
            ->assertJsonPath('data.body', null);

        // Staff can delete a customer's message.
        $custId = $this->actingAs($author, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages", ['body' => 'สตาฟลบได้'])
            ->json('data.id');

        $this->actingAs($staff, 'sanctum')
            ->deleteJson("/api/v1/schedules/{$schedule->id}/chat/messages/{$custId}")
            ->assertOk()
            ->assertJsonPath('data.is_deleted', true);
    }

    public function test_mentions_are_persisted_and_pushed_to_mentioned_members(): void
    {
        Bus::fake();
        $schedule = $this->makeSchedule();
        $sender = User::factory()->create();
        $mentioned = User::factory()->create();
        $stranger = User::factory()->create(); // not a room member
        $this->bookOnto($sender, $schedule);
        $this->bookOnto($mentioned, $schedule);

        $id = $this->actingAs($sender, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/messages", [
                'body' => '@เพื่อน มาประชุมหน่อย',
                'mentions' => [$mentioned->id, $stranger->id], // stranger filtered out
            ])
            ->assertCreated()
            ->json('data.id');

        $this->assertSame([$mentioned->id], ChatMessage::find($id)->mentions);

        Bus::assertDispatched(
            SendChatPushJob::class,
            fn (SendChatPushJob $job) => $job->mentionedUserIds === [$mentioned->id],
        );
    }

    public function test_admin_conversation_list_flags_rooms_that_need_attention(): void
    {
        Role::findOrCreate('admin');
        Role::findOrCreate('staff');

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $waiting = $this->makeSchedule();
        $answered = $this->makeSchedule();

        $customer = User::factory()->create();
        $this->bookOnto($customer, $waiting);
        $this->bookOnto($customer, $answered);

        $staff = User::factory()->create();
        $staff->assignRole('staff');
        $answered->staff()->attach($staff->id, ['assigned_by' => $admin->id]);

        ChatMessage::create(['schedule_id' => $waiting->id, 'user_id' => $customer->id, 'sender_role' => 'customer', 'body' => 'ขึ้นรถกี่โมงครับ']);
        ChatMessage::create(['schedule_id' => $answered->id, 'user_id' => $customer->id, 'sender_role' => 'customer', 'body' => 'ขึ้นรถกี่โมงครับ']);
        ChatMessage::create(['schedule_id' => $answered->id, 'user_id' => $staff->id, 'sender_role' => 'staff', 'body' => '05:00 ครับ']);

        $rooms = collect($this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/chat/conversations')
            ->assertOk()
            ->json('data'))
            ->keyBy('schedule_id');

        $this->assertTrue($rooms[$waiting->id]['needs_reply']);
        $this->assertSame(1, $rooms[$waiting->id]['unread_count']);
        $this->assertSame(0, $rooms[$waiting->id]['staff_count']);

        $this->assertFalse($rooms[$answered->id]['needs_reply']);
        $this->assertSame(2, $rooms[$answered->id]['unread_count']);
        $this->assertSame(1, $rooms[$answered->id]['staff_count']);
        $this->assertSame([$staff->nickname ?: $staff->name], $rooms[$answered->id]['staff_names']);

        // เดินทางเดือนหน้า → นับเป็นวันตามเวลาไทย ไม่ใช่ UTC ของเซิร์ฟเวอร์
        $this->assertSame(
            (int) now('Asia/Bangkok')->startOfDay()->diffInDays($waiting->departure_date->toDateString(), false),
            $rooms[$waiting->id]['days_until'],
        );
    }

    public function test_admin_conversation_list_does_not_count_own_messages_as_unread(): void
    {
        Role::findOrCreate('admin');

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $schedule = $this->makeSchedule();
        $customer = User::factory()->create();
        $this->bookOnto($customer, $schedule);

        ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $customer->id, 'sender_role' => 'customer', 'body' => 'สวัสดีครับ']);
        $mine = ChatMessage::create(['schedule_id' => $schedule->id, 'user_id' => $admin->id, 'sender_role' => 'admin', 'body' => 'สวัสดีครับ']);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/read", ['message_id' => $mine->id])
            ->assertOk();

        $room = collect($this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/chat/conversations')
            ->json('data'))
            ->firstWhere('schedule_id', $schedule->id);

        $this->assertSame(0, $room['unread_count']);
        $this->assertFalse($room['needs_reply']);
    }
}
