<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Place;
use App\Models\Review;
use App\Models\SchedulePickupPoint;
use App\Models\Setting;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The SPA sets its own head tags, but only after Vue boots. These assertions all
 * run against the raw response body — exactly what Facebook, LINE and Twitter
 * read, and all they will ever read.
 */
class SeoMetaTest extends TestCase
{
    use RefreshDatabase;

    private function makeTrip(array $attributes = []): Trip
    {
        return Trip::create(array_merge([
            'title' => 'เขาช้างเผือก 2 วัน 1 คืน',
            'slug' => 'khao-chang-phueak',
            'type' => 'trekking',
            'location' => 'กาญจนบุรี',
            'description' => 'เดินป่าสันเขาช้างเผือก วิวสันหญ้าสวยที่สุดแห่งหนึ่งของไทย',
            'difficulty' => 'hard',
            'duration_days' => 2,
            'max_participants' => 12,
            'price_per_person' => 3500,
            'cover_image' => 'trips/khao-chang.jpg',
            'status' => 'active',
        ], $attributes));
    }

    private function makeSchedule(Trip $trip, string $departure, array $attributes = []): TripSchedule
    {
        return TripSchedule::create(array_merge([
            'trip_id' => $trip->id,
            'departure_date' => $departure,
            'return_date' => $departure,
            'total_seats' => 12,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ], $attributes));
    }

