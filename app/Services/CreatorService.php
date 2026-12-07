<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\SmartNotification;
use App\Models\TripPost;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ครีเอเตอร์ "เล่าทริป" — คนที่โพสต์ในฟีดได้เงินจริง เจ้าของเป็นคนโอนเอง
 *
 * ครีเอเตอร์คือพาร์ทเนอร์ชนิด creator (ดู PartnerService) ได้เงินสองทาง:
 * 1. โบนัสเมื่อทีมงานคัดเลือกโพสต์ — ยอดคงที่ตามชนิดโพสต์ อนุมัติทันที รอโอนรอบถัดไป
 *    ยกเลิกการคัดเลือก / โพสต์ถูกซ่อนหรือลบก่อนโอน = โบนัสถูกตัด (กลับมาก็ได้คืน)
 * 2. ค่าคอมเมื่อมีคนจองทริปจากโพสต์ — กติกาเดียวกับพาร์ทเนอร์ (เดินทางจริง จ่ายครบ
 *    ยกเลิกไม่ได้) แต่ % และเพดานต่อใบมาจาก SiteSettings
 *
 * สมัครได้เฉพาะคนที่เคยเดินทางกับเราจริง (กติกาเดียวกับสิทธิ์โพสต์)
 * โพสต์ที่ถูกคัดเลือกก่อนสมัคร ได้โบนัสย้อนหลังเมื่อสมัครภายใน BACKFILL_DAYS วัน
 */
class CreatorService
{
    public const BACKFILL_DAYS = 60;

    public function __construct(private PartnerService $partners) {}

    public function enabled(): bool
    {
        return SiteSettings::bool('creator_program_enabled');
    }

    /**
     * ตัวเลขของโครงการ ณ ตอนนี้ — หน้าสมัคร/แดชบอร์ดอ่านจากที่นี่ที่เดียว
     *
     * @return array{enabled: bool, bonus_moment: float, bonus_story: float, commission_percent: float, commission_cap: float, min_payout: float}
     */
    public function terms(): array
    {
        return [
            'enabled' => $this->enabled(),
            'bonus_moment' => (float) SiteSettings::get('creator_bonus_moment'),
            'bonus_story' => (float) SiteSettings::get('creator_bonus_story'),
            'commission_percent' => (float) SiteSettings::get('creator_commission_percent'),
            'commission_cap' => (float) SiteSettings::get('creator_commission_cap'),
            'min_payout' => (float) SiteSettings::get('creator_min_payout'),
        ];
    }

    public function bonusFor(TripPost $post): float
    {
        $terms = $this->terms();

        return $post->isStory() ? $terms['bonus_story'] : $terms['bonus_moment'];
    }

    /**
     * สถิติรายโพสต์ของครีเอเตอร์ — เปิดอ่าน / กด "ดูทริปนี้" / จอง / รายได้
     * (รวมโพสต์ที่ถูกซ่อน ให้ผู้เขียนเห็นว่าทำไมโบนัสหาย) ใหม่สุดก่อน
     *
     * @return array{totals: array<string, int|float>, posts: list<array<string, mixed>>}
     */
    public function postStats(User $user, int $limit = 100): array
    {
        $posts = TripPost::where('user_id', $user->id)
            ->with('trip:id,slug,title')
            ->latest('id')
            ->limit($limit)
            ->get();
        $ids = $posts->pluck('id');

        // นับเฉพาะใบจองที่ยังไม่ถูกยกเลิก/คืนเงิน
        $bookings = Booking::whereIn('partner_post_id', $ids)
            ->whereNotIn('status', PartnerService::ENDED_STATUSES)
            ->selectRaw('partner_post_id, COUNT(*) as n')
            ->groupBy('partner_post_id')
            ->pluck('n', 'partner_post_id');

        $earned = PartnerCommission::whereIn('trip_post_id', $ids)
            ->where('status', '!=', PartnerCommission::STATUS_VOID)
            ->selectRaw('trip_post_id, SUM(amount) as total')
            ->groupBy('trip_post_id')
            ->pluck('total', 'trip_post_id');

        $rows = $posts->map(function (TripPost $post) use ($bookings, $earned) {
            $photos = collect($post->photos ?? [])->values();
            $cover = $photos->get($post->cover_index) ?? $photos->first();

            return [
                'id' => $post->id,
                'kind' => $post->kind ?: TripPost::KIND_MOMENT,
                'title' => $post->title,
                'excerpt' => $post->excerpt(80),
                'cover_url' => $cover['url'] ?? null,
                'status' => $post->status,
                'featured' => $post->featured_at !== null,
                'trip_title' => $post->trip?->tr('title'),
                'created_at' => $post->created_at?->toISOString(),
                'views' => (int) $post->views_count,
                'trip_clicks' => (int) $post->trip_clicks_count,
                'likes' => (int) $post->likes_count,
                'bookings' => (int) ($bookings[$post->id] ?? 0),
                'earned' => round((float) ($earned[$post->id] ?? 0), 2),
            ];
        })->values();

        return [
            'totals' => [
                'posts' => $rows->count(),
                'views' => (int) $rows->sum('views'),
                'trip_clicks' => (int) $rows->sum('trip_clicks'),
                'bookings' => (int) $rows->sum('bookings'),
                'earned' => round((float) $rows->sum('earned'), 2),
            ],
            'posts' => $rows->all(),
        ];
    }

