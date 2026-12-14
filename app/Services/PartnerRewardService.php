<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Partner;
use App\Models\PartnerAttribution;
use App\Models\PartnerAuditLog;
use App\Models\PartnerCommission;
use App\Models\PartnerLinkEvent;
use App\Models\PartnerRewardBudget;
use App\Models\PartnerRewardEvent;
use App\Models\User;
use App\Models\WishlistItem;
use App\Support\PartnerRewardSettings;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * รายได้จากกิจกรรมของพาร์ทเนอร์/ครีเอเตอร์ (Creator Partner) — คลิกคุณภาพ, หัวใจ, เริ่มจอง
 *
 * กติกาเงิน (เซิร์ฟเวอร์ตัดสินทั้งหมด ไม่เชื่อตัวเลขจากเครื่องลูกค้า):
 * - ทุกรายการเป็นสตางค์ และเป็นอัตรา ณ ตอนได้สิทธิ์
 * - กันให้ซ้ำสองชั้น: idempotency_key (unique) + เช็ค "คนเดิมทริปเดิมใน 24 ชม." ในล็อกเดียวกัน
 * - งบรายเดือนทั้งระบบ: ล็อกแถว partner_reward_budgets ของเดือนก่อนตัดสินทุกครั้ง
 *   คำขอพร้อมกันจึงเรียงคิวกันที่แถวนี้ งบไม่มีทางเกิน · ถูกปฏิเสธทีหลัง = คืนงบ
 * - เพดานต่อคนต่อวัน (เฉพาะค่าคลิก) นับในล็อกเดียวกัน
 * - ได้สิทธิ์แล้วรอ validation_days → validateDue() รวมเป็นแถวเดียวต่อพาร์ทเนอร์ต่อวันต่อประเภท
 *   ใน partner_commissions (สถานะ approved) แล้วไหลเข้าการโอนเดิม (PartnerService::recordPayout)
 * - ความเสี่ยงสูง = held รอทีมงาน ไม่ปฏิเสธเอง ไม่ระงับบัญชีเอง
 *
 * ปิดค่าคลิกได้โดยไม่กระทบค่าคอมการจองเลย — สองระบบแยกกันตั้งแต่ตอนให้สิทธิ์
 */
class PartnerRewardService
{
    private const TZ = 'Asia/Bangkok';

    public function __construct(private PartnerCampaignService $campaigns) {}

    /** ผลของการให้รางวัลที่ไม่ได้เงิน — แสดงในสถิติ "ผ่านเกณฑ์แต่ไม่ได้รายได้" */
    public const NOTE_OFF = 'off';

    public const NOTE_PARTNER_OFF = 'partner_off';

    public const NOTE_REPEAT = 'repeat_visitor';

    public const NOTE_DAILY_CAP = 'daily_cap';

    public const NOTE_BUDGET = 'budget';

