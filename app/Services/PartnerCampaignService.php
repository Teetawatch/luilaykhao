<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PartnerAuditLog;
use App\Models\PartnerCampaign;
use App\Models\PartnerCommission;
use App\Models\PartnerRewardEvent;
use App\Models\Trip;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * แคมเปญของพาร์ทเนอร์ (Creator Partner เฟส 3) — ช่วงเวลาที่ทีมงานอยากดันยอดบางทริป/บางคน
 *
 * - คูณค่าคลิก: ตอนให้ค่าคลิก (PartnerRewardService::grant) เลือกแคมเปญที่คูณมากที่สุดซึ่งยังมีงบ
 *   ส่วนที่เพิ่มจากปกติเก็บไว้ใน campaign_extra_satang — ถูกปฏิเสธทีหลังคืนงบแคมเปญ
 *   เพดานรายวันของค่าคลิกนับเฉพาะส่วนปกติ (แคมเปญไม่ถูกเพดานตัด) แต่งบรายเดือนนับเต็ม
 * - โบนัสต่อการจอง: ใบจองที่ยืนยันระหว่างแคมเปญจำแคมเปญไว้ (partner_commissions.partner_campaign_id)
 *   พอคอมอนุมัติ (เดินทางจริง + จ่ายครบ) ได้แถว campaign_bonus อีกแถว ถ้างบแคมเปญยังพอ
 * - งบแคมเปญนับเฉพาะเงินที่เพิ่มจากปกติ · ล็อกแถวแคมเปญทุกครั้งที่ตัดงบ
 * - แคมเปญที่ใช้เงินไปแล้วลบไม่ได้ (หยุดได้) — รายงานยังต้องอ้างถึง
 */
class PartnerCampaignService
{
    private const TZ = 'Asia/Bangkok';

    /**
     * แคมเปญคูณค่าคลิกที่ดีที่สุดสำหรับคลิกนี้ (ยังไม่ล็อก ยังไม่ตัดงบ)
     */
    public function clickCampaignFor(Partner $partner, ?int $tripId, ?Carbon $now = null): ?PartnerCampaign
    {
        return PartnerCampaign::liveOn($now ?? Carbon::now(self::TZ))
            ->where('click_multiplier', '>', 1)
            ->orderByDesc('click_multiplier')
            ->get()
            ->first(fn (PartnerCampaign $c) => $c->appliesTo($partner, $tripId) && $c->hasRoomFor(1));
    }

    /** แคมเปญโบนัสการจองที่ใบนี้เข้าเงื่อนไข ณ ตอนยืนยัน */
    public function bookingCampaignFor(Partner $partner, ?int $tripId, ?Carbon $now = null): ?PartnerCampaign
    {
        return PartnerCampaign::liveOn($now ?? Carbon::now(self::TZ))
            ->where('booking_bonus', '>', 0)
            ->orderByDesc('booking_bonus')
            ->get()
            ->first(fn (PartnerCampaign $c) => $c->appliesTo($partner, $tripId) && $c->hasRoomFor(1));
    }

    /**
     * ตัดงบแคมเปญ (เรียกในทรานแซกชัน) — คืนจำนวนที่ได้จริง: เต็มจำนวน หรือ 0 ถ้างบไม่พอ
     */
    public function claim(int $campaignId, int $satang): int
    {
        if ($satang <= 0) {
            return 0;
        }

        $campaign = PartnerCampaign::lockForUpdate()->find($campaignId);
        if (! $campaign || ! $campaign->hasRoomFor($satang)) {
            return 0;
        }

        $campaign->increment('spent_satang', $satang);

        return $satang;
    }

    /** คืนงบแคมเปญ (คลิกถูกปฏิเสธ / โบนัสถูกตัดก่อนจ่าย) */
    public function refund(?int $campaignId, int $satang): void
    {
        if (! $campaignId || $satang <= 0) {
            return;
        }

        $campaign = PartnerCampaign::lockForUpdate()->find($campaignId);
        $campaign?->update(['spent_satang' => max(0, $campaign->spent_satang - $satang)]);
    }

