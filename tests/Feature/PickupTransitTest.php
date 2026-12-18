<?php

namespace Tests\Feature;

use App\Jobs\SendMeetingSpotRemindersJob;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\SchedulePickupPoint;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\TripFactsService;
use App\Support\ContentLocale;
use App\Support\TransitLines;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * รถไฟฟ้าใกล้จุดรับ — ลูกค้ากรุงเทพฯ นั่ง BTS/MRT มา ต้องรู้ว่าลงสถานีไหน ทางออกไหน
 */
class PickupTransitTest extends TestCase
{
    use RefreshDatabase;

    private const ASOK = ['line' => 'bts_sukhumvit', 'station' => 'อโศก', 'code' => 'E4', 'exit' => '3', 'walk_minutes' => 2];

    public function test_admin_saves_stations_cleaned_and_presented_with_line_colours(): void
    {
        $schedule = $this->schedule();
        $point = $this->point($schedule);

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/schedules/{$schedule->id}/pickup-points/{$point->id}", [
                'transit' => [
                    ['line' => 'bts_sukhumvit', 'station' => ' สถานีอโศก ', 'code' => 'e 4', 'exit' => 'ทางออก 3', 'walk_minutes' => 2],
                    ['line' => 'mrt_blue', 'station' => 'สุขุมวิท', 'code' => 'BL22', 'exit' => 'Exit 1', 'walk_minutes' => null],
                    ['line' => 'mrt_blue', 'station' => '   ', 'code' => null, 'exit' => null], // ไม่มีชื่อสถานี — ตัดทิ้ง
                ],
            ])
            ->assertOk()
            ->assertJsonCount(2, 'data.transit')
            ->assertJsonPath('data.transit.0.station', 'อโศก')
            ->assertJsonPath('data.transit.0.code', 'E4')
            ->assertJsonPath('data.transit.0.exit', '3')
            ->assertJsonPath('data.transit.0.walk_minutes', 2)
            ->assertJsonPath('data.transit.0.system', 'BTS')
            ->assertJsonPath('data.transit.0.line_name', 'สายสุขุมวิท')
            ->assertJsonPath('data.transit.0.color', '#76B82A')
            ->assertJsonPath('data.transit.1.system', 'MRT')
            ->assertJsonPath('data.transit.1.exit', '1')
            // มีแค่รถไฟฟ้าก็นับเป็นคู่มือ — การ์ด "รอตรงไหน" ในแอปขึ้น
            ->assertJsonPath('data.meeting_guide.transit.0.station', 'อโศก');

        $this->assertCount(2, $point->fresh()->transit);
    }

    public function test_unknown_line_and_too_many_stations_are_rejected(): void
    {
        $schedule = $this->schedule();
        $point = $this->point($schedule);
        $url = "/api/v1/admin/schedules/{$schedule->id}/pickup-points/{$point->id}";

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson($url, ['transit' => [['line' => 'bts_moon', 'station' => 'ดวงจันทร์']]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('transit.0.line');

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson($url, ['transit' => array_fill(0, TransitLines::MAX_STATIONS + 1, self::ASOK)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('transit');

        // ล้างทั้งหมด = ไม่มีสถานีใกล้
        $point->update(['transit' => [self::ASOK]]);
        $this->actingAs($this->admin(), 'sanctum')->putJson($url, ['transit' => []])->assertOk();
        $this->assertNull($point->fresh()->transit);
    }

    public function test_stations_travel_with_the_guide_to_new_rounds_and_same_named_points(): void
    {
        $source = $this->schedule();
        $sourcePoint = $this->point($source, ['transit' => [self::ASOK]]);

        // จุดใหม่ชื่อเดียวกัน (ทริปอื่น) ได้สถานีไปเอง
        $other = $this->schedule();
        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/schedules/{$other->id}/pickup-points", [
                'region' => 'central',
                'region_label' => 'ภาคกลาง',
                'pickup_location' => 'BTS หมอชิต',
                'price' => 0,
            ])
            ->assertCreated()
            ->assertJsonPath('data.transit.0.station', 'อโศก');

        // คัดลอกรอบ
        $target = $this->schedule();
        SchedulePickupPoint::where('schedule_id', $source->id)->update(['pickup_location' => 'จุดพิเศษ']);
        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/schedules/{$target->id}/pickup-points/copy-from", ['source_schedule_id' => $source->id])
            ->assertOk();
        $this->assertSame('อโศก', SchedulePickupPoint::where('schedule_id', $target->id)->firstOrFail()->transit[0]['station']);

        // ปุ่ม "ใช้กับทุกรอบ" กระจายสถานีไปด้วย
        $sourcePoint->refresh()->update(['transit' => [[...self::ASOK, 'exit' => '4']]]);
        $sameName = $this->point($this->schedule(), ['pickup_location' => 'จุดพิเศษ', 'transit' => [self::ASOK]]);
        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/schedules/{$source->id}/pickup-points/{$sourcePoint->id}/meeting-guide/sync")
            ->assertOk();
        $this->assertSame('4', $sameName->fresh()->transit[0]['exit']);
    }

    public function test_booking_brief_and_chat_summary_show_the_station(): void
    {
        $schedule = $this->schedule();
        $point = $this->point($schedule, ['transit' => [self::ASOK]]);
        [$booking] = $this->booking($schedule, $point, 1);

        $this->actingAs($booking->user, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}")
            ->assertOk()
            ->assertJsonPath('data.pickup_point.transit.0.station', 'อโศก')
            ->assertJsonPath('data.meeting_guide.transit.0.exit', '3');

        $this->get('/t/'.$booking->ensureBriefToken())
            ->assertOk()
            ->assertSee('BTS')
            ->assertSee('อโศก')
            ->assertSee('ทางออก 3');

        $text = app(TripFactsService::class)->roundSummaryText($schedule->fresh());
        $this->assertStringContainsString('BTS สายสุขุมวิท: สถานีอโศก ทางออก 3 เดินราว 2 นาที', $text);
    }

    public function test_chat_trip_info_and_room_carry_the_station(): void
    {
        $schedule = $this->schedule();
        $point = $this->point($schedule, ['transit' => [self::ASOK]]);
        [$booking] = $this->booking($schedule, $point, 1);

        // ชีต "จุดรับอยู่ไหน" ในแชท — จุดรับของฉัน + จุดอื่นของรอบ
        $this->actingAs($booking->user, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/trip-info")
            ->assertOk()
            ->assertJsonPath('data.pickup.transit.0.station', 'อโศก')
            ->assertJsonPath('data.pickup.transit.0.system', 'BTS')
            ->assertJsonPath('data.pickup_points.0.transit.0.exit', '3');

        // ชีต "จุดขึ้นรถ/ลงรถ" จาก payload ห้องแชท
        $this->actingAs($booking->user, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/room")
            ->assertOk()
            ->assertJsonPath('data.pickup_points.0.transit.0.code', 'E4')
            ->assertJsonPath('data.pickup_points.0.transit.0.color', '#76B82A');
    }

    public function test_line_names_follow_the_content_language(): void
    {
        ContentLocale::use('en');
        $this->assertSame('Sukhumvit Line', TransitLines::presentList([self::ASOK])[0]['line_name']);
        ContentLocale::use('zh');
        $this->assertSame('素坤逸线', TransitLines::presentList([self::ASOK])[0]['line_name']);
        ContentLocale::use(null);
    }

    public function test_reminder_goes_out_for_a_point_that_only_has_a_station(): void
    {
        $tomorrow = $this->schedule(null, 1);
        $point = $this->point($tomorrow, ['transit' => [self::ASOK], 'pickup_time' => '05:30']);
        [$booking] = $this->booking($tomorrow, $point, 1);
        TripSchedule::query()->update(['booked_seats' => 8]);

        app()->call([new SendMeetingSpotRemindersJob, 'handle']);

        $sent = SmartNotification::where('type', SendMeetingSpotRemindersJob::TYPE)->sole();
        $this->assertSame($booking->user_id, $sent->user_id);
        $this->assertStringContainsString('ลง BTS อโศก ทางออก 3', $sent->body);
    }

    // ── fixtures ──

    private function admin(): User
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function schedule(?Trip $trip = null, int $inDays = 7): TripSchedule
    {
        $trip ??= Trip::create([
            'title' => 'ทริปทดสอบรถไฟฟ้า',
            'slug' => 'pickup-transit-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เชียงใหม่',
            'difficulty' => 'easy',
            'duration_days' => 2,
            'max_participants' => 20,
            'price_per_person' => 1000,
            'status' => 'active',
        ]);

        return TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now('Asia/Bangkok')->addDays($inDays)->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDays($inDays + 1)->toDateString(),
            'total_seats' => 20,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ])->load('trip');
    }

    private function point(TripSchedule $schedule, array $attributes = []): SchedulePickupPoint
    {
        return SchedulePickupPoint::create([
            'schedule_id' => $schedule->id,
            'region' => 'central',
            'region_label' => 'ภาคกลาง',
            'pickup_location' => 'BTS หมอชิต',
            'price' => 0,
            'sort_order' => 1,
            ...$attributes,
        ]);
    }

    /** @return array{0: Booking, 1: Collection<int, BookingPassenger>} */
    private function booking(TripSchedule $schedule, SchedulePickupPoint $point, int $people): array
    {
        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => User::factory()->create()->id,
            'schedule_id' => $schedule->id,
            'pickup_point_id' => $point->id,
            'status' => 'confirmed',
            'qr_code' => Booking::generateQrCode(),
            'total_amount' => 1000 * $people,
            'paid_amount' => 1000 * $people,
        ]);

        $passengers = collect(range(1, $people))->map(fn ($n) => BookingPassenger::create([
            'booking_id' => $booking->id,
            'name' => 'ผู้เดินทาง '.$n,
            'phone' => '0811111111',
            'pickup_point_id' => $point->id,
        ]));

        return [$booking->fresh(['user', 'schedule']), $passengers];
    }
}
