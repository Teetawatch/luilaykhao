<?php

namespace App\Services;

use App\Jobs\SendBroadcastNotificationJob;
use App\Models\BroadcastDispatch;
use App\Models\SaleCampaign;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Support\SiteSettings;
use App\Support\ThaiDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * Drives automatic, sales-driving push broadcasts to the whole customer base —
 * no manual "post an announcement" step. Each event (a freshly published trip,
 * a round running low on seats) fires once thanks to a dedupe ledger, and is
 * held until daytime so customers aren't woken at 3am.
 *
 * Delivery itself is fanned out by [SendBroadcastNotificationJob].
 */
class BroadcastNotificationService
{
    public const TIMEZONE = 'Asia/Bangkok';

    /** Don't push before this hour (local time). */
    public const QUIET_START_HOUR = 21;

    /** …or after midnight until this hour — held messages flush at this time. */
    public const QUIET_END_HOUR = 8;

    /**
     * Types that go out at once even inside quiet hours. "ใกล้เต็ม" fires once
     * per round and only matters while seats are left — held until 08:00 the
     * round is often gone (owner 2026-12-21: a 22:50 booking left 1 seat and
     * nobody heard). Everything else still waits (2026-12-10 rule).
     */
    public const QUIET_HOURS_EXEMPT = ['low_seats'];

    /**
     * Seats at or below this (and above zero) trigger an "almost sold out" blast.
     * Default only — read it through [lowSeatThreshold()], which honours the
     * admin-editable site settings.
     */
    public const LOW_SEAT_THRESHOLD = 3;

    /**
     * ประกาศแคมเปญวันพิเศษ (9.9 / 10.10) ตอนที่มันเริ่ม — ยิงครั้งเดียวต่อแคมเปญ
     * ผ่านคีย์กันซ้ำ ต่างจาก flash sale ตรงที่ไม่ผูกกับรอบใดรอบหนึ่ง จึงพาไป
     * หน้ารวมทริปแทนที่จะเป็นหน้าทริปเดียว
     */
    public function broadcastSaleCampaign(SaleCampaign $campaign): bool
    {
        if (! $campaign->isLive()) {
            return false;
        }

        $endsAt = $campaign->ends_at->timezone(self::TIMEZONE);
        $badge = $campaign->badge_label ? $campaign->badge_label.' ' : '';

        return $this->broadcast(
            'sale_campaign',
            'sale_campaign:'.$campaign->id.':'.$campaign->starts_at->timestamp,
            '🎉 '.$badge.$campaign->name,
            trim(
                ($campaign->tagline ?: $campaign->discountLabel().' สำหรับทุกทริป')
                .' ถึงวันที่ '.$endsAt->format('d/m').' เวลา '.$endsAt->format('H:i').' น.'
            ),
            [
                'route' => 'trips',
                'sale_campaign_id' => $campaign->id,
            ],
        );
    }

    /**
     * Announce a newly published trip to everyone.
     */
    public function broadcastNewTrip(Trip $trip): bool
    {
        return $this->broadcast(
            'new_trip',
            "new_trip:{$trip->id}",
            'ทริปใหม่เปิดให้จองแล้ว 🌿',
            "{$trip->title} เปิดรับจองแล้ววันนี้ ดูรายละเอียดและสำรองที่นั่งได้ในแอปครับ",
            [
                'route' => 'trip',
                'trip_slug' => $trip->slug,
                'trip_id' => $trip->id,
            ],
        );
    }

    /** แถวประกาศ "ทริปใหม่" ของทริปนี้ (null = ยังไม่เคยประกาศ) */
    public function newTripDispatch(Trip $trip): ?BroadcastDispatch
    {
        return BroadcastDispatch::where('dedupe_key', "new_trip:{$trip->id}")->first();
    }

