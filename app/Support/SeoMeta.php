<?php

namespace App\Support;

use App\Models\Place;
use App\Models\Stay;
use App\Models\Trip;
use App\Models\TripPost;
use App\Models\TripSchedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Works out the title, description, share image and structured data for a URL
 * the SPA owns, so those tags can be in the HTML before any JavaScript runs.
 *
 * Why this exists: the Vue app already sets all of this through @unhead, but it
 * sets it *after* boot. Google renders JS and sees it; Facebook, LINE, Twitter,
 * Messenger and every other unfurler do not — they read the response body once
 * and stop. Until now every trip shared into a LINE group unfurled as the same
 * company logo and the same generic sentence, whatever the trip was.
 *
 * Kept deliberately parallel to the SPA's own head config: TripDetailPage.vue
 * builds the same title shape, the same description and the same TouristTrip
 * JSON-LD. If you change one, change the other.
 */
class SeoMeta
{
    /** จำนวนรายการสูงสุดใน ItemList ของหน้ารวม — พอให้ Google เห็นว่าเป็นหน้ารวมอะไร ไม่ต้องครบทุกแถว */
    private const LISTING_LIMIT = 30;

    /** How trip types read in a title. */
    private const TRIP_TYPE_LABELS = [
        'trekking' => 'เดินป่า',
        'snorkeling' => 'ดำน้ำตื้น',
        'van' => 'เช่ารถตู้นำเที่ยว',
    ];

    /** หัวเรื่องหน้าทริปบน /en */
    private const TRIP_TYPE_LABELS_EN = [
        'trekking' => 'Hiking trip',
        'snorkeling' => 'Snorkelling trip',
        'van' => 'Van tour',
    ];

    /** หัวเรื่องหน้าทริปบน /zh */
    private const TRIP_TYPE_LABELS_ZH = [
        'trekking' => '徒步行程',
        'snorkeling' => '浮潜行程',
        'van' => '面包车包车游',
    ];

    /**
     * @return array{
     *     title: string, og_title: string, description: string, robots: string,
     *     canonical: string, image: string, image_alt: string, type: string,
     *     extra: array<string, string>, json_ld: array<int, array<string, mixed>>
     * }
     */
    public static function for(string $path, ?Trip $trip = null, ?array $calendar = null, ?TripPost $post = null): array
    {
        $path = '/'.trim($path, '/');

        // โพสต์/เรื่องเล่าในฟีดนักเดินทาง — route หาโพสต์มาให้แล้ว (body ใช้ตัวเดียวกัน)
        if ($post !== null) {
            return self::post($post, $path);
        }

        // ปฏิทินทริป — หน้าที่ถูกแปะในไลน์มากที่สุดรองจากหน้าทริป และเนื้อหาของมัน
        // เปลี่ยนทุกเดือน คำโปรยจึงต้องมาจากข้อมูลจริง ไม่ใช่ประโยคคงที่ใน config
        if ($calendar !== null) {
            return self::calendar($calendar, $path);
        }

        if ($slug = PageTrip::slugFrom($path)) {
            // The caller usually resolved the trip already (the shell needs the
            // same row); looking it up again would double the queries on the
            // most-visited page on the site.
            $resolved = self::trip($trip ?: Trip::where('slug', $slug)->first(), $path);
            if ($resolved) {
                return $resolved;
            }
        }

        if (preg_match('#^/places/([^/]+)$#', $path, $matches)) {
            $resolved = self::place(urldecode($matches[1]), $path);
            if ($resolved) {
                return $resolved;
            }
        }

        if (preg_match('#^/stays/([^/]+)$#', $path, $matches) && ! in_array($matches[1], ['bookings', 'saved'], true)) {
            $resolved = self::stay(urldecode($matches[1]), $path);
            if ($resolved) {
                return $resolved;
            }
        }

        return self::staticPage($path);
    }