    /** เคยเดินทางกับเราจริง (เจ้าของใบจอง หรือสมาชิกในใบจอง) บนรอบที่ออกไปแล้ว */
    public function hasTravelled(User $user): bool
    {
        return Booking::whereIn('status', PartnerService::EARNING_STATUSES)
            ->whereHas('schedule', fn ($q) => $q
                ->where('status', '!=', 'cancelled')
                ->whereDate('departure_date', '<=', now('Asia/Bangkok')->toDateString()))
            ->where(fn ($q) => $q
                ->where('user_id', $user->id)
                ->orWhereHas('members', fn ($m) => $m
                    ->where('user_id', $user->id)
                    ->where('status', 'active')))
            ->exists();
    }

    /**
     * สถานะครีเอเตอร์ของผู้ใช้ — สำหรับหน้าสมัคร/แดชบอร์ด
     */
    public function status(User $user): array
    {
        $partner = $user->partner;

        return [
            'terms' => $this->terms(),
            'eligible' => $partner !== null || $this->hasTravelled($user),
            'joined' => $partner !== null,
            'kind' => $partner?->kind,
            'code' => $partner?->code,
            'partner_status' => $partner?->status,
            'summary' => $partner ? $this->partners->summary($partner) : null,
            'has_payout_account' => $partner?->payoutAccountSummary() !== null,
            // โพสต์ที่ถูกคัดเลือกแล้วแต่ยังไม่ได้โบนัสเพราะยังไม่สมัคร
            'unclaimed_featured' => $partner ? 0 : $this->unclaimedFeatured($user)->count(),
            'featured_posts' => TripPost::where('user_id', $user->id)->whereNotNull('featured_at')->count(),
        ];
    }

    /**
     * สมัครเป็นครีเอเตอร์ — เปิดแถวพาร์ทเนอร์ชนิด creator ให้ทันที (ไม่ต้องรอทีมงาน)
     * บัญชีที่เป็นพาร์ทเนอร์อยู่แล้วใช้แถวเดิม (อัตราตามสัญญาพาร์ทเนอร์)
     */
    public function join(User $user, ?array $account = null): Partner
    {
        if ($existing = $user->partner) {
            return $existing;
        }

        if (! $this->enabled()) {
            throw new \Exception('ตอนนี้ยังไม่เปิดรับสมัครครีเอเตอร์');
        }

        if (! $this->hasTravelled($user)) {
            throw new \Exception('สมัครได้หลังเดินทางกับเราอย่างน้อย 1 ทริป');
        }

        $terms = $this->terms();

        $partner = Partner::create([
            'user_id' => $user->id,
            'kind' => Partner::KIND_CREATOR,
            'code' => $this->partners->generateCode(),
            'display_name' => $user->nickname ?: $user->name,
            'commission_type' => Partner::TYPE_PERCENT,
            'commission_rate' => $terms['commission_percent'],
            'status' => Partner::STATUS_ACTIVE,
            'terms_accepted_at' => now(),
        ]);

        if ($account) {
            $this->partners->updatePayoutAccount($partner, $account);
        }

        // โพสต์ที่ทีมงานคัดเลือกไว้ก่อนสมัคร — ได้โบนัสย้อนหลัง
        foreach ($this->unclaimedFeatured($user)->get() as $post) {
            $this->grantBonus($post, $partner, notify: false);
        }

        return $partner;
    }

    /**
     * ทีมงานคัดเลือกโพสต์ — ขึ้นป้าย "คัดเลือก" และให้โบนัสถ้าผู้เขียนเป็นครีเอเตอร์
     * ผู้เขียนที่ยังไม่สมัครได้รับแจ้งให้สมัคร แล้วได้โบนัสย้อนหลังตอนสมัคร
     */
    public function feature(TripPost $post, User $admin): ?PartnerCommission
    {
        if (! $post->isPublished()) {
            throw new \Exception('คัดเลือกได้เฉพาะโพสต์ที่แสดงอยู่');
        }

        $firstTime = $post->featured_at === null;
        if ($firstTime) {
            $post->update(['featured_at' => now(), 'featured_by' => $admin->id]);
        }

        $partner = Partner::where('user_id', $post->user_id)->first();
        $bonus = $partner ? $this->grantBonus($post, $partner, notify: false) : null;

        if ($firstTime) {
            $this->notifyFeatured($post, $bonus, $partner);
        }

        return $bonus;
    }