    /**
     * Announce a brand-new departure round of an already-published trip to
     * everyone. Skipped for the trip's very first round, since [broadcastNewTrip]
     * already covers that — otherwise customers would get two near-identical
     * pushes when a fresh trip and its first round are created together.
     */
    public function broadcastNewSchedule(TripSchedule $schedule): void
    {
        $trip = $schedule->trip;
        if (! $trip || $trip->status !== 'active' || $schedule->departure_date === null) {
            return;
        }

        // Only treat this as a "new round" when the trip already had another
        // bookable round before this one.
        $hasOtherBookableRound = $trip->schedules()
            ->where('id', '!=', $schedule->id)
            ->where('status', 'open')
            ->whereDate('departure_date', '>=', now(self::TIMEZONE)->startOfDay())
            ->exists();
        if (! $hasOtherBookableRound) {
            return;
        }

        $this->broadcast(
            'new_schedule',
            "new_schedule:{$schedule->id}",
            'เปิดรอบเดินทางใหม่ 📅',
            "{$trip->title} เปิดรับจองรอบวันที่ ".ThaiDate::full($schedule->departure_date)
                .' แล้ว สำรองที่นั่งได้ในแอปครับ',
            [
                'route' => 'trip',
                'trip_slug' => $trip->slug,
                'trip_id' => $trip->id,
                'schedule_id' => $schedule->id,
            ],
        );
    }

    /**
     * ประกาศ "เปิดรอบใหม่" รวมครั้งเดียวสำหรับหลายรอบของทริปเดียวกัน — ใช้ตอนแอดมิน
     * สร้างรอบทีละเยอะ ๆ แบบเงียบแล้วเลือกแจ้งรวม แทนที่ลูกค้าจะโดนเด้งทีละรอบ
     * กฎเดียวกับ [broadcastNewSchedule]: ทริปต้องเผยแพร่อยู่ และต้องมีรอบอื่นเปิดจอง
     * อยู่ก่อนแล้ว (ไม่งั้นนี่คือรอบแรกของทริปที่ new_trip ประกาศไปแล้ว)
     *
     * @param  Collection<int, TripSchedule>  $schedules
     */
    public function broadcastNewRounds(Trip $trip, Collection $schedules): bool
    {
        if ($trip->status !== 'active') {
            return false;
        }

        $today = now(self::TIMEZONE)->startOfDay();
        $rounds = $schedules
            ->filter(fn (TripSchedule $s) => (int) $s->trip_id === (int) $trip->id
                && $s->status === 'open'
                && $s->departure_date !== null
                && $s->departure_date->gte($today))
            ->sortBy(fn (TripSchedule $s) => $s->departure_date->toDateString())
            ->values();
        if ($rounds->isEmpty()) {
            return false;
        }

        $hasOtherBookableRound = $trip->schedules()
            ->whereNotIn('id', $rounds->pluck('id'))
            ->where('status', 'open')
            ->whereDate('departure_date', '>=', $today)
            ->exists();
        if (! $hasOtherBookableRound) {
            return false;
        }

        $first = $rounds->first();
        $last = $rounds->last();
        $body = $rounds->count() === 1
            ? "{$trip->title} เปิดรับจองรอบวันที่ ".ThaiDate::full($first->departure_date).' แล้ว สำรองที่นั่งได้ในแอปครับ'
            : "{$trip->title} เปิดรับจองเพิ่ม {$rounds->count()} รอบ ระหว่างวันที่ "
                .ThaiDate::full($first->departure_date).' ถึง '.ThaiDate::full($last->departure_date)
                .' แล้ว สำรองที่นั่งได้ในแอปครับ';

        // คีย์กันซ้ำผูกกับชุดรอบนี้ — กดประกาศชุดเดิมซ้ำไม่ยิงซ้ำ (dedupe_key ยาวได้ 255
        // ตัว รายการไอดีหลายสิบรอบจึงย่อเป็น hash)
        $ids = $rounds->pluck('id')->sort()->implode(',');

        return $this->broadcast(
            'new_schedule',
            "new_schedules:{$trip->id}:".sha1($ids),
            'เปิดรอบเดินทางใหม่ 📅',
            $body,
            [
                'route' => 'trip',
                'trip_slug' => $trip->slug,
                'trip_id' => $trip->id,
                'schedule_id' => $first->id,
            ],
        );
    }

