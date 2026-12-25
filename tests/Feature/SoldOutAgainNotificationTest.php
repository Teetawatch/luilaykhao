<?php

namespace Tests\Feature;

use App\Jobs\SendBroadcastNotificationJob;
use App\Models\BroadcastDispatch;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\BroadcastNotificationService;
use App\Services\ScheduleSeatNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-12-25: รอบที่เคยเต็ม → มีคนยกเลิก → กลับมาเต็มอีกครั้ง ไม่มี push "เต็มแล้ว"
 * เพราะคีย์กันซ้ำ sold_out:{id} ถูกใช้ไปแล้วตลอดกาล
 */
class SoldOutAgainNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin');
        Role::findOrCreate('operator');
        Queue::fake();
        $this->at('2026-12-25 14:00');
    }

    private function at(string $bangkok): void
    {
        $this->travelTo(CarbonImmutable::parse($bangkok, BroadcastNotificationService::TIMEZONE)->utc());
    }

    private function schedule(int $booked): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'น่าน Countdown', 'slug' => 'nan-'.uniqid(), 'type' => 'trekking',
            'location' => 'น่าน', 'difficulty' => 'medium', 'duration_days' => 3,
            'max_participants' => 9, 'price_per_person' => 4990, 'status' => 'active',
        ]);

        return TripSchedule::create([
            'trip_id' => $trip->id, 'departure_date' => '2027-01-20', 'return_date' => '2027-01-22',
            'total_seats' => 9, 'booked_seats' => $booked, 'transport_type' => 'van', 'status' => 'open',
        ]);
    }

    /** แถวประกาศ "เต็มแล้ว" ที่สร้างไว้ก่อนหน้า (created_at เป็นค่าที่ฐานข้อมูลเติมเอง จึงต้องตั้งตรง ๆ) */
    private function announcedAt(TripSchedule $schedule, string $bangkok): BroadcastDispatch
    {
        $dispatch = BroadcastDispatch::create([
            'event_type' => 'sold_out', 'dedupe_key' => "sold_out:{$schedule->id}",
            'title' => 'ที่นั่งเต็มแล้ว', 'body' => 'x', 'audience' => BroadcastDispatch::AUDIENCE_ALL,
        ]);
        $dispatch->forceFill([
            'created_at' => CarbonImmutable::parse($bangkok, BroadcastNotificationService::TIMEZONE)->utc(),
        ])->save();

        return $dispatch;
    }

    private function free(TripSchedule $schedule): void
    {
        $schedule->update(['booked_seats' => 8]);
        app(ScheduleSeatNotifier::class)->seatsFreed($schedule->id, 9, 8);
    }

    private function fill(TripSchedule $schedule): void
    {
        $schedule->update(['booked_seats' => 9]);
        app(ScheduleSeatNotifier::class)->seatsIncreased($schedule->id, 8, 9);
    }

    private function assertSoldOutPushes(int $times): void
    {
        $this->assertCount($times, Queue::pushed(
            SendBroadcastNotificationJob::class,
            fn ($job) => $job->type === 'sold_out',
        ));
    }

    public function test_a_round_that_fills_again_on_a_later_day_is_announced_again(): void
    {
        $schedule = $this->schedule(booked: 9);
        $first = $this->announcedAt($schedule, '2026-12-24 20:57');

        $this->free($schedule);
        $this->fill($schedule);

        $this->assertSoldOutPushes(1);
        // ประวัติครั้งแรกยังอยู่ (หน้าประกาศของแอดมินและจำนวนคนอ่านผูกกับแถวนี้)
        $this->assertNotNull($first->fresh());
        $this->assertSame(2, BroadcastDispatch::where('event_type', 'sold_out')->count());
    }

    public function test_it_is_announced_at_most_once_a_day(): void
    {
        $schedule = $this->schedule(booked: 9);
        $this->announcedAt($schedule, '2026-12-25 09:00');

        $this->free($schedule);
        $this->fill($schedule);

        $this->assertSoldOutPushes(0);
    }

    public function test_a_push_held_overnight_counts_on_the_day_it_was_delivered(): void
    {
        $schedule = $this->schedule(booked: 9);
        $this->announcedAt($schedule, '2026-12-24 22:00'); // ส่งถึงลูกค้าจริง 25 ธ.ค. 08:00

        $this->free($schedule);
        $this->fill($schedule);

        $this->assertSoldOutPushes(0);
    }

    public function test_people_on_the_waitlist_do_not_block_the_next_announcement(): void
    {
        $schedule = $this->schedule(booked: 9);
        $this->announcedAt($schedule, '2026-12-24 20:57');
        WaitlistEntry::create([
            'schedule_id' => $schedule->id, 'user_id' => User::factory()->create()->id,
            'seat_count' => 1, 'status' => 'waiting',
        ]);

        $this->free($schedule);
        $this->fill($schedule);

        $this->assertSoldOutPushes(1);
    }

    public function test_the_sweep_reopens_a_round_freed_on_the_day_it_was_announced(): void
    {
        $schedule = $this->schedule(booked: 9);
        $this->announcedAt($schedule, '2026-12-25 09:00');
        $this->free($schedule); // วันเดียวกับที่ประกาศ — ยังไม่คืนคีย์

        $this->at('2026-12-26 10:00');
        app(BroadcastNotificationService::class)->sweepLowSeats();
        $this->fill($schedule);

        $this->assertSoldOutPushes(1);
    }

    public function test_a_round_that_stays_full_is_not_announced_again_by_the_sweep(): void
    {
        $schedule = $this->schedule(booked: 9);
        $this->announcedAt($schedule, '2026-12-20 12:00');

        app(BroadcastNotificationService::class)->sweepLowSeats();

        $this->assertSoldOutPushes(0);
        $this->assertSame(1, BroadcastDispatch::where('event_type', 'sold_out')->count());
    }

    public function test_a_held_push_dropped_because_seats_opened_up_can_fire_when_it_fills_again(): void
    {
        $schedule = $this->schedule(booked: 8); // ว่างแล้วตอนถึงเวลาส่ง 08:00
        $dispatch = $this->announcedAt($schedule, '2026-12-24 22:00');
        (new SendBroadcastNotificationJob('sold_out', 'ที่นั่งเต็มแล้ว', 'x', [
            'schedule_id' => $schedule->id,
        ], $dispatch->id))->handle();
        $this->assertSame(0, $dispatch->fresh()->recipients_count);

        $this->fill($schedule);

        $this->assertSoldOutPushes(1);
    }

    public function test_a_push_dropped_while_the_round_is_still_full_is_not_recreated_by_the_sweep(): void
    {
        $schedule = $this->schedule(booked: 9);
        $dispatch = $this->announcedAt($schedule, '2026-12-24 22:00');
        $schedule->trip->update(['status' => 'inactive']); // ปิดขายทริประหว่างรอ 08:00

        (new SendBroadcastNotificationJob('sold_out', 'ที่นั่งเต็มแล้ว', 'x', [
            'schedule_id' => $schedule->id,
        ], $dispatch->id))->handle();
        app(BroadcastNotificationService::class)->sweepLowSeats();

        $this->assertSame(1, BroadcastDispatch::where('event_type', 'sold_out')->count());
    }
}