    /** ยกเลิกการคัดเลือก — โบนัสที่ยังไม่โอนถูกตัด */
    public function unfeature(TripPost $post): void
    {
        $post->update(['featured_at' => null, 'featured_by' => null]);
        $this->voidBonus($post, 'ยกเลิกการคัดเลือกโพสต์');
    }

    /** โพสต์ถูกซ่อน (แอดมิน/รายงานครบ) หรือถูกลบ — ตัดโบนัสที่ยังไม่โอน */
    public function postRemoved(TripPost $post, string $reason): void
    {
        $this->voidBonus($post, $reason);
    }

    /** โพสต์ที่เคยถูกซ่อนกลับมาแสดง — โบนัสของโพสต์ที่ยังคัดเลือกอยู่กลับมา */
    public function postRestored(TripPost $post): void
    {
        if ($post->featured_at === null || ! $post->isPublished()) {
            return;
        }

        $partner = Partner::where('user_id', $post->user_id)->first();
        if ($partner) {
            $this->grantBonus($post, $partner, notify: false);
        }
    }

    /**
     * ให้โบนัสโพสต์ (หนึ่งโพสต์ได้ครั้งเดียว — แถวที่ถูกตัดไปแล้วชุบกลับมาได้)
     */
    public function grantBonus(TripPost $post, Partner $partner, bool $notify = true): ?PartnerCommission
    {
        if (! $this->enabled() || ! $partner->isActive() || $partner->user_id !== $post->user_id) {
            return null;
        }

        $amount = $this->bonusFor($post);
        if ($amount <= 0) {
            return null;
        }

        $bonus = DB::transaction(function () use ($post, $partner, $amount) {
            $existing = PartnerCommission::where('trip_post_id', $post->id)
                ->where('type', PartnerCommission::TYPE_BONUS)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->status !== PartnerCommission::STATUS_VOID) {
                return null;
            }

            $post->loadMissing('trip:id,title', 'schedule:id,departure_date');
            $values = [
                'partner_id' => $partner->id,
                'trip_post_id' => $post->id,
                'type' => PartnerCommission::TYPE_BONUS,
                'status' => PartnerCommission::STATUS_APPROVED,
                'booking_ref' => null,
                'trip_title' => $post->trip?->title,
                'departure_date' => $post->schedule?->departure_date,
                'seats' => 0,
                'base_amount' => 0,
                'rate_type' => PartnerCommission::RATE_FIXED,
                'rate' => $amount,
                'rate_cap' => null,
                'amount' => $amount,
                'approved_at' => now(),
                'voided_at' => null,
                'void_reason' => null,
            ];

            if ($existing) {
                $existing->update($values);

                return $existing;
            }

            return PartnerCommission::create($values);
        });

        if ($bonus && $notify) {
            $this->notifyFeatured($post, $bonus, $partner);
        }

        return $bonus;
    }

    private function voidBonus(TripPost $post, string $reason): void
    {
        PartnerCommission::where('trip_post_id', $post->id)
            ->where('type', PartnerCommission::TYPE_BONUS)
            ->whereIn('status', [PartnerCommission::STATUS_PENDING, PartnerCommission::STATUS_APPROVED])
            ->whereNull('payout_id')
            ->update([
                'status' => PartnerCommission::STATUS_VOID,
                'voided_at' => now(),
                'void_reason' => $reason,
            ]);
    }

    private function unclaimedFeatured(User $user)
    {
        return TripPost::published()
            ->where('user_id', $user->id)
            ->where('featured_at', '>=', now()->subDays(self::BACKFILL_DAYS))
            ->whereDoesntHave('bonuses');
    }

    private function notifyFeatured(TripPost $post, ?PartnerCommission $bonus, ?Partner $partner): void
    {
        $what = $post->isStory() ? 'เรื่องเล่า' : 'โพสต์';
        $title = $what.'ของคุณถูกคัดเลือกโดยทีมงาน ⭐';

        if ($bonus) {
            $body = 'ได้โบนัส ฿'.number_format((float) $bonus->amount).' รอโอนเข้าบัญชีของคุณ ขอบคุณที่เล่าทริปให้คนอื่นได้อ่านครับ';
        } elseif ($partner === null && $this->enabled() && $this->bonusFor($post) > 0) {
            $body = 'สมัครเป็นครีเอเตอร์ภายใน '.self::BACKFILL_DAYS.' วัน รับโบนัส ฿'.number_format($this->bonusFor($post)).' จากโพสต์นี้ย้อนหลัง';
        } else {
            $body = 'ขอบคุณที่เล่าทริปให้คนอื่นได้อ่านครับ';
        }

        try {
            SmartNotification::send($post->user_id, 'trip_post_featured', $title, $body, [
                'post_id' => $post->id,
                'route' => 'creator',
            ]);
        } catch (\Throwable $e) {
            Log::warning('Creator featured notification failed: '.$e->getMessage());
        }
    }
}
