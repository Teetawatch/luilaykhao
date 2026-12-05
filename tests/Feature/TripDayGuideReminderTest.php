<?php

namespace Tests\Feature;

use App\Jobs\SendMeetingSpotRemindersJob;
use App\Jobs\SendTripDayGuideRemindersJob;
use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\BookingPassenger;
use App\Models\FcmToken;
use App\Models\SchedulePickupPoint;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\NotificationPreferenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * "พรุ่งนี้เดินทางแล้ว" — คืนก่อนวันนัด แจ้งเตือนที่เปิดคู่มือวันเดินทางในแอป
 */
class TripDayGuideReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_app_users_get_one_guide_push_with_their_own_time_and_spot(): void
    {
        $schedule = $this->schedule(1);
        $point = $this->point($schedule, [
            'pickup_time' => '06:30',
            'meeting_spot' => 'หน้า 7-Eleven',
        ]);
        [$booking] = $this->booking($schedule, $point);
        $this->giveApp($booking->user);

        $this->runJob();
        $this->runJob();

        $sent = SmartNotification::where('type', SendTripDayGuideRemindersJob::TYPE)->get();
        $this->assertCount(1, $sent);
        $this->assertSame($booking->user_id, $sent[0]->user_id);
        $this->assertSame(SendTripDayGuideRemindersJob::TITLE, $sent[0]->title);
        $this->assertStringContainsString('รถมารับ 06:30 น. ที่ BTS หมอชิต (รอตรง หน้า 7-Eleven)', $sent[0]->body);
        $this->assertSame('trip_day_guide', $sent[0]->data['route']);
        $this->assertSame($booking->booking_ref, $sent[0]->data['booking_ref']);
    }

    public function test_app_users_get_both_messages_and_people_without_the_app_get_the_meeting_spot_one(): void
    {
        $schedule = $this->schedule(1);
        $point = $this->point($schedule, ['pickup_time' => '06:30', 'meeting_spot' => 'หน้า 7-Eleven']);
        [$withApp] = $this->booking($schedule, $point);
        [$withoutApp] = $this->booking($schedule, $point);
        $this->giveApp($withApp->user);

        $this->runJob();
        app()->call([new SendMeetingSpotRemindersJob, 'handle']);

        // มีแอป: ได้ทั้งคู่มือวันเดินทางและ "รอรถตรงนี้"
        $this->assertEqualsCanonicalizing(
            [SendTripDayGuideRemindersJob::TYPE, SendMeetingSpotRemindersJob::TYPE],
            SmartNotification::where('user_id', $withApp->user_id)->pluck('type')->all(),
        );
        // ไม่มีแอป: ไม่ได้คู่มือ (เปิดไม่ได้) ได้ข้อความจุดรอรถเดิม (ไปทาง LINE)
        $this->assertSame(
            [SendMeetingSpotRemindersJob::TYPE],
            SmartNotification::where('user_id', $withoutApp->user_id)->pluck('type')->all(),
        );
    }

    public function test_only_rounds_that_meet_tomorrow(): void
    {
        $today = $this->schedule(0);
        $later = $this->schedule(3);
        foreach ([$today, $later] as $schedule) {
            [$booking] = $this->booking($schedule, $this->point($schedule));
            $this->giveApp($booking->user);
        }

        $this->runJob();

        $this->assertSame(0, SmartNotification::where('type', SendTripDayGuideRemindersJob::TYPE)->count());
    }

    public function test_van_leaving_tomorrow_night_for_a_trip_the_day_after_counts_from_departure(): void
    {
        $schedule = $this->schedule(2, [
            'departs_at' => now('Asia/Bangkok')->addDay()->setTime(23, 30)->format('Y-m-d H:i:s'),
        ]);
        [$booking] = $this->booking($schedule, $this->point($schedule));
        $this->giveApp($booking->user);

        $this->runJob();

        $push = SmartNotification::where('type', SendTripDayGuideRemindersJob::TYPE)->sole();
        // จุดไม่มีเวลารับ — ใช้เวลารถออก
        $this->assertStringContainsString('รถมารับ 23:30 น.', $push->body);
    }

    public function test_flight_round_meets_at_the_airport_the_night_before_a_late_flight(): void
    {
        // ไฟลต์ 00:30 ของมะรืน นัดเจอ 21:30 ของพรุ่งนี้ — วันนัดคือพรุ่งนี้
        $schedule = $this->schedule(2, [
            'transport_type' => TripSchedule::TRANSPORT_FLIGHT,
            'departs_at' => now('Asia/Bangkok')->addDays(2)->setTime(0, 30)->format('Y-m-d H:i:s'),
            'meeting_time' => '21:30',
            'meeting_point' => 'สุวรรณภูมิ ชั้น 4 ประตู 4',
        ]);
        [$booking] = $this->booking($schedule, null);
        $this->giveApp($booking->user);

        $this->runJob();

        $push = SmartNotification::where('type', SendTripDayGuideRemindersJob::TYPE)->sole();
        $this->assertStringContainsString('นัดพบทีมงาน 21:30 น. ที่ สุวรรณภูมิ ชั้น 4 ประตู 4', $push->body);
    }

    public function test_join_trip_gets_its_own_wording(): void
    {
        $schedule = $this->schedule(1);
        [$booking] = $this->booking($schedule, null, ['is_join_trip' => true]);
        $this->giveApp($booking->user);

        $this->runJob();

        $push = SmartNotification::where('type', SendTripDayGuideRemindersJob::TYPE)->sole();
        $this->assertStringStartsWith('จอยทริปเดินทางไปเจอกลุ่มที่จุดนัดเอง', $push->body);
    }

    public function test_each_traveller_gets_their_own_point_and_not_going_seats_are_skipped(): void
    {
        $schedule = $this->schedule(1);
        $ownerPoint = $this->point($schedule, ['pickup_time' => '06:30']);
        $friendPoint = $this->point($schedule, [
            'pickup_location' => 'เซ็นทรัลรังสิต',
            'pickup_time' => '07:10',
            'sort_order' => 2,
        ]);
        [$booking, $passengers] = $this->booking($schedule, $ownerPoint, people: 3);
        $passengers[1]->update(['pickup_point_id' => $friendPoint->id]);
        $friend = $this->member($booking, $passengers[1]);
        $notGoing = $this->member($booking, $passengers[2]);
        $passengers[2]->forceFill(['not_going_at' => now()])->save();
        foreach ([$booking->user, $friend, $notGoing] as $user) {
            $this->giveApp($user);
        }

        $this->runJob();

        $bodies = SmartNotification::where('type', SendTripDayGuideRemindersJob::TYPE)
            ->pluck('body', 'user_id');
        $this->assertCount(2, $bodies);
        $this->assertStringContainsString('06:30 น. ที่ BTS หมอชิต', $bodies[$booking->user_id]);
        $this->assertStringContainsString('07:10 น. ที่ เซ็นทรัลรังสิต', $bodies[$friend->id]);
        $this->assertArrayNotHasKey($notGoing->id, $bodies->all());
    }

    public function test_underfilled_or_unconfirmed_rounds_get_nothing(): void
    {
        $schedule = $this->schedule(1, ['booked_seats' => 1]);
        [$booking] = $this->booking($schedule, $this->point($schedule));
        $this->giveApp($booking->user);
        $pending = $this->schedule(1);
        [$unpaid] = $this->booking($pending, $this->point($pending), status: 'pending');
        $this->giveApp($unpaid->user);

        $this->runJob();

        $this->assertSame(0, SmartNotification::where('type', SendTripDayGuideRemindersJob::TYPE)->count());
    }

    public function test_customers_can_mute_it_with_reminders(): void
    {
        $this->assertSame('reminder', NotificationPreferenceService::categoryOf(SendTripDayGuideRemindersJob::TYPE));
    }

    // ── fixtures ──

    private function runJob(): void
    {
        app()->call([new SendTripDayGuideRemindersJob, 'handle']);
    }

    private function schedule(int $inDays, array $attributes = []): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'ทริปทดสอบคู่มือวันเดินทาง',
            'slug' => 'trip-day-guide-'.uniqid(),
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
            // ครบขั้นต่ำ — รอบที่ยังไม่ครบไม่ได้ข้อความเตรียมตัว
            'booked_seats' => 8,
            'transport_type' => 'van',
            'status' => 'open',
            ...$attributes,
        ]);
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
    private function booking(
        TripSchedule $schedule,
        ?SchedulePickupPoint $point,
        array $attributes = [],
        int $people = 1,
        string $status = 'confirmed',
    ): array {
        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => User::factory()->create()->id,
            'schedule_id' => $schedule->id,
            'pickup_point_id' => $point?->id,
            'status' => $status,
            'qr_code' => Booking::generateQrCode(),
            'total_amount' => 1000 * $people,
            'paid_amount' => 1000 * $people,
            ...$attributes,
        ]);

        $passengers = collect(range(1, $people))->map(fn ($n) => BookingPassenger::create([
            'booking_id' => $booking->id,
            'name' => 'ผู้เดินทาง '.$n,
            'phone' => '0811111111',
            'pickup_point_id' => $point?->id,
        ]));

        return [$booking->fresh(['user', 'schedule']), $passengers];
    }

    private function member(Booking $booking, BookingPassenger $passenger): User
    {
        $user = User::factory()->create();
        BookingMember::create([
            'booking_id' => $booking->id,
            'user_id' => $user->id,
            'passenger_id' => $passenger->id,
            'role' => BookingMember::ROLE_COMPANION,
            'status' => BookingMember::STATUS_ACTIVE,
            'invited_by' => $booking->user_id,
            'accepted_at' => now(),
        ]);

        return $user;
    }

    private function giveApp(User $user): void
    {
        FcmToken::create([
            'user_id' => $user->id,
            'token' => 'token-'.$user->id,
            'platform' => 'ios',
            'is_active' => true,
        ]);
    }
}
