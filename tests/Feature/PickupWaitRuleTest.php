<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\SchedulePickupPoint;
use App\Models\SmartNotification;
use App\Models\SmsLog;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use App\Services\PickupArrivalService;
use App\Services\SmsService;
use App\Services\TripActivityService;
use App\Support\LegalPolicy;
use App\Support\PickupWaitPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * กติกา "รถรอที่จุดรับได้ไม่เกิน 15 นาที" — เคยมีคนมาสายเกือบชั่วโมงแล้วทั้งคันต้องรอ
 *
 * เวลารถออก = max(เวลานัด, เวลารถถึง) + 15 นาที: รถมาก่อนเวลา ช่วงก่อนนัดไม่นับ
 * รถมาช้า ลูกค้ายังได้ครบ 15 นาที ครบแล้วสตาฟกด "ออกรถ" ระบบตัดสินแทนสตาฟ
 */
class PickupWaitRuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_deadline_is_the_later_of_pickup_and_arrival_plus_the_wait(): void
    {
        $pickup = Carbon::parse('2026-12-20 05:30', 'Asia/Bangkok');

        // รถมาก่อนเวลา — นับจากเวลานัด
        $this->assertTrue(PickupWaitPolicy::deadline($pickup, $pickup->copy()->subMinutes(20))
            ->eq($pickup->copy()->addMinutes(15)));
        // รถมาช้า — นับจากตอนรถถึง ลูกค้าได้เวลาเต็ม
        $this->assertTrue(PickupWaitPolicy::deadline($pickup, $pickup->copy()->addMinutes(10))
            ->eq($pickup->copy()->addMinutes(25)));
        // รถยังไม่ถึง — ยังไม่เริ่มนับ
        $this->assertNull(PickupWaitPolicy::deadline($pickup, null));
    }

    public function test_the_rule_is_part_of_the_booking_terms_customers_accept(): void
    {
        $this->assertSame(15, PickupWaitPolicy::minutes());
        $this->assertContains(PickupWaitPolicy::TERMS_LINE, config('legal.booking_terms'));
        $this->assertTrue(collect(LegalPolicy::bookingTerms())
            ->contains(fn (string $line) => str_contains($line, 'รถรอที่จุดรับได้ไม่เกิน 15 นาที')));
    }

    public function test_staff_cannot_depart_before_the_wait_is_over(): void
    {
        $this->travelTo($this->bangkok('05:20'));
        [$schedule, $point, , , $staff] = $this->scenario();

        // ยังไม่กดว่ารถถึง — ยังไม่เริ่มนับ
        $this->actingAs($staff, 'sanctum')
            ->postJson($this->departUrl($schedule, $point))
            ->assertStatus(422);

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/v1/staff/schedules/{$schedule->id}/pickup-points/{$point->id}/arrived")
            ->assertOk()
            ->assertJsonPath('data.points.0.wait_deadline_label', '05:45')
            ->assertJsonPath('data.points.0.can_depart', false);

        $this->travelTo($this->bangkok('05:44'));
        $this->actingAs($staff, 'sanctum')
            ->postJson($this->departUrl($schedule, $point))
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'ยังไม่ครบเวลารอ — ออกได้ตั้งแต่ 05:45 น.']);

        $this->assertNull($point->fresh()->departed_at);
        $this->assertSame(0, SmartNotification::where('type', 'pickup_missed')->count());
    }

    public function test_departing_after_the_wait_marks_the_no_show_and_tells_them_what_next(): void
    {
        $this->travelTo($this->bangkok('05:20'));
        [$schedule, $point, $booking, $customer, $staff] = $this->scenario();

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/v1/staff/schedules/{$schedule->id}/pickup-points/{$point->id}/arrived")
            ->assertOk();

        $this->travelTo($this->bangkok('05:46'));

        $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/staff/schedules/{$schedule->id}/pickup-points")
            ->assertOk()
            ->assertJsonPath('data.points.0.can_depart', true);

        $this->actingAs($staff, 'sanctum')
            ->postJson($this->departUrl($schedule, $point))
            ->assertOk()
            ->assertJsonPath('data.missed', 1)
            ->assertJsonPath('data.points.0.missed_count', 1)
            ->assertJsonPath('data.points.0.can_depart', false);

        $point->refresh();
        $this->assertNotNull($point->departed_at);
        $this->assertSame($staff->id, $point->departed_by_id);
        $this->assertNotNull($booking->passengers()->first()->missed_pickup_at);

        $push = SmartNotification::where('type', 'pickup_missed')->firstOrFail();
        $this->assertSame($customer->id, $push->user_id);
        $this->assertStringContainsString('รถรอครบ 15 นาที', $push->body);
        $this->assertStringContainsString('ไม่คืนเงินค่าทริป', $push->body);
        $this->assertSame($booking->booking_ref, $push->data['booking_ref']);

        // คนตกรถไม่ใช่ "คนที่ยังรออยู่" อีกแล้ว — จุดนี้ปิดได้
        $this->assertSame(0, app(PickupArrivalService::class)->waitingCounts($schedule->fresh('pickupPoints'))[$point->id] ?? 0);

        // กดซ้ำไม่ได้ ไม่แจ้งซ้ำ
        $this->actingAs($staff, 'sanctum')
            ->postJson($this->departUrl($schedule, $point))
            ->assertStatus(422);
        $this->assertSame(1, SmartNotification::where('type', 'pickup_missed')->count());
    }

    public function test_a_passenger_already_on_board_is_not_marked_missed(): void
    {
        $this->travelTo($this->bangkok('05:20'));
        [$schedule, $point, $booking, , $staff] = $this->scenario();
        $booking->passengers()->update(['checked_in_at' => now()]);

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/v1/staff/schedules/{$schedule->id}/pickup-points/{$point->id}/arrived")
            ->assertOk();
        $this->travelTo($this->bangkok('05:50'));

        $this->actingAs($staff, 'sanctum')
            ->postJson($this->departUrl($schedule, $point))
            ->assertOk()
            ->assertJsonPath('data.missed', 0);

        $this->assertNull($booking->passengers()->first()->missed_pickup_at);
        $this->assertSame(0, SmartNotification::where('type', 'pickup_missed')->count());
    }

    public function test_the_staff_manifest_carries_the_wait_clock(): void
    {
        $this->travelTo($this->bangkok('05:40'));
        [$schedule, $point, , , $staff] = $this->scenario();

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/v1/staff/schedules/{$schedule->id}/pickup-points/{$point->id}/arrived")
            ->assertOk();

        $group = $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/driver/schedules/{$schedule->id}/manifest")
            ->assertOk()
            ->json('data.pickup_groups.0');

        // รถมาช้ากว่านัด 10 นาที — ลูกค้าได้ครบ 15 นาทีนับจากตอนรถถึง
        $this->assertSame('05:55', $group['wait_deadline_label']);
        $this->assertFalse($group['can_depart']);
        $this->assertNull($group['departed_at']);
        $this->assertFalse($group['passengers'][0]['missed_pickup']);
    }

    public function test_the_last_call_push_goes_out_once_five_minutes_before_departure(): void
    {
        $this->travelTo($this->bangkok('05:20'));
        [$schedule, $point, , $customer, $staff] = $this->scenario();

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/v1/staff/schedules/{$schedule->id}/pickup-points/{$point->id}/arrived")
            ->assertOk();

        // ยังเร็วไป
        $this->travelTo($this->bangkok('05:35'));
        $this->artisan('pickups:last-call')->assertSuccessful();
        $this->assertSame(0, SmartNotification::where('type', 'pickup_last_call')->count());

        $this->travelTo($this->bangkok('05:41'));
        $this->artisan('pickups:last-call')->assertSuccessful();
        $this->artisan('pickups:last-call')->assertSuccessful();

        $push = SmartNotification::where('type', 'pickup_last_call')->sole();
        $this->assertSame($customer->id, $push->user_id);
        $this->assertStringContainsString('05:45', $push->body);
    }

    public function test_the_lock_screen_card_counts_down_then_says_the_van_left(): void
    {
        $this->travelTo($this->bangkok('05:20'));
        [$schedule, $point, $booking, , $staff] = $this->scenario();

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/v1/staff/schedules/{$schedule->id}/pickup-points/{$point->id}/arrived")
            ->assertOk();

        $this->travelTo($this->bangkok('05:40'));
        $state = $this->cardFor($booking);
        $this->assertSame('รถจะออกใน · 05:45 น.', $state['wait_title']);
        $this->assertTrue(Carbon::parse($state['wait_until'])->eq($this->bangkok('05:45')));

        $this->travelTo($this->bangkok('05:47'));
        $this->assertSame('ครบเวลารอแล้ว · รถกำลังจะออก', $this->cardFor($booking)['wait_title']);

        $this->actingAs($staff, 'sanctum')->postJson($this->departUrl($schedule, $point))->assertOk();

        $state = $this->cardFor($booking);
        $this->assertSame('รถออกจากจุดรับแล้ว', $state['headline']);
    }

    public function test_reporting_late_is_answered_with_the_real_departure_time(): void
    {
        $this->travelTo($this->bangkok('05:20'));
        [$schedule, $point, $booking, $customer, $staff] = $this->scenario();

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/v1/staff/schedules/{$schedule->id}/pickup-points/{$point->id}/arrived")
            ->assertOk();

        $response = $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/bookings/{$booking->booking_ref}/pickup-status", [
                'status' => 'late',
                'eta_minutes' => 30,
            ])
            ->assertOk();

        $this->assertStringContainsString('05:45', (string) $response->json('data.wait_note'));
        $this->assertStringContainsString('ไม่ได้รับเงินคืน', (string) $response->json('data.wait_note'));
    }

    public function test_the_departure_reminder_sms_carries_the_rule(): void
    {
        config()->set('services.thaibulksms.enabled', false);
        [, , $booking] = $this->scenario();
        $booking->user->update(['phone' => '0999999999']);

        app(SmsService::class)->sendDepartureReminder($booking->fresh(), 1);

        $sms = SmsLog::where('booking_id', $booking->id)->where('sms_type', 'departure_reminder')->sole();
        $this->assertStringContainsString('รถรอไม่เกิน 15 นาที', $sms->message);
    }

    public function test_customers_see_the_rule_on_the_trip_and_their_booking(): void
    {
        [$schedule, , $booking, $customer] = $this->scenario();

        $this->getJson('/api/v1/trips/'.$schedule->trip->slug)
            ->assertOk()
            ->assertJsonPath('data.pickup_wait.minutes', 15);

        $this->actingAs($customer, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}")
            ->assertOk()
            ->assertJsonPath('data.pickup_wait.minutes', 15);
    }

    public function test_staff_are_asked_whether_the_van_arrived_once_pickup_time_comes(): void
    {
        $this->travelTo($this->bangkok('05:20'));
        [$schedule, $point, , , $staff] = $this->scenario();

        // ยังไม่ถึงเวลานัด และไม่มี GPS — ยังไม่ถาม
        $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/staff/schedules/{$schedule->id}/pickup-points")
            ->assertOk()
            ->assertJsonPath('data.arrival_prompt', null);

        $this->travelTo($this->bangkok('05:31'));
        $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/staff/schedules/{$schedule->id}/pickup-points")
            ->assertOk()
            ->assertJsonPath('data.arrival_prompt.point_id', $point->id)
            ->assertJsonPath('data.arrival_prompt.reason', 'time')
            ->assertJsonPath('data.arrival_prompt.pickup_time', '05:30')
            ->assertJsonPath('data.arrival_prompt.waiting', 1);

        // หน้ารายชื่อก็ได้ด้วย (แอปเด้งตอนเปิดหน้า)
        $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/driver/schedules/{$schedule->id}/manifest")
            ->assertOk()
            ->assertJsonPath('data.arrival_prompt.point_id', $point->id);

        // กดรถถึงแล้ว — เลิกถาม
        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/v1/staff/schedules/{$schedule->id}/pickup-points/{$point->id}/arrived")
            ->assertOk()
            ->assertJsonPath('data.arrival_prompt', null);
    }

    public function test_the_vans_gps_near_the_point_asks_even_before_pickup_time(): void
    {
        $this->travelTo($this->bangkok('05:15'));
        [$schedule, $point, , , $staff] = $this->scenario();
        $point->update(['latitude' => 13.8023, 'longitude' => 100.5537]);

        VehicleLocation::create([
            'vehicle_id' => $schedule->vehicle_id,
            'latitude' => 13.8030,
            'longitude' => 100.5540,
            'recorded_at' => now(),
        ]);

        $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/staff/schedules/{$schedule->id}/pickup-points")
            ->assertOk()
            ->assertJsonPath('data.arrival_prompt.reason', 'near');
    }

    public function test_a_van_that_is_clearly_far_away_is_not_asked_about(): void
    {
        $this->travelTo($this->bangkok('05:35'));
        [$schedule, $point, , , $staff] = $this->scenario();
        $point->update(['latitude' => 13.8023, 'longitude' => 100.5537]);

        // GPS สด อยู่ห่างไปหลายกิโล — รู้อยู่แล้วว่ายังไม่ถึง
        VehicleLocation::create([
            'vehicle_id' => $schedule->vehicle_id,
            'latitude' => 13.7000,
            'longitude' => 100.5000,
            'recorded_at' => now(),
        ]);

        $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/staff/schedules/{$schedule->id}/pickup-points")
            ->assertOk()
            ->assertJsonPath('data.arrival_prompt', null);
    }

    public function test_staff_get_a_push_until_they_answer_at_most_three_times(): void
    {
        $this->travelTo($this->bangkok('05:31'));
        [, , , , $staff] = $this->scenario();

        $this->artisan('pickups:last-call')->assertSuccessful();
        $this->artisan('pickups:last-call')->assertSuccessful();
        $this->assertSame(1, SmartNotification::where('type', 'staff_pickup_arrival')->count());

        $push = SmartNotification::where('type', 'staff_pickup_arrival')->first();
        $this->assertSame($staff->id, $push->user_id);
        $this->assertSame('staff_manifest', $push->data['route']);

        foreach ([11, 22, 33, 44] as $minutes) {
            $this->travelTo($this->bangkok('05:31')->addMinutes($minutes));
            $this->artisan('pickups:last-call')->assertSuccessful();
        }
        $this->assertSame(3, SmartNotification::where('type', 'staff_pickup_arrival')->count());
    }

    // ── ทริปที่แอดมินไม่ใช้กติกานี้ ─────────────────────────────────────────

    public function test_a_trip_without_the_rule_never_mentions_it(): void
    {
        config()->set('services.thaibulksms.enabled', false);
        [$schedule, , $booking, $customer] = $this->scenario();
        $schedule->trip->update(['pickup_wait_enabled' => false]);
        $customer->update(['phone' => '0999999999']);

        $this->getJson('/api/v1/trips/'.$schedule->trip->slug)
            ->assertOk()
            ->assertJsonPath('data.pickup_wait', null);
        $this->actingAs($customer, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}")
            ->assertOk()
            ->assertJsonPath('data.pickup_wait', null);
        $this->get('/t/'.$booking->fresh()->ensureBriefToken())->assertOk()->assertDontSee(PickupWaitPolicy::reminderText());

        app(SmsService::class)->sendDepartureReminder($booking->fresh(), 1);
        $sms = SmsLog::where('booking_id', $booking->id)->where('sms_type', 'departure_reminder')->sole();
        $this->assertStringNotContainsString('รถรอไม่เกิน', $sms->message);
    }

    public function test_a_trip_without_the_rule_has_no_countdown_and_leaves_politely(): void
    {
        $this->travelTo($this->bangkok('05:20'));
        [$schedule, $point, $booking, $customer, $staff] = $this->scenario();
        $schedule->trip->update(['pickup_wait_enabled' => false]);

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/v1/staff/schedules/{$schedule->id}/pickup-points/{$point->id}/arrived")
            ->assertOk()
            ->assertJsonPath('data.points.0.wait_deadline', null)
            ->assertJsonPath('data.points.0.wait_minutes', null)
            ->assertJsonPath('data.points.0.can_depart', false);

        // ก่อนเวลานัดยังทิ้งใครไม่ได้
        $this->actingAs($staff, 'sanctum')
            ->postJson($this->departUrl($schedule, $point))
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'ยังไม่ถึงเวลานัด — ออกได้ตั้งแต่ 05:30 น.']);

        $this->travelTo($this->bangkok('05:41'));
        $this->artisan('pickups:last-call')->assertSuccessful();
        $this->assertSame(0, SmartNotification::where('type', 'pickup_last_call')->count());
        $this->assertStringContainsString('รถรอคุณอยู่', (string) $this->cardFor($booking)['wait_title']);
        $this->assertNull($this->cardFor($booking)['wait_until']);

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/bookings/{$booking->booking_ref}/pickup-status", ['status' => 'late', 'eta_minutes' => 30])
            ->assertOk()
            ->assertJsonPath('data.wait_note', null);

        $this->actingAs($staff, 'sanctum')->postJson($this->departUrl($schedule, $point))->assertOk();

        $push = SmartNotification::where('type', 'pickup_missed')->sole();
        $this->assertStringContainsString('ติดต่อทีมงานในแชท', $push->body);
        $this->assertStringNotContainsString('ไม่คืนเงิน', $push->body);
        $this->assertStringNotContainsString('15 นาที', $push->body);
    }

    public function test_the_run_button_asks_before_leaving_someone_on_a_trip_without_the_rule(): void
    {
        $this->travelTo($this->bangkok('05:20'));
        [$schedule, $point, , , $staff] = $this->scenario();
        $schedule->trip->update(['pickup_wait_enabled' => false]);
        $schedule->forceFill(['departure_confirmed_at' => now()])->save();
        $run = fn (array $body) => $this->actingAs($staff, 'sanctum')
            ->postJson("/api/v1/staff/schedules/{$schedule->id}/pickup-run", $body);

        $run(['action' => 'start'])->assertOk();
        $run(['action' => 'arrive', 'point_id' => $point->id])
            ->assertOk()
            ->assertJsonPath('data.pickup_run.ready', false)
            ->assertJsonPath('data.pickup_run.wait_deadline', null)
            // แอปเปิดปุ่มเองเมื่อถึงเวลานัด ไม่ต้องรอถามเซิร์ฟเวอร์รอบถัดไป
            ->assertJsonPath('data.pickup_run.leavable_at_label', '05:30');

        $this->travelTo($this->bangkok('05:32'));
        $run(['action' => 'finish', 'point_id' => $point->id])
            ->assertStatus(409)
            ->assertJsonPath('errors.confirm', 'missed');
        $run(['action' => 'finish', 'point_id' => $point->id, 'confirm' => true])->assertOk();
        $this->assertNotNull($point->fresh()->departed_at);
    }

    private function cardFor(Booking $booking): array
    {
        return app(TripActivityService::class)
            ->stateFor($booking->fresh()->load('schedule.vehicle', 'pickupPoint'));
    }

    private function bangkok(string $time): Carbon
    {
        return Carbon::parse(now('Asia/Bangkok')->toDateString().' '.$time, 'Asia/Bangkok');
    }

    private function departUrl(TripSchedule $schedule, SchedulePickupPoint $point): string
    {
        return "/api/v1/staff/schedules/{$schedule->id}/pickup-points/{$point->id}/depart";
    }

    private function scenario(): array
    {
        if (! Role::where('name', 'staff')->exists()) {
            Role::create(['name' => 'staff']);
        }

        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $customer = User::factory()->create();

        $trip = Trip::create([
            'title' => 'ยอดดอยหลวง',
            'slug' => 'wait-rule-trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เชียงราย',
            'difficulty' => 'medium',
            'duration_days' => 2,
            'max_participants' => 12,
            'price_per_person' => 2500,
            'status' => 'active',
        ]);

        $vehicle = Vehicle::create([
            'name' => 'รถตู้คันที่ 1',
            'type' => 'van',
            'capacity' => 10,
            'license_plate' => 'ฮก 8899',
            'color' => 'ขาว',
            'driver_name' => 'พี่สมชาย',
            'driver_phone' => '0801112222',
        ]);

        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'vehicle_id' => $vehicle->id,
            'departure_date' => now('Asia/Bangkok')->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDay()->toDateString(),
            'total_seats' => 12,
            'booked_seats' => 1,
            'transport_type' => 'van',
            'status' => 'open',
        ]);

        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        $point = SchedulePickupPoint::create([
            'schedule_id' => $schedule->id,
            'region' => 'bangkok',
            'region_label' => 'กรุงเทพฯ',
            'pickup_location' => 'จุดขึ้นรถหมอชิต',
            'pickup_time' => '05:30',
            'price' => 0,
            'sort_order' => 1,
        ]);

        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $customer->id,
            'schedule_id' => $schedule->id,
            'status' => 'confirmed',
            'qr_code' => Booking::generateQrCode(),
            'pickup_point_id' => $point->id,
            'total_amount' => 2500,
            'paid_amount' => 2500,
        ]);

        BookingPassenger::create([
            'booking_id' => $booking->id,
            'name' => 'คุณลูกค้า',
            'phone' => '0800000000',
            'pickup_point_id' => $point->id,
        ]);

        return [$schedule, $point, $booking, $customer, $staff];
    }
}