    /**
     * คอมของใบจองอนุมัติแล้ว → โบนัสแคมเปญ (ครั้งเดียวต่อใบ) — null ถ้าไม่มีแคมเปญหรืองบหมด
     */
    public function grantBookingBonus(PartnerCommission $commission): ?PartnerCommission
    {
        if (! $commission->partner_campaign_id || ! $commission->booking_id
            || $commission->type !== PartnerCommission::TYPE_COMMISSION
            || $commission->status !== PartnerCommission::STATUS_APPROVED) {
            return null;
        }

        return DB::transaction(function () use ($commission) {
            $exists = PartnerCommission::where('booking_id', $commission->booking_id)
                ->where('type', PartnerCommission::TYPE_CAMPAIGN_BONUS)
                ->lockForUpdate()
                ->first();
            if ($exists) {
                return $exists->status === PartnerCommission::STATUS_VOID ? null : $exists;
            }

            $campaign = PartnerCampaign::find($commission->partner_campaign_id);
            $bonus = $campaign ? (int) round((float) $campaign->booking_bonus * 100) : 0;
            if ($bonus <= 0 || $this->claim($campaign->id, $bonus) === 0) {
                return null;
            }

            return PartnerCommission::create([
                'partner_id' => $commission->partner_id,
                'booking_id' => $commission->booking_id,
                'booking_ref' => $commission->booking_ref,
                'trip_title' => $commission->trip_title,
                'departure_date' => $commission->departure_date,
                'type' => PartnerCommission::TYPE_CAMPAIGN_BONUS,
                'status' => PartnerCommission::STATUS_APPROVED,
                'seats' => $commission->seats,
                'base_amount' => 0,
                'rate_type' => PartnerCommission::RATE_FIXED,
                'rate' => round($bonus / 100, 2),
                'amount' => round($bonus / 100, 2),
                'approved_at' => now(),
                'void_reason' => null,
                'partner_campaign_id' => $campaign->id,
            ]);
        });
    }

    // ── หลังบ้าน ────────────────────────────────────────────────

    public function save(array $data, User $admin, ?PartnerCampaign $campaign = null): PartnerCampaign
    {
        $fields = [
            'name' => trim($data['name']),
            'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
            'partner_kind' => $data['partner_kind'] ?? null,
            'partner_ids' => $this->ids($data['partner_ids'] ?? null),
            'trip_ids' => $this->ids($data['trip_ids'] ?? null),
            'click_multiplier' => $data['click_multiplier'] ?? 1,
            'booking_bonus' => $data['booking_bonus'] ?? 0,
            'budget' => $data['budget'] ?? null,
        ];

        if ((float) $fields['click_multiplier'] <= 1 && (float) $fields['booking_bonus'] <= 0) {
            throw new \Exception('แคมเปญต้องคูณค่าคลิกมากกว่า 1 เท่า หรือมีโบนัสต่อการจอง อย่างน้อยหนึ่งอย่าง');
        }

        if ($campaign && $fields['budget'] !== null && (int) round((float) $fields['budget'] * 100) < $campaign->spent_satang) {
            throw new \Exception('งบต้องไม่น้อยกว่าที่ใช้ไปแล้ว ฿'.number_format($campaign->spent_satang / 100, 2));
        }

        if ($campaign) {
            $campaign->update($fields);
            PartnerAuditLog::record('campaign_updated', $admin->id, null, $campaign, $fields);

            return $campaign;
        }

        $campaign = PartnerCampaign::create($fields + [
            'status' => PartnerCampaign::STATUS_ACTIVE,
            'created_by_id' => $admin->id,
        ]);
        PartnerAuditLog::record('campaign_created', $admin->id, null, $campaign, $fields);

        return $campaign;
    }

    public function setStatus(PartnerCampaign $campaign, string $status, User $admin): PartnerCampaign
    {
        $campaign->update(['status' => $status]);
        PartnerAuditLog::record('campaign_'.$status, $admin->id, null, $campaign);

        return $campaign;
    }

    public function delete(PartnerCampaign $campaign, User $admin): void
    {
        $used = $campaign->spent_satang > 0
            || PartnerCommission::where('partner_campaign_id', $campaign->id)->exists()
            || PartnerRewardEvent::where('partner_campaign_id', $campaign->id)->exists();

        if ($used) {
            throw new \Exception('แคมเปญนี้มีการจ่ายเงินหรือมีใบจองผูกอยู่แล้ว ลบไม่ได้ — กดหยุดแทน');
        }

        PartnerAuditLog::record('campaign_deleted', $admin->id, null, null, ['id' => $campaign->id, 'name' => $campaign->name]);
        $campaign->delete();
    }