    /**
     * Announce a flash sale on a round to the whole customer base. Self-guarding
     * (only fires while the sale is live). The dedupe key carries the end time
     * and price, so re-opening a sale or changing its terms re-notifies, while a
     * no-op re-save does not. Safe to call from the schedule observer.
     */
    public function broadcastFlashSale(TripSchedule $schedule): void
    {
        $trip = $schedule->trip;
        if (! $trip || $schedule->departure_date === null || ! $schedule->flashSaleActive()) {
            return;
        }

        $price = (float) $schedule->flash_sale_price;
        $original = $schedule->original_price;
        $endsClause = $schedule->flash_sale_ends_at
            ? ' ถึง '.$schedule->flash_sale_ends_at->timezone(self::TIMEZONE)->format('d/m H:i').' น.'
            : '';

        $endsKey = $schedule->flash_sale_ends_at?->timestamp ?? 'open';

        $this->broadcast(
            'flash_sale',
            "flash_sale:{$schedule->id}:{$endsKey}:".(int) $price,
            '⚡ Flash Sale ราคาพิเศษ',
            "{$trip->title} รอบ ".ThaiDate::full($schedule->departure_date)
                .' ราคาพิเศษ ฿'.number_format($price)
                .($original > $price ? ' (จาก ฿'.number_format($original).')' : '')
                .$endsClause.' จองได้ในแอปครับ',
            [
                'route' => 'trip',
                'trip_slug' => $trip->slug,
                'trip_id' => $trip->id,
                'schedule_id' => $schedule->id,
            ],
        );
    }

    /**
     * Announce a round that's almost sold out, to create urgency. Once per
     * round (2026-12-10: it used to blast at every seat level …:3, …:2, …:1 —
     * three pushes to the whole base for one round was the noisiest thing we
     * sent). Self-guarding, so it's safe to call directly from a booking.
     */
    public function broadcastLowSeats(TripSchedule $schedule): void
    {
        $trip = $schedule->trip;
        if (! $trip || $schedule->departure_date === null) {
            return;
        }

        $available = $schedule->available_seats;

        // Only the low band above zero blasts (a full round is handled elsewhere).
        if ($available <= 0 || $available > self::lowSeatThreshold()) {
            return;
        }

        // รอบที่เคยประกาศแบบรายระดับไปแล้ว (คีย์รุ่นเก่า low_seats:{id}:{n}) ไม่ประกาศซ้ำ
        if (BroadcastDispatch::where('dedupe_key', 'like', "low_seats:{$schedule->id}:%")->exists()) {
            return;
        }

        $this->broadcast(
            'low_seats',
            "low_seats:{$schedule->id}",
            'ที่นั่งใกล้เต็มแล้ว ⏳',
            "{$trip->title} รอบ ".ThaiDate::full($schedule->departure_date)
                ." เหลือที่นั่งเพียง {$available} ที่นั่ง จองได้ในแอปครับ",
            [
                'route' => 'trip',
                'trip_slug' => $trip->slug,
                'trip_id' => $trip->id,
                'schedule_id' => $schedule->id,
            ],
        );
    }

