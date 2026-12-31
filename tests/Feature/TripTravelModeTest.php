<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\TripSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * ทริปต่างประเทศไปยังไง — นั่งรถถึงเลย (ลาว) หรือต้องบิน
 *
 * สรุปจากพาหนะของรอบที่เปิดขายอยู่ ห้ามเดาจากประเทศ เพราะลาวมีทั้งสองแบบ
 */
class TripTravelModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function trip(array $transports, array $overrides = []): Trip
    {
        $trip = Trip::create(array_merge([
            'title' => 'ทริปลาว',
            'slug' => 'trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'หลวงพระบาง',
            'destination_type' => 'international',
            'country_code' => 'LA',
            'difficulty' => 'easy',
            'duration_days' => 3,
            'max_participants' => 10,
            'price_per_person' => 5900,
            'status' => 'active',
        ], $overrides));

        foreach ($transports as $transport) {
            $this->round($trip, $transport);
        }

        return $trip;
    }

    private function round(Trip $trip, string $transport, array $overrides = []): TripSchedule
    {
        return TripSchedule::create(array_merge([
            'trip_id' => $trip->id,
            'departure_date' => now()->addDays(20)->toDateString(),
            'return_date' => now()->addDays(22)->toDateString(),
            'transport_type' => $transport,
            'total_seats' => 9,
            'available_seats' => 9,
            'status' => 'open',
        ], $overrides));
    }

    /** ค่าต้องตรงกันทั้งหน้ารายการและหน้าทริป */
    private function assertModes(array $expected, Trip $trip): void
    {
        $listed = collect($this->getJson('/api/v1/trips?per_page=50')->assertOk()->json('data'))
            ->firstWhere('slug', $trip->slug);

        $this->assertSame($expected, $listed['travel_modes'], 'trips list');
        $this->getJson("/api/v1/trips/{$trip->slug}")
            ->assertOk()
            ->assertJsonPath('data.travel_modes', $expected);
    }

    public function test_van_and_bus_rounds_are_one_way_of_travelling(): void
    {
        $this->assertModes(['road'], $this->trip(['van', 'bus']));
    }

    public function test_flight_boat_and_mixed_rounds(): void
    {
        $this->assertModes(['air'], $this->trip(['flight']));
        $this->assertModes(['boat'], $this->trip(['boat']));
        // ลำดับคงที่ ไม่ขึ้นกับว่ารอบไหนถูกสร้างก่อน
        $this->assertModes(['road', 'air'], $this->trip(['flight', 'van']));
    }

    public function test_no_label_for_domestic_trips_or_without_an_open_round(): void
    {
        $this->assertModes([], $this->trip(['van'], [
            'destination_type' => 'domestic', 'country_code' => null, 'region' => 'north',
        ]));
        $this->assertModes([], $this->trip([]));
    }

    public function test_rounds_customers_cannot_book_do_not_count(): void
    {
        $trip = $this->trip(['van']);
        $this->round($trip, 'flight', ['status' => 'closed']);
        $this->round($trip, 'flight', ['status' => 'cancelled']);
        $this->round($trip, 'flight', [
            'departure_date' => now()->subDays(5)->toDateString(),
            'return_date' => now()->subDays(3)->toDateString(),
        ]);

        $this->assertModes(['road'], $trip);
        $this->assertSame([], $this->slugs('air'));
    }

    public function test_travel_filter_matches_trips_with_at_least_one_such_round(): void
    {
        $road = $this->trip(['van']);
        $boat = $this->trip(['boat']);
        $air = $this->trip(['flight']);
        $both = $this->trip(['bus', 'flight']);

        $this->assertEqualsCanonicalizing([$road->slug, $boat->slug, $both->slug], $this->slugs('road'));
        $this->assertEqualsCanonicalizing([$air->slug, $both->slug], $this->slugs('air'));
        // ค่าที่ไม่รู้จัก = ไม่กรอง ไม่ใช่หน้าว่าง
        $this->assertCount(4, $this->slugs('rocket'));

        $this->getJson('/api/v1/trips/destinations')
            ->assertOk()
            ->assertJsonPath('data.international.travel', ['road' => 3, 'air' => 2]);
    }

    /** @return list<string> */
    private function slugs(string $travel): array
    {
        return collect($this->getJson("/api/v1/trips?destination=international&travel={$travel}&per_page=50")
            ->assertOk()->json('data'))->pluck('slug')->all();
    }
}
