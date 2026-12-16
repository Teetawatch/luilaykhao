<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\PartnerApplication;
use App\Models\PartnerCommission;
use App\Models\PartnerRewardEvent;
use App\Models\PartnerWithdrawalRequest;
use App\Services\PartnerApplicationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * หลังบ้านใบสมัครพาร์ทเนอร์ — อนุมัติ (ตั้งอัตราคอม) ขอข้อมูลเพิ่ม ไม่ผ่าน บันทึกภายใน
 */
class AdminPartnerApplicationController extends Controller
{
    use ApiResponse;

    public function __construct(private PartnerApplicationService $applications) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(PartnerApplication::STATUSES)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $rows = PartnerApplication::with('user:id,name,email,phone,created_at', 'reviewedBy:id,name')
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where(fn ($inner) => $inner
                ->where('display_name', 'like', '%'.$term.'%')
                ->orWhere('phone', 'like', '%'.$term.'%')
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%'))))
            // ใบที่รอพิจารณาก่อน เก่าสุดก่อน
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'needs_info' THEN 1 ELSE 2 END")
            ->orderBy('updated_at')
            ->limit(200)
            ->get();

        return $this->success([
            'applications' => $rows->map(fn (PartnerApplication $a) => $this->applications->adminRow($a))->values(),
            'counts' => PartnerApplication::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    /** ใบที่รอพิจารณา — ป้ายตัวเลขที่เมนู "พาร์ทเนอร์ช่วยขาย" */
    public function summary(): JsonResponse
    {
        return $this->success([
            'pending' => PartnerApplication::where('status', PartnerApplication::STATUS_PENDING)->count(),
            // คำขอถอนเงินที่รอทีมงานโอน — ป้ายเมนู "พาร์ทเนอร์ช่วยขาย" นับรวม
            'withdrawals' => PartnerWithdrawalRequest::where('status', PartnerWithdrawalRequest::STATUS_PENDING)->count(),
            // คิวตรวจ (เฟส 3): ค่าคลิกที่พักไว้ + คอมที่สงสัยว่าจองเอง — ไม่นับคำขอถอนซ้ำ
            'review' => PartnerRewardEvent::where('status', PartnerRewardEvent::STATUS_HELD)->count()
                + PartnerCommission::whereNotNull('review_flag')
                    ->whereIn('status', [PartnerCommission::STATUS_PENDING, PartnerCommission::STATUS_APPROVED])->count(),
        ]);
    }

    public function show(int $application): JsonResponse
    {
        $model = PartnerApplication::with('user', 'reviewedBy:id,name')->findOrFail($application);

        return $this->success($this->applications->adminRow($model, detail: true));
    }

    public function approve(Request $request, int $application): JsonResponse
    {
        $data = $request->validate([
            'commission_type' => ['required', Rule::in([Partner::TYPE_PERCENT, Partner::TYPE_PER_SEAT])],
            'commission_rate' => ['required', 'numeric', 'min:0', 'max:100000'],
            'code' => ['nullable', 'string', 'max:20'],
            'display_name' => ['nullable', 'string', 'max:100'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($data['commission_type'] === Partner::TYPE_PERCENT && (float) $data['commission_rate'] > 50) {
            return $this->error('อัตราคอมมิชชันแบบ % ต้องไม่เกิน 50% — ถ้าตั้งใจจ่ายเป็นบาท เลือกแบบ "บาทต่อที่นั่ง"', 422);
        }

        try {
            $model = $this->applications->approve(PartnerApplication::findOrFail($application), $request->user(), $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            $this->applications->adminRow($model->load('user', 'reviewedBy:id,name'), detail: true),
            'อนุมัติแล้ว เปิดบัญชีพาร์ทเนอร์โค้ด '.$model->partner?->code,
        );
    }

    public function requestInfo(Request $request, int $application): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:1000']]);

        try {
            $model = $this->applications->requestInfo(PartnerApplication::findOrFail($application), $request->user(), $data['message']);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->applications->adminRow($model->load('user', 'reviewedBy:id,name'), detail: true), 'ส่งคำขอข้อมูลเพิ่มแล้ว');
    }

    public function reject(Request $request, int $application): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']], [
            'reason.required' => 'กรุณาระบุเหตุผล ผู้สมัครจะเห็นข้อความนี้',
        ]);

        try {
            $model = $this->applications->reject(PartnerApplication::findOrFail($application), $request->user(), $data['reason']);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->applications->adminRow($model->load('user', 'reviewedBy:id,name'), detail: true), 'แจ้งผลแล้ว');
    }

    public function note(Request $request, int $application): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $model = $this->applications->updateNote(PartnerApplication::findOrFail($application), $data['note'] ?? null);

        return $this->success($this->applications->adminRow($model->load('user', 'reviewedBy:id,name'), detail: true), 'บันทึกแล้ว');
    }
}