    /**
     * ตรงข้ามกับ [broadcastLowSeats] — รอบที่ตึงอยู่แล้ว (เต็มหรือเหลือไม่กี่ที่)
     * เพิ่งได้ที่นั่งคืนมาจากการยกเลิก/ลบการจอง จึงประกาศให้คนที่พลาดรอบนี้ไป
     * รู้ว่ามีที่ว่างแล้ว ยิงครั้งเดียวต่อ "จำนวนที่ว่าง" หนึ่งระดับ (…:1 / …:2)
     * เพื่อกันสแปมเวลาแอดมินลบหลายรายการติดกัน self-guarding
     */
    public function broadcastSeatsFreed(TripSchedule $schedule): void
    {
        $trip = $schedule->trip;
        if (! $trip || $schedule->departure_date === null || $schedule->status !== 'open') {
            return;
        }

        // รอบที่ผ่านไปแล้วไม่ต้องประกาศ
        if ($schedule->departure_date->lt(now(self::TIMEZONE)->startOfDay())) {
            return;
        }

        $available = $schedule->available_seats;

        // ประกาศเฉพาะรอบที่ยัง "หายาก" อยู่ — รอบที่ว่างเยอะไม่ใช่ข่าว
        if ($available <= 0 || $available > self::lowSeatThreshold()) {
            return;
        }

        $this->broadcast(
            'seats_freed',
            "seats_freed:{$schedule->id}:{$available}",
            'มีที่นั่งว่างเพิ่ม 🎟️',
            "{$trip->title} รอบ ".ThaiDate::full($schedule->departure_date)
                ." มีที่นั่งว่างเพิ่ม {$available} ที่นั่ง จองได้แล้วในแอปครับ",
            [
                'route' => 'trip',
                'trip_slug' => $trip->slug,
                'trip_id' => $trip->id,
                'schedule_id' => $schedule->id,
            ],
        );
    }

    /**
     * ระบบสถานะการันตีออกเดินทาง — ยิงเมื่อรอบขยับขึ้นเป็น 🟡 Almost Ready
     * (จอง 5-7 ที่นั่ง ขาดอีกนิดเดียวรถออกชัวร์) ยิงครั้งเดียวต่อรอบ (dedupe ledger)
     * ไม่เปิดส่วนลดให้เอง — flash sale รายรอบเป็นงานของแอดมินเท่านั้น
     * self-guarding — เรียกจากการจองได้ทันที
     */
    public function broadcastAlmostReady(TripSchedule $schedule): void
    {
        $trip = $schedule->trip;
        if (! $trip || $schedule->departure_date === null) {
            return;
        }

        // ต้องอยู่ในแถบ Almost Ready จริง ๆ (กัน race / เรียกซ้ำ)
        if ($schedule->departureStatus() !== TripSchedule::STATUS_ALMOST_READY) {
            return;
        }

        $seatsLeft = $schedule->seatsToGuarantee();

        $this->broadcast(
            'almost_ready',
            "almost_ready:{$schedule->id}",
            '🟡 ใกล้การันตีออกเดินทางแล้ว',
            "{$trip->title} รอบ ".ThaiDate::full($schedule->departure_date)
                ." ขาดอีกเพียง {$seatsLeft} ที่นั่งก็การันตีออกเดินทางทันที จองได้ในแอปครับ",
            [
                'route' => 'trip',
                'trip_slug' => $trip->slug,
                'trip_id' => $trip->id,
                'schedule_id' => $schedule->id,
            ],
        );
    }

    /**
     * ระบบสถานะการันตีออกเดินทาง — ยิงเมื่อรอบขยับขึ้นเป็น 🟢 Guaranteed Departure
     * (จองครบ 8 ที่นั่งขึ้นไป การันตีออกแน่นอน 100%) สร้าง FOMO ให้คนที่ยังลังเล
     * รีบจองที่นั่งที่เหลือ ยิงครั้งเดียวต่อรอบ self-guarding
     */
    public function broadcastGuaranteed(TripSchedule $schedule): void
    {
        $trip = $schedule->trip;
        if (! $trip || $schedule->departure_date === null) {
            return;
        }

        if ($schedule->departureStatus() !== TripSchedule::STATUS_GUARANTEED) {
            return;
        }

        // รอบที่เต็มแล้วปล่อยให้ broadcastSoldOut จัดการ (ชวนเข้าคิว waitlist)
        if ($schedule->available_seats <= 0) {
            return;
        }

        $this->broadcast(
            'guaranteed',
            "guaranteed:{$schedule->id}",
            '🟢 การันตีออกเดินทางแล้ว',
            "{$trip->title} รอบ ".ThaiDate::full($schedule->departure_date)
                .' มีผู้ร่วมเดินทางครบตามกำหนด ออกเดินทางแน่นอน ยังเหลืออีก '
                ."{$schedule->available_seats} ที่นั่ง จองได้ในแอปครับ",
            [
                'route' => 'trip',
                'trip_slug' => $trip->slug,
                'trip_id' => $trip->id,
                'schedule_id' => $schedule->id,
            ],
        );
    }

