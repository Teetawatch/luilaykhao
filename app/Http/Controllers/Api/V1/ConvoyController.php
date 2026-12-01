<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TripSchedule;
use App\Services\ConvoyService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * การ์ดขบวนรถ — ใช้ร่วมกันทั้งแอดมิน (SPA) แอปลูกค้าในโหมดสตาฟ และแอปคนขับ
 * สิทธิ์ตัดสินใน ConvoyService (ดูได้: ทีมของคันไหนก็ได้ในขบวน, แก้ได้: ออฟฟิศ
 * หรือหัวหน้าทริป, ตั้งหัวหน้า: ออฟฟิศเท่านั้น)
 */
class ConvoyController extends Controller
{
    use ApiResponse;

    public function __construct(private ConvoyService $convoys) {}

    public function show(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);

        if (! $this->convoys->canView($schedule, $request->user())) {
            return $this->error('ดูการ์ดขบวนได้เฉพาะทีมงานของรถในขบวนนี้', 403);
        }

        return $this->success($this->convoys->staffCard($schedule, $request->user()));
    }

    public function order(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);

        if (! $this->convoys->canEdit($schedule, $request->user())) {
            return $this->error('จัดลำดับคันได้เฉพาะหัวหน้าทริปหรือแอดมิน', 403);
        }

        $validated = $request->validate([
            'schedule_ids' => ['required', 'array', 'min:1'],
            'schedule_ids.*' => ['integer'],
        ]);

        try {
            $this->convoys->setOrder($schedule, $validated['schedule_ids']);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->convoys->staffCard($schedule, $request->user()), 'จัดลำดับคันแล้ว');
    }

    public function lead(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);

        if (! $this->convoys->canSetLead($request->user())) {
            return $this->error('ตั้งหัวหน้าทริปได้เฉพาะแอดมิน', 403);
        }

        $validated = $request->validate([
            'user_id' => ['nullable', 'integer'],
        ]);

        try {
            $this->convoys->setLead($schedule, isset($validated['user_id']) ? (int) $validated['user_id'] : null);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            $this->convoys->staffCard($schedule, $request->user()),
            isset($validated['user_id']) ? 'ตั้งหัวหน้าทริปแล้ว' : 'ล้างหัวหน้าทริปแล้ว',
        );
    }

    public function storeStop(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);

        if (! $this->convoys->canEdit($schedule, $request->user())) {
            return $this->error('เพิ่มจุดรวมขบวนได้เฉพาะหัวหน้าทริปหรือแอดมิน', 403);
        }

        $this->convoys->createStop($schedule, $this->validateStop($request), $request->user());

        return $this->success($this->convoys->staffCard($schedule, $request->user()), 'เพิ่มจุดรวมขบวนแล้ว', 201);
    }

    public function updateStop(Request $request, int $id, int $stopId): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);

        if (! $this->convoys->canEdit($schedule, $request->user())) {
            return $this->error('แก้จุดรวมขบวนได้เฉพาะหัวหน้าทริปหรือแอดมิน', 403);
        }

        $stop = $this->convoys->findStop($schedule, $stopId);
        if (! $stop) {
            return $this->error('ไม่พบจุดรวมขบวนนี้', 404);
        }

        $stop->update($this->validateStop($request));

        return $this->success($this->convoys->staffCard($schedule, $request->user()), 'แก้จุดรวมขบวนแล้ว');
    }

    public function destroyStop(Request $request, int $id, int $stopId): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);

        if (! $this->convoys->canEdit($schedule, $request->user())) {
            return $this->error('ลบจุดรวมขบวนได้เฉพาะหัวหน้าทริปหรือแอดมิน', 403);
        }

        $stop = $this->convoys->findStop($schedule, $stopId);
        if (! $stop) {
            return $this->error('ไม่พบจุดรวมขบวนนี้', 404);
        }

        $stop->delete();

        return $this->success($this->convoys->staffCard($schedule, $request->user()), 'ลบจุดรวมขบวนแล้ว');
    }

    private function validateStop(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'time' => ['nullable', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'stop_date' => ['nullable', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:255'],
            'map_url' => ['nullable', 'url', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ], [
            'title.required' => 'กรุณาใส่ชื่อจุดรวมขบวน',
            'time.regex' => 'เวลาต้องเป็นรูปแบบ 08:30',
            'map_url.url' => 'ลิงก์แผนที่ไม่ถูกต้อง',
        ]);

        return [
            'title' => trim($validated['title']),
            'time' => $validated['time'] ?? null,
            'stop_date' => $validated['stop_date'] ?? null,
            'note' => isset($validated['note']) ? trim($validated['note']) : null,
            'map_url' => $validated['map_url'] ?? null,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
        ];
    }
}