    /** @return array<string, mixed> */
    public function adminRow(PartnerCampaign $campaign, ?Carbon $now = null): array
    {
        $now ??= Carbon::now(self::TZ);
        $clicks = PartnerRewardEvent::where('partner_campaign_id', $campaign->id)
            ->whereIn('status', PartnerRewardEvent::LIVE_STATUSES)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(campaign_extra_satang), 0) as extra')
            ->first();
        $bookings = PartnerCommission::where('partner_campaign_id', $campaign->id)
            ->where('type', PartnerCommission::TYPE_COMMISSION)
            ->where('status', '!=', PartnerCommission::STATUS_VOID)
            ->count();
        $bonuses = PartnerCommission::where('partner_campaign_id', $campaign->id)
            ->where('type', PartnerCommission::TYPE_CAMPAIGN_BONUS)
            ->where('status', '!=', PartnerCommission::STATUS_VOID)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as total')
            ->first();

        $day = $now->copy()->setTimezone(self::TZ)->toDateString();

        return $this->publicRow($campaign) + [
            'status' => $campaign->status,
            'state' => match (true) {
                $campaign->status === PartnerCampaign::STATUS_PAUSED => 'paused',
                $day < $campaign->starts_on->toDateString() => 'upcoming',
                $day > $campaign->ends_on->toDateString() => 'ended',
                ! $campaign->hasRoomFor(1) => 'budget_out',
                default => 'live',
            },
            'partner_kind' => $campaign->partner_kind,
            'partner_ids' => $campaign->partner_ids ?? [],
            'partners' => $campaign->partner_ids
                ? Partner::whereIn('id', $campaign->partner_ids)->get(['id', 'code', 'display_name'])
                    ->map(fn (Partner $p) => ['id' => $p->id, 'code' => $p->code, 'display_name' => $p->display_name])->values()
                : [],
            'trip_ids' => $campaign->trip_ids ?? [],
            'budget' => $campaign->budget !== null ? (float) $campaign->budget : null,
            'spent' => round($campaign->spent_satang / 100, 2),
            'stats' => [
                'boosted_clicks' => (int) $clicks->n,
                'click_extra' => round((int) $clicks->extra / 100, 2),
                'bookings' => $bookings,
                'bonuses' => (int) $bonuses->n,
                'bonus_total' => round((float) $bonuses->total, 2),
            ],
            'created_at' => $campaign->created_at?->toISOString(),
        ];
    }

    /**
     * แคมเปญที่พาร์ทเนอร์คนนี้เห็นบนแดชบอร์ด — เปิดอยู่ ใช้กับเขา และยังมีงบ
     *
     * @return list<array<string, mixed>>
     */
    public function forPartner(Partner $partner, ?Carbon $now = null): array
    {
        return PartnerCampaign::liveOn($now ?? Carbon::now(self::TZ))
            ->orderBy('ends_on')
            ->get()
            ->filter(fn (PartnerCampaign $c) => $c->hasRoomFor(1) && $this->appliesToPartnerAnyTrip($c, $partner))
            ->map(fn (PartnerCampaign $c) => $this->publicRow($c))
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function publicRow(PartnerCampaign $campaign): array
    {
        $trips = $campaign->trip_ids
            ? Trip::whereIn('id', $campaign->trip_ids)->get(['id', 'title', 'slug'])
                ->map(fn (Trip $t) => ['id' => $t->id, 'title' => $t->title, 'slug' => $t->slug])->values()->all()
            : null;

        return [
            'id' => $campaign->id,
            'name' => $campaign->name,
            'note' => $campaign->note,
            'starts_on' => $campaign->starts_on?->toDateString(),
            'ends_on' => $campaign->ends_on?->toDateString(),
            'click_multiplier' => (float) $campaign->click_multiplier,
            'booking_bonus' => (float) $campaign->booking_bonus,
            // null = ทุกทริป
            'trips' => $trips,
        ];
    }

    private function appliesToPartnerAnyTrip(PartnerCampaign $campaign, Partner $partner): bool
    {
        if ($campaign->partner_kind && $campaign->partner_kind !== $partner->kind) {
            return false;
        }

        return ! $campaign->partner_ids || in_array($partner->id, array_map('intval', $campaign->partner_ids), true);
    }

    /** @return list<int>|null */
    private function ids(mixed $ids): ?array
    {
        $list = collect(is_array($ids) ? $ids : [])->map(fn ($v) => (int) $v)->filter(fn ($v) => $v > 0)->unique()->values()->all();

        return $list ?: null;
    }
}
