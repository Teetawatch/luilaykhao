<?php

namespace App\Services;

use App\Models\ChallengeCompletion;
use App\Models\MedalKudos;
use App\Models\SmartNotification;
use App\Models\TripMedal;
use App\Models\User;
use App\Support\Countries;
use App\Support\MedalDesign;
use App\Support\MedalFinish;
use App\Support\MedalGeometry;
use App\Support\MediaDisk;
use App\Support\ThaiDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * สรุปทั้งปี (Year in Review) — สไลด์แบบ Wrapped ของทุกทริปที่เดินจบในปีนั้น
 *
 * นับจากเหรียญพิชิต (ทริปที่เดินจบจริง) ตามวันพิชิต ใช้ตัวเลขชุดเดียวกับ
 * ชาเลนจ์ (MedalStatsService — GPS ก่อน ไม่มีค่อยใช้ของทริป)
 *
 * ภาค/ประเทศ/บุคลิกคืนเป็น key ให้แอปแปลเอง (ไทย/อังกฤษ/จีน) ส่วนตราที่ปลดล็อก
 * ในปีนั้นมาจาก Passport ({@see PassportService::earnedBadgesFor}) ที่เดียว
 */
class YearReviewService
{
    private const TIMEZONE = 'Asia/Bangkok';

    /** วันที่ส่ง push "สรุปปีของคุณพร้อมแล้ว" — ปลายปีที่ทริปส่วนใหญ่ของปีจบแล้ว */
    public const NOTIFY_MONTH = 12;

    public const NOTIFY_DAY = 28;

    /** รูปทริปบนสไลด์ "ทุกที่ที่ไปปีนี้" — เกินนี้แอปบอกจำนวนที่เหลือแทน */
    public const MAX_TRIPS_LISTED = 12;

    private const RAINY_MONTHS = [6, 7, 8, 9, 10];

    private const WINTER_MONTHS = [11, 12, 1, 2];

    public function __construct(
        private MedalStatsService $stats,
        private MedalService $medals,
        private ModerationService $moderation,
        private PassportService $passport,
        private YearReviewPhotoService $photos,
    ) {}