    /** Reviews hang off a booking, so a trip needs a round and a booking first. */
    private function makeReview(Trip $trip, User $user, int $rating, bool $approved): Review
    {
        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => '2026-05-08',
            'return_date' => '2026-05-09',
            'total_seats' => 12,
            'booked_seats' => 1,
            'transport_type' => 'van',
            'status' => 'open',
        ]);

        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $user->id,
            'schedule_id' => $schedule->id,
            'status' => 'confirmed',
            'total_amount' => 3500,
            'paid_amount' => 3500,
        ]);

        return Review::create([
            'user_id' => $user->id,
            'booking_id' => $booking->id,
            'trip_id' => $trip->id,
            'rating' => $rating,
            'comment' => 'ดีมาก',
            'is_approved' => $approved,
        ]);
    }

    /** Pull one meta tag's content out of raw HTML. */
    private function meta(string $html, string $attribute, string $name): ?string
    {
        $pattern = '/<meta '.$attribute.'="'.preg_quote($name, '/').'" content="([^"]*)"/';

        return preg_match($pattern, $html, $matches) ? html_entity_decode($matches[1]) : null;
    }

    /** @return array<int, array<string, mixed>> every JSON-LD block on the page */
    private function jsonLdBlocks(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);

        return array_map(fn ($json) => json_decode($json, true), $matches[1]);
    }

    private function jsonLdOfType(string $html, string $type): ?array
    {
        foreach ($this->jsonLdBlocks($html) as $block) {
            // A block may carry several types at once (a trip is a Product too).
            if (in_array($type, (array) ($block['@type'] ?? []), true)) {
                return $block;
            }
        }

        return null;
    }

    public function test_a_trip_page_carries_the_trips_own_title_and_cover_photo(): void
    {
        $trip = $this->makeTrip();

        $html = $this->get('/trips/'.$trip->slug)->assertOk()->getContent();

        $this->assertStringContainsString('<title>เขาช้างเผือก 2 วัน 1 คืน - ทริปเดินป่า | ลุยเลเขา Luilaykhao</title>', $html);
        $this->assertSame('เขาช้างเผือก 2 วัน 1 คืน - ทริปเดินป่า | ลุยเลเขา', $this->meta($html, 'property', 'og:title'));
        $this->assertStringContainsString('khao-chang.jpg', $this->meta($html, 'property', 'og:image'));
        $this->assertStringContainsString('khao-chang.jpg', $this->meta($html, 'name', 'twitter:image'));
        $this->assertSame('product', $this->meta($html, 'property', 'og:type'));
        $this->assertStringContainsString('/trips/khao-chang-phueak', $this->meta($html, 'property', 'og:url'));
    }

    public function test_a_trip_description_mentions_where_and_how_much(): void
    {
        $trip = $this->makeTrip();

        $html = $this->get('/trips/'.$trip->slug)->getContent();
        $description = $this->meta($html, 'name', 'description');

        $this->assertStringContainsString('กาญจนบุรี', $description);
        $this->assertStringContainsString('฿3,500', $description);
        $this->assertSame($description, $this->meta($html, 'property', 'og:description'));
    }

    public function test_a_trip_page_emits_its_price_for_the_share_card(): void
    {
        $trip = $this->makeTrip();

        $html = $this->get('/trips/'.$trip->slug)->getContent();

        $this->assertSame('3500', $this->meta($html, 'property', 'product:price:amount'));
        $this->assertSame('THB', $this->meta($html, 'property', 'product:price:currency'));
    }

    public function test_a_trip_page_emits_tourist_trip_structured_data(): void
    {
        $trip = $this->makeTrip();

        $block = $this->jsonLdOfType($this->get('/trips/'.$trip->slug)->getContent(), 'TouristTrip');

        $this->assertNotNull($block);
        $this->assertSame('เขาช้างเผือก 2 วัน 1 คืน', $block['name']);
        $this->assertEquals(3500, $block['offers']['price']);
        $this->assertSame('THB', $block['offers']['priceCurrency']);
        $this->assertSame('P2D', $block['duration']);
        $this->assertSame('กาญจนบุรี', $block['itinerary']['name']);
    }

    /** การ์ดแชร์ คำอธิบาย และ JSON-LD ต้องบอกราคาเดียวกับหน้าทริป = จุดรับที่ถูกที่สุด */
    public function test_the_advertised_price_is_the_cheapest_pickup_point(): void
    {
        $trip = $this->makeTrip();
        $round = $this->makeSchedule($trip, now('Asia/Bangkok')->addMonth()->toDateString());
        SchedulePickupPoint::create([
            'schedule_id' => $round->id,
            'region' => 'bangkok',
            'region_label' => 'กรุงเทพฯ',
            'pickup_location' => 'หมอชิต',
            'price' => 3700,
        ]);

        $html = $this->get('/trips/'.$trip->slug)->assertOk()->getContent();

        $this->assertSame('3700', $this->meta($html, 'property', 'product:price:amount'));
        $this->assertStringContainsString('฿3,700', $this->meta($html, 'name', 'description'));
        $this->assertEquals(3700, $this->jsonLdOfType($html, 'TouristTrip')['offers'][0]['price']);
    }

    /** A round on sale is an offer, and it is the round that carries the price. */
    public function test_each_round_on_sale_becomes_its_own_offer(): void
    {
        $trip = $this->makeTrip();
        $departure = now('Asia/Bangkok')->addMonth()->toDateString();
        $this->makeSchedule($trip, $departure, ['price_override' => 3900]);
        $this->makeSchedule($trip, now('Asia/Bangkok')->addMonths(2)->toDateString());

        $block = $this->jsonLdOfType($this->get('/trips/'.$trip->slug)->getContent(), 'TouristTrip');

        $this->assertCount(2, $block['offers']);
        $this->assertEquals(3900, $block['offers'][0]['price']);
        $this->assertEquals(3500, $block['offers'][1]['price']);
        $this->assertSame('https://schema.org/InStock', $block['offers'][0]['availability']);
        $this->assertSame($departure, $block['offers'][0]['validThrough']);
    }

    /**
     * The old block claimed InStock for every trip forever, including ones whose
     * last round left months ago. Google can disprove that from the page itself,
     * and a block it disproves is a block it drops.
     */
    public function test_a_trip_with_nothing_scheduled_does_not_claim_to_be_available(): void
    {
        $trip = $this->makeTrip();

        $block = $this->jsonLdOfType($this->get('/trips/'.$trip->slug)->getContent(), 'TouristTrip');

        $this->assertSame('https://schema.org/OutOfStock', $block['offers']['availability']);
    }

    public function test_a_round_with_no_seats_left_is_advertised_as_sold_out(): void
    {
        $trip = $this->makeTrip();
        $this->makeSchedule($trip, now('Asia/Bangkok')->addMonth()->toDateString(), [
            'total_seats' => 12,
            'booked_seats' => 12,
        ]);

        $block = $this->jsonLdOfType($this->get('/trips/'.$trip->slug)->getContent(), 'TouristTrip');

        $this->assertSame('https://schema.org/SoldOut', $block['offers'][0]['availability']);
    }

    /**
     * The number used to be a literal in the class. Changing it at
     * /admin/settings left every search result quoting the old one.
     */
    public function test_the_provider_phone_follows_the_settings_page(): void
    {
        $trip = $this->makeTrip();
        Setting::put(SiteSettings::KEY, ['support_phone' => '0812345678']);

        $block = $this->jsonLdOfType($this->get('/trips/'.$trip->slug)->getContent(), 'TouristTrip');

        $this->assertSame('+66812345678', $block['provider']['telephone']);
    }

    /**
     * Google discards a whole structured-data block that claims a rating with no
     * reviews behind it, so an unreviewed trip must not claim one.
     */
    public function test_an_unreviewed_trip_claims_no_rating(): void
    {
        $trip = $this->makeTrip();

        $block = $this->jsonLdOfType($this->get('/trips/'.$trip->slug)->getContent(), 'TouristTrip');

        $this->assertArrayNotHasKey('aggregateRating', $block);
    }

    public function test_a_reviewed_trip_reports_its_rating(): void
    {
        $trip = $this->makeTrip();
        $user = User::factory()->create();

        foreach ([5, 4] as $rating) {
            $this->makeReview($trip, $user, $rating, approved: true);
        }

        // An unapproved review must not move the number a customer sees.
        $this->makeReview($trip, $user, 1, approved: false);

        $block = $this->jsonLdOfType($this->get('/trips/'.$trip->slug)->getContent(), 'TouristTrip');

        $this->assertSame('4.5', $block['aggregateRating']['ratingValue']);
        $this->assertSame(2, $block['aggregateRating']['reviewCount']);

        // Google only accepts a rating on the types it lists for review snippets.
        // TouristTrip is not one of them: on its own, Search Console reports
        // "Invalid object type for field <parent_node>".
        $this->assertContains('Product', (array) $block['@type']);
    }

    public function test_trip_faqs_become_faq_structured_data(): void
    {
        $trip = $this->makeTrip([
            'faqs' => [
                ['question' => 'ต้องเตรียมอะไรบ้าง', 'answer' => 'เป้ 30 ลิตร รองเท้าเดินป่า และไฟฉาย'],
                ['question' => 'มีสัญญาณโทรศัพท์ไหม', 'answer' => 'มีเป็นช่วง ๆ ครับ'],
            ],
        ]);

        $block = $this->jsonLdOfType($this->get('/trips/'.$trip->slug)->getContent(), 'FAQPage');

        $this->assertNotNull($block);
        $this->assertCount(2, $block['mainEntity']);
        $this->assertSame('ต้องเตรียมอะไรบ้าง', $block['mainEntity'][0]['name']);
    }

    public function test_half_filled_faqs_do_not_emit_an_empty_block(): void
    {
        $trip = $this->makeTrip(['faqs' => [['question' => 'ยังไม่ได้ตอบ', 'answer' => '']]]);

        $html = $this->get('/trips/'.$trip->slug)->getContent();

        $this->assertNull($this->jsonLdOfType($html, 'FAQPage'));
        foreach ($this->jsonLdBlocks($html) as $block) {
            $this->assertNotEmpty($block, 'An empty JSON-LD block was rendered.');
        }
    }

    public function test_a_trip_page_has_a_breadcrumb_ending_at_the_trip(): void
    {
        $trip = $this->makeTrip();

        $crumbs = $this->jsonLdOfType($this->get('/trips/'.$trip->slug)->getContent(), 'BreadcrumbList');

        $this->assertNotNull($crumbs);
        $this->assertCount(3, $crumbs['itemListElement']);
        $this->assertSame('เขาช้างเผือก 2 วัน 1 คืน', $crumbs['itemListElement'][2]['name']);
    }

    /**
     * เส้นทางของหน้า static คือ หน้าแรก › หน้านี้ — ไม่ใช่เมนูทั้งเว็บ
     *
     * ก่อนหน้านี้ shell พิมพ์ BreadcrumbList ก้อนเดียวกันทุกหน้า ผลค้นหาของหน้าแรก
     * บน Google จึงแสดง path ที่ลงท้ายด้วย ติดต่อเรา
     */
    public function test_a_static_page_breadcrumb_ends_at_that_page(): void
    {
        $crumbs = $this->jsonLdOfType($this->get('/contact')->getContent(), 'BreadcrumbList');

        $this->assertNotNull($crumbs);
        $this->assertCount(2, $crumbs['itemListElement']);
        $this->assertSame('หน้าแรก', $crumbs['itemListElement'][0]['name']);
        $this->assertSame('ติดต่อเรา', $crumbs['itemListElement'][1]['name']);
        $this->assertSame(url('/contact'), $crumbs['itemListElement'][1]['item']);
    }

    /** ชื่อในเส้นทางเป็นชื่อหน้า ไม่ใช่ title ที่มีคีย์เวิร์ดต่อท้ายหลัง | */
    public function test_a_breadcrumb_name_drops_the_keyword_tail_of_the_title(): void
    {
        $crumbs = $this->jsonLdOfType($this->get('/trips')->getContent(), 'BreadcrumbList');

        $this->assertSame('ค้นหาทริปทั้งหมด', $crumbs['itemListElement'][1]['name']);
    }

    /** หน้ารวมทริปบอก Google ว่าเป็นรายการทริปอะไร — ทริปที่ปิดไม่อยู่ในรายการ */
    public function test_the_trips_page_lists_open_trips_as_an_item_list(): void
    {
        $this->makeTrip()->forceFill(['views_count' => 5])->saveQuietly();
        $this->makeTrip(['title' => 'ภูกระดึง', 'slug' => 'phu-kradueng'])->forceFill(['views_count' => 50])->saveQuietly();
        $this->makeTrip(['title' => 'ทริปปิด', 'slug' => 'closed-trip', 'status' => 'inactive']);

        $list = $this->jsonLdOfType($this->get('/trips')->getContent(), 'ItemList');

        $this->assertNotNull($list);
        $this->assertSame(2, $list['numberOfItems']);
        $this->assertSame('ภูกระดึง', $list['itemListElement'][0]['name'], 'คนดูมากก่อน');
        $this->assertSame(url('/trips/phu-kradueng'), $list['itemListElement'][0]['url']);
        $this->assertSame(2, $list['itemListElement'][1]['position']);
    }

    public function test_the_places_page_lists_published_places(): void
    {
        Place::create(['name' => 'ภูกระดึง', 'slug' => 'phu-kradueng', 'type' => 'mountain', 'status' => 'published']);
        Place::create(['name' => 'ร่าง', 'slug' => 'draft-place', 'type' => 'mountain', 'status' => 'draft']);

        $list = $this->jsonLdOfType($this->get('/places')->getContent(), 'ItemList');

        $this->assertSame(1, $list['numberOfItems']);
        $this->assertSame(url('/places/phu-kradueng'), $list['itemListElement'][0]['url']);
    }

    public function test_an_empty_listing_declares_no_item_list(): void
    {
        $this->assertNull($this->jsonLdOfType($this->get('/trips')->getContent(), 'ItemList'));
        $this->assertNull($this->jsonLdOfType($this->get('/contact')->getContent(), 'ItemList'));
    }

    public function test_the_home_page_has_no_breadcrumb_at_all(): void
    {
        $this->assertNull($this->jsonLdOfType($this->get('/')->getContent(), 'BreadcrumbList'));
    }

    public function test_a_noindex_page_declares_no_breadcrumb(): void
    {
        $this->assertNull($this->jsonLdOfType($this->get('/login')->getContent(), 'BreadcrumbList'));
        $this->assertNull($this->jsonLdOfType($this->get('/my-bookings')->getContent(), 'BreadcrumbList'));
    }

    public function test_an_unknown_path_declares_no_breadcrumb(): void
    {
        $this->assertNull($this->jsonLdOfType($this->get('/no-such-page')->getContent(), 'BreadcrumbList'));
    }

    public function test_an_unknown_trip_slug_falls_back_to_the_site_defaults(): void
    {
        $html = $this->get('/trips/no-such-trip')->assertOk()->getContent();

        $this->assertStringContainsString(config('seo.default.title'), $html);
        $this->assertSame('website', $this->meta($html, 'property', 'og:type'));
        $this->assertStringContainsString('og-share.jpg', $this->meta($html, 'property', 'og:image'));
    }

    /**
     * The share card is drawn 1200×630 (1.91:1). The square logo used to be
     * the fallback, and LINE/Facebook centre-cropped its wordmark away.
     */
    public function test_the_fallback_share_image_is_the_size_the_card_draws(): void
    {
        $file = public_path(strtok(config('seo.fallback_image'), '?'));

        $this->assertFileExists($file);
        [$width, $height] = getimagesize($file);
        $this->assertSame([1200, 630], [$width, $height]);
    }

    public function test_a_place_page_carries_the_places_own_meta(): void
    {
        $place = Place::create([
            'name' => 'ภูกระดึง',
            'slug' => 'phu-kradueng',
            'type' => 'mountain',
            'province' => 'เลย',
            'park' => 'อุทยานแห่งชาติภูกระดึง',
            'summary' => 'ภูเขายอดตัดที่มีทุ่งหญ้ากว้างบนหลังแป',
            'latitude' => 16.86,
            'longitude' => 101.79,
            'cover_image' => 'places/phu-kradueng.jpg',
            'status' => 'published',
        ]);

        $html = $this->get('/places/'.$place->slug)->assertOk()->getContent();

        $this->assertStringContainsString('ภูกระดึง', $this->meta($html, 'property', 'og:title'));
        $this->assertStringContainsString('phu-kradueng.jpg', $this->meta($html, 'property', 'og:image'));

        $block = $this->jsonLdOfType($html, 'TouristAttraction');
        $this->assertSame('ภูกระดึง', $block['name']);
        $this->assertSame(16.86, $block['geo']['latitude']);
        $this->assertSame('เลย', $block['address']['addressRegion']);
    }

    public function test_a_static_page_uses_its_configured_copy(): void
    {
        $html = $this->get('/faq')->assertOk()->getContent();

        $this->assertStringContainsString('คำถามที่พบบ่อย (FAQ) | ลุยเลเขา Luilaykhao', $html);
        $this->assertSame($this->expectedDescription('/faq'), $this->meta($html, 'name', 'description'));
    }

    public function test_the_homepage_keeps_the_site_default_copy(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame($this->expectedDescription('/'), $this->meta($html, 'name', 'description'));
        $this->assertSame(url('/'), $this->meta($html, 'property', 'og:url'));
    }

    /**
     * Share cards cut long titles to 2–3 lines, so a brand name at the end
     * never showed — the homepage puts it first.
     */
    public function test_the_homepage_title_starts_with_the_brand(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<title>ลุยเลเขา Luilaykhao | จองทริปเดินป่า ดำน้ำตื้น เช่ารถตู้นำเที่ยว ทั่วไทยและต่างประเทศ</title>', $html);
        $this->assertSame('ลุยเลเขา | จองทริปเดินป่า ดำน้ำตื้น เช่ารถตู้นำเที่ยว ทั่วไทยและต่างประเทศ', $this->meta($html, 'property', 'og:title'));
        $this->assertSame($this->meta($html, 'property', 'og:title'), $this->meta($html, 'name', 'twitter:title'));
    }

    public function test_the_english_homepage_title_also_starts_with_the_brand(): void
    {
        $html = $this->get('/en')->assertOk()->getContent();

        $this->assertSame('Luilaykhao | Book hiking, snorkelling and van tours in Thailand and abroad', $this->meta($html, 'property', 'og:title'));
    }

    public function test_other_pages_keep_the_brand_at_the_end(): void
    {
        $html = $this->get('/faq')->assertOk()->getContent();

        $this->assertStringEndsWith(' | ลุยเลเขา', $this->meta($html, 'property', 'og:title'));
    }

    /**
     * A customer's own booking or payment URL should never end up in an index,
     * and the crawler that finds one has no JavaScript to tell it so.
     */
    public function test_personal_urls_are_noindex_in_the_raw_html(): void
    {
        foreach (['/booking/12', '/payment/LLK-20260101-0001', '/my-bookings', '/reset-password'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertSame(
                'noindex, nofollow',
                $this->meta($html, 'name', 'robots'),
                "{$path} was left indexable.",
            );
        }
    }

    public function test_partner_dashboard_and_secret_links_are_noindex(): void
    {
        foreach (['/partner/dashboard', '/partner/dashboard/links', '/host/abc123', '/stays/bookings/LLK-STAY-260101-0001', '/van-hire/bookings/LLK-VAN-260101-0001'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertSame('noindex, nofollow', $this->meta($html, 'name', 'robots'), "{$path} was left indexable.");
        }
    }

    public function test_public_pages_stay_indexable(): void
    {
        // /partner = หน้าชวนสมัครพาร์ทเนอร์ (สาธารณะ) — เคยมี key ซ้ำใน config/seo.php ตัวหนึ่งเป็น noindex
        foreach (['/', '/trips', '/about', '/faq', '/partner'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertStringStartsWith('index, follow', $this->meta($html, 'name', 'robots'), $path);
        }
    }

    /**
     * Exactly one of each — a second og:title in the same document leaves the
     * unfurler to pick, and they do not all pick the same one.
     */
    public function test_share_tags_are_not_duplicated(): void
    {
        $trip = $this->makeTrip();
        $html = $this->get('/trips/'.$trip->slug)->getContent();

        foreach (['og:title', 'og:description', 'og:image', 'og:url', 'og:type'] as $property) {
            $this->assertSame(
                1,
                substr_count($html, '<meta property="'.$property.'"'),
                "{$property} appears more than once.",
            );
        }

        $this->assertSame(1, substr_count($html, '<title>'));
    }

    public function test_a_title_with_quotes_cannot_break_out_of_the_attribute(): void
    {
        $trip = $this->makeTrip(['title' => 'ทริป "สุดขอบฟ้า" <script>alert(1)</script>']);

        $html = $this->get('/trips/'.$trip->slug)->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&quot;', $html);
    }

    /**
     * คำโปรยของหน้าตาม config หลังแทน `:licence` แล้ว
     *
     * เลขที่ใบอนุญาตย้ายไปอยู่ในหน้าตั้งค่าของแอดมิน ตัว config จึงเก็บเป็น
     * placeholder ไว้ เพราะมันถูก cache (config:cache) และอ่านฐานข้อมูลไม่ได้
     */
    private function expectedDescription(string $path): string
    {
        return str_replace(
            ':licence',
            SiteSettings::licenceNo(),
            config("seo.pages.{$path}.description"),
        );
    }
}
