<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\Trip;
use App\Models\TripTrack;
use App\Support\Countries;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Passport / สมุดสะสมการเดินทาง — รวมสถิติการเดินทางตลอดชีพของผู้ใช้จาก
 * ทริปที่ "จบแล้ว" (วันเดินทางผ่านไปแล้ว) และคำนวณตราสะสม (badges) ที่ปลดล็อก.
 *
 * นับเฉพาะการจองที่ผู้ใช้เป็นเจ้าของหรือเพื่อนร่วมเดินทาง (active member) และ
 * สถานะ confirmed/completed เท่านั้น. นับ 1 ครั้งต่อ 1 รอบ (schedule) เพื่อไม่ให้
 * เจ้าของ+เพื่อนหรือหลายการจองในรอบเดียวถูกนับซ้ำ.
 */
class PassportService
{
    /** ดอยอินทนนท์ ยอดสูงสุดของไทย ~2,565 ม. — ใช้เทียบความสูงสะสมแบบสนุก ๆ. */
    public const DOI_INTHANON_M = 2565;

    /** เดือนหน้าฝนของไทย (มิ.ย.–ต.ค.). */
    private const RAINY_MONTHS = [6, 7, 8, 9, 10];

    /** เดือนหน้าหนาวของไทย (พ.ย.–ก.พ.). */
    private const WINTER_MONTHS = [11, 12, 1, 2];

    public function forUser(int $userId): array
    {
        $trips = $this->completedTrips($userId);

        $tripsCount = $trips->count();
        $totalDistance = round($trips->sum(fn (array $t) => (float) ($t['trip']->distance_km ?? 0)), 1);
        $totalElevation = (int) $trips->sum(fn (array $t) => (int) ($t['trip']->elevation_gain_m ?? 0));
        $totalDays = (int) $trips->sum(fn (array $t) => (int) ($t['trip']->duration_days ?? 0));

        $regions = $trips
            ->map(fn (array $t) => $t['trip']->region)
            ->filter()
            ->unique()
            ->values();

        // ประเทศที่เคยไป — นับไทยรวมด้วยเมื่อเคยไปทริปในประเทศ เพื่อให้ตัวเลขนี้
        // อ่านได้ตรงตัวว่า "ไปมาแล้วกี่ประเทศ" ไม่ใช่ "กี่ประเทศนอกจากไทย"
        $countries = $trips
            ->map(fn (array $t) => $t['trip']->isInternational()
                ? $t['trip']->country_code
                : Countries::HOME)
            ->filter()
            ->unique()
            ->values();

        return [
            'stats' => [
                'trips_count' => $tripsCount,
                'total_distance_km' => $totalDistance,
                'total_elevation_gain_m' => $totalElevation,
                'total_days' => $totalDays,
                'regions_count' => $regions->count(),
                'regions' => $regions->all(),
                'countries_count' => $countries->count(),
                'countries' => $countries
                    ->map(fn (string $code) => [
                        'code' => $code,
                        'name' => Countries::name($code) ?? $code,
                        'flag' => Countries::flag($code),
                    ])
                    ->all(),
            ],
            // สถิติจาก GPS ที่ผู้ใช้บันทึกเอง — แยกจากตัวเลขข้างบนซึ่งเป็นค่าของ
            // "เส้นทาง" ที่แอดมินกรอกไว้ ตัวนี้คือระยะที่เดินจริงของคนนี้
            'recorded' => $this->recordedStats($userId),
            'highlights' => [
                'doi_inthanon_m' => self::DOI_INTHANON_M,
                // ความสูงสะสมเป็นกี่เท่าของดอยอินทนนท์ (ปัดทศนิยม 1 ตำแหน่ง)
                'inthanon_multiple' => $totalElevation > 0
                    ? round($totalElevation / self::DOI_INTHANON_M, 1)
                    : 0.0,
            ],
            'badges' => $this->badges($trips),
        ];
    }