    /**
     * A trip: the page that actually gets shared. Carries its own cover photo,
     * its real price, and the rating that earns a stars row in Google results.
     */
    private static function trip(?Trip $trip, string $path): ?array
    {
        if (! $trip) {
            return null;
        }

        $typeLabel = self::TRIP_TYPE_LABELS[$trip->type] ?? 'ท่องเที่ยว';
        $title = match (SiteLocale::current()) {
            SiteLocale::ENGLISH => $trip->tr('title').' - '.(self::TRIP_TYPE_LABELS_EN[$trip->type] ?? 'Trip'),
            SiteLocale::CHINESE => $trip->tr('title').' - '.(self::TRIP_TYPE_LABELS_ZH[$trip->type] ?? '行程'),
            default => $trip->tr('title').' - ทริป'.$typeLabel,
        };
        $image = MediaDisk::url($trip->cover_image) ?: self::fallbackImage();
        $canonical = url($path);

        // One aggregate rather than a separate avg() and count(): this runs on
        // every load of the most-visited page on the site.
        $reviews = $trip->reviews()
            ->where('is_approved', true)
            ->selectRaw('avg(rating) as average, count(*) as total')
            ->first();

        $jsonLd = [self::tripJsonLd(
            $trip,
            $canonical,
            $image,
            $typeLabel,
            (float) ($reviews->average ?? 0),
            (int) ($reviews->total ?? 0),
        )];

        // faqJsonLd yields [] when every entry is half-filled, which would emit a
        // bare "[]" script tag — worse than no FAQ markup at all.
        $faqJsonLd = self::faqJsonLd($trip->tr('faqs') ?? []);
        if ($faqJsonLd !== []) {
            $jsonLd[] = $faqJsonLd;
        }

        $jsonLd[] = self::breadcrumbJsonLd([
            SiteLocale::text('หน้าแรก') => SiteLocale::url('/'),
            SiteLocale::text('ค้นหาทริปทั้งหมด') => SiteLocale::url('/trips'),
            $trip->tr('title') => $canonical,
        ]);

        return self::assemble([
            'title' => $title,
            'description' => self::tripDescription($trip),
            'canonical' => $canonical,
            'image' => $image,
            'image_alt' => $trip->tr('title').(SiteLocale::isForeign() ? ' - Luilaykhao' : ' - ลุยเลเขา'),
            'type' => 'product',
            'extra' => [
                'product:price:amount' => (string) (float) $trip->price_per_person,
                'product:price:currency' => 'THB',
            ],
            'json_ld' => $jsonLd,
        ]);
    }

    private static function place(string $slug, string $path): ?array
    {
        $place = Place::where('slug', $slug)->first();

        if (! $place) {
            return null;
        }

        $canonical = url($path);
        $image = $place->coverUrl() ?: self::fallbackImage();

        $where = collect([$place->park, $place->province])->filter()->implode(' ');
        $description = Str::limit(strip_tags((string) ($place->summary ?: $place->description)), 155)
            ?: trim($place->name.' '.$where.' ข้อมูลความสูง ระยะเดิน ระดับความยาก และช่วงเวลาที่ควรไป');

        return self::assemble([
            'title' => $place->name.($where ? ' '.$where : ''),
            'description' => $description,
            'canonical' => $canonical,
            'image' => $image,
            'image_alt' => $place->name.' - ลุยเลเขา',
            'type' => 'article',
            'json_ld' => [
                self::placeJsonLd($place, $canonical, $image),
                self::breadcrumbJsonLd([
                    'หน้าแรก' => url('/'),
                    'สถานที่ธรรมชาติในไทย' => url('/places'),
                    $place->name => $canonical,
                ]),
            ],
        ]);
    }

    /**
     * โพสต์ในฟีดนักเดินทาง — เรื่องเล่าที่ถูกแชร์ต้องขึ้นรูปปก หัวข้อ และคำโปรยจริง
     */
    private static function post(TripPost $post, string $path): array
    {
        $canonical = SiteLocale::url($path);
        $heading = PostShell::heading($post);
        $image = $post->coverPhoto()['url'] ?? null;
        $tripTitle = (string) $post->trip?->tr('title');
        $description = $post->excerpt(155)
            ?: SiteLocale::text('รูปจริงจากทริป {trip} โดยคนที่ไปมาแล้ว', ['trip' => $tripTitle]);

        return self::assemble([
            'title' => $heading,
            'description' => $description,
            'canonical' => $canonical,
            'image' => $image ?: self::fallbackImage(),
            'image_alt' => $heading,
            'type' => 'article',
            'json_ld' => [
                array_filter([
                    '@context' => 'https://schema.org',
                    '@type' => $post->isStory() ? 'BlogPosting' : 'SocialMediaPosting',
                    'headline' => mb_substr($heading, 0, 110),
                    'description' => $description,
                    'image' => $image,
                    'url' => $canonical,
                    'datePublished' => $post->created_at?->toIso8601String(),
                    'dateModified' => $post->updated_at?->toIso8601String(),
                    'author' => ['@type' => 'Person', 'name' => PostShell::authorName($post)],
                    'about' => $post->trip ? [
                        '@type' => 'TouristTrip',
                        'name' => $tripTitle,
                        'url' => SiteLocale::url('/trips/'.$post->trip->slug),
                    ] : null,
                ]),
                self::breadcrumbJsonLd([
                    SiteLocale::text('หน้าแรก') => SiteLocale::url('/'),
                    SiteLocale::text('ฟีดจากนักเดินทาง') => SiteLocale::url('/feed'),
                    $heading => $canonical,
                ]),
            ],
        ]);
    }