    /**
     * @param  int|null  $year  ค.ศ. — null = ปีปัจจุบันตามเวลาไทย
     * @return array<string, mixed>
     */
    public function forUser(User $user, ?int $year = null): array
    {
        $year ??= (int) CarbonImmutable::now(self::TIMEZONE)->format('Y');
        $all = $this->stats->forUser($user->id);

        $years = $all
            ->map(fn ($r) => (int) $r['medal']->earned_on->format('Y'))
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        $rows = $all
            ->filter(fn ($r) => (int) $r['medal']->earned_on->format('Y') === $year)
            ->values();

        $medalIds = $rows->map(fn ($r) => $r['medal']->id);
        $scheduleIds = $rows->map(fn ($r) => $r['medal']->schedule_id);
        $hidden = $this->moderation->hiddenAuthorIds($user);

        $climb = (int) $rows->sum('climb_m');
        $longest = $rows->sortByDesc('distance_km')->first();
        $highest = $rows->filter(fn ($r) => $r['max_elevation_m'] !== null)->sortByDesc('max_elevation_m')->first();

        $attempts = $rows->isEmpty() ? [] : $this->medals->attemptsFor($user->id);

        $byMonth = $rows->groupBy(fn ($r) => (int) $r['medal']->earned_on->format('n'));
        $topMonth = $byMonth->sortByDesc(fn ($group) => $group->count())->keys()->first();

        $regions = $rows
            ->map(fn ($r) => $r['medal']->trip->isInternational() ? null : $r['medal']->trip->region)
            ->filter(fn ($region) => is_string($region) && array_key_exists($region, ConquestMapService::REGIONS))
            ->unique()
            ->values();

        $photos = $this->photos->forRows($user, $rows, $year, self::TIMEZONE);

        return [
            'year' => $year,
            'year_label' => (string) ($year + 543),
            'available_years' => $years,
            'holder_name' => $this->medals->holderName($user),
            'trips_count' => $rows->count(),
            'distance_km' => round((float) $rows->sum('distance_km'), 1),
            'climb_m' => $climb,
            'inthanon_multiple' => $climb > 0 ? round($climb / PassportService::DOI_INTHANON_M, 1) : 0.0,
            'days_on_trail' => (int) $rows->sum('days'),
            'gps_trips' => $rows->where('gps', true)->count(),
            'months_active' => $byMonth->count(),
            'top_month' => $topMonth ? ThaiDate::monthName($topMonth) : null,
            'top_month_trips' => $topMonth ? $byMonth[$topMonth]->count() : 0,
            'places' => $rows->pluck('region_label')->filter()->unique()->values()->all(),
            'longest' => $longest && $longest['distance_km'] > 0 ? [
                'name' => MedalDesign::name($longest['medal']->trip),
                'distance_km' => round($longest['distance_km'], 1),
                'photo' => $photos['by_medal'][$longest['medal']->id] ?? null,
            ] : null,
            'highest' => $highest ? [
                'name' => MedalDesign::name($highest['medal']->trip),
                'elevation_m' => (int) $highest['max_elevation_m'],
                'photo' => $photos['by_medal'][$highest['medal']->id] ?? null,
            ] : null,
            // พื้นหลังของสไลด์ (รูปของเจ้าของก่อน แล้วรูปปกทริป) กับรูปบนการ์ดแชร์
            // ซึ่งไม่เอารูปจากหมุดความทรงจำที่เป็นส่วนตัว
            'photos' => $photos['slides'],
            'share_photo' => $photos['share'],
            // คนที่เดินจบรอบเดียวกันกับเรา (ไม่นับตัวเอง/คนที่บล็อกกัน)
            'companions_count' => $scheduleIds->isEmpty() ? 0 : TripMedal::query()
                ->whereIn('schedule_id', $scheduleIds)
                ->where('user_id', '!=', $user->id)
                ->whereNotIn('user_id', $hidden)
                ->distinct()
                ->count('user_id'),
            'kudos_received' => $medalIds->isEmpty() ? 0 : MedalKudos::query()
                ->whereIn('medal_id', $medalIds)
                ->whereNotIn('user_id', $hidden)
                ->count(),
            'challenges_completed' => ChallengeCompletion::query()
                ->where('user_id', $user->id)
                ->where(fn ($q) => $q->where('period', (string) $year)
                    ->orWhere('period', 'like', $year.'-%'))
                ->count(),
            'medals' => $rows
                ->map(fn ($r) => [
                    'id' => $r['medal']->id,
                    'finisher_label' => 'Finisher #'.$r['medal']->finisher_no,
                    'earned_on' => $r['medal']->earned_on->toDateString(),
                    'design' => MedalDesign::forTrip($r['medal']->trip),
                    'shape' => MedalGeometry::isShape($r['medal']->shape) ? $r['medal']->shape : null,
                    'finish' => MedalFinish::forAttempt($attempts[$r['medal']->id] ?? 1),
                ])
                ->values()
                ->all(),
            'regions' => $regions->all(),
            'regions_total' => count(ConquestMapService::REGIONS),
            'countries' => $rows
                ->map(fn ($r) => $r['medal']->trip->isInternational() ? $r['medal']->trip->country_code : null)
                ->filter()
                ->unique()
                ->map(fn (string $code) => [
                    'code' => $code,
                    'name' => Countries::name($code) ?? $code,
                    'flag' => Countries::flag($code),
                ])
                ->values()
                ->all(),
            'seasons' => [
                'winter' => $rows->filter(fn ($r) => $this->inMonths($r, self::WINTER_MONTHS))->count(),
                'rainy' => $rows->filter(fn ($r) => $this->inMonths($r, self::RAINY_MONTHS))->count(),
                'summer' => $rows->filter(fn ($r) => ! $this->inMonths($r, [...self::WINTER_MONTHS, ...self::RAINY_MONTHS]))->count(),
            ],
            'trips' => $rows
                ->take(self::MAX_TRIPS_LISTED)
                ->map(fn ($r) => [
                    'trip_id' => $r['medal']->trip->id,
                    'title' => $r['medal']->trip->tr('title'),
                    'earned_on' => $r['medal']->earned_on->toDateString(),
                    'thumbnail' => MediaDisk::url($r['medal']->trip->thumbnail_image ?: $r['medal']->trip->cover_image),
                ])
                ->values()
                ->all(),
            'badges' => $rows->isEmpty() ? [] : $this->badgesEarnedIn($user->id, $year),
            'persona' => $rows->isEmpty() ? null : $this->persona($rows, $regions->count()),
        ];
    }

