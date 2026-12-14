<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\PartnerCampaign;
use App\Models\Trip;
use App\Services\PartnerCampaignService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * แคมเปญพาร์ทเนอร์ (เฟส 3) — ดู = admin|operator · สร้าง/แก้/หยุด/ลบ = admin|finance (กำหนดใน routes)
 */
class AdminPartnerCampaignController extends Controller
{
    use ApiResponse;

    public function __construct(private PartnerCampaignService $campaigns) {}

    public function index(): JsonResponse
    {
        $rows = PartnerCampaign::orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('ends_on')
            ->limit(200)
            ->get()
            ->map(fn (PartnerCampaign $c) => $this->campaigns->adminRow($c))
            ->values();

        return $this->success([
            'campaigns' => $rows,
            // ตัวเลือกในฟอร์ม — ทริปที่เปิดขาย และพาร์ทเนอร์ที่ยังใช้งาน
            'options' => [
                'trips' => Trip::where('status', 'active')->orderBy('title')->get(['id', 'title'])
                    ->map(fn (Trip $t) => ['id' => $t->id, 'title' => $t->title])->values(),
                'partners' => Partner::orderBy('code')->get(['id', 'code', 'display_name', 'kind', 'status'])
                    ->map(fn (Partner $p) => [
                        'id' => $p->id, 'code' => $p->code, 'display_name' => $p->display_name,
                        'kind' => $p->kind, 'status' => $p->status,
                    ])->values(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());

        try {
            $campaign = $this->campaigns->save($data, $request->user());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->campaigns->adminRow($campaign), 'สร้างแคมเปญแล้ว', 201);
    }

    public function update(Request $request, int $campaign): JsonResponse
    {
        $model = PartnerCampaign::findOrFail($campaign);
        $data = $request->validate($this->rules());

        try {
            $model = $this->campaigns->save($data, $request->user(), $model);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->campaigns->adminRow($model->refresh()), 'บันทึกแล้ว');
    }

    public function status(Request $request, int $campaign): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([PartnerCampaign::STATUS_ACTIVE, PartnerCampaign::STATUS_PAUSED])],
        ]);

        $model = $this->campaigns->setStatus(PartnerCampaign::findOrFail($campaign), $data['status'], $request->user());

        return $this->success(
            $this->campaigns->adminRow($model),
            $data['status'] === PartnerCampaign::STATUS_PAUSED ? 'หยุดแคมเปญแล้ว — คลิก/ใบจองใหม่ไม่ได้โบนัส' : 'เปิดแคมเปญอีกครั้งแล้ว',
        );
    }

    public function destroy(Request $request, int $campaign): JsonResponse
    {
        try {
            $this->campaigns->delete(PartnerCampaign::findOrFail($campaign), $request->user());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(null, 'ลบแคมเปญแล้ว');
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'partner_kind' => ['nullable', Rule::in([Partner::KIND_PARTNER, Partner::KIND_CREATOR])],
            'partner_ids' => ['nullable', 'array', 'max:200'],
            'partner_ids.*' => ['integer', 'exists:partners,id'],
            'trip_ids' => ['nullable', 'array', 'max:200'],
            'trip_ids.*' => ['integer', 'exists:trips,id'],
            'click_multiplier' => ['nullable', 'numeric', 'min:1', 'max:10'],
            'booking_bonus' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'budget' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
        ];
    }
}
