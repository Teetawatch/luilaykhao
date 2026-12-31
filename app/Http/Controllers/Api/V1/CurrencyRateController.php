<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TripSchedule;
use App\Services\CurrencyService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** อัตราแลกเปลี่ยนแนะนำ + สกุลเงินของประเทศที่รอบนั้นไป */
class CurrencyRateController extends Controller
{
    use ApiResponse;

    public function index(Request $request, CurrencyService $currency): JsonResponse
    {
        $data = $request->validate(['schedule_id' => ['nullable', 'integer']]);
        $trip = isset($data['schedule_id'])
            ? TripSchedule::with('trip:id,country_code')->find($data['schedule_id'])?->trip
            : null;

        return $this->success($currency->payload($trip?->country_code));
    }
}
