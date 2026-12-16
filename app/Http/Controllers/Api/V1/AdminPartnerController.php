<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\PartnerPayout;
use App\Models\PartnerRewardEvent;
use App\Models\PartnerWithdrawalRequest;
use App\Models\User;
use App\Services\PartnerLinkTracker;
use App\Services\PartnerService;
use App\Services\PartnerDocumentService;
use App\Services\PartnerWithdrawalService;
use App\Support\MediaDisk;
use App\Support\PartnerRewardSettings;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * หลังบ้านพาร์ทเนอร์ช่วยขาย — เปิดบัญชี ตั้งอัตรา ดูยอด บันทึกการโอนคอม ผูกใบจอง
 */
class AdminPartnerController extends Controller
{
    use ApiResponse;

    public function __construct(private PartnerService $partners) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'string', 'in:active,paused'],
            'q' => ['nullable', 'string', 'max:100'],
            'kind' => ['nullable', 'string', 'in:partner,creator'],
            // ครบยอดโอนแล้ว (ครีเอเตอร์ถึงขั้นต่ำ / พาร์ทเนอร์มียอดรอโอน)
            'due' => ['nullable', 'boolean'],
        ]);

        $partners = Partner::with(['user:id,name,email,phone', 'withdrawalRequests' => fn ($q) => $q->where('status', PartnerWithdrawalRequest::STATUS_PENDING)])
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($data['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind))
            ->when($data['q'] ?? null, function ($q, $term) {
                $q->where(function ($inner) use ($term) {
                    $inner->where('code', 'like', '%'.Partner::normalizeCode($term).'%')
                        ->orWhere('display_name', 'like', '%'.$term.'%')
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$term.'%')
                            ->orWhere('phone', 'like', '%'.$term.'%')
                            ->orWhere('email', 'like', '%'.$term.'%'));
                });
            })
            ->orderBy('display_name')
            ->get();

        $all = $partners->map(fn (Partner $p) => $this->row($p))->values();
        $rows = ($data['due'] ?? false) ? $all->where('due', true)->values() : $all;

        return $this->success([
            'partners' => $rows,
            'summary' => [
                // รอบนี้ต้องโอนกี่คน รวมเท่าไร (ชี้ไปแท็บ "ถึงยอดโอน")
                'due_count' => $all->where('due', true)->count(),
                // พาร์ทเนอร์กดขอถอนเองแล้ว รอทีมงานโอน (อยู่ในแท็บ "ถึงยอดโอน" ด้วย)
                'withdrawals' => $all->whereNotNull('withdrawal_request')->count(),
                'due_amount' => round((float) $all->where('due', true)->sum('summary.approved'), 2),
                'flagged' => (int) $all->sum('flagged'),
                'partners' => $partners->count(),
                'pending' => round((float) $rows->sum('summary.pending'), 2),
                'approved' => round((float) $rows->sum('summary.approved'), 2),
                'paid' => round((float) $rows->sum('summary.paid'), 2),
                'bookings' => (int) $rows->sum('summary.bookings'),
            ],
        ]);
    }

    /** หาบัญชีที่จะเปิดเป็นพาร์ทเนอร์ */
    public function candidates(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $term = $data['q'];

        $users = User::where(fn ($q) => $q->where('name', 'like', '%'.$term.'%')
            ->orWhere('email', 'like', '%'.$term.'%')
            ->orWhere('phone', 'like', '%'.$term.'%'))
            ->with('partner:id,user_id,code')
            ->limit(15)
            ->get(['id', 'name', 'email', 'phone']);

        return $this->success($users->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'phone' => $u->phone,
            'partner_code' => $u->partner?->code,
        ])->values());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules(creating: true));

        if ($error = $this->rateError($data['commission_type'], (float) $data['commission_rate'])) {
            return $this->error($error, 422);
        }

        try {
            $partner = $this->partners->create($request->user(), $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->row($partner->load('user'), detail: true), 'เปิดบัญชีพาร์ทเนอร์แล้ว', 201);
    }

    public function update(Request $request, int $partner): JsonResponse
    {
        $model = Partner::findOrFail($partner);
        $data = $request->validate($this->rules(creating: false));

        if ($error = $this->rateError($data['commission_type'] ?? $model->commission_type, (float) ($data['commission_rate'] ?? $model->commission_rate))) {
            return $this->error($error, 422);
        }

        try {
            $model = $this->partners->update($model, $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->row($model->load('user'), detail: true), 'บันทึกแล้ว');
    }

    public function show(int $partner): JsonResponse
    {
        $model = Partner::with('user:id,name,email,phone')->findOrFail($partner);

        return $this->success($this->row($model, detail: true));
    }

    /** ผลของลิงก์: แชร์ → ถูกวาง → คนกด → จอง (+ รายการใบจอง และคลิกที่ไม่นับ) */
    public function stats(Request $request, int $partner, PartnerLinkTracker $tracker): JsonResponse
    {
        $model = Partner::findOrFail($partner);
        $data = $request->validate(['days' => ['nullable', 'integer', 'in:'.implode(',', PartnerLinkTracker::PERIODS)]]);

        return $this->success($tracker->stats($model, (int) ($data['days'] ?? 30), forAdmin: true));
    }

    public function payout(Request $request, int $partner): JsonResponse
    {
        $model = Partner::findOrFail($partner);
        $data = $request->validate([
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:300'],
            'slip' => ['nullable', 'image', 'max:5120'],
        ]);

        if ($request->hasFile('slip')) {
            $data['slip_path'] = $request->file('slip')->store('slips/partner-payouts/'.date('Y/m'), MediaDisk::slipDisk());
        }

        try {
            $payout = $this->partners->recordPayout($model, $request->user(), $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'payout' => $this->payoutRow($payout),
            'partner' => $this->row($model->fresh('user'), detail: true),
        ], 'บันทึกการโอนคอมมิชชัน ฿'.number_format((float) $payout->amount, 2).' แล้ว');
    }

    /** ยังโอนให้ไม่ได้ (เช่น เลขบัญชีผิด) — พาร์ทเนอร์เห็นเหตุผล ยอดยังอยู่ ขอใหม่ได้ */
    public function rejectWithdrawal(Request $request, int $withdrawal, PartnerWithdrawalService $withdrawals): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']], [
            'reason.required' => 'กรุณาระบุเหตุผล พาร์ทเนอร์จะเห็นข้อความนี้',
        ]);

        try {
            $model = $withdrawals->reject(PartnerWithdrawalRequest::findOrFail($withdrawal), $request->user(), $data['reason']);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'withdrawal' => PartnerWithdrawalService::row($model),
            'partner' => $this->row($model->partner->load('user'), detail: true),
        ], 'แจ้งพาร์ทเนอร์แล้วว่ายังโอนไม่ได้');
    }

    public function voidCommission(Request $request, int $commission): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']], [
            'reason.required' => 'กรุณาระบุเหตุผล พาร์ทเนอร์จะเห็นข้อความนี้',
        ]);

        try {
            $model = $this->partners->voidCommission(PartnerCommission::findOrFail($commission), $data['reason']);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(PartnerController::commissionRow($model), 'ตัดคอมมิชชันรายการนี้แล้ว');
    }

    /** ตรวจแล้วไม่ใช่การจองเอง/คนในบ้าน — ปล่อยคอมให้อนุมัติตามปกติ */
    public function clearFlag(int $commission): JsonResponse
    {
        $model = $this->partners->clearReviewFlag(PartnerCommission::findOrFail($commission));

        return $this->success(
            PartnerController::commissionRow($model) + ['review_flag' => null],
            'ยืนยันแล้ว คอมมิชชันรายการนี้จะอนุมัติตามปกติหลังทริปจบ',
        );
    }

    /** ผูก/เปลี่ยน/ถอดพาร์ทเนอร์ของใบจอง (partner_id = null คือถอด) */
    public function assignBooking(Request $request, string $ref): JsonResponse
    {
        $data = $request->validate(['partner_id' => ['nullable', 'integer', 'exists:partners,id']]);
        $booking = Booking::where('booking_ref', $ref)->firstOrFail();
        $partner = filled($data['partner_id'] ?? null) ? Partner::find($data['partner_id']) : null;

        try {
            $booking = $this->partners->assignByAdmin($booking, $partner);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'booking_ref' => $booking->booking_ref,
            'partner' => $partner ? ['id' => $partner->id, 'code' => $partner->code, 'display_name' => $partner->display_name] : null,
            'partner_source' => $booking->partner_source,
        ], $partner ? 'ผูกใบจองกับ '.$partner->display_name.' แล้ว' : 'ถอดพาร์ทเนอร์ออกจากใบจองแล้ว');
    }

    /** % เกิน 50 แทบแน่ใจว่าพิมพ์ผิด (ตั้งใจจะใส่เป็นบาทต่อที่นั่ง) */
    private function rateError(string $type, float $rate): ?string
    {
        return $type === Partner::TYPE_PERCENT && $rate > 50
            ? 'อัตราคอมมิชชันแบบ % ต้องไม่เกิน 50% — ถ้าตั้งใจจ่ายเป็นบาท เลือกแบบ "บาทต่อที่นั่ง"'
            : null;
    }

    private function rules(bool $creating): array
    {
        $sometimes = $creating ? 'required' : 'sometimes';

        return [
            'user_id' => $creating ? ['required', 'integer', 'exists:users,id'] : ['prohibited'],
            'code' => ['nullable', 'string', 'max:20'],
            'display_name' => [$creating ? 'nullable' : 'sometimes', 'string', 'max:100'],
            'commission_type' => [$sometimes, Rule::in([Partner::TYPE_PERCENT, Partner::TYPE_PER_SEAT])],
            'commission_rate' => [$sometimes, 'numeric', 'min:0', 'max:100000'],
            'status' => $creating ? ['prohibited'] : ['sometimes', Rule::in([Partner::STATUS_ACTIVE, Partner::STATUS_PAUSED])],
            'note' => ['nullable', 'string', 'max:1000'],
            // ปิดค่าคลิก/หัวใจ/เริ่มจองเป็นรายคน (ค่าคอมการจองไม่เกี่ยว)
            'click_rewards_enabled' => ['sometimes', 'boolean'],
            // กฎอัตราค่าคลิกเฉพาะคน — null = ใช้ตัวเลขกลางในแท็บค่าคลิก
            'click_reward_override' => $creating ? ['prohibited'] : ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'click_daily_max_count_override' => $creating ? ['prohibited'] : ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
            'click_daily_max_amount_override' => $creating ? ['prohibited'] : ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100000'],
            'payout_account' => ['nullable', 'array'],
            'payout_account.bank' => ['nullable', 'string', 'max:60'],
            'payout_account.number' => ['nullable', 'string', 'max:30'],
            'payout_account.name' => ['nullable', 'string', 'max:100'],
        ];
    }

    private function row(Partner $partner, bool $detail = false): array
    {
        $pendingWithdrawal = $partner->relationLoaded('withdrawalRequests')
            ? $partner->withdrawalRequests->firstWhere('status', PartnerWithdrawalRequest::STATUS_PENDING)
            : app(PartnerWithdrawalService::class)->pendingFor($partner);

        $row = [
            'id' => $partner->id,
            'kind' => $partner->kind,
            'code' => $partner->code,
            'display_name' => $partner->display_name,
            'status' => $partner->status,
            'click_rewards_enabled' => (bool) $partner->click_rewards_enabled,
            // อัตราเฉพาะคน (null = ตัวเลขกลาง) + ตัวเลขที่ใช้จริงตอนนี้
            'click_overrides' => [
                'reward' => $partner->click_reward_override !== null ? (float) $partner->click_reward_override : null,
                'daily_max_count' => $partner->click_daily_max_count_override,
                'daily_max_amount' => $partner->click_daily_max_amount_override !== null ? (float) $partner->click_daily_max_amount_override : null,
                'effective_reward' => round(PartnerRewardSettings::rateSatangFor($partner, PartnerRewardEvent::KIND_CLICK) / 100, 2),
                'effective_daily_max_count' => PartnerRewardSettings::dailyMaxCountFor($partner),
                'effective_daily_max_amount' => round(PartnerRewardSettings::dailyMaxAmountSatangFor($partner) / 100, 2),
            ],
            'commission_type' => $partner->commission_type,
            'commission_rate' => (float) $partner->commission_rate,
            'rate_label' => $partner->rateLabel(),
            'user' => $partner->user ? [
                'id' => $partner->user->id,
                'name' => $partner->user->name,
                'email' => $partner->user->email,
                'phone' => $partner->user->phone,
            ] : null,
            'has_payout_account' => $partner->payoutAccountSummary() !== null,
            // บัตรประชาชน + หน้าสมุดบัญชี — ไม่ครบ = พาร์ทเนอร์ขอถอนเองไม่ได้ (ทีมงานยังโอนได้ ตรวจเอง)
            'documents' => PartnerDocumentService::statusFor($partner),
            'summary' => $summary = $this->partners->summary($partner),
            // ถึงรอบโอน: มียอดรอโอน และถึงขั้นต่ำ (ครีเอเตอร์) — แท็บ "ถึงยอดโอน"
            // หรือพาร์ทเนอร์กดขอถอนไว้แล้ว
            'due' => ($summary['approved'] > 0 && $summary['approved'] >= $summary['min_payout']) || $pendingWithdrawal !== null,
            'withdrawal_request' => $pendingWithdrawal ? PartnerWithdrawalService::row($pendingWithdrawal) : null,
            // บัญชีรับเงินแบบเต็ม (ทีมงานใช้โอน) — แสดงในแท็บถึงยอดโอนโดยไม่ต้องเปิดทีละคน
            'payout_account_summary' => $partner->payoutAccountSummary(),
            // คอมที่ยังไม่ปิดซึ่งระบบสงสัยว่าจองเอง/คนในบ้าน รอทีมงานตรวจ
            'flagged' => $partner->commissions()->whereNotNull('review_flag')
                ->whereIn('status', [PartnerCommission::STATUS_PENDING, PartnerCommission::STATUS_APPROVED])->count(),
            'created_at' => $partner->created_at?->toISOString(),
        ];

        if (! $detail) {
            return $row;
        }

        return $row + [
            'share_url' => $partner->shareUrl(),
            'liff_url' => $partner->liffUrl(),
            'note' => $partner->note,
            'payout_account' => $partner->payout_account,
            // ลิงก์รูปอายุสั้น — เทียบชื่อบัญชีกับชื่อบนบัตรก่อนโอน
            'document_images' => PartnerDocumentService::adminView($partner->id_card_image, $partner->bank_book_image),
            'terms_accepted_at' => $partner->terms_accepted_at?->toISOString(),
            'terms_version' => $partner->terms_version,
            'commissions' => $partner->commissions()->latest('id')->limit(300)->get()
                ->map(fn (PartnerCommission $c) => PartnerController::commissionRow($c) + ['review_flag' => $c->review_flag])->values(),
            'payouts' => $partner->payouts()->with('paidBy:id,name')->latest('paid_at')->get()
                ->map(fn (PartnerPayout $p) => $this->payoutRow($p))->values(),
            'withdrawals' => $partner->withdrawalRequests()->latest('id')->limit(20)->get()
                ->map(fn (PartnerWithdrawalRequest $r) => PartnerWithdrawalService::row($r))->values(),
        ];
    }

    private function payoutRow(PartnerPayout $payout): array
    {
        return [
            'id' => $payout->id,
            'amount' => (float) $payout->amount,
            'commission_count' => $payout->commission_count,
            'paid_at' => $payout->paid_at?->toISOString(),
            'reference' => $payout->reference,
            'note' => $payout->note,
            'slip_url' => MediaDisk::slipUrl($payout->slip_path),
            'paid_by' => $payout->paidBy?->name,
        ];
    }
}
