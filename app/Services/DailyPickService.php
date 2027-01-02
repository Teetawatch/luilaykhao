<?php

namespace App\Services;

use App\Jobs\SendBroadcastNotificationChunkJob;
use App\Jobs\SendBroadcastNotificationJob;
use App\Models\Booking;
use App\Models\BroadcastDispatch;
use App\Models\DailyPickSend;
use App\Models\FcmToken;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripAlert;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\WishlistItem;
use App\Support\SiteSettings;
use App\Support\ThaiDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * "ข่าวประจำวัน" — push การตลาดที่ระบบเลือกเอง วันละไม่เกิน 2 ช่วง (12:00, 19:30)
 *
 * แต่ละช่วงสร้างรายการเรื่องที่น่าส่ง ([pool]) แล้วเลือกให้ลูกค้าทีละคน ([pickFor]):
 * - รอบใกล้เต็ม / Flash Sale / วันหยุดยาว / วันสำคัญ / ทริปแนะนำ / ทริปที่คนสนใจ
 * - ทริปที่ลูกค้ากดหัวใจไว้ (เฉพาะคนนั้น) และเรื่องที่ตรงหัวใจได้คะแนนเพิ่ม
 * - ไม่ส่ง: ทริปที่จองไว้แล้ว, ทริปเดิมภายใน 7 วัน (รวม push ประกาศอัตโนมัติ),
 *   เรื่องเดิมภายใน 30 วัน, หมวดเดิมซ้ำในวันเดียว, คนที่ครบเพดานวันนี้แล้ว
 *   (MarketingPushCap) หรือเพิ่งได้ push การตลาดไม่ถึง 3 ชั่วโมง
 *
 * ผู้รับ = คนที่เปิดรับข่าวโปรโมชัน (`marketing_push_enabled`) และมีเครื่องที่รับ push ได้
 * ส่งผ่าน SendBroadcastNotificationChunkJob (เช็คเพดานอีกรอบตอนส่ง) — หนึ่งเรื่อง
 * = หนึ่งแถว BroadcastDispatch ให้แอดมินเห็นในประวัติประกาศ
 */
class DailyPickService
{
    public const TYPE = 'daily_pick';

    public const TIMEZONE = 'Asia/Bangkok';

    /** ผู้ใช้ต่อรอบการเลือก — ดึงประวัติทีละก้อน */
    private const USER_CHUNK = 500;

    /** หมวด → ชื่อที่แอดมินเห็น */
    public const KIND_LABELS = [
        'needs_people' => 'ขาดอีกไม่กี่คนออกเดินทาง',
        'low_seats' => 'ใกล้เต็ม',
        'flash_sale' => 'Flash Sale',
        'long_weekend' => 'วันหยุดยาว',
        'special_day' => 'วันสำคัญ',
        'greeting' => 'อวยพร',
        'wishlist' => 'ทริปที่กดหัวใจ',
        'featured' => 'ทริปแนะนำ',
        'popular' => 'ทริปที่คนสนใจ',
    ];

    public function __construct(
        private LongWeekendService $longWeekends,
        private MarketingPushCap $cap,
        private BroadcastNotificationService $broadcast,
    ) {}

    public static function enabled(): bool
    {
        return SiteSettings::bool('daily_picks_enabled');
    }

    /** @return array<string, array{at: string, min_score: int}> */
    public static function slots(): array
    {
        return (array) config('daily_picks.slots', []);
    }

    /**
     * ส่งข่าวประจำวันของช่วงนี้ — เรียกจาก SendDailyPicksJob ตามเวลา
     *
     * @return array{status: string, recipients: int, topics: array<string, int>}
     */
    public function run(string $slot, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now(self::TIMEZONE))->timezone(self::TIMEZONE);
        $result = fn (string $status, int $n = 0, array $topics = []) => [
            'status' => $status, 'recipients' => $n, 'topics' => $topics,
        ];

        if (! isset(self::slots()[$slot])) {
            return $result('unknown_slot');
        }
        if (! self::enabled()) {
            return $result('disabled');
        }
        // แอดมินขยับช่วงเงียบมาทับเวลาส่ง = ข้ามช่วงนี้ไปเลย ไม่เลื่อนไปส่งตอนเช้า
        if ($this->broadcast->quietHoursDelay($now) !== null) {
            return $result('quiet_hours');
        }

