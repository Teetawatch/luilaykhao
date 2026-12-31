<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\PickupRunNeedsConfirmation;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\OnsiteBookingPayment;
use App\Models\ScheduleExpense;
use App\Models\ScheduleStaffAssignment;
use App\Models\StaffReview;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\VehicleShareStop;
use App\Services\BoardingPaymentService;
use App\Services\ConvoyRoomService;
use App\Services\ConvoyService;
use App\Services\CurrencyService;
use App\Services\Maps\VehicleEtaService;
use App\Services\OutstandingPaymentService;
use App\Services\PickupArrivalPromptService;
use App\Services\PickupArrivalService;
use App\Services\PickupRunService;
use App\Services\PickupWaitService;
use App\Services\RentalHandoutService;
use App\Services\ScheduleFinanceService;
use App\Services\ScheduleLedgerService;
use App\Services\SchedulePhotoService;
use App\Services\StaffDropoutService;
use App\Services\StaffFeeService;
use App\Services\StaffIntroService;
use App\Services\StaffPermitService;
use App\Services\StaffTodoService;
use App\Services\VehicleLocationService;
use App\Support\ClientRequest;
use App\Support\MediaDisk;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    use ApiResponse;

    public function __construct(
        private OutstandingPaymentService $outstandingPaymentService,
        private BoardingPaymentService $boardingPayments,
        private RentalHandoutService $rentalHandoutService,
        private ScheduleLedgerService $ledgerService,
        private ScheduleFinanceService $financeService,
        private PickupArrivalService $pickupArrivals,
        private VehicleLocationService $vehicleLocations,
        private StaffIntroService $intros,
        private SchedulePhotoService $schedulePhotos,
        private StaffPermitService $staffPermits,
        private StaffFeeService $staffFees,
        private ConvoyService $convoys,
        private StaffTodoService $todos,
        private PickupRunService $pickupRuns,
    ) {}

    /** @return array{position: int, total: int, role: ?string, unread: int}|null */
    private function convoyBadge(TripSchedule $schedule, ?User $viewer = null): ?array
    {
        $card = $this->convoys->customerCard($schedule);
        if (! $card) {
            return null;
        }

        // ข้อความใหม่ในห้องสตาฟของขบวน — ป้ายแดงบนแถว "การ์ดขบวน" (เฉพาะรอบที่ยังไม่จบ)
        $unread = 0;
        $ended = ($schedule->return_date ?? $schedule->departure_date)?->toDateString() < now('Asia/Bangkok')->toDateString();
        if ($viewer && ! $ended) {
            $unread = app(ConvoyRoomService::class)->unreadCount($schedule, $viewer);
        }

        return [
            'position' => $card['position'],
            'total' => $card['total'],
            'role' => $card['role'],
            'unread' => $unread,
        ];
    }

    public function mySchedules(Request $request): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        $userId = $request->user()->id;

        $schedules = TripSchedule::with(['trip.permitForm', 'vehicle', 'pickupPoints'])
            ->withCount('photos')
            ->whereHas('activeStaff', fn ($q) => $q->where('users.id', $userId))
            ->orderBy('departure_date')
            ->get();

        // รอบที่จบแล้ว (ถูกปลดไปแล้ว) แต่ยังอยู่ในกรอบอัปรูป — หายไปจากรายการงานตั้งแต่
        // ตีสี่ของวันหลังกลับ ทั้งที่สตาฟมักคัดรูปตอนถึงบ้าน แอปจึงต้องมีทางกลับมาอัปต่อ
        $photoRounds = TripSchedule::with('trip:id,title')
            ->withCount('photos')
            ->whereHas('releasedStaff', fn ($q) => $q->where('users.id', $userId))
            ->whereDate('departure_date', '>=', now()->subDays(60)->toDateString())
            ->orderByDesc('departure_date')
            ->get()
            ->filter(fn (TripSchedule $s) => $this->schedulePhotos->staffWindowOpen($s))
            ->values();

        $summary = StaffReview::where('staff_user_id', $userId)
            ->selectRaw('COUNT(*) as total_reviews, AVG(rating) as avg_rating')
            ->first();

        $today = now()->toDateString();

        // แถวมอบหมายของตัวเอง — สถานะถอนตัว/คำขอ "ไปไม่ได้" ต่อรอบ
        $myAssignments = ScheduleStaffAssignment::where('user_id', $userId)
            ->whereNull('released_at')
            ->get()
            ->keyBy('schedule_id');
        $dropouts = app(StaffDropoutService::class);

        return $this->success([
            'summary' => [
                'total_reviews' => (int) ($summary?->total_reviews ?? 0),
                'avg_rating' => $summary?->avg_rating ? round((float) $summary->avg_rating, 2) : null,
                'total_schedules' => $schedules->count(),
                'upcoming_count' => $schedules->filter(fn ($s) => $s->departure_date?->toDateString() >= $today)->count(),
            ],
            'schedules' => $schedules->map(function ($s) use ($userId, $request, $myAssignments, $dropouts) {
                // Count individual *passengers*, not bookings — a single group
                // booking can carry multiple travelers and the staff manifest
                // needs the headcount, matching the admin manifest endpoint.
                $bookings = Booking::where('schedule_id', $s->id)
                    ->whereIn('status', ['confirmed', 'completed'])
                    ->with(['passengers:'.PickupArrivalService::PASSENGER_PICKUP_COLUMNS.',name,nickname,phone'])
                    ->get([
                        'id', 'pickup_point_id', 'checked_in', 'is_join_trip',
                        'custom_pickup_label', 'custom_pickup_lat', 'custom_pickup_lng', 'custom_pickup_note', 'custom_pickup_status',
                    ]);

                // Flatten each booking into per-passenger rows so headcount,
                // per-pickup tallies and the per-point roster are all accurate.
                $passengerRows = $bookings->flatMap(function ($b) {
                    return $b->passengers->map(fn ($p) => [
                        // Passengers can override the booking-level pickup
                        // (added 2026-05); fall back to the booking when null.
                        'pickup_point_id' => $p->pickup_point_id ?? $b->pickup_point_id,
                        // หมุดที่ปักเอง (ของคนนี้ก่อน แล้วค่อยของใบจอง) — ชนะจุดตายตัว
                        // ไม่งั้นคนที่ขึ้นรถตรงหมุดจะไปกองอยู่ใน "ไม่ระบุจุดรับ"
                        'pin' => $p->pickupPin($b),
                        'booking_id' => $b->id,
                        // รายคน — ใบจองเดียวกันขึ้นรถไม่พร้อมกันได้
                        'checked_in' => $p->checked_in_at !== null,
                        'not_going' => $p->not_going_at !== null && $p->checked_in_at === null,
                        'name' => trim((string) ($p->nickname ?: $p->name)) ?: 'ผู้โดยสาร',
                        'phone' => $p->phone,
                        // จอยทริป = ไปเจอกันเองหน้างาน ไม่ได้ขึ้นรถของรอบ
                        'is_join_trip' => (bool) $b->is_join_trip,
                    ]);
                });

                $totalConfirmed = $passengerRows->count();
                $checkedInCount = $passengerRows->where('checked_in', true)->count();
                // คนที่แจ้ง "ไปไม่ได้" ยังมีที่นั่งอยู่ในใบจอง แต่ไม่ใช่คนที่ต้องรอ —
                // ไม่หักออก หลอดเช็คอินของรอบที่มีคนไม่ไปจะไม่มีวันขึ้นว่าครบ
                $notGoingCount = $passengerRows->where('not_going', true)->count();

                // แปลงกลุ่มผู้โดยสารเป็นรายชื่อย่อ (ชื่อ/เบอร์/สถานะเช็คอิน) ให้แอป
                // กดขยายแต่ละจุดแล้วเห็นว่าใครขึ้นจุดไหนได้เลย
                $roster = fn ($rows) => $rows
                    ->map(fn ($r) => [
                        'name' => $r['name'],
                        'phone' => $r['phone'],
                        'checked_in' => $r['checked_in'],
                        'not_going' => $r['not_going'],
                        'is_join_trip' => $r['is_join_trip'],
                    ])
                    ->values();

                $pinnedRows = $passengerRows->whereNotNull('pin');
                $pointRows = $passengerRows->whereNull('pin');

                $pickupBreakdown = $s->pickupPoints
                    ->map(function ($point) use ($pointRows, $roster) {
                        $rows = $pointRows->where('pickup_point_id', $point->id);

                        return [
                            'id' => $point->id,
                            'label' => $point->pickup_location ?: $point->region_label,
                            'region_label' => $point->region_label,
                            'is_custom' => false,
                            'map_url' => $point->map_url,
                            'passenger_count' => $rows->count(),
                            'passengers' => $roster($rows),
                        ];
                    })
                    ->filter(fn ($p) => $p['passenger_count'] > 0)
                    // หมุดที่ปักเองต่อท้ายเป็น "จุด" ของมันเอง — แอปรุ่นเก่าที่ไม่รู้จัก
                    // is_custom ก็ยังแสดงเป็นแถวจุดรับปกติ แทนที่จะตกไป "ไม่ระบุจุดรับ"
                    ->concat($pinnedRows->groupBy(fn ($r) => $r['booking_id'].'-'.$r['pin']['lat'].','.$r['pin']['lng'])->map(function ($rows) use ($roster) {
                        $pin = $rows->first()['pin'];

                        return [
                            'id' => null,
                            'label' => $pin['label'] ?: 'จุดรับที่ปักหมุดเอง',
                            'region_label' => $pin['scope'] === 'passenger' ? 'ปักหมุดรายคน' : 'ลูกค้าปักหมุดเอง',
                            'is_custom' => true,
                            'map_url' => $pin['map_url'],
                            'passenger_count' => $rows->count(),
                            'passengers' => $roster($rows),
                        ];
                    })->values())
                    ->values();

                // คนที่ไม่มีจุดรับมีสองแบบ แยกกันให้ชัด: จอยทริปคือไม่มีจุดรับโดยตั้งใจ
                // ส่วน "ไม่ระบุจุดรับ" คือจองปกติแล้วข้อมูลจุดรับหาย ซึ่งต้องตามเก็บ
                $pointlessRows = $pointRows->whereNull('pickup_point_id');
                $joinTripRows = $pointlessRows->where('is_join_trip', true);
                $noPickupRows = $pointlessRows->where('is_join_trip', false);
                $noPickupCount = $noPickupRows->count();

                return [
                    'id' => $s->id,
                    'trip' => [
                        'id' => $s->trip?->id,
                        'title' => $s->trip?->title,
                        'location' => $s->trip?->location,
                        'cover_image' => $s->trip?->cover_image,
                    ],
                    'vehicle' => $s->vehicle ? [
                        'id' => $s->vehicle->id,
                        'name' => $s->vehicle->name,
                        'type' => $s->vehicle->type,
                        'license_plate' => $s->vehicle->license_plate,
                    ] : null,
                    'departure_date' => $s->departure_date?->toDateString(),
                    'departs_at' => $s->departs_at?->format('Y-m-d H:i:s'),
                    // วันที่ทีมออกจริง — การ์ดบรีฟนับ "พรุ่งนี้" จากวันนี้ ให้ตรงกับหน้าบรีฟ
                    'starts_on' => $s->crewStartsOn(),
                    // คันที่เท่าไรในขบวน (ทริปเดียวกันวันเดียวกันหลายคัน) — null = ออกคันเดียว
                    // แอปใช้โชว์ปุ่ม "การ์ดขบวน" เฉพาะรอบที่เป็นขบวน
                    'convoy' => $this->convoyBadge($s, $request->user()),
                    // ถึงเวลาที่มือถือของสตาฟควรเป็น GPS ของรถคันนี้แล้วหรือยัง และ
                    // ควรส่งถี่แค่ไหน — เซิร์ฟเวอร์ตัดสินให้ที่เดียว แอปจะได้ไม่ต้อง
                    // คิดเรื่องเวลาไทยหรือ "รับครบหรือยัง" เอง
                    'share_location_mode' => $this->vehicleLocations->autoShareMode(
                        $s,
                        null,
                        $userId,
                    ),
                    // เวลาที่แอปจะเริ่มแชร์เอง (นาฬิกาไทย) — null เมื่อรอบไม่ได้กรอกเวลา
                    // รถออก แอปจะบอกว่า "เช้าวันเดินทาง" แทนการพิมพ์เวลาที่เดาเอา
                    // ปุ่มเดียวตามจังหวะ (ออกรถ/ถึงจุดรับ/ออกจากจุดนี้/รับครบ) — null = ไม่ใช่
                    // ช่วงรับลูกค้า ใช้สวิตช์แชร์ตำแหน่งแบบเดิม
                    'pickup_run' => $this->pickupRuns->state($s),
                    'share_auto_starts_at' => $this->vehicleLocations
                        ->autoShareStartsAt($s)
                        ?->format('Y-m-d H:i:s'),
                    // เพื่อนสตาฟที่กำลังเป็น GPS ของรถคันนี้อยู่ — share_location_mode เป็น
                    // null ในกรณีนี้ แอปจะได้บอกว่า "มีคนแชร์อยู่แล้ว" แทน "ยังไม่ได้แชร์"
                    'vehicle_sharer' => $this->otherVehicleSharer($s, $userId),
                    // สตาฟคนไหนกดปิดแชร์ไปพร้อมเหตุผล — ทุกเครื่องในรอบจะได้เห็นตรงกันว่า
                    // ปิดเพราะอะไร ไม่ใช่การ์ดสีส้ม "ยังไม่ได้แชร์" บนเครื่องเพื่อน
                    'vehicle_share_stopped' => $this->vehicleShareStopped($s),
                    'return_date' => $s->return_date?->toDateString(),
                    'status' => $s->status,
                    'transport_type' => $s->transport_type,
                    'total_seats' => $s->total_seats,
                    'booked_seats' => $s->booked_seats,
                    'total_confirmed' => $totalConfirmed,
                    'checked_in_count' => $checkedInCount,
                    'not_going_count' => $notGoingCount,
                    'pickup_breakdown' => $pickupBreakdown,
                    'no_pickup_count' => $noPickupCount,
                    'no_pickup_passengers' => $roster($noPickupRows),
                    'join_trip_count' => $joinTripRows->count(),
                    'join_trip_passengers' => $roster($joinTripRows),
                    'photos_count' => (int) $s->photos_count,
                    'photo_upload_open' => $this->schedulePhotos->staffWindowOpen($s),
                    // แบบฟอร์มอุทยานของสตาฟเอง — null = รอบนี้ไม่ต้องเซ็น
                    'permit_form' => $this->staffPermits->statusFor($s, $request->user()),
                    // ถอนตัวเองได้ถึงเมื่อไร / แจ้งไปไม่ได้ไว้แล้วหรือยัง — StaffDropoutService
                    'drop' => $dropouts->infoFor($s, $myAssignments->get($s->id)),
                    // งานค้างต่อเมนู (ค้างชำระ / อุปกรณ์ / ซื้อของ / ต้องจ่าย) → วงแดงบนเมนูในแอป
                    // null = รอบจบไปแล้ว — รอบไกล: ขึ้นแค่ค้างชำระ/ต้องจ่าย, total = 0 (ดู StaffTodoService)
                    'todo' => $this->todos->forSchedule($s),
                    // น้ำดื่มที่ต้องแจกทั้งรอบ = คนละกี่ขวด × ลูกทริปที่ยังไป (ไม่นับคนที่แจ้ง
                    // ไปไม่ได้ ไม่รวมทีมงาน) — null = แอดมินยังไม่ได้ระบุน้ำดื่ม
                    'water' => $s->waterTally($totalConfirmed - $notGoingCount),
                ];
            })->values(),
            'photo_rounds' => $photoRounds->map(fn (TripSchedule $s) => [
                'id' => $s->id,
                'trip_title' => $s->trip?->title,
                'departure_date' => $s->departure_date?->toDateString(),
                'return_date' => $s->return_date?->toDateString(),
                'photos_count' => (int) $s->photos_count,
                'upload_until' => $this->schedulePhotos->staffWindowEndsOn($s),
            ])->values(),
        ]);
    }

    /**
     * ยอดค้างชำระของรอบเดินทางที่สตาฟคนนี้รับผิดชอบ
     *
     * ใช้หน้างาน: ลูกค้าผ่อนชำระบางคนลืมจ่ายงวดที่เหลือ สตาฟเปิดรายการนี้
     * แล้วให้ลูกค้าสแกน QR ที่ชี้ไปหน้า /pay/{token} บนมือถือของลูกค้าเอง
     * (สลิปอยู่ในแอปธนาคารลูกค้า สตาฟจึงไม่ควรเป็นคนแนบ)
     */
    public function outstanding(Request $request, int $scheduleId): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        $schedule = $this->assignedSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        $rows = $this->withBoarding($this->outstandingPaymentService->rows($schedule->id), $schedule->id);

        return $this->success([
            'schedule' => [
                'id' => $schedule->id,
                'trip_title' => $schedule->trip?->title,
                'departure_date' => $schedule->departure_date?->toDateString(),
            ],
            'count' => $rows->count(),
            'total_due' => round((float) $rows->sum('amount_due'), 2),
            'items' => $rows->values()->all(),
        ]);
    }

    /**
     * ใบแจกอุปกรณ์เช่าของรอบ — ยอดรวมต่อชิ้น + รายการรายการจอง พร้อมสถานะแจก/รับคืน
     */
    public function rentals(Request $request, int $scheduleId): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        $schedule = $this->assignedSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        return $this->success($this->rentalHandoutService->forSchedule($schedule));
    }

    /**
     * ติ๊ก "แจกแล้ว" / "รับคืนแล้ว" ของอุปกรณ์หนึ่งชิ้น (ติ๊กซ้ำ = ยกเลิก)
     */
    public function markRental(Request $request, int $scheduleId): JsonResponse
    {
        $validated = $request->validate([
            'booking_ref' => ['required', 'string'],
            'item_name' => ['required', 'string', 'max:255'],
            'action' => ['required', 'in:handout,return'],
            'done' => ['required', 'boolean'],
        ]);

        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        $schedule = $this->assignedSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        $booking = Booking::where('schedule_id', $schedule->id)
            ->where('booking_ref', $validated['booking_ref'])
            ->first();

        if (! $booking) {
            return $this->error('ไม่พบการจองนี้ในรอบเดินทาง', 404);
        }

        try {
            $this->rentalHandoutService->mark(
                $request->user(),
                $booking,
                $validated['item_name'],
                $validated['action'],
                $validated['done'],
            );
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            $this->rentalHandoutService->forSchedule($schedule),
            $validated['action'] === 'handout' ? 'บันทึกการแจกอุปกรณ์แล้ว' : 'บันทึกการรับคืนแล้ว',
        );
    }

    /**
     * สมุดบัญชีหน้างานของรอบ — รายรับ/รายจ่ายที่เกิดจริงระหว่างทริป + ยอดสรุป
     */
    public function ledger(Request $request, int $scheduleId): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        $schedule = $this->assignedSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        return $this->success($this->ledgerService->forSchedule($schedule, $request->user()->id));
    }

    /**
     * สตาฟบันทึกหนึ่งรายการ — ซื้ออะไร กี่บาท เมื่อไหร่ พร้อมรูปสลิป/ใบเสร็จ
     */
    public function storeLedgerEntry(Request $request, int $scheduleId): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        $schedule = $this->assignedSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        $validated = $request->validate($this->ledgerRules() + [
            'kind' => ['required', Rule::in(ScheduleExpense::KINDS)],
            'name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
            // รหัสของการกดบันทึกครั้งนี้ — ส่งซ้ำหลังเน็ตหลุดได้รายการเดิม
            'client_request_id' => ClientRequest::RULES,
        ]);

        // กติกาชุดเดียวกับฝั่งเว็บ — ปิดงบแล้วจดเพิ่มไม่ได้ และรายจ่ายก้อนใหญ่ต้องมีสลิป
        try {
            $this->financeService->assertEditable($schedule, $request->user());
            $this->financeService->assertEvidence($validated, $request->hasFile('slip'));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        try {
            $entry = $this->ledgerService->recordOnce($schedule, $request->user(), $validated, $request->file('slip'));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'entry' => $this->ledgerService->present($entry->load('creator:id,name'), $request->user()->id),
            'ledger' => $this->ledgerService->forSchedule($schedule, $request->user()->id),
        ], 'บันทึกรายการแล้ว', 201);
    }

    /**
     * แก้รายการที่ตัวเองบันทึกไว้ (พิมพ์ยอดผิด/ถ่ายสลิปใหม่) — ของคนอื่นแก้ไม่ได้
     */
    public function updateLedgerEntry(Request $request, int $scheduleId, int $entryId): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        $schedule = $this->assignedSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        $entry = $this->ownLedgerEntry($request, $schedule, $entryId);

        if (! $entry) {
            return $this->error('แก้ไขได้เฉพาะรายการที่คุณบันทึกเอง', 403);
        }

        $validated = $request->validate($this->ledgerRules() + [
            'kind' => ['sometimes', Rule::in(ScheduleExpense::KINDS)],
            'name' => ['sometimes', 'string', 'max:255'],
            'amount' => ['sometimes', 'numeric', 'min:0', 'max:9999999'],
            'remove_slip' => ['sometimes', 'boolean'],
        ]);

        $hasSlip = $request->hasFile('slip')
            || ($entry->slip_path && ! ($validated['remove_slip'] ?? false));

        try {
            $this->financeService->assertEditable($schedule, $request->user());
            $this->financeService->assertEvidence([
                'kind' => $validated['kind'] ?? $entry->kind,
                'category' => array_key_exists('category', $validated) ? $validated['category'] : $entry->category,
                'amount' => $validated['amount'] ?? $entry->amount,
            ], (bool) $hasSlip);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        try {
            $updated = $this->ledgerService->update($entry, $validated, $request->file('slip'), $request->user());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'entry' => $this->ledgerService->present($updated, $request->user()->id),
            'ledger' => $this->ledgerService->forSchedule($schedule, $request->user()->id),
        ], 'แก้ไขรายการแล้ว');
    }

    public function deleteLedgerEntry(Request $request, int $scheduleId, int $entryId): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        $schedule = $this->assignedSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        $entry = $this->ownLedgerEntry($request, $schedule, $entryId);

        if (! $entry) {
            return $this->error('ลบได้เฉพาะรายการที่คุณบันทึกเอง', 403);
        }

        try {
            $this->financeService->assertEditable($schedule, $request->user());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        $this->ledgerService->delete($entry, $request->user());

        return $this->success(
            $this->ledgerService->forSchedule($schedule, $request->user()->id),
            'ลบรายการแล้ว',
        );
    }

    /**
     * เงินที่ต้องจ่ายหน้างานของรอบ — ค่าผ่านด่าน ค่าเข้าพื้นที่ ฯลฯ ที่แอดมินตั้งไว้
     * คูณจำนวนคนของรอบมาให้แล้ว สตาฟจะได้รู้ว่าต้องเตรียมเงินส่วนไหนเท่าไร
     */
    public function fees(Request $request, int $scheduleId): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        $schedule = $this->assignedSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        return $this->success($this->staffFees->forSchedule($schedule, $request->user()));
    }

    /**
     * บันทึกว่าจ่ายรายการนี้แล้ว — ลงสมุดบัญชีหน้างานให้เลย ยกเลิกได้ผ่านการลบแถวนั้น
     */
    public function payFee(Request $request, int $scheduleId, int $templateId): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        $schedule = $this->assignedSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        $validated = $request->validate([
            // ไม่ส่ง = ใช้ยอดที่ระบบคำนวณ ส่งมา = จ่ายจริงไม่ตรง (เรตเงินกีบ คนมาไม่ครบ)
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'note' => ['nullable', 'string', 'max:1000'],
            'spent_at' => ['nullable', 'date'],
            'slip' => ['nullable', 'image', 'max:5120'],
        ]);

        try {
            $this->financeService->assertEditable($schedule, $request->user());

            $expected = collect($this->staffFees->forSchedule($schedule)['items'])->firstWhere('id', $templateId);
            $this->financeService->assertEvidence([
                'kind' => ScheduleExpense::KIND_EXPENSE,
                'category' => $expected['category'] ?? 'other',
                'amount' => $validated['amount'] ?? ($expected['amount'] ?? 0),
            ], $request->hasFile('slip'));

            $this->staffFees->pay($schedule, $templateId, $request->user(), $validated, $request->file('slip'));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            $this->staffFees->forSchedule($schedule, $request->user()),
            'บันทึกว่าจ่ายแล้ว',
            201,
        );
    }

    /** กติกาที่ใช้ร่วมกันระหว่างเพิ่มและแก้ไขรายการในสมุดบัญชี */
    private function ledgerRules(): array
    {
        return [
            'category' => ['nullable', 'string', 'max:32'],
            'note' => ['nullable', 'string', 'max:1000'],
            'spent_at' => ['nullable', 'date'],
            'slip' => ['nullable', 'image', 'max:5120'],
            ...CurrencyService::rules(),
        ];
    }

    /**
     * รายการในรอบนี้ที่ "สตาฟคนนี้" เป็นคนบันทึก — รายการของแอดมินหรือของสตาฟ
     * คนอื่นถือว่าไม่ใช่ของตัวเอง แก้/ลบไม่ได้
     */
    private function ownLedgerEntry(Request $request, TripSchedule $schedule, int $entryId): ?ScheduleExpense
    {
        return ScheduleExpense::with('creator:id,name')
            ->where('schedule_id', $schedule->id)
            ->where('created_by', $request->user()->id)
            ->find($entryId);
    }

    /**
     * ส่งลิงก์ชำระเงินซ้ำให้ลูกค้าที่ค้างชำระในรอบที่สตาฟรับผิดชอบ
     * (เผื่อลูกค้าสแกน QR ไม่ได้ หรืออยากได้ลิงก์ไว้จ่ายทีหลัง)
     */
    public function sendPaymentLink(Request $request, int $scheduleId, string $ref): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        if (! $this->assignedSchedule($request, $scheduleId)) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        $validated = $request->validate([
            'channels' => ['nullable', 'array'],
            'channels.*' => ['in:email,sms'],
        ]);

        // จำกัดให้ส่งได้เฉพาะการจองในรอบที่รับผิดชอบ — กัน staff ยิง ref ของรอบอื่น
        $booking = Booking::where('booking_ref', $ref)
            ->where('schedule_id', $scheduleId)
            ->first();

        if (! $booking) {
            return $this->error('ไม่พบการจองนี้ในรอบเดินทาง', 404);
        }

        try {
            $row = $this->outstandingPaymentService->sendLink(
                $booking,
                $validated['channels'] ?? ['email'],
            );
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($row, 'ส่งลิงก์ชำระเงินแล้ว');
    }

    /**
     * รับเงินค้างหน้างานเข้าใบจองทันที (เงินสด หรือโอนเข้าบัญชีบริษัทพร้อมรูปสลิป)
     */
    public function collectOutstanding(Request $request, int $scheduleId, string $ref): JsonResponse
    {
        [$booking, $failure] = $this->roundBooking($request, $scheduleId, $ref);
        if ($failure) {
            return $failure;
        }

        $validated = $request->validate([
            'method' => ['required', Rule::in(OnsiteBookingPayment::METHODS)],
            'amount' => ['required', 'numeric', 'min:1', 'max:9999999'],
            'slip' => ['nullable', 'required_if:method,'.OnsiteBookingPayment::METHOD_TRANSFER, 'image', 'max:8192'],
            'note' => ['nullable', 'string', 'max:300'],
            'client_request_id' => ClientRequest::RULES,
        ], [
            'slip.required_if' => 'โอนเข้าบัญชีบริษัทต้องแนบรูปสลิป',
        ]);

        $slipPath = $validated['method'] === OnsiteBookingPayment::METHOD_TRANSFER
            ? $request->file('slip')->store('slips/'.date('Y/m'), MediaDisk::slipDisk())
            : null;

        try {
            $payment = $this->boardingPayments->collect($booking, $request->user(), $validated, $slipPath);
        } catch (\Exception $e) {
            MediaDisk::discardSlip($slipPath);

            return $this->error($e->getMessage(), 422);
        }

        // คำขอซ้ำได้รายการเดิม — รูปที่เพิ่งอัปโหลดรอบนี้ไม่มีใครใช้
        if ($slipPath !== null && $payment->slip_path !== $slipPath) {
            MediaDisk::discardSlip($slipPath);
        }

        $fresh = $booking->fresh();

        return $this->success([
            'payment' => $this->boardingPayments->presentPayment($payment->load(['booking.passengers', 'booking.user', 'collectedBy', 'voidedBy'])),
            'boarding_payment' => $this->boardingPayments->status($fresh),
        ], 'บันทึกรับเงินเข้าใบจองแล้ว');
    }

    /** ขอให้แอดมินอนุญาตให้ขึ้นรถทั้งที่ยังค้าง */
    public function requestBoarding(Request $request, int $scheduleId, string $ref): JsonResponse
    {
        [$booking, $failure] = $this->roundBooking($request, $scheduleId, $ref);
        if ($failure) {
            return $failure;
        }

        $validated = $request->validate(['note' => ['nullable', 'string', 'max:300']]);

        try {
            $this->boardingPayments->requestAllowance($booking, $request->user(), $validated['note'] ?? null);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->boardingPayments->status($booking->fresh()), 'ส่งคำขอให้แอดมินแล้ว');
    }

    /** @return array{0: ?Booking, 1: ?JsonResponse} ใบจองของรอบที่สตาฟคนนี้รับผิดชอบ หรือคำตอบที่ปฏิเสธ */
    private function roundBooking(Request $request, int $scheduleId, string $ref): array
    {
        if (! $request->user()->hasRole('staff')) {
            return [null, $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403)];
        }
        if (! $this->assignedSchedule($request, $scheduleId)) {
            return [null, $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403)];
        }

        $booking = Booking::where('booking_ref', $ref)->where('schedule_id', $scheduleId)->first();

        return $booking ? [$booking, null] : [null, $this->error('ไม่พบการจองนี้ในรอบเดินทาง', 404)];
    }

    /**
     * ยอดที่ต้องจ่ายก่อนขึ้นรถของแต่ละแถว — ต่างจาก amount_due (ก้อนถัดไป) ตรงที่รวมทุกก้อน
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function withBoarding(Collection $rows, int $scheduleId): Collection
    {
        $bookings = Booking::with([
            ...BoardingPaymentService::relations(),
            'boardingAllowances.requestedBy', 'boardingAllowances.decidedBy',
        ])
            ->where('schedule_id', $scheduleId)
            ->whereIn('booking_ref', $rows->pluck('booking_ref'))
            ->get()
            ->keyBy('booking_ref');

        return $rows->map(fn (array $row) => $row + [
            'boarding_payment' => $bookings->has($row['booking_ref'])
                ? $this->boardingPayments->status($bookings[$row['booking_ref']])
                : null,
        ]);
    }

    /**
     * รอบเดินทางที่ user คนนี้ยังถูก assign อยู่ (activeStaff = ยังไม่ถูกปลด)
     */
    /**
     * จุดรับของรอบพร้อมสถานะ "รถถึงแล้ว" และจำนวนคนที่ยังรออยู่
     */
    public function pickupPoints(Request $request, int $scheduleId): JsonResponse
    {
        $schedule = $this->staffSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        return $this->success($this->pickupPayload($schedule));
    }

    /**
     * สตาฟกด "รถถึงจุดนี้แล้ว" พร้อมรูปตรงที่จอด
     *
     * รูปคือหัวใจของปุ่มนี้ ไม่ใช่ของแถม: พิกัดบอกได้แค่ว่ารถอยู่แถวนั้น รูป
     * บอกว่าจอดข้างร้านไหน ซึ่งเป็นสิ่งที่คนยืนอยู่ในลานจอดต้องการจริง ๆ
     */
    public function markPickupArrived(Request $request, int $scheduleId, int $pointId): JsonResponse
    {
        $validated = $request->validate([
            'photo' => ['nullable', 'image', 'max:8192'],
            'note' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ]);

        $schedule = $this->staffSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        $point = $schedule->pickupPoints->firstWhere('id', $pointId);

        if (! $point) {
            return $this->error('ไม่พบจุดรับนี้ในรอบเดินทาง', 404);
        }

        $result = $this->pickupArrivals->markArrived(
            $schedule,
            $point,
            $request->user(),
            $request->file('photo'),
            $validated['note'] ?? null,
            isset($validated['latitude'])
                ? [(float) $validated['latitude'], (float) $validated['longitude']]
                : null,
        );

        $this->pickupStateChanged($schedule);

        return $this->success(
            $this->pickupPayload($schedule) + ['notified' => $result['notified']],
            $result['first_time']
                ? ($result['notified'] > 0
                    ? "แจ้งลูกค้าที่รออยู่แล้ว {$result['notified']} คน"
                    : 'บันทึกแล้ว — จุดนี้ไม่มีใครรออยู่')
                : 'อัปเดตจุดจอดแล้ว',
        );
    }

    /** กดผิดจุด — ถอนคืนทั้งรูปและข้อความในห้องแชท */
    public function clearPickupArrival(Request $request, int $scheduleId, int $pointId): JsonResponse
    {
        $schedule = $this->staffSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        $point = $schedule->pickupPoints->firstWhere('id', $pointId);

        if (! $point) {
            return $this->error('ไม่พบจุดรับนี้ในรอบเดินทาง', 404);
        }

        $this->pickupArrivals->clearArrival($schedule, $point);
        $this->pickupStateChanged($schedule);

        return $this->success($this->pickupPayload($schedule), 'ยกเลิกการแจ้งถึงจุดนี้แล้ว');
    }

    /**
     * สตาฟกด "ออกรถ" หลังครบเวลารอ (PickupWaitPolicy) — คนที่ยังไม่ขึ้น = ตกรถ
     * ระบบเป็นคนบอกว่าครบเวลาแล้ว ปุ่มนี้จึงกดก่อนเวลาไม่ได้
     */
    public function departPickupPoint(Request $request, int $scheduleId, int $pointId): JsonResponse
    {
        $schedule = $this->staffSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        $point = $schedule->pickupPoints->firstWhere('id', $pointId);

        if (! $point) {
            return $this->error('ไม่พบจุดรับนี้ในรอบเดินทาง', 404);
        }

        try {
            $result = app(PickupWaitService::class)->depart($schedule, $point, $request->user());
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        }

        $this->pickupStateChanged($schedule);

        return $this->success(
            $this->pickupPayload($schedule) + $result,
            $result['missed'] > 0
                ? "ออกรถแล้ว — แจ้ง {$result['missed']} คนที่ไม่ได้ขึ้นรถแล้ว"
                : 'ออกรถแล้ว',
        );
    }

    /** จุดรับเพิ่งเปลี่ยนสถานะ — อ่านใหม่จากฐานข้อมูล แล้วบอกจอของลูกค้าว่ารถจอดหรือวิ่ง */
    private function pickupStateChanged(TripSchedule $schedule): void
    {
        $schedule->unsetRelation('pickupPoints');
        app(VehicleEtaService::class)->syncParked($schedule);
    }

    /**
     * ปุ่มเดียวตามจังหวะของสตาฟ — ออกรถ / ถึงจุดรับ / ออกจากจุดนี้ / รับครบ
     *
     * กดซ้ำ (เน็ตหลุดแล้วส่งใหม่ หรือเพื่อนสตาฟกดไปก่อน) ได้ 200 พร้อมสถานะล่าสุด
     * ส่วนเรื่องที่ต้องให้สตาฟยืนยันก่อนตอบ 409 + errors.confirm แล้วแอปส่งใหม่พร้อม confirm
     */
    public function pickupRun(Request $request, int $scheduleId): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in(PickupRunService::ACTIONS)],
            'point_id' => ['nullable', 'integer'],
            'confirm' => ['nullable', 'boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ]);

        $schedule = $this->staffSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        try {
            $message = $this->pickupRuns->perform(
                $schedule,
                $request->user(),
                $validated['action'],
                isset($validated['point_id']) ? (int) $validated['point_id'] : null,
                (bool) ($validated['confirm'] ?? false),
                isset($validated['latitude'])
                    ? [(float) $validated['latitude'], (float) $validated['longitude']]
                    : null,
            );
        } catch (PickupRunNeedsConfirmation $e) {
            return $this->error($e->getMessage(), 409, ['confirm' => $e->reason]);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        }

        $this->pickupStateChanged($schedule);

        return $this->success($this->pickupPayload($schedule), $message);
    }

    /**
     * มือถือของสตาฟที่นั่งไปกับรถ = ตำแหน่งของรถ
     *
     * ทางสาธารณะ /tracking/update มีไว้ให้กล่อง GPS ยิงเข้ามาและไม่รู้ว่าใครยิง
     * ทางนี้รู้ว่าเป็นสตาฟของรอบนั้นจริง และผูกให้เองว่าเป็นรถคันไหน — แอปไม่ต้อง
     * (และไม่ควร) เป็นคนบอกว่าตัวเองกำลังเป็นรถคันไหนอยู่
     */
    public function updateVehicleLocation(Request $request, int $scheduleId): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'speed' => ['nullable', 'numeric', 'min:0'],
            'heading' => ['nullable', 'numeric', 'between:0,360'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            'recorded_at' => ['nullable', 'date'],
            // สตาฟกดสวิตช์เองบนเครื่องนี้ = ตั้งใจจะเป็นคนส่งแทนเครื่องเดิม
            'takeover' => ['nullable', 'boolean'],
        ]);

        $schedule = $this->staffSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        $vehicle = $schedule->vehicle;

        if (! $vehicle) {
            return $this->error('รอบนี้ยังไม่ได้ผูกรถ จึงยังแชร์ตำแหน่งรถไม่ได้', 422);
        }

        if (! $this->vehicleLocations->withinSharingWindow($schedule)) {
            return $this->error('แชร์ตำแหน่งรถได้เฉพาะช่วงวันเดินทางของรอบนี้', 422);
        }

        // รอบหนึ่งมีสตาฟหลายคน แต่รถมีคันเดียว — เครื่องที่ส่งอยู่ถือสิทธิ์ไว้
        // จนกว่าจะเงียบไป (หรือจนกว่าจะมีคนกดสวิตช์เองเพื่อรับช่วงต่อ)
        $sharer = $this->vehicleLocations->currentSharerId((int) $vehicle->id);
        $takeover = (bool) ($validated['takeover'] ?? false);

        if ($sharer !== null && $sharer !== $request->user()->id && ! $takeover) {
            return $this->error('มีทีมงานอีกคนกำลังแชร์ตำแหน่งรถคันนี้อยู่', 409);
        }

        // ส่งครบทุกคนแล้ว — 422 ทำให้แอป (รุ่นเก่าด้วย) เลิกส่งเอง ไม่ตามพิกัดของสตาฟ
        // กลับบ้าน ถ้ากดสวิตช์เปิดเองแปลว่ารถยังมีงาน ให้เปิดต่อได้
        if ($this->vehicleLocations->allDropped($schedule)) {
            if (! $takeover) {
                return $this->error('ส่งครบทุกจุดแล้ว ระบบปิดแชร์ตำแหน่งรถให้แล้ว', 422);
            }

            $this->vehicleLocations->clearAllDropped($schedule);
        }

        // เพื่อนสตาฟกด "รับครบ" จากอีกเครื่อง — เครื่องที่ส่งพิกัดอยู่ต้องหยุดตาม
        if ($this->pickupRuns->closesSharing($schedule, $takeover)) {
            return $this->error('รับครบแล้ว ทีมงานปิดแชร์ตำแหน่งรถแล้ว', 422);
        }

        $location = $this->vehicleLocations->record($vehicle, $validated, $request->user()->id);

        // ลืมกด "ออกจากจุดนี้" แต่ขึ้นครบแล้วและรถวิ่งไปแล้ว — ปิดจุดให้เอง
        if ($this->pickupRuns->leaveIfDrivenAway($schedule, $request->user(), $location)) {
            $this->pickupStateChanged($schedule);
        }

        return $this->success([
            'vehicle_id' => $vehicle->id,
            'license_plate' => $vehicle->license_plate,
            'recorded_at' => $location->recorded_at->toIso8601String(),
            // เพื่อนสตาฟกด "ถึงจุดรับ" จากอีกเครื่องได้ — เครื่องที่ส่งพิกัดต้องรู้ด้วย
            'parked' => $this->pickupRuns->parkedPayload($schedule),
        ], 'อัปเดตตำแหน่งรถแล้ว');
    }

    /**
     * @return array{reason: string, reason_label: string, at: string, by: ?string}|null
     */
    private function vehicleShareStopped(TripSchedule $schedule): ?array
    {
        if (! $schedule->vehicle_id) {
            return null;
        }

        $stop = $this->vehicleLocations->stopInEffect($schedule);

        return $stop ? [
            'reason' => $stop->reason,
            'reason_label' => $stop->reasonLabel(),
            // นาฬิกาไทยตรง ๆ แบบเดียวกับ share_auto_starts_at — แอปไม่แปลงโซน
            'at' => $stop->stopped_at->copy()->timezone('Asia/Bangkok')->format('Y-m-d H:i:s'),
            'by' => $stop->user?->name,
        ] : null;
    }

    /**
     * สตาฟกดปิดแชร์ตำแหน่งรถเอง พร้อมเหตุผล — งานเตือนจะได้ไม่ตามว่า "การแชร์หลุด"
     * และหน้าแอดมินเห็นว่าใครปิด กี่โมง เพราะอะไร
     *
     * ไม่ต้องเป็นคนที่ส่งพิกัดอยู่: สตาฟคนไหนของรอบก็บอกได้ว่าถึงที่หมายแล้ว
     */
    public function stopVehicleLocation(Request $request, int $scheduleId): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', Rule::in(array_keys(VehicleShareStop::REASONS))],
        ]);

        $schedule = $this->staffSchedule($request, $scheduleId);

        if (! $schedule) {
            return $this->error('คุณไม่ได้รับผิดชอบรอบเดินทางนี้', 403);
        }

        $stop = $this->vehicleLocations->recordStop($schedule, $request->user(), $validated['reason']);

        // แอปรุ่นก่อนปิดด้วยเหตุผลนี้แทนปุ่ม "รับครบ" — ปุ่มตามจังหวะต้องจบไปด้วยกัน
        if (in_array($validated['reason'], ['arrived', 'all_aboard'], true)) {
            $this->pickupRuns->markFinished($schedule);
        }

        return $this->success([
            'reason' => $stop->reason,
            'reason_label' => $stop->reasonLabel(),
            'stopped_at' => $stop->stopped_at->toIso8601String(),
        ], 'บันทึกการปิดแชร์ตำแหน่งรถแล้ว');
    }

    /**
     * @return array<string, mixed>
     */
    private function pickupPayload(TripSchedule $schedule): array
    {
        $counts = $this->pickupArrivals->waitingCounts($schedule);
        $waits = app(PickupWaitService::class);
        $missed = $waits->missedCounts($schedule);

        $points = $schedule->pickupPoints
            ->sortBy('sort_order')
            ->map(fn ($point) => $this->pickupArrivals->present($point) + [
                'waiting_count' => $counts[(int) $point->id] ?? 0,
            ] + $waits->staffFields(
                $schedule,
                $point,
                $counts[(int) $point->id] ?? 0,
                $missed[(int) $point->id] ?? 0,
            ))
            ->values()
            ->all();

        $vehicle = $schedule->vehicle;

        return [
            'schedule' => [
                'id' => $schedule->id,
                'trip_title' => $schedule->trip?->title,
                'departure_date' => $schedule->departure_date?->toDateString(),
            ],
            'vehicle' => $vehicle ? [
                'id' => $vehicle->id,
                'name' => $vehicle->name,
                'license_plate' => $vehicle->license_plate,
                'color' => $vehicle->color,
            ] : null,
            'can_share_location' => $vehicle !== null
                && $this->vehicleLocations->withinSharingWindow($schedule),
            'points' => $points,
            // แอปเด้งถาม "รถถึงแล้วหรือยัง" ที่จุดนี้ — ปิดเองไม่ได้จนกว่าจะตอบ
            'arrival_prompt' => app(PickupArrivalPromptService::class)->promptFor($schedule, $counts),
            'pickup_run' => $this->pickupRuns->state($schedule),
        ];
    }

    /** รอบที่สตาฟคนนี้รับผิดชอบ พร้อมของที่หน้าจุดรับต้องใช้ */
    private function staffSchedule(Request $request, int $scheduleId): ?TripSchedule
    {
        if (! $request->user()->hasRole('staff')) {
            return null;
        }

        return TripSchedule::with(['trip', 'vehicle', 'pickupPoints'])
            ->whereKey($scheduleId)
            ->whereHas('activeStaff', fn ($q) => $q->where('users.id', $request->user()->id))
            ->first();
    }

    private function assignedSchedule(Request $request, int $scheduleId): ?TripSchedule
    {
        return TripSchedule::with('trip')
            ->whereKey($scheduleId)
            ->whereHas('activeStaff', fn ($q) => $q->where('users.id', $request->user()->id))
            ->first();
    }

    /**
     * โปรไฟล์แนะนำตัวที่ลูกทริปเห็นในห้องแชทของรอบ + ตัวอย่างการ์ดจริง
     */
    public function profile(Request $request): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        return $this->success($this->profilePayload($request->user()));
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        $validated = $request->validate([
            'nickname' => ['nullable', 'string', 'max:50'],
            'staff_bio' => ['nullable', 'string', 'max:'.StaffIntroService::BIO_MAX],
            'staff_trails' => ['nullable', 'array', 'max:'.StaffIntroService::TRAILS_MAX],
            'staff_trails.*' => ['nullable', 'string', 'max:'.StaffIntroService::ITEM_MAX],
            'staff_skills' => ['nullable', 'array', 'max:'.StaffIntroService::SKILLS_MAX],
            'staff_skills.*' => ['nullable', 'string', 'max:'.StaffIntroService::ITEM_MAX],
        ]);

        $user->forceFill([
            'nickname' => trim((string) ($validated['nickname'] ?? '')) ?: null,
            'staff_bio' => $this->intros->cleanBio($validated['staff_bio'] ?? null),
            'staff_trails' => $this->intros->cleanList($validated['staff_trails'] ?? [], StaffIntroService::TRAILS_MAX) ?: null,
            'staff_skills' => $this->intros->cleanList($validated['staff_skills'] ?? [], StaffIntroService::SKILLS_MAX) ?: null,
        ])->save();

        // ห้องของรอบที่กำลังจะไปเห็นข้อมูลใหม่ทันที ไม่ต้องรอแอดมินมอบหมายใหม่
        $this->intros->refreshUpcomingIntros($user);

        return $this->success($this->profilePayload($user->fresh()), 'บันทึกโปรไฟล์ทีมงานแล้ว');
    }

    /**
     * เพื่อนสตาฟที่ถือสิทธิ์เป็น "รถคันนี้" อยู่ตอนนี้ — null ถ้าไม่มีใคร หรือคนนั้นคือเราเอง
     *
     * @return array{id: int, name: string}|null
     */
    private function otherVehicleSharer(TripSchedule $schedule, int $userId): ?array
    {
        if (! $schedule->vehicle_id
            || ! $this->vehicleLocations->withinSharingWindow($schedule)) {
            return null;
        }

        $sharerId = $this->vehicleLocations->currentSharerId((int) $schedule->vehicle_id);

        if ($sharerId === null || $sharerId === $userId) {
            return null;
        }

        $name = User::whereKey($sharerId)->value('name');

        return $name === null ? null : ['id' => $sharerId, 'name' => (string) $name];
    }

    private function profilePayload(User $user): array
    {
        return [
            'nickname' => $user->nickname,
            'phone' => $user->phone,
            'avatar_url' => $user->avatar_url,
            'staff_bio' => $user->staff_bio,
            'staff_trails' => $user->staff_trails ?? [],
            'staff_skills' => $user->staff_skills ?? [],
            'limits' => [
                'bio' => StaffIntroService::BIO_MAX,
                'trails' => StaffIntroService::TRAILS_MAX,
                'skills' => StaffIntroService::SKILLS_MAX,
                'item' => StaffIntroService::ITEM_MAX,
            ],
            'preview' => $this->intros->present($user),
        ];
    }

    public function myReviews(Request $request): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        $userId = $request->user()->id;

        $reviews = StaffReview::with(['reviewer', 'schedule.trip'])
            ->where('staff_user_id', $userId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(min(max((int) $request->get('per_page', 20), 1), 50));

        // ภาพรวมทั้งหมด ไม่ใช่แค่หน้านี้ — หัวหน้ารีวิวในแอปโชว์ว่าได้กี่ดาวกี่ครั้ง
        $counts = StaffReview::where('staff_user_id', $userId)
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');
        $total = (int) $counts->sum();
        $breakdown = collect([5, 4, 3, 2, 1])
            ->mapWithKeys(fn ($star) => [(string) $star => (int) ($counts[$star] ?? 0)])
            ->all();
        $avg = $total > 0
            ? round($counts->map(fn ($n, $star) => $n * (int) $star)->sum() / $total, 2)
            : null;

        return $this->paginated($reviews->through(fn ($review) => [
            'id' => $review->id,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'reviewer_name' => $review->reviewer?->name,
            'trip_title' => $review->schedule?->trip?->title,
            'departure_date' => $review->schedule?->departure_date?->toDateString(),
            'created_at' => $review->created_at?->toISOString(),
        ]), meta: [
            'summary' => [
                'total_reviews' => $total,
                'avg_rating' => $avg,
                'breakdown' => $breakdown,
            ],
        ]);
    }

    public function storeReview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'booking_id' => ['required', 'integer', 'exists:bookings,id'],
            'staff_user_id' => ['required', 'integer', 'exists:users,id'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $booking = Booking::with('schedule.staff')
            ->where('id', $validated['booking_id'])
            ->where('user_id', $request->user()->id)
            ->whereIn('status', ['confirmed', 'completed'])
            ->firstOrFail();

        $isAssigned = $booking->schedule?->staff
            ?->contains(fn ($staff) => (int) $staff->id === (int) $validated['staff_user_id']);

        if (! $isAssigned) {
            return $this->error('ไม่พบสตาฟคนนี้ในรอบเดินทางของการจองนี้', 422);
        }

        $existing = StaffReview::where('booking_id', $booking->id)
            ->where('staff_user_id', $validated['staff_user_id'])
            ->first();

        if ($existing) {
            $existing->update([
                'rating' => $validated['rating'],
                'comment' => $validated['comment'] ?? null,
            ]);

            return $this->success([
                'id' => $existing->id,
                'booking_id' => $existing->booking_id,
                'staff_user_id' => $existing->staff_user_id,
                'rating' => $existing->rating,
                'comment' => $existing->comment,
                'updated_at' => $existing->updated_at?->toISOString(),
            ], 'อัปเดตรีวิวสตาฟสำเร็จ');
        }

        $review = StaffReview::create([
            'booking_id' => $booking->id,
            'schedule_id' => $booking->schedule_id,
            'reviewer_user_id' => $request->user()->id,
            'staff_user_id' => $validated['staff_user_id'],
            'rating' => $validated['rating'],
            'comment' => $validated['comment'] ?? null,
        ]);

        return $this->success([
            'id' => $review->id,
            'booking_id' => $review->booking_id,
            'staff_user_id' => $review->staff_user_id,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'created_at' => $review->created_at?->toISOString(),
        ], 'รีวิวสตาฟสำเร็จ', 201);
    }
}
