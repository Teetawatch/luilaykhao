<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Services\SearchInsightService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * แผงค้นหาบนหัวเว็บ — คำที่คนอื่นค้น / ทริปที่ถูกค้นมากสุด / ปลายทางมาแรง
 */
class SearchDiscoverTest extends TestCase
{
    use RefreshDatabase;

    private function makeTrip(string $title, string $location, int $views = 0, array $extra = []): Trip
    {
        $trip = Trip::create(array_merge([
            'title' => $title,
            'slug' => 'trip-'.uniqid(),
            'type' => 'trekking',
            'location' => $location,
            'difficulty' => 'medium',
            'duration_days' => 2,
            'max_participants' => 20,
            'price_per_person' => 2500,
            'status' => 'active',
            'cover_image' => 'https://example.com/'.uniqid().'.jpg',
        ], $extra));
        // views_count ไม่อยู่ใน fillable — ตั้งตรง ๆ
        $trip->forceFill(['views_count' => $views])->save();

        return $trip;
    }

    private function searchedBy(string $term, int $people): void
    {
        for ($i = 0; $i < $people; $i++) {
            app(SearchInsightService::class)->record($term, 'v:'.$i);
        }
    }

    public function test_log_counts_each_visitor_once_per_day(): void
    {
        $this->postJson('/api/v1/search/log', ['q' => '  ดอย   อินทนนท์ '])->assertOk();
        $this->postJson('/api/v1/search/log', ['q' => 'ดอย อินทนนท์'])->assertOk();

        $this->assertSame(1, (int) DB::table('search_term_stats')->where('term', 'ดอย อินทนนท์')->value('searches'));

        $this->postJson('/api/v1/search/log', ['q' => 'ดอย อินทนนท์'], ['User-Agent' => 'another-device'])->assertOk();
        $this->assertSame(2, (int) DB::table('search_term_stats')->where('term', 'ดอย อินทนนท์')->value('searches'));
    }

    public function test_too_short_terms_are_ignored(): void
    {
        $this->postJson('/api/v1/search/log', ['q' => 'a'])->assertOk();

        $this->assertSame(0, DB::table('search_term_stats')->count());
    }

    public function test_popular_terms_need_enough_people_and_a_matching_trip(): void
    {
        $this->makeTrip('ดอยหลวงเชียงดาว', 'เชียงใหม่');

        $this->searchedBy('เชียงดาว', 3);       // พอ + มีทริป → ขึ้น
        $this->searchedBy('ภูกระดึง', 5);        // ไม่มีทริป → ไม่ขึ้น
        $this->searchedBy('ดอยหลวง', 2);        // คนค้นยังไม่พอ → ไม่ขึ้น

        $terms = $this->getJson('/api/v1/search/discover')->assertOk()->json('data.popular_terms');

        $this->assertSame('เชียงดาว', $terms[0]);
        $this->assertNotContains('ภูกระดึง', $terms);
        $this->assertNotContains('ดอยหลวง', $terms);
        // ข้อมูลน้อย — เติมด้วยชื่อปลายทางของทริป
        $this->assertContains('เชียงใหม่', $terms);
    }

    public function test_most_searched_orders_by_views(): void
    {
        $this->makeTrip('ภูชี้ฟ้า', 'เชียงราย', 10);
        $this->makeTrip('ดอยอินทนนท์', 'เชียงใหม่', 50);
        $this->makeTrip('ไม่มีรูป', 'น่าน', 99, ['cover_image' => null]);

        $list = $this->getJson('/api/v1/search/discover')->json('data.most_searched');

        $this->assertSame(['ดอยอินทนนท์', 'ภูชี้ฟ้า'], array_column($list, 'title'));
        $this->assertSame('เชียงใหม่', $list[0]['location']);
        $this->assertEquals(2500, $list[0]['price']);
        $this->assertArrayNotHasKey('haystack', $list[0]);
    }

    public function test_trending_destinations_group_by_place_and_rank_by_searches(): void
    {
        $this->makeTrip('ดอยอินทนนท์', 'เชียงใหม่', 100);
        $this->makeTrip('ม่อนแจ่ม', 'เชียงใหม่', 5, ['price_per_person' => 1200]);
        $this->makeTrip('ภูชี้ฟ้า', 'เชียงราย', 1);

        $this->searchedBy('เชียงราย', 4);

        $list = $this->getJson('/api/v1/search/discover')->json('data.trending_destinations');

        $this->assertSame('เชียงราย', $list[0]['name']);
        $chiangMai = collect($list)->firstWhere('name', 'เชียงใหม่');
        $this->assertSame(2, $chiangMai['trips']);
        $this->assertEquals(1200, $chiangMai['from_price']);
    }

    public function test_discover_is_cached(): void
    {
        $this->makeTrip('ดอยอินทนนท์', 'เชียงใหม่', 1);
        $this->getJson('/api/v1/search/discover')->assertOk();

        $this->assertTrue(Cache::has('search-discover:th'));
    }
}