        $date = $now->toDateString();
        // กันส่งซ้ำเมื่อ cron ยิงซ้อน — ตาราง daily_pick_sends (unique คน+วัน+ช่วง) กันอีกชั้น
        if (! Cache::add("daily_pick_run:{$date}:{$slot}", 1, $now->addDay())) {
            return $result('already_ran');
        }

        $pool = $this->pool($now, $slot);
        if ($pool['candidates'] === [] && $pool['wishlist'] === []) {
            return $result('nothing_to_send');
        }

        $minScore = (int) (self::slots()[$slot]['min_score'] ?? 0);

        /** @var array<string, array<int, int>> $assigned topic → user ids */
        $assigned = [];
        /** @var array<string, array<string, mixed>> $chosen topic → candidate */
        $chosen = [];

        $this->audience()->chunkById(self::USER_CHUNK, function ($users) use ($now, $pool, $minScore, &$assigned, &$chosen) {
            $ids = $users->pluck('id')->map(fn ($id) => (int) $id)->all();
            $context = $this->userContext($ids, $now);

            foreach ($ids as $userId) {
                $pick = $this->pickFor($userId, $pool, $context, $minScore, $now);
                if ($pick !== null) {
                    $assigned[$pick['topic']][] = $userId;
                    $chosen[$pick['topic']] ??= $pick;
                }
            }
        });

        $total = 0;
        $counts = [];
        foreach ($assigned as $topic => $userIds) {
            $sent = $this->deliver($chosen[$topic], $userIds, $slot, $now);
            if ($sent > 0) {
                $counts[$topic] = $sent;
                $total += $sent;
            }
        }

        Log::info('Daily picks sent', ['slot' => $slot, 'recipients' => $total, 'topics' => $counts]);

