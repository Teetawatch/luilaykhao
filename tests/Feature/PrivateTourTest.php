<?php

namespace Tests\Feature;

use App\Jobs\ReleasePrivateTourHoldsJob;
use App\Models\Booking;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\PrivateTourService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * ทัวร์ส่วนตัว — เลือกวัน เวลา จำนวนคน จองได้ทันที ราคาต่อคนตามขนาดกลุ่ม
 */
class PrivateTourTest extends TestCase
{
    use RefreshDatabase;

    private Trip $trip;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->trip = Trip::create([
            'title' => 'ทัวร์ครึ่งวันน้ำตกบัวตอง',
            'slug' => 'private-tour-'.uniqid(),
            'type' => 'day-tour',
            'location' => 'เชียงใหม่',
            'difficulty' => 'easy',
            'duration_days' => 1,
            'duration_hours_min' => 6,
            'duration_hours_max' => 8,
            'max_participants' => 10,
            'price_per_person' => 990,
            'status' => 'active',
            'private_enabled' => true,
            'private_price_tiers' => [
                ['min_people' => 4, 'price' => 1100],
                ['min_people' => 2, 'price' => 1500],
                ['min_people' => '', 'price' => 10],
            ],
            'private_max_people' => 8,
            'private_departure_times' => ['12:30', '05:30', '25:00'],
            'private_daily_limit' => 1,
            'private_min_days_ahead' => 2,
        ]);