    /** ที่พักชุมชน — ลิงก์ที่ทีมงาน/เจ้าของแชร์ใน LINE ต้องขึ้นรูปและชื่อที่พักจริง */
    private static function stay(string $slug, string $path): ?array
    {
        $stay = Stay::active()->where('slug', $slug)->first();

        if (! $stay) {
            return null;
        }

        $canonical = url($path);
        $image = $stay->coverUrl() ?: self::fallbackImage();
        $where = collect([$stay->community_name, $stay->province])->filter()->implode(' ');
        $description = Str::limit(strip_tags((string) ($stay->summary ?: $stay->description)), 155)
            ?: trim($stay->typeLabel().' '.$stay->name.' '.$where.' จองผ่านลุยเลเขา');

        return self::assemble([
            'title' => $stay->name.($where ? ' '.$where : '').' | ที่พักชุมชน',
            'description' => $description,
            'canonical' => $canonical,
            'image' => $image,
            'image_alt' => $stay->name.' - ลุยเลเขา',
            'type' => 'article',
            'json_ld' => [
                array_filter([
                    '@context' => 'https://schema.org',
                    '@type' => 'LodgingBusiness',
                    'name' => $stay->name,
                    'description' => $description,
                    'url' => $canonical,
                    'image' => $image,
                    'address' => array_filter([
                        '@type' => 'PostalAddress',
                        'addressLocality' => $stay->district,
                        'addressRegion' => $stay->province,
                        'addressCountry' => 'TH',
                    ]),
                    'geo' => $stay->latitude && $stay->longitude ? [
                        '@type' => 'GeoCoordinates',
                        'latitude' => $stay->latitude,
                        'longitude' => $stay->longitude,
                    ] : null,
                    'aggregateRating' => $stay->rating_count > 0 ? [
                        '@type' => 'AggregateRating',
                        'ratingValue' => (float) $stay->rating_avg,
                        'reviewCount' => (int) $stay->rating_count,
                    ] : null,
                ]),
                self::breadcrumbJsonLd([
                    'หน้าแรก' => url('/'),
                    'ที่พักชุมชน' => url('/stays'),
                    $stay->name => $canonical,
                ]),
            ],
        ]);
    }

    /**
     * ปฏิทินทริปของเดือนหนึ่ง
     *
     * รูปที่ใช้พรีวิวคือปกของทริปแรกในเดือน ไม่ใช่โลโก้บริษัท — ลิงก์ที่ขึ้นเป็น
     * ภาพภูเขาจริงถูกกดมากกว่าลิงก์ที่ขึ้นเป็นโลโก้เดิมทุกเดือนอย่างเห็นได้ชัด
     *
     * @param  array<string, mixed>  $calendar
     */
    private static function calendar(array $calendar, string $path): array
    {
        $summary = $calendar['summary'];
        // ป้ายเดือนมาจาก TripCalendarService ในภาษาของหน้าอยู่แล้ว ("กันยายน 2569" / "September 2026")
        $monthLabel = $calendar['month_label'];
        $canonical = SiteLocale::url($path);
        $title = SiteLocale::text('ทริปเดือน{month_label} | รอบที่เปิดจองทั้งหมด', ['month_label' => $monthLabel]);

        $firstTrip = collect($calendar['hot'])->first()
            ?? collect($calendar['days'])->first()['rounds'][0] ?? null;

        $image = MediaDisk::url($firstTrip['trip']['cover_image'] ?? null) ?: self::fallbackImage();

        return self::assemble([
            'title' => $title,
            'description' => self::calendarDescription($calendar, $summary, $monthLabel),
            'canonical' => $canonical,
            'image' => $image,
            'image_alt' => SiteLocale::text('ทริปเดือน{month_label} - ลุยเลเขา', ['month_label' => $monthLabel]),
            'type' => 'website',
            'json_ld' => [self::breadcrumbJsonLd([
                SiteLocale::text('หน้าแรก') => SiteLocale::url('/'),
                SiteLocale::text('ค้นหาทริปทั้งหมด') => SiteLocale::url('/trips'),
                SiteLocale::text('ทริปเดือน{p}', ['p' => $monthLabel]) => $canonical,
            ])],
        ]);
    }