        return $result('sent', $total, $counts);
    }

    /**
     * ตัวอย่างสำหรับแอดมิน — เรื่องที่ระบบจะเลือกจาก (ไม่รวมทริปที่กดหัวใจรายคน)
     * และประวัติที่ส่งไปแล้วล่าสุด
     *
     * @return array<string, mixed>
     */
    public function preview(?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now(self::TIMEZONE))->timezone(self::TIMEZONE);
        $pool = $this->pool($now, 'midday');

        $candidates = collect($pool['candidates'])
            ->sortByDesc('score')
            ->values()
            ->map(fn (array $c) => [
                'topic' => $c['topic'],
                'kind' => $c['kind'],
                'kind_label' => self::KIND_LABELS[$c['kind']] ?? $c['kind'],
                'score' => $c['score'],
                'title' => $c['title'],
                'body' => $c['body'],
                'evening' => $c['score'] >= (int) (self::slots()['evening']['min_score'] ?? 0),
            ])
            ->all();

        $recent = BroadcastDispatch::where('event_type', self::TYPE)
            ->where('created_at', '>=', $now->subDays(7)->utc())
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->map(fn (BroadcastDispatch $d) => [
                'bookings' => $this->bookingsAfter($d),
                'id' => $d->id,
                'title' => $d->title,
                'body' => $d->body,
                'kind' => $d->data['kind'] ?? null,
                'kind_label' => self::KIND_LABELS[$d->data['kind'] ?? ''] ?? null,
                'slot' => $d->data['slot'] ?? null,
                'recipients' => (int) $d->recipients_count,
                'sent_at' => $d->created_at?->timezone(self::TIMEZONE)->toIso8601String(),
            ])
            ->all();

        return [
            'bookings_total' => array_sum(array_column($recent, 'bookings')),
            'enabled' => self::enabled(),
            'daily_cap' => MarketingPushCap::limit(),
            'slots' => collect(self::slots())->map(fn ($s) => $s['at'])->all(),
            'candidates' => $candidates,
            'wishlist_trips' => count($pool['wishlist']),
            'audience' => $this->audience()->count(),
            'recent' => $recent,
        ];
    }

    /**
     * ผลของข้อความหนึ่งเรื่อง: ใบจองที่ผู้รับสร้างภายใน 3 วันหลังได้ข้อความ — เรื่องที่ผูก
     * ทริปนับเฉพาะทริปนั้น ส่วนหยุดยาว/วันสำคัญหลายทริปนับทุกทริป ไม่นับใบที่ยกเลิก
     */
    public function bookingsAfter(BroadcastDispatch $dispatch): int
    {
        $data = $dispatch->data ?? [];
        if ($dispatch->created_at === null || empty($data['topic']) || empty($data['slot'])) {
            return 0;
        }

        $sentAt = $dispatch->created_at;
        $recipients = DailyPickSend::query()
            ->where('topic', $data['topic'])
            ->where('slot', $data['slot'])
            ->whereDate('sent_on', $sentAt->copy()->timezone(self::TIMEZONE)->toDateString())
            ->select('user_id');

        $query = Booking::query()
            ->whereIn('bookings.user_id', $recipients)
            ->where('bookings.created_at', '>=', $sentAt)
            ->where('bookings.created_at', '<', $sentAt->copy()->addDays(3))
            ->whereNotIn('bookings.status', ['cancelled']);

        if (! empty($data['trip_id'])) {
            $query->join('trip_schedules', 'trip_schedules.id', '=', 'bookings.schedule_id')
                ->where('trip_schedules.trip_id', (int) $data['trip_id']);
        }

        return $query->count();
    }

    /**
     * ผู้รับทั้งหมด: เปิดรับข่าวโปรโมชัน + มีเครื่องที่รับ push ได้ (กฎเดียวกับประกาศถึงทุกคน)
     */
    private function audience()
    {
        return User::query()
            ->select('users.id')
            ->where('marketing_push_enabled', true)
            ->whereIn('id', FcmToken::where('is_active', true)->select('user_id'));
    }

    // ── เรื่องที่น่าส่ง ─────────────────────────────────────────────────

    /**
     * @return array{candidates: array<int, array<string, mixed>>, wishlist: array<int, array<string, mixed>>}
     */
    private function pool(CarbonImmutable $now, string $slot): array
    {
        $today = $now->startOfDay();

        $rounds = TripSchedule::with('trip')
            ->where('status', 'open')
            ->where(fn ($q) => $q->where('is_charter', false)->orWhereNull('is_charter'))
            ->whereDate('departure_date', '>', $today->toDateString())
            ->whereDate('departure_date', '<=', $today->addDays(90)->toDateString())
            ->whereHas('trip', fn ($q) => $q->where('status', 'active'))
            ->orderBy('departure_date')
            ->orderBy('id')
            ->get();
        TripSchedule::syncBookedSeatsFor($rounds);
        $rounds = $rounds
            ->filter(fn (TripSchedule $s) => $s->trip !== null && $s->available_seats > 0 && $s->isBookableBy(null))
            ->values();

        /** @var Collection<int, TripSchedule> $nearest trip id → รอบใกล้สุดที่ยังว่าง */
        $nearest = $rounds->groupBy('trip_id')->map(fn (Collection $g) => $g->first());

        $candidates = array_merge(
            $this->needsPeopleCandidates($rounds, $today),
            $this->lowSeatCandidates($rounds, $today),
            $this->flashSaleCandidates($rounds),
            $this->longWeekendCandidates(),
            $this->specialDayCandidates($rounds, $today, $slot),
            $this->featuredCandidates($nearest),
        );

        $wishlist = [];
        foreach ($nearest as $tripId => $round) {
            $wishlist[(int) $tripId] = $this->wishlistCandidate($round);
        }

        return ['candidates' => $candidates, 'wishlist' => $wishlist];
    }

    private function isLow(TripSchedule $s): bool
    {
        $available = $s->available_seats;

        return $available > 0
            && $available <= (int) config('daily_picks.low_seats_max', 5)
            && (int) $s->booked_seats >= $available;
    }

    /** @return array<int, array<string, mixed>> */
    private function lowSeatCandidates(Collection $rounds, CarbonImmutable $today): array
    {
        [$minDays, $maxDays] = config('daily_picks.low_seats_days', [2, 45]);

        return $rounds
            ->filter(function (TripSchedule $s) use ($today, $minDays, $maxDays) {
                $days = $this->daysUntil($today, $s);

                return $days >= $minDays && $days <= $maxDays && $this->isLow($s);
            })
            // ทริปละรอบเดียว — รอบที่เหลือน้อยที่สุด
            ->groupBy('trip_id')
            ->map(fn (Collection $g) => $g->sortBy(fn (TripSchedule $s) => [$s->available_seats, $s->departure_date->toDateString()])->first())
            ->map(function (TripSchedule $s) use ($today) {
                $available = $s->available_seats;
                $days = $this->daysUntil($today, $s);

                return $this->candidate(
                    kind: 'low_seats',
                    topic: "low_seats:{$s->id}",
                    score: 70 + (6 - min(5, $available)) * 3 + ($days <= 14 ? 8 : 0),
                    title: 'ใกล้เต็มแล้ว ⏳',
                    body: "{$s->trip->title} รอบ ".ThaiDate::full($s->departure_date)
                        ." จองแล้ว {$s->booked_seats} คน เหลือเพียง {$available} ที่นั่ง จองก่อนเต็มในแอปได้เลยครับ",
                    data: $this->tripData($s),
                    tripId: (int) $s->trip_id,
                );
            })
            ->values()
            ->all();
    }

    /**
     * รอบที่มีคนจองแล้วแต่ยังไม่ครบจำนวนการันตีออกเดินทาง — เรื่องที่ขายดีที่สุด
     * (เจ้าของ 2026-12-10: "เน้นการตลาด ให้ทริปออก และมีคนจอง") ขาดน้อย + ใกล้วัน
     * คะแนนยิ่งสูง ขาดเกิน needs_people_max คนไม่ส่ง ("ขาดอีก 7 คน" ไม่ชวนใคร)
     * คนที่จองรอบนี้อยู่แล้วไม่ได้ (ตัดทริปที่จองแล้วใน pickFor) — เขาได้ข้อความชวนเพื่อนแยก
     *
     * @return array<int, array<string, mixed>>
     */
    private function needsPeopleCandidates(Collection $rounds, CarbonImmutable $today): array
    {
        [$minDays, $maxDays] = config('daily_picks.needs_people_days', [5, 35]);
        $maxMissing = (int) config('daily_picks.needs_people_max', 5);

        return $rounds
            ->filter(function (TripSchedule $s) use ($today, $minDays, $maxDays, $maxMissing) {
                if ($s->departure_confirmed_at !== null || (int) $s->booked_seats < 1) {
                    return false;
                }
                $missing = $s->seatsToGuarantee();
                $days = $this->daysUntil($today, $s);

                return $missing > 0 && $missing <= $maxMissing && $missing <= $s->available_seats
                    && $days >= $minDays && $days <= $maxDays;
            })
            // ทริปละรอบเดียว — รอบที่ขาดน้อยที่สุด (เท่ากันเอารอบที่ใกล้กว่า)
            ->groupBy('trip_id')
            ->map(fn (Collection $g) => $g->sortBy(fn (TripSchedule $s) => [$s->seatsToGuarantee(), $s->departure_date->toDateString()])->first())
            ->map(function (TripSchedule $s) use ($today) {
                $missing = $s->seatsToGuarantee();
                $booked = (int) $s->booked_seats;

                return $this->candidate(
                    kind: 'needs_people',
                    topic: "needs_people:{$s->id}",
                    score: 75 + max(0, 6 - $missing) * 3 + ($this->daysUntil($today, $s) <= 14 ? 6 : 0),
                    title: "🚐 ขาดอีก {$missing} คน รอบนี้ออกเดินทางแน่นอน",
                    body: "{$s->trip->title} รอบ ".ThaiDate::full($s->departure_date)
                        ." มีคนจองแล้ว {$booked} คน ขาดอีกเพียง {$missing} คนก็การันตีออกเดินทาง ชวนเพื่อนมาด้วยกันได้เลยครับ",
                    data: $this->tripData($s),
                    tripId: (int) $s->trip_id,
                );
            })
            ->values()
            ->all();
    }

    private function daysUntil(CarbonImmutable $today, TripSchedule $s): int
    {
        return (int) $today->diffInDays(
            CarbonImmutable::parse($s->departure_date->toDateString(), self::TIMEZONE),
            false,
        );
    }

    /** @return array<int, array<string, mixed>> */
    private function flashSaleCandidates(Collection $rounds): array
    {
        return $rounds
            ->filter(fn (TripSchedule $s) => $s->flashSaleActive())
            ->groupBy('trip_id')
            ->map(fn (Collection $g) => $g->first())
            ->map(function (TripSchedule $s) {
                $price = (float) $s->flash_sale_price;
                $original = (float) $s->original_price;
                $ends = $s->flash_sale_ends_at
                    ? ' ถึง '.$s->flash_sale_ends_at->timezone(self::TIMEZONE)->format('d/m H:i').' น.'
                    : '';

                return $this->candidate(
                    kind: 'flash_sale',
                    topic: "flash_sale:{$s->id}:".($s->flash_sale_ends_at?->timestamp ?? 'open'),
                    score: 80,
                    title: '⚡ ราคาพิเศษ',
                    body: "{$s->trip->title} รอบ ".ThaiDate::full($s->departure_date)
                        .' ราคา ฿'.number_format($price)
                        .($original > $price ? ' (จาก ฿'.number_format($original).')' : '')
                        .$ends.' จองได้ในแอปครับ',
                    data: $this->tripData($s),
                    tripId: (int) $s->trip_id,
                );
            })
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function longWeekendCandidates(): array
    {
        [$minDays, $maxDays] = config('daily_picks.long_weekend_days', [7, 30]);

        try {
            $weekends = $this->longWeekends->upcoming()['weekends'] ?? [];
        } catch (\Throwable $e) {
            Log::warning('Daily picks: long weekends unavailable', ['error' => $e->getMessage()]);

            return [];
        }

        $out = [];
        foreach ($weekends as $w) {
            $days = (int) ($w['days_until'] ?? 0);
            $open = (int) ($w['open_count'] ?? 0);
            if ($days < $minDays || $days > $maxDays || $open <= 0) {
                continue;
            }

            $names = implode(' · ', array_column($w['holidays'] ?? [], 'name'));
            $lead = ($w['bridge']['text'] ?? null) ?: $names;

            $out[] = $this->candidate(
                kind: 'long_weekend',
                topic: 'long_weekend:'.$w['key'],
                score: $days >= 10 && $days <= 21 ? 85 : 72,
                title: '🗓️ '.$w['title'].' '.$w['range_label'],
                body: trim(($lead !== '' ? $lead.' ' : '')."มี {$open} รอบที่ไปได้พอดี ดูทริปที่ยังว่างในแอปได้เลยครับ"),
                data: ['route' => 'long_weekends', 'focus_key' => $w['key']],
            );
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function specialDayCandidates(Collection $rounds, CarbonImmutable $today, string $slot): array
    {
        $out = [];
        foreach ((array) config('daily_picks.special_days', []) as $key => $day) {
            [$month, $dom] = array_map('intval', explode('-', $day['date']));
            $date = $today->setDate($today->year, $month, $dom);
            if ($date->lt($today)) {
                $date = $date->addYear();
            }
            $daysUntil = (int) $today->diffInDays($date, false);
            $topic = "special:{$key}:{$date->year}";

            if (! empty($day['greeting'])) {
                // อวยพรวันนั้นเลย ครั้งเดียว ตอนเที่ยง
                if ($daysUntil === 0 && $slot === 'midday') {
                    $out[] = $this->candidate(
                        kind: 'greeting',
                        topic: $topic,
                        score: 100,
                        title: $day['title'],
                        body: $day['body'],
                        data: ['route' => 'trips'],
                    );
                }

                continue;
            }

            [$far, $near] = $day['lead'] ?? [14, 5];
            if ($daysUntil > $far || $daysUntil < $near) {
                continue;
            }

            $around = (int) ($day['around'] ?? 3);
            $from = $date->subDays($around);
            $to = $date->addDays($around);
            $fits = $rounds->filter(function (TripSchedule $s) use ($from, $to) {
                $d = $s->departure_date->toDateString();

                return $d >= $from->toDateString() && $d <= $to->toDateString();
            });
            $trips = $fits->pluck('trip_id')->unique()->values();
            if ($trips->isEmpty()) {
                continue;
            }

            $data = $trips->count() === 1
                ? $this->tripData($fits->first())
                : ['route' => 'trips'];

            $out[] = $this->candidate(
                kind: 'special_day',
                topic: $topic,
                score: 88,
                title: $day['title'],
                body: strtr($day['body'], [
                    ':count' => (string) $trips->count(),
                    ':range' => ThaiDate::range($from, $to),
                ]),
                data: $data,
                tripId: $trips->count() === 1 ? (int) $trips->first() : null,
            );
        }

        return $out;
    }

    /**
     * ทริปแนะนำ (แอดมินติดดาว) + ทริปที่คนเปิดดูเยอะ — เรื่อง "ทั่วไป" คะแนนต่ำสุด
     * ใช้เฉพาะวันที่ไม่มีข่าวอื่น (และไม่ส่งรอบเย็น)
     *
     * @param  Collection<int, TripSchedule>  $nearest
     * @return array<int, array<string, mixed>>
     */
    private function featuredCandidates(Collection $nearest): array
    {
        if ($nearest->isEmpty()) {
            return [];
        }

        $trips = Trip::whereIn('id', $nearest->keys())
            ->where('status', 'active')
            ->get(['id', 'is_featured', 'views_count']);

        $featured = $trips->where('is_featured', true);
        $popular = $trips->where('is_featured', false)->sortByDesc('views_count')->take(8);

        $make = function (Trip $t, string $kind, int $score, string $title) use ($nearest) {
            /** @var TripSchedule $s */
            $s = $nearest[$t->id];
            $location = $s->trip->location ? " ({$s->trip->location})" : '';

            return $this->candidate(
                kind: $kind,
                topic: "{$kind}:{$t->id}",
                score: $score,
                title: $title,
                body: "{$s->trip->title}{$location} รอบถัดไป ".ThaiDate::full($s->departure_date)
                    .' ราคา ฿'.number_format((float) $s->effective_price).' ดูรายละเอียดในแอปได้เลยครับ',
                data: $this->tripData($s),
                tripId: (int) $t->id,
            );
        };

        return array_merge(
            $featured->map(fn (Trip $t) => $make($t, 'featured', 50, '🌿 ทริปแนะนำวันนี้'))->values()->all(),
            $popular->map(fn (Trip $t) => $make($t, 'popular', 45, '👀 ทริปที่คนกำลังสนใจ'))->values()->all(),
        );
    }

    /** @return array<string, mixed> */
    private function wishlistCandidate(TripSchedule $s): array
    {
        $available = $s->available_seats;
        $low = $this->isLow($s);

        return $this->candidate(
            kind: 'wishlist',
            topic: "wishlist:{$s->trip_id}",
            score: $low ? 86 : 66,
            title: 'ทริปที่คุณถูกใจ ❤️',
            body: $low
                ? "{$s->trip->title} รอบ ".ThaiDate::full($s->departure_date)." เหลือเพียง {$available} ที่นั่ง จองก่อนเต็มได้เลยครับ"
                : "{$s->trip->title} มีรอบ ".ThaiDate::full($s->departure_date)." ว่างอยู่ {$available} ที่นั่ง จองได้ในแอปเลยครับ",
            data: $this->tripData($s),
            tripId: (int) $s->trip_id,
        );
    }

    /** @return array<string, mixed> */
    private function tripData(TripSchedule $s): array
    {
        return [
            'route' => 'trip',
            'trip_slug' => $s->trip->slug,
            'trip_id' => (int) $s->trip_id,
            'schedule_id' => (int) $s->id,
            '_type' => $s->trip->type,
            '_location' => $s->trip->location,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function candidate(string $kind, string $topic, int $score, string $title, string $body, array $data, ?int $tripId = null): array
    {
        // ประเภท/จังหวัดของทริปไว้ให้คะแนน "ตรงแนวที่เคยไป" — ไม่ส่งไปกับ push
        $type = $data['_type'] ?? null;
        $location = $data['_location'] ?? null;
        unset($data['_type'], $data['_location']);

        return compact('kind', 'topic', 'score', 'title', 'body', 'data', 'type', 'location') + ['trip_id' => $tripId];
    }

    // ── เลือกให้แต่ละคน ────────────────────────────────────────────────

    /**
     * ประวัติของผู้ใช้ก้อนนี้ที่ใช้ตัดสิน — ดึงครั้งเดียวต่อก้อน
     *
     * @param  array<int, int>  $ids
     * @return array<string, array<int, mixed>>
     */
    private function userContext(array $ids, CarbonImmutable $now): array
    {
        $dayStart = MarketingPushCap::dayStart($now);
        $tripSince = $now->subDays((int) config('daily_picks.repeat_trip_days', 7))->utc();
        $topicSince = $now->subDays((int) config('daily_picks.repeat_topic_days', 30))->utc();
        $today = $now->toDateString();

        $ctx = ['count' => [], 'last' => [], 'booked' => [], 'wish' => [], 'trips' => [], 'topics' => [], 'kinds_today' => []];

        // push การตลาดที่ได้ไปแล้ว — วันนี้ (เพดาน + ระยะห่าง) และ 7 วัน (ทริปซ้ำ)
        SmartNotification::query()
            ->whereIn('user_id', $ids)
            ->whereIn('type', MarketingPushCap::TYPES)
            ->where('created_at', '>=', min($dayStart, $tripSince))
            ->get(['user_id', 'type', 'data', 'created_at'])
            ->each(function (SmartNotification $n) use (&$ctx, $dayStart) {
                $uid = (int) $n->user_id;
                if ($n->created_at && $n->created_at->gte($dayStart)) {
                    $ctx['count'][$uid] = ($ctx['count'][$uid] ?? 0) + 1;
                    if (! isset($ctx['last'][$uid]) || $n->created_at->gt($ctx['last'][$uid])) {
                        $ctx['last'][$uid] = $n->created_at;
                    }
                }
                $tripId = (int) ($n->data['trip_id'] ?? 0);
                if ($tripId > 0) {
                    $ctx['trips'][$uid][$tripId] = true;
                }
            });

        // เตือนให้รีวิว (SendReviewRemindersJob 11:55) ไม่ใช่ push การตลาด ไม่กินเพดานต่อวัน
        // แต่ต้องเว้นระยะเหมือนกัน ไม่งั้นลูกค้าได้สองข้อความติดกันตอนเที่ยง
        SmartNotification::query()
            ->whereIn('user_id', $ids)
            ->where('type', 'review_invite')
            ->where('created_at', '>=', $dayStart)
            ->get(['user_id', 'created_at'])
            ->each(function (SmartNotification $n) use (&$ctx) {
                $uid = (int) $n->user_id;
                if (! isset($ctx['last'][$uid]) || $n->created_at->gt($ctx['last'][$uid])) {
                    $ctx['last'][$uid] = $n->created_at;
                }
            });

        DailyPickSend::query()
            ->whereIn('user_id', $ids)
            ->where('created_at', '>=', min($topicSince, $tripSince))
            ->get(['user_id', 'sent_on', 'kind', 'topic', 'trip_id', 'created_at'])
            ->each(function (DailyPickSend $s) use (&$ctx, $tripSince, $today) {
                $uid = (int) $s->user_id;
                $ctx['topics'][$uid][$s->topic] = true;
                if ($s->trip_id && $s->created_at && $s->created_at->gte($tripSince)) {
                    $ctx['trips'][$uid][(int) $s->trip_id] = true;
                }
                if ($s->sent_on?->toDateString() === $today) {
                    $ctx['kinds_today'][$uid][$s->kind] = true;
                }
            });

        // ทริปที่จองไว้แล้วและยังไม่ได้ไป — ไม่ชวนจองซ้ำ
        Booking::query()
            ->join('trip_schedules', 'trip_schedules.id', '=', 'bookings.schedule_id')
            ->whereIn('bookings.user_id', $ids)
            ->whereIn('bookings.status', ['pending', 'confirmed'])
            ->whereDate('trip_schedules.departure_date', '>=', $now->toDateString())
            ->get(['bookings.user_id', 'trip_schedules.trip_id'])
            ->each(function ($row) use (&$ctx) {
                $ctx['booked'][(int) $row->user_id][(int) $row->trip_id] = true;
            });

        // สนใจทริปนี้: กดหัวใจ หรือกด "แจ้งเตือนฉัน" ไว้
        WishlistItem::query()
            ->whereIn('user_id', $ids)
            ->get(['user_id', 'trip_id'])
            ->each(function (WishlistItem $w) use (&$ctx) {
                $ctx['wish'][(int) $w->user_id][(int) $w->trip_id] = true;
            });
        TripAlert::query()
            ->whereIn('user_id', $ids)
            ->get(['user_id', 'trip_id'])
            ->each(function (TripAlert $a) use (&$ctx) {
                $ctx['wish'][(int) $a->user_id][(int) $a->trip_id] = true;
            });

        // แนวที่เคยไป (ประเภททริป / จังหวัด) จากทริปที่เคยจองจริง — เรื่องที่ตรงแนวได้คะแนนเพิ่ม
        $ctx['likes'] = [];
        Booking::query()
            ->join('trip_schedules', 'trip_schedules.id', '=', 'bookings.schedule_id')
            ->join('trips', 'trips.id', '=', 'trip_schedules.trip_id')
            ->whereIn('bookings.user_id', $ids)
            ->whereIn('bookings.status', ['confirmed', 'completed'])
            ->get(['bookings.user_id', 'trips.type', 'trips.location'])
            ->each(function ($row) use (&$ctx) {
                $uid = (int) $row->user_id;
                if ($row->type) {
                    $ctx['likes'][$uid]['type:'.$row->type] = true;
                }
                if ($row->location) {
                    $ctx['likes'][$uid]['loc:'.$row->location] = true;
                }
            });

        return $ctx;
    }

    /**
     * @param  array{candidates: array<int, array<string, mixed>>, wishlist: array<int, array<string, mixed>>}  $pool
     * @param  array<string, array<int, mixed>>  $ctx
     * @return array<string, mixed>|null
     */
    private function pickFor(int $userId, array $pool, array $ctx, int $minScore, CarbonImmutable $now): ?array
    {
        if (($ctx['count'][$userId] ?? 0) >= MarketingPushCap::limit()) {
            return null;
        }
        $last = $ctx['last'][$userId] ?? null;
        $gap = (int) config('daily_picks.min_gap_hours', 3);
        if ($last !== null && $last->gt($now->subHours($gap))) {
            return null;
        }

        $options = $pool['candidates'];
        foreach (array_keys($ctx['wish'][$userId] ?? []) as $tripId) {
            if (isset($pool['wishlist'][$tripId])) {
                $options[] = $pool['wishlist'][$tripId];
            }
        }

        $best = null;
        $bestScore = PHP_INT_MIN;
        foreach ($options as $c) {
            $tripId = $c['trip_id'];
            if ($tripId !== null && (isset($ctx['booked'][$userId][$tripId]) || isset($ctx['trips'][$userId][$tripId]))) {
                continue;
            }
            if (isset($ctx['topics'][$userId][$c['topic']]) || isset($ctx['kinds_today'][$userId][$c['kind']])) {
                continue;
            }

            $score = $c['score'];
            if ($tripId !== null && $c['kind'] !== 'wishlist' && isset($ctx['wish'][$userId][$tripId])) {
                $score += 15;
            } elseif (($c['type'] ?? null) !== null && (
                isset($ctx['likes'][$userId]['type:'.$c['type']])
                || isset($ctx['likes'][$userId]['loc:'.($c['location'] ?? '')])
            )) {
                $score += 8;
            }
            if ($score < $minScore) {
                continue;
            }
            // คะแนนสูสีกระจายไปคนละเรื่อง — ไม่ใช่ทุกคนได้ทริปเดียวกันหมด (คงที่ต่อคน+เรื่อง)
            $score += crc32($userId.'|'.$c['topic']) % 7;

            if ($score > $bestScore) {
                $best = $c;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * @param  array<string, mixed>  $pick
     * @param  array<int, int>  $userIds
     */
    private function deliver(array $pick, array $userIds, string $slot, CarbonImmutable $now): int
    {
        $data = $pick['data'] + ['kind' => $pick['kind'], 'topic' => $pick['topic'], 'slot' => $slot];

        try {
            // created_at ตั้งเอง (คอลัมน์ใช้เวลาฐานข้อมูลเป็นค่าตั้งต้น) — ใช้วัดผล "จองภายใน 3 วัน"
            $dispatch = (new BroadcastDispatch)->forceFill([
                'created_at' => $now->utc(),
                'event_type' => self::TYPE,
                'dedupe_key' => 'daily_pick:'.$now->toDateString().":{$slot}:".$pick['topic'],
                'title' => $pick['title'],
                'body' => $pick['body'],
                'data' => $data,
                'audience' => BroadcastDispatch::AUDIENCE_ALL,
                'audience_label' => 'ข่าวประจำวัน · '.(self::KIND_LABELS[$pick['kind']] ?? $pick['kind']),
                'recipients_count' => count($userIds),
            ]);
            $dispatch->save();
        } catch (QueryException) {
            return 0;
        }

        $stamp = $now->utc()->toDateTimeString();
        $rows = array_map(fn (int $uid) => [
            'user_id' => $uid,
            'sent_on' => $now->toDateString(),
            'slot' => $slot,
            'kind' => $pick['kind'],
            'topic' => $pick['topic'],
            'trip_id' => $pick['trip_id'],
            'created_at' => $stamp,
        ], $userIds);
        foreach (array_chunk($rows, 500) as $chunk) {
            DailyPickSend::insertOrIgnore($chunk);
        }

        foreach (array_chunk($userIds, SendBroadcastNotificationJob::CHUNK_SIZE) as $ids) {
            SendBroadcastNotificationChunkJob::dispatch(
                $ids,
                self::TYPE,
                $pick['title'],
                $pick['body'],
                $data,
                $dispatch->id,
                true,
            );
        }

        return count($userIds);
    }
}
