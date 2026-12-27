<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BoardingAllowance;
use App\Models\Booking;
use App\Models\OnsiteBookingPayment;
use App\Services\BoardingPaymentService;
use App\Support\MediaDisk;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "ค้างชำระก่อนขึ้นรถ" (หลังบ้าน) — ใบที่ยังค้างของรอบที่ใกล้ออก คำขออนุญาตจากสตาฟ
 * และเงินที่สตาฟรับหน้างานเข้าใบจอง
 */
class AdminBoardingPaymentController extends Controller
{
    use ApiResponse;

    /** รายการรับเงินหน้างานที่แสดง — พอให้การเงินไล่ตรวจของทริปที่เพิ่งจบ */
    private const PAYMENTS_DAYS = 45;

    public function __construct(private BoardingPaymentService $boarding) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:60']]);
        $days = (int) ($validated['days'] ?? 14);

        $rows = $this->boarding->owingBookings($days)
            ->map(fn (Booking $b) => $this->boarding->presentBooking($b))
            ->values();

        $payments = OnsiteBookingPayment::with(['booking.passengers', 'booking.user', 'collectedBy', 'voidedBy', 'schedule.trip:id,title'])
            ->where('collected_at', '>=', now()->subDays(self::PAYMENTS_DAYS))
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return $this->success([
            'days' => $days,
            'summary' => [
                'bookings' => $rows->count(),
                'due' => round((float) $rows->sum('boarding.due'), 2),
                'waiting' => $rows->filter(fn ($r) => $this->isWaiting($r))->count(),
                'allowed' => $rows->filter(fn ($r) => $r['boarding']['allowance'] !== null)->count(),
            ],
            'bookings' => $rows->all(),
            'payments' => $payments->map(fn (OnsiteBookingPayment $p) => [
                ...$this->boarding->presentPayment($p),
                'trip_title' => $p->schedule?->trip?->title,
                'departure_date' => $p->schedule?->departure_date?->toDateString(),
                'slip_url' => $p->slip_path ? MediaDisk::slipUrl($p->slip_path) : null,
            ])->all(),
            'can_void' => $request->user()->hasAnyRole(['admin', 'finance']),
        ]);
    }

    /** ตัวเลขบนเมนู — คำขอที่สตาฟยืนรอคำตอบอยู่ข้างรถ */
    public function summary(): JsonResponse
    {
        $from = now('Asia/Bangkok')->subDay()->toDateString();

        $waiting = BoardingAllowance::with('booking')
            ->where('status', BoardingAllowance::STATUS_REQUESTED)
            ->whereHas('schedule', fn ($q) => $q->whereDate('departure_date', '>=', $from))
            ->get()
            ->filter(fn (BoardingAllowance $a) => $a->booking
                && (int) $a->schedule_id === (int) $a->booking->schedule_id
                && $this->boarding->blocks($a->booking))
            ->count();

        return $this->success(['attention' => $waiting]);
    }

    public function show(string $ref): JsonResponse
    {
        return $this->success($this->boarding->presentBooking($this->booking($ref)));
    }

    public function decide(Request $request, string $ref): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:allow,deny'],
            'reason' => ['nullable', 'string', 'max:300'],
        ]);
        $booking = $this->booking($ref);

        try {
            $this->boarding->decide($booking, $request->user(), $validated['decision'] === 'allow', $validated['reason'] ?? null);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            $this->boarding->presentBooking($this->booking($ref)),
            $validated['decision'] === 'allow' ? 'อนุญาตให้ขึ้นรถแล้ว' : 'แจ้งสตาฟว่ายังไม่อนุญาตแล้ว',
        );
    }

    public function revoke(Request $request, string $ref): JsonResponse
    {
        try {
            $this->boarding->revoke($this->booking($ref), $request->user());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->boarding->presentBooking($this->booking($ref)), 'ยกเลิกการอนุญาตแล้ว');
    }

    public function void(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);
        $payment = OnsiteBookingPayment::findOrFail($id);

        try {
            $payment = $this->boarding->void($payment, $request->user(), $validated['reason']);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            $this->boarding->presentPayment($payment->load(['booking.passengers', 'booking.user', 'collectedBy', 'voidedBy'])),
            'ยกเลิกรายการรับเงินแล้ว ยอดค้างกลับมาที่ใบจอง',
        );
    }

    private function booking(string $ref): Booking
    {
        return Booking::where('booking_ref', $ref)
            ->with([
                ...BoardingPaymentService::relations(),
                'schedule.trip', 'user', 'passengers',
                'boardingAllowances.requestedBy', 'boardingAllowances.decidedBy',
            ])
            ->firstOrFail();
    }

    /** @param  array<string, mixed>  $row */
    private function isWaiting(array $row): bool
    {
        return $row['boarding']['blocked']
            && ($row['boarding']['request']['status'] ?? null) === BoardingAllowance::STATUS_REQUESTED;
    }
}
