<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\TripCollection;
use App\Models\TripSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** คอลเลกชันทริปพิเศษ (เคาท์ดาวน์ ฯลฯ) — แอดมินจัดชุด ลูกค้าเห็นเฉพาะช่วงวันที่ตั้งไว้ */
class TripCollectionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        // 30 ธ.ค. 23:30 UTC = 31 ธ.ค. 06:30 เวลาไทย
        $this->travelTo('2026-12-30 23:30:00');
    }

    private function trip(string $title, array $attributes = []): Trip
    {
        $trip = Trip::create(array_merge([
            'title' => $title, 'slug' => 'tc-'.uniqid(), 'type' => 'trekking',
            'location' => 'เชียงใหม่', 'difficulty' => 'easy', 'duration_days' => 2,
            'max_participants' => 15, 'price_per_person' => 3000, 'status' => 'active',
        ], $attributes));
        TripSchedule::create([
            'trip_id' => $trip->id, 'departure_date' => now()->addDays(20)->toDateString(),
            'return_date' => now()->addDays(21)->toDateString(), 'total_seats' => 15,
            'booked_seats' => 0, 'status' => 'open', 'transport_type' => 'van',
        ]);

        return $trip;
    }

    private function collection(array $attributes = [], array $trips = []): TripCollection
    {
        $collection = TripCollection::create(array_merge([
            'name' => 'เคาท์ดาวน์ 2027', 'slug' => 'c-'.uniqid(), 'is_active' => true,
        ], $attributes));
        $collection->trips()->sync(collect($trips)->pluck('id'));

        return $collection;
    }

    private function slugs(): array
    {
        return collect($this->getJson('/api/v1/trip-collections')->assertOk()->json('data'))->pluck('slug')->all();
    }

    public function test_admin_builds_a_collection_and_customers_find_its_trips(): void
    {
        $in = $this->trip('ดอยเคาท์ดาวน์');
        $this->trip('ทริปทั่วไป');

        $created = $this->actingAs($this->admin)->postJson('/api/v1/admin/trip-collections', [
            'name' => 'เคาท์ดาวน์กลางธรรมชาติ', 'badge_label' => 'เคาท์ดาวน์', 'subtitle' => 'ข้ามปีบนดอย',
            'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'trip_ids' => [$in->id],
        ])->assertCreated()->assertJsonPath('data.state', 'live')->json('data');

        $this->getJson('/api/v1/trip-collections')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'เคาท์ดาวน์กลางธรรมชาติ')
            ->assertJsonPath('data.0.trips_count', 1);

        $this->getJson('/api/v1/trips?collection='.$created['slug'])->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'ดอยเคาท์ดาวน์')
            // หมวดเดิมไม่หาย
            ->assertJsonPath('data.0.type', 'trekking')
            ->assertJsonPath('data.0.collections.0.label', 'เคาท์ดาวน์');
    }

    public function test_only_collections_inside_their_thai_date_window_are_public(): void
    {
        $trip = $this->trip('A');
        $lastDay = $this->collection(['ends_on' => '2026-12-31'], [$trip]);
        $firstDay = $this->collection(['starts_on' => '2026-12-31'], [$trip]);
        $always = $this->collection([], [$trip]);
        $ended = $this->collection(['ends_on' => '2026-12-30'], [$trip]);
        $future = $this->collection(['starts_on' => '2027-01-01'], [$trip]);
        $off = $this->collection(['is_active' => false], [$trip]);

        $this->assertEqualsCanonicalizing([$lastDay->slug, $firstDay->slug, $always->slug], $this->slugs());
        $this->assertSame(['ended', 'scheduled', 'off'], [$ended->state(), $future->state(), $off->state()]);

        $this->getJson('/api/v1/trips?collection='.$ended->slug)->assertOk()->assertJsonCount(0, 'data');
        $this->assertCount(3, $this->getJson('/api/v1/trips')->json('data.0.collections'));
    }

    public function test_a_collection_without_a_trip_on_sale_is_hidden(): void
    {
        $this->collection([], [$this->trip('ปิดขาย', ['status' => 'inactive'])]);
        $this->collection();

        $this->assertSame([], $this->slugs());
    }

    public function test_image_falls_back_to_a_trip_picture(): void
    {
        $this->collection([], [$this->trip('A', ['cover_image' => 'https://example.com/a.jpg'])]);

        $this->getJson('/api/v1/trip-collections')->assertJsonPath('data.0.image_url', 'https://example.com/a.jpg');
    }

    public function test_changing_only_the_trips_shows_up_at_once(): void
    {
        $a = $this->trip('A');
        $b = $this->trip('B');
        $collection = $this->collection([], [$a]);
        $this->getJson('/api/v1/trips?collection='.$collection->slug)->assertJsonCount(1, 'data');

        $this->actingAs($this->admin)->putJson('/api/v1/admin/trip-collections/'.$collection->id, [
            'name' => $collection->name, 'trip_ids' => [$a->id, $b->id],
        ])->assertOk()->assertJsonPath('data.active_trips_count', 2);

        $this->getJson('/api/v1/trips?collection='.$collection->slug)->assertJsonCount(2, 'data');
    }

    public function test_reorder_and_delete(): void
    {
        $trip = $this->trip('A');
        $first = $this->collection(['sort_order' => 0], [$trip]);
        $second = $this->collection(['sort_order' => 1], [$trip]);

        $this->actingAs($this->admin)->postJson('/api/v1/admin/trip-collections/reorder', [
            'ids' => [$second->id, $first->id],
        ])->assertOk();
        $this->assertSame([$second->slug, $first->slug], $this->slugs());

        $this->actingAs($this->admin)->deleteJson('/api/v1/admin/trip-collections/'.$second->id)->assertOk();
        $this->assertSame([$first->slug], $this->slugs());
        $this->assertModelExists($trip);
    }

    public function test_dates_must_be_in_order_and_customers_cannot_manage(): void
    {
        $this->postJson('/api/v1/admin/trip-collections', ['name' => 'x'])->assertUnauthorized();
        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/admin/trip-collections', ['name' => 'x'])->assertForbidden();
        $this->actingAs($this->admin)->postJson('/api/v1/admin/trip-collections', [
            'name' => 'ย้อนวัน', 'starts_on' => '2027-01-02', 'ends_on' => '2027-01-01',
        ])->assertStatus(422)->assertJsonValidationErrors('ends_on');
    }

    public function test_badges_do_not_add_a_query_per_trip(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/v1/trips?per_page=50&n='.uniqid())->assertOk();

            return count(DB::getQueryLog());
        };
        $trips = [$this->trip('1'), $this->trip('2')];
        $collection = $this->collection([], $trips);
        $count(); // รอบแรกมี query ตั้งค่าที่แคชไว้ใช้ต่อ
        $few = $count();

        foreach (range(3, 8) as $i) {
            $trips[] = $this->trip((string) $i);
        }
        $collection->trips()->sync(collect($trips)->pluck('id'));

        $this->assertSame($few, $count());
    }
}
