<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ParkStamp;
use App\Services\ParkStampReader;
use App\Services\ParkStampService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** สมุดตราอุทยานของลูกค้า — เห็น/แก้ได้เฉพาะเจ้าของ */
class ParkStampController extends Controller
{
    use ApiResponse;

    public function __construct(private ParkStampService $stamps) {}

    public function index(Request $request): JsonResponse
    {
        return $this->success($this->stamps->bookFor($request->user()->id));
    }

    /** ช่วยอ่านว่าเป็นอุทยานไหน — ไม่บันทึกอะไร อ่านไม่ออกคืนรายการว่าง */
    public function recognize(Request $request, ParkStampReader $reader): JsonResponse
    {
        $request->validate(['page' => $this->imageRule(5120)]);

        return $this->success($reader->read($request->file('page')));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'national_park_id' => ['required', 'integer'],
            'page' => $this->imageRule(ParkStampService::MAX_IMAGE_KB),
            'stamp' => $this->imageRule(ParkStampService::MAX_IMAGE_KB),
            'stamp_kind' => ['sometimes', Rule::in(ParkStamp::STAMP_KINDS)],
        ] + $this->detailRules());

        try {
            $stamp = $this->stamps->save($request->user(), $data, $request->file('page'), $request->file('stamp'));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->withSummary($stamp), 'เก็บตราแล้ว', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $stamp = $this->owned($request, $id);
        $data = $request->validate(['national_park_id' => ['sometimes', 'integer']] + $this->detailRules());

        try {
            $stamp = $this->stamps->update($stamp, $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->withSummary($stamp), 'บันทึกแล้ว');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->stamps->delete($this->owned($request, $id));

        return $this->success(['summary' => $this->stamps->summaryFor($request->user()->id)], 'ลบตราแล้ว');
    }

    private function withSummary(ParkStamp $stamp): array
    {
        return [
            'stamp' => $this->stamps->present($stamp),
            'summary' => $this->stamps->summaryFor($stamp->user_id),
        ];
    }

    private function imageRule(int $maxKb): array
    {
        return ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.$maxKb];
    }

    private function detailRules(): array
    {
        return [
            'stamped_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:1960-01-01', 'before_or_equal:'.now('Asia/Bangkok')->toDateString()],
            'trip_id' => ['sometimes', 'nullable', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:'.ParkStampService::NOTE_MAX],
        ];
    }

    /** ตราของคนอื่นตอบ 404 เหมือนไม่มีอยู่ */
    private function owned(Request $request, int $id): ParkStamp
    {
        return ParkStamp::where('user_id', $request->user()->id)->findOrFail($id);
    }
}