    /**
     * ให้รางวัลหนึ่งรายการ — คืน [event|null, note|null] (note = เหตุผลที่ไม่ได้)
     *
     * @param  array{trip_id?: ?int, partner_link_id?: ?int, partner_link_event_id?: ?int, booking_id?: ?int, user_id?: ?int, visitor_hash?: ?string, risk_score?: int, risk_reasons?: array}  $attrs
     * @return array{0: ?PartnerRewardEvent, 1: ?string}
     */
    public function grant(string $kind, Partner $partner, string $idempotencyKey, array $attrs = []): array
    {
        if (! PartnerRewardSettings::kindEnabled($kind)) {
            return [null, self::NOTE_OFF];
        }
        if (! $partner->isActive() || ! $partner->click_rewards_enabled) {
            return [null, self::NOTE_PARTNER_OFF];
        }

        // กฎอัตราเฉพาะคน (เฟส 3) — null = ตัวเลขกลาง
        $rate = PartnerRewardSettings::rateSatangFor($partner, $kind);
        if ($rate <= 0) {
            return [null, self::NOTE_OFF];
        }

        $now = Carbon::now(self::TZ);
        $day = $now->toDateString();
        $risk = max(0, min(100, (int) ($attrs['risk_score'] ?? 0)));
        $held = $risk >= PartnerRewardSettings::int('hold_risk_score');

        try {
            return DB::transaction(function () use ($kind, $partner, $idempotencyKey, $attrs, $rate, $now, $day, $risk, $held) {
                $budget = $this->lockBudget($now->format('Y-m'));

                if (PartnerRewardEvent::where('idempotency_key', $idempotencyKey)->exists()) {
                    return [null, self::NOTE_REPEAT];
                }

                if ($kind === PartnerRewardEvent::KIND_CLICK) {
                    if ($this->repeatClick($partner, $attrs, $now)) {
                        return [null, self::NOTE_REPEAT];
                    }

                    // เพดานรายวันนับเฉพาะส่วนปกติ — ส่วนที่แคมเปญเพิ่มให้ไม่ถูกเพดานตัด
                    $today = PartnerRewardEvent::where('partner_id', $partner->id)
                        ->where('kind', PartnerRewardEvent::KIND_CLICK)
                        ->whereDate('day', $day)
                        ->whereIn('status', PartnerRewardEvent::LIVE_STATUSES)
                        ->selectRaw('COUNT(*) as n, COALESCE(SUM(amount_satang - campaign_extra_satang), 0) as total')
                        ->first();

                    if ((int) $today->n >= PartnerRewardSettings::dailyMaxCountFor($partner)
                        || (int) $today->total + $rate > PartnerRewardSettings::dailyMaxAmountSatangFor($partner)) {
                        return [null, self::NOTE_DAILY_CAP];
                    }
                }

                // แคมเปญคูณค่าคลิก — ส่วนที่เพิ่มตัดจากงบแคมเปญ (ไม่พอ = ได้อัตราปกติ)
                $campaign = $kind === PartnerRewardEvent::KIND_CLICK
                    ? $this->campaigns->clickCampaignFor($partner, $attrs['trip_id'] ?? null, $now)
                    : null;
                $extra = $campaign ? (int) round($rate * ((float) $campaign->click_multiplier - 1)) : 0;

                if ($budget->spent_satang + $rate > PartnerRewardSettings::satang('monthly_budget')) {
                    return [null, self::NOTE_BUDGET];
                }
                // งบรายเดือนนับเต็มจำนวน — เหลือไม่พอส่วนเพิ่ม ก็จ่ายแค่อัตราปกติ
                if ($extra > 0 && $budget->spent_satang + $rate + $extra > PartnerRewardSettings::satang('monthly_budget')) {
                    $extra = 0;
                }
                if ($extra > 0) {
                    $extra = $this->campaigns->claim($campaign->id, $extra);
                }
                $amount = $rate + $extra;

                $event = PartnerRewardEvent::create([
                    'partner_id' => $partner->id,
                    'kind' => $kind,
                    'status' => $held ? PartnerRewardEvent::STATUS_HELD : PartnerRewardEvent::STATUS_PENDING,
                    'amount_satang' => $amount,
                    'day' => $day,
                    'trip_id' => $attrs['trip_id'] ?? null,
                    'partner_link_id' => $attrs['partner_link_id'] ?? null,
                    'partner_link_event_id' => $attrs['partner_link_event_id'] ?? null,
                    'booking_id' => $attrs['booking_id'] ?? null,
                    'user_id' => $attrs['user_id'] ?? null,
                    'visitor_hash' => $attrs['visitor_hash'] ?? null,
                    'idempotency_key' => $idempotencyKey,
                    'risk_score' => $risk,
                    'risk_reasons' => ($attrs['risk_reasons'] ?? []) ?: null,
                    'partner_campaign_id' => $extra > 0 ? $campaign->id : null,
                    'campaign_extra_satang' => $extra,
                    // ทั้งวันครบพร้อมกัน — รวมเป็นแถวเดียวต่อวันได้ในรอบเดียว
                    'validate_after' => $now->copy()->startOfDay()
                        ->addDays(PartnerRewardSettings::int('validation_days') + 1)
                        ->setTimezone(config('app.timezone')),
                ]);

                $budget->increment('spent_satang', $amount);
                $budget->increment('granted_count');

                return [$event, null];
            });
        } catch (UniqueConstraintViolationException) {
            // อีกคำขอได้ key นี้ไปก่อน (ส่งซ้ำ) — ไม่ใช่ข้อผิดพลาด
            return [null, self::NOTE_REPEAT];
        }
    }

