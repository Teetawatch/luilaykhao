<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\NationalPark;
use App\Support\ThaiProvinces;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * รายชื่ออุทยานในสมุดตรา — แอดมินเห็นแค่จำนวนคนที่เก็บ ไม่เห็นรูปของลูกค้า
 */
class AdminNationalParkController extends Controller
{
    use ApiResponse;

    public function index(): JsonResponse
    {
        $parks = NationalPark::withCount('stamps')->orderBy('code')->get();

        return $this->success([
            'parks' => $parks->map(fn (NationalPark $park) => $this->present($park))->all(),
            'kinds' => NationalPark::KINDS,
            'provinces' => collect(ThaiProvinces::ALL)
                ->map(fn (array $p, string $key) => ['key' => $key, 'label' => $p[0]])
                ->sortBy('label')->values()->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $park = NationalPark::create($this->validated($request));

        return $this->success($this->present($park->fresh()->loadCount('stamps')), 'เพิ่มอุทยานแล้ว', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $park = NationalPark::findOrFail($id);
        $park->update($this->validated($request, $park));

        return $this->success($this->present($park->loadCount('stamps')), 'บันทึกแล้ว');
    }

    public function destroy(int $id): JsonResponse
    {
        $park = NationalPark::withCount('stamps')->findOrFail($id);
        if ($park->stamps_count > 0) {
            return $this->error('มีลูกค้าเก็บตราของอุทยานนี้แล้ว ลบไม่ได้ ใช้ "ปิด" แทน ตราที่เก็บไว้จะยังอยู่', 422);
        }
        $park->delete();

        return $this->success(null, 'ลบอุทยานแล้ว');
    }

    private function present(NationalPark $park): array
    {
        return [
            'id' => $park->id,
            'code' => $park->code,
            'name' => $park->name,
            'kind' => $park->kind,
            'provinces' => $park->provinces ?? [],
            'province_labels' => array_map(fn (string $k) => ThaiProvinces::ALL[$k][0] ?? $k, $park->provinces ?? []),
            'aliases' => $park->aliases ?? [],
            'is_active' => $park->is_active,
            'stamps_count' => (int) $park->stamps_count,
        ];
    }

    private function validated(Request $request, ?NationalPark $park = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:12', Rule::unique('national_parks', 'code')->ignore($park?->id)],
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(NationalPark::KINDS))],
            'provinces' => ['required', 'array', 'min:1', 'max:6'],
            'provinces.*' => ['string', 'distinct', Rule::in(array_keys(ThaiProvinces::ALL))],
            'aliases' => ['sometimes', 'array', 'max:10'],
            'aliases.*' => ['string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ], [], [
            'code' => 'รหัสอุทยาน',
            'name' => 'ชื่ออุทยาน',
            'kind' => 'ประเภท',
            'provinces' => 'จังหวัด',
            'aliases' => 'ชื่ออื่น',
        ]);
    }
}
