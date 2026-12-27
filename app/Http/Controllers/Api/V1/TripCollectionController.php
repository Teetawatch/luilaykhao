<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Models\TripCollection;
use App\Support\TranslationStore;
use App\Support\TripListCache;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * คอลเลกชันทริปพิเศษ (เคาท์ดาวน์ สงกรานต์ …) — แอดมินจัดชุด แอปแสดงบนหน้าแรก
 * ทริปในชุดดึงผ่าน GET trips?collection={slug}
 */
class TripCollectionController extends Controller
{
    use ApiResponse;

    /** ชุดที่เปิดอยู่วันนี้และมีทริปขายอยู่จริง — ชุดว่างไม่ส่ง ลูกค้าจะได้ไม่เจอหน้าเปล่า */
    public function index(Request $request): JsonResponse
    {
        return TripListCache::respond('collections', $request, function () {
            $collections = TripCollection::live()
                ->with(['trips' => fn ($q) => $q->where('status', 'active')->orderByDesc('is_featured')->orderBy('trips.id')])
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->filter(fn (TripCollection $c) => $c->trips->isNotEmpty())
                ->values();
            app(TranslationStore::class)->primeTree($collections);

            return $this->success($collections->map(fn (TripCollection $c) => [
                'id' => $c->id,
                'slug' => $c->slug,
                'name' => $c->tr('name'),
                'subtitle' => $c->tr('subtitle'),
                // ไม่ได้ใส่รูปชุด = ใช้รูปของทริปแรกในชุด
                'image_url' => $c->image_url ?: $c->trips
                    ->map(fn (Trip $t) => $t->cardImageUrl() ?: ($t->thumbnail_image ?: $t->cover_image))
                    ->first(fn ($url) => filled($url)),
                'ends_on' => $c->ends_on?->toDateString(),
                'trips_count' => $c->trips->count(),
            ])->all());
        });
    }

    public function adminIndex(): JsonResponse
    {
        return $this->success(
            TripCollection::with('trips:id,title,status')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (TripCollection $c) => $this->present($c)),
        );
    }

    /** ทริปทั้งหมดไว้ให้แอดมินติ๊กเข้าชุด — ทริปที่ปิดขายอยู่ก็เตรียมใส่ไว้ก่อนได้ */
    public function tripOptions(): JsonResponse
    {
        return $this->success(Trip::orderBy('title')->get(['id', 'title', 'status']));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        $collection = DB::transaction(function () use ($data) {
            $collection = TripCollection::create([
                ...collect($data)->except('trip_ids')->all(),
                'slug' => $this->slugFor($data['name']),
                'sort_order' => (TripCollection::max('sort_order') ?? -1) + 1,
            ]);
            $collection->trips()->sync($data['trip_ids'] ?? []);

            return $collection;
        });
        TripListCache::flush();

        return $this->success($this->present($collection->fresh()), 'สร้างคอลเลกชันแล้ว', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $collection = TripCollection::findOrFail($id);
        $data = $this->validated($request);

        DB::transaction(function () use ($collection, $data) {
            $collection->update(collect($data)->except('trip_ids')->all());
            if (array_key_exists('trip_ids', $data)) {
                $collection->trips()->sync($data['trip_ids'] ?? []);
            }
        });
        // แก้แค่รายชื่อทริปไม่ยิง saved ของโมเดล — ล้างแคชเองเสมอ
        TripListCache::flush();

        return $this->success($this->present($collection->fresh()), 'บันทึกคอลเลกชันแล้ว');
    }

    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer']);

        foreach (array_values($data['ids']) as $order => $id) {
            TripCollection::whereKey($id)->update(['sort_order' => $order]);
        }
        TripListCache::flush();

        return $this->success(null, 'จัดเรียงแล้ว');
    }

    public function destroy(int $id): JsonResponse
    {
        TripCollection::findOrFail($id)->delete();
        TripListCache::flush();

        return $this->success(null, 'ลบคอลเลกชันแล้ว');
    }

    private function present(TripCollection $collection): array
    {
        $collection->loadMissing('trips:id,title,status');

        return [
            'id' => $collection->id,
            'name' => $collection->name,
            'badge_label' => $collection->badge_label,
            'subtitle' => $collection->subtitle,
            'slug' => $collection->slug,
            'image_url' => $collection->image_url,
            'starts_on' => $collection->starts_on?->toDateString(),
            'ends_on' => $collection->ends_on?->toDateString(),
            'is_active' => $collection->is_active,
            'state' => $collection->state(),
            'trip_ids' => $collection->trips->pluck('id')->all(),
            'active_trips_count' => $collection->trips->where('status', 'active')->count(),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:120',
            'badge_label' => 'nullable|string|max:40',
            'subtitle' => 'nullable|string|max:255',
            'image_url' => 'nullable|string|max:2048',
            'starts_on' => 'nullable|date_format:Y-m-d',
            'ends_on' => ['nullable', 'date_format:Y-m-d', ...($request->filled('starts_on') ? ['after_or_equal:starts_on'] : [])],
            'is_active' => 'sometimes|boolean',
            'trip_ids' => 'sometimes|array',
            'trip_ids.*' => 'integer|distinct|exists:trips,id',
        ], [], [
            'name' => 'ชื่อคอลเลกชัน',
            'badge_label' => 'ป้ายบนการ์ด',
            'starts_on' => 'วันเริ่มแสดง',
            'ends_on' => 'วันสุดท้ายที่แสดง',
        ]);
    }

    /** ชื่อไทยล้วนทำ slug ไม่ได้ จึงมีส่วนสุ่มต่อท้ายเสมอ — ลูกค้าไม่เห็น ใช้กรองอย่างเดียว */
    private function slugFor(string $name): string
    {
        return trim(Str::limit(Str::slug($name), 60, '').'-'.Str::lower(Str::random(6)), '-');
    }
}