    /**
     * คนเดิม (เครื่องหรือบัญชี) ทริปเดิม ได้ค่าคลิกไปแล้วใน 24 ชม. ไม่ว่าผ่านพาร์ทเนอร์คนไหน
     * หรือเครื่องนี้ได้ค่าคลิกให้พาร์ทเนอร์คนนี้ไปแล้ววันนี้
     */
    private function repeatClick(Partner $partner, array $attrs, Carbon $now): bool
    {
        $since = $now->copy()->subDay()->setTimezone(config('app.timezone'));
        $visitor = $attrs['visitor_hash'] ?? null;
        $userId = $attrs['user_id'] ?? null;
        $tripId = $attrs['trip_id'] ?? null;

        $base = fn () => PartnerRewardEvent::where('kind', PartnerRewardEvent::KIND_CLICK)
            ->where('status', '!=', PartnerRewardEvent::STATUS_REJECTED);

        if ($tripId && ($visitor || $userId)) {
            $sameTrip = $base()->where('trip_id', $tripId)
                ->where('created_at', '>=', $since)
                ->where(function ($q) use ($visitor, $userId) {
                    if ($visitor) {
                        $q->orWhere('visitor_hash', $visitor);
                    }
                    if ($userId) {
                        $q->orWhere('user_id', $userId);
                    }
                })
                ->exists();
            if ($sameTrip) {
                return true;
            }
        }

        if ($visitor) {
            return $base()->where('partner_id', $partner->id)
                ->where('visitor_hash', $visitor)
                ->whereDate('day', $now->toDateString())
                ->exists();
        }

        return false;
    }

    private function lockBudget(string $period): PartnerRewardBudget
    {
        PartnerRewardBudget::createOrFirst(['period' => $period]);

        return PartnerRewardBudget::where('period', $period)->lockForUpdate()->firstOrFail();
    }

    // ── หัวใจ / เริ่มจอง (ปิดเป็นค่าตั้งต้น) ───────────────────────

    /** ลูกค้าที่มาจากลิงก์พาร์ทเนอร์ (ภายในช่วง attribution) กดหัวใจทริป */
    public function favoriteAdded(User $user, int $tripId): void
    {
        if (! PartnerRewardSettings::kindEnabled(PartnerRewardEvent::KIND_FAVORITE)) {
            return;
        }

        $attribution = $this->attributionFor($user);
        if (! $attribution) {
            return;
        }

        $this->safely(fn () => $this->grant(
            PartnerRewardEvent::KIND_FAVORITE,
            $attribution->partner,
            'favorite:'.$user->id.':'.$tripId,
            [
                'trip_id' => $tripId,
                'user_id' => $user->id,
                'partner_link_id' => $attribution->partner_link_id,
            ],
        ));
    }

    /** ใบจองใหม่ที่ผูกพาร์ทเนอร์แล้ว — ค่า "เริ่มจอง" หนึ่งครั้งต่อลูกค้าต่อทริป */
    public function bookingStarted(Booking $booking): void
    {
        if (! $booking->partner_id || ! PartnerRewardSettings::kindEnabled(PartnerRewardEvent::KIND_BOOKING_START)) {
            return;
        }

        $partner = $booking->partner ?? Partner::find($booking->partner_id);
        if (! $partner || $partner->user_id === $booking->user_id) {
            return;
        }

        $booking->loadMissing('schedule:id,trip_id');
        $tripId = $booking->schedule?->trip_id;

        $this->safely(fn () => $this->grant(
            PartnerRewardEvent::KIND_BOOKING_START,
            $partner,
            'booking_start:'.$booking->user_id.':'.($tripId ?? 'b'.$booking->id),
            [
                'trip_id' => $tripId,
                'booking_id' => $booking->id,
                'user_id' => $booking->user_id,
                'partner_link_id' => $booking->partner_link_id,
            ],
        ));
    }

    // ── attribution ของบัญชี ──────────────────────────────────────

    /** คลิกล่าสุดของบัญชีที่ยังอยู่ในช่วง attribution และพาร์ทเนอร์ยังรับงานอยู่ */
    public function attributionFor(User $user): ?PartnerAttribution
    {
        $attribution = PartnerAttribution::with('partner')->where('user_id', $user->id)->first();

        if (! $attribution || ! $attribution->partner?->isActive() || $attribution->partner->user_id === $user->id) {
            return null;
        }

        $days = max(1, PartnerRewardSettings::int('attribution_days'));
        if ($attribution->clicked_at->lt(now()->subDays($days))) {
            return null;
        }

        return $attribution;
    }

