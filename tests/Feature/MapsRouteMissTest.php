<?php

namespace Tests\Feature;

use App\Models\SchedulePickupPoint;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\GoogleDistanceService;
use App\Services\Maps\MapsUsageMeter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** คำขอเส้นทางที่ไม่ได้เส้นทางกลับมา — จำผลไว้ ไม่ถาม Google ซ้ำ และแยกประเภทให้แอดมินเห็น */
class MapsRouteMissTest extends TestCase
{
    use RefreshDatabase;

    private const BANGKOK = ['lat' => 13.66126, 'lng' => 100.60181];

    private const ISLAND = ['lat' => 13.14893, 'lng' => 100.8089];

    private const PIER = ['lat' => 13.1737, 'lng' => 100.9225];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.google_maps.api_key' => 'test-key']);
    }

    public function test_an_island_pin_is_asked_once_a_day(): void
    {
        Http::fake(['routes.googleapis.com/*' => Http::response('{}')]);

        $this->assertNull($this->ask());
        $this->assertNull($this->ask());
        Http::assertSentCount(1);

        $this->travel(23)->hours();
        $this->assertNull($this->ask());
        Http::assertSentCount(1);

        $this->travel(2)->hours();
        $this->assertNull($this->ask());
        Http::assertSentCount(2);
    }

    public function test_moving_the_pin_asks_again_at_once(): void
    {
        Http::fakeSequence('routes.googleapis.com/*')
            ->push('{}')
            ->push($this->routeBody());

        $this->assertNull($this->ask());
        $this->assertSame('abc', $this->ask(self::PIER)['polyline']);
        Http::assertSentCount(2);
    }

    public function test_a_google_error_rests_five_minutes_then_recovers(): void
    {
        Http::fakeSequence('routes.googleapis.com/*')
            ->push(['error' => ['status' => 'RESOURCE_EXHAUSTED', 'message' => 'Quota exceeded']], 429)
            ->push($this->routeBody());

        $this->assertNull($this->ask());
        $this->travel(4)->minutes();
        $this->assertNull($this->ask());
        Http::assertSentCount(1);

        $this->travel(2)->minutes();
        $this->assertSame('abc', $this->ask()['polyline']);
        Http::assertSentCount(2);
    }

    public function test_a_lost_connection_rests_five_minutes_too(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('cURL error 28: SSL connection timeout');
        });

        $this->assertNull($this->ask());
        $this->assertNull($this->ask());
        $this->assertSame(1, $calls);

        $this->travel(6)->minutes();
        $this->assertNull($this->ask());
        $this->assertSame(2, $calls);
    }

    public function test_hitting_our_own_cap_is_not_remembered(): void
    {
        config(['maps.caps.routes_essentials.daily' => 1]);
        DB::table('maps_api_usage')->insert([
            'date' => now(MapsUsageMeter::TIMEZONE)->toDateString(),
            'sku' => MapsUsageMeter::ROUTES_ESSENTIALS,
            'units' => 1,
        ]);
        Http::fake(['routes.googleapis.com/*' => Http::response($this->routeBody())]);

        $this->assertNull($this->ask());
        Http::assertNothingSent();

        // เพิ่มเพดานแล้วต้องใช้ได้ทันที
        config(['maps.caps.routes_essentials.daily' => 100]);
        $this->assertSame('abc', $this->ask()['polyline']);
    }

    public function test_a_failed_matrix_is_not_blamed_on_an_earlier_missing_route(): void
    {
        Http::fake([
            '*computeRoutes' => Http::response('{}'),
            '*computeRouteMatrix' => Http::sequence()
                ->push([], 500)
                ->push([['destinationIndex' => 0, 'condition' => 'ROUTE_EXISTS', 'distanceMeters' => 900, 'duration' => '60s']]),
        ]);
        $service = app(GoogleDistanceService::class);
        $matrix = fn () => $service->getDistances(13.7, 100.5, [self::PIER + ['id' => 7]]);

        $this->assertNull($service->getMultiStopRoute([self::BANGKOK, self::ISLAND]));
        $this->assertSame([], $matrix());

        // จำแบบ error (5 นาที) ไม่ใช่แบบไม่มีเส้นทาง (24 ชม.)
        $this->travel(6)->minutes();
        $this->assertSame(7, $matrix()[0]['id']);
    }

    public function test_the_log_names_the_round_and_its_pins(): void
    {
        Http::fake(['routes.googleapis.com/*' => Http::response('{}')]);
        Log::spy();
        $schedule = $this->islandRound();

        for ($i = 0; $i < 3; $i++) {
            $this->getJson("/api/v1/schedules/{$schedule->id}/route")
                ->assertOk()
                ->assertJsonPath('data.source', 'none')
                ->assertJsonPath('data.polyline', '')
                ->assertJsonCount(2, 'data.stops');
        }

        Http::assertSentCount(1);
        Log::shouldHaveReceived('warning')->once()->with('Google Routes API found no driving route', [
            'schedule_id' => $schedule->id,
            'points' => ['13.66126,100.60181', '13.14893,100.8089'],
        ]);
    }

    public function test_admin_sees_missing_routes_apart_from_errors(): void
    {
        Http::fakeSequence('routes.googleapis.com/*')
            ->push('{}')
            ->push(['error' => ['message' => 'boom']], 500)
            ->push($this->routeBody());
        $this->ask();
        $this->ask(self::PIER);
        $this->ask(['lat' => 14.5, 'lng' => 101.3]);
        $this->ask(); // จากที่จำไว้

        Role::findOrCreate('admin');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $skus = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/tracking/maps-usage')
            ->assertOk()
            ->json('data.skus');

        $row = collect($skus)->firstWhere('sku', MapsUsageMeter::ROUTES_ESSENTIALS);
        $this->assertSame(3, $row['units']);
        $this->assertSame(2, $row['failures']);
        $this->assertSame(1, $row['no_routes']);
        $this->assertSame(1, $row['errors']);
        $this->assertSame(1, $row['cache_hits']);
    }

    /** @param  array{lat: float, lng: float}  $destination */
    private function ask(array $destination = self::ISLAND): ?array
    {
        return app(GoogleDistanceService::class)->getMultiStopRoute([self::BANGKOK, $destination]);
    }

    /** @return array<string, mixed> */
    private function routeBody(): array
    {
        return ['routes' => [[
            'distanceMeters' => 90000,
            'duration' => '5400s',
            'polyline' => ['encodedPolyline' => 'abc'],
            'legs' => [['distanceMeters' => 90000, 'duration' => '5400s']],
        ]]];
    }

    private function islandRound(): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'เกาะสีชัง',
            'slug' => 'koh-sichang',
            'type' => 'trekking',
            'location' => 'ชลบุรี',
            'difficulty' => 'easy',
            'duration_days' => 1,
            'max_participants' => 10,
            'price_per_person' => 1500,
            'status' => 'active',
            'latitude' => self::ISLAND['lat'],
            'longitude' => self::ISLAND['lng'],
        ]);
        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now()->addDays(7)->toDateString(),
            'return_date' => now()->addDays(7)->toDateString(),
            'total_seats' => 10,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
        SchedulePickupPoint::create([
            'schedule_id' => $schedule->id,
            'region' => 'central',
            'region_label' => 'กรุงเทพฯ',
            'pickup_location' => 'บางนา',
            'price' => 0,
            'latitude' => self::BANGKOK['lat'],
            'longitude' => self::BANGKOK['lng'],
            'sort_order' => 1,
        ]);

        return $schedule;
    }
}
