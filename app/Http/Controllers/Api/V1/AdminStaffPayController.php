<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StaffEarning;
use App\Models\StaffPayout;
use App\Models\User;
use App\Services\StaffPayService;
use App\Support\MediaDisk;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ค่าตอบแทนสตาฟฝั่งแอดมิน — ดูได้ทั้ง admin/operator แต่อนุมัติ แก้ยอด และบันทึกการโอน
 * ต้องเป็น admin|finance (กติกาเดียวกับการโอนคอมพาร์ทเนอร์ — กำหนดที่ route)
 */
class AdminStaffPayController extends Controller
{
    use ApiResponse;

    public function __construct(private StaffPayService $pay) {}

    public function index(): JsonResponse
    {
        return $this->success($this->pay->overview());
    }

    public function summary(): JsonResponse
    {
        return $this->success(['attention' => $this->pay->attentionCount()]);
    }

    public function payee(int $user): JsonResponse
    {
        return $this->success($this->pay->payeeDetail(User::findOrFail($user)));
    }

    public function approve(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
        ]);

        try {
            $count = $this->pay->approve($data['ids'], $request->user());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(['approved' => $count], 'อนุมัติ '.$count.' รายการแล้ว');
    }

    public function adjust(Request $request, int $earning): JsonResponse
    {
        $data = $request->validate([
            'base_amount' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'adjustment' => ['nullable', 'numeric', 'min:-1000000', 'max:1000000'],
            'adjustment_note' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $model = $this->pay->adjust(StaffEarning::with('schedule.trip')->findOrFail($earning), $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->pay->earningPayload($model), 'แก้ยอดแล้ว');
    }

    public function void(Request $request, int $earning): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']], [
            'reason.required' => 'กรุณาระบุเหตุผล สตาฟจะเห็นข้อความนี้',
        ]);

        try {
            $model = $this->pay->void(StaffEarning::with('schedule.trip')->findOrFail($earning), $data['reason']);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->pay->earningPayload($model), 'ตัดรายการนี้แล้ว');
    }

    public function restore(int $earning): JsonResponse
    {
        try {
            $model = $this->pay->restore(StaffEarning::with('schedule.trip')->findOrFail($earning));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->pay->earningPayload($model), 'คืนรายการกลับไปรออนุมัติแล้ว');
    }

    public function payout(Request $request, int $user): JsonResponse
    {
        $payee = User::findOrFail($user);
        $data = $request->validate([
            'earning_ids' => ['nullable', 'array'],
            'earning_ids.*' => ['integer'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:300'],
            'slip' => ['nullable', 'image', 'max:5120'],
        ]);

        if ($request->hasFile('slip')) {
            $data['slip_path'] = $request->file('slip')->store('slips/staff-payouts/'.date('Y/m'), MediaDisk::slipDisk());
        }

        try {
            $payout = $this->pay->payout($payee, $request->user(), $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            $this->pay->payoutPayload($payout),
            'บันทึกการโอน ฿'.number_format((float) $payout->net_amount, 2).' แล้ว',
        );
    }

    /** ลิงก์ 50 ทวิ ของการโอนใดก็ได้ — ฝั่งแอดมินพิมพ์เก็บเข้าแฟ้ม */
    public function certificate(int $payout): JsonResponse
    {
        $url = $this->pay->certificateUrl(StaffPayout::findOrFail($payout));

        return $url ? $this->success(['url' => $url]) : $this->error('การโอนนี้ไม่ได้หัก ณ ที่จ่าย', 422);
    }

    /** พนักงานประจำที่มีเงินเดือน — ไม่สร้างรายได้รายทริป */
    public function paidOutside(Request $request, int $user): JsonResponse
    {
        $data = $request->validate(['paid_outside' => ['required', 'boolean']]);
        $model = User::findOrFail($user);
        $this->pay->setPaidOutside($model, (bool) $data['paid_outside']);

        return $this->success(
            ['paid_outside' => (bool) $model->staff_paid_outside],
            $data['paid_outside'] ? 'ตั้งเป็นจ่ายนอกระบบแล้ว — ไม่คิดรายได้รายทริปให้คนนี้' : 'กลับมาคิดรายได้รายทริปแล้ว',
        );
    }
}
