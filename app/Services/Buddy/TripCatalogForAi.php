<?php

namespace App\Services\Buddy;

use App\Models\Trip;
use App\Models\TripSchedule;
use App\Support\AppLocale;
use App\Support\ThaiDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * ทริปที่เปิดจองอยู่จริง ในรูปที่ส่งให้โมเดลอ่าน — ใช้ทั้งผู้ช่วยวางทริปเดิม
 * (TripConciergeService) และน้องนำทาง (TravelBuddyService)
 *
 * ตัดคำบรรยายยาว ๆ ทิ้ง เพราะกินโทเคนโดยไม่ช่วยให้แนะนำได้ตรงขึ้น และไม่รวมรอบส่วนตัว/
 * รอบเหมา (คนอื่นจองไม่ได้ — ห้ามแนะนำ)
 *
 * ฝั่งการ์ดที่ลูกค้าเห็น ([cards]) สร้างใหม่จากฐานข้อมูลทุกครั้งในภาษาของคำขอ
 * โมเดลแค่เลือก slug — ราคา/ที่นั่ง/วันที่บนการ์ดไม่เคยมาจากข้อความของโมเดล
 */
class TripCatalogForAi
{
    /** อายุแคชแคตตาล็อก — ทริป/รอบไม่ได้เปลี่ยนรายนาที */
    private const CACHE_MINUTES = 15;

    /** วันที่ของรอบที่เปิดอยู่ต่อทริปที่ส่งให้โมเดล — พอให้ตอบ "เดือนไหนมีรอบ" ได้ */
    private const MAX_OPEN_DATES = 6;

    public const CACHE_KEY = 'ai-trip-catalog:v2';

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function all(): Collection
    {
        // เก็บเป็น array ธรรมดา แล้วค่อยห่อ Collection หลังอ่าน — Collection ใน
        // แคชอ่านกลับมาเป็น __PHP_Incomplete_Class (cache.serializable_classes)
        return collect(Cache::remember(self::CACHE_KEY, now()->addMinutes(self::CACHE_MINUTES), function () {
            $trips = Trip::where('status', 'active')
                ->with(['schedules' => fn ($q) => $this->openRounds($q)])
                ->get()
                ->filter(fn (Trip $trip) => $trip->schedules->isNotEmpty())
                ->values();

            Trip::loadListStats($trips);

            return $trips->map(function (Trip $trip) {
                $next = $trip->schedules->first();
                $reviews = $trip->reviewStats();

                return array_filter([
                    'slug' => $trip->slug,
                    'title' => $trip->title,
                    'location' => $trip->location,
                    'region' => $trip->region,
                    'type' => $trip->type,
                    'difficulty' => $trip->difficulty,
                    'duration_days' => (int) $trip->duration_days,
                    'duration_hours' => $trip->durationHoursLabel(),
                    'distance_km' => $trip->distance_km ? (float) $trip->distance_km : null,
                    'elevation_gain_m' => $trip->elevation_gain_m ? (int) $trip->elevation_gain_m : null,
                    'is_women_only' => $trip->is_women_only ? true : null,
                    // "รวมอาหาร 5 มื้อ · จ่ายเอง 1 มื้อ" (null = ทริปยังไม่ได้ระบุ)
                    'meals' => $trip->meals()['summary'] ?? null,
                    // "พัก 2 คืน · โรงแรม A · กางเต็นท์" (null = ทริปยังไม่ได้ระบุ)
                    'lodging' => $trip->lodging()['summary'] ?? null,
                    // ไม่มีฟิลด์นี้ = ใช้กติการถรอที่จุดรับตามปกติ
                    'no_wait_limit' => $trip->pickup_wait_enabled ? null : true,
                    'price_from' => (float) ($trip->schedules
                        ->map(fn ($schedule) => $schedule->effective_price)
                        ->min() ?? $trip->price_per_person),
                    'next_departure' => $next?->departure_date?->toDateString(),
                    'next_departure_label' => $next?->departure_date ? ThaiDate::short($next->departure_date) : null,
                    'open_dates' => $trip->schedules
                        ->take(self::MAX_OPEN_DATES)
                        ->map(fn ($schedule) => $schedule->departure_date?->toDateString())
                        ->filter()
                        ->values()
                        ->all(),
                    'open_rounds' => $trip->schedules->count(),
                    'seats_left' => (int) $trip->schedules
                        ->sum(fn ($schedule) => max(0, $schedule->total_seats - $schedule->booked_seats)),
                    'rating' => $reviews['count'] > 0 ? round((float) $reviews['rating'], 1) : null,
                    'review_count' => $reviews['count'] ?: null,
                ], fn ($value) => $value !== null && $value !== []);
            })->all();
        }));
    }

