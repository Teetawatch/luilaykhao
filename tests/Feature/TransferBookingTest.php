<?php

namespace Tests\Feature;

use App\Jobs\ExpireTransferBookingsJob;
use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\BookingPassenger;
use App\Models\Driver;
use App\Models\SmartNotification;
use App\Models\TransferBooking;
use App\Models\TransferService;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ExtraPaymentService;
use App\Services\PartnerService;
use App\Services\TransferBookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * รถรับส่งโรงแรม ↔ สถานที่ท่องเที่ยว และ โรงแรม ↔ สนามบิน — ขายคู่ใบจองทริป จ่ายผ่านยอดเพิ่มเติม
 */
class TransferBookingTest extends TestCase
{
    use RefreshDatabase;

    private Trip $trip;

    private TripSchedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-21 10:00', 'Asia/Bangkok'));

        $this->trip = Trip::create([
            'title' => 'ดอยอินทนนท์', 'slug' => 'transfer-trip-'.uniqid(), 'type' => 'trekking',
            'location' => 'เชียงใหม่', 'difficulty' => 'easy', 'duration_days' => 2,
            'max_participants' => 10, 'price_per_person' => 3000, 'status' => 'active',
        ]);

        $this->schedule = TripSchedule::create([
            'trip_id' => $this->trip->id,
            'departure_date' => '2026-10-31',
            'return_date' => '2026-11-01',
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function airport(array $overrides = []): TransferService
    {
        $service = TransferService::create($overrides + [
            'kind' => 'airport',
            'title' => 'รถรับส่งสนามบินเชียงใหม่',
            'area' => 'เชียงใหม่',
            'destination_name' => 'สนามบินเชียงใหม่ (CNX)',
            'airport_code' => 'CNX',
            'meeting_instructions' => 'รอที่ประตู 1 ชั้น 1 คนขับถือป้ายชื่อ',
            'directions' => ['to', 'from'],
            // สี่เหลี่ยมรอบตัวเมืองเชียงใหม่
            'pickup_zone' => [[18.70, 98.90], [18.70, 99.10], [18.85, 99.10], [18.85, 98.90]],
            'vehicle_tiers' => [
                ['key' => 'van', 'label' => 'รถตู้', 'max_passengers' => 9, 'max_luggage' => 8, 'price' => 900],
                ['key' => 'sedan', 'label' => 'รถเก๋ง', 'max_passengers' => 3, 'max_luggage' => 2, 'price' => 450],
            ],
            'free_wait_minutes' => 60,
            'min_hours_ahead' => 24,
            'duration_minutes' => 30,
            'is_active' => true,
        ]);
        $service->trips()->attach($this->trip->id);

        return $service;
    }

    private function place(array $overrides = []): TransferService
    {
        $service = TransferService::create($overrides + [
            'kind' => 'place',
            'title' => 'โรงแรม → จุดนัดทริป',
            'destination_name' => 'ประตูท่าแพ',
            'vehicle_tiers' => [['key' => 'van', 'label' => 'รถตู้', 'max_passengers' => 9, 'price' => 600]],
            'min_hours_ahead' => 24,
            'is_active' => true,
        ]);
        $service->trips()->attach($this->trip->id);

        return $service;
    }

    /** @param  array<string, mixed>  $overrides */
    private function booking(array $overrides = []): Booking
    {
        $booking = Booking::create($overrides + [
            'booking_ref' => Booking::generateRef(),
            'user_id' => User::factory()->create(['phone' => '0811111111'])->id,
            'schedule_id' => $this->schedule->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'confirmed',
            'total_amount' => 3000,
            'paid_amount' => 3000,
            'payment_type' => 'full',
        ]);

        BookingPassenger::create(['booking_id' => $booking->id, 'name' => 'ผู้เดินทาง', 'phone' => '0800000001']);

        return $booking->fresh();
    }

    /** @param  array<string, mixed>  $data */
    private function order(Booking $booking, TransferService $service, array $data = [])
    {
        return $this->actingAs($booking->user, 'sanctum')->postJson(
            "/api/v1/bookings/{$booking->booking_ref}/transfers",
            $data + [
                'transfer_service_id' => $service->id,
                'direction' => 'from',
                'service_date' => '2026-10-30',
                'flight_number' => 'fd 3435',
                'flight_time' => '14:20',
                'place_name' => 'โรงแรมในเมือง',
                'place_lat' => 18.79,
                'place_lng' => 98.99,
                'passengers' => 2,
                'luggage' => 2,
                'vehicle_key' => 'van',
                'contact_name' => 'สมชาย',
                'contact_phone' => '0811111111',
            ],
        );
    }

    private function admin(): User
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function licensedVehicle(array $overrides = []): Vehicle
    {
        $driver = Driver::create([
            'name' => 'ลุงแดง', 'phone' => '0899999999', 'is_active' => true,
            'license_number' => 'ท.2-12345', 'license_expires_at' => '2027-12-31',
        ]);

        return Vehicle::create($overrides + [
            'name' => 'รถตู้ 1', 'type' => 'van', 'capacity' => 9, 'license_plate' => '30-1234',
            'color' => 'ขาว', 'model' => 'Commuter', 'driver_id' => $driver->id,
            'transport_license_no' => 'ขนส่งไม่ประจำทาง 50/2566',
            'transport_license_expires_at' => '2027-06-30',
            'insurance_expires_at' => '2027-03-31',
        ]);
    }

    public function test_overview_lists_only_active_services_linked_to_the_trip(): void
    {
        $airport = $this->airport();
        $this->place(['is_active' => false]);
        TransferService::create([
            'kind' => 'place', 'title' => 'ทริปอื่น', 'destination_name' => 'ที่อื่น',
            'vehicle_tiers' => [['label' => 'รถตู้', 'max_passengers' => 9, 'price' => 500]],
        ]);
        $booking = $this->booking();

        $this->actingAs($booking->user, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}/transfers")
            ->assertOk()
            ->assertJsonPath('data.open', true)
            ->assertJsonCount(1, 'data.services')
            ->assertJsonPath('data.services.0.id', $airport->id)
            ->assertJsonPath('data.services.0.vehicle_tiers.0.key', 'sedan') // เล็กไปใหญ่
            ->assertJsonPath('data.services.0.from_price', 450)
            ->assertJsonPath('data.window.from', '2026-10-29')
            ->assertJsonPath('data.window.to', '2026-11-03')
            ->assertJsonPath('data.defaults.contact_phone', '0811111111');

        // หน้ารายละเอียดการจองบอกว่ามีบริการ
        $this->actingAs($booking->user, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}")
            ->assertOk()
            ->assertJsonPath('data.transfer_ordering.open', true)
            ->assertJsonPath('data.transfer_ordering.has_airport', true)
            ->assertJsonPath('data.transfer_ordering.from_price', 450);
    }

    public function test_my_transfer_trips_lists_bookings_that_can_order_or_still_have_rides(): void
    {
        $this->airport();
        $owned = $this->booking();
        $friend = User::factory()->create();
        BookingMember::create([
            'booking_id' => $owned->id, 'user_id' => $friend->id,
            'role' => BookingMember::ROLE_COMPANION, 'status' => BookingMember::STATUS_ACTIVE,
        ]);
        $this->order($owned, TransferService::first())->assertCreated();

        // ยังไม่จ่ายค่าทริป = ขึ้น แต่สั่งไม่ได้ พร้อมเหตุผล
        $pending = $this->booking(['user_id' => $owned->user_id, 'status' => 'pending', 'paid_amount' => 0]);

        // รอบที่จบไปนานแล้ว / ทริปที่ไม่มีรถรับส่ง / ใบที่ยกเลิกไม่มีเที่ยวค้าง = ไม่ขึ้น
        $past = TripSchedule::create([
            'trip_id' => $this->trip->id, 'departure_date' => '2026-10-01', 'return_date' => '2026-10-02',
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
        ]);
        $this->booking(['user_id' => $owned->user_id, 'schedule_id' => $past->id]);
        $this->booking(['user_id' => $owned->user_id, 'status' => 'cancelled']);
        $otherTrip = Trip::create([
            'title' => 'ทริปไม่มีรถรับส่ง', 'slug' => 'no-transfer-'.uniqid(), 'type' => 'trekking',
            'location' => 'เชียงใหม่', 'difficulty' => 'easy', 'duration_days' => 1,
            'max_participants' => 10, 'price_per_person' => 1000, 'status' => 'active',
        ]);
        $otherRound = TripSchedule::create([
            'trip_id' => $otherTrip->id, 'departure_date' => '2026-10-31', 'return_date' => '2026-10-31',
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
        ]);
        $this->booking(['user_id' => $owned->user_id, 'schedule_id' => $otherRound->id]);

        $rows = $this->actingAs($owned->user, 'sanctum')->getJson('/api/v1/me/transfer-trips')
            ->assertOk()->json('data');

        $this->assertEqualsCanonicalizing([$owned->booking_ref, $pending->booking_ref], array_column($rows, 'booking_ref'));
        $mine = collect($rows)->firstWhere('booking_ref', $owned->booking_ref);
        $this->assertTrue($mine['open']);
        $this->assertTrue($mine['has_airport']);
        $this->assertEquals(450, $mine['from_price']);
        $this->assertSame('2026-10-31', $mine['departure_date']);
        $this->assertCount(1, $mine['orders']);
        $this->assertArrayNotHasKey('driver_cost', $mine['orders'][0]);
        $waiting = collect($rows)->firstWhere('booking_ref', $pending->booking_ref);
        $this->assertFalse($waiting['open']);
        $this->assertNotEmpty($waiting['closed_reason']);

        // เพื่อนในใบเห็นใบนั้นด้วย คนนอกไม่เห็นอะไร
        $this->actingAs($friend, 'sanctum')->getJson('/api/v1/me/transfer-trips')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.booking_ref', $owned->booking_ref);
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/v1/me/transfer-trips')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_booking_list_does_not_carry_the_transfer_summary(): void
    {
        $this->airport();
        $booking = $this->booking();

        $response = $this->actingAs($booking->user, 'sanctum')->getJson('/api/v1/bookings')->assertOk();
        $this->assertArrayNotHasKey('transfer_ordering', $response->json('data.0') ?? []);
    }

    public function test_airport_arrival_is_picked_up_at_landing_time_and_charged_as_extra_due(): void
    {
        $service = $this->airport();
        $booking = $this->booking();

        $this->order($booking, $service)
            ->assertCreated()
            ->assertJsonPath('data.order.status', 'awaiting_payment')
            ->assertJsonPath('data.order.pickup_time', '14:20')
            ->assertJsonPath('data.order.flight_number', 'FD3435')
            ->assertJsonPath('data.order.price', 900)
            ->assertJsonPath('data.order.meeting_instructions', 'รอที่ประตู 1 ชั้น 1 คนขับถือป้ายชื่อ')
            ->assertJsonPath('data.booking.extra_due.amount', 900);

        $booking->refresh();
        $this->assertEquals(3900.0, (float) $booking->total_amount);
        $this->assertEquals(900.0, (float) $booking->transfers_total);

        // รอจ่ายได้ทีละเที่ยว
        $this->order($booking, $service, ['service_date' => '2026-11-02', 'direction' => 'to', 'pickup_time' => '08:00'])
            ->assertStatus(422);
    }

    public function test_airport_flight_details_are_checked(): void
    {
        $service = $this->airport();
        $booking = $this->booking();

        $this->order($booking, $service, ['flight_number' => 'เที่ยวบิน'])->assertStatus(422);
        $this->order($booking, $service, ['flight_time' => null])->assertStatus(422);

        // ขาไปสนามบิน: เครื่องออก 12:00 เดินทาง 30 นาที + เผื่อ 2 ชม. = ต้องรับไม่เกิน 09:30
        $this->order($booking, $service, ['direction' => 'to', 'service_date' => '2026-11-02', 'flight_time' => '12:00', 'pickup_time' => '10:00'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'รถต้องไปรับไม่เกิน 09:30 น. เพื่อให้ถึงสนามบินก่อนเครื่องออก 2 ชั่วโมง');

        $this->order($booking, $service, ['direction' => 'to', 'service_date' => '2026-11-02', 'flight_time' => '12:00', 'pickup_time' => '09:30'])
            ->assertCreated()
            ->assertJsonPath('data.order.pickup_time', '09:30')
            ->assertJsonPath('data.order.flight_time', '12:00');
    }

    public function test_place_zone_window_notice_and_vehicle_size_are_enforced(): void
    {
        $service = $this->airport();
        $booking = $this->booking();

        // นอกเขต
        $this->order($booking, $service, ['place_lat' => 13.75, 'place_lng' => 100.5])->assertStatus(422);
        // นอกช่วงวันของทริป
        $this->order($booking, $service, ['service_date' => '2026-11-05'])->assertStatus(422);
        // รถเก๋งนั่งได้ 3 คน
        $this->order($booking, $service, ['vehicle_key' => 'sedan', 'passengers' => 4])
            ->assertStatus(422)
            ->assertJsonPath('message', 'รถเก๋ง นั่งได้ไม่เกิน 3 คน เลือกรถคันใหญ่ขึ้น');
        // กระเป๋าเกิน
        $this->order($booking, $service, ['vehicle_key' => 'sedan', 'luggage' => 3])->assertStatus(422);

        // ต้องจองล่วงหน้า 24 ชม.
        Carbon::setTestNow(Carbon::parse('2026-10-30 06:00', 'Asia/Bangkok'));
        $this->order($booking, $service)
            ->assertStatus(422)
            ->assertJsonPath('message', 'ต้องจองล่วงหน้าอย่างน้อย 24 ชั่วโมงก่อนเวลารับ');
    }

    public function test_place_transfer_needs_a_pickup_time_and_respects_directions(): void
    {
        $service = $this->place(['directions' => ['to']]);
        $booking = $this->booking();

        $payload = ['direction' => 'to', 'service_date' => '2026-10-31', 'flight_number' => null, 'flight_time' => null];

        $this->order($booking, $service, $payload)->assertStatus(422);
        $this->order($booking, $service, ['direction' => 'from', 'pickup_time' => '05:00'] + $payload)->assertStatus(422);

        $this->order($booking, $service, ['pickup_time' => '05:00'] + $payload)
            ->assertCreated()
            ->assertJsonPath('data.order.kind', 'place')
            ->assertJsonPath('data.order.flight_number', null)
            ->assertJsonPath('data.order.price', 600);
    }

    public function test_unconfirmed_bookings_and_unlinked_trips_cannot_order(): void
    {
        $service = $this->airport();
        $pending = $this->booking(['status' => 'pending', 'paid_amount' => 0]);
        $this->order($pending, $service)->assertStatus(422);

        $service->trips()->detach();
        $booking = $this->booking();
        $this->actingAs($booking->user, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}/transfers")
            ->assertOk()
            ->assertJsonPath('data.open', false)
            ->assertJsonPath('data.closed_reason', 'ทริปนี้ยังไม่มีบริการรถรับส่ง');

        // คนอื่นเปิดดูไม่ได้
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}/transfers")
            ->assertNotFound();
    }

    public function test_cancelling_an_unpaid_transfer_removes_the_charge(): void
    {
        $service = $this->airport();
        $booking = $this->booking();
        $id = $this->order($booking, $service)->assertCreated()->json('data.order.id');

        $this->actingAs($booking->user, 'sanctum')
            ->deleteJson("/api/v1/bookings/{$booking->booking_ref}/transfers/{$id}")
            ->assertOk()
            ->assertJsonPath('data.order.status', 'cancelled')
            ->assertJsonPath('data.booking.extra_due.amount', 0);

        $booking->refresh();
        $this->assertEquals(3000.0, (float) $booking->total_amount);
        $this->assertEquals(0.0, (float) $booking->transfers_total);
    }

    public function test_paying_the_extra_due_confirms_the_transfer_and_it_cannot_be_self_cancelled(): void
    {
        $this->admin();
        $service = $this->airport();
        $booking = $this->booking();
        $id = $this->order($booking, $service)->assertCreated()->json('data.order.id');

        app(ExtraPaymentService::class)->recordPayment($booking->fresh(), 'promptpay');

        $order = TransferBooking::find($id);
        $this->assertSame('confirmed', $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertTrue(SmartNotification::where('user_id', $booking->user_id)->where('type', 'transfer_confirmed')->exists());
        $this->assertTrue(SmartNotification::where('type', 'transfer_booking_paid')->exists());

        $this->actingAs($booking->user, 'sanctum')
            ->deleteJson("/api/v1/bookings/{$booking->booking_ref}/transfers/{$id}")
            ->assertStatus(422);
    }

    public function test_overdue_unpaid_transfers_are_cancelled_by_the_job(): void
    {
        $service = $this->airport();
        $booking = $this->booking();
        $id = $this->order($booking, $service)->assertCreated()->json('data.order.id');

        // ยังไม่ถึง 24 ชม. — ยังอยู่
        Carbon::setTestNow(Carbon::parse('2026-10-22 09:00', 'Asia/Bangkok'));
        (new ExpireTransferBookingsJob)->handle(app(TransferBookingService::class));
        $this->assertSame('awaiting_payment', TransferBooking::find($id)->status);

        Carbon::setTestNow(Carbon::parse('2026-10-22 10:30', 'Asia/Bangkok'));
        (new ExpireTransferBookingsJob)->handle(app(TransferBookingService::class));

        $this->assertSame('cancelled', TransferBooking::find($id)->status);
        $this->assertEquals(3000.0, (float) $booking->fresh()->total_amount);
        $this->assertTrue(SmartNotification::where('user_id', $booking->user_id)->where('type', 'transfer_cancelled')->exists());
    }

    public function test_cancelling_the_trip_booking_closes_its_transfers(): void
    {
        $service = $this->airport();
        $booking = $this->booking();
        $id = $this->order($booking, $service)->assertCreated()->json('data.order.id');
        app(ExtraPaymentService::class)->recordPayment($booking->fresh(), 'promptpay');

        $booking->fresh()->update(['status' => 'cancelled']);

        $order = TransferBooking::find($id);
        $this->assertSame('cancelled', $order->status);
        $this->assertSame('ใบจองทริปถูกยกเลิก', $order->cancel_reason);
        // ยอดยังอยู่ในใบจอง (คืนตามนโยบายยกเลิกของใบจอง)
        $this->assertEquals(900.0, (float) $booking->fresh()->transfers_total);
    }

    public function test_admin_assigns_only_licensed_vehicles_or_a_named_partner(): void
    {
        $admin = $this->admin();
        $service = $this->airport();
        $booking = $this->booking();
        $id = $this->order($booking, $service)->assertCreated()->json('data.order.id');

        // ยังไม่จ่าย — จัดรถไม่ได้
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/transfers/{$id}/assign", ['vehicle_id' => $this->licensedVehicle()->id])
            ->assertStatus(422);

        app(ExtraPaymentService::class)->recordPayment($booking->fresh(), 'promptpay');

        // รถที่ไม่มีใบอนุญาต
        $bare = Vehicle::create(['name' => 'รถไม่มีป้ายเหลือง', 'type' => 'van', 'capacity' => 9, 'license_plate' => 'กข 1']);
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/transfers/{$id}/assign", ['vehicle_id' => $bare->id])
            ->assertStatus(422);

        // ประกันหมดก่อนวันงาน
        $expired = $this->licensedVehicle(['license_plate' => '30-9999', 'insurance_expires_at' => '2026-10-01']);
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/transfers/{$id}/assign", ['vehicle_id' => $expired->id])
            ->assertStatus(422);

        // พาร์ทเนอร์ต้องกรอกเลขใบอนุญาต
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/transfers/{$id}/assign", [
                'provider_name' => 'เชียงใหม่ทรานสปอร์ต', 'vehicle_plate' => '30-5555',
                'driver_name' => 'พี่หนึ่ง', 'driver_phone' => '0812223333',
            ])
            ->assertStatus(422);

        $vehicle = $this->licensedVehicle(['license_plate' => '30-1234']);
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/transfers/{$id}/assign", ['vehicle_id' => $vehicle->id])
            ->assertOk()
            ->assertJsonPath('data.vehicle_plate', '30-1234')
            ->assertJsonPath('data.driver_name', 'ลุงแดง')
            ->assertJsonPath('data.assigned', true);

        $this->assertTrue(SmartNotification::where('user_id', $booking->user_id)->where('type', 'transfer_assigned')->exists());

        // ลูกค้าเห็นทะเบียนรถและเบอร์คนขับ แต่ไม่เห็นต้นทุน
        $order = $this->actingAs($booking->user, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}/transfers")
            ->assertOk()
            ->json('data.orders.0');
        $this->assertSame('30-1234', $order['vehicle_plate']);
        $this->assertSame('0899999999', $order['driver_phone']);
        $this->assertArrayNotHasKey('cost', $order);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/transfers/{$id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_admin_can_cancel_a_paid_transfer_and_remove_the_charge(): void
    {
        $admin = $this->admin();
        $service = $this->airport();
        $booking = $this->booking();
        $id = $this->order($booking, $service)->assertCreated()->json('data.order.id');
        app(ExtraPaymentService::class)->recordPayment($booking->fresh(), 'promptpay');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/transfers/{$id}/cancel", ['reason' => 'เที่ยวบินยกเลิก', 'remove_charge' => true])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $booking->refresh();
        $this->assertEquals(0.0, (float) $booking->transfers_total);
        $this->assertEquals(3000.0, (float) $booking->total_amount);
        $this->assertTrue(SmartNotification::where('user_id', $booking->user_id)->where('type', 'transfer_cancelled')->exists());
    }

    public function test_admin_manages_services_and_cannot_delete_one_with_bookings(): void
    {
        $admin = $this->admin();

        $id = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/transfer-services', [
                'kind' => 'airport',
                'title' => 'สนามบินภูเก็ต',
                'destination_name' => 'สนามบินภูเก็ต',
                'airport_code' => 'hkt',
                'vehicle_tiers' => [
                    ['label' => 'รถตู้', 'max_passengers' => 9, 'price' => 1200],
                    ['label' => 'รถเก๋ง', 'max_passengers' => 3, 'price' => 700],
                ],
                'trip_ids' => [$this->trip->id],
            ])
            ->assertCreated()
            ->assertJsonPath('data.airport_code', 'HKT')
            ->assertJsonPath('data.free_wait_minutes', 60)
            ->assertJsonPath('data.vehicle_tiers.0.label', 'รถเก๋ง')
            ->assertJsonPath('data.trip_ids.0', $this->trip->id)
            ->json('data.id');

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/transfer-services')
            ->assertOk()->assertJsonCount(1, 'data');

        $booking = $this->booking();
        // แถวที่ไม่ได้ตั้ง key ได้ v1, v2 ตามลำดับที่กรอก
        $this->order($booking, TransferService::find($id), ['place_lat' => 7.9, 'place_lng' => 98.3, 'vehicle_key' => 'v1'])
            ->assertCreated()
            ->assertJsonPath('data.order.vehicle_label', 'รถตู้');

        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/transfer-services/{$id}")
            ->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertNotNull(TransferService::find($id));

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/transfers/summary')
            ->assertOk()->assertJsonPath('data.awaiting_payment', 1);
    }

    public function test_receipt_and_partner_commission_keep_transfers_out_of_the_trip_price(): void
    {
        $booking = $this->booking(['transfers_total' => 900, 'total_amount' => 3900, 'paid_amount' => 3900]);

        $this->assertEquals(3000.0, app(PartnerService::class)->baseAmount($booking));
    }
}
