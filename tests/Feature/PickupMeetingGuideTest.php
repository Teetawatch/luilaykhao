<?php

namespace Tests\Feature;

use App\Jobs\SendMeetingSpotRemindersJob;
use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\BookingPassenger;
use App\Models\SchedulePickupPoint;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\TripFactsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * "รอตรงไหน" — คู่มือจุดนัด (จุดสังเกต + จุดยืนจริง + รูปทีละขั้น) บนจุดรับ
 */
class PickupMeetingGuideTest extends TestCase
{
    use RefreshDatabase;

    private const STEPS = [
        ['image_url' => 'https://media.example.com/pickup-points/1.jpg', 'caption' => 'ออกจาก BTS ทางออก 3'],
        ['image_url' => 'https://media.example.com/pickup-points/2.jpg', 'caption' => 'รถจอดหน้า 7-Eleven'],
    ];

    public function test_admin_saves_guide_and_link_becomes_exact_pin(): void
    {
        $schedule = $this->schedule();
        $point = $this->point($schedule);

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/schedules/{$schedule->id}/pickup-points/{$point->id}", [
                'meeting_spot' => '  หน้า 7-Eleven ข้างทางออก 3  ',
                'meeting_map_url' => 'https://www.google.com/maps/place/x/@13.8023456,100.5534567,19z',
                'meeting_steps' => [
                    ...self::STEPS,
                    ['image_url' => null, 'caption' => '   '], // แถวว่าง — ตัดทิ้ง
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.meeting_spot', 'หน้า 7-Eleven ข้างทางออก 3')
            ->assertJsonPath('data.meeting_guide.exact', true)
            ->assertJsonCount(2, 'data.meeting_steps');

        $point->refresh();
        $this->assertSame(13.8023456, $point->meeting_latitude);
        $this->assertSame(100.5534567, $point->meeting_longitude);
        $guide = $point->meetingGuide();
        $this->assertStringContainsString('travelmode=walking', $guide['directions_url']);
        $this->assertStringContainsString('13.8023456,100.5534567', $guide['directions_url']);

        // ลบลิงก์ = ลบพิกัดด้วย ไม่งั้นนำทางไปจุดเก่า
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/schedules/{$schedule->id}/pickup-points/{$point->id}", ['meeting_map_url' => ''])
            ->assertOk();
        $this->assertNull($point->fresh()->meeting_latitude);
    }

    public function test_plain_coordinates_work_and_unreadable_links_are_rejected(): void
    {
        $schedule = $this->schedule();
        $point = $this->point($schedule);

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/schedules/{$schedule->id}/pickup-points/{$point->id}", [
                'meeting_map_url' => '13.7563, 100.5018',
            ])
            ->assertOk();
        $this->assertSame(13.7563, $point->fresh()->meeting_latitude);

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/schedules/{$schedule->id}/pickup-points/{$point->id}", [
                'meeting_map_url' => 'https://example.com/where',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('meeting_map_url');

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/schedules/{$schedule->id}/pickup-points/{$point->id}", [
                'meeting_steps' => array_fill(0, 5, self::STEPS[0]),
            ])
            ->assertStatus(422);
    }

    public function test_new_point_with_same_name_inherits_the_latest_guide(): void
    {
        $this->point($this->schedule(), [
            'meeting_spot' => 'หน้า 7-Eleven',
            'meeting_steps' => self::STEPS,
        ]);

        // ทริปอื่น สร้างผ่านหน้าแอดมินโดยไม่ได้กรอกคู่มือ
        $other = $this->schedule();
        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/schedules/{$other->id}/pickup-points", [
                'region' => 'central',
                'region_label' => 'ภาคกลาง',
                'pickup_location' => 'BTS หมอชิต',
                'price' => 0,
            ])
            ->assertCreated()
            ->assertJsonPath('data.meeting_spot', 'หน้า 7-Eleven')
            ->assertJsonCount(2, 'data.meeting_steps');

        // ชื่อจุดอื่นไม่ได้อะไรไป
        $plain = $this->point($other, ['pickup_location' => 'เซ็นทรัลพระราม 2']);
        $this->assertNull($plain->meetingGuide());
    }

    public function test_cloning_a_round_copies_the_guide(): void
    {
        $source = $this->schedule();
        $this->point($source, ['meeting_spot' => 'ประตู 2 ฝั่งลานจอด', 'meeting_map_url' => '13.1, 100.2']);

        $target = $this->schedule();
        // คนละชื่อ จะได้ไม่ใช่การรับคู่มือจากชื่อเดียวกันตอนสร้าง
        SchedulePickupPoint::where('schedule_id', $source->id)->update(['pickup_location' => 'จุดพิเศษ']);

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/schedules/{$target->id}/pickup-points/copy-from", ['source_schedule_id' => $source->id])
            ->assertOk();

        $copy = SchedulePickupPoint::where('schedule_id', $target->id)->firstOrFail();
        $this->assertSame('ประตู 2 ฝั่งลานจอด', $copy->meeting_spot);
        $this->assertSame(13.1, $copy->meeting_latitude);
    }

    public function test_sync_spreads_guide_to_upcoming_rounds_by_scope(): void
    {
        $source = $this->schedule();
        $sourcePoint = $this->point($source);
        $sameTrip = $this->schedule($source->trip);
        $sameTripPoint = $this->point($sameTrip);
        $otherTripPoint = $this->point($this->schedule());
        $past = $this->schedule($source->trip, -3);
        $pastPoint = $this->point($past);

        $sourcePoint->update(['meeting_spot' => 'หน้าร้านกาแฟ', 'meeting_steps' => self::STEPS]);

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/schedules/{$source->id}/pickup-points/{$sourcePoint->id}/meeting-guide/sync", ['scope' => 'trip'])
            ->assertOk()
            ->assertJsonPath('data.updated_points', 1);

        $this->assertSame('หน้าร้านกาแฟ', $sameTripPoint->fresh()->meeting_spot);
        $this->assertNull($otherTripPoint->fresh()->meeting_spot);
        $this->assertNull($pastPoint->fresh()->meeting_spot);

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/schedules/{$source->id}/pickup-points/{$sourcePoint->id}/meeting-guide/sync")
            ->assertOk()
            ->assertJsonPath('data.updated_points', 1);
        $this->assertSame('หน้าร้านกาแฟ', $otherTripPoint->fresh()->meeting_spot);
        $this->assertNull($pastPoint->fresh()->meeting_spot);
    }

    public function test_booking_shows_each_viewer_their_own_points_guide(): void
    {
        $schedule = $this->schedule();
        $ownerPoint = $this->point($schedule, ['meeting_spot' => 'หน้า 7-Eleven']);
        $friendPoint = $this->point($schedule, [
            'pickup_location' => 'เซ็นทรัลรังสิต',
            'sort_order' => 2,
            'meeting_spot' => 'ประตู 4 ฝั่งโรงหนัง',
        ]);
        [$booking, $passengers] = $this->booking($schedule, $ownerPoint, 2);
        $passengers[1]->update(['pickup_point_id' => $friendPoint->id]);
        $friend = User::factory()->create();
        BookingMember::create([
            'booking_id' => $booking->id,
            'user_id' => $friend->id,
            'passenger_id' => $passengers[1]->id,
            'role' => BookingMember::ROLE_COMPANION,
            'status' => BookingMember::STATUS_ACTIVE,
            'invited_by' => $booking->user_id,
            'accepted_at' => now(),
        ]);

        $this->actingAs($booking->user, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}")
            ->assertOk()
            ->assertJsonPath('data.meeting_guide.landmark', 'หน้า 7-Eleven')
            ->assertJsonPath('data.pickup_point.meeting_guide.landmark', 'หน้า 7-Eleven');

        $this->actingAs($friend, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}")
            ->assertOk()
            ->assertJsonPath('data.meeting_guide.landmark', 'ประตู 4 ฝั่งโรงหนัง')
            ->assertJsonPath('data.meeting_guide.exact', false);
    }

    public function test_brief_page_and_chat_summary_show_the_spot(): void
    {
        $schedule = $this->schedule();
        $point = $this->point($schedule, [
            'meeting_spot' => 'หน้า 7-Eleven ข้างทางออก 3',
            'meeting_map_url' => '13.80, 100.55',
            'meeting_steps' => self::STEPS,
        ]);
        [$booking] = $this->booking($schedule, $point, 1);

        $this->get('/t/'.$booking->ensureBriefToken())
            ->assertOk()
            ->assertSee('หน้า 7-Eleven ข้างทางออก 3')
            ->assertSee('ออกจาก BTS ทางออก 3')
            ->assertSee('travelmode=walking', false);

        $text = app(TripFactsService::class)->roundSummaryText($schedule->fresh());
        $this->assertStringContainsString('รอตรง: หน้า 7-Eleven ข้างทางออก 3', $text);
    }

    public function test_reminder_goes_out_the_day_before_once_and_only_with_a_guide(): void
    {
        $tomorrow = $this->schedule(null, 1);
        $guided = $this->point($tomorrow, ['meeting_spot' => 'หน้า 7-Eleven', 'pickup_time' => '05:30']);
        $plain = $this->point($tomorrow, ['pickup_location' => 'จุดธรรมดา']);
        [$withGuide] = $this->booking($tomorrow, $guided, 1);
        [$withoutGuide] = $this->booking($tomorrow, $plain, 1);
        $later = $this->schedule(null, 4);
        [$notYet] = $this->booking($later, $this->point($later), 1);
        // ครบขั้นต่ำ — รอบที่ยังไม่ครบไม่ได้ข้อความเตรียมตัว
        TripSchedule::query()->update(['booked_seats' => 8]);

        app()->call([new SendMeetingSpotRemindersJob, 'handle']);
        app()->call([new SendMeetingSpotRemindersJob, 'handle']);

        $sent = SmartNotification::where('type', SendMeetingSpotRemindersJob::TYPE)->get();
        $this->assertCount(1, $sent);
        $this->assertSame($withGuide->user_id, $sent[0]->user_id);
        $this->assertSame('พรุ่งนี้รอรถตรงนี้ 📍', $sent[0]->title);
        $this->assertStringContainsString('เวลา 05:30 น.', $sent[0]->body);
        $this->assertStringContainsString('รอตรง หน้า 7-Eleven', $sent[0]->body);
        $this->assertStringContainsString('/t/', $sent[0]->data['web_url']);
        $this->assertSame('trip_day', $sent[0]->data['route']);
        $this->assertNotSame($withoutGuide->user_id, $sent[0]->user_id);
        $this->assertNotSame($notYet->user_id, $sent[0]->user_id);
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
            'title' => 'ทริปทดสอบจุดนัด',
            'slug' => 'meeting-guide-'.uniqid(),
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
