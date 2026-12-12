<?php

namespace Tests\Feature;

use App\Models\SmartNotification;
use App\Models\Stay;
use App\Models\StayBooking;
use App\Models\StayRoom;
use App\Models\StayRoomNight;
use App\Models\StayRoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ผังห้องจากมุมสูง + เลือกห้องเองแบบเลือกที่นั่งในรถ (StayRoomMapService)
 */
class StayRoomMapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('operator', 'web');
        Role::findOrCreate('finance', 'web');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function stay(array $overrides = []): Stay
    {
        return Stay::create(array_merge([
            'name' => 'บ้านริมธาร',
            'slug' => 'baan-rim-than-'.uniqid(),
            'type' => 'homestay',
            'community_name' => 'ชุมชนบ้านห้วยตึงเฒ่า',
            'province' => 'เชียงใหม่',
            'host_name' => 'ป้าแก้ว',
            'host_phone' => '0811111111',
            'booking_mode' => Stay::MODE_INSTANT,
            'cancellation_policy' => 'moderate',
            'commission_percent' => 10,
            'status' => Stay::STATUS_ACTIVE,
            'host_token' => Stay::newHostToken(),
        ], $overrides));
    }

    private function type(Stay $stay, array $overrides = []): StayRoomType
    {
        return $stay->roomTypes()->create(array_merge([
            'name' => 'บ้านหลังเล็ก',
            'units' => 1,
            'base_guests' => 2,
            'max_guests' => 2,
            'price_per_night' => 800,
        ], $overrides));
    }

    /** ผัง: บ้านหลังเล็ก A1 A2 A3 + บ้านครอบครัว F1 */
    private function mapped(array $stayOverrides = []): array
    {
        $stay = $this->stay($stayOverrides);
        $small = $this->type($stay);
        $family = $this->type($stay, ['name' => 'บ้านครอบครัว', 'max_guests' => 5, 'base_guests' => 4, 'price_per_night' => 2000]);

        $this->actingAs($this->admin(), 'sanctum')->putJson("/api/v1/admin/stays/{$stay->id}/room-map", [
            'aspect' => 1.6,
            'landmarks' => [
                ['kind' => 'entrance', 'label' => '', 'x' => 500, 'y' => 980],
                ['kind' => 'river', 'label' => 'ลำธารแม่วาง', 'x' => 100, 'y' => 100],
            ],
            'rooms' => [
                ['room_type_id' => $small->id, 'name' => 'A1', 'x' => 100, 'y' => 200, 'w' => 120, 'h' => 90],
                ['room_type_id' => $small->id, 'name' => 'A2', 'x' => 260, 'y' => 200, 'w' => 120, 'h' => 90, 'note' => 'ติดลำธาร'],
                ['room_type_id' => $small->id, 'name' => 'A3', 'x' => 420, 'y' => 200, 'w' => 120, 'h' => 90, 'shape' => 'round'],
                ['room_type_id' => $family->id, 'name' => 'F1', 'x' => 600, 'y' => 500, 'w' => 200, 'h' => 150, 'rotation' => 15],
            ],
        ])->assertOk();

        $rooms = StayRoom::where('stay_id', $stay->id)->get()->keyBy('name');

        return [$stay->fresh(), $small->fresh(), $family->fresh(), $rooms];
    }

    private function monday(int $weeksAhead = 4): Carbon
    {
        return now('Asia/Bangkok')->startOfDay()->addWeeks($weeksAhead)->startOfWeek(Carbon::MONDAY);
    }

    private function payload(StayRoomType $type, Carbon $in, array $overrides = []): array
    {
        return array_merge([
            'room_type_id' => $type->id,
            'check_in' => $in->toDateString(),
            'check_out' => $in->copy()->addDays(2)->toDateString(),
            'guests' => 2,
            'guest_name' => 'สมหญิง ใจดี',
            'guest_phone' => '0899999999',
        ], $overrides);
    }

    private function book(Stay $stay, array $payload, ?User $user = null)
    {
        return $this->actingAs($user ?? User::factory()->create(), 'sanctum')->postJson("/api/v1/stays/{$stay->slug}/bookings", $payload);
    }

    private function statuses(Stay $stay, Carbon $in): array
    {
        $res = $this->getJson("/api/v1/stays/{$stay->slug}/availability?check_in={$in->toDateString()}&check_out={$in->copy()->addDays(2)->toDateString()}")->assertOk();

        return collect($res->json('data.room_statuses'))->pluck('status', 'id')->all();
    }

    // ── ผัง ─────────────────────────────────────────────────────────

    public function test_admin_saves_map_and_units_follow_the_rooms(): void
    {
        [$stay, $small, $family, $rooms] = $this->mapped();

        $this->assertSame(3, $small->units);
        $this->assertSame(1, $family->units);

        $detail = $this->getJson("/api/v1/stays/{$stay->slug}")->assertOk();
        $map = $detail->json('data.room_map');
        $this->assertSame(1.6, (float) $map['aspect']);
        $this->assertSame(['A1', 'A2', 'A3', 'F1'], array_column($map['rooms'], 'name'));
        $this->assertSame('round', $map['rooms'][2]['shape']);
        $this->assertSame(15, $map['rooms'][3]['rotation']);
        $this->assertSame('ติดลำธาร', $map['rooms'][1]['note']);
        // จุดสังเกตไม่ได้ตั้งชื่อ = ชื่อตั้งต้นของชนิดนั้น
        $this->assertSame('ทางเข้า', $map['landmarks'][0]['label']);
        $this->assertSame('door_front', $map['landmarks'][0]['icon']);
        $this->assertSame('ลำธารแม่วาง', $map['landmarks'][1]['label']);

        // แก้จำนวนห้องที่ช่องตัวเลขไม่ได้แล้ว — มาจากผัง
        $this->actingAs($this->admin(), 'sanctum')->putJson("/api/v1/admin/stay-rooms/{$small->id}", ['units' => 9])->assertOk();
        $this->assertSame(3, $small->fresh()->units);

        $admin = $this->actingAs($this->admin(), 'sanctum')->getJson("/api/v1/admin/stays/{$stay->id}")->assertOk();
        $this->assertCount(4, $admin->json('data.room_map.rooms'));
        $this->assertSame(3, $admin->json('data.rooms.0.map_rooms_count'));
    }

    public function test_stay_without_rooms_on_map_has_no_map(): void
    {
        $stay = $this->stay();
        $this->type($stay);

        $this->getJson("/api/v1/stays/{$stay->slug}")->assertOk()->assertJsonPath('data.room_map', null);
        $in = $this->monday();
        $this->assertSame([], $this->statuses($stay, $in));
    }

    public function test_map_rejects_duplicate_names(): void
    {
        $stay = $this->stay();
        $type = $this->type($stay);

        $this->actingAs($this->admin(), 'sanctum')->putJson("/api/v1/admin/stays/{$stay->id}/room-map", [
            'rooms' => [
                ['room_type_id' => $type->id, 'name' => 'A1', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100],
                ['room_type_id' => $type->id, 'name' => 'a1', 'x' => 200, 'y' => 0, 'w' => 100, 'h' => 100],
            ],
        ])->assertStatus(422);
    }

    // ── จอง ─────────────────────────────────────────────────────────

    public function test_customer_picks_rooms_on_the_map_and_others_see_them_taken(): void
    {
        [$stay, $small, , $rooms] = $this->mapped();
        $in = $this->monday();

        $quote = $this->postJson("/api/v1/stays/{$stay->slug}/quote", $this->payload($small, $in, [
            'room_ids' => [$rooms['A2']->id, $rooms['A3']->id], 'guests' => 4,
        ]))->assertOk();
        $this->assertSame(2, $quote->json('data.units'));
        $this->assertSame(3200.0, (float) $quote->json('data.room_amount'));

        $res = $this->book($stay, $this->payload($small, $in, [
            'room_ids' => [$rooms['A2']->id, $rooms['A3']->id], 'guests' => 4,
        ]))->assertCreated();

        $this->assertSame(2, $res->json('data.units'));
        $this->assertSame(['A2', 'A3'], array_column($res->json('data.rooms'), 'name'));

        $statuses = $this->statuses($stay, $in);
        $this->assertSame('free', $statuses[$rooms['A1']->id]);
        $this->assertSame('booked', $statuses[$rooms['A2']->id]);
        $this->assertSame('booked', $statuses[$rooms['A3']->id]);

        // คนที่สองแตะห้องเดียวกัน — ไม่ได้
        $this->book($stay, $this->payload($small, $in, ['room_ids' => [$rooms['A2']->id]]))
            ->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'A2'));

        // ช่วงที่ซ้อนกันแค่คืนเดียวก็ไม่ได้ · คืนวันเช็คเอาต์ว่าง
        $this->book($stay, $this->payload($small, $in->copy()->addDay(), ['room_ids' => [$rooms['A3']->id]]))->assertStatus(422);
        $this->book($stay, $this->payload($small, $in->copy()->addDays(2), ['room_ids' => [$rooms['A3']->id]]))->assertCreated();
    }

    public function test_rooms_of_another_type_and_too_many_guests_are_refused(): void
    {
        [$stay, $small, , $rooms] = $this->mapped();
        $in = $this->monday();

        $this->book($stay, $this->payload($small, $in, ['room_ids' => [$rooms['F1']->id]]))->assertStatus(422);
        // ห้องเดียวรับได้ 2 คน
        $this->postJson("/api/v1/stays/{$stay->slug}/quote", $this->payload($small, $in, [
            'room_ids' => [$rooms['A1']->id], 'guests' => 3,
        ]))->assertStatus(422);
    }

    public function test_no_room_ids_means_the_system_picks_free_rooms_in_map_order(): void
    {
        [$stay, $small, , $rooms] = $this->mapped();
        $in = $this->monday();

        $this->book($stay, $this->payload($small, $in, ['room_ids' => [$rooms['A1']->id]]))->assertCreated();
        $res = $this->book($stay, $this->payload($small, $in, ['units' => 2, 'guests' => 3]))->assertCreated();
        $this->assertSame(['A2', 'A3'], array_column($res->json('data.rooms'), 'name'));

        // เต็มแล้วทั้งแบบ
        $this->book($stay, $this->payload($small, $in))->assertStatus(422);
    }

    public function test_unpaid_booking_past_its_deadline_frees_the_room(): void
    {
        [$stay, $small, , $rooms] = $this->mapped();
        $in = $this->monday();
        $this->book($stay, $this->payload($small, $in, ['room_ids' => [$rooms['A1']->id]]))->assertCreated();
        $this->assertSame('booked', $this->statuses($stay, $in)[$rooms['A1']->id]);

        Carbon::setTestNow(now()->addMinutes(31));
        $this->assertSame('free', $this->statuses($stay, $in)[$rooms['A1']->id]);
        $this->book($stay, $this->payload($small, $in, ['room_ids' => [$rooms['A1']->id]]))->assertCreated();
    }

    public function test_approving_a_request_whose_room_was_taken_gives_another_free_room(): void
    {
        [$stay, $small, , $rooms] = $this->mapped(['booking_mode' => Stay::MODE_REQUEST]);
        $in = $this->monday();

        $first = $this->book($stay, $this->payload($small, $in, ['room_ids' => [$rooms['A1']->id]]))->assertCreated();
        $second = $this->book($stay, $this->payload($small, $in, ['room_ids' => [$rooms['A1']->id]]))->assertCreated();
        // คำขอยังไม่กันห้อง
        $this->assertSame('free', $this->statuses($stay, $in)[$rooms['A1']->id]);

        $this->postJson("/api/v1/host/stays/{$stay->host_token}/bookings/{$first->json('data.ref')}/approve")->assertOk();
        $this->postJson("/api/v1/host/stays/{$stay->host_token}/bookings/{$second->json('data.ref')}/approve")->assertOk();

        $secondBooking = StayBooking::where('ref', $second->json('data.ref'))->first();
        $this->assertSame(['A2'], $secondBooking->bookingRooms()->pluck('room_label')->all());
        $note = SmartNotification::where('user_id', $secondBooking->user_id)->where('type', 'stay_request_approved')->latest('id')->first();
        $this->assertStringContainsString('A2', $note->body ?? $note->message ?? '');
    }

    // ── เจ้าของ/ทีมงาน ───────────────────────────────────────────────

    public function test_host_closes_a_single_room_and_counts_follow(): void
    {
        [$stay, $small, , $rooms] = $this->mapped();
        $in = $this->monday();
        $base = "/api/v1/host/stays/{$stay->host_token}";

        $this->postJson("{$base}/nights", [
            'room_type_id' => $small->id, 'from' => $in->toDateString(), 'to' => $in->toDateString(),
            'closed_room_ids' => [$rooms['A3']->id],
        ])->assertOk();

        $this->assertSame(1, StayRoomNight::where('room_type_id', $small->id)->first()->closed_units);
        $this->assertSame('closed', $this->statuses($stay, $in)[$rooms['A3']->id]);
        $availability = $this->getJson("/api/v1/stays/{$stay->slug}/availability?check_in={$in->toDateString()}&check_out={$in->copy()->addDays(2)->toDateString()}");
        $this->assertSame(2, collect($availability->json('data.rooms'))->firstWhere('id', $small->id)['available_units']);

        $calendar = $this->getJson("{$base}/calendar?month=".$in->format('Y-m'))->assertOk();
        $smallCal = collect($calendar->json('data.rooms'))->firstWhere('room_type_id', $small->id);
        $this->assertSame(['A1', 'A2', 'A3'], array_column($smallCal['map_rooms'], 'name'));
        $this->assertSame([$rooms['A3']->id], collect($smallCal['days'])->firstWhere('date', $in->toDateString())['closed_rooms']);

        // ส่งจำนวนห้องเฉย ๆ ไม่ได้ ต้องบอกว่าห้องไหน
        $this->postJson("{$base}/nights", [
            'room_type_id' => $small->id, 'from' => $in->toDateString(), 'to' => $in->toDateString(), 'closed_units' => 1,
        ])->assertStatus(422);

        // ห้องที่มีแขกจองปิดไม่ได้
        $this->book($stay, $this->payload($small, $in->copy()->addDays(7), ['room_ids' => [$rooms['A1']->id]]))->assertCreated();
        $this->postJson("{$base}/nights", [
            'room_type_id' => $small->id, 'from' => $in->copy()->addDays(7)->toDateString(), 'to' => $in->copy()->addDays(7)->toDateString(),
            'closed_room_ids' => [$rooms['A1']->id],
        ])->assertStatus(422);

        // เปิดทุกห้อง
        $this->postJson("{$base}/nights", [
            'room_type_id' => $small->id, 'from' => $in->toDateString(), 'to' => $in->toDateString(), 'closed_room_ids' => [],
        ])->assertOk();
        $this->assertSame('free', $this->statuses($stay, $in)[$rooms['A3']->id]);
        $this->assertSame(0, StayRoomNight::where('room_type_id', $small->id)->where('night', $in->toDateString())->count());
    }

    public function test_staff_and_host_move_a_guest_to_another_room(): void
    {
        [$stay, $small, , $rooms] = $this->mapped();
        $in = $this->monday();
        $guest = User::factory()->create();
        $ref = $this->book($stay, $this->payload($small, $in, ['room_ids' => [$rooms['A1']->id]]), $guest)->json('data.ref');
        $this->book($stay, $this->payload($small, $in, ['room_ids' => [$rooms['A2']->id]]))->assertCreated();

        $options = $this->actingAs($this->admin(), 'sanctum')->getJson("/api/v1/admin/stay-bookings/{$ref}/room-options")->assertOk();
        $this->assertSame(['free', 'booked', 'free'], array_column($options->json('data'), 'status'));
        $this->assertTrue($options->json('data.0.current'));

        // ห้องที่มีแขกอีกคน — ไม่ได้
        $this->actingAs($this->admin(), 'sanctum')->postJson("/api/v1/admin/stay-bookings/{$ref}/move-rooms", ['room_ids' => [$rooms['A2']->id]])
            ->assertStatus(422);

        $this->actingAs($this->admin(), 'sanctum')->postJson("/api/v1/admin/stay-bookings/{$ref}/move-rooms", ['room_ids' => [$rooms['A3']->id]])
            ->assertOk()
            ->assertJsonPath('data.rooms.0.name', 'A3');
        $this->assertTrue(SmartNotification::where('user_id', $guest->id)->where('type', 'stay_rooms_moved')->exists());
        $this->assertSame('free', $this->statuses($stay, $in)[$rooms['A1']->id]);

        // เจ้าของย้ายกลับ — จำนวนห้องต้องเท่าเดิม
        $base = "/api/v1/host/stays/{$stay->host_token}";
        $this->postJson("{$base}/bookings/{$ref}/move-rooms", ['room_ids' => [$rooms['A1']->id, $rooms['A2']->id]])->assertStatus(422);
        $this->postJson("{$base}/bookings/{$ref}/move-rooms", ['room_ids' => [$rooms['A1']->id]])
            ->assertOk()
            ->assertJsonPath('data.rooms.0.name', 'A1');
    }

    public function test_room_with_an_upcoming_guest_cannot_be_removed_from_the_map(): void
    {
        [$stay, $small, $family, $rooms] = $this->mapped();
        $this->book($stay, $this->payload($small, $this->monday(), ['room_ids' => [$rooms['A1']->id]]))->assertCreated();

        $keep = fn (array $names) => collect($rooms)->only($names)->map(fn (StayRoom $r) => [
            'id' => $r->id, 'room_type_id' => $r->room_type_id, 'name' => $r->name, 'x' => $r->x, 'y' => $r->y, 'w' => $r->w, 'h' => $r->h,
        ])->values()->all();

        $this->actingAs($this->admin(), 'sanctum')->putJson("/api/v1/admin/stays/{$stay->id}/room-map", ['rooms' => $keep(['A2', 'A3', 'F1'])])
            ->assertStatus(422);

        // ห้องว่าง (A3) ลบได้ จำนวนห้องของแบบลดตาม
        $this->actingAs($this->admin(), 'sanctum')->putJson("/api/v1/admin/stays/{$stay->id}/room-map", ['rooms' => $keep(['A1', 'A2', 'F1'])])
            ->assertOk();
        $this->assertSame(2, $small->fresh()->units);
        $this->assertSame(1, $family->fresh()->units);
    }
}
