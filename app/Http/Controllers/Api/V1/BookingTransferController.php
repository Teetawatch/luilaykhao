<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\TransferBooking;
use App\Models\TransferService;
use App\Services\TransferBookingService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "รถรับส่ง" หลังจอง (โรงแรม ↔ สถานที่ท่องเที่ยว / สนามบิน) — จ่ายผ่านยอดเพิ่มเติม
 *
 * คนจองและเพื่อนที่อยู่ในใบจองสั่งได้ เหมือนเช่าอุปกรณ์เพิ่ม
 */
class BookingTransferController extends Controller
{
    use ApiResponse;

    public function __construct(private TransferBookingService $transfers) {}

    /** ใบจองของฉันที่สั่งรถรับส่งได้ / มีรถรับส่งค้างอยู่ — หน้า "บริการรถตู้" */
    public function mine(Request $request): JsonResponse
    {
        return $this->success($this->transfers->tripsFor($request->user()));
    }

    public function show(Request $request, string $ref): JsonResponse
    {
        $booking = $this->booking($request, $ref);
        if (! $booking) {
            return $this->error('ไม่พบการจองนี้', 404);
        }

        return $this->success($this->transfers->overview($booking));
    }

    public function store(Request $request, string $ref): JsonResponse
    {
        $validated = $request->validate([
            'transfer_service_id' => ['required', 'integer'],
            'direction' => ['required', Rule::in(TransferService::DIRECTIONS)],
            'service_date' => ['required', 'date_format:Y-m-d'],
            'pickup_time' => ['nullable', 'string', 'max:5'],
            'flight_number' => ['nullable', 'string', 'max:12'],
            'flight_time' => ['nullable', 'string', 'max:5'],
            'place_name' => ['required', 'string', 'max:255'],
            'place_address' => ['nullable', 'string', 'max:255'],
            'place_lat' => ['required', 'numeric', 'between:-90,90'],
            'place_lng' => ['required', 'numeric', 'between:-180,180'],
            'passengers' => ['required', 'integer', 'min:1', 'max:60'],
            'luggage' => ['nullable', 'integer', 'min:0', 'max:60'],
            'vehicle_key' => ['required', 'string', 'max:40'],
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_phone' => ['required', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'place_name.required' => 'เลือกโรงแรมหรือที่พักก่อน',
            'place_lat.required' => 'ปักหมุดที่พักก่อน',
            'contact_phone.required' => 'กรอกเบอร์ที่คนขับโทรหาได้',
        ]);

        $booking = $this->booking($request, $ref);
        if (! $booking) {
            return $this->error('ไม่พบการจองนี้', 404);
        }

        try {
            $order = $this->transfers->place($booking, $request->user(), $validated);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->payload($booking, $order), 'เพิ่มรถรับส่งแล้ว ชำระเงินเพื่อยืนยันรายการ', 201);
    }

    public function cancel(Request $request, string $ref, int $orderId): JsonResponse
    {
        $booking = $this->booking($request, $ref);
        $order = $booking
            ? TransferBooking::where('booking_id', $booking->id)->whereKey($orderId)->first()
            : null;

        if (! $order) {
            return $this->error('ไม่พบรายการรถรับส่งนี้', 404);
        }

        try {
            $order = $this->transfers->cancel($order);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->payload($booking, $order), 'ยกเลิกรถรับส่งแล้ว');
    }

    /** @return array<string, mixed> */
    private function payload(Booking $booking, TransferBooking $order): array
    {
        $booking = $booking->fresh(['seats', 'schedule.trip', 'passengers', 'installmentPayments']);

        return [
            'order' => $this->transfers->present($order->loadMissing('service')),
            'overview' => $this->transfers->overview($booking),
            'booking' => new BookingResource($booking),
        ];
    }

    private function booking(Request $request, string $ref): ?Booking
    {
        $booking = Booking::where('booking_ref', $ref)
            ->with(['schedule.trip.transferServices', 'installmentPayments'])
            ->first();

        return $booking && $booking->isAccessibleByUser($request->user()->id) ? $booking : null;
    }
}
