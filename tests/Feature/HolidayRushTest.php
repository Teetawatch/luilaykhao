<?php

namespace Tests\Feature;

use App\Jobs\SendTripReminderNotificationsJob;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\PublicHoliday;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\HolidayRushService;
use App\Services\TripActivityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * "วันหยุดยาว รถอาจมารับช้า" — ป้ายบนใบจองและเตือนวันก่อนเดินทาง
 *
 * ปีใหม่ 2027: ศุกร์ 1 – อาทิตย์ 3 ม.ค. = หยุด 3 วัน ช่วงรถติด = พฤหัส 31 ธ.ค. (คืนก่อน)
 * ถึงเสาร์ 2 ม.ค. — อาทิตย์ 3 (วันสุดท้าย คนขับกลับเข้าเมือง) ไม่นับ
 */
class HolidayRushTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // 30 ธ.ค. 2026 10:00 เวลาไทย
        Carbon::setTestNow(Carbon::parse('2026-12-30 03:00:00', 'UTC'));
        $this->holiday('2027-01-01', 'วันขึ้นปีใหม่');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_it_covers_the_eve_through_the_day_before_the_last(): void
    {
        $rush = app(HolidayRushService::class);

        $this->assertNull($rush->forDate('2026-12-30'));
        $this->assertSame('2027-01-01', $rush->forDate('2026-12-31')['start']);
        $this->assertSame('วันขึ้นปีใหม่', $rush->forDate('2027-01-01')['name']);
        $this->assertSame(3, $rush->forDate('2027-01-02')['days']);
        $this->assertNull($rush->forDate('2027-01-03'));
        $this->assertNull($rush->forDate('2027-01-04'));
    }

    public function test_a_plain_weekend_is_not_a_long_weekend(): void
    {
        $rush = app(HolidayRushService::class);

        // ศุกร์ 8 / เสาร์ 9 ม.ค. 2027 — เสาร์อาทิตย์ธรรมดา
        $this->assertNull($rush->forDate('2027-01-08'));
        $this->assertNull($rush->forDate('2027-01-09'));
    }

    public function test_editing_the_holiday_table_shows_up_at_once(): void
    {
        $rush = app(HolidayRushService::class);
        // จันทร์ 11 ม.ค. ยังไม่ใช่วันหยุด → เสาร์ 9 เป็นเสาร์ธรรมดา
        $this->assertNull($rush->forDate('2027-01-09'));

        $this->holiday('2027-01-11', 'วันหยุดพิเศษ');

        $this->assertSame('2027-01-09', $rush->forDate('2027-01-09')['start']);
    }

    public function test_the_booking_carries_the_notice_in_the_viewers_language(): void
    {
        $booking = $this->bookOnto($this->schedule('2026-12-31'));

        $this->actingAs($booking->user)
            ->getJson("/api/v1/bookings/{$booking->booking_ref}")
            ->assertOk()
            ->assertJsonPath('data.holiday_rush.name', 'วันขึ้นปีใหม่')
            ->assertJsonPath('data.holiday_rush.delay_from', 15)
            ->assertJsonPath('data.holiday_rush.delay_to', 40);

        $this->actingAs($booking->user)
            ->withHeader('X-App-Language', 'en')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}")
            ->assertJsonPath('data.holiday_rush.name', 'New Year\'s Day');
    }

    public function test_an_ordinary_day_or_a_flight_carries_no_notice(): void
    {
        $ordinary = $this->bookOnto($this->schedule('2027-01-06'));
        $flight = $this->bookOnto($this->schedule('2026-12-31', transport: 'flight'));

        foreach ([$ordinary, $flight] as $booking) {
            $this->assertNull(
                $this->actingAs($booking->user)
                    ->getJson("/api/v1/bookings/{$booking->booking_ref}")
                    ->assertOk()
                    ->json('data.holiday_rush'),
            );
        }
    }

    public function test_the_day_before_reminder_warns_about_the_traffic(): void
    {
        $rushBooking = $this->bookOnto($this->schedule('2026-12-31'));

        (new SendTripReminderNotificationsJob)->handle();

        $push = SmartNotification::where('user_id', $rushBooking->user_id)->where('type', 'trip_reminder')->first();
        $this->assertNotNull($push);
        $this->assertStringContainsString('ช่วงวันหยุดยาว (วันขึ้นปีใหม่)', $push->body);
        $this->assertStringContainsString('15–40 นาที', $push->body);
        $this->assertTrue($push->data['holiday_rush']);
    }

    public function test_the_day_before_reminder_of_an_ordinary_day_stays_as_it_was(): void
    {
        // 31 ธ.ค. ตอนนี้คือวันพรุ่งนี้ — ย้ายนาฬิกาไปวันปกติแทน
        Carbon::setTestNow(Carbon::parse('2027-01-05 03:00:00', 'UTC'));
        $booking = $this->bookOnto($this->schedule('2027-01-06'));

        (new SendTripReminderNotificationsJob)->handle();

        $push = SmartNotification::where('user_id', $booking->user_id)->where('type', 'trip_reminder')->first();
        $this->assertNotNull($push);
        $this->assertStringNotContainsString('วันหยุดยาว', $push->body);
        $this->assertFalse($push->data['holiday_rush']);
    }

    public function test_the_trip_day_card_warns_before_the_van_shares_its_position(): void
    {
        // คืนก่อนปีใหม่ ตีสามเวลาไทย รถออกตีห้า ยังไม่มีพิกัดรถ = ขั้น "เตรียมตัว"
        Carbon::setTestNow(Carbon::parse('2026-12-30 20:00:00', 'UTC'));
        $schedule = $this->schedule('2026-12-31');
        $schedule->update(['departs_at' => '2026-12-31 05:00:00']);
        $booking = $this->bookOnto($schedule);
        BookingPassenger::create(['booking_id' => $booking->id, 'name' => 'ผู้โดยสาร', 'phone' => '0800000000']);

        $state = app(TripActivityService::class)->stateFor($booking->fresh(), $booking->user_id);

        $this->assertSame('preparing', $state['stage']);
        $this->assertStringEndsWith('· หยุดยาว รถอาจช้า 15–40 นาที', $state['detail']);
        $this->assertNull($state['late_minutes']);
    }

    private function holiday(string $date, string $name): PublicHoliday
    {
        return PublicHoliday::create([
            'date' => $date,
            'name' => $name,
            'name_en' => $name === 'วันขึ้นปีใหม่' ? 'New Year\'s Day' : 'Special holiday',
            'source' => PublicHoliday::SOURCE_MANUAL,
            'is_active' => true,
        ]);
    }

    private function schedule(string $departureDate, string $transport = 'van'): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'ภูกระดึง', 'slug' => 'rush-'.uniqid(), 'type' => 'trekking',
            'location' => 'เลย', 'difficulty' => 'medium', 'duration_days' => 2,
            'max_participants' => 12, 'price_per_person' => 3200, 'status' => 'active',
        ]);

        return TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => $departureDate,
            'return_date' => $departureDate,
            // ครบขั้นต่ำ — รอบที่ยังไม่ครบถูกระงับข้อความเตือน (ดู UnderfilledTravelHoldTest)
            'total_seats' => 12, 'booked_seats' => 8,
            'transport_type' => $transport, 'status' => 'open',
        ]);
    }

    private function bookOnto(TripSchedule $schedule): Booking
    {
        return Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => User::factory()->create()->id,
            'schedule_id' => $schedule->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'confirmed',
            'total_amount' => 3200,
        ]);
    }
}
