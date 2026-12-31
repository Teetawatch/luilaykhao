<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TripScheduleResource;
use App\Models\Trip;
use App\Services\PrivateTourService;
use App\Services\TripOptionService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ทัวร์ส่วนตัว — ดูคิวว่างของวัน (ไม่ต้องล็อกอิน) และกันคิวเพื่อไปหน้าจอง (ล็อกอิน)
 */
class PrivateTourController extends Controller
{
    use ApiResponse;

    public function __construct(private PrivateTourService $privateTours) {}

    public function availability(string $slug, Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $trip = Trip::where('slug', $slug)->where('status', 'active')->firstOrFail();

        if (! $trip->offersPrivateTour()) {
            return $this->error(__('ทริปนี้ยังไม่เปิดจองแบบส่วนตัว'), 422);
        }

        return $this->success($this->privateTours->availability($trip, $data['date']));
    }

    public function hold(string $slug, Request $request): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'people' => ['required', 'integer', 'min:1', 'max:60'],
        ]);
        $trip = Trip::where('slug', $slug)->firstOrFail();

        try {
            $schedule = $this->privateTours->hold(
                $request->user(),
                $trip,
                $data['date'],
                $data['time'],
                (int) $data['people'],
            );
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        $schedule->load(['vehicle', 'pickupPoints', 'vehicleOptions']);
        app(TripOptionService::class)->attach([$schedule]);

        return $this->success(new TripScheduleResource($schedule), __('กันคิวทัวร์ส่วนตัวไว้ให้ :minutes นาที', [
            'minutes' => PrivateTourService::HOLD_MINUTES,
        ]));
    }
}
