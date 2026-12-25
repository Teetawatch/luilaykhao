<?php

namespace Tests\Concerns;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\BookingPassenger;
use App\Models\BookingSeat;
use App\Models\LiveActivity;
use App\Models\SchedulePickupPoint;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\TripActivityService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Redis;

/**
 * ใบจองสองที่นั่งของการ์ดวันเดินทาง — เจ้าของนั่ง A1 เพื่อนที่ผูกที่นั่งไว้นั่ง A2
 * ขึ้นจุดเดียวกันเวลา 20:00 นาฬิกาหยุดอยู่ที่ 18:00 น. ของวันเดินทาง
 */
trait TripActivityFixtures
{
    protected User $owner;

    protected User $friend;

    protected Trip $trip;

    protected TripSchedule $schedule;

    protected SchedulePickupPoint $point;

    protected Booking $booking;

    protected BookingPassenger $ownerSeat;

    protected BookingPassenger $friendSeat;

    protected function setUpTripActivity(string $place = 'หมอชิต'): void
    {
        $this->travelToThai('2026-09-05 18:00');

        $this->trip = Trip::create([
            'title' => 'Khao Chang Phueak', 'slug' => 'card-'.uniqid(), 'type' => 'trekking',
            'location' => 'กาญจนบุรี', 'difficulty' => 'easy', 'duration_days' => 3,
            'max_participants' => 10, 'price_per_person' => 2500, 'status' => 'active',
        ]);

        $this->schedule = TripSchedule::create([
            'trip_id' => $this->trip->id,
            'departure_date' => '2026-09-05',
            'departs_at' => '2026-09-05 20:00:00',
            'return_date' => '2026-09-07',
            'total_seats' => 10, 'booked_seats' => 2, 'status' => 'open',
            'transport_type' => 'van',
        ]);

        $this->point = SchedulePickupPoint::create([
            'schedule_id' => $this->schedule->id,
            'region' => 'central', 'region_label' => 'Central', 'price' => 2500,
            'pickup_location' => $place, 'pickup_time' => '20:00',
            'latitude' => 13.8020, 'longitude' => 100.5530, 'sort_order' => 1,
        ]);

        $this->owner = User::factory()->create();
        $this->friend = User::factory()->create();

        $this->booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $this->owner->id,
            'schedule_id' => $this->schedule->id,
            'pickup_point_id' => $this->point->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'confirmed', 'total_amount' => 5000, 'paid_amount' => 5000,
        ]);

        $this->ownerSeat = $this->passenger('สมชาย ใจดี');
        $this->friendSeat = $this->passenger('สมหญิง ใจงาม');
        $this->seat('A1', 'สมชาย ใจดี');
        $this->seat('A2', 'สมหญิง ใจงาม');

        BookingMember::create([
            'booking_id' => $this->booking->id, 'user_id' => $this->friend->id,
            'passenger_id' => $this->friendSeat->id, 'status' => BookingMember::STATUS_ACTIVE,
        ]);
    }

    protected function travelToThai(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Bangkok'));
    }

    protected function passenger(string $name): BookingPassenger
    {
        return BookingPassenger::create([
            'booking_id' => $this->booking->id, 'name' => $name, 'phone' => '0800000000',
        ]);
    }

    protected function seat(string $seatId, ?string $name): BookingSeat
    {
        return BookingSeat::create([
            'booking_id' => $this->booking->id, 'schedule_id' => $this->schedule->id,
            'seat_id' => $seatId, 'passenger_name' => $name,
        ]);
    }

    /** รถของรอบนี้ — ค่าตั้งต้นไม่มีทะเบียน/สี/รุ่น เหมือนรถที่แอดมินยังกรอกไม่ครบ */
    protected function vehicle(array $attributes = []): Vehicle
    {
        $vehicle = Vehicle::create([
            'name' => 'VIP Van', 'type' => 'van', 'capacity' => 12, 'status' => 'active',
            'license_plate' => '', ...$attributes,
        ]);
        $this->schedule->update(['vehicle_id' => $vehicle->id]);

        return $vehicle;
    }

    protected function vanAt(float $lat, float $lng, float $speed = 40): void
    {
        Redis::shouldReceive('get')->andReturnUsing(fn () => json_encode([
            'latitude' => $lat, 'longitude' => $lng, 'speed' => $speed,
            'recorded_at' => now()->toIso8601String(),
        ]));
    }

    protected function checkIn(string $thaiTime): void
    {
        $at = Carbon::parse($thaiTime, 'Asia/Bangkok')->utc();
        BookingPassenger::where('booking_id', $this->booking->id)->update(['checked_in_at' => $at]);
        $this->booking->update(['checked_in' => true, 'checked_in_at' => $at]);
    }

    protected function freshBooking(): Booking
    {
        return $this->booking->fresh(app(TripActivityService::class)->relations());
    }

    protected function card(User $user, string $token = 'card'): LiveActivity
    {
        return LiveActivity::create([
            'user_id' => $user->id, 'booking_id' => $this->booking->id,
            'schedule_id' => $this->schedule->id, 'platform' => 'ios',
            'push_token' => $token, 'started_at' => now(),
        ]);
    }
}