    /**
     * @param  array<string, mixed>  $calendar
     * @param  array<string, mixed>  $summary
     */
    private static function calendarDescription(array $calendar, array $summary, string $monthLabel): string
    {
        if (($summary['round_count'] ?? 0) === 0) {
            return SiteLocale::text(
                'ยังไม่มีรอบเดินทางเปิดจองในเดือน{month_label} ดูเดือนถัดไปหรือทริปทั้งหมดของลุยเลเขาได้ที่นี่',
                ['month_label' => $monthLabel],
            );
        }

        $names = collect($calendar['days'])
            ->flatMap(fn (array $day) => $day['rounds'])
            ->pluck('trip.title')
            ->unique()
            ->take(4)
            ->implode(' ');

        $params = [
            'month_label' => $monthLabel,
            'trip_count' => $summary['trip_count'],
            'round_count' => $summary['round_count'],
            'price' => number_format((float) $summary['min_price']),
            'names' => $names,
        ];

        return $summary['min_price']
            ? SiteLocale::text('ทริปเดือน{month_label} ของลุยเลเขา {trip_count} ทริป {round_count} รอบ เริ่มต้น {price} บาท — {names} ดูวันว่างและจองออนไลน์ได้เลย', $params)
            : SiteLocale::text('ทริปเดือน{month_label} ของลุยเลเขา {trip_count} ทริป {round_count} รอบ — {names} ดูวันว่างและจองออนไลน์ได้เลย', $params);
    }

    private static function staticPage(string $path): array
    {
        $default = config('seo.default');
        $page = config('seo.pages.'.$path, []);
        $robots = $page['robots'] ?? (self::isPrivatePath($path) ? 'noindex, nofollow' : $default['robots']);

        return self::assemble([
            'title' => $page['title'] ?? $default['title'],
            'description' => $page['description'] ?? $default['description'],
            'canonical' => url($path),
            'image' => self::fallbackImage(),
            'image_alt' => config('seo.fallback_image_alt'),
            'type' => $page['type'] ?? $default['type'],
            'robots' => $robots,
            'brand_first' => $page['brand_first'] ?? false,
            'json_ld' => [
                ...self::staticBreadcrumb($path, $page['title'] ?? null, $robots),
                ...self::listingJsonLd($path),
            ],
        ]);
    }

    /**
     * หน้ารวม /trips และ /places — บอก Google ว่าหน้านี้คือรายการของอะไรบ้าง (ItemList)
     * shell ของ SPA ไม่มีการ์ดให้บอตอ่าน ถ้าไม่ประกาศไว้ หน้ารวมจะดูเหมือนหน้าว่าง
     * เก็บไว้ 10 นาทีต่อภาษา: ชื่อผ่านตัวแปลทีละแถว และสองหน้านี้ถูกเปิดบ่อย
     *
     * @return array<int, array<string, mixed>>
     */
    private static function listingJsonLd(string $path): array
    {
        if (! in_array($path, ['/trips', '/places'], true)) {
            return [];
        }

        $key = 'seo:itemlist:'.$path.':'.SiteLocale::current().':'.ContentLocale::cacheKey();

        return Cache::remember($key, now()->addMinutes(10), function () use ($path) {
            $items = $path === '/trips'
                ? Trip::whereIn('status', ['published', 'active'])
                    ->orderByDesc('views_count')
                    ->limit(self::LISTING_LIMIT)
                    ->get()
                    ->map(fn (Trip $trip) => ['name' => $trip->tr('title'), 'url' => url('/trips/'.$trip->slug)])
                : Place::published()
                    ->orderBy('name')
                    ->limit(self::LISTING_LIMIT)
                    ->get()
                    ->map(fn (Place $place) => ['name' => $place->tr('name'), 'url' => url('/places/'.$place->slug)]);

            if ($items->isEmpty()) {
                return [];
            }

            return [[
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'numberOfItems' => $items->count(),
                'itemListElement' => $items->values()->map(fn (array $item, int $i) => [
                    '@type' => 'ListItem',
                    'position' => $i + 1,
                    'name' => $item['name'],
                    'url' => $item['url'],
                ])->all(),
            ]];
        });
    }

