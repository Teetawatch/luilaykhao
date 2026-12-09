<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\BookingRentalHandout;
use App\Models\BookingSeat;
use App\Models\ExpenseTemplate;
use App\Models\SchedulePickupPoint;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\TripShoppingItem;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffMySchedulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_total_confirmed_counts_passengers_not_bookings(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $schedule = $this->makeSchedule();
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        // Mix of single- and multi-passenger bookings: 7 bookings → 9 passengers
        // (mirrors the user-reported scenario of "9 คนแต่ขึ้น 7").
        $this->makeBooking($schedule, passengerCount: 2);
        $this->makeBooking($schedule, passengerCount: 2);
        $this->makeBooking($schedule, passengerCount: 1);
        $this->makeBooking($schedule, passengerCount: 1);
        $this->makeBooking($schedule, passengerCount: 1);
        $this->makeBooking($schedule, passengerCount: 1);
        $this->makeBooking($schedule, passengerCount: 1);

        $response = $this->actingAs($staff, 'sanctum')->getJson('/api/v1/staff/schedules/my');

        $response->assertOk();
        $payload = $response->json('data.schedules.0');
        $this->assertSame(9, $payload['total_confirmed']);
        $this->assertSame(0, $payload['checked_in_count']);
    }

    public function test_checked_in_count_reflects_passenger_seats(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $schedule = $this->makeSchedule();
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        // 2 bookings: a 3-seat group that's checked in, plus a single not yet
        // checked in. Expected: 3 of 4 checked in (per-seat headcount).
        $this->makeBooking($schedule, passengerCount: 3, checkedIn: true);
        $this->makeBooking($schedule, passengerCount: 1);

        $payload = $this->actingAs($staff, 'sanctum')
            ->getJson('/api/v1/staff/schedules/my')
            ->json('data.schedules.0');

        $this->assertSame(4, $payload['total_confirmed']);
        $this->assertSame(3, $payload['checked_in_count']);
    }

    public function test_not_going_count_lets_the_check_in_bar_reach_full(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $schedule = $this->makeSchedule();
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        // กลุ่ม 3 คน: ขึ้นรถแล้ว 1, แจ้งไปไม่ได้ 1, ยังรออยู่ 1
        $group = $this->makeBooking($schedule, passengerCount: 3);
        [$aboard, $notGoing] = $group->passengers()->orderBy('id')->take(2)->get()->all();
        $aboard->forceFill(['checked_in_at' => now()])->save();
        $notGoing->forceFill(['not_going_at' => now()])->save();

        // แจ้งว่าไม่ไปแต่สุดท้ายมาขึ้นรถ — นับเป็นคนขึ้นรถ ไม่ใช่คนไม่ไป
        $changedMind = $this->makeBooking($schedule)->passengers()->first();
        $changedMind->forceFill(['not_going_at' => now(), 'checked_in_at' => now()])->save();

        $payload = $this->actingAs($staff, 'sanctum')
            ->getJson('/api/v1/staff/schedules/my')
            ->json('data.schedules.0');

        $this->assertSame(4, $payload['total_confirmed']);
        $this->assertSame(2, $payload['checked_in_count']);
        $this->assertSame(1, $payload['not_going_count']);
    }

    public function test_pickup_breakdown_groups_passengers_by_per_passenger_pickup(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $schedule = $this->makeSchedule();
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        $pointA = SchedulePickupPoint::create([
            'schedule_id' => $schedule->id,
            'region' => 'north',
            'region_label' => 'Region A',
            'pickup_location' => 'Point A',
            'price' => 0,
            'sort_order' => 1,
        ]);
        $pointB = SchedulePickupPoint::create([
            'schedule_id' => $schedule->id,
            'region' => 'south',
            'region_label' => 'Region B',
            'pickup_location' => 'Point B',
            'price' => 0,
            'sort_order' => 2,
        ]);

        // One group booking with two passengers split between pickup points —
        // overrides the booking-level pickup. The breakdown must count each
        // passenger under their own pickup, not roll them up to the booking's.
        $booking = $this->makeBooking($schedule, passengerCount: 0, pickupPointId: $pointA->id);
        BookingPassenger::create([
            'booking_id' => $booking->id,
            'name' => 'Passenger A1',
            'pickup_point_id' => $pointA->id,
        ]);
        BookingPassenger::create([
            'booking_id' => $booking->id,
            'name' => 'Passenger A2',
            'pickup_point_id' => $pointA->id,
        ]);
        BookingPassenger::create([
            'booking_id' => $booking->id,
            'name' => 'Passenger B1',
            'pickup_point_id' => $pointB->id,
        ]);

        $payload = $this->actingAs($staff, 'sanctum')
            ->getJson('/api/v1/staff/schedules/my')
            ->json('data.schedules.0');

        $this->assertSame(3, $payload['total_confirmed']);

        $breakdown = collect($payload['pickup_breakdown'])->keyBy('id');
        $this->assertSame(2, $breakdown[$pointA->id]['passenger_count']);
        $this->assertSame(1, $breakdown[$pointB->id]['passenger_count']);

        // แต่ละจุดพกรายชื่อผู้โดยสารมาด้วย (ให้แอปกดขยายเห็นว่าใครขึ้นจุดไหน)
        $namesA = collect($breakdown[$pointA->id]['passengers'])->pluck('name')->sort()->values();
        $this->assertSame(['Passenger A1', 'Passenger A2'], $namesA->all());
        $this->assertSame('Passenger B1', $breakdown[$pointB->id]['passengers'][0]['name']);
    }

    public function test_pickup_roster_prefers_nickname_and_bundles_unassigned(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $schedule = $this->makeSchedule();
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        $point = SchedulePickupPoint::create([
            'schedule_id' => $schedule->id,
            'region' => 'north',
            'region_label' => 'โซนเหนือ',
            'pickup_location' => 'ปั๊ม ปตท. A',
            'price' => 0,
            'sort_order' => 1,
        ]);

        $booking = $this->makeBooking($schedule, passengerCount: 0, pickupPointId: $point->id);
        BookingPassenger::create([
            'booking_id' => $booking->id,
            'name' => 'สมชาย ใจดี',
            'nickname' => 'ชาย',
            'phone' => '0811111111',
        ]);
        // ผู้โดยสารที่ไม่ได้ระบุจุด → เข้ากลุ่ม no_pickup_passengers
        $this->makeBooking($schedule, passengerCount: 1);

        $payload = $this->actingAs($staff, 'sanctum')
            ->getJson('/api/v1/staff/schedules/my')
            ->json('data.schedules.0');

        $roster = collect($payload['pickup_breakdown'])->firstWhere('id', $point->id);
        $this->assertSame('ชาย', $roster['passengers'][0]['name']); // ใช้ชื่อเล่นก่อน
        $this->assertSame('0811111111', $roster['passengers'][0]['phone']);

        $this->assertSame(1, $payload['no_pickup_count']);
        $this->assertCount(1, $payload['no_pickup_passengers']);
    }

    public function test_manifest_groups_passengers_by_pickup_with_full_info_and_vehicle(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $schedule = $this->makeSchedule();
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        $vehicle = Vehicle::create([
            'name' => 'รถตู้ A',
            'type' => 'van',
            'capacity' => 10,
            'license_plate' => 'กข 1234',
            'color' => 'ขาว',
            'driver_name' => 'พี่ต้น',
            'driver_phone' => '0801112222',
        ]);
        $schedule->vehicle_id = $vehicle->id;
        $schedule->save();

        $point = SchedulePickupPoint::create([
            'schedule_id' => $schedule->id,
            'region' => 'north',
            'region_label' => 'โซนเหนือ',
            'pickup_location' => 'ปั๊ม ปตท. A',
            'price' => 0,
            'sort_order' => 1,
        ]);

        // A checked-in booking at the pickup point with a fully-detailed passenger.
        $booking = $this->makeBooking($schedule, passengerCount: 0, checkedIn: true, pickupPointId: $point->id);
        BookingPassenger::create([
            'booking_id' => $booking->id,
            'title' => 'นาย',
            'name' => 'สมชาย ใจดี',
            'nickname' => 'ชาย',
            'phone' => '0811111111',
        ]);
        // A second booking with no pickup point → "ไม่ระบุจุดรับ" group, not checked in.
        $this->makeBooking($schedule, passengerCount: 1);

        $data = $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/driver/schedules/{$schedule->id}/manifest")
            ->assertOk()
            ->json('data');

        // Vehicle details incl. license plate.
        $this->assertSame('กข 1234', $data['schedule']['vehicle']['license_plate']);
        $this->assertSame('van', $data['schedule']['vehicle']['type']);

        // Passenger-based check-in summary: 1 of 2 in.
        $this->assertSame(2, $data['summary']['passengers']);
        $this->assertSame(1, $data['summary']['checked_in_passengers']);

        // Pickup groups: the named point + the no-pickup bucket.
        $groups = collect($data['pickup_groups']);
        $this->assertCount(2, $groups);

        $named = $groups->firstWhere('label', 'ปั๊ม ปตท. A');
        $this->assertSame(1, $named['passenger_count']);
        $this->assertSame(1, $named['checked_in_count']);

        $p = $named['passengers'][0];
        $this->assertSame('นาย สมชาย ใจดี', $p['full_name']);
        $this->assertSame('ชาย', $p['nickname']);
        $this->assertSame('0811111111', $p['phone']);
        $this->assertTrue($p['checked_in']);

        $this->assertNotNull($groups->firstWhere('label', 'ไม่ระบุจุดรับ'));
    }

    public function test_manifest_surfaces_customer_pinned_pickup_with_maps_link(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $schedule = $this->makeSchedule();
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        // A booking where the customer dropped their own pickup pin (no scheduled
        // pickup point) — staff should see it as a distinct, mapped group.
        $booking = $this->makeBooking($schedule, passengerCount: 1, checkedIn: true);
        $booking->update([
            'custom_pickup_label' => 'หน้าหมู่บ้านสุขใจ',
            'custom_pickup_lat' => 13.7563,
            'custom_pickup_lng' => 100.5018,
            'custom_pickup_note' => 'ตรงป้อมยาม',
            'custom_pickup_status' => 'approved',
        ]);

        $data = $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/driver/schedules/{$schedule->id}/manifest")
            ->assertOk()
            ->json('data');

        $custom = collect($data['pickup_groups'])
            ->firstWhere('is_custom', true);

        $this->assertNotNull($custom, 'custom pickup group missing from manifest');
        $this->assertSame('หน้าหมู่บ้านสุขใจ', $custom['label']);
        $this->assertSame('ตรงป้อมยาม', $custom['notes']);
        $this->assertSame(1, $custom['passenger_count']);
        $this->assertStringContainsString('13.7563,100.5018', $custom['map_url']);
        $this->assertStringContainsString('google.com/maps', $custom['map_url']);
    }

    public function test_manifest_seat_map_labels_seats_with_occupants(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $schedule = $this->makeSchedule(); // total_seats 20 → ผังรถตู้ตั้งต้น
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        $booking = $this->makeBooking($schedule, passengerCount: 0, checkedIn: true);
        BookingPassenger::create([
            'booking_id' => $booking->id,
            'name' => 'สมหญิง รักเที่ยว',
            'nickname' => 'หญิง',
            'phone' => '0822222222',
        ]);
        BookingSeat::create([
            'booking_id' => $booking->id,
            'schedule_id' => $schedule->id,
            'seat_id' => 'A1',
            'passenger_name' => 'สมหญิง รักเที่ยว',
        ]);

        $data = $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/driver/schedules/{$schedule->id}/manifest")
            ->assertOk()
            ->json('data');

        $seatMap = $data['seat_map'];
        $this->assertNotNull($seatMap);
        $this->assertSame(1, $seatMap['occupied']);

        // The booked seat carries its occupant — name, matched nickname, ref, check-in.
        $seatA1 = collect($seatMap['seats'])->firstWhere('id', 'A1');
        $this->assertSame('สมหญิง รักเที่ยว', $seatA1['occupant']['name']);
        $this->assertSame('หญิง', $seatA1['occupant']['nickname']);
        $this->assertTrue($seatA1['occupant']['checked_in']);
        $this->assertSame($booking->booking_ref, $seatA1['occupant']['booking_ref']);

        // An unbooked seat stays empty.
        $seatD2 = collect($seatMap['seats'])->firstWhere('id', 'D2');
        $this->assertNull($seatD2['occupant']);
    }

    public function test_manifest_seat_map_is_null_without_seat_assignments(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $schedule = $this->makeSchedule();
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);
        $this->makeBooking($schedule, passengerCount: 2); // passengers, but no seats

        $data = $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/driver/schedules/{$schedule->id}/manifest")
            ->assertOk()
            ->json('data');

        $this->assertNull($data['seat_map']);
    }

    public function test_manifest_bookings_carry_seat_label_and_owner_avatar(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $schedule = $this->makeSchedule();
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        $owner = User::factory()->create(['avatar' => 'https://cdn.example.com/me.jpg']);
        $booking = Booking::create([
            'booking_ref' => sprintf('TEST-%s-9999', now()->format('Ymd')),
            'user_id' => $owner->id,
            'schedule_id' => $schedule->id,
            'status' => 'confirmed',
            'qr_code' => Booking::generateQrCode(),
            'total_amount' => 1500,
            'paid_amount' => 1500,
        ]);
        BookingPassenger::create([
            'booking_id' => $booking->id,
            'title' => 'นาย',
            'name' => 'สมชาย ใจดี',
            'phone' => '0811111111',
        ]);
        BookingSeat::create([
            'booking_id' => $booking->id,
            'schedule_id' => $schedule->id,
            'seat_id' => 'B3',
            'passenger_name' => 'สมชาย ใจดี',
        ]);

        $data = $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/driver/schedules/{$schedule->id}/manifest")
            ->assertOk()
            ->json('data');

        $entry = collect($data['bookings'])->firstWhere('booking_ref', $booking->booking_ref);
        $this->assertNotNull($entry);
        $this->assertSame('https://cdn.example.com/me.jpg', $entry['contact_avatar_url']);

        $passenger = $entry['passengers'][0];
        $this->assertSame('นาย สมชาย ใจดี', $passenger['name']);
        $this->assertSame('B3', $passenger['seat_label']);
    }

    public function test_pickup_group_carries_point_coords_and_passenger_seat(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $schedule = $this->makeSchedule();
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        $point = SchedulePickupPoint::create([
            'schedule_id' => $schedule->id,
            'region' => 'north',
            'region_label' => 'โซนเหนือ',
            'pickup_location' => 'ปั๊ม ปตท. A',
            'price' => 0,
            'latitude' => 13.75,
            'longitude' => 100.5,
            'sort_order' => 1,
        ]);

        $booking = $this->makeBooking($schedule, passengerCount: 0, pickupPointId: $point->id);
        BookingPassenger::create([
            'booking_id' => $booking->id,
            'name' => 'สมชาย ใจดี',
            'phone' => '0811111111',
        ]);
        BookingSeat::create([
            'booking_id' => $booking->id,
            'schedule_id' => $schedule->id,
            'seat_id' => 'C4',
            'passenger_name' => 'สมชาย ใจดี',
        ]);

        $data = $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/driver/schedules/{$schedule->id}/manifest")
            ->assertOk()
            ->json('data');

        $group = collect($data['pickup_groups'])->firstWhere('label', 'ปั๊ม ปตท. A');
        $this->assertNotNull($group);
        $this->assertEqualsWithDelta(13.75, $group['lat'], 0.0001);
        $this->assertEqualsWithDelta(100.5, $group['lng'], 0.0001);
        $this->assertSame('C4', $group['passengers'][0]['seat_label']);
    }

    public function test_manifest_seat_label_is_null_without_seat_assignment(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $schedule = $this->makeSchedule();
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        $booking = $this->makeBooking($schedule, passengerCount: 1);

        $data = $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/driver/schedules/{$schedule->id}/manifest")
            ->assertOk()
            ->json('data');

        $entry = collect($data['bookings'])->firstWhere('booking_ref', $booking->booking_ref);
        $this->assertNull($entry['passengers'][0]['seat_label']);
        $this->assertNull($entry['contact_avatar_url']);
    }

    public function test_todo_counts_open_work_per_menu(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $schedule = $this->makeSchedule();
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        // ค้างชำระ 1 ใบ (จ่ายมา 500 จาก 1,500) + ใบที่จ่ายครบแล้ว
        $owing = $this->makeBooking($schedule);
        $owing->forceFill(['paid_amount' => 500])->save();
        $this->makeBooking($schedule);

        // อุปกรณ์: ใบหนึ่งยังไม่แจก อีกใบแจกครบแล้ว (ยังไม่ถึงวันกลับ — ยังไม่นับรับคืน)
        $rentals = [['name' => 'ไม้เท้า', 'quantity' => 2]];
        $this->makeBooking($schedule)->forceFill(['selected_rentals' => $rentals])->save();
        $handed = $this->makeBooking($schedule);
        $handed->forceFill(['selected_rentals' => $rentals])->save();
        BookingRentalHandout::create([
            'booking_id' => $handed->id,
            'item_name' => 'ไม้เท้า',
            'quantity' => 2,
            'handed_out_at' => now(),
        ]);

        // ซื้อของ: ยังไม่มีใครเปิดหน้า — นับจากแม่แบบของทริป
        foreach (['น้ำดื่ม', 'น้ำแข็ง', 'ขนม'] as $i => $name) {
            TripShoppingItem::create(['trip_id' => $schedule->trip_id, 'name' => $name, 'quantity' => 1, 'sort_order' => $i]);
        }

        // ต้องจ่าย: รายการที่สตาฟเห็น 2 รายการ (รายการที่ซ่อนจากสตาฟไม่นับ)
        foreach (['ค่าผ่านด่าน', 'ค่าเข้าอุทยาน'] as $name) {
            ExpenseTemplate::create([
                'trip_id' => $schedule->trip_id, 'name' => $name, 'category' => 'other',
                'default_amount' => 100, 'staff_visible' => true, 'is_active' => true,
            ]);
        }
        ExpenseTemplate::create([
            'trip_id' => $schedule->trip_id, 'name' => 'ค่ารถ', 'category' => 'other',
            'default_amount' => 5000, 'staff_visible' => false, 'is_active' => true,
        ]);

        $todo = $this->actingAs($staff, 'sanctum')
            ->getJson('/api/v1/staff/schedules/my')
            ->assertOk()
            ->json('data.schedules.0.todo');

        $this->assertSame([
            'outstanding' => 1,
            'rentals' => 1,
            'shopping' => 3,
            'fees' => 2,
            'total' => 7,
            'near' => true,
        ], $todo);
        // นับอย่างเดียว ไม่คัดลอกรายการซื้อของลงรอบ
        $this->assertNull($schedule->fresh()->shopping_seeded_at);
    }

    public function test_far_round_still_flags_outstanding_and_fees_but_not_the_tab(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $schedule = $this->makeSchedule();
        $schedule->forceFill([
            'departure_date' => now()->addDays(30)->toDateString(),
            'return_date' => now()->addDays(31)->toDateString(),
        ])->save();
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);
        $this->makeBooking($schedule)->forceFill(['paid_amount' => 500])->save();
        $this->makeBooking($schedule)->forceFill(['selected_rentals' => [['name' => 'ไม้เท้า', 'quantity' => 1]]])->save();
        TripShoppingItem::create(['trip_id' => $schedule->trip_id, 'name' => 'น้ำดื่ม', 'quantity' => 1, 'sort_order' => 0]);
        ExpenseTemplate::create([
            'trip_id' => $schedule->trip_id, 'name' => 'ค่าผ่านด่าน', 'category' => 'other',
            'default_amount' => 100, 'staff_visible' => true, 'is_active' => true,
        ]);

        $todo = $this->actingAs($staff, 'sanctum')
            ->getJson('/api/v1/staff/schedules/my')
            ->json('data.schedules.0.todo');

        // ค้างชำระ/ต้องจ่ายขึ้นวงแดงบนเมนู แต่ของที่เตรียมช่วงใกล้วันเดินทางยังไม่นับ
        // และไม่นับเข้าแท็บล่าง (total = 0) — แอปรุ่นเก่ารวม total ทุกรอบ
        $this->assertSame([
            'outstanding' => 1,
            'rentals' => 0,
            'shopping' => 0,
            'fees' => 1,
            'total' => 0,
            'near' => false,
        ], $todo);
    }

    public function test_todo_is_null_once_the_round_has_returned(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $schedule = $this->makeSchedule();
        $schedule->forceFill([
            'departure_date' => now()->subDays(3)->toDateString(),
            'return_date' => now()->subDays(2)->toDateString(),
        ])->save();
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);
        $this->makeBooking($schedule)->forceFill(['paid_amount' => 500])->save();

        $payload = collect($this->actingAs($staff, 'sanctum')
            ->getJson('/api/v1/staff/schedules/my')
            ->json('data.schedules'))->firstWhere('id', $schedule->id);

        $this->assertNotNull($payload);
        $this->assertArrayHasKey('todo', $payload);
        $this->assertNull($payload['todo']);
    }

    private function makeSchedule(): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'Test Trip',
            'slug' => 'test-trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'Khao Yai',
            'difficulty' => 'easy',
            'duration_days' => 2,
            'max_participants' => 20,
            'price_per_person' => 1500,
            'status' => 'active',
        ]);

        return TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now()->addDay()->toDateString(),
            'return_date' => now()->addDays(2)->toDateString(),
            'total_seats' => 20,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
    }

    private function makeBooking(
        TripSchedule $schedule,
        int $passengerCount = 1,
        bool $checkedIn = false,
        ?int $pickupPointId = null,
    ): Booking {
        $customer = User::factory()->create();
        $booking = Booking::create([
            'booking_ref' => sprintf('TEST-%s-%04d', now()->format('Ymd'), Booking::count() + 1),
            'user_id' => $customer->id,
            'schedule_id' => $schedule->id,
            'pickup_point_id' => $pickupPointId,
            'status' => 'confirmed',
            'qr_code' => Booking::generateQrCode(),
            'total_amount' => 1500,
            'paid_amount' => 1500,
            'checked_in' => $checkedIn,
        ]);

        for ($i = 0; $i < $passengerCount; $i++) {
            BookingPassenger::create([
                'booking_id' => $booking->id,
                'name' => 'Passenger '.($i + 1),
                'phone' => '0800000000',
            ]);
        }

        return $booking;
    }
}
