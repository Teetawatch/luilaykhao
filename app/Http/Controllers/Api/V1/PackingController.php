<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TripSchedule;
use App\Services\RentalPickListService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ใบเตรียมของสำหรับคนจัดของ (บทบาทเสริม `packer`) — เปิดในแอปได้โดยไม่ต้องเข้าหลังบ้าน
 *
 * ตัวเลขชุดเดียวกับหน้า "อุปกรณ์เช่าที่ต้องเตรียม" ของแอดมิน (RentalPickListService)
 * ต่างกันแค่ตัดราคา รายได้ และเบอร์โทรลูกค้าออก — คนจัดของต้องรู้แค่ว่าของใคร กี่ชิ้น
 */
class PackingController extends Controller
{
    use ApiResponse;

    public function __construct(private RentalPickListService $pickList) {}

    /**
     * `?scope=upcoming` (ตั้งต้น) รอบที่ยังไม่ออกทั้งหมด · `?scope=past&page=N`
     * รอบที่ออกไปแล้ว ล่าสุดก่อน ทีละ 20 รอบ
     */
    public function schedules(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'scope' => ['nullable', 'in:upcoming,past'],
            'page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        return $this->success($this->pickList->packerSchedules(
            $validated['scope'] ?? 'upcoming',
            (int) ($validated['page'] ?? 1),
        ));
    }

    public function show(int $scheduleId): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($scheduleId);

        return $this->success($this->pickList->forPacker($schedule));
    }
}