    private function inMonths(array $row, array $months): bool
    {
        return in_array((int) $row['medal']->earned_on->format('n'), $months, true);
    }

    /** ตราที่ปลดล็อกในปีนั้น — earned_at ของ Passport เป็นวันที่ Y-m-d */
    private function badgesEarnedIn(int $userId, int $year): array
    {
        return collect($this->passport->earnedBadgesFor($userId))
            ->filter(fn (array $b) => $b['earned_at'] && str_starts_with((string) $b['earned_at'], (string) $year))
            ->sortBy('earned_at')
            ->map(fn (array $b) => [
                'key' => $b['key'],
                'title' => $b['title'],
                'emoji' => $b['emoji'],
                'earned_at' => $b['earned_at'],
            ])
            ->values()
            ->all();
    }

    /**
     * บุคลิกนักเดินทางของปี — คืนแค่ key ให้แอปแปลคำ
     *
     * ลำดับตั้งใจ: ข้อที่หายากกว่ามาก่อน คนที่ไปต่างประเทศครึ่งหนึ่งของปีควรได้
     * "นักเดินทางโลก" ไม่ใช่ "ขาประจำ" ที่ใคร ๆ ก็ได้
     */
    private function persona(Collection $rows, int $regionsCount): string
    {
        $count = $rows->count();
        $half = fn (int $n) => $n > 0 && $n * 2 >= $count;

        $hard = $rows->filter(fn ($r) => $r['medal']->trip->difficulty === 'hard')->count();
        $foreign = $rows->filter(fn ($r) => $r['medal']->trip->isInternational())->count();
        $winter = $rows->filter(fn ($r) => $this->inMonths($r, self::WINTER_MONTHS))->count();
        $rainy = $rows->filter(fn ($r) => $this->inMonths($r, self::RAINY_MONTHS))->count();
        $repeat = $rows->countBy(fn ($r) => $r['medal']->trip->id)->max() ?? 0;

        return match (true) {
            $half($hard) => 'hardcore',
            $half($foreign) => 'globetrotter',
            $count === 1 => 'first_step',
            $regionsCount >= 3 => 'explorer',
            $repeat >= 2 => 'loyal',
            $half($winter) => 'winter',
            $half($rainy) => 'rainy',
            $count >= 5 => 'regular',
            default => 'easygoing',
        };
    }

    /**
     * push "สรุปปีพร้อมแล้ว" ครั้งเดียวต่อคนต่อปี — ให้ทุกคนที่มีเหรียญในปีนี้
     */
    public function notifyYearReady(?int $year = null): int
    {
        $year ??= (int) CarbonImmutable::now(self::TIMEZONE)->format('Y');
        $sent = 0;

        TripMedal::query()
            ->whereYear('earned_on', $year)
            ->distinct()
            ->pluck('user_id')
            ->chunk(200)
            ->each(function ($userIds) use ($year, &$sent) {
                foreach ($userIds as $userId) {
                    $already = SmartNotification::where('user_id', $userId)
                        ->where('type', 'year_review')
                        ->where('data->year', $year)
                        ->exists();

                    if ($already) {
                        continue;
                    }

                    try {
                        SmartNotification::send(
                            (int) $userId,
                            'year_review',
                            '✨ สรุปปี '.($year + 543).' ของคุณพร้อมแล้ว',
                            'ทริปที่พิชิต ระยะทาง ความสูงที่ไต่ และเหรียญทั้งปี — แตะเพื่อดูและแชร์',
                            ['year' => $year, 'route' => 'year_review'],
                        );
                        $sent++;
                    } catch (\Throwable $e) {
                        Log::warning('Year review push failed', ['user_id' => $userId, 'message' => $e->getMessage()]);
                    }
                }
            });

        return $sent;
    }
}
