<?php

namespace App\Services;

use App\Models\Trip;
use App\Support\ContentLocale;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * แผงค้นหาบนหัวเว็บ (แบบ Klook) — สิ่งที่ขึ้นก่อนลูกค้าพิมพ์อะไร
 *
 * - `popular_terms` "สิ่งที่คนอื่น ๆ ค้นหา": คำที่คนค้นจริงใน WINDOW_DAYS วัน
 *   ขึ้นได้ก็ต่อเมื่อค้นมาแล้วอย่างน้อย MIN_SEARCHERS คน-วัน **และ** ยังเจอทริป
 *   ที่เปิดขายอยู่ — คำมั่ว/คำหยาบที่คนเดียวพิมพ์ซ้ำ หรือคำที่ค้นแล้วได้หน้าว่าง
 *   จึงไม่ไปโผล่ให้คนอื่นเห็น. ข้อมูลยังน้อยก็เติมด้วยชื่อปลายทางของทริปยอดนิยม
 * - `most_searched` "ถูกค้นหามากที่สุด": ทริปที่ถูกเปิดดูมากที่สุด (views_count)
 * - `trending_destinations` "ปลายทางที่กำลังมาแรง": จังหวัด/ประเทศที่มีคนจอง
 *   และค้นหาช่วง TRENDING_DAYS วันล่าสุดมากที่สุด
 *
 * คำค้นบันทึกจาก record() เท่านั้น (ตอนลูกค้ากดค้นหา/แตะคำ) — ไม่ใช่จากทุก
 * ตัวอักษรที่พิมพ์ระหว่างรอผลค้นหาสด และไม่เก็บว่าใครค้นอะไร
 */
class SearchInsightService
{
    public const MIN_LENGTH = 2;

    public const MAX_LENGTH = 60;

    public const WINDOW_DAYS = 30;

    public const TRENDING_DAYS = 30;

    /** คน-วันขั้นต่ำก่อนคำหนึ่งจะขึ้นให้คนอื่นเห็น */
    public const MIN_SEARCHERS = 3;

    public const TERMS_LIMIT = 12;

    public const LIST_LIMIT = 5;

    public const CACHE_SECONDS = 600;

    /** ตัดช่องว่างซ้ำ/อักขระควบคุม ตัวพิมพ์เล็ก — null = สั้น/ยาวเกินจะเก็บ */
    public static function normalize(?string $term): ?string
    {
        $term = preg_replace('/[\p{C}]+/u', '', (string) $term) ?? '';
        $term = trim(preg_replace('/\s+/u', ' ', $term) ?? '');
        $term = mb_strtolower($term);
        $length = mb_strlen($term);

        return $length >= self::MIN_LENGTH && $length <= self::MAX_LENGTH ? $term : null;
    }

    /**
     * นับคำค้นหนึ่งครั้ง — คนเดิม (บัญชีหรือเครื่อง) ค้นคำเดิมซ้ำในวันเดียวกันไม่นับเพิ่ม
     * คืน false เมื่อไม่ได้นับ
     */
    public function record(?string $term, string $visitor): bool
    {
        $term = self::normalize($term);
        if ($term === null) {
            return false;
        }

        $day = now('Asia/Bangkok')->toDateString();
        if (! Cache::add('search-term:'.sha1($visitor.'|'.$term.'|'.$day), 1, now()->addDay())) {
            return false;
        }

        // ระบุชื่อตารางฝั่งขวา — Postgres ฟ้อง ambiguous ถ้าเขียน searches + 1 เฉย ๆ
        DB::table('search_term_stats')->upsert(
            [['term' => $term, 'day' => $day, 'searches' => 1]],
            ['term', 'day'],
            ['searches' => DB::raw('search_term_stats.searches + 1')],
        );

        return true;
    }

    public function discover(): array
    {
        return Cache::remember(
            'search-discover:'.ContentLocale::cacheKey(),
            now()->addSeconds(self::CACHE_SECONDS),
            fn () => $this->build(),
        );
    }

    private function build(): array
    {
        $trips = Trip::query()
            ->where('status', 'active')
            ->with(['schedules' => fn ($q) => $q->where('status', 'open')->notDeparted()->with('pickupPoints')])
            ->get();

        $cards = $trips->map(fn (Trip $trip) => $this->card($trip))->values();

        return [
            'popular_terms' => $this->popularTerms($cards),
            'most_searched' => $cards
                ->filter(fn ($c) => $c['image'])
                ->sortByDesc('views')
                ->take(self::LIST_LIMIT)
                ->map(fn ($c) => array_diff_key($c, array_flip(['views', 'haystack', 'destination', 'id'])))
                ->values()
                ->all(),
            'trending_destinations' => $this->trendingDestinations($cards),
        ];
    }