        $this->date = now('Asia/Bangkok')->addDays(10)->toDateString();
    }

    private function hold(User $user, array $extra = [])
    {
        return $this->actingAs($user, 'sanctum')->postJson(
            "/api/v1/trips/{$this->trip->slug}/private-tour/hold",
            array_merge(['date' => $this->date, 'time' => '05:30', 'people' => 3], $extra),
        );
    }

    private function book(User $user, int $scheduleId, int $people)
    {
        $names = ['สมชาย ใจดี', 'สมศักดิ์ มีสุข', 'สมพงษ์ รักดี', 'สมหมาย ยิ้มแย้ม', 'สมบัติ ใจงาม'];
        $passengers = [];
        for ($i = 1; $i <= $people; $i++) {
            $passengers[] = [
                'title' => 'นาย',
                'name' => $names[$i - 1],
                'nickname' => 'ชาย',
                'id_card' => '123456789012'.$i,
                'phone' => '081234567'.$i,
                'blood_group' => 'O',
                'halal_food' => false,
                'emergency_contact' => 'แม่',
                'emergency_phone' => '0898765432',
            ];
        }

        return $this->actingAs($user, 'sanctum')->postJson('/api/v1/bookings', [
            'schedule_id' => $scheduleId,
            'passengers' => $passengers,
        ]);
    }

    public function test_private_tab_lists_only_trips_sold_as_private_tours(): void
    {
        // เปิดสวิตช์แต่ยังไม่ใส่ราคา = ขายแบบส่วนตัวไม่ได้ ต้องไม่ขึ้น
        Trip::create([
            'title' => 'ทริปเปิดสวิตช์ไม่มีราคา', 'slug' => 'half-set-'.uniqid(), 'type' => 'day-tour',
            'location' => 'เชียงใหม่', 'difficulty' => 'easy', 'duration_days' => 1, 'max_participants' => 10,
            'price_per_person' => 500, 'status' => 'active', 'private_enabled' => true,
        ]);
        Trip::create([
            'title' => 'ทริปธรรมดา', 'slug' => 'plain-'.uniqid(), 'type' => 'trekking',
            'location' => 'เชียงใหม่', 'difficulty' => 'easy', 'duration_days' => 2, 'max_participants' => 10,
            'price_per_person' => 2500, 'status' => 'active',
        ]);

        $this->getJson('/api/v1/trips?private=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->trip->id);
        $this->getJson('/api/v1/trips')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/trips/destinations')->assertOk()->assertJsonPath('data.private', 1);
    }

    public function test_tiers_and_times_are_cleaned_and_priced_by_group_size(): void
    {
        $this->assertSame([
            ['min_people' => 2, 'price' => 1500.0],
            ['min_people' => 4, 'price' => 1100.0],
        ], $this->trip->privatePriceTiers());
        $this->assertSame(['05:30', '12:30'], $this->trip->privateDepartureTimes());

        $this->assertNull($this->trip->privatePricePerPerson(1));
        $this->assertSame(1500.0, $this->trip->privatePricePerPerson(3));
        $this->assertSame(1100.0, $this->trip->privatePricePerPerson(8));
        $this->assertNull($this->trip->privatePricePerPerson(9));

        $this->getJson('/api/v1/trips/'.$this->trip->slug)
            ->assertOk()
            ->assertJsonPath('data.private_tour.min_people', 2)
            ->assertJsonPath('data.private_tour.max_people', 8)
            ->assertJsonPath('data.private_tour.times', ['05:30', '12:30'])
            ->assertJsonPath('data.private_tour.from_price', 1100);
    }

    public function test_hold_opens_a_private_round_with_the_group_price(): void
    {
        $user = User::factory()->create();

        $this->hold($user)
            ->assertOk()
            ->assertJsonPath('data.is_private', true)
            ->assertJsonPath('data.is_charter', true)
            ->assertJsonPath('data.total_seats', 3)
            ->assertJsonPath('data.return_time', '13:30')
            ->assertJsonPath('data.allows_seat_selection', false);

        $schedule = TripSchedule::firstOrFail();
        $this->assertSame($user->id, $schedule->private_user_id);
        $this->assertEquals(1500, (float) $schedule->price_override);
        $this->assertSame('05:30', $schedule->departs_at->format('H:i'));
        $this->assertNotNull($schedule->private_hold_until);

        // กดซ้ำ = รอบเดิม ปรับจำนวนคน/ราคา
        $this->hold($user, ['people' => 5])->assertOk()->assertJsonPath('data.total_seats', 5);
        $this->assertSame(1, TripSchedule::count());
        $this->assertEquals(1100, (float) TripSchedule::first()->price_override);

        // เปลี่ยนไปเวลาอื่น = คืนคิวเดิม
        $this->hold($user, ['time' => '12:30'])->assertOk();
        $this->assertSame(1, TripSchedule::count());
        $this->assertSame('12:30', TripSchedule::first()->departs_at->format('H:i'));
    }

    public function test_hold_rules(): void
    {
        $user = User::factory()->create();

        $this->hold($user, ['people' => 1])->assertStatus(422);
        $this->hold($user, ['people' => 9])->assertStatus(422);
        $this->hold($user, ['time' => '09:00'])->assertStatus(422);
        $this->hold($user, ['date' => now('Asia/Bangkok')->addDay()->toDateString()])->assertStatus(422);
        $this->assertSame(0, TripSchedule::count());

        $this->trip->update(['private_enabled' => false]);
        $this->hold($user)->assertStatus(422);
    }

    public function test_daily_limit_counts_holds_and_bookings(): void
    {
        $first = User::factory()->create();
        $this->hold($first)->assertOk();

        $this->hold(User::factory()->create())->assertStatus(422);
        $this->getJson("/api/v1/trips/{$this->trip->slug}/private-tour/availability?date={$this->date}")
            ->assertOk()
            ->assertJsonPath('data.bookable', false)
            ->assertJsonPath('data.slots.0.available', false);

        // คิวหมดเวลา → ว่างอีกครั้ง
        TripSchedule::query()->update(['private_hold_until' => now()->subMinute()]);
        $this->getJson("/api/v1/trips/{$this->trip->slug}/private-tour/availability?date={$this->date}")
            ->assertJsonPath('data.bookable', true);
        $this->hold(User::factory()->create())->assertOk();
    }

    public function test_only_the_owner_books_and_with_the_held_head_count(): void
    {
        $owner = User::factory()->create();
        $scheduleId = $this->hold($owner)->json('data.id');

        $this->book(User::factory()->create(), $scheduleId, 3)
            ->assertStatus(422)
            ->assertJsonPath('message', 'ทัวร์ส่วนตัวรอบนี้เป็นของลูกค้าท่านอื่น กรุณาเลือกวันและเวลาใหม่');
        $this->book($owner, $scheduleId, 2)
            ->assertStatus(422)
            ->assertJsonPath('message', 'ทัวร์ส่วนตัวนี้จองไว้ 3 คน กรุณากรอกผู้เดินทางให้ครบ 3 คน');
        $this->assertSame(0, Booking::count());

        $this->book($owner, $scheduleId, 3)->assertCreated();
        $booking = Booking::firstOrFail();
        $this->assertEquals(4500, (float) $booking->total_amount);
        $this->assertNull(TripSchedule::find($scheduleId)->private_hold_until);

        // มีการจองแล้ว: งานคืนคิวไม่แตะ และวันนั้นยังเต็ม
        (new ReleasePrivateTourHoldsJob)->handle(app(PrivateTourService::class));
        $this->assertNotNull(TripSchedule::find($scheduleId));
        $this->hold(User::factory()->create())->assertStatus(422);
    }

    public function test_private_rounds_are_hidden_from_public_lists(): void
    {
        $public = TripSchedule::create([
            'trip_id' => $this->trip->id,
            'departure_date' => $this->date,
            'return_date' => $this->date,
            'total_seats' => 10,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
        $this->hold(User::factory()->create())->assertOk();

        $ids = collect($this->getJson("/api/v1/trips/{$this->trip->slug}/schedules")->json('data'))->pluck('id');
        $this->assertSame([$public->id], $ids->all());

        $embedded = collect($this->getJson('/api/v1/trips/'.$this->trip->slug)->json('data.schedules'))->pluck('id');
        $this->assertSame([$public->id], $embedded->all());
    }

    public function test_cleanup_removes_expired_unbooked_holds(): void
    {
        $this->hold(User::factory()->create())->assertOk();
        TripSchedule::query()->update(['private_hold_until' => now()->subMinute()]);

        (new ReleasePrivateTourHoldsJob)->handle(app(PrivateTourService::class));

        $this->assertSame(0, TripSchedule::count());
    }
}