    public function rememberAttribution(User $user, Partner $partner, ?int $linkId): void
    {
        if ($partner->user_id === $user->id) {
            return;
        }

        PartnerAttribution::updateOrCreate(
            ['user_id' => $user->id],
            ['partner_id' => $partner->id, 'partner_link_id' => $linkId, 'clicked_at' => now()],
        );
    }

    // ── ตรวจสอบครบกำหนด → ยอดรอโอน ─────────────────────────────

    /**
     * รายการที่ครบช่วงตรวจสอบ: ตรวจซ้ำอีกรอบ (หัวใจยังอยู่ไหม ใบจองยังไม่ตายไหม)
     * ผ่าน → รวมเป็นแถวเดียวต่อพาร์ทเนอร์/ประเภท/วัน ใน partner_commissions (approved)
     *
     * @return array{approved: int, rejected: int, rows: int}
     */
    public function validateDue(?Carbon $now = null): array
    {
        $now ??= now();
        $result = ['approved' => 0, 'rejected' => 0, 'rows' => 0];

        $groups = PartnerRewardEvent::where('status', PartnerRewardEvent::STATUS_PENDING)
            ->whereNull('partner_commission_id')
            ->where('validate_after', '<=', $now)
            ->select('partner_id', 'kind', 'day')
            ->distinct()
            ->get();

        foreach ($groups as $group) {
            DB::transaction(function () use ($group, &$result) {
                $events = PartnerRewardEvent::where('partner_id', $group->partner_id)
                    ->where('kind', $group->kind)
                    ->whereDate('day', $group->day->toDateString())
                    ->where('status', PartnerRewardEvent::STATUS_PENDING)
                    ->whereNull('partner_commission_id')
                    ->lockForUpdate()
                    ->get();

                $passed = collect();
                foreach ($events as $event) {
                    $problem = $this->stillValidProblem($event);
                    if ($problem) {
                        $this->rejectQuietly($event, $problem, null);
                        $result['rejected']++;
                    } else {
                        $passed->push($event);
                    }
                }

                if ($passed->isEmpty()) {
                    return;
                }

                $total = (int) $passed->sum('amount_satang');
                $commission = PartnerCommission::create([
                    'partner_id' => $group->partner_id,
                    'booking_id' => null,
                    'booking_ref' => self::refFor($group->kind, $group->day),
                    'trip_title' => self::labelFor($group->kind),
                    'departure_date' => $group->day->toDateString(),
                    'type' => $group->kind,
                    'status' => PartnerCommission::STATUS_APPROVED,
                    'seats' => $passed->count(),
                    'base_amount' => 0,
                    'rate_type' => PartnerCommission::RATE_FIXED,
                    // อัตราเฉลี่ยต่อรายการ (แต่ละรายการแช่อัตราของตัวเองไว้แล้ว)
                    'rate' => round($total / 100 / $passed->count(), 2),
                    'amount' => round($total / 100, 2),
                    'approved_at' => now(),
                ]);

                PartnerRewardEvent::whereIn('id', $passed->pluck('id'))->update([
                    'status' => PartnerRewardEvent::STATUS_APPROVED,
                    'partner_commission_id' => $commission->id,
                    'decided_at' => now(),
                ]);

                $result['approved'] += $passed->count();
                $result['rows']++;
            });
        }

        return $result;
    }

    private function stillValidProblem(PartnerRewardEvent $event): ?string
    {
        if ($event->kind === PartnerRewardEvent::KIND_FAVORITE) {
            $kept = $event->user_id && $event->trip_id
                && WishlistItem::where('user_id', $event->user_id)->where('trip_id', $event->trip_id)->exists();

            return $kept ? null : 'ลูกค้าเอาทริปออกจากรายการโปรดก่อนครบช่วงตรวจสอบ';
        }

        if ($event->kind === PartnerRewardEvent::KIND_BOOKING_START) {
            $booking = $event->booking_id ? Booking::find($event->booking_id) : null;
            if (! $booking) {
                return 'ใบจองถูกลบ';
            }
            // ยกเลิกทั้งที่ยังไม่จ่ายสักบาท = กดจองเล่น ไม่นับ
            if (in_array($booking->status, PartnerService::ENDED_STATUSES, true) && (float) $booking->paid_amount <= 0) {
                return 'ใบจองถูกยกเลิกโดยยังไม่ชำระเงิน';
            }
        }

        return null;
    }