    /**
     * Announce a round that's just sold out — nudges customers onto the waitlist
     * and creates FOMO. Once each time the round fills, at most once a day (see
     * [reopenSoldOut]). Self-guarding, safe to call from a booking.
     */
    public function broadcastSoldOut(TripSchedule $schedule): void
    {
        $trip = $schedule->trip;
        if (! $trip || $schedule->departure_date === null) {
            return;
        }

        // Only blast when the round is genuinely full.
        if ($schedule->available_seats > 0) {
            return;
        }

        $this->broadcast(
            'sold_out',
            "sold_out:{$schedule->id}",
            'ที่นั่งเต็มแล้ว',
            "{$trip->title} รอบ ".ThaiDate::full($schedule->departure_date)
                .' เต็มแล้ว หากสนใจ สามารถลงชื่อรอที่นั่งว่างไว้ได้ ระบบจะแจ้งให้ทราบทันทีเมื่อมีที่นั่งว่างครับ',
            [
                'route' => 'trip',
                'trip_slug' => $trip->slug,
                'trip_id' => $trip->id,
                'schedule_id' => $schedule->id,
            ],
        );
    }

    /**
     * รอบที่เคยประกาศ "เต็มแล้ว" มีที่ว่างอีกครั้ง — คืนคีย์กันซ้ำ เพื่อให้ประกาศได้ใหม่
     * ตอนกลับมาเต็ม (2026-12-25: รอบที่มีคนยกเลิกแล้วถูกจองเต็มอีกครั้งเงียบสนิท เพราะ
     * คีย์ sold_out:{id} ใช้ได้ครั้งเดียวตลอดกาล)
     *
     * ไม่เกินวันละครั้งต่อรอบ: ถ้าประกาศล่าสุดถึงลูกค้าวันนี้ ยังไม่คืน — sweepLowSeats()
     * จะมาคืนให้พรุ่งนี้ถ้ารอบยังว่างอยู่ ประกาศที่ถูกเลื่อนพ้นช่วงเงียบนับวันที่ส่งจริง
     */
    public function reopenSoldOut(TripSchedule $schedule): void
    {
        if ($schedule->available_seats <= 0) {
            return;
        }

        $dispatch = BroadcastDispatch::where('dedupe_key', "sold_out:{$schedule->id}")->first();
        if (! $dispatch) {
            return;
        }

        $announcedAt = CarbonImmutable::instance($dispatch->created_at)->timezone(self::TIMEZONE);
        $deliveredAt = $this->quietHoursDelay($announcedAt) ?? $announcedAt;
        if ($deliveredAt->gte(CarbonImmutable::now(self::TIMEZONE)->startOfDay())) {
            return;
        }

        $dispatch->releaseDedupeKey();
    }

    /**
     * Sweep all bookable rounds and blast the ones that just dipped to a low
     * seat count. Idempotent — the dedupe ledger keeps each round to one blast
     * per seat level. Scheduled to run periodically.
     */
    public function sweepLowSeats(): void
    {
        TripSchedule::with('trip')
            ->where('status', 'open')
            ->whereDate('departure_date', '>=', now(self::TIMEZONE)->startOfDay())
            ->chunkById(200, function ($schedules) {
                foreach ($schedules as $schedule) {
                    // ทุกตัว self-guard สถานะ/threshold และ dedupe ต่อรอบเอง
                    // — จึงเรียกซ้ำได้ปลอดภัย เผื่อการจองพลาดการยิงเรียลไทม์ไป
                    $this->broadcastAlmostReady($schedule);
                    $this->broadcastGuaranteed($schedule);
                    $this->broadcastLowSeats($schedule);
                    // ตาข่ายกันพลาดสำหรับรอบที่เต็มจากทางอื่นที่ไม่ใช่การจอง
                    // (แอดมินย้ายผู้โดยสารเข้ามา ฯลฯ) — self-guard ว่าเต็มจริงและ dedupe แล้ว
                    $this->broadcastSoldOut($schedule);
                    $this->reopenSoldOut($schedule);
                }
            });
    }

