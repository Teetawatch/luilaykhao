<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * เน็ตหลุดหลังเซิร์ฟเวอร์สร้างใบจองแล้ว ลูกค้าเห็นแค่ "เชื่อมต่อไม่ได้" แล้วกดใหม่ —
 * คำขอเดิม (client_request_id เดิม) ต้องได้ใบเดิม ไม่ใช่ใบที่สอง
 */
class BookingRequestIdTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'req_0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function makeSchedule(): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'Request Id Trip', 'slug' => 'request-id-'.uniqid(), 'type' => 'trekking',
            'location' => 'Khao Yai', 'difficulty' => 'easy', 'duration_days' => 1,
            'max_participants' => 10, 'price_per_person' => 1500, 'status' => 'active',
        ]);

        return TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now()->addMonth()->toDateString(),
            'return_date' => now()->addMonth()->toDateString(),
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
        ]);
    }

    private function book(User $user, TripSchedule $schedule, ?string $key = self::KEY): TestResponse
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/v1/bookings', array_filter([
            'schedule_id' => $schedule->id,
            'client_request_id' => $key,
            'passengers' => [[
                'title' => 'นาย', 'name' => 'ผู้เดินทาง หนึ่ง', 'nickname' => 'หนึ่ง',
                'id_card' => '1234567890121', 'phone' => '0812345678', 'blood_group' => 'O',
                'halal_food' => false, 'emergency_contact' => 'แม่', 'emergency_phone' => '0898765432',
            ]],
        ], fn ($value) => $value !== null));
    }

    public function test_sending_the_same_request_twice_returns_one_booking(): void
    {
        $user = User::factory()->create();
        $schedule = $this->makeSchedule();

        $first = $this->book($user, $schedule)->assertStatus(201);
        $second = $this->book($user, $schedule)->assertOk();

        $this->assertSame($first->json('data.booking_ref'), $second->json('data.booking_ref'));
        $this->assertCount(1, $second->json('data.passengers'));
        $this->assertSame(1, Booking::count());
        $this->assertStringNotContainsString(self::KEY, $second->getContent());
    }

    public function test_a_new_request_or_no_id_still_creates_another_booking(): void
    {
        $user = User::factory()->create();
        $schedule = $this->makeSchedule();

        $this->book($user, $schedule)->assertStatus(201);
        $this->book($user, $schedule, 'req_another_0123456789')->assertStatus(201);
        $this->book($user, $schedule, null)->assertStatus(201);
        $this->book($user, $schedule, null)->assertStatus(201);

        $this->assertSame(4, Booking::count());
    }

    public function test_two_people_with_the_same_id_never_see_each_others_booking(): void
    {
        $schedule = $this->makeSchedule();
        $a = $this->book(User::factory()->create(), $schedule)->assertStatus(201);
        $b = $this->book(User::factory()->create(), $schedule)->assertStatus(201);

        $this->assertNotSame($a->json('data.booking_ref'), $b->json('data.booking_ref'));
    }

    public function test_resending_after_the_booking_was_cancelled_books_again(): void
    {
        $user = User::factory()->create();
        $schedule = $this->makeSchedule();

        $first = $this->book($user, $schedule)->assertStatus(201)->json('data.booking_ref');
        Booking::where('booking_ref', $first)->firstOrFail()->update(['status' => 'cancelled', 'cancelled_at' => now()]);

        $second = $this->book($user, $schedule)->assertStatus(201)->json('data.booking_ref');

        $this->assertNotSame($first, $second);
    }

    public function test_the_app_can_ask_whether_an_unanswered_request_became_a_booking(): void
    {
        $user = User::factory()->create();
        $url = '/api/v1/bookings/requests/'.self::KEY;

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($user, 'sanctum')->getJson($url)->assertOk()->assertJsonPath('data.booking', null);

        $ref = $this->book($user, $this->makeSchedule())->assertStatus(201)->json('data.booking_ref');
        $this->actingAs($user, 'sanctum')->getJson($url)->assertOk()->assertJsonPath('data.booking.booking_ref', $ref);
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson($url)->assertOk()->assertJsonPath('data.booking', null);

        Booking::where('booking_ref', $ref)->firstOrFail()->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $this->actingAs($user, 'sanctum')->getJson($url)->assertOk()->assertJsonPath('data.booking', null);
    }

    public function test_a_cancelled_round_is_refused_and_the_failed_attempt_does_not_burn_the_id(): void
    {
        $user = User::factory()->create();
        $schedule = $this->makeSchedule();
        $schedule->update(['status' => 'cancelled']);
        $this->book($user, $schedule)->assertStatus(422);

        $schedule->update(['status' => 'open']);
        $this->book($user, $schedule)->assertStatus(201);
    }

    public function test_the_lock_is_released_so_the_next_request_does_not_wait(): void
    {
        $user = User::factory()->create();
        $this->book($user, $this->makeSchedule())->assertStatus(201);

        $this->assertTrue(Cache::lock("booking-create:{$user->id}:".self::KEY, 5)->get());
    }
}
