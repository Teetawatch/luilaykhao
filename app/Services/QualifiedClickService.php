<?php

namespace App\Services;

use App\Models\PartnerLinkEvent;
use App\Models\PartnerRewardEvent;
use App\Models\Trip;
use App\Models\User;
use App\Support\PartnerRewardSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * คลิกคุณภาพ — ขั้นของคลิกหนึ่งครั้ง:
 *
 *   Raw (hits ทุกการเปิด) → Unique (หนึ่งแถวต่อคนต่อวันต่อลิงก์ — PartnerLinkTracker)
 *   → Pending (รอสัญญาณจากหน้าทริป) → Qualified / Rejected → Rewarded (หรือ Review = รายได้พักไว้)
 *
 * เปิดลิงก์ = ได้ click_id (สุ่ม อยู่ในแคช 2 ชม.) · หน้าทริปของเว็บ/แอปนับเวลาที่หน้าเปิดอยู่จริง
 * + การเลื่อน/แตะ ครบแล้วส่ง engage() มา · เซิร์ฟเวอร์ตรวจเวลาเองจากเวลาที่ออก click_id
 * (ตัวเลขจากเครื่องเป็นแค่เงื่อนไขขั้นต่ำ ไม่ใช่หลักฐาน) แล้วตัดสินทั้งหมดที่นี่
 *
 * ไม่ได้: พาร์ทเนอร์กดเอง, บอท/พรีวิว, เบราว์เซอร์อัตโนมัติ · refresh = แถวเดิม ผลเดิม
 */
class QualifiedClickService
{
    public const TOKEN_TTL_MINUTES = 120;

    public function __construct(
        private PartnerRewardService $rewards,
        private PartnerFraudScorer $scorer,
    ) {}

    /** ออก click_id ให้การเปิดลิงก์ครั้งนี้ */
    public function issue(PartnerLinkEvent $event, bool $hasVisitorId): string
    {
        $token = Str::random(40);

        Cache::put(self::key($token), [
            'event_id' => $event->id,
            'issued_at' => now()->getTimestamp(),
            'has_visitor_id' => $hasVisitorId,
        ], now()->addMinutes(self::TOKEN_TTL_MINUTES));

        return $token;
    }

    /**
     * หน้าทริปส่งสัญญาณว่าคนดูจริง
     *
     * @param  array{trip: string, active_seconds: int, interactions: int, webdriver?: bool}  $data
     * @param  array{user?: ?User, user_agent?: ?string}  $context
     * @return array{status: string, note: ?string}
     */
    public function engage(string $token, array $data, array $context): array
    {
        $session = Cache::get(self::key($token));
        $event = is_array($session) ? PartnerLinkEvent::with('partner')->find($session['event_id'] ?? 0) : null;

        if (! $event || $event->kind !== PartnerLinkEvent::KIND_CLICK || ! $event->partner) {
            return ['status' => 'expired', 'note' => null];
        }

        $lock = Cache::lock('partner-engage:'.$event->id, 10);
        if (! $lock->get()) {
            return ['status' => 'pending', 'note' => 'busy'];
        }

        try {
            $event->refresh();
            if ($event->quality !== null) {
                Cache::forget(self::key($token));

                return ['status' => $event->quality, 'note' => $event->quality_note];
            }

            $trip = Trip::where('slug', (string) ($data['trip'] ?? ''))->first(['id', 'slug']);
            if (! $trip) {
                return ['status' => 'pending', 'note' => 'not_trip'];
            }

            $min = max(1, PartnerRewardSettings::int('click_min_seconds'));
            $elapsed = now()->getTimestamp() - (int) ($session['issued_at'] ?? 0);
            $active = (int) ($data['active_seconds'] ?? 0);
            $interactions = (int) ($data['interactions'] ?? 0);

            // ยังไม่ถึงเกณฑ์ — ไม่ตัดสิน รอสัญญาณครั้งถัดไป
            if ($elapsed < $min || $active < $min) {
                return ['status' => 'pending', 'note' => 'too_soon'];
            }
            if ($interactions < 1) {
                return ['status' => 'pending', 'note' => 'no_interaction'];
            }

            $partner = $event->partner;
            $user = $context['user'] ?? null;

            $rejectReason = match (true) {
                $event->flag === PartnerLinkEvent::FLAG_SELF, $user && $user->id === $partner->user_id => 'self',
                PartnerLinkTracker::isBot($context['user_agent'] ?? null) => 'bot',
                (bool) ($data['webdriver'] ?? false) => 'automation',
                default => null,
            };

            if ($rejectReason) {
                $this->finish($event, $trip, PartnerLinkEvent::QUALITY_REJECTED, $rejectReason, null);
                Cache::forget(self::key($token));

                return ['status' => PartnerLinkEvent::QUALITY_REJECTED, 'note' => $rejectReason];
            }

            [$score, $reasons] = $this->scorer->score($event, [
                'has_visitor_id' => (bool) ($session['has_visitor_id'] ?? true),
                'active_seconds' => $active,
                'interactions' => $interactions,
                'min_seconds' => $min,
            ]);

            [$reward, $note] = $this->rewards->grant(
                PartnerRewardEvent::KIND_CLICK,
                $partner,
                'click:'.($event->visitor_hash ?? 'e'.$event->id).':'.$trip->id.':'.$event->day->toDateString(),
                [
                    'trip_id' => $trip->id,
                    'partner_link_id' => $event->partner_link_id,
                    'partner_link_event_id' => $event->id,
                    'user_id' => $user?->id,
                    'visitor_hash' => $event->visitor_hash,
                    'risk_score' => $score,
                    'risk_reasons' => $reasons,
                ],
            );

            $quality = match (true) {
                $reward && $reward->status === PartnerRewardEvent::STATUS_HELD => PartnerLinkEvent::QUALITY_REVIEW,
                (bool) $reward => PartnerLinkEvent::QUALITY_REWARDED,
                default => PartnerLinkEvent::QUALITY_QUALIFIED,
            };

            $this->finish($event, $trip, $quality, $note, $score);
            Cache::forget(self::key($token));

            return ['status' => $quality, 'note' => $note];
        } finally {
            $lock->release();
        }
    }

    private function finish(PartnerLinkEvent $event, Trip $trip, string $quality, ?string $note, ?int $score): void
    {
        $event->update([
            'trip_id' => $event->trip_id ?? $trip->id,
            'quality' => $quality,
            'quality_note' => $note,
            'risk_score' => $score,
            'engaged_at' => now(),
        ]);
    }

    private static function key(string $token): string
    {
        return 'partner-click:'.hash('sha256', $token);
    }
}
