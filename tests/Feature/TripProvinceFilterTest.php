<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\ThaiProvinces;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * "เลือกตามจังหวัด" บนหน้ารวมทริป — trips.province (คีย์ ThaiProvinces), เดาจากช่อง
 * สถานที่ให้เองเมื่อแอดมินไม่ได้เลือก, กรองด้วย ?province= และนับใน trips/destinations
 */
class TripProvinceFilterTest extends TestCase
{
    use RefreshDatabase;

    private function trip(array $overrides = []): Trip
    {
        return Trip::create(array_merge([
            'title' => 'ทริปทดสอบ',
            'slug' => 'trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'ที่ไหนสักแห่ง',
            'destination_type' => 'domestic',
            'difficulty' => 'easy',
            'duration_days' => 2,
            'max_participants' => 10,
            'price_per_person' => 3500,
            'status' => 'active',
        ], $overrides));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('trips-destinations');
    }

    public function test_registry_has_all_77_provinces_in_known_regions(): void
    {
        $this->assertCount(77, ThaiProvinces::ALL);
        foreach (ThaiProvinces::ALL as $key => [$th, $en, $zh, $region]) {
            $this->assertContains($region, ['north', 'northeast', 'central', 'east', 'west', 'south'], $key);
            $this->assertNotSame('', $th);
            $this->assertNotSame('', $en);
            $this->assertNotSame('', $zh);
        }
    }

    public function test_detect_prefers_the_longest_match_and_knows_aliases(): void
    {
        $this->assertSame('chiang-mai', ThaiProvinces::detect('ดอยอินทนนท์ เชียงใหม่'));
        $this->assertSame('nakhon-si-thammarat', ThaiProvinces::detect('เขาหลวง นครศรีธรรมราช'));
        $this->assertSame('ayutthaya', ThaiProvinces::detect('อยุธยา'));
        $this->assertSame('nakhon-ratchasima', ThaiProvinces::detect('เขาใหญ่'));
        $this->assertSame('surat-thani', ThaiProvinces::detect('Koh Samui'));
        $this->assertNull(ThaiProvinces::detect('ที่ไหนสักแห่ง'));
        $this->assertNull(ThaiProvinces::detect(null));
    }

    public function test_saving_guesses_province_from_location_but_leaves_region_alone(): void
    {
        $trip = $this->trip(['location' => 'ภูกระดึง จ.เลย', 'region' => null]);

        $this->assertSame('loei', $trip->province);
        // ภาคว่าง = กระดานงานสตาฟแจ้งทุกภาค — ห้ามเดาแทนแอดมิน
        $this->assertNull($trip->region);
    }

    public function test_admin_choice_wins_and_region_set_by_admin_is_kept(): void
    {
        $trip = $this->trip(['location' => 'เชียงใหม่', 'province' => 'lamphun', 'region' => 'west']);

        $this->assertSame('lamphun', $trip->province);
        $this->assertSame('west', $trip->region);
    }

    public function test_international_trips_never_carry_a_province(): void
    {
        $trip = $this->trip([
            'location' => 'เชียงใหม่',
            'destination_type' => 'international',
            'country_code' => 'NP',
            'province' => 'chiang-mai',
        ]);

        $this->assertNull($trip->province);
    }

    public function test_trips_can_be_filtered_by_province(): void
    {
        $this->trip(['title' => 'ดอยหลวง', 'location' => 'เชียงใหม่']);
        $this->trip(['title' => 'เกาะ', 'location' => 'กระบี่']);

        $data = $this->getJson('/api/v1/trips?province=chiang-mai')->assertOk()->json('data');

        $this->assertCount(1, $data);
        $this->assertSame('ดอยหลวง', $data[0]['title']);
        $this->assertSame('chiang-mai', $data[0]['province']);
        $this->assertSame('เชียงใหม่', $data[0]['province_label']);
    }

    public function test_destinations_lists_provinces_with_counts_most_first(): void
    {
        $this->trip(['location' => 'เชียงใหม่']);
        $this->trip(['location' => 'เชียงใหม่']);
        $this->trip(['location' => 'กระบี่']);
        $this->trip(['location' => 'กระบี่', 'status' => 'draft']);
        $this->trip(['location' => 'ไม่รู้จัก']);

        $provinces = $this->getJson('/api/v1/trips/destinations')->assertOk()->json('data.domestic.provinces');

        $this->assertSame(['chiang-mai', 'krabi'], array_column($provinces, 'key'));
        $this->assertSame(2, $provinces[0]['count']);
        $this->assertSame('north', $provinces[0]['region']);
        $this->assertSame('เชียงใหม่', $provinces[0]['label']);
        $this->assertSame('ภาคเหนือ', $provinces[0]['region_label']);
        $this->assertIsList(unserialize(serialize(Cache::get('trips-destinations')))['domestic']['provinces']);
    }

    public function test_destination_labels_follow_the_request_language_even_from_cache(): void
    {
        $this->trip(['location' => 'เชียงใหม่', 'region' => 'north']);

        // ภาษาไทยเติมแคชก่อน — ภาษาอังกฤษ/จีนต้องยังได้ชื่อภาษาตัวเอง
        $this->getJson('/api/v1/trips/destinations')->assertOk();

        $en = $this->getJson('/api/v1/trips/destinations', ['X-App-Language' => 'en'])->assertOk()->json('data.domestic');
        $this->assertSame('Chiang Mai', $en['provinces'][0]['label']);
        $this->assertSame('Northern Thailand', $en['regions'][0]['label']);

        $zh = $this->getJson('/api/v1/trips/destinations', ['X-App-Language' => 'zh'])->assertOk()->json('data.domestic');
        $this->assertSame('清迈', $zh['provinces'][0]['label']);
    }

    public function test_province_registry_endpoint_lists_all_provinces(): void
    {
        $data = $this->getJson('/api/v1/trips/provinces')->assertOk()->json('data');

        $this->assertCount(77, $data);
        $this->assertNotNull(collect($data)->firstWhere('key', 'bangkok'));
    }

    public function test_admin_rejects_an_unknown_province(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin'));

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/trips', ['province' => 'atlantis'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('province');
    }

    public function test_trips_can_be_filtered_by_departure_window(): void
    {
        $soon = $this->trip(['title' => 'ใกล้']);
        $later = $this->trip(['title' => 'ไกล']);
        $closed = $this->trip(['title' => 'ปิดรับ']);
        $round = fn (Trip $trip, string $date, string $status = 'open') => TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => $date,
            'return_date' => $date,
            'total_seats' => 10,
            'transport_type' => 'van',
            'status' => $status,
        ]);
        $round($soon, now()->addDays(3)->toDateString());
        $round($later, now()->addDays(40)->toDateString());
        $round($closed, now()->addDays(3)->toDateString(), 'cancelled');

        $from = now()->toDateString();
        $to = now()->addDays(30)->toDateString();
        $titles = collect($this->getJson("/api/v1/trips?date_from={$from}&date_to={$to}")->assertOk()->json('data'))
            ->pluck('title')->all();

        $this->assertSame(['ใกล้'], $titles);

        // ค่าผิดรูปแบบไม่พัง และไม่กรองตามขอบนั้น
        $this->getJson('/api/v1/trips?date_from=bad&date_to='.$to)->assertOk()->assertJsonCount(1, 'data');
    }
}
