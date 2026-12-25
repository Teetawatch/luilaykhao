<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\BookingService;
use App\Services\WaitlistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * รอบที่แอดมินตั้งเป็น "ปิดรับจอง" ลูกค้าต้องจองไม่ได้ทุกทาง — รอบหายจากลิสต์อยู่แล้ว
 * แต่หน้าที่เปิดค้างไว้กับลิงก์ตรงเคยยังจองผ่าน
 */
class ClosedScheduleBookingTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = 'รอบนี้ปิดรับจองแล้ว กรุณาเลือกรอบอื่น';

    private function makeSchedule(array $overrides = []): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'ภูกระดึง', 'slug' => 'closed-'.uniqid(), 'type' => 'trekking', 'location' => 'เลย',
            'difficulty' => 'easy', 'duration_days' => 2, 'max_participants' => 20,
            'price_per_person' => 3000, 'status' => 'active',
        ]);

        return TripSchedule::create($overrides + [
            'trip_id' => $trip->id,
            'departure_date' => now('Asia/Bangkok')->addDays(30)->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDays(31)->toDateString(),
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'closed',
        ]);
    }

    private function book(TripSchedule $schedule, bool $skipPayment = false): Booking
    {
        return app(BookingService::class)->createBooking(
            userId: User::factory()->create()->id,
            scheduleId: $schedule->id,
            passengers: [['name' => 'ผู้เดินทาง', 'phone' => '0812345678']],
            verifySeatLocks: false,
            skipPayment: $skipPayment,
        );
    }

    public function test_a_customer_cannot_book_a_closed_round(): void
    {
        $schedule = $this->makeSchedule();

        try {
            $this->book($schedule);
            $this->fail('รอบที่ปิดรับจองต้องจองไม่ได้');
        } catch (\Exception $e) {
            $this->assertSame(self::MESSAGE, $e->getMessage());
        }
        $this->assertSame(0, Booking::count());

        $schedule->update(['status' => 'open']);
        $this->assertNotNull($this->book($schedule)->id);
    }

    public function test_staff_can_still_record_a_booking_on_a_closed_round(): void
    {
        $this->assertNotNull($this->book($this->makeSchedule(), skipPayment: true)->id);
    }

    public function test_seats_on_a_closed_round_cannot_be_locked(): void
    {
        $schedule = $this->makeSchedule();
        Sanctum::actingAs(User::factory()->create());

        $seats = $this->getJson("/api/v1/schedules/{$schedule->id}/seats")->assertOk()
            ->assertJsonPath('data.is_bookable_now', false)->json('data.seats');
        $this->postJson("/api/v1/schedules/{$schedule->id}/seats/lock", ['seat_ids' => [$seats[0]['id']]])
            ->assertStatus(422)->assertJsonPath('message', self::MESSAGE);
    }

    public function test_the_waitlist_of_a_closed_round_waits_until_it_reopens(): void
    {
        $schedule = $this->makeSchedule();
        $entry = WaitlistEntry::create([
            'user_id' => User::factory()->create()->id, 'schedule_id' => $schedule->id,
            'seat_count' => 1, 'priority' => 0, 'status' => 'waiting',
        ]);

        $this->assertSame(0, app(WaitlistService::class)->processSchedule($schedule->id));
        $this->assertSame('waiting', $entry->fresh()->status);

        // เปิดรับจองอีกครั้ง — ที่นั่งที่ว่างระหว่างปิดต้องถึงมือคนในคิวโดยไม่ต้องรอมีคนยกเลิก
        $schedule->update(['status' => 'open']);
        $this->assertSame('offered', $entry->fresh()->status);
    }

    public function test_nobody_can_join_the_waitlist_of_a_closed_round(): void
    {
        $this->expectExceptionMessage(self::MESSAGE);
        app(WaitlistService::class)->join(User::factory()->create()->id, $this->makeSchedule(['total_seats' => 0])->id);
    }
}