    /**
     * ระยะ/ความสูงที่วัดได้จริงจากแทร็ก GPS ของผู้ใช้ พร้อมความเร็วเฉลี่ยตอนเดิน
     * — คืน tracks_count = 0 เมื่อยังไม่เคยบันทึก เพื่อให้ฝั่งแอปซ่อนบล็อกนี้ไป
     */
    private function recordedStats(int $userId): array
    {
        $tracks = TripTrack::where('user_id', $userId)->get();

        $movingSeconds = (int) $tracks->sum('moving_seconds');
        $distance = round((float) $tracks->sum(fn (TripTrack $t) => (float) $t->distance_km), 1);

        return [
            'tracks_count' => $tracks->count(),
            'distance_km' => $distance,
            'elevation_gain_m' => (int) $tracks->sum('elevation_gain_m'),
            'moving_seconds' => $movingSeconds,
            'average_pace_kmh' => $movingSeconds > 0
                ? round($distance / ($movingSeconds / 3600), 2)
                : null,
            'highest_point_m' => $tracks->max('max_elevation_m'),
        ];
    }

    /**
     * ทริปที่จบแล้วของผู้ใช้ — เปิดให้บริการอื่นใช้ได้ (เช่น TripReadinessService
     * ที่ต้องหาทริปหนักที่สุดที่เคยเดินจบ).
     *
     * @return Collection<int, array{schedule_id: int, trip: Trip, departure: Carbon, month: int}>
     */
    public function completedTripsFor(int $userId): Collection
    {
        return $this->completedTrips($userId);
    }

    /**
     * ตราที่ปลดล็อกแล้วทั้งหมดของผู้ใช้ (พร้อม earned_at) — สรุปทั้งปีใช้หาว่า
     * ปีนั้นปลดตราอะไรไปบ้าง โดยไม่ต้องคำนวณเงื่อนไขตราซ้ำอีกที่
     */
    public function earnedBadgesFor(int $userId): array
    {
        return array_values(array_filter(
            $this->badges($this->completedTrips($userId)),
            fn (array $badge) => $badge['earned'],
        ));
    }

    /**
     * ทริปที่จบแล้วของผู้ใช้ (ไม่ซ้ำรอบ) พร้อมข้อมูลที่ใช้คำนวณ badge.
     *
     * @return Collection<int, array{trip: Trip, departure: Carbon, month: int}>
     */
    private function completedTrips(int $userId): Collection
    {
        $memberBookingIds = BookingMember::where('user_id', $userId)
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->pluck('booking_id');

        $bookings = Booking::where(function ($q) use ($userId, $memberBookingIds) {
            $q->where('user_id', $userId)
                ->orWhereIn('id', $memberBookingIds);
        })
            ->whereIn('status', ['confirmed', 'completed'])
            ->with('schedule.trip')
            ->get();

        // นับ 1 ครั้งต่อรอบ (schedule) — เก็บ trip + วันออกเดินทางไว้คำนวณ badge ตามฤดู
        $bySchedule = [];

        foreach ($bookings as $booking) {
            $schedule = $booking->schedule;
            $trip = $schedule?->trip;

            // รอบที่ยกเลิก (เช่น เลื่อนเพราะน้ำป่า รอเลือกรอบใหม่) ไม่ได้ไปจริง
            if (! $schedule || ! $trip || $schedule->status === 'cancelled') {
                continue;
            }

            $endDate = $schedule->return_date ?? $schedule->departure_date;
            $departure = $schedule->departure_date;

            if (! $endDate || ! $departure) {
                continue;
            }

            // ถือว่าจบทริปเมื่อวันสุดท้ายผ่านไปแล้ว (สอดคล้องกับ Trip Recap)
            if (! $endDate->copy()->endOfDay()->isPast()) {
                continue;
            }

            $bySchedule[$schedule->id] = [
                'schedule_id' => (int) $schedule->id,
                'trip' => $trip,
                'departure' => $departure,
                'month' => (int) $departure->format('n'),
            ];
        }

        return collect(array_values($bySchedule));
    }