    /**
     * หน้าแรก › ชื่อหน้า — เท่าที่เป็นจริง
     *
     * เมนูบนสุดของเว็บเคยถูกประกาศเป็น BreadcrumbList ก้อนเดียว hardcode ไว้ใน
     * shell ทุกหน้าจึงบอก Google ว่าเส้นทางมาถึงตัวเองคือ หน้าแรก › ทริป ›
     * เกี่ยวกับเรา › ติดต่อเรา ผลคือแม้แต่ผลค้นหาของหน้าแรกก็แสดง path ที่ลงท้าย
     * ด้วย /contact breadcrumb คือเส้นทางมาถึง "หน้านี้" ไม่ใช่รายการเมนู
     *
     * @return array<int, array<string, mixed>>
     */
    private static function staticBreadcrumb(string $path, ?string $title, string $robots): array
    {
        // หน้าแรกไม่มีเส้นทางมาถึงตัวเอง, path ที่ไม่ได้ลงทะเบียนไว้ไม่มีชื่อจะใส่
        // และหน้าที่สั่ง noindex ก็ไม่ควรประกาศตัวเองในผลค้นหาตั้งแต่ต้น
        if ($path === '/' || $title === null || str_contains($robots, 'noindex')) {
            return [];
        }

        return [self::breadcrumbJsonLd([
            'หน้าแรก' => url('/'),
            // ชื่อในเส้นทางใช้ชื่อหน้าสั้น ๆ ไม่ใช่ title ที่ต่อคีย์เวิร์ดไว้ท้ายด้วย |
            trim(Str::before($title, '|')) => url($path),
        ])];
    }

