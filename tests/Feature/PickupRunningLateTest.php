<?php

namespace Tests\Feature;

use App\Events\VehicleEtaUpdated;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\PublicHoliday;
use App\Models\SchedulePickupPoint;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use App\Services\TripActivityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * "รถจะถึงช้ากว่านัด" — เทียบ ETA ร่วมกับเวลานัดของจุดรับ แล้วบอกลูกค้าตั้งแต่รู้
 *
 * นาฬิกาตรึงที่ 05:30 เวลาไทย Google ตอบ: จุดแรก (หมอชิต) อีก 10 นาที = 05:40,
 * จุดสอง (รังสิต) อีก 28 นาที = 05:58 → ปัดเป็น "ราว 06:00"
 */
class PickupRunningLateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Event::fake([VehicleEtaUpdated::class]);
        // 11 ธ.ค. 2026 05:30 เวลาไทย
        Carbon::setTestNow(Carbon::parse('2026-12-10 22:30:00', 'UTC'));
        config(['services.google_maps.api_key' => 'server-key']);
        Http::fake([
            'routes.googleapis.com/*' => Http::response([
                'routes' => [[
                    'distanceMeters' => 9000,
                    'duration' => '1500s',
                    'staticDuration' => '1200s',
                    'polyline' => ['encodedPolyline' => 'whole'],
                    'legs' => [
                        ['distanceMeters' => 4000, 'duration' => '600s', 'staticDuration' => '500s', 'polyline' => ['encodedPolyline' => 'a']],
                        ['distanceMeters' => 5000, 'duration' => '900s', 'staticDuration' => '700s', 'polyline' => ['encodedPolyline' => 'b']],
                    ],
                ]],
            ]),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_customers_hear_the_van_is_late_before_they_go_and_wait(): void
    {
        [, , $second, $firstCustomer, $secondCustomer] = $this->scenario(secondTime: '05:40');

        $this->artisan('tracking:refresh-eta');
        $this->artisan('eta:notify-pickups')->assertSuccessful();

        $push = SmartNotification::where('user_id', $secondCustomer->id)->where('type', 'pickup_running_late')->first();
        $this->assertNotNull($push);
        $this->assertSame('รถจะถึงช้ากว่านัดราว 20 นาที 🚐', $push->title);
        $this->assertStringContainsString('ราว 06:00 น.', $push->body);
        $this->assertStringContainsString('นัดไว้ 05:40 น.', $push->body);
        $this->assertStringNotContainsString('วันหยุดยาว', $push->body);
        $this->assertSame(20, $push->data['late_minutes']);
        $this->assertSame($second->id, $push->data['pickup_point_id']);

        // จุดแรกไม่ได้ตั้งเวลานัด — ไม่มีอะไรให้เทียบ
        $this->assertFalse(SmartNotification::where('user_id', $firstCustomer->id)->where('type', 'pickup_running_late')->exists());
    }

    public function test_it_repeats_only_when_the_delay_grows_and_stops_at_three(): void
    {
        [, , $second, , $customer] = $this->scenario(secondTime: '05:40');
        $this->artisan('tracking:refresh-eta');

        $this->artisan('eta:notify-pickups');
        $this->artisan('eta:notify-pickups');
        $this->assertSame(1, $this->latePushes($customer));

        // ช้าขึ้นอีก 10 นาที (ทีมงานเลื่อนนัดเป็นตัวอย่างแทนรถติด) — แจ้งอัปเดต
        $second->update(['pickup_time' => '05:30']);
        $this->artisan('eta:notify-pickups');
        $this->assertSame(2, $this->latePushes($customer));
        $this->assertStringStartsWith('อัปเดต:', SmartNotification::where('user_id', $customer->id)
            ->where('type', 'pickup_running_late')->latest('id')->first()->title);

        $second->update(['pickup_time' => '05:20']);
        $this->artisan('eta:notify-pickups');
        $second->update(['pickup_time' => '05:10']);
        $this->artisan('eta:notify-pickups');
        $this->assertSame(3, $this->latePushes($customer));
    }

    public function test_a_van_on_time_or_almost_there_sends_no_late_notice(): void
    {
        [, $first, , $firstCustomer, $secondCustomer] = $this->scenario(secondTime: '06:00');
        // จุดแรกช้า 15 นาที แต่รถเหลืออีก 10 นาที — push "รถใกล้ถึง" บอกแทน พร้อมวงเล็บช้า
        $first->update(['pickup_time' => '05:25']);

        $this->artisan('tracking:refresh-eta');
        $this->artisan('eta:notify-pickups');

        $this->assertSame(0, $this->latePushes($secondCustomer));
        $this->assertSame(0, $this->latePushes($firstCustomer));

        $approaching = SmartNotification::where('user_id', $firstCustomer->id)->where('type', 'vehicle_approaching')->first();
        $this->assertNotNull($approaching);
        $this->assertStringContainsString('(ช้ากว่านัดราว 15 นาที)', $approaching->body);
    }

    public function test_on_a_long_weekend_the_push_says_why(): void
    {
        // ศุกร์ 11 ธ.ค. → เสาร์ 12 อาทิตย์ 13 + จันทร์ 14 วันหยุด = หยุดยาว
        PublicHoliday::create([
            'date' => '2026-12-14', 'name' => 'ชดเชยวันรัฐธรรมนูญ', 'name_en' => 'Constitution Day (substitute)',
            'source' => PublicHoliday::SOURCE_MANUAL, 'is_active' => true,
        ]);
        [, , , , $customer] = $this->scenario(secondTime: '05:40');

        $this->artisan('tracking:refresh-eta');
        $this->artisan('eta:notify-pickups');

        $push = SmartNotification::where('user_id', $customer->id)->where('type', 'pickup_running_late')->first();
        $this->assertStringStartsWith('ช่วงวันหยุดยาวรถติดหนัก', $push->body);
    }

    public function test_the_trip_day_card_shows_the_delay(): void
    {
        [, , , , $customer, $booking] = $this->scenario(secondTime: '05:40');
        $this->artisan('tracking:refresh-eta');

        $state = app(TripActivityService::class)->stateFor($booking->fresh(), $customer->id);

        // การ์ดนับ "ใกล้ถึง" ตั้งแต่ 30 นาที — ทั้งสองขั้นต่อท้ายบรรทัดว่าช้า
        $this->assertSame('approaching', $state['stage']);
        $this->assertSame(20, $state['late_minutes']);
        $this->assertSame('2026-12-10T23:00:00+00:00', $state['late_expected_at']);
        $this->assertStringEndsWith('· ช้ากว่านัดราว 20 นาที', $state['detail']);
    }

    private function latePushes(User $user): int
    {
        return SmartNotification::where('user_id', $user->id)->where('type', 'pickup_running_late')->count();
    }

    /**
     * @return array{0: TripSchedule, 1: SchedulePickupPoint, 2: SchedulePickupPoint, 3: User, 4: User, 5: Booking}
     */
    private function scenario(?string $secondTime): array
    {
        $trip = Trip::create([
            'title' => 'ภูชี้ฟ้า', 'slug' => 'late-'.uniqid(), 'type' => 'trekking', 'location' => 'เชียงราย',
            'difficulty' => 'easy', 'duration_days' => 2, 'max_participants' => 12,
            'price_per_person' => 2500, 'status' => 'active',
        ]);
        $vehicle = Vehicle::create(['name' => 'รถตู้ 1', 'type' => 'van', 'capacity' => 10, 'license_plate' => 'ฮก 1234']);

        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'vehicle_id' => $vehicle->id,
            'departure_date' => '2026-12-11',
            'return_date' => '2026-12-12',
            'departs_at' => '2026-12-11 05:00:00',
            'total_seats' => 12,
            'booked_seats' => 8,
            'transport_type' => 'van',
            'status' => 'open',
        ]);

        $first = SchedulePickupPoint::create([
            'schedule_id' => $schedule->id, 'region' => 'bangkok', 'region_label' => 'กรุงเทพฯ',
            'pickup_location' => 'หมอชิต', 'latitude' => 13.9200, 'longitude' => 100.6500,
            'price' => 0, 'sort_order' => 1,
        ]);
        $second = SchedulePickupPoint::create([
            'schedule_id' => $schedule->id, 'region' => 'bangkok', 'region_label' => 'กรุงเทพฯ',
            'pickup_location' => 'รังสิต', 'latitude' => 13.9889, 'longitude' => 100.6183,
            'price' => 0, 'sort_order' => 2, 'pickup_time' => $secondTime,
        ]);

        $customers = [];
        $bookings = [];
        foreach ([$first, $second] as $i => $point) {
            $customers[$i] = User::factory()->create();
            $bookings[$i] = Booking::create([
                'booking_ref' => Booking::generateRef(),
                'user_id' => $customers[$i]->id,
                'schedule_id' => $schedule->id,
                'status' => 'confirmed',
                'qr_code' => Booking::generateQrCode(),
                'pickup_point_id' => $point->id,
                'total_amount' => 2500,
                'paid_amount' => 2500,
            ]);
            BookingPassenger::create([
                'booking_id' => $bookings[$i]->id,
                'name' => 'ผู้โดยสาร '.$i,
                'phone' => '080000000'.$i,
                'pickup_point_id' => $point->id,
            ]);
        }

        VehicleLocation::create([
            'vehicle_id' => $vehicle->id,
            'latitude' => 13.8000,
            'longitude' => 100.5500,
            'speed' => 30,
            'recorded_at' => now(),
        ]);

        return [$schedule, $first, $second, $customers[0], $customers[1], $bookings[1]];
    }
}