    /**
     * คำนวณตราสะสมทั้งหมด — earned/locked, ความคืบหน้า, และ "ปลดล็อกเมื่อ"
     * (earned_at = วันออกเดินทางของทริปที่ทำให้ปลดตรานั้น).
     *
     * @param  Collection<int, array{trip: Trip, departure: Carbon, month: int}>  $trips
     */
    private function badges(Collection $trips): array
    {
        // เรียงตามวันออกเดินทางจากเก่าไปใหม่ เพื่อไล่หา "ทริปที่ทำให้ปลดล็อก"
        $chron = $trips->sortBy(fn (array $t) => $t['departure']->timestamp)->values();

        $tripsCount = $chron->count();
        $totalDistance = $chron->sum(fn (array $t) => (float) ($t['trip']->distance_km ?? 0));
        $totalElevation = $chron->sum(fn (array $t) => (int) ($t['trip']->elevation_gain_m ?? 0));
        $regionsCount = $chron
            ->map(fn (array $t) => $t['trip']->region)
            ->filter()
            ->unique()
            ->count();
        // ตราชุดต่างประเทศวัดจากจำนวนประเทศนอกไทย ไทยจึงไม่ถูกนับรวมตรงนี้
        $foreignCountriesCount = $chron
            ->filter(fn (array $t) => $t['trip']->isInternational())
            ->map(fn (array $t) => $t['trip']->country_code)
            ->filter()
            ->unique()
            ->count();

        // ตราแบบสะสมยอด: ไล่บวกทีละทริป คืนวันที่ยอดสะสมแตะเป้าครั้งแรก
        $reach = function (callable $metric, float $target) use ($chron): ?string {
            if ($target <= 0) {
                return null;
            }
            $running = 0.0;
            foreach ($chron as $t) {
                $running += $metric($t);
                if ($running >= $target) {
                    return $t['departure']->toDateString();
                }
            }

            return null;
        };

        // ตราภูมิภาค: คืนวันที่จำนวนภูมิภาคไม่ซ้ำแตะเป้าครั้งแรก
        $reachRegions = function (int $target) use ($chron): ?string {
            $seen = [];
            foreach ($chron as $t) {
                $region = $t['trip']->region;
                if ($region) {
                    $seen[$region] = true;
                }
                if (count($seen) >= $target) {
                    return $t['departure']->toDateString();
                }
            }

            return null;
        };

        // ตราประเทศ: นับเฉพาะประเทศนอกไทย เพราะ "ข้ามแดน" คือสิ่งที่ตราชุดนี้ฉลอง
        $reachCountries = function (int $target) use ($chron): ?string {
            $seen = [];
            foreach ($chron as $t) {
                if ($t['trip']->isInternational() && $t['trip']->country_code) {
                    $seen[$t['trip']->country_code] = true;
                }
                if (count($seen) >= $target) {
                    return $t['departure']->toDateString();
                }
            }

            return null;
        };

        // ตราพิเศษ: คืนวันของทริปแรกสุดที่เข้าเงื่อนไข
        $firstMatch = function (callable $matches) use ($chron): ?string {
            foreach ($chron as $t) {
                if ($matches($t)) {
                    return $t['departure']->toDateString();
                }
            }

            return null;
        };

        $tripMetric = fn (array $t) => 1.0;
        $distanceMetric = fn (array $t) => (float) ($t['trip']->distance_km ?? 0);
        $elevationMetric = fn (array $t) => (float) ($t['trip']->elevation_gain_m ?? 0);

        $threshold = fn (string $key, string $title, string $desc, string $emoji, float $current, float $target, ?string $earnedAt): array => [
            'key' => $key,
            'title' => $title,
            'description' => $desc,
            'emoji' => $emoji,
            'earned' => $earnedAt !== null,
            'earned_at' => $earnedAt,
            'progress' => [
                'current' => round($current, 1),
                'target' => round($target, 1),
            ],
        ];

        $flag = fn (string $key, string $title, string $desc, string $emoji, ?string $earnedAt): array => [
            'key' => $key,
            'title' => $title,
            'description' => $desc,
            'emoji' => $emoji,
            'earned' => $earnedAt !== null,
            'earned_at' => $earnedAt,
            'progress' => null,
        ];

        $badges = [
            // จำนวนทริป
            $threshold('first_summit', __('ก้าวแรก'), __('จบทริปแรกกับเรา'), '🥾', $tripsCount, 1, $reach($tripMetric, 1)),
            $threshold('explorer_5', __('นักสำรวจ'), __('จบทริปครบ 5 ทริป'), '🧭', $tripsCount, 5, $reach($tripMetric, 5)),
            $threshold('hunter_10', __('นักล่า 10 ยอดดอย'), __('จบทริปครบ 10 ทริป'), '⛰️', $tripsCount, 10, $reach($tripMetric, 10)),
            $threshold('legend_20', __('ตำนานนักเดิน'), __('จบทริปครบ 20 ทริป'), '👑', $tripsCount, 20, $reach($tripMetric, 20)),

            // ระยะทางสะสม
            $threshold('dist_100', __('100 กิโลแรก'), __('เดินสะสมครบ 100 กม.'), '📍', $totalDistance, 100, $reach($distanceMetric, 100)),
            $threshold('dist_500', __('นักเดินทางไกล'), __('เดินสะสมครบ 500 กม.'), '🛤️', $totalDistance, 500, $reach($distanceMetric, 500)),
            $threshold('dist_1000', __('พันกิโลเมตร'), __('เดินสะสมครบ 1,000 กม.'), '🏅', $totalDistance, 1000, $reach($distanceMetric, 1000)),

            // ความสูงสะสม
            $threshold('elev_inthanon', __('พิชิตอินทนนท์'), __('ไต่สะสมครบความสูงดอยอินทนนท์ (2,565 ม.)'), '🏔️', $totalElevation, self::DOI_INTHANON_M, $reach($elevationMetric, self::DOI_INTHANON_M)),
            $threshold('elev_everest', __('สูงเท่าเอเวอเรสต์'), __('ไต่สะสมครบ 8,849 ม.'), '🗻', $totalElevation, 8849, $reach($elevationMetric, 8849)),

            // ภูมิภาค
            $threshold('region_3', __('นักสะสมภูมิภาค'), __('เดินทางครบ 3 ภูมิภาค'), '🗺️', $regionsCount, 3, $reachRegions(3)),
            $threshold('region_5', __('ทั่วไทย'), __('เดินทางครบ 5 ภูมิภาค'), '🇹🇭', $regionsCount, 5, $reachRegions(5)),

            // ต่างประเทศ
            $threshold('passport_stamp', __('ประทับตราแรก'), __('จบทริปต่างประเทศทริปแรก'), '🛂', $foreignCountriesCount, 1, $reachCountries(1)),
            $threshold('country_3', __('ข้ามพรมแดน'), __('เดินทางครบ 3 ประเทศ'), '✈️', $foreignCountriesCount, 3, $reachCountries(3)),
            $threshold('country_5', __('นักเดินทางโลก'), __('เดินทางครบ 5 ประเทศ'), '🌏', $foreignCountriesCount, 5, $reachCountries(5)),

            // พิเศษ
            $flag('hardcore', __('สายโหด'), __('จบทริประดับความยากสูงสุด'), '🔥', $firstMatch(fn (array $t) => $t['trip']->difficulty === 'hard')),
            $flag('rainy_soul', __('สายหน้าฝน'), __('ออกเดินทางในช่วงหน้าฝน'), '🌧️', $firstMatch(fn (array $t) => in_array($t['month'], self::RAINY_MONTHS, true))),
            $flag('winter_soul', __('สายลมหนาว'), __('ออกเดินทางในช่วงหน้าหนาว'), '❄️', $firstMatch(fn (array $t) => in_array($t['month'], self::WINTER_MONTHS, true))),
        ];

        // เรียงตราที่ปลดล็อกแล้วขึ้นก่อน (คงลำดับเดิมภายในกลุ่ม)
        usort($badges, fn ($a, $b) => ($b['earned'] <=> $a['earned']));

        return $badges;
    }
}
