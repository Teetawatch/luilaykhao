<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\StaffBriefService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** บรีฟสตาฟของรอบ — เฉพาะทีมที่ยังรับผิดชอบรอบกับแอดมิน (มีข้อมูลสุขภาพลูกค้า) */
class StaffBriefController extends Controller
{
    use ApiResponse;

    public function __construct(private StaffBriefService $briefs) {}

    public function show(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::findOrFail($id);

        if (! $this->canView($request->user(), $schedule)) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        if (! $this->briefs->isOpen($schedule)) {
            return $this->error('บรีฟเปิดดูได้ตั้งแต่ '.StaffBriefService::OPEN_DAYS_BEFORE.' วันก่อนเดินทางจนถึงวันกลับ', 422);
        }

        return $this->success($this->briefs->build($schedule, $request->user()));
    }

    private function canView(User $user, TripSchedule $schedule): bool
    {
        return $user->hasAnyRole(['admin', 'operator'])
            || ($user->hasRole('staff') && $schedule->activeStaff()->whereKey($user->id)->exists());
    }
}
