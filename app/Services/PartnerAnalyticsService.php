<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Partner;
use App\Models\PartnerCampaign;
use App\Models\PartnerCommission;
use App\Models\PartnerLinkEvent;
use App\Models\PartnerRewardEvent;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ภาพรวมโปรแกรมพาร์ทเนอร์สำหรับทีมงาน (Creator Partner เฟส 3) — อ่านอย่างเดียว
 *
 * ตอบคำถาม "จ่ายไปเท่าไร ได้ใบจองกี่ใบ ใครคุ้ม ทริปไหนขายผ่านพาร์ทเนอร์ดี คลิกมาจากไหน"
 * ต้นทุน = ค่าคลิก/หัวใจ/เริ่มจองที่ยังไม่ถูกปฏิเสธ + คอมการจอง + โบนัส (ไม่นับแถวที่ตัดทิ้ง)
 * ยอดขาย = ใบจองที่ผูกพาร์ทเนอร์และยืนยันแล้ว (ค่าทริปรวมส่วนที่จ่ายด้วยบัตรของขวัญ)
 */
class PartnerAnalyticsService
{
    private const TZ = 'Asia/Bangkok';

    public const PERIODS = [7, 30, 90];

    private const PAID_BOOKING_STATUSES = ['confirmed', 'completed'];

    /** @return array<string, mixed> */
    public function overview(int $days = 30, ?Carbon $now = null): array
    {
        $days = in_array($days, self::PERIODS, true) ? $days : 30;
        $now = ($now ?? Carbon::now(self::TZ))->copy()->setTimezone(self::TZ);
        $to = $now->copy()->startOfDay();
        $from = $to->copy()->subDays($days - 1);
        $fromDay = $from->toDateString();
        $toDay = $to->toDateString();
        $fromUtc = $from->copy()->utc();

        // ── คลิก (ไม่นับบอท/ตัวเอง — แถวเหล่านั้นไม่ถูกบันทึกหรือติดธง) ──
        $clicks = PartnerLinkEvent::where('kind', PartnerLinkEvent::KIND_CLICK)
            ->whereDate('day', '>=', $fromDay)->whereDate('day', '<=', $toDay)
            ->get(['partner_id', 'day', 'platform', 'flag', 'quality', 'hits']);

        // ── ค่ากิจกรรม (ค่าคลิก/หัวใจ/เริ่มจอง) ที่ยังไม่ถูกปฏิเสธ ──
        $rewards = PartnerRewardEvent::whereIn('status', PartnerRewardEvent::LIVE_STATUSES)
            ->whereDate('day', '>=', $fromDay)->whereDate('day', '<=', $toDay)
            ->get(['partner_id', 'kind', 'day', 'trip_id', 'amount_satang', 'campaign_extra_satang', 'partner_campaign_id']);

        // ── คอม/โบนัสของใบจอง (ตามวันที่เกิดแถว) ──
        $commissions = PartnerCommission::whereIn('type', [
            PartnerCommission::TYPE_COMMISSION, PartnerCommission::TYPE_BONUS,
            PartnerCommission::TYPE_CAMPAIGN_BONUS, PartnerCommission::TYPE_CLAWBACK,
        ])
            ->where('status', '!=', PartnerCommission::STATUS_VOID)
            ->where('created_at', '>=', $fromUtc)
            ->get(['partner_id', 'type', 'amount', 'seats', 'trip_title', 'booking_id', 'created_at']);

        // ── ใบจองที่ผูกพาร์ทเนอร์ ──
        $bookings = Booking::whereNotNull('partner_id')
            ->where('created_at', '>=', $fromUtc)
            ->with('schedule:id,trip_id', 'schedule.trip:id,title,slug')
            ->get(['id', 'partner_id', 'schedule_id', 'status', 'total_amount', 'voucher_amount', 'created_at']);
        $paidBookings = $bookings->whereIn('status', self::PAID_BOOKING_STATUSES);

        $activityCost = $rewards->sum('amount_satang') / 100;
        $commissionCost = (float) $commissions->sum('amount');
        $cost = $activityCost + $commissionCost;
        $qualified = $clicks->whereIn('quality', [
            PartnerLinkEvent::QUALITY_QUALIFIED, PartnerLinkEvent::QUALITY_REWARDED, PartnerLinkEvent::QUALITY_REVIEW,
        ])->count();

        return [
            'days' => $days,
            'from' => $fromDay,
            'to' => $toDay,
            'totals' => [
                'clicks_raw' => (int) $clicks->sum('hits'),
                'clicks_unique' => $clicks->count(),
                'clicks_flagged' => $clicks->whereNotNull('flag')->count(),
                'clicks_qualified' => $qualified,
                'clicks_rejected' => $clicks->where('quality', PartnerLinkEvent::QUALITY_REJECTED)->count(),
                'bookings' => $bookings->count(),
                'bookings_confirmed' => $paidBookings->count(),
                'sales' => round($this->salesOf($paidBookings), 2),
                'activity_cost' => round($activityCost, 2),
                'campaign_click_extra' => round($rewards->sum('campaign_extra_satang') / 100, 2),
                'commission_cost' => round($commissionCost, 2),
                'campaign_bonus' => round((float) $commissions->where('type', PartnerCommission::TYPE_CAMPAIGN_BONUS)->sum('amount'), 2),
                'cost' => round($cost, 2),
                'cost_per_booking' => $paidBookings->count() > 0 ? round($cost / $paidBookings->count(), 2) : null,
                'cost_ratio' => ($sales = $this->salesOf($paidBookings)) > 0 ? round($cost / $sales * 100, 1) : null,
                'qualify_rate' => $clicks->count() > 0 ? round($qualified / $clicks->count() * 100, 1) : null,
                'active_partners' => $clicks->pluck('partner_id')->merge($bookings->pluck('partner_id'))->unique()->count(),
            ],
            'daily' => $this->daily($from, $days, $clicks, $rewards, $commissions, $paidBookings),
            'top_partners' => $this->topPartners($clicks, $rewards, $commissions, $bookings),
            'top_trips' => $this->topTrips($rewards, $paidBookings, $commissions),
            'platforms' => $clicks->groupBy(fn ($c) => $c->platform ?: 'other')
                ->map(fn (Collection $rows, string $platform) => [
                    'platform' => $platform,
                    'clicks' => $rows->count(),
                    'qualified' => $rows->whereIn('quality', [
                        PartnerLinkEvent::QUALITY_QUALIFIED, PartnerLinkEvent::QUALITY_REWARDED, PartnerLinkEvent::QUALITY_REVIEW,
                    ])->count(),
                ])
                ->sortByDesc('clicks')->values()->all(),
            'campaigns' => $this->campaigns($fromDay, $toDay),
        ];
    }

