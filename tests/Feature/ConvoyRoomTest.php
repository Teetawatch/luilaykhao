<?php

namespace Tests\Feature;

use App\Jobs\BroadcastIncidentReport;
use App\Jobs\BroadcastSosAlert;
use App\Jobs\DeliverSosAlert;
use App\Models\Booking;
use App\Models\ConvoyMessage;
use App\Models\ConvoyStop;
use App\Models\Incident;
use App\Models\ScheduleAnnouncement;
use App\Models\ScheduleItineraryItem;
use App\Models\ScheduleStaffAssignment;
use App\Models\SmartNotification;
use App\Models\SosAlert;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use App\Services\ConvoyBoardService;
use App\Services\ConvoyRoomService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ขบวนรถเฟส 2-5 — ห้องสตาฟข้ามคัน, กระดานขบวน, SOS/แจ้งเหตุถึงคันอื่น,
 * หัวหน้าทริปประกาศ/ติ๊กกำหนดการครั้งเดียวทุกคัน และคันท้ายที่คนน้อยไม่ถูกนับว่าคนไม่ครบ
 */
class ConvoyRoomTest extends TestCase
{
    use RefreshDatabase;

    private Trip $trip;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'operator', 'staff'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        $this->trip = Trip::create([
            'title' => 'เดินป่าภูกระดึง',
            'slug' => 'trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เลย',
            'difficulty' => 'easy',
            'duration_days' => 3,
            'max_participants' => 12,
            'price_per_person' => 1500,
            'status' => 'active',
        ]);
        $this->date = now('Asia/Bangkok')->toDateString();
    }

    private function van(array $overrides = []): TripSchedule
    {
        return TripSchedule::create(array_merge([
            'trip_id' => $this->trip->id,
            'departure_date' => $this->date,
            'return_date' => now('Asia/Bangkok')->addDays(2)->toDateString(),
            'total_seats' => 12,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ], $overrides));
    }

    private function vehicle(array $overrides = []): Vehicle
    {
        return Vehicle::create(array_merge([
            'name' => 'รถตู้',
            'type' => 'van',
            'capacity' => 12,
            'license_plate' => 'กข '.random_int(1000, 9999),
        ], $overrides));
    }

    private function staffOn(TripSchedule $schedule, string $nickname = 'พี่เอ', bool $lead = false): User
    {
        $user = User::factory()->create(['nickname' => $nickname, 'phone' => '08'.random_int(10000000, 99999999)]);
        $user->assignRole('staff');
        ScheduleStaffAssignment::create(['schedule_id' => $schedule->id, 'user_id' => $user->id, 'is_lead' => $lead]);

        return $user;
    }

    private function customerOn(TripSchedule $schedule): User
    {
        $customer = User::factory()->create();
        Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $customer->id,
            'schedule_id' => $schedule->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'confirmed',
            'total_amount' => 1500,
        ]);

        return $customer;
    }

    public function test_staff_of_every_van_share_one_room_and_customers_cannot_read_it(): void
    {
        $one = $this->van();
        $two = $this->van();
        $a = $this->staffOn($one, 'พี่เอ');
        $b = $this->staffOn($two, 'พี่บี');
        $customer = $this->customerOn($two);

        $this->actingAs($a)->postJson("/api/v1/schedules/{$one->id}/convoy/room", ['body' => 'คันหนึ่งแวะปั๊มบางปะอิน'])
            ->assertCreated()
            ->assertJsonPath('data.position', 1)
            ->assertJsonPath('data.is_mine', true);

        $this->actingAs($b)->getJson("/api/v1/schedules/{$two->id}/convoy/room")
            ->assertOk()
            ->assertJsonPath('data.messages.0.body', 'คันหนึ่งแวะปั๊มบางปะอิน')
            ->assertJsonPath('data.messages.0.position', 1)
            ->assertJsonPath('data.messages.0.is_mine', false)
            ->assertJsonPath('data.can_broadcast', false);

        $this->actingAs($customer)->getJson("/api/v1/schedules/{$two->id}/convoy/room")->assertForbidden();
        $this->actingAs($customer)->postJson("/api/v1/schedules/{$two->id}/convoy/room", ['body' => 'hi'])->assertForbidden();
    }

    public function test_status_buttons_and_voice_messages(): void
    {
        Storage::fake(config('filesystems.default'));
        Storage::fake('public');

        $one = $this->van();
        $two = $this->van();
        $a = $this->staffOn($one);
        $this->staffOn($two);

        $this->actingAs($a)->postJson("/api/v1/schedules/{$one->id}/convoy/room", ['status_code' => 'nope'])
            ->assertStatus(422);

        $this->actingAs($a)->postJson("/api/v1/schedules/{$one->id}/convoy/room", ['status_code' => 'rest_stop'])
            ->assertCreated()
            ->assertJsonPath('data.kind', 'status')
            ->assertJsonPath('data.status_label', 'แวะพัก');

        $this->actingAs($a)->post("/api/v1/schedules/{$one->id}/convoy/room", [
            'audio' => UploadedFile::fake()->create('clip.m4a', 40, 'audio/mp4'),
            'audio_duration_ms' => 3200,
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.kind', 'voice')
            ->assertJsonPath('data.audio_duration_ms', 3200);

        $this->actingAs($a)->postJson("/api/v1/schedules/{$one->id}/convoy/room", [])->assertStatus(422);
    }

    public function test_unread_counts_others_messages_until_read(): void
    {
        $one = $this->van();
        $two = $this->van();
        $a = $this->staffOn($one);
        $b = $this->staffOn($two);
        $room = app(ConvoyRoomService::class);

        $room->post($two, $b, 'ของตัวเอง');
        $room->post($one, $a, 'หนึ่ง');
        $room->post($one, $a, 'สอง');

        $this->assertSame(2, $room->unreadCount($two, $b));

        $this->actingAs($b)->postJson("/api/v1/schedules/{$two->id}/convoy/room/read")->assertOk();
        $this->assertSame(0, $room->unreadCount($two, $b));
    }

    public function test_board_counts_departed_vans_and_posts_all_departed_once(): void
    {
        $one = $this->van();
        $two = $this->van();
        $a = $this->staffOn($one);
        $b = $this->staffOn($two);
        $room = app(ConvoyRoomService::class);

        $room->post($one, $a, null, 'departed');

        $this->actingAs($b)->getJson("/api/v1/schedules/{$two->id}/convoy/board")
            ->assertOk()
            ->assertJsonPath('data.departed_count', 1)
            ->assertJsonPath('data.all_departed', false)
            ->assertJsonPath('data.vans.0.last_status.code', 'departed');

        $room->post($two, $b, null, 'departed');
        app(ConvoyBoardService::class)->watch();
        app(ConvoyBoardService::class)->watch();

        $this->assertSame(1, ConvoyMessage::where('system_key', 'all_departed')->count());
        $this->actingAs($b)->getJson("/api/v1/schedules/{$two->id}/convoy/board")
            ->assertJsonPath('data.all_departed', true);
    }

    public function test_gps_records_regroup_arrivals_and_spread(): void
    {
        $one = $this->van(['vehicle_id' => $this->vehicle()->id]);
        $two = $this->van(['vehicle_id' => $this->vehicle()->id]);
        $a = $this->staffOn($one);
        $this->staffOn($two);

        $stop = ConvoyStop::create([
            'trip_id' => $this->trip->id,
            'departure_date' => $this->date,
            'title' => 'ปั๊ม ปตท. บางปะอิน',
            'latitude' => 14.2300000,
            'longitude' => 100.5800000,
        ]);

        // คัน 1 อยู่ที่จุดรวม คัน 2 ห่างไป ~33 กม.
        VehicleLocation::create(['vehicle_id' => $one->vehicle_id, 'latitude' => 14.2301, 'longitude' => 100.5801, 'recorded_at' => now()]);
        VehicleLocation::create(['vehicle_id' => $two->vehicle_id, 'latitude' => 13.9300, 'longitude' => 100.5800, 'recorded_at' => now()]);

        $response = $this->actingAs($a)->getJson("/api/v1/schedules/{$one->id}/convoy/board")->assertOk();
        $response->assertJsonPath('data.stops.0.arrived_count', 1)
            ->assertJsonPath('data.stops.0.all_arrived', false)
            ->assertJsonPath('data.spread_warning', true);
        $this->assertEqualsWithDelta(33.4, $response->json('data.spread_km'), 1.0);
        $this->assertEqualsWithDelta(33.4, $response->json('data.vans.1.km_behind_lead'), 1.0);

        // สตาฟคัน 1 กดแทนคัน 2 ไม่ได้ (ไม่ใช่หัวหน้าทริป)
        $this->actingAs($a)->postJson("/api/v1/schedules/{$one->id}/convoy/stops/{$stop->id}/arrive", ['schedule_id' => $two->id])
            ->assertStatus(422);

        VehicleLocation::create(['vehicle_id' => $two->vehicle_id, 'latitude' => 14.2302, 'longitude' => 100.5799, 'recorded_at' => now()->addSecond()]);
        app(ConvoyBoardService::class)->watch();

        $this->assertDatabaseHas('convoy_messages', ['system_key' => 'stop_all:'.$stop->id]);
    }

    public function test_lead_broadcasts_to_every_van_once(): void
    {
        $one = $this->van();
        $two = $this->van();
        $lead = $this->staffOn($one, 'หัวหน้า', lead: true);
        $other = $this->staffOn($two);

        $payload = ['title' => 'เลื่อนเวลาออก', 'body' => 'ออกจากที่พัก 07:30 ทุกคัน', 'category' => 'schedule_change'];

        $this->actingAs($other)->postJson("/api/v1/schedules/{$two->id}/convoy/broadcast", $payload)->assertForbidden();

        $this->actingAs($lead)->postJson("/api/v1/schedules/{$one->id}/convoy/broadcast", $payload)
            ->assertOk()
            ->assertJsonPath('data.vans', 2);

        $this->assertSame(1, ScheduleAnnouncement::where('schedule_id', $one->id)->count());
        $this->assertSame(1, ScheduleAnnouncement::where('schedule_id', $two->id)->count());
        $this->assertDatabaseHas('convoy_messages', ['kind' => 'broadcast', 'user_id' => $lead->id]);
    }

    public function test_lead_ticks_the_same_itinerary_item_in_every_van(): void
    {
        $one = $this->van();
        $two = $this->van();
        $lead = $this->staffOn($one, 'หัวหน้า', lead: true);
        $other = $this->staffOn($two);

        $item = ScheduleItineraryItem::create(['schedule_id' => $one->id, 'item_date' => $this->date, 'title' => 'ถึงลานกางเต็นท์']);
        $twin = ScheduleItineraryItem::create(['schedule_id' => $two->id, 'item_date' => $this->date, 'title' => ' ถึงลานกางเต็นท์ ']);
        ScheduleItineraryItem::create(['schedule_id' => $two->id, 'item_date' => $this->date, 'title' => 'อาหารเย็น']);

        $this->actingAs($other)->postJson("/api/v1/schedules/{$two->id}/convoy/itinerary/{$twin->id}/reach")->assertForbidden();

        $this->actingAs($lead)->postJson("/api/v1/schedules/{$one->id}/convoy/itinerary/{$item->id}/reach")
            ->assertOk()
            ->assertJsonPath('data.itinerary.0.reached_vans', 2);

        $this->assertNotNull($item->fresh()->reached_at);
        $this->assertNotNull($twin->fresh()->reached_at);
        $this->assertSame(1, ScheduleItineraryItem::whereNotNull('reached_at')->where('schedule_id', $two->id)->count());
    }

    public function test_small_last_van_is_not_underfilled_when_the_convoy_is_full(): void
    {
        $one = $this->van(['min_seats' => 6, 'booked_seats' => 10]);
        $two = $this->van(['min_seats' => 6, 'booked_seats' => 2]);

        $this->assertTrue($two->fresh()->convoy_covered);
        $this->assertFalse($two->fresh()->holdsTravelMessages());
        $this->assertSame([], TripSchedule::whereKey($two->id)->belowUnderfilledMinimum()->pluck('id')->all());
        $this->assertSame([$two->id], TripSchedule::whereKey($two->id)->travelMessagesAllowed()->pluck('id')->all());

        // ทั้งขบวนเหลือน้อยกว่าขั้นต่ำ — กลับมาเป็นรอบคนไม่ครบ
        $one->update(['booked_seats' => 3]);
        $this->assertFalse($two->fresh()->convoy_covered);
        $this->assertTrue($two->fresh()->holdsTravelMessages());

        // คันใหญ่ถูกยกเลิก — คันเล็กไม่ได้อยู่ในขบวนแล้ว
        $one->update(['booked_seats' => 10]);
        $this->assertTrue($two->fresh()->convoy_covered);
        $one->update(['status' => 'cancelled']);
        $this->assertFalse($two->fresh()->convoy_covered);
    }

    public function test_sos_reaches_other_vans_crew_but_not_their_customers(): void
    {
        Bus::fake([DeliverSosAlert::class]);

        $one = $this->van();
        $two = $this->van();
        $this->staffOn($one);
        $otherStaff = $this->staffOn($two, 'พี่บี');
        $otherCustomer = $this->customerOn($two);
        $traveller = $this->customerOn($one);

        $alert = SosAlert::create([
            'user_id' => $traveller->id,
            'schedule_id' => $one->id,
            'latitude' => 16.86,
            'longitude' => 101.79,
            'status' => 'active',
        ]);

        (new BroadcastSosAlert($alert->id))->handle(
            app(\App\Services\SosParticipantService::class),
            app(\App\Services\SosContactService::class),
            app(\App\Services\SosSmsService::class),
        );

        Bus::assertDispatched(DeliverSosAlert::class, fn ($job) => (fn () => $this->recipientUserId)->call($job) === $otherStaff->id);
        Bus::assertNotDispatched(DeliverSosAlert::class, fn ($job) => (fn () => $this->recipientUserId)->call($job) === $otherCustomer->id);
        $this->assertDatabaseHas('convoy_messages', ['system_key' => 'sos:'.$alert->id]);

        $this->actingAs($otherStaff, 'sanctum')->postJson("/api/v1/sos/{$alert->id}/acknowledge")->assertOk();
        $this->actingAs($otherCustomer, 'sanctum')->postJson("/api/v1/sos/{$alert->id}/acknowledge")->assertNotFound();

        $this->actingAs($otherStaff, 'sanctum')->getJson('/api/v1/sos/active')
            ->assertOk()
            ->assertJsonPath('data.0.id', $alert->id);
    }

    public function test_incident_reaches_other_vans_staff(): void
    {
        $one = $this->van();
        $two = $this->van();
        $reporter = $this->staffOn($one);
        $otherStaff = $this->staffOn($two, 'พี่บี');
        $otherCustomer = $this->customerOn($two);

        $incident = Incident::create([
            'schedule_id' => $one->id,
            'reported_by' => $reporter->id,
            'severity' => 'severe',
            'description' => 'ลูกทริปข้อเท้าพลิก',
            'status' => 'open',
        ]);

        (new BroadcastIncidentReport($incident->id))->handle();

        $this->assertTrue(SmartNotification::where('user_id', $otherStaff->id)->where('type', 'incident_report')->exists());
        $this->assertFalse(SmartNotification::where('user_id', $otherCustomer->id)->exists());
        $this->assertDatabaseHas('convoy_messages', ['system_key' => 'incident:'.$incident->id]);
    }
}
