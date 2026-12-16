<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\PartnerAuditLog;
use App\Models\PartnerCommission;
use App\Models\PartnerRewardEvent;
use App\Models\PartnerWithdrawalRequest;
use App\Services\PartnerAnalyticsService;
use App\Services\PartnerFraudScorer;
use App\Services\PartnerRewardService;
use App\Services\PartnerService;
use App\Services\PartnerWithdrawalService;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * งานหลังบ้านพาร์ทเนอร์เฟส 3 — คิวตรวจรวม, ตัดสินทีละหลายรายการ, ภาพรวม/วิเคราะห์, ส่งออก CSV
 * ดูคิว/วิเคราะห์ = admin|operator · ตัดสิน/ส่งออก = admin|finance (กำหนดใน routes)
 */
class AdminPartnerOpsController extends Controller
{
    use ApiResponse;

    private const TZ = 'Asia/Bangkok';

    public const EXPORT_TYPES = ['due', 'commissions', 'rewards', 'partners'];

    public function __construct(
        private PartnerRewardService $rewards,
        private PartnerService $partners,
        private PartnerWithdrawalService $withdrawals,
    ) {}

    /**
     * คิวตรวจรวมที่เดียว: ค่าคลิกที่ระบบพักไว้ (จัดกลุ่มตามคน), คอมที่สงสัยว่าจองเอง, คำขอถอนเงิน
     */
    public function review(): JsonResponse
    {
        $held = PartnerRewardEvent::with(['partner:id,code,display_name,kind,status', 'trip:id,title'])
            ->where('status', PartnerRewardEvent::STATUS_HELD)
            ->orderBy('id')
            ->limit(2000)
            ->get();

        $heldGroups = $held->groupBy('partner_id')
            ->map(function (Collection $events) {
                $partner = $events->first()->partner;
                $reasons = $events->flatMap(fn (PartnerRewardEvent $e) => $e->risk_reasons ?? [])
                    ->countBy()
                    ->sortDesc()
                    ->map(fn (int $n, string $code) => ['code' => $code, 'label' => PartnerFraudScorer::REASONS[$code] ?? $code, 'count' => $n])
                    ->values();

                return [
                    'partner' => $partner ? $this->partnerRef($partner) : null,
                    'count' => $events->count(),
                    'amount' => round($events->sum('amount_satang') / 100, 2),
                    'max_risk' => (int) $events->max('risk_score'),
                    'reasons' => $reasons,
                    'oldest_at' => $events->min('created_at')?->toISOString(),
                    'event_ids' => $events->pluck('id')->values(),
                    'events' => $events->sortByDesc('risk_score')->take(10)->map(fn (PartnerRewardEvent $e) => [
                        'id' => $e->id,
                        'kind' => $e->kind,
                        'amount' => $e->amountBaht(),
                        'day' => $e->day?->toDateString(),
                        'trip' => $e->trip?->title,
                        'risk_score' => $e->risk_score,
                        'risk_reasons' => collect($e->risk_reasons ?? [])
                            ->map(fn ($r) => PartnerFraudScorer::REASONS[$r] ?? $r)->values(),
                    ])->values(),
                ];
            })
            ->sortByDesc('amount')
            ->values();

        $flagged = PartnerCommission::with('partner:id,code,display_name,kind,status')
            ->whereNotNull('review_flag')
            ->whereIn('status', [PartnerCommission::STATUS_PENDING, PartnerCommission::STATUS_APPROVED])
            ->latest('id')
            ->limit(200)
            ->get()
            ->map(fn (PartnerCommission $c) => [
                'id' => $c->id,
                'partner' => $c->partner ? $this->partnerRef($c->partner) : null,
                'booking_ref' => $c->booking_ref,
                'trip_title' => $c->trip_title,
                'departure_date' => $c->departure_date?->toDateString(),
                'amount' => (float) $c->amount,
                'status' => $c->status,
                'review_flag' => $c->review_flag,
                'created_at' => $c->created_at?->toISOString(),
            ])
            ->values();

        $withdrawals = PartnerWithdrawalRequest::with('partner:id,code,display_name,kind,status,payout_account')
            ->where('status', PartnerWithdrawalRequest::STATUS_PENDING)
            ->orderBy('id')
            ->get()
            ->map(fn (PartnerWithdrawalRequest $r) => PartnerWithdrawalService::row($r) + [
                'partner' => $r->partner ? $this->partnerRef($r->partner) : null,
                'available' => $r->partner ? $this->withdrawals->available($r->partner) : 0,
                'payout_account' => $r->partner?->payoutAccountSummary(),
            ])
            ->values();

        return $this->success([
            'counts' => [
                'held' => $held->count(),
                'held_amount' => round($held->sum('amount_satang') / 100, 2),
                'flagged' => $flagged->count(),
                'withdrawals' => $withdrawals->count(),
                'total' => $held->count() + $flagged->count() + $withdrawals->count(),
            ],
            'held' => $heldGroups,
            'flagged' => $flagged,
            'withdrawals' => $withdrawals,
        ]);
    }

