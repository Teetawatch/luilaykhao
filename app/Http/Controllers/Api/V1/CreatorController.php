<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PartnerCommission;
use App\Services\CreatorService;
use App\Services\PartnerWithdrawalService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ครีเอเตอร์ "เล่าทริป" ของบัญชีนี้ — สถานะ ตัวเลขโครงการ และการสมัคร
 * ยอดเงิน/ประวัติ/บัญชีรับเงิน ใช้เส้นทาง partner/* ร่วมกับพาร์ทเนอร์
 */
class CreatorController extends Controller
{
    use ApiResponse;

    public function __construct(
        private CreatorService $creators,
        private PartnerWithdrawalService $withdrawals,
    ) {}

    public function terms(): JsonResponse
    {
        return $this->success($this->creators->terms());
    }

    public function show(Request $request): JsonResponse
    {
        return $this->success($this->payload($request));
    }

    /** สถิติรายโพสต์ของตัวเอง — ใช้ได้ทั้งคนที่สมัครแล้วและยังไม่สมัคร (เห็นยอดอ่านก่อนตัดสินใจ) */
    public function posts(Request $request): JsonResponse
    {
        return $this->success($this->creators->postStats($request->user()));
    }

    public function join(Request $request): JsonResponse
    {
        $data = $request->validate([
            'accept_terms' => ['accepted'],
            'account' => ['nullable', 'array'],
            'account.bank' => ['required_with:account', 'string', 'max:60'],
            'account.number' => ['required_with:account', 'string', 'max:30'],
            'account.name' => ['required_with:account', 'string', 'max:100'],
        ], [
            'accept_terms.accepted' => 'กรุณายอมรับเงื่อนไขครีเอเตอร์ก่อนสมัคร',
        ]);

        try {
            $this->creators->join($request->user(), $data['account'] ?? null);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        $request->user()->unsetRelation('partner');

        return $this->success($this->payload($request), 'สมัครครีเอเตอร์แล้ว เริ่มเล่าทริปได้เลย');
    }

    private function payload(Request $request): array
    {
        $user = $request->user();
        $status = $this->creators->status($user);
        $partner = $user->partner;

        $status['payout_account'] = $partner ? PartnerController::maskedAccount($partner) : null;
        $status['rules'] = PartnerController::creatorRules($status['terms']['min_payout']);
        // ปุ่มขอถอนเงินเอง (Creator Partner เฟส 2)
        $status['withdrawal'] = $partner ? $this->withdrawals->state($partner) : null;
        $status['recent'] = $partner
            ? $partner->commissions()->latest('id')->limit(10)->get()
                ->map(fn (PartnerCommission $c) => PartnerController::commissionRow($c))->values()
            : [];

        return $status;
    }
}
