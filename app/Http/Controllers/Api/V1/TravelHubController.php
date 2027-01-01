<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\OnlineCheckInService;
use App\Services\TravelHubService;
use App\Services\TravelReadinessService;
use App\Services\TravelWalletService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** หน้า "เอกสารและเที่ยวบิน" ของลูกค้า — เจ้าของใบจองและเพื่อนที่ผูกกับใบจองแล้ว */
class TravelHubController extends Controller
{
    use ApiResponse;

    public function __construct(
        private TravelHubService $hub,
        private TravelReadinessService $readiness,
        private TravelWalletService $wallet,
        private OnlineCheckInService $checkIn,
    ) {}

    public function show(Request $request, string $ref): JsonResponse
    {
        $booking = $this->resolve($request, $ref);

        return $booking instanceof JsonResponse
            ? $booking
            : $this->success($this->hub->payload($booking, $request->user()));
    }

    /** ลูกค้าบอกว่าเรื่องนี้เรียบร้อยแล้ว (วีซ่า ประกันที่ซื้อเอง บัตรขาเข้า เช็กอินออนไลน์) */
    public function confirm(Request $request, string $ref): JsonResponse
    {
        $booking = $this->resolve($request, $ref);
        if ($booking instanceof JsonResponse) {
            return $booking;
        }

        $data = $request->validate([
            'passenger_id' => ['required', 'integer'],
            'item' => ['required', Rule::in([...TravelReadinessService::CUSTOMER_ITEMS, ...array_keys(OnlineCheckInService::ITEMS)])],
            'done' => ['required', 'boolean'],
        ]);

        $passenger = $this->wallet->visiblePassengers($booking, $request->user())
            ->firstWhere('id', (int) $data['passenger_id']);
        if (! $passenger) {
            return $this->error('คุณไม่มีสิทธิ์แก้ข้อมูลของผู้เดินทางคนนี้', 403);
        }

        try {
            $service = isset(OnlineCheckInService::ITEMS[$data['item']]) ? $this->checkIn : $this->readiness;
            $service->confirm($booking, $passenger, $data['item'], (bool) $data['done'], $request->user());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->hub->payload($booking, $request->user()), 'บันทึกแล้ว');
    }

    private function resolve(Request $request, string $ref): Booking|JsonResponse
    {
        $booking = Booking::with(['schedule.trip', 'passengers'])->where('booking_ref', $ref)->firstOrFail();

        if (! $booking->isAccessibleByUser($request->user()->id)) {
            return $this->error('คุณไม่มีสิทธิ์ดูการจองนี้', 403);
        }

        if (! $this->hub->available($booking)) {
            return $this->error('ใบจองนี้ยังไม่มีเอกสารเดินทาง', 422);
        }

        return $booking;
    }
}