    /**
     * การ์ดทริปที่ลูกค้าเห็น — เรียงตาม $slugs, ไม่สนใจ slug ที่ไม่มีจริง/ปิดขายแล้ว
     *
     * @param  array<int, string>  $slugs
     * @return array<int, array<string, mixed>>
     */
    public function cards(array $slugs, int $limit = 4): array
    {
        $slugs = collect($slugs)->filter(fn ($slug) => is_string($slug) && $slug !== '')->unique()->take($limit)->values();
        if ($slugs->isEmpty()) {
            return [];
        }

        $trips = Trip::where('status', 'active')
            ->whereIn('slug', $slugs->all())
            ->with(['schedules' => fn ($q) => $this->openRounds($q)])
            ->get()
            ->filter(fn (Trip $trip) => $trip->schedules->isNotEmpty())
            ->keyBy('slug');

        Trip::loadListStats($trips->values());

        return $slugs
            ->map(fn ($slug) => $trips->get($slug))
            ->filter()
            ->map(fn (Trip $trip) => $this->card($trip))
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function card(Trip $trip): array
    {
        $next = $trip->schedules->first();
        $reviews = $trip->reviewStats();
        $nextSeats = $next ? max(0, $next->total_seats - $next->booked_seats) : null;

        return [
            'slug' => $trip->slug,
            'title' => $trip->tr('title'),
            'location' => $trip->tr('location'),
            'image' => $trip->cardImageUrl() ?: ($trip->thumbnail_image ?: $trip->cover_image),
            'difficulty' => $trip->difficulty,
            'duration_days' => (int) $trip->duration_days,
            'duration_label' => $trip->durationHoursLabel()
                ?: AppLocale::choice(':count วัน', max(1, (int) $trip->duration_days), ['count' => max(1, (int) $trip->duration_days)]),
            'price_from' => (float) ($trip->schedules->map(fn ($schedule) => $schedule->effective_price)->min() ?? $trip->price_per_person),
            'rating' => $reviews['count'] > 0 ? round((float) $reviews['rating'], 1) : null,
            'review_count' => (int) $reviews['count'],
            'next_departure' => $next?->departure_date?->toDateString(),
            'next_departure_label' => $next?->departure_date ? AppLocale::shortDate($next->departure_date) : null,
            'next_schedule_id' => $next?->id,
            // ที่นั่งเหลือของรอบถัดไป — แสดงเฉพาะตอนใกล้เต็ม (ไม่งั้นเป็นเลขที่ไม่ช่วยตัดสินใจ)
            'seats_left' => $nextSeats !== null && $nextSeats <= 5 ? $nextSeats : null,
            'open_rounds' => $trip->schedules->count(),
        ];
    }

    /** รอบที่คนทั่วไปจองได้: เปิดอยู่ ยังไม่ออกเดินทาง ไม่ใช่รอบส่วนตัว/รอบเหมา */
    private function openRounds($query)
    {
        /** @var Builder<TripSchedule> $query */
        return $query->where('status', 'open')
            ->notDeparted()
            ->withoutPrivate()
            ->where('is_charter', false)
            ->orderBy('departure_date');
    }
}
