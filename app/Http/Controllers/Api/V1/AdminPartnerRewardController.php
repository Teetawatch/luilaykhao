<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PartnerAuditLog;
use App\Models\PartnerLinkEvent;
use App\Models\PartnerRewardEvent;
use App\Services\PartnerFraudScorer;
use App\Services\PartnerRewardService;
use App\Support\PartnerRewardSettings;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * หลังบ้าน "ค่าคลิก" ของ Creator Partner — ตัวเลข/สวิตช์, งบเดือนนี้, คิวรายได้ที่พักไว้ตรวจ
 * แก้ตัวเลขและตัดสินรายได้ = role:admin|finance (กำหนดใน routes) · ดูอย่างเดียว = admin|operator
 */
class AdminPartnerRewardController extends Controller
{
    use ApiResponse;

    public function __construct(private PartnerRewardService $rewards) {}

    public function overview(): JsonResponse
    {
        $today = Carbon::now('Asia/Bangkok')->toDateString();

        $clicksToday = PartnerLinkEvent::where('kind', PartnerLinkEvent::KIND_CLICK)
            ->whereDate('day', $today)
            ->selectRaw('COUNT(*) as uniq, COALESCE(SUM(hits), 0) as raw')
            ->selectRaw("SUM(CASE WHEN quality IN ('qualified','rewarded','review') THEN 1 ELSE 0 END) as qualified")
            ->selectRaw("SUM(CASE WHEN quality IN ('rewarded','review') THEN 1 ELSE 0 END) as rewarded")
            ->selectRaw("SUM(CASE WHEN quality = 'rejected' THEN 1 ELSE 0 END) as rejected")
            ->first();

        $waiting = PartnerRewardEvent::whereIn('status', [PartnerRewardEvent::STATUS_PENDING, PartnerRewardEvent::STATUS_HELD])
            ->selectRaw('status, COUNT(*) as n, COALESCE(SUM(amount_satang), 0) as total')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        return $this->success([
            'settings' => PartnerRewardSettings::all(),
            'defaults' => PartnerRewardSettings::DEFAULTS,
            'click_active' => PartnerRewardSettings::kindEnabled(PartnerRewardEvent::KIND_CLICK),
            'budget' => $this->rewards->budgetStatus(),
            'today' => [
                'raw' => (int) $clicksToday->raw,
                'unique' => (int) $clicksToday->uniq,
                'qualified' => (int) $clicksToday->qualified,
                'rewarded' => (int) $clicksToday->rewarded,
                'rejected' => (int) $clicksToday->rejected,
            ],
            'pending' => [
                'count' => (int) ($waiting[PartnerRewardEvent::STATUS_PENDING]->n ?? 0),
                'amount' => round((int) ($waiting[PartnerRewardEvent::STATUS_PENDING]->total ?? 0) / 100, 2),
            ],
            'held' => [
                'count' => (int) ($waiting[PartnerRewardEvent::STATUS_HELD]->n ?? 0),
                'amount' => round((int) ($waiting[PartnerRewardEvent::STATUS_HELD]->total ?? 0) / 100, 2),
            ],
            'risk_reasons' => PartnerFraudScorer::REASONS,
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'click_enabled' => ['sometimes', 'boolean'],
            'click_reward' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'click_min_seconds' => ['sometimes', 'integer', 'min:5', 'max:300'],
            'click_daily_max_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'click_daily_max_amount' => ['sometimes', 'numeric', 'min:0', 'max:100000'],
            'monthly_budget' => ['sometimes', 'numeric', 'min:0', 'max:10000000'],
            'validation_days' => ['sometimes', 'integer', 'min:0', 'max:90'],
            'hold_risk_score' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'favorite_enabled' => ['sometimes', 'boolean'],
            'favorite_reward' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'booking_start_enabled' => ['sometimes', 'boolean'],
            'booking_start_reward' => ['sometimes', 'numeric', 'min:0', 'max:1000'],
            'attribution_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'pilot_ends_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'traffic_retention_days' => ['sometimes', 'integer', 'min:30', 'max:730'],
        ]);

        $before = PartnerRewardSettings::all();
        $after = PartnerRewardSettings::save($data);

        $changed = collect($after)->filter(fn ($v, $k) => ($before[$k] ?? null) !== $v)
            ->map(fn ($v, $k) => ['from' => $before[$k] ?? null, 'to' => $v])
            ->all();
        if ($changed) {
            PartnerAuditLog::record('reward_settings_updated', $request->user()->id, null, null, $changed);
        }

        return $this->success([
            'settings' => $after,
            'click_active' => PartnerRewardSettings::kindEnabled(PartnerRewardEvent::KIND_CLICK),
            'budget' => $this->rewards->budgetStatus(),
        ], 'บันทึกแล้ว — มีผลกับรายได้ใหม่เท่านั้น รายการเดิมคงอัตราเดิม');
    }

    public function events(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in([
                PartnerRewardEvent::STATUS_PENDING, PartnerRewardEvent::STATUS_HELD,
                PartnerRewardEvent::STATUS_APPROVED, PartnerRewardEvent::STATUS_REJECTED,
            ])],
            'kind' => ['nullable', Rule::in(PartnerRewardEvent::KINDS)],
            'partner_id' => ['nullable', 'integer'],
        ]);

        $page = PartnerRewardEvent::with(['partner:id,code,display_name,kind', 'trip:id,title,slug', 'link:id,label,token'])
            ->when($data['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($data['kind'] ?? null, fn ($q, $v) => $q->where('kind', $v))
            ->when($data['partner_id'] ?? null, fn ($q, $v) => $q->where('partner_id', $v))
            ->latest('id')
            ->paginate(30);

        return $this->paginated($page->through(fn (PartnerRewardEvent $e) => [
            'id' => $e->id,
            'kind' => $e->kind,
            'status' => $e->status,
            'amount' => $e->amountBaht(),
            'day' => $e->day?->toDateString(),
            'partner' => $e->partner ? [
                'id' => $e->partner->id,
                'code' => $e->partner->code,
                'display_name' => $e->partner->display_name,
                'kind' => $e->partner->kind,
            ] : null,
            'trip' => $e->trip ? ['id' => $e->trip->id, 'title' => $e->trip->title, 'slug' => $e->trip->slug] : null,
            'link_label' => $e->link?->label,
            'risk_score' => $e->risk_score,
            'risk_reasons' => collect($e->risk_reasons ?? [])
                ->map(fn ($r) => ['code' => $r, 'label' => PartnerFraudScorer::REASONS[$r] ?? $r])->values(),
            'validate_after' => $e->validate_after?->toISOString(),
            'reject_reason' => $e->reject_reason,
            'decided_at' => $e->decided_at?->toISOString(),
            'created_at' => $e->created_at?->toISOString(),
        ]));
    }

    public function clear(Request $request, int $event): JsonResponse
    {
        try {
            $this->rewards->clear(PartnerRewardEvent::findOrFail($event), $request->user());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(null, 'ปล่อยรายการแล้ว — เข้ายอดรอโอนเมื่อครบช่วงตรวจสอบ');
    }

    public function reject(Request $request, int $event): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        try {
            $this->rewards->reject(PartnerRewardEvent::findOrFail($event), $request->user(), trim($data['reason']));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(null, 'ไม่อนุมัติรายการนี้แล้ว คืนงบเรียบร้อย');
    }
}