    /** ปล่อย/ไม่อนุมัติค่าคลิกทีละหลายรายการ — รายการที่ตัดสินไปแล้วข้ามไป ไม่ล้มทั้งชุด */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['clear', 'reject'])],
            'reason' => ['required_if:action,reject', 'nullable', 'string', 'max:255'],
        ]);

        $done = 0;
        $skipped = [];
        $admin = $request->user();

        PartnerRewardEvent::whereIn('id', array_unique($data['ids']))->orderBy('id')->get()
            ->each(function (PartnerRewardEvent $event) use ($data, $admin, &$done, &$skipped) {
                try {
                    $data['action'] === 'clear'
                        ? $this->rewards->clear($event, $admin)
                        : $this->rewards->reject($event, $admin, trim((string) $data['reason']));
                    $done++;
                } catch (\Exception $e) {
                    $skipped[] = ['id' => $event->id, 'message' => $e->getMessage()];
                }
            });

        PartnerAuditLog::record('reward_bulk_'.$data['action'], $admin->id, null, null, [
            'done' => $done, 'skipped' => count($skipped), 'reason' => $data['reason'] ?? null,
        ]);

        $verb = $data['action'] === 'clear' ? 'ปล่อย' : 'ไม่อนุมัติ';

        return $this->success(
            ['done' => $done, 'skipped' => $skipped],
            $verb.'แล้ว '.number_format($done).' รายการ'.($skipped ? ' (ข้าม '.count($skipped).' รายการที่ตัดสินไปแล้ว)' : ''),
        );
    }

    public function analytics(Request $request, PartnerAnalyticsService $analytics): JsonResponse
    {
        $data = $request->validate(['days' => ['nullable', Rule::in(PartnerAnalyticsService::PERIODS)]]);

        return $this->success($analytics->overview((int) ($data['days'] ?? 30)));
    }

    /**
     * ส่งออก CSV (เปิดใน Excel ได้ภาษาไทยไม่เพี้ยน — มี BOM)
     * due = ยอดที่ต้องโอนพร้อมบัญชี · commissions/rewards = รายการในช่วงวันที่ · partners = รายชื่อ+ยอดสะสม
     */
    public function export(Request $request): StreamedResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(self::EXPORT_TYPES)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $to = isset($data['to']) ? Carbon::parse($data['to'], self::TZ)->endOfDay() : Carbon::now(self::TZ)->endOfDay();
        $from = isset($data['from']) ? Carbon::parse($data['from'], self::TZ)->startOfDay() : $to->copy()->subDays(29)->startOfDay();

        PartnerAuditLog::record('export_'.$data['type'], $request->user()->id, null, null, [
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
        ]);

        $filename = 'partners-'.$data['type'].'-'.($data['type'] === 'due' || $data['type'] === 'partners'
            ? Carbon::now(self::TZ)->format('Ymd')
            : $from->format('Ymd').'-'.$to->format('Ymd')).'.csv';

        return response()->streamDownload(function () use ($data, $from, $to) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            foreach ($this->exportRows($data['type'], $from, $to) as $row) {
                fputcsv($out, array_map(fn ($v) => self::cell($v), $row));
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return iterable<list<mixed>> */
    private function exportRows(string $type, Carbon $from, Carbon $to): iterable
    {
        $fromUtc = $from->copy()->utc();
        $toUtc = $to->copy()->utc();

        if ($type === 'due') {
            yield ['รหัส', 'ชื่อ', 'ประเภท', 'อีเมล', 'เบอร์', 'ยอดรอโอน', 'ขอถอน', 'ธนาคาร', 'เลขบัญชี', 'ชื่อบัญชี'];

            foreach (Partner::with('user:id,name,email,phone')->orderBy('code')->cursor() as $partner) {
                $approved = $this->withdrawals->available($partner);
                $pending = $this->withdrawals->pendingFor($partner);
                if ($approved <= 0 && ! $pending) {
                    continue;
                }
                $account = is_array($partner->payout_account) ? $partner->payout_account : [];

                yield [
                    $partner->code, $partner->display_name ?: $partner->user?->name, $this->kindLabel($partner->kind),
                    $partner->user?->email, $partner->user?->phone, $approved,
                    $pending ? (float) $pending->amount : '',
                    $account['bank'] ?? '', $account['number'] ?? '', $account['name'] ?? '',
                ];
            }

            return;
        }

        if ($type === 'commissions') {
            yield ['เลขที่', 'วันที่', 'รหัสพาร์ทเนอร์', 'ประเภท', 'สถานะ', 'ใบจอง', 'ทริป', 'วันเดินทาง', 'ที่นั่ง/รายการ', 'ฐานคิด', 'จำนวนเงิน', 'อนุมัติเมื่อ', 'รอบโอน', 'หมายเหตุ'];

            $codes = Partner::pluck('code', 'id');
            $query = PartnerCommission::whereBetween('created_at', [$fromUtc, $toUtc])->orderBy('id');
            foreach ($query->cursor() as $c) {
                yield [
                    $c->id, $c->created_at?->setTimezone(self::TZ)->format('Y-m-d H:i'), $codes[$c->partner_id] ?? '',
                    $c->type, $c->status, $c->booking_ref, $c->trip_title, $c->departure_date?->toDateString(),
                    $c->seats, (float) $c->base_amount, (float) $c->amount,
                    $c->approved_at?->setTimezone(self::TZ)->format('Y-m-d H:i'), $c->payout_id, $c->void_reason ?: $c->review_flag,
                ];
            }

            return;
        }

        if ($type === 'rewards') {
            yield ['เลขที่', 'วัน', 'รหัสพาร์ทเนอร์', 'ชนิด', 'สถานะ', 'จำนวนเงิน', 'ส่วนแคมเปญ', 'แคมเปญ', 'ทริป', 'คะแนนเสี่ยง', 'เหตุผลเสี่ยง', 'เหตุผลไม่อนุมัติ'];

            $codes = Partner::pluck('code', 'id');
            $query = PartnerRewardEvent::with('trip:id,title', 'campaign:id,name')
                ->whereDate('day', '>=', $from->toDateString())
                ->whereDate('day', '<=', $to->toDateString())
                ->orderBy('id');
            foreach ($query->cursor() as $e) {
                yield [
                    $e->id, $e->day?->toDateString(), $codes[$e->partner_id] ?? '', $e->kind, $e->status,
                    $e->amountBaht(), round(((int) $e->campaign_extra_satang) / 100, 2), $e->campaign?->name,
                    $e->trip?->title, $e->risk_score,
                    collect($e->risk_reasons ?? [])->map(fn ($r) => PartnerFraudScorer::REASONS[$r] ?? $r)->implode(' / '),
                    $e->reject_reason,
                ];
            }

            return;
        }

        yield ['รหัส', 'ชื่อ', 'ประเภท', 'สถานะ', 'อัตราคอมมิชชัน', 'ค่าคลิกเฉพาะคน', 'อีเมล', 'เบอร์', 'รอยืนยัน', 'รอโอน', 'โอนแล้ว', 'เปิดเมื่อ'];

        foreach (Partner::with('user:id,name,email,phone')->orderBy('code')->cursor() as $partner) {
            $summary = $this->partners->summary($partner);
            yield [
                $partner->code, $partner->display_name ?: $partner->user?->name, $this->kindLabel($partner->kind),
                $partner->status, $partner->rateLabel(),
                $partner->click_reward_override !== null ? (float) $partner->click_reward_override : '',
                $partner->user?->email, $partner->user?->phone,
                $summary['pending'] ?? 0, $summary['approved'] ?? 0, $summary['paid'] ?? 0,
                $partner->created_at?->setTimezone(self::TZ)->format('Y-m-d'),
            ];
        }
    }

    /** กันสูตร Excel (=, +, -, @) ในข้อความที่คนพิมพ์เอง — ตัวเลขปล่อยตามเดิม */
    private static function cell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    private function kindLabel(?string $kind): string
    {
        return $kind === Partner::KIND_CREATOR ? 'ครีเอเตอร์' : 'พาร์ทเนอร์';
    }

    /** @return array<string, mixed> */
    private function partnerRef(Partner $partner): array
    {
        return [
            'id' => $partner->id,
            'code' => $partner->code,
            'display_name' => $partner->display_name,
            'kind' => $partner->kind,
            'status' => $partner->status,
        ];
    }
}