    /**
     * Personal URLs (someone's booking, someone's payment page) that were never
     * meant to be indexed even though they are reachable without a session in
     * the sense a crawler cares about — it will get the SPA shell either way.
     */
    private static function isPrivatePath(string $path): bool
    {
        foreach (config('seo.noindex_prefixes', []) as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * แทนค่าที่แอดมินแก้ได้ในข้อความ SEO
     *
     * เขียน `:licence` `:phone` `:email` `:line` ไว้ใน config/seo.php แทนค่าจริง
     * เพราะ config ถูก cache (config:cache) — ฝังเบอร์ลงไปตรง ๆ แล้ววันที่
     * เปลี่ยนเบอร์ที่ /admin/settings ผลการค้นหาบน Google จะยังโชว์เบอร์เก่า
     * จนกว่าจะ deploy ใหม่ ซึ่งคือปัญหาเดิมที่หน้าตั้งค่าตั้งใจแก้
     */
    private static function withLicence(string $text): string
    {
        if (! str_contains($text, ':')) {
            return $text;
        }

        return strtr($text, [
            ':licence' => SiteSettings::licenceNo(),
            ':phone' => PhoneNumber::display(SiteSettings::supportPhone()),
            ':email' => SiteSettings::supportEmail(),
            ':line' => SiteSettings::supportLine(),
        ]);
    }

    private static function assemble(array $parts): array
    {
        $default = config('seo.default');
        // หน้า /en: ข้อความ SEO ใน config เป็นภาษาไทยชุดเดียวกับ router ของ SPA
        // จึงแปลด้วยคำแปลชุดเดียวกับหน้าเว็บ (ชื่อทริปจากฐานข้อมูลไม่มีคำแปล ผ่านไปตามเดิม)
        $title = SiteLocale::text($parts['title'] ?? $default['title']);
        $foreign = SiteLocale::isForeign();

        // brand_first (หน้าแรก): "ลุยเลเขา | …" แทน "… | ลุยเลเขา" — การ์ดลิงก์ใน
        // LINE/Facebook ตัดชื่อเหลือ 2–3 บรรทัด ชื่อแบรนด์ที่ต่อท้ายจึงหายก่อนเสมอ
        // ตรงกับ titleTemplate ของ App.vue เมื่อ route.meta.brandFirst
        if ($parts['brand_first'] ?? false) {
            $fullTitle = ($foreign ? 'Luilaykhao' : trim(config('seo.title_suffix'), ' |')).' | '.$title;
            $ogTitle = ($foreign ? 'Luilaykhao' : trim(config('seo.og_title_suffix'), ' |')).' | '.$title;
        } else {
            $fullTitle = $title.($foreign ? ' | Luilaykhao' : config('seo.title_suffix'));
            $ogTitle = $title.($foreign ? ' | Luilaykhao' : config('seo.og_title_suffix'));
        }

        return [
            'title' => $fullTitle,
            'og_title' => $ogTitle,
            // `:licence` ถูกแทนตอน request ไม่ใช่ตอนอ่าน config เพราะ config
            // ถูก cache ไว้ (config:cache) การอ่านฐานข้อมูลตรงนั้นจะแช่ค่าเก่าไว้
            // จนกว่าจะ deploy ใหม่ ซึ่งคือปัญหาเดิมที่หน้าตั้งค่าตั้งใจแก้
            'description' => self::withLicence(SiteLocale::text($parts['description'] ?: $default['description'])),
            'robots' => $parts['robots'] ?? $default['robots'],
            'canonical' => $parts['canonical'],
            'image' => $parts['image'],
            'image_alt' => $parts['image_alt'],
            'type' => $parts['type'] ?? $default['type'],
            'extra' => $parts['extra'] ?? [],
            'json_ld' => $parts['json_ld'] ?? [],
        ];
    }

    private static function tripDescription(Trip $trip): string
    {
        // หน้าจีน: ประโยคเป็นจีน ส่วนชื่อทริป/สถานที่/คำบรรยายเป็นฉบับอังกฤษ (ยังไม่มีฉบับจีน)
        if (SiteLocale::isChinese()) {
            $location = $trip->tr('location') ? ' 地点：'.$trip->tr('location').'。' : '';
            $price = $trip->price_per_person
                ? ' ฿'.number_format((float) $trip->price_per_person).' 起。'
                : '';

            return trim($trip->tr('title').' - Luilaykhao。'.$location.$price.' '
                .Str::limit(strip_tags((string) $trip->tr('description')), 120));
        }

        if (SiteLocale::isEnglish()) {
            $location = $trip->tr('location') ? ' Location: '.$trip->tr('location').'.' : '';
            $price = $trip->price_per_person
                ? ' From ฿'.number_format((float) $trip->price_per_person).'.'
                : '';

            return trim($trip->tr('title').' - Luilaykhao.'.$location.$price.' '
                .Str::limit(strip_tags((string) $trip->tr('description')), 120));
        }

        $location = $trip->tr('location') ? ' สถานที่: '.$trip->tr('location') : '';
        $price = $trip->price_per_person
            ? ' ราคาเริ่มต้น ฿'.number_format((float) $trip->price_per_person)
            : '';

        $body = Str::limit(strip_tags((string) $trip->tr('description')), 120);

        return trim($trip->tr('title').' - ลุยเลเขา'.$location.$price.' '.$body);
    }

    private static function tripJsonLd(
        Trip $trip,
        string $canonical,
        string $image,
        string $typeLabel,
        float $rating,
        int $reviewCount,
    ): array {
        $data = [
            '@context' => 'https://schema.org',
            // Product as well: Google accepts aggregateRating only on the types it
            // lists for review snippets. TouristTrip is not one, and on its own
            // Search Console rejects the rating ("Invalid object type for field
            // <parent_node>").
            '@type' => ['TouristTrip', 'Product'],
            'name' => $trip->tr('title'),
            'description' => (string) $trip->tr('description'),
            'url' => $canonical,
            'image' => $image,
            'touristType' => $typeLabel,
            'provider' => [
                '@type' => 'TravelAgency',
                'name' => 'ลุยเลเขา Luilaykhao',
                'url' => url('/'),
                // From settings, not hardcoded: the number is editable at
                // /admin/settings and a stale one here is a stale one in every
                // search result that quotes it.
                'telephone' => PhoneNumber::international(SiteSettings::supportPhone()),
            ],
            'offers' => self::tripOffers($trip, $canonical),
        ];

        if ($trip->tr('location')) {
            $data['itinerary'] = ['@type' => 'Place', 'name' => $trip->tr('location')];
        }

        $hours = max((int) $trip->duration_hours_min, (int) $trip->duration_hours_max);
        if ($hours > 0) {
            // ทัวร์ครึ่งวัน — ตรงกับ tripIsoDuration() ของ SPA
            $data['duration'] = 'PT'.$hours.'H';
        } elseif ($trip->duration_days) {
            $data['duration'] = 'P'.$trip->duration_days.'D';
        }

        // Google drops the whole block if aggregateRating is present but empty,
        // so only claim a rating once a review actually exists.
        if ($reviewCount > 0 && $rating > 0) {
            $data['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => number_format($rating, 1),
                'reviewCount' => $reviewCount,
                'bestRating' => '5',
                'worstRating' => '1',
            ];
        }

        return $data;
    }

    /**
     * One Offer per round on sale.
     *
     * This used to be a single Offer carrying the trip's list price and a flat
     * `InStock`, which was wrong twice over: a trip whose last round left in
     * March still advertised itself as available, and the price shown was the
     * one before any per-round override, flash sale or campaign. Google drops a
     * block whose availability it can disprove, and a wrong price is worse than
     * none — so each round states its own, and a trip with nothing open says so.
     *
     * `validThrough` is the departure date: the day the offer stops being one.
     *
     * @return array<int, array<string, mixed>>|array<string, mixed>
     */
    private static function tripOffers(Trip $trip, string $canonical): array
    {
        $rounds = PageTrip::openRounds($trip);

        if ($rounds->isEmpty()) {
            return [
                '@type' => 'Offer',
                'price' => (float) $trip->price_per_person,
                'priceCurrency' => 'THB',
                // Nothing scheduled is not the same as sold out — the trip runs
                // again, we just cannot say when yet.
                'availability' => 'https://schema.org/OutOfStock',
                'url' => $canonical,
            ];
        }

        return $rounds
            ->map(fn (TripSchedule $round) => [
                '@type' => 'Offer',
                'name' => ThaiDate::range($round->departure_date, $round->return_date),
                'price' => $round->effective_price,
                'priceCurrency' => 'THB',
                'availability' => $round->available_seats > 0
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/SoldOut',
                'validThrough' => $round->departure_date?->toDateString(),
                'url' => $canonical,
            ])
            ->values()
            ->all();
    }

    private static function placeJsonLd(Place $place, string $canonical, string $image): array
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'TouristAttraction',
            'name' => $place->name,
            'description' => strip_tags((string) ($place->summary ?: $place->description)),
            'url' => $canonical,
            'image' => $image,
        ];

        if ($place->latitude && $place->longitude) {
            $data['geo'] = [
                '@type' => 'GeoCoordinates',
                'latitude' => $place->latitude,
                'longitude' => $place->longitude,
            ];
        }

        if ($place->province) {
            $data['address'] = [
                '@type' => 'PostalAddress',
                'addressRegion' => $place->province,
                'addressCountry' => 'TH',
            ];
        }

        return $data;
    }

    /** @param  array<string, string>  $faqs */
    private static function faqJsonLd(array $faqs): array
    {
        $questions = [];

        foreach ($faqs as $faq) {
            if (empty($faq['question']) || empty($faq['answer'])) {
                continue;
            }

            $questions[] = [
                '@type' => 'Question',
                'name' => $faq['question'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['answer']],
            ];
        }

        return $questions === [] ? [] : [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $questions,
        ];
    }

    /** @param  array<string, string>  $crumbs  name => url, in order */
    private static function breadcrumbJsonLd(array $crumbs): array
    {
        $items = [];
        $position = 1;

        foreach ($crumbs as $name => $url) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $position++,
                'name' => $name,
                'item' => $url,
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    private static function fallbackImage(): string
    {
        return asset(config('seo.fallback_image'));
    }
}
