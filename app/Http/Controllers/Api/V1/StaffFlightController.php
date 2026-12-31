<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\FlightStatusRequest;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\FlightStatusService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** สตาฟที่อยู่สนามบินแจ้งดีเลย์/เกตให้ทั้งรอบ */
class StaffFlightController extends Controller
{
    use ApiResponse;

    public function __construct(private FlightStatusService $flights) {}

    public function show(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);

        return $this->allowed($request->user(), $schedule)
            ? $this->success($this->flights->panel($schedule))
            : $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
    }

    public function update(FlightStatusRequest $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);

        if (! $this->allowed($request->user(), $schedule)) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        try {
            $this->flights->update($schedule, $request->validated('leg_id'), $request->status(), $request->user(), $request->boolean('notify', true));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->flights->panel($schedule), 'แจ้งเที่ยวบินแล้ว');
    }

    private function allowed(User $user, TripSchedule $schedule): bool
    {
        return $user->hasAnyRole(['admin', 'operator'])
            || ($user->hasRole('staff') && $schedule->activeStaff()->whereKey($user->id)->exists());
    }
}
