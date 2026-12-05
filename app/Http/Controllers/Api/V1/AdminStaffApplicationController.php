<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StaffApplication;
use App\Services\StaffApplicationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * หลังบ้านใบสมัครสตาฟฟรีแลนซ์ — อนุมัติ ขอข้อมูลเพิ่ม ไม่ผ่าน บันทึกภายใน
 */
class AdminStaffApplicationController extends Controller
{
    use ApiResponse;

    public function __construct(private StaffApplicationService $applications) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(StaffApplication::STATUSES)],
            'position' => ['nullable', Rule::in(array_keys(StaffApplication::POSITIONS))],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = StaffApplication::with('user:id,name,email')
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($data['position'] ?? null, fn ($q, $position) => $q->whereJsonContains('positions', $position))
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where(fn ($inner) => $inner
                ->where('full_name', 'like', '%'.$term.'%')
                ->orWhere('nickname', 'like', '%'.$term.'%')
                ->orWhere('phone', 'like', '%'.$term.'%')
                ->orWhere('province', 'like', '%'.$term.'%')))
            // งานที่ต้องทำก่อน: ใบที่รอพิจารณา เก่าสุดก่อน
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'needs_info' THEN 1 ELSE 2 END")
            ->orderByRaw("CASE WHEN status = 'pending' THEN submitted_at END ASC")
            ->orderByDesc('submitted_at')
            ->paginate($data['per_page'] ?? 30);

        return $this->paginated(
            $page->through(fn (StaffApplication $a) => $this->applications->adminRow($a)),
            meta: ['counts' => $this->counts()],
        );
    }

    /** จำนวนที่รอพิจารณา — ป้ายตัวเลขในเมนูแอดมิน */
    public function summary(): JsonResponse
    {
        return $this->success([
            'pending' => StaffApplication::where('status', StaffApplication::STATUS_PENDING)->count(),
        ]);
    }

    public function show(int $application): JsonResponse
    {
        return $this->success($this->applications->adminRow($this->find($application), detail: true));
    }

    public function approve(Request $request, int $application): JsonResponse
    {
        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:1000'],
            'staff_day_rate' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        return $this->act(
            fn () => $this->applications->approve($this->find($application), $request->user(), $data['message'] ?? null, $data['staff_day_rate'] ?? null),
            'อนุมัติแล้ว — บัญชีนี้เป็นสตาฟแล้ว ใส่ชื่อเข้ารอบได้ที่หน้าสตาฟประจำรอบ',
        );
    }

    public function requestInfo(Request $request, int $application): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:1000']]);

        return $this->act(
            fn () => $this->applications->requestInfo($this->find($application), $request->user(), $data['message']),
            'ส่งคำขอข้อมูลเพิ่มให้ผู้สมัครแล้ว',
        );
    }

    public function reject(Request $request, int $application): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        return $this->act(
            fn () => $this->applications->reject($this->find($application), $request->user(), $data['reason']),
            'แจ้งผู้สมัครว่าไม่ผ่านแล้ว (ลบรูปบัตรและเลขบัตรออกแล้ว)',
        );
    }

    public function note(Request $request, int $application): JsonResponse
    {
        $data = $request->validate(['admin_note' => ['nullable', 'string', 'max:2000']]);

        return $this->act(
            fn () => $this->applications->updateNote($this->find($application), $data['admin_note'] ?? null),
            'บันทึกแล้ว',
        );
    }

    private function act(callable $action, string $message): JsonResponse
    {
        try {
            $application = $action();
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->applications->adminRow($this->find($application->id), detail: true), $message);
    }

    private function find(int $id): StaffApplication
    {
        return StaffApplication::with(['user', 'reviewedBy:id,name'])->findOrFail($id);
    }

    private function counts(): array
    {
        return StaffApplication::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->all();
    }
}
