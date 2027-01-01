<?php

namespace Tests\Concerns;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

/**
 * รอบบินไปญี่ปุ่น 10–14 มี.ค. 2027 — ออก 08:00 เวลาไทย ถึง 16:00 เวลาโตเกียว
 * ขากลับออก 17:00 เวลาโตเกียว (15:00 เวลาไทย) ถึง 21:30 เวลาไทย
 */
trait FlightTripFixtures
{
    protected Trip $trip;

    protected TripSchedule $schedule;

    protected User $owner;

    protected Booking $booking;

    protected BookingPassenger $traveller;

    protected function setUpFlightTrip(string $now = '2027-02-01 09:00'): void
    {
        foreach (['admin', 'operator', 'staff', 'finance'] as $role) {
            Role::findOrCreate($role);
        }

        $this->travelToThai($now);

        $this->trip = Trip::create([
            'title' => 'ฟูจิ', 'slug' => 'fuji-'.uniqid(), 'type' => 'trekking', 'location' => 'Fujinomiya',
            'destination_type' => 'international', 'country_code' => 'JP', 'difficulty' => 'medium',
            'duration_days' => 5, 'max_participants' => 10, 'price_per_person' => 45000, 'status' => 'active',
        ]);
        $this->schedule = TripSchedule::create([
            'trip_id' => $this->trip->id, 'departure_date' => '2027-03-10', 'return_date' => '2027-03-14',
            'departs_at' => '2027-03-10 08:00:00', 'meeting_time' => '05:00', 'meeting_point' => 'ประตู 4',
            'total_seats' => 10, 'booked_seats' => 1, 'status' => 'open', 'transport_type' => 'flight',
            'flights' => [
                ['direction' => 'outbound', 'airline' => 'Thai', 'flight_no' => 'TG676', 'from' => 'BKK', 'to' => 'NRT',
                    'depart_at' => '2027-03-10 08:00', 'arrive_at' => '2027-03-10 16:00'],
                ['direction' => 'return', 'airline' => 'Thai', 'flight_no' => 'TG677', 'from' => 'NRT', 'to' => 'BKK',
                    'depart_at' => '2027-03-14 17:00', 'arrive_at' => '2027-03-14 21:30'],
            ],
        ]);

        $this->owner = User::factory()->create();
        $this->booking = Booking::create([
            'booking_ref' => Booking::generateRef(), 'user_id' => $this->owner->id, 'schedule_id' => $this->schedule->id,
            'qr_code' => Booking::generateQrCode(), 'status' => 'confirmed', 'payment_type' => 'full',
            'total_amount' => 45000, 'paid_amount' => 45000,
        ]);
        $this->traveller = $this->travellerNamed('สมชาย ใจดี', 'SOMCHAI JAIDEE');
    }

    /** หน้าเอกสารและเที่ยวบินแนบเรทเงินไปด้วย — เทสต์ต้องไม่ออกเน็ตไปถามเอง */
    protected function fakeCurrencyRates(): void
    {
        Http::fake(['open.er-api.com/*' => Http::response([
            'result' => 'success', 'time_last_update_unix' => now()->timestamp, 'rates' => ['THB' => 1, 'JPY' => 4.0],
        ])]);
    }

    protected function travellerNamed(string $name, ?string $nameEn = null): BookingPassenger
    {
        return BookingPassenger::create([
            'booking_id' => $this->booking->id, 'name' => $name, 'name_en' => $nameEn,
            'nationality' => 'ไทย', 'phone' => '0800000000',
        ]);
    }

    protected function travelToThai(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Bangkok'));
    }

    protected function team(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    protected function legId(string $direction = 'outbound', int $index = 0): string
    {
        return $this->schedule->fresh()->flightLegs()[$direction][$index]['id'];
    }
}
