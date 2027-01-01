<?php

namespace Tests\Feature;

use App\Models\Airline;
use App\Support\Airlines;
use App\Support\MediaDisk;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FlightTripFixtures;
use Tests\TestCase;

class AirlineLogoTest extends TestCase
{
    use FlightTripFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(MediaDisk::name());
        $this->setUpFlightTrip();
        $this->fakeCurrencyRates();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function upload(string $code, array $extra = [])
    {
        return $this->actingAs($this->team('admin'), 'sanctum')->post("/api/v1/admin/airlines/{$code}", [
            'logo' => UploadedFile::fake()->image('logo.png', 900, 450), ...$extra,
        ], ['Accept' => 'application/json']);
    }

    private function publicLeg(): array
    {
        $rounds = $this->getJson("/api/v1/trips/{$this->trip->slug}/schedules")->assertOk()->json('data');

        return collect($rounds)->firstWhere('id', $this->schedule->id)['flight_plan']['legs']['outbound'][0];
    }

    public function test_the_airline_comes_from_the_flight_number_then_the_name(): void
    {
        $code = fn (?string $no, ?string $name = null) => Airlines::codeOf(['flight_no' => $no, 'airline' => $name]);

        $this->assertSame('TG', $code('TG676'));
        $this->assertSame('TG', $code('tg 676', 'Nok Air'));
        $this->assertSame('5J', $code('5J-930'));
        $this->assertSame('FD', $code('FD 3142A'));
        $this->assertSame('PG', $code(null, 'Bangkok Airways'));
        $this->assertSame('TG', $code('676', 'การบินไทย'));
        $this->assertNull($code('676'));
        $this->assertNull($code(null, 'Some Charter'));
        $this->assertNull($code(null));
    }

    public function test_an_uploaded_logo_reaches_the_trip_page_at_once(): void
    {
        $before = $this->publicLeg();
        $this->assertSame('TG', $before['airline_code']);
        $this->assertNull($before['airline_logo_url']);

        $first = collect($this->upload('tg')->assertOk()->json('data'))->first();
        $this->assertSame('TG', $first['code']);
        $path = Airline::firstWhere('code', 'TG')->logo_path;
        [$width, $height] = getimagesizefromstring(Storage::disk(MediaDisk::name())->get($path));
        $this->assertSame([400, 200], [$width, $height]);
        $this->assertSame(MediaDisk::url($path), $this->publicLeg()['airline_logo_url']);

        // เปลี่ยนรูป = ที่อยู่ใหม่ และไฟล์เก่าไม่ค้าง
        $this->upload('TG')->assertOk();
        $this->assertNotSame(MediaDisk::url($path), $this->publicLeg()['airline_logo_url']);
        Storage::disk(MediaDisk::name())->assertMissing($path);

        $this->actingAs($this->team('admin'), 'sanctum')->deleteJson('/api/v1/admin/airlines/TG')->assertOk();
        $this->assertNull($this->publicLeg()['airline_logo_url']);
        $this->assertSame([], Storage::disk(MediaDisk::name())->allFiles('airlines'));
    }

    public function test_an_airline_outside_the_list_needs_a_name(): void
    {
        $this->upload('ZQ')->assertStatus(422);
        $this->assertSame([], Storage::disk(MediaDisk::name())->allFiles('airlines'));

        $this->upload('ZQ', ['name' => 'Some Charter'])->assertOk();
        $this->assertSame('ZQ', Airlines::codeOf(['airline' => 'some charter']));
    }

    public function test_only_pictures_and_only_the_team(): void
    {
        $this->actingAs($this->team('admin'), 'sanctum')->post('/api/v1/admin/airlines/TG', [
            'logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
        ], ['Accept' => 'application/json'])->assertStatus(422);
        $this->postJson('/api/v1/admin/airlines/12', ['name' => 'x'])->assertStatus(405);

        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/admin/airlines')->assertForbidden();
    }
}