    /**
     * Claim the dedupe key, then queue delivery (deferred out of quiet hours).
     * Returns false when this event was already broadcast.
     *
     * @param  array<string, mixed>  $data
     */
    public function broadcast(
        string $eventType,
        string $dedupeKey,
        string $title,
        string $body,
        array $data = [],
    ): bool {
        // Atomically claim the key — a unique index makes a duplicate insert
        // throw, which we treat as "already sent" and swallow.
        try {
            $dispatch = BroadcastDispatch::create([
                'event_type' => $eventType,
                'dedupe_key' => $dedupeKey,
                'title' => $title,
                'body' => $body,
                'data' => $data,
                'audience' => BroadcastDispatch::AUDIENCE_ALL,
                'audience_label' => 'ลูกค้าทั้งหมด',
            ]);
        } catch (QueryException $e) {
            return false;
        }

        $job = new SendBroadcastNotificationJob($eventType, $title, $body, $data, $dispatch->id);

        // ทุกประกาศรอพ้นช่วงเงียบ (2026-12-10 เจ้าของเลือก — เดิม "ใกล้เต็ม/Flash Sale"
        // ส่งทันทีแม้ตีสาม) ยกเว้น QUIET_HOURS_EXEMPT ("ใกล้เต็ม" ส่งทันที 2026-12-21)
        // ส่วนที่หมดความหมายระหว่างรอ (รอบเต็มแล้ว เซลจบแล้ว)
        // SendBroadcastNotificationJob เช็คซ้ำตอนส่งแล้วทิ้งไป (BroadcastRelevance)
        $delay = in_array($eventType, self::QUIET_HOURS_EXEMPT, true) ? null : $this->quietHoursDelay();
        dispatch($delay !== null ? $job->delay($delay) : $job);

        return true;
    }

    /**
     * If we're inside quiet hours, return the delay until the next allowed send
     * time; otherwise null (send now).
     */
    public function quietHoursDelay(?CarbonImmutable $now = null): ?CarbonImmutable
    {
        // Quiet hours can be switched off entirely (send immediately, any hour) —
        // either at deploy time via config, or at runtime from the settings page.
        if (! config('services.broadcast_notifications.quiet_hours', true)
            || ! SiteSettings::bool('quiet_hours_enabled')) {
            return null;
        }

        $startHour = self::quietStartHour();
        $endHour = self::quietEndHour();

        $now = $now ?? CarbonImmutable::now(self::TIMEZONE);
        $hour = $now->hour;

        $inQuietHours = $hour >= $startHour || $hour < $endHour;
        if (! $inQuietHours) {
            return null;
        }

        // Next quiet-end hour — today if we're past midnight, tomorrow if it's
        // still the late-evening window.
        $target = $now->setTime($endHour, 0);
        if ($hour >= $startHour) {
            $target = $target->addDay();
        }

        return $target;
    }

    /** ที่นั่งเหลือเท่าไหร่จึงยิง "ใกล้เต็ม" — แอดมินปรับได้ที่หน้าตั้งค่าระบบ */
    public static function lowSeatThreshold(): int
    {
        return max(1, SiteSettings::int('low_seat_threshold'));
    }

    public static function quietStartHour(): int
    {
        return min(23, max(0, SiteSettings::int('quiet_start_hour')));
    }

    public static function quietEndHour(): int
    {
        return min(23, max(0, SiteSettings::int('quiet_end_hour')));
    }
}
