<?php

namespace Tests\Feature;

use App\Mail\PassportInfoNeededMail;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * "กรอกทีหลัง" — คนที่จำเลขพาสปอร์ตไม่ได้หรือไม่ได้พกเล่มมา จองทริปต่างประเทศ
 * ไปก่อนได้ แล้วตามเก็บด้วยระบบเดิม (อีเมลตอนจอง + /booking-passport/ + แอป)
 */
class PassportLaterTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchedule(array $tripOverrides = []): TripSchedule
    {
        $trip = Trip::create(array_merge([
            'title' => 'เทรกกิ้ง ABC เนปาล',
            'slug' => 'abc-nepal-'.uniqid(),
            'type' => 'trekking',
            'location' => 'Pokhara',
            'destination_type' => 'international',
            'country_code' => 'NP',
            'difficulty' => 'hard',
            'duration_days' => 10,
            'max_participants' => 12,
            'price_per_person' => 55000,
            'status' => 'active',
        ], $tripOverrides));

        return TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now('Asia/Bangkok')->addMonths(3)->toDateString(),
            'return_date' => now('Asia/Bangkok')->addMonths(3)->addDays(10)->toDateString(),
            'total_seats' => 12,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
    }

    private function passenger(array $overrides = []): array
    {
        return array_merge([
            'title' => 'นาย',
            'name' => 'สมชาย ใจดี',
            'nickname' => 'ชาย',
            'id_card' => '1234567890123',
            'name_en' => 'SOMCHAI JAIDEE',
            'passport_no' => null,
            'passport_expires_at' => null,
            'passport_later' => true,
            'phone' => '0810000000',
            'blood_group' => 'A',
            'halal_food' => false,
            'emergency_contact' => 'สมหญิง',
            'emergency_phone' => '0820000000',
        ], $overrides);
    }

    private function book(TripSchedule $schedule, array $passenger)
    {
        return $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/v1/bookings', [
                'schedule_id' => $schedule->id,
                'passengers' => [$passenger],
            ]);
    }

    public function test_a_traveller_can_book_now_and_add_the_passport_later(): void
    {
        Mail::fake();
        $schedule = $this->makeSchedule();

        $this->book($schedule, $this->passenger())
            ->assertCreated()
            ->assertJsonPath('data.needs_passport_info', true);

        $booking = $schedule->bookings()->first();
        $passenger = $booking->passengers()->first();
        $this->assertSame('SOMCHAI JAIDEE', $passenger->name_en);
        $this->assertNull($passenger->passport_no);
        $this->assertNull($passenger->passport_expires_at);

        // ตามเก็บด้วยระบบเดิม — อีเมลพร้อมลิงก์ /booking-passport/ ออกตอนจอง
        $this->assertTrue($booking->fresh()->needsPassportInfo());
        Mail::assertQueued(PassportInfoNeededMail::class);
    }

    public function test_half_typed_passport_details_are_dropped_not_rejected(): void
    {
        $schedule = $this->makeSchedule();

        // พิมพ์ค้างไว้ครึ่งเดียวแล้วกด "กรอกทีหลัง" — ไม่ใช่ error และไม่หลุดลงใบจอง
        $this->book($schedule, $this->passenger([
            'passport_no' => 'AA1',
            'passport_expires_at' => now('Asia/Bangkok')->addMonth()->toDateString(),
        ]))->assertCreated();

        $passenger = $schedule->bookings()->first()->passengers()->first();
        $this->assertNull($passenger->passport_no);
        $this->assertNull($passenger->passport_expires_at);
    }

    public function test_the_english_name_is_still_asked_at_booking(): void
    {
        $this->book($this->makeSchedule(), $this->passenger(['name_en' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['passengers.0.name_en']);
    }

    public function test_without_the_choice_the_passport_is_still_required(): void
    {
        $schedule = $this->makeSchedule();

        $this->book($schedule, $this->passenger(['passport_later' => false]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['passengers.0.passport_no', 'passengers.0.passport_expires_at']);

        $this->book($schedule, array_diff_key($this->passenger(), ['passport_later' => true]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['passengers.0.passport_no', 'passengers.0.passport_expires_at']);
    }

    public function test_a_filled_passport_without_the_choice_is_kept(): void
    {
        $schedule = $this->makeSchedule();

        $this->book($schedule, $this->passenger([
            'passport_later' => false,
            'passport_no' => 'AA1234567',
            'passport_expires_at' => now('Asia/Bangkok')->addYears(3)->toDateString(),
        ]))->assertCreated()->assertJsonPath('data.needs_passport_info', false);

        $this->assertSame('AA1234567', $schedule->bookings()->first()->passengers()->first()->passport_no);
    }

    public function test_one_traveller_can_defer_while_another_fills_in_now(): void
    {
        $schedule = $this->makeSchedule();

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/v1/bookings', [
                'schedule_id' => $schedule->id,
                'passengers' => [
                    $this->passenger(['passport_later' => false, 'passport_no' => 'AA1234567',
                        'passport_expires_at' => now('Asia/Bangkok')->addYears(3)->toDateString()]),
                    $this->passenger(['name' => 'สมหญิง ใจดี', 'title' => 'นางสาว', 'name_en' => 'SOMYING JAIDEE',
                        'id_card' => '1234567890124', 'phone' => '0810000001']),
                ],
            ])
            ->assertCreated();

        $missing = $schedule->bookings()->first()->passengersMissingPassport();
        $this->assertSame(['สมหญิง ใจดี'], $missing->pluck('name')->all());
    }

    public function test_a_foreigner_on_a_domestic_trip_still_gives_the_passport_for_insurance(): void
    {
        $schedule = $this->makeSchedule(['destination_type' => 'domestic', 'country_code' => null]);

        $this->book($schedule, $this->passenger([
            'nationality' => 'US',
            'id_card' => null,
            'phone' => '+14155550100',
            'emergency_phone' => '+14155550101',
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['passengers.0.passport_no']);
    }

    public function test_a_border_pass_trip_lets_a_passport_holder_defer_too(): void
    {
        $schedule = $this->makeSchedule([
            'country_code' => 'LA',
            'travel_document_mode' => Trip::DOCS_PASSPORT_OR_BORDER_PASS,
        ]);

        $this->book($schedule, $this->passenger(['travel_document' => Trip::DOC_PASSPORT]))
            ->assertCreated()
            ->assertJsonPath('data.needs_passport_info', true);

        $this->assertSame(Trip::DOC_PASSPORT, $schedule->bookings()->first()->passengers()->first()->travel_document);
    }
}