    /** ข้อมูลทริปที่แผงต้องใช้ + ข้อความไว้เทียบคำค้น (ทั้งไทยและภาษาที่แสดงอยู่) */
    private function card(Trip $trip): array
    {
        $title = $trip->tr('title');
        $location = $trip->tr('location');
        $destination = $trip->isInternational() ? ($trip->countryLabel() ?: $location) : $location;

        return [
            'id' => $trip->id,
            'slug' => $trip->slug,
            'title' => $title,
            'location' => $destination,
            'image' => $trip->cardImageUrl() ?: ($trip->thumbnail_image ?: $trip->cover_image),
            'price' => $this->fromPrice($trip),
            'views' => (int) $trip->views_count,
            'destination' => $destination ? trim($destination) : null,
            'haystack' => mb_strtolower(implode(' ', array_filter([
                $trip->title, $trip->location, $title, $location, $destination, $trip->description,
            ]))),
        ];
    }

    /** "เริ่มต้น ฿…" — กฎเดียวกับการ์ดทริป (TripResource.min_price) */
    private function fromPrice(Trip $trip): ?float
    {
        $prices = collect();
        foreach ($trip->schedules as $schedule) {
            if ($schedule->pickupPoints->isNotEmpty()) {
                foreach ($schedule->pickupPoints as $point) {
                    $point->setRelation('schedule', $schedule);
                    $prices->push((float) $point->effective_price);
                }
            } else {
                $prices->push((float) $schedule->effective_price);
            }
        }

        $min = $prices->filter(fn ($p) => $p > 0)->min() ?: (float) $trip->price_per_person;

        return $min > 0 ? $min : null;
    }

    private function popularTerms(Collection $cards): array
    {
        $foreign = ContentLocale::current() !== null;

        $rows = DB::table('search_term_stats')
            ->where('day', '>=', now('Asia/Bangkok')->subDays(self::WINDOW_DAYS)->toDateString())
            ->groupBy('term')
            ->selectRaw('term, sum(searches) as total')
            ->havingRaw('sum(searches) >= ?', [self::MIN_SEARCHERS])
            ->orderByDesc('total')
            ->limit(60)
            ->get();

        $terms = [];
        foreach ($rows as $row) {
            $term = (string) $row->term;
            // หน้าอังกฤษ/จีน: คำภาษาไทยอ่านไม่ออก ไม่ต้องโชว์
            if ($foreign && preg_match('/\p{Thai}/u', $term)) {
                continue;
            }
            if (! $cards->contains(fn ($c) => str_contains($c['haystack'], $term))) {
                continue;
            }
            $terms[$term] = $term;
            if (count($terms) >= self::TERMS_LIMIT) {
                break;
            }
        }

        // ข้อมูลยังน้อย (เพิ่งเปิดใช้) — เติมด้วยชื่อปลายทางของทริปที่คนดูเยอะสุด
        if (count($terms) < self::TERMS_LIMIT) {
            foreach ($cards->sortByDesc('views') as $card) {
                $name = $card['destination'];
                if (! $name || isset($terms[mb_strtolower($name)])) {
                    continue;
                }
                $terms[mb_strtolower($name)] = $name;
                if (count($terms) >= self::TERMS_LIMIT) {
                    break;
                }
            }
        }

        return array_values($terms);
    }

    private function trendingDestinations(Collection $cards): array
    {
        $since = now()->subDays(self::TRENDING_DAYS);

        $bookingsByTrip = DB::table('bookings')
            ->join('trip_schedules', 'bookings.schedule_id', '=', 'trip_schedules.id')
            ->where('bookings.created_at', '>=', $since)
            ->whereIn('bookings.status', ['pending', 'confirmed', 'completed'])
            ->groupBy('trip_schedules.trip_id')
            ->selectRaw('trip_schedules.trip_id as trip_id, count(*) as total')
            ->pluck('total', 'trip_id');

        $searches = DB::table('search_term_stats')
            ->where('day', '>=', now('Asia/Bangkok')->subDays(self::TRENDING_DAYS)->toDateString())
            ->groupBy('term')
            ->selectRaw('term, sum(searches) as total')
            ->pluck('total', 'term');

        return $cards
            ->filter(fn ($c) => $c['destination'])
            ->groupBy(fn ($c) => $c['destination'])
            ->map(function (Collection $group, string $name) use ($bookingsByTrip, $searches) {
                $needle = mb_strtolower($name);
                $searched = $searches
                    ->filter(fn ($total, $term) => str_contains((string) $term, $needle) || str_contains($needle, (string) $term))
                    ->sum();
                $booked = $group->sum(fn ($c) => (int) ($bookingsByTrip[$c['id']] ?? 0));
                $cover = $group->filter(fn ($c) => $c['image'])->sortByDesc('views')->first();
                $prices = $group->pluck('price')->filter();

                return [
                    'name' => $name,
                    'image' => $cover['image'] ?? null,
                    'trips' => $group->count(),
                    'from_price' => $prices->isNotEmpty() ? $prices->min() : null,
                    'score' => $booked * 3 + (int) $searched,
                    'views' => $group->sum('views'),
                ];
            })
            ->filter(fn ($d) => $d['image'])
            ->sortBy([['score', 'desc'], ['views', 'desc'], ['trips', 'desc']])
            ->take(self::LIST_LIMIT)
            ->map(fn ($d) => array_diff_key($d, array_flip(['score', 'views'])))
            ->values()
            ->all();
    }
}
