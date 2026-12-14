<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\PartnerRewardEvent;
use Carbon\Carbon;

/**
 * แดชบอร์ดรายได้ของพาร์ทเนอร์/ครีเอเตอร์ (Creator Partner เฟส 2) — อ่านอย่างเดียว
 *
 * เงินมาจากสองที่ที่มีอยู่แล้ว: partner_reward_events (ค่าคลิกทีละรายการ เป็นสตางค์)
 * และ partner_commissions (คอมจากใบจอง โบนัส และยอดค่าคลิกรวมรายวันที่ผ่านการตรวจแล้ว)
 *
 * พาร์ทเนอร์ไม่เห็นว่าทำไมคลิกไหนถูกตัด (กันคนเรียนวิธีหลบ) — เห็นแค่ "ไม่นับ"
 */
class PartnerEarningsService
{
    private const TZ = 'Asia/Bangkok';

    public const PERIODS = [7, 30, 90];

    /** @return array<string, mixed> */
    public function forPartner(Partner $partner, int $days = 30): array
    {
        $days = in_array($days, self::PERIODS, true) ? $days : 30;
        $today = Carbon::now(self::TZ)->startOfDay();
        $from = $today->copy()->subDays($days - 1);

        $events = PartnerRewardEvent::where('partner_id', $partner->id)
            // whereDate — SQLite เก็บคอลัมน์ date เป็น "Y-m-d 00:00:00"
            ->whereDate('day', '>=', $from->toDateString())
            ->whereDate('day', '<=', $today->toDateString())
            ->get(['kind', 'status', 'amount_satang', 'day']);

        // คอมจากใบจองนับตามวันที่เกิดการขาย (ใบยืนยัน) ตามเวลาไทย
        $sales = PartnerCommission::where('partner_id', $partner->id)
            ->where('type', PartnerCommission::TYPE_COMMISSION)
            ->where('status', '!=', PartnerCommission::STATUS_VOID)
            ->where('created_at', '>=', $from->copy()->utc())
            ->get(['amount', 'seats', 'created_at']);

        $bonuses = PartnerCommission::where('partner_id', $partner->id)
            ->whereIn('type', [PartnerCommission::TYPE_BONUS, PartnerCommission::TYPE_CAMPAIGN_BONUS])
            ->where('status', '!=', PartnerCommission::STATUS_VOID)
            ->where('created_at', '>=', $from->copy()->utc())
            ->sum('amount');

        $live = $events->whereIn('status', PartnerRewardEvent::LIVE_STATUSES);
        $clicks = $live->where('kind', PartnerRewardEvent::KIND_CLICK);

        $daily = [];
        for ($d = $from->copy(); $d->lte($today); $d->addDay()) {
            $date = $d->toDateString();
            $dayClicks = $clicks->filter(fn ($e) => $e->day?->toDateString() === $date);
            $daySales = $sales->filter(fn ($c) => $c->created_at?->copy()->setTimezone(self::TZ)->toDateString() === $date);

            $daily[] = [
                'date' => $date,
                'clicks' => $dayClicks->count(),
                'click_amount' => round($dayClicks->sum('amount_satang') / 100, 2),
                'sales' => $daySales->count(),
                'sales_amount' => round((float) $daySales->sum('amount'), 2),
            ];
        }

        return [
            'days' => $days,
            'from' => $from->toDateString(),
            'to' => $today->toDateString(),
            'period' => [
                'qualified_clicks' => $clicks->count(),
                'click_amount' => round($clicks->sum('amount_satang') / 100, 2),
                // หัวใจ/เริ่มจอง (ถ้าทีมงานเปิด)
                'other_activity_amount' => round($live->where('kind', '!=', PartnerRewardEvent::KIND_CLICK)->sum('amount_satang') / 100, 2),
                'not_counted' => $events->where('status', PartnerRewardEvent::STATUS_REJECTED)->count(),
                'sales' => $sales->count(),
                'seats' => (int) $sales->sum('seats'),
                'sales_amount' => round((float) $sales->sum('amount'), 2),
                'bonus_amount' => round((float) $bonuses, 2),
                'total' => round($live->sum('amount_satang') / 100 + (float) $sales->sum('amount') + (float) $bonuses, 2),
            ],
            'daily' => $daily,
            'lifetime' => $this->lifetime($partner),
        ];
    }

    /**
     * ยอดสะสมตลอดแยกตามที่มา (ไม่นับที่ถูกตัด) — ค่าคลิกนับเฉพาะที่ผ่านตรวจแล้ว
     *
     * @return array<string, float>
     */
    public function lifetime(Partner $partner): array
    {
        $rows = PartnerCommission::where('partner_id', $partner->id)
            ->where('status', '!=', PartnerCommission::STATUS_VOID)
            ->selectRaw('type, SUM(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $sum = fn (array $types) => round((float) collect($types)->sum(fn ($t) => (float) ($rows[$t] ?? 0)), 2);

        return [
            'commission' => $sum([PartnerCommission::TYPE_COMMISSION]),
            'bonus' => $sum([PartnerCommission::TYPE_BONUS, PartnerCommission::TYPE_CAMPAIGN_BONUS]),
            'activity' => $sum(PartnerCommission::ACTIVITY_TYPES),
            'clawback' => $sum([PartnerCommission::TYPE_CLAWBACK]),
            'total' => round((float) $rows->sum(), 2),
        ];
    }

    /**
     * รายการค่าคลิกล่าสุด — ทริปไหน วันไหน ได้เท่าไร สถานะอะไร (ไม่บอกเหตุผลที่ไม่นับ)
     *
     * @return array<string, mixed>
     */
    public function activity(Partner $partner, int $page = 1): array
    {
        $paginator = PartnerRewardEvent::with(['trip:id,title', 'link:id,label'])
            ->where('partner_id', $partner->id)
            ->latest('id')
            ->paginate(20, ['*'], 'page', max(1, $page));

        return [
            'rows' => collect($paginator->items())->map(fn (PartnerRewardEvent $e) => [
                'id' => $e->id,
                'kind' => $e->kind,
                'day' => $e->day?->toDateString(),
                'trip_title' => $e->trip?->title,
                'link_label' => $e->link?->label,
                'amount' => $e->amountBaht(),
                // waiting = รอครบช่วงตรวจสอบ · review = ทีมงานกำลังดู · credited = เข้ายอดถอนได้ · not_counted
                'state' => match ($e->status) {
                    PartnerRewardEvent::STATUS_PENDING => 'waiting',
                    PartnerRewardEvent::STATUS_HELD => 'review',
                    PartnerRewardEvent::STATUS_APPROVED => 'credited',
                    default => 'not_counted',
                },
                'ready_on' => $e->status === PartnerRewardEvent::STATUS_PENDING
                    ? $e->validate_after?->copy()->setTimezone(self::TZ)->toDateString()
                    : null,
            ])->values()->all(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
        ];
    }
}