    // ── ทีมงานตัดสิน ───────────────────────────────────────────────

    /** ปล่อยรายการที่พักไว้ (ความเสี่ยงสูง) กลับเข้าคิวตรวจสอบปกติ */
    public function clear(PartnerRewardEvent $event, User $admin): PartnerRewardEvent
    {
        if ($event->status !== PartnerRewardEvent::STATUS_HELD) {
            throw new \Exception('ปล่อยได้เฉพาะรายการที่พักไว้ตรวจ');
        }

        $event->update(['status' => PartnerRewardEvent::STATUS_PENDING, 'decided_at' => now(), 'decided_by_id' => $admin->id]);
        $this->syncClickQuality($event, PartnerLinkEvent::QUALITY_REWARDED);
        PartnerAuditLog::record('reward_cleared', $admin->id, $event->partner_id, $event, ['risk_score' => $event->risk_score]);

        return $event;
    }

    public function reject(PartnerRewardEvent $event, User $admin, string $reason): PartnerRewardEvent
    {
        if (! in_array($event->status, [PartnerRewardEvent::STATUS_PENDING, PartnerRewardEvent::STATUS_HELD], true)) {
            throw new \Exception('ปฏิเสธได้เฉพาะรายการที่ยังไม่เข้ายอดรอโอน');
        }

        DB::transaction(fn () => $this->rejectQuietly($event, $reason, $admin->id));
        PartnerAuditLog::record('reward_rejected', $admin->id, $event->partner_id, $event, ['reason' => $reason]);

        return $event->refresh();
    }

    private function rejectQuietly(PartnerRewardEvent $event, string $reason, ?int $adminId): void
    {
        $event->update([
            'status' => PartnerRewardEvent::STATUS_REJECTED,
            'reject_reason' => $reason,
            'decided_at' => now(),
            'decided_by_id' => $adminId,
        ]);

        // คืนงบของเดือนที่ให้สิทธิ์
        $period = $event->created_at->copy()->setTimezone(self::TZ)->format('Y-m');
        $budget = PartnerRewardBudget::where('period', $period)->lockForUpdate()->first();
        if ($budget) {
            $budget->update([
                'spent_satang' => max(0, $budget->spent_satang - $event->amount_satang),
                'granted_count' => max(0, $budget->granted_count - 1),
            ]);
        }

        // ส่วนที่แคมเปญเพิ่มให้ — คืนงบแคมเปญด้วย
        $this->campaigns->refund($event->partner_campaign_id, (int) $event->campaign_extra_satang);

        $this->syncClickQuality($event, PartnerLinkEvent::QUALITY_REJECTED, 'review_rejected');
    }

    private function syncClickQuality(PartnerRewardEvent $event, string $quality, ?string $note = null): void
    {
        if ($event->kind === PartnerRewardEvent::KIND_CLICK && $event->partner_link_event_id) {
            PartnerLinkEvent::whereKey($event->partner_link_event_id)
                ->update(['quality' => $quality, 'quality_note' => $note]);
        }
    }

    // ── ตัวเลข ─────────────────────────────────────────────────────

    /**
     * ภาพรวมรายได้จากกิจกรรมของพาร์ทเนอร์ — วันนี้เหลือเพดานเท่าไร งบหมดหรือยัง
     *
     * @return array<string, mixed>
     */
    public function partnerSummary(Partner $partner): array
    {
        $now = Carbon::now(self::TZ);
        $today = $now->toDateString();

        $todayClicks = PartnerRewardEvent::where('partner_id', $partner->id)
            ->where('kind', PartnerRewardEvent::KIND_CLICK)
            ->whereDate('day', $today)
            ->whereIn('status', PartnerRewardEvent::LIVE_STATUSES)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(amount_satang - campaign_extra_satang), 0) as total')
            ->first();

        $waiting = PartnerRewardEvent::where('partner_id', $partner->id)
            ->whereIn('status', [PartnerRewardEvent::STATUS_PENDING, PartnerRewardEvent::STATUS_HELD])
            ->selectRaw('kind, COUNT(*) as n, COALESCE(SUM(amount_satang), 0) as total')
            ->groupBy('kind')
            ->get();

