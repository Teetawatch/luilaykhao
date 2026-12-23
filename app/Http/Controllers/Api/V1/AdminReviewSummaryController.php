<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Models\TripReviewSummary;
use App\Services\Reviews\ReviewSummaryService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * แอดมินดู/สร้างใหม่/ซ่อน สรุปรีวิวด้วย AI ของทริป (การ์ดบนหน้าแก้ไขทริป)
 */
class AdminReviewSummaryController extends Controller
{
    use ApiResponse;

    public function __construct(private ReviewSummaryService $summaries) {}

    public function show(int $id): JsonResponse
    {
        $trip = Trip::findOrFail($id);

        return $this->success($this->payload($trip));
    }

    /** สรุปใหม่ทันที (ไม่ผ่านคิว) — แอดมินรอดูผลอยู่ */
    public function regenerate(int $id): JsonResponse
    {
        $trip = Trip::findOrFail($id);

        if (! $this->summaries->enabled()) {
            return $this->error('ฟีเจอร์สรุปรีวิวด้วย AI ปิดอยู่ หรือยังไม่ได้ตั้งค่า ANTHROPIC_API_KEY', 422);
        }

        try {
            $summary = $this->summaries->generate($trip, true);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        if (! $summary) {
            return $this->error('รีวิวที่มีข้อความยังไม่ถึง '.(int) config('review_summary.min_reviews', 5).' รีวิว จึงยังสรุปไม่ได้', 422);
        }

        return $this->success($this->payload($trip), 'สรุปรีวิวใหม่แล้ว');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['hidden' => ['required', 'boolean']]);

        $summary = TripReviewSummary::where('trip_id', $id)->firstOrFail();
        $summary->update(['is_hidden' => $data['hidden']]);

        return $this->success(
            $this->payload(Trip::findOrFail($id)),
            $data['hidden'] ? 'ซ่อนสรุปรีวิวจากหน้าทริปแล้ว' : 'แสดงสรุปรีวิวบนหน้าทริปแล้ว',
        );
    }

    /** @return array<string, mixed> */
    private function payload(Trip $trip): array
    {
        $summary = TripReviewSummary::where('trip_id', $trip->id)->first();
        $eligible = $this->summaries->reviewsFor($trip->id)->count();

        return [
            'enabled' => $this->summaries->enabled(),
            'min_reviews' => (int) config('review_summary.min_reviews', 5),
            'eligible_reviews' => $eligible,
            'summary' => $summary ? [
                'is_hidden' => $summary->is_hidden,
                'review_count' => $summary->review_count,
                'generated_at' => optional($summary->generated_at)->toIso8601String(),
                'model' => $summary->model,
                'cost_usd' => $summary->cost_usd,
                // ไทยตามที่ลูกค้าเห็น + ทุกหัวข้อดิบ (รวมที่มีคนพูดถึงไม่ถึงเกณฑ์) ให้แอดมินตรวจ
                'view' => $this->summaries->present($summary, 'th'),
                'content' => $summary->content,
            ] : null,
        ];
    }
}
