<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Support\SiteLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * หน้าเว็บภาษาจีนตัวย่อใต้ /zh/… — ข้อความของหน้าเป็นจีน (resources/js/i18n/zh.json)
 * แต่เนื้อหาจากฐานข้อมูลยังมีแค่ไทย/อังกฤษ จึงใช้ฉบับอังกฤษ (ภาษาของ request = en)
 * ทุกภาษาต้องชี้หากันด้วย hreflang
 */
class ChineseSiteShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_chinese_page_is_served_in_chinese(): void
    {
        $this->get('/zh/trips')
            ->assertOk()
            ->assertSee('<html lang="zh-Hans"', false)
            ->assertSee('<link rel="canonical" href="'.url('/zh/trips').'">', false)
            ->assertSee('<link rel="alternate" hreflang="th" href="'.url('/trips').'">', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="'.url('/en/trips').'">', false)
            ->assertSee('<link rel="alternate" hreflang="zh-Hans" href="'.url('/zh/trips').'">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="'.url('/trips').'">', false)
            ->assertSee('<meta property="og:locale" content="zh_CN">', false)
            ->assertSee('<meta property="og:locale:alternate" content="th_TH">', false)
            ->assertSee('<meta property="og:locale:alternate" content="en_US">', false)
            ->assertSee('<title>全部行程 | 徒步、浮潜、面包车游 | Luilaykhao</title>', false);
    }

    public function test_thai_and_english_pages_point_to_the_chinese_one(): void
    {
        $this->get('/trips')
            ->assertOk()
            ->assertSee('<html lang="th"', false)
            ->assertSee('<link rel="alternate" hreflang="zh-Hans" href="'.url('/zh/trips').'">', false);

        $this->get('/en/trips')
            ->assertOk()
            ->assertSee('<html lang="en"', false)
            ->assertSee('<meta property="og:locale" content="en_US">', false)
            ->assertSee('<link rel="alternate" hreflang="zh-Hans" href="'.url('/zh/trips').'">', false);
    }

    public function test_chinese_trip_page_resolves_from_the_stripped_path(): void
    {
        Trip::create([
            'title' => 'เขาช้างเผือก 2 วัน 1 คืน',
            'slug' => 'khao-chang-phueak',
            'type' => 'trekking',
            'location' => 'กาญจนบุรี',
            'description' => 'เดินป่าสันเขาช้างเผือก',
            'difficulty' => 'hard',
            'duration_days' => 2,
            'max_participants' => 12,
            'price_per_person' => 3500,
            'status' => 'active',
        ]);

        $this->get('/zh')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="'.url('/zh').'">', false);

        $this->get('/zh/trips/khao-chang-phueak')
            ->assertOk()
            ->assertSee('<title>เขาช้างเผือก 2 วัน 1 คืน - 徒步行程 | Luilaykhao</title>', false)
            ->assertSee('<link rel="canonical" href="'.url('/zh/trips/khao-chang-phueak').'">', false);
    }

    public function test_zh_prefix_is_only_a_whole_path_segment(): void
    {
        $this->assertSame(SiteLocale::CHINESE, SiteLocale::fromPath('zh'));
        $this->assertSame(SiteLocale::CHINESE, SiteLocale::fromPath('zh/trips'));
        $this->assertSame(SiteLocale::THAI, SiteLocale::fromPath('zhongshan'));
        $this->assertSame('/', SiteLocale::strip('zh'));
        $this->assertSame('/trips/x', SiteLocale::strip('zh/trips/x'));
        $this->assertSame('/zhongshan', SiteLocale::strip('zhongshan'));
        $this->assertSame(url('/zh/trips'), SiteLocale::url('/en/trips', SiteLocale::CHINESE));
    }

    public function test_chinese_text_falls_back_to_english_then_thai(): void
    {
        SiteLocale::serve(SiteLocale::CHINESE);

        // ภาษาของ request เป็นอังกฤษ (เนื้อหา วันที่) แต่หน้าเป็นจีน
        $this->assertSame('en', app()->getLocale());
        $this->assertSame(SiteLocale::CHINESE, SiteLocale::current());
        $this->assertSame('全部行程', SiteLocale::text('ทริปทั้งหมด'));
        $this->assertSame('ข้อความที่ไม่มีคำแปล', SiteLocale::text('ข้อความที่ไม่มีคำแปล'));

        // เปลี่ยนภาษาของ request ทีหลัง (เช่น API ใน request ถัดไป) ไม่ค้างเป็นจีน
        app()->setLocale('th');
        $this->assertSame(SiteLocale::THAI, SiteLocale::current());

        SiteLocale::serve(SiteLocale::ENGLISH);
        $this->assertSame(SiteLocale::ENGLISH, SiteLocale::current());
        $this->assertSame('All trips', SiteLocale::text('ทริปทั้งหมด'));
    }

    public function test_sitemap_lists_chinese_pages(): void
    {
        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('<loc>'.url('/zh/trips').'</loc>', false)
            ->assertSee('hreflang="zh-Hans"', false);
    }
}