        $maxCount = PartnerRewardSettings::dailyMaxCountFor($partner);
        $maxAmount = PartnerRewardSettings::dailyMaxAmountSatangFor($partner);

        return [
            'click_enabled' => PartnerRewardSettings::kindEnabled(PartnerRewardEvent::KIND_CLICK) && $partner->click_rewards_enabled,
            'click_reward' => PartnerRewardSettings::rateSatangFor($partner, PartnerRewardEvent::KIND_CLICK) / 100,
            'min_seconds' => PartnerRewardSettings::int('click_min_seconds'),
            'validation_days' => PartnerRewardSettings::int('validation_days'),
            'favorite_reward' => PartnerRewardSettings::kindEnabled(PartnerRewardEvent::KIND_FAVORITE)
                ? PartnerRewardSettings::rateSatang(PartnerRewardEvent::KIND_FAVORITE) / 100 : null,
            'booking_start_reward' => PartnerRewardSettings::kindEnabled(PartnerRewardEvent::KIND_BOOKING_START)
                ? PartnerRewardSettings::rateSatang(PartnerRewardEvent::KIND_BOOKING_START) / 100 : null,
            'today' => [
                'clicks' => (int) $todayClicks->n,
                'amount' => round((int) $todayClicks->total / 100, 2),
                'remaining_clicks' => max(0, $maxCount - (int) $todayClicks->n),
                'remaining_amount' => round(max(0, $maxAmount - (int) $todayClicks->total) / 100, 2),
                'max_clicks' => $maxCount,
                'max_amount' => round($maxAmount / 100, 2),
            ],
            'budget_exhausted' => $this->budgetExhausted(),
            // รอครบช่วงตรวจสอบ (รวมที่ทีมงานกำลังดู) — ยังไม่อยู่ในยอดรอโอน
            'waiting' => [
                'amount' => round((int) $waiting->sum('total') / 100, 2),
                'count' => (int) $waiting->sum('n'),
                'by_kind' => $waiting->mapWithKeys(fn ($r) => [$r->kind => round((int) $r->total / 100, 2)])->all(),
            ],
        ];
    }

    public function budgetExhausted(): bool
    {
        $spent = (int) PartnerRewardBudget::where('period', Carbon::now(self::TZ)->format('Y-m'))->value('spent_satang');
        $rate = max(1, PartnerRewardSettings::rateSatang(PartnerRewardEvent::KIND_CLICK));

        return $spent + $rate > PartnerRewardSettings::satang('monthly_budget');
    }

    /** @return array<string, mixed> */
    public function budgetStatus(): array
    {
        $now = Carbon::now(self::TZ);
        $row = PartnerRewardBudget::where('period', $now->format('Y-m'))->first();
        $budget = PartnerRewardSettings::satang('monthly_budget');
        $spent = (int) ($row?->spent_satang ?? 0);

        return [
            'period' => $now->format('Y-m'),
            'budget' => round($budget / 100, 2),
            'spent' => round($spent / 100, 2),
            'remaining' => round(max(0, $budget - $spent) / 100, 2),
            'granted' => (int) ($row?->granted_count ?? 0),
            'percent' => $budget > 0 ? round(min(100, $spent / $budget * 100), 1) : 100.0,
            'exhausted' => $this->budgetExhausted(),
        ];
    }

    public static function refFor(string $kind, Carbon $day): string
    {
        $prefix = match ($kind) {
            PartnerRewardEvent::KIND_FAVORITE => 'FAV',
            PartnerRewardEvent::KIND_BOOKING_START => 'BST',
            default => 'CLK',
        };

        return $prefix.'-'.$day->format('Ymd');
    }

    public static function labelFor(string $kind): string
    {
        return match ($kind) {
            PartnerRewardEvent::KIND_FAVORITE => 'รายได้จากการกดถูกใจทริป',
            PartnerRewardEvent::KIND_BOOKING_START => 'รายได้จากการเริ่มจอง',
            default => 'รายได้จากคลิกคุณภาพ',
        };
    }

    private function safely(\Closure $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            // รางวัลพลาดต้องไม่ทำให้กดหัวใจ/จองล้ม
            Log::warning('Partner activity reward failed', ['message' => $e->getMessage()]);
        }
    }
}