    private function salesOf(Collection $bookings): float
    {
        return (float) $bookings->sum(fn (Booking $b) => (float) $b->total_amount + (float) $b->voucher_amount);
    }

    /** @return list<array<string, mixed>> */
    private function daily(Carbon $from, int $days, Collection $clicks, Collection $rewards, Collection $commissions, Collection $paidBookings): array
    {
        $dayOf = fn ($value) => $value instanceof Carbon ? $value->copy()->setTimezone(self::TZ)->toDateString() : substr((string) $value, 0, 10);

        $clickByDay = $clicks->groupBy(fn ($c) => $dayOf($c->day));
        $rewardByDay = $rewards->groupBy(fn ($r) => $dayOf($r->day));
        $commissionByDay = $commissions->groupBy(fn ($c) => $c->created_at->copy()->setTimezone(self::TZ)->toDateString());
        $bookingByDay = $paidBookings->groupBy(fn ($b) => $b->created_at->copy()->setTimezone(self::TZ)->toDateString());

        $rows = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $from->copy()->addDays($i)->toDateString();
            $dayClicks = $clickByDay->get($day, collect());
            $rows[] = [
                'day' => $day,
                'clicks' => $dayClicks->count(),
                'qualified' => $dayClicks->whereIn('quality', [
                    PartnerLinkEvent::QUALITY_QUALIFIED, PartnerLinkEvent::QUALITY_REWARDED, PartnerLinkEvent::QUALITY_REVIEW,
                ])->count(),
                'bookings' => $bookingByDay->get($day, collect())->count(),
                'cost' => round($rewardByDay->get($day, collect())->sum('amount_satang') / 100
                    + (float) $commissionByDay->get($day, collect())->sum('amount'), 2),
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function topPartners(Collection $clicks, Collection $rewards, Collection $commissions, Collection $bookings): array
    {
        $ids = $clicks->pluck('partner_id')->merge($rewards->pluck('partner_id'))
            ->merge($commissions->pluck('partner_id'))->merge($bookings->pluck('partner_id'))
            ->unique()->filter()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $partners = Partner::whereIn('id', $ids)->get(['id', 'code', 'display_name', 'kind', 'status'])->keyBy('id');

        return $ids->map(function (int $id) use ($partners, $clicks, $rewards, $commissions, $bookings) {
            $partner = $partners->get($id);
            if (! $partner) {
                return null;
            }

            $own = $clicks->where('partner_id', $id);
            $qualified = $own->whereIn('quality', [
                PartnerLinkEvent::QUALITY_QUALIFIED, PartnerLinkEvent::QUALITY_REWARDED, PartnerLinkEvent::QUALITY_REVIEW,
            ])->count();
            $paid = $bookings->where('partner_id', $id)->whereIn('status', self::PAID_BOOKING_STATUSES);
            $clickCost = $rewards->where('partner_id', $id)->sum('amount_satang') / 100;
            $commission = (float) $commissions->where('partner_id', $id)->sum('amount');
            $cost = $clickCost + $commission;

            return [
                'id' => $partner->id,
                'code' => $partner->code,
                'display_name' => $partner->display_name,
                'kind' => $partner->kind,
                'status' => $partner->status,
                'clicks' => $own->count(),
                'qualified' => $qualified,
                'qualify_rate' => $own->count() > 0 ? round($qualified / $own->count() * 100, 1) : null,
                'flagged' => $own->whereNotNull('flag')->count() + $own->where('quality', PartnerLinkEvent::QUALITY_REJECTED)->count(),
                'bookings' => $paid->count(),
                'sales' => round($this->salesOf($paid), 2),
                'click_cost' => round($clickCost, 2),
                'commission' => round($commission, 2),
                'cost' => round($cost, 2),
                'cost_per_booking' => $paid->count() > 0 ? round($cost / $paid->count(), 2) : null,
            ];
        })
            ->filter()
            ->sortByDesc(fn ($row) => [$row['sales'], $row['qualified']])
            ->values()
            ->take(20)
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function topTrips(Collection $rewards, Collection $paidBookings, Collection $commissions): array
    {
        $rows = [];

        foreach ($paidBookings as $booking) {
            $trip = $booking->schedule?->trip;
            if (! $trip) {
                continue;
            }
            $rows[$trip->id] ??= ['id' => $trip->id, 'title' => $trip->title, 'slug' => $trip->slug, 'bookings' => 0, 'sales' => 0.0, 'commission' => 0.0, 'clicks' => 0, 'click_cost' => 0.0];
            $rows[$trip->id]['bookings']++;
            $rows[$trip->id]['sales'] += (float) $booking->total_amount + (float) $booking->voucher_amount;
        }

        $commissionByBooking = $commissions->whereNotNull('booking_id')->groupBy('booking_id');
        foreach ($paidBookings as $booking) {
            $tripId = $booking->schedule?->trip_id;
            if ($tripId && isset($rows[$tripId])) {
                $rows[$tripId]['commission'] += (float) $commissionByBooking->get($booking->id, collect())->sum('amount');
            }
        }

        $clickTrips = $rewards->where('kind', PartnerRewardEvent::KIND_CLICK)->whereNotNull('trip_id')->groupBy('trip_id');
        if ($clickTrips->isNotEmpty()) {
            $missing = $clickTrips->keys()->diff(array_keys($rows));
            $titles = $missing->isEmpty() ? collect() : DB::table('trips')->whereIn('id', $missing)->get(['id', 'title', 'slug'])->keyBy('id');

            foreach ($clickTrips as $tripId => $events) {
                if (! isset($rows[$tripId])) {
                    $trip = $titles->get($tripId);
                    if (! $trip) {
                        continue;
                    }
                    $rows[$tripId] = ['id' => (int) $tripId, 'title' => $trip->title, 'slug' => $trip->slug, 'bookings' => 0, 'sales' => 0.0, 'commission' => 0.0, 'clicks' => 0, 'click_cost' => 0.0];
                }
                $rows[$tripId]['clicks'] = $events->count();
                $rows[$tripId]['click_cost'] = $events->sum('amount_satang') / 100;
            }
        }

        return collect($rows)
            ->map(fn ($row) => array_merge($row, [
                'sales' => round($row['sales'], 2),
                'commission' => round($row['commission'], 2),
                'click_cost' => round($row['click_cost'], 2),
            ]))
            ->sortByDesc(fn ($row) => [$row['bookings'], $row['clicks']])
            ->values()
            ->take(15)
            ->all();
    }

    /** แคมเปญที่ทับช่วงที่ดู @return list<array<string, mixed>> */
    private function campaigns(string $fromDay, string $toDay): array
    {
        $service = app(PartnerCampaignService::class);

        return PartnerCampaign::whereDate('starts_on', '<=', $toDay)
            ->whereDate('ends_on', '>=', $fromDay)
            ->orderByDesc('starts_on')
            ->limit(20)
            ->get()
            ->map(fn (PartnerCampaign $c) => $service->adminRow($c))
            ->values()
            ->all();
    }
}
