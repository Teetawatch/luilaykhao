<?php

namespace Tests\Feature;

use App\Models\WeatherForecast;
use App\Support\Countries;
use App\Support\TravelPacking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FlightTripFixtures;
use Tests\TestCase;

/** โหมดถึงแล้ว + ข้อมูลจัดกระเป๋าตามประเทศ */
class ArrivalModeTest extends TestCase
{
    use FlightTripFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFlightTrip();
        $this->fakeCurrencyRates();
    }

    private function arrival(): ?array
    {
        return $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/v1/bookings/{$this->booking->booking_ref}/travel")->assertOk()->json('data.arrival');
    }

    private function saveInfo(array $data): TestResponse
    {
        return $this->actingAs($this->team('admin'), 'sanctum')->putJson("/api/v1/admin/schedules/{$this->schedule->id}/travel-info", $data);
    }

    private function assertMoment(string $thai, ?string $actual): void
    {
        $this->assertNotNull($actual);
        $this->assertTrue(now()->parse($thai, 'Asia/Bangkok')->equalTo(now()->parse($actual)), "{$thai} != {$actual}");
    }

    public function test_it_runs_from_landing_until_the_flight_home(): void
    {
        $arrival = $this->arrival();

        $this->assertMoment('2027-03-10 14:00', $arrival['starts_at']);
        $this->assertMoment('2027-03-14 15:00', $arrival['ends_at']);
        $this->assertSame(120, $arrival['offset_minutes']);
        $this->assertSame('JPY', $arrival['currency']['code']);
        $this->assertSame(0.25, $arrival['currency']['rate']);
        $this->assertNotEmpty($arrival['currency']['attribution']['url']);
    }

    public function test_landing_early_starts_it_early_and_a_delay_moves_it(): void
    {
        $this->schedule->forceFill(['flight_status' => [$this->legId() => ['state' => 'delayed', 'arrive_at' => '2027-03-10 18:00:00']]])->save();
        $this->assertMoment('2027-03-10 16:00', $this->arrival()['starts_at']);

        $this->travelToThai('2027-03-10 13:40');
        $this->schedule->forceFill(['flight_status' => [$this->legId() => ['state' => 'landed', 'updated_at' => now()->toIso8601String()]]])->save();
        $this->assertMoment('2027-03-10 13:40', $this->arrival()['starts_at']);

        $this->schedule->forceFill(['flight_status' => [$this->legId() => ['state' => 'cancelled']]])->save();
        $this->assertNull($this->arrival()['starts_at']);
    }

    public function test_a_road_trip_abroad_starts_after_the_van_leaves(): void
    {
        $this->trip->update(['country_code' => 'LA']);
        $this->schedule->update(['transport_type' => 'van', 'flights' => null, 'departs_at' => '2027-03-09 20:00:00']);

        $arrival = $this->arrival();
        $this->assertFalse($arrival['by_air']);
        $this->assertMoment('2027-03-10 00:00', $arrival['starts_at']);
        $this->assertMoment('2027-03-14 23:59:59', $arrival['ends_at']);
    }

    public function test_domestic_flights_have_no_arrival_mode(): void
    {
        $this->trip->update(['destination_type' => 'domestic', 'country_code' => 'TH']);
        $this->assertNull($this->arrival());
    }

    public function test_the_meeting_point_survives_an_old_form_and_staff_come_with_phones(): void
    {
        $this->saveInfo(['hotels' => [], 'arrival_meeting' => ['note' => 'ถือป้าย']])->assertUnprocessable();
        $this->saveInfo(['hotels' => [], 'arrival_meeting' => ['point' => 'ประตู 3 ชั้น 1', 'note' => 'ถือป้ายบริษัท']])->assertOk();
        $this->saveInfo(['hotels' => [['name' => 'Fuji Hotel']]])->assertOk();
        $this->assertSame('ประตู 3 ชั้น 1', $this->arrival()['meeting']['point']);
        $this->saveInfo(['hotels' => [], 'arrival_meeting' => null])->assertOk();
        $this->assertNull($this->arrival()['meeting']);

        $guide = $this->team('staff');
        $guide->update(['nickname' => 'ต้น', 'phone' => '0811111111']);
        $this->schedule->staff()->attach($guide->id, ['assigned_by' => $guide->id]);
        $this->assertSame(['ต้น', '0811111111'], [$this->arrival()['staff'][0]['name'], $this->arrival()['staff'][0]['phone']]);
    }

    public function test_the_forecast_covers_the_days_there(): void
    {
        config(['services.weather.api_key' => null]);
        $this->travelToThai('2027-03-11 09:00');
        $this->trip->update(['latitude' => 35.3606, 'longitude' => 138.7274]);
        foreach (['2027-03-10', '2027-03-11', '2027-03-12'] as $day) {
            WeatherForecast::create([
                'provider' => 'openweather', 'latitude' => 35.361, 'longitude' => 138.727, 'forecast_date' => $day,
                'temp_min' => 2, 'temp_max' => 9, 'pop' => 20, 'fetched_at' => now(), 'severity' => 'ok',
            ]);
        }

        $this->assertSame(['2027-03-11', '2027-03-12'], array_column($this->arrival()['weather'], 'forecast_date'));

        // หน้าจัดกระเป๋าอ่านชุดเดียวกันจากใบจอง
        $booking = $this->getJson("/api/v1/bookings/{$this->booking->booking_ref}")->assertOk()->json('data.schedule');
        $this->assertSame(['2027-03-11', '2027-03-12'], array_column($booking['weather_days'], 'forecast_date'));
    }

    public function test_the_packing_guide_matches_plugs_rules_and_the_teams_notes(): void
    {
        $this->trip->update(['travel_prep' => ['packing_notes' => "เตรียมถุงเท้ากันหนาว\n\nแผ่นร้อน"]]);
        $guide = $this->getJson("/api/v1/trips/{$this->trip->slug}")->assertOk()->json('data.packing_guide');

        $this->assertSame(['A', 'B'], $guide['plug']['types']);
        $this->assertSame('flat_only', $guide['plug']['adapter']);
        $this->assertTrue($guide['plug']['low_voltage']);
        $this->assertContains('meat', array_column($guide['rules'], 'key'));
        $this->assertContains('แผ่นร้อน', array_column($guide['rules'], 'text'));
        $this->assertSame('needed', TravelPacking::for('GB')['plug']['adapter']);
        $this->assertFalse(TravelPacking::for('GB')['rules_known']);
        $this->assertNull(TravelPacking::for('TH'));
    }

    public function test_every_destination_has_a_plug_and_every_rule_is_translated(): void
    {
        foreach (Countries::options() as $country) {
            if ($country['code'] === Countries::HOME) {
                continue;
            }
            $this->assertNotNull(TravelPacking::for($country['code'])['plug'], $country['code']);

            foreach (['en', 'zh'] as $locale) {
                app()->setLocale($locale);
                $guide = TravelPacking::for($country['code']);
                $text = implode(' ', array_column($guide['rules'], 'text')).$guide['disclaimer'];
                $this->assertDoesNotMatchRegularExpression('/[ก-๙]/u', $text, "{$country['code']} {$locale}");
            }
            app()->setLocale('th');
        }
    }
}
