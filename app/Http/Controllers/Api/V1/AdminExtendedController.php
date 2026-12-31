<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Jobs\PurgeBorderPassDocumentsJob;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\InstallmentPayment;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyPointTransfer;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyTransaction;
use App\Models\Review;
use App\Models\StaffPermitSignature;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMaintenance;
use App\Rules\ThaiName;
use App\Services\BoardingPaymentService;
use App\Services\BookingDocumentService;
use App\Services\BorderPassFeeService;
use App\Services\CoinService;
use App\Services\FormFillExportService;
use App\Services\PassengerCheckInService;
use App\Services\PermitFormService;
use App\Services\ReviewApprovalService;
use App\Services\ScheduleDocumentService;
use App\Support\Countries;
use App\Support\MediaDisk;
use App\Support\TripDocumentRequirements;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AdminExtendedController extends Controller
{
    use ApiResponse;

    // รายงานทั้งหมดอ่านวันที่เป็นเวลาไทย — คอลัมน์ timestamp เก็บเป็น UTC
    private const REPORT_TZ = 'Asia/Bangkok';

    // ─── Calendar Data ─────────────────────────────────────────

    public function calendarSchedules(Request $request): JsonResponse
    {
        $query = TripSchedule::with([
            'trip.permitForm',
            'vehicle',
            'bookings.passengers.pickupPoint',
            'bookings.passengers.options.group',
            'bookings.passengers.options.choice',
            'bookings.seats',
            'bookings.pickupPoint',
            'bookings.user',
            'pickupPoints',
            // activeStaff ไม่ใช่ staff — รอบที่จบแล้วสตาฟถูกปลดออก ไม่ต้องโชว์ค้างไว้
            'activeStaff',
            'staffPermitSignatures',
        ]);

        if ($request->filled('start')) {
            $query->where('departure_date', '>=', $request->start);
        }
        if ($request->filled('end')) {
            $query->where('departure_date', '<=', $request->end);
        }
        if ($request->filled('trip_id')) {
            $query->where('trip_id', $request->trip_id);
        }

        $schedules = $query->orderBy('departure_date')->get();

        $events = $schedules->map(function ($s) {
            $activeBookings = $s->bookings->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES);
            $regularBookings = $activeBookings->reject(fn ($booking) => (bool) $booking->is_join_trip);
            $joinTripBookings = $activeBookings->filter(fn ($booking) => (bool) $booking->is_join_trip);

            $confirmedBookings = $activeBookings->where('status', 'confirmed')->count();
            $pendingBookings = $activeBookings->where('status', 'pending')->count();
            $regularPassengersCount = $regularBookings->sum(fn ($booking) => $booking->passengers->count());
            $joinTripPassengersCount = $joinTripBookings->sum(fn ($booking) => $booking->passengers->count());
            $regularTotalAmount = $regularBookings->sum(fn ($booking) => (float) $booking->total_amount);
            $joinTripTotalAmount = $joinTripBookings->sum(fn ($booking) => (float) $booking->total_amount);
            // Aggregate add-ons across active bookings so admin can see at a
            // glance what to prepare for this departure (e.g. 8 t-shirts, 3
            // halal meals) and exactly which customer ticked each one. Each
            // add-on carries a `customers` list of {booking_ref, name, qty}.
            $addonsSummary = $activeBookings
                ->flatMap(function ($booking) {
                    return collect($booking->selected_addons ?? [])->map(fn ($addon) => array_merge($addon, [
                        '__booking_ref' => $booking->booking_ref,
                        '__customer_name' => $booking->user?->name,
                    ]));
                })
                ->groupBy('name')
                ->map(fn ($items, $name) => [
                    'name' => (string) $name,
                    'price_type' => $items->first()['price_type'] ?? 'per_booking',
                    'unit_price' => (float) ($items->first()['unit_price'] ?? 0),
                    'total_quantity' => (int) $items->sum(fn ($i) => (int) ($i['quantity'] ?? 0)),
                    'total_price' => (float) $items->sum(fn ($i) => (float) ($i['total_price'] ?? 0)),
                    'customers' => $items->map(fn ($i) => [
                        'booking_ref' => $i['__booking_ref'],
                        'name' => $i['__customer_name'],
                        'quantity' => (int) ($i['quantity'] ?? 0),
                    ])->values()->all(),
                ])
                ->values()
                ->all();

            // ค่าเช่าอุปกรณ์แยกออกจากค่าทริปเสมอ — เงินก้อนนี้ไม่มีต้นทุนต่อรอบ
            // (ของเรามีอยู่แล้ว) ผู้จัดจึงอ่านกำไรของรอบได้จากบรรทัดนี้ตรง ๆ
            $rentalsTotalAmount = (float) $activeBookings->sum(fn ($booking) => (float) $booking->rentals_total);
            $addonsTotalAmount = (float) $activeBookings->sum(fn ($booking) => (float) $booking->addons_total);
            // ตัวเลือกของทริป (ตั๋วเครื่องบิน / เอทีวี) — มักเป็นเงินที่จ่ายต่อ จึงแยกจากค่าทริป
            $optionsTotalAmount = (float) $activeBookings->sum(fn ($booking) => (float) $booking->options_total);

            // จัดกลุ่มด้วย key ไม่ใช่ชื่อ — ชื่ออุปกรณ์ในแคตตาล็อกถูกแก้ได้ แต่ใบจอง
            // เก่าถือ snapshot ชื่อเดิมไว้ (รายการที่ไม่มี key เลยถอยไปใช้ชื่อ)
            $rentalsSummary = $activeBookings
                ->flatMap(function ($booking) {
                    return collect($booking->selected_rentals ?? [])->map(fn ($rental) => array_merge($rental, [
                        '__booking_ref' => $booking->booking_ref,
                        '__customer_name' => $booking->user?->name,
                    ]));
                })
                ->groupBy(fn ($rental) => $rental['key'] ?? $rental['name'] ?? '-')
                ->map(fn ($items) => [
                    'key' => (string) ($items->first()['key'] ?? ''),
                    'name' => (string) ($items->first()['name'] ?? '-'),
                    'unit_price' => (float) ($items->first()['unit_price'] ?? 0),
                    'image_url' => (string) ($items->first()['image_url'] ?? ''),
                    'total_quantity' => (int) $items->sum(fn ($i) => (int) ($i['quantity'] ?? 0)),
                    'total_price' => (float) $items->sum(fn ($i) => (float) ($i['total_price'] ?? 0)),
                    'customers' => $items->map(fn ($i) => [
                        'booking_ref' => $i['__booking_ref'],
                        'name' => $i['__customer_name'],
                        'quantity' => (int) ($i['quantity'] ?? 0),
                    ])->values()->all(),
                ])
                ->values()
                ->all();

            $passengerManifest = $activeBookings
                ->flatMap(function ($booking) use ($s) {
                    $seatLabels = $booking->seats->pluck('seat_id')->filter()->values()->all();

                    return $booking->passengers->map(function ($passenger) use ($s, $booking, $seatLabels) {
                        // หมุดที่ปักเอง (ของคนนี้ก่อน แล้วค่อยของใบจอง) — โชว์ชื่อ+พิกัด+ลิงก์แผนที่
                        $pin = $passenger->pickupPin($booking);
                        $hasCustomPickup = $pin !== null;
                        $point = $passenger->pickupPoint && (int) $passenger->pickupPoint->schedule_id === (int) $booking->schedule_id
                            ? $passenger->pickupPoint
                            : $booking->pickupPoint;

                        return [
                            'id' => $passenger->id,
                            'booking_id' => $booking->id,
                            'booking_ref' => $booking->booking_ref,
                            'booking_status' => $booking->status,
                            'booking_type' => $booking->is_join_trip ? 'join_trip' : 'regular',
                            'booking_type_label' => $booking->is_join_trip ? 'จอยทริป' : 'จองปกติ',
                            'checked_in' => (bool) $booking->checked_in,
                            'title' => $passenger->title,
                            'name' => $passenger->name,
                            // ใบจองเก่าก่อนมีกฎชื่อไทย — ธงให้ทีมงานเห็นก่อนส่งรายชื่อประกัน
                            'name_issue' => ($passenger->nationality ?: Countries::HOME) === Countries::HOME
                                ? ThaiName::problem((string) $passenger->name)
                                : null,
                            'nickname' => $passenger->nickname,
                            'id_card' => $passenger->id_card,
                            // ทริปที่ให้เลือก Border Pass — ทีมงานยื่นทำให้คนที่เป็น border_pass
                            'travel_document' => $s->trip->resolveTravelDocument($passenger->travel_document, $passenger->nationality),
                            'border_pass_fee' => (float) $passenger->border_pass_fee,
                            'border_pass_submitted' => $passenger->border_pass_submitted_at !== null,
                            'name_en' => $passenger->name_en,
                            'passport_no' => $passenger->passport_no,
                            'passport_expires_at' => $passenger->passport_expires_at?->format('Y-m-d'),
                            'birth_date' => $passenger->birth_date?->format('Y-m-d'),
                            'age' => $passenger->age,
                            'phone' => $passenger->phone ?: $booking->user?->phone,
                            'blood_group' => $passenger->blood_group,
                            'allergies' => $passenger->allergies,
                            'health_notes' => $passenger->health_notes,
                            'emergency_contact' => $passenger->emergency_contact,
                            'emergency_relation' => $passenger->emergency_relation,
                            'emergency_phone' => $passenger->emergency_phone,
                            'dive_cert_level' => $passenger->dive_cert_level,
                            'cert_number' => $passenger->cert_number,
                            'weight' => $passenger->weight,
                            'halal_food' => (bool) $passenger->halal_food,
                            'options' => $passenger->options->map(fn ($option) => $option->present())->all(),
                            'seat_labels' => $booking->is_join_trip ? [] : $seatLabels,
                            'pickup_region' => $hasCustomPickup
                                ? ($pin['scope'] === 'passenger' ? 'ปักหมุดรายคน' : 'ลูกค้าปักหมุดเอง')
                                : ($point?->region_label ?: $booking->pickup_region),
                            'pickup_location' => $hasCustomPickup
                                ? ($pin['label'] ?: 'จุดรับที่ปักหมุดเอง')
                                : $point?->pickup_location,
                            'is_custom_pickup' => $hasCustomPickup,
                            'custom_pickup_lat' => $pin['lat'] ?? null,
                            'custom_pickup_lng' => $pin['lng'] ?? null,
                            'custom_pickup_note' => $pin['note'] ?? null,
                            'custom_pickup_map_url' => $pin['map_url'] ?? null,
                            'customer_name' => $booking->user?->name,
                            'customer_phone' => $booking->user?->phone,
                            'payment_type' => $booking->payment_type,
                            'payment_method' => $booking->payment_method,
                            'total_amount' => (float) $booking->total_amount,
                            'paid_amount' => (float) $booking->paid_amount,
                            'addons_total' => (float) $booking->addons_total,
                            'options_total' => (float) $booking->options_total,
                            'rentals_total' => (float) $booking->rentals_total,
                            'border_pass_total' => (float) $booking->border_pass_total,
                            'trip_amount' => self::tripOnlyAmount($booking),
                        ];
                    });
                })
                ->values()
                ->all();

            return [
                'id' => $s->id,
                'title' => $s->trip->title,
                'start' => $s->departure_date->format('Y-m-d'),
                'end' => $s->return_date ? $s->return_date->format('Y-m-d') : $s->departure_date->format('Y-m-d'),
                'trip_id' => $s->trip_id,
                'trip_type' => $s->trip->type,
                'trip_title' => $s->trip->title,
                'trip_region' => $s->trip->region,
                'travel_document_mode' => $s->trip->travelDocumentMode(),
                // จำนวนคนที่ทีมงานต้องยื่นทำ Border Pass ให้ในรอบนี้
                'border_pass_count' => collect($passengerManifest)->where('travel_document', 'border_pass')->count(),
                // ปุ่ม "เอกสาร" ของรอบ — ขึ้นเมื่อทริปมีแบบฟอร์มอุทยานหรือขอเอกสารแนบ
                'permit_form_name' => $s->trip->permitForm?->name,
                'permit_unsigned_count' => self::permitUnsignedCount($s, $activeBookings),
                'document_requirement_count' => count(TripDocumentRequirements::normalize($s->trip->document_requirements)),
                'vehicle' => $s->vehicle?->name,
                'transport_type' => $s->transport_type,
                'total_seats' => $s->total_seats,
                'booked_seats' => $s->booked_seats,
                'available_seats' => $s->total_seats - $s->booked_seats,
                'confirmed_bookings' => $confirmedBookings,
                'pending_bookings' => $pendingBookings,
                'regular_passengers_count' => $regularPassengersCount,
                'regular_total_amount' => $regularTotalAmount,
                'join_trip_enabled' => (bool) $s->join_trip_enabled,
                'join_trip_price' => $s->join_trip_price ? (float) $s->join_trip_price : null,
                'join_trip_passengers_count' => $joinTripPassengersCount,
                'join_trip_total_amount' => $joinTripTotalAmount,
                // เพดานคนจอย (null = ไม่จำกัด) + ที่ว่างที่เหลือ ให้หน้าภาพรวม
                // แสดงได้เหมือนที่นั่งบนรถ
                'join_trip_seats' => $s->join_trip_seats,
                'join_trip_available_seats' => $s->join_trip_seats === null
                    ? null
                    : max(0, (int) $s->join_trip_seats - $joinTripPassengersCount),
                'total_passengers' => $regularPassengersCount + $joinTripPassengersCount,
                'total_amount' => $regularTotalAmount + $joinTripTotalAmount,
                'addons_total_amount' => round($addonsTotalAmount, 2),
                'options_total_amount' => round($optionsTotalAmount, 2),
                'rentals_total_amount' => round($rentalsTotalAmount, 2),
                'trip_total_amount' => round(
                    $regularTotalAmount + $joinTripTotalAmount - $addonsTotalAmount - $optionsTotalAmount - $rentalsTotalAmount,
                    2,
                ),
                'passenger_manifest' => $passengerManifest,
                'addons_summary' => $addonsSummary,
                'rentals_summary' => $rentalsSummary,
                'staff' => $s->activeStaff->map(fn ($user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'nickname' => $user->nickname,
                    'phone' => $user->phone,
                    'avatar_url' => $user->avatar_url,
                    // ใช้ตอนรวมสตาฟเข้า PDF รายชื่อส่งประกัน — ฟิลด์ชุดเดียวกับผู้เดินทาง
                    'title' => $user->title,
                    'id_card' => $user->id_card,
                    'name_en' => $user->name_en,
                    'passport_no' => $user->passport_no,
                    'birth_date' => $user->birth_date?->format('Y-m-d'),
                    'age' => $user->age,
                    'blood_group' => $user->blood_group,
                    'allergies' => $user->allergies,
                    'health_notes' => $user->health_notes,
                    'emergency_contact' => $user->emergency_contact,
                    'emergency_relation' => $user->emergency_relation,
                    'emergency_phone' => $user->emergency_phone,
                ])->values()->all(),
                'status' => $s->status,
                'price' => $s->price_override ?? $s->trip->price_per_person,
                'pickup_points' => $s->pickupPoints->map(fn ($pt) => [
                    'id' => $pt->id,
                    'region' => $pt->region,
                    'region_label' => $pt->region_label,
                    'pickup_location' => $pt->pickup_location,
                    'price' => (float) $pt->price,
                    'notes' => $pt->notes,
                    'pickup_time' => $pt->pickup_time,
                    'map_url' => $pt->map_url,
                ])->values()->all(),
            ];
        });

        return $this->success($events);
    }

    /**
     * ยอดค่าทริปล้วนของใบจอง — แกะของเสริมกับค่าเช่าอุปกรณ์ออกจากยอดรวมสุทธิ
     *
     * นับแบบเดียวกับ ReceiptService: ส่วนลดและค่าธรรมเนียม Flexi ถูกคิดกับ
     * ค่าทริป ไม่ใช่กับของเช่า — ของเช่าตั้งราคาเต็มเสมอ
     */
    private static function tripOnlyAmount(Booking $booking): float
    {
        return round(
            (float) $booking->total_amount
                - (float) $booking->addons_total
                - (float) $booking->options_total
                - (float) $booking->rentals_total
                - (float) $booking->transfers_total
                - (float) $booking->border_pass_total,
            2,
        );
    }

    /**
     * Payment breakdown for every active booking on a schedule, including short-lived
     * signed URLs for each transfer slip. Loaded on demand from the schedule detail
     * modal rather than folded into calendarSchedules(), so the year-wide calendar
     * payload stays lean and slip URLs are always freshly signed when viewed.
     */
    /** คนที่ยังต้องเซ็นแบบฟอร์มอุทยานของรอบ (ลูกทริป + สตาฟ) — null = ทริปนี้ไม่มีช่องลายเซ็น */
    private static function permitUnsignedCount(TripSchedule $schedule, Collection $activeBookings): ?int
    {
        $form = $schedule->trip->permitForm;

        if (! $form?->requiresSignature()) {
            return null;
        }

        $passengers = $activeBookings
            ->flatMap(fn (Booking $booking) => $booking->passengers)
            ->filter(fn (BookingPassenger $p) => $p->not_going_at === null && ! $p->hasCompletedPermitForm($form))
            ->count();

        $signatures = $schedule->staffPermitSignatures->keyBy('user_id');
        $staff = $schedule->activeStaff
            ->reject(fn (User $user) => StaffPermitSignature::asPassenger($user, $signatures->get($user->id))->hasCompletedPermitForm($form))
            ->count();

        return $passengers + $staff;
    }

    public function schedulePayments(int $id): JsonResponse
    {
        $schedule = TripSchedule::findOrFail($id);

        $bookings = $schedule->bookings()
            ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES)
            ->with(['user', 'installmentPayments'])
            ->orderBy('id')
            ->get();

        $payload = $bookings->map(function (Booking $booking) {
            $total = (float) $booking->total_amount;
            $paid = (float) $booking->paid_amount;

            return [
                'id' => $booking->id,
                'booking_ref' => $booking->booking_ref,
                'status' => $booking->status,
                'is_join_trip' => (bool) $booking->is_join_trip,
                'payment_type' => $booking->payment_type ?? 'full',
                'payment_method' => $booking->payment_method,
                'customer_name' => $booking->user?->name,
                'customer_phone' => $booking->user?->phone,
                'total_amount' => $total,
                'paid_amount' => $paid,
                'outstanding_amount' => max(0, round($total - $paid, 2)),
                'addons_total' => (float) $booking->addons_total,
                'options_total' => (float) $booking->options_total,
                'rentals_total' => (float) $booking->rentals_total,
                'border_pass_total' => (float) $booking->border_pass_total,
                'trip_amount' => self::tripOnlyAmount($booking),
                'rentals' => collect($booking->selected_rentals ?? [])->map(fn ($rental) => [
                    'name' => (string) ($rental['name'] ?? '-'),
                    'quantity' => (int) ($rental['quantity'] ?? 0),
                    'unit_price' => (float) ($rental['unit_price'] ?? 0),
                    'total_price' => (float) ($rental['total_price'] ?? 0),
                ])->values()->all(),
                'entries' => $this->bookingPaymentEntries($booking),
            ];
        });

        return $this->success($payload);
    }

    /**
     * One row per money movement the customer had to make, whatever the payment type:
     * a single full transfer, มัดจำ + ยอดคงเหลือ, or one row per installment.
     */
    private function bookingPaymentEntries(Booking $booking): array
    {
        $type = $booking->payment_type ?? 'full';

        // ผ่อนชำระ — งวดที่ 1 ใช้สลิปใบเดียวกับ bookings.slip_path (ดู PaymentController::charge)
        // จึงอ่านจากตารางงวดอย่างเดียว ไม่งั้นสลิปใบเดิมจะโผล่สองรายการ
        if ($type === 'installment') {
            return $booking->installmentPayments
                ->sortBy('installment_no')
                ->map(fn (InstallmentPayment $installment) => [
                    'key' => 'installment-'.$installment->installment_no,
                    'label' => 'งวดที่ '.$installment->installment_no,
                    'amount' => (float) $installment->amount,
                    'status' => $installment->status,
                    'due_date' => $installment->due_date?->toDateString(),
                    'paid_at' => $installment->paid_at?->toISOString(),
                    'transfer_datetime' => $installment->transfer_datetime?->toISOString(),
                    'payment_method' => $installment->payment_method,
                    'slip_url' => MediaDisk::slipUrl($installment->slip_path),
                    'slip_ocr_status' => $installment->slip_ocr_status,
                ])
                ->values()
                ->all();
        }

        if ($type === 'deposit') {
            return [
                [
                    'key' => 'deposit',
                    'label' => 'มัดจำ',
                    'amount' => (float) $booking->deposit_amount,
                    'status' => $booking->paid_at ? 'paid' : 'pending',
                    'due_date' => null,
                    'paid_at' => $booking->paid_at?->toISOString(),
                    'transfer_datetime' => $booking->transfer_datetime?->toISOString(),
                    'payment_method' => $booking->payment_method,
                    'slip_url' => MediaDisk::slipUrl($booking->slip_path),
                    'slip_ocr_status' => $booking->slip_ocr_status,
                ],
                [
                    'key' => 'balance',
                    'label' => 'ยอดคงเหลือ',
                    'amount' => (float) $booking->balance_amount,
                    'status' => $booking->balance_paid_at ? 'paid' : 'pending',
                    'due_date' => $booking->balance_due_at?->toDateString(),
                    'paid_at' => $booking->balance_paid_at?->toISOString(),
                    'transfer_datetime' => $booking->balance_transfer_datetime?->toISOString(),
                    'payment_method' => $booking->payment_method,
                    'slip_url' => MediaDisk::slipUrl($booking->balance_slip_path),
                    'slip_ocr_status' => $booking->balance_slip_ocr_status,
                ],
            ];
        }

        return [
            [
                'key' => 'full',
                'label' => 'ชำระเต็มจำนวน',
                'amount' => (float) $booking->total_amount,
                'status' => $booking->paid_at ? 'paid' : 'pending',
                'due_date' => null,
                'paid_at' => $booking->paid_at?->toISOString(),
                'transfer_datetime' => $booking->transfer_datetime?->toISOString(),
                'payment_method' => $booking->payment_method,
                'slip_url' => MediaDisk::slipUrl($booking->slip_path),
                'slip_ocr_status' => $booking->slip_ocr_status,
            ],
        ];
    }

    /**
     * Inline-edit a booking passenger from the schedule manifest — used to fill in a
     * birth date retroactively for bookings made before the field existed. Returns the
     * updated birth_date and freshly computed age.
     */
    public function updatePassenger(Request $request, int $id): JsonResponse
    {
        $passenger = BookingPassenger::findOrFail($id);

        $validated = $request->validate([
            'birth_date' => ['nullable', 'date', 'before:today'],
        ], [
            'birth_date.before' => 'วัน/เดือน/ปีเกิดไม่ถูกต้อง',
        ]);

        $passenger->update($validated);
        $passenger->refresh();

        return $this->success([
            'id' => $passenger->id,
            'birth_date' => $passenger->birth_date?->format('Y-m-d'),
            'age' => $passenger->age,
        ], 'อัปเดตข้อมูลผู้เดินทางแล้ว');
    }

    /**
     * Upcoming, still-active bookings that have at least one passenger without a
     * birth date — each with a ready per-booking link to send the customer so they
     * can fill in birth dates for everyone in the booking (covers booked-for-friends).
     */
    public function birthdateFollowup(Request $request): JsonResponse
    {
        $bookings = Booking::query()
            ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES)
            ->whereHas('schedule', fn ($s) => $s->whereDate('departure_date', '>=', now()->toDateString()))
            ->whereHas('passengers', fn ($p) => $p->whereNull('birth_date'))
            ->with(['user', 'schedule.trip', 'passengers'])
            ->get()
            ->sortBy(fn ($b) => $b->schedule?->departure_date)
            ->map(function ($b) {
                $total = $b->passengers->count();
                $missing = $b->passengers->whereNull('birth_date')->count();

                return [
                    'booking_id' => $b->id,
                    'booking_ref' => $b->booking_ref,
                    'customer_name' => $b->user?->name,
                    'customer_phone' => $b->user?->phone,
                    'trip_title' => $b->schedule?->trip?->title,
                    'departure_date' => $b->schedule?->departure_date?->format('Y-m-d'),
                    'total_passengers' => $total,
                    'filled_count' => $total - $missing,
                    'missing_count' => $missing,
                    'link' => $b->birthdateUrl(), // lazily mints the token
                ];
            })
            ->values();

        return $this->success($bookings);
    }

    /**
     * ตามเก็บเอกสารเดินทางของทริปต่างประเทศ
     *
     * การจองที่เข้ามาจากแอปรุ่นก่อนที่จะมีช่องกรอกพาสปอร์ตจะไม่มีข้อมูลชุดนี้เลย
     * หน้านี้คือรายการที่ทีมงานต้องไล่ตาม พร้อมลิงก์ที่ส่งให้ลูกค้ากรอกเองได้
     */
    /**
     * คนทำ Border Pass ของรอบนี้ พร้อมเลขบัตรและรูปบัตรประชาชนหน้า/หลัง
     *
     * ทีมงานใช้ชุดนี้ยื่นด่าน — เดิมต้องเปิดใบจองทีละใบไล่หารูป ลิงก์รูปเป็น
     * signed URL อายุสั้น และไม่ได้อยู่ใน payload ปฏิทินที่โหลดทุกรอบโดยตั้งใจ
     * (สำเนาบัตรประชาชนไม่ควรถูกส่งออกไปกับข้อมูลที่ไม่ได้ขอดู)
     */
    public function borderPassList(int $id, BookingDocumentService $documents): JsonResponse
    {
        $schedule = TripSchedule::with([
            'trip',
            'bookings' => fn ($q) => $q->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES),
            'bookings.passengers',
            'bookings.documents',
        ])->findOrFail($id);

        $rows = $schedule->bookings->flatMap(function (Booking $booking) use ($schedule, $documents) {
            return $booking->passengers
                // คนที่เลิกใช้ Border Pass ไปแล้วแต่ทีมงานยื่นทำไว้/ถูกคิดค่าทำไว้ ยังต้องอยู่ในรายการ
                // (เคสที่มาของฟีเจอร์นี้: ยื่นทำให้แล้ว ถึงวันลูกค้าบอกว่ามีพาสปอร์ต)
                ->filter(fn ($passenger) => $schedule->trip->resolveTravelDocument($passenger->travel_document, $passenger->nationality) === Trip::DOC_BORDER_PASS
                    || $passenger->border_pass_submitted_at !== null
                    || (float) $passenger->border_pass_fee > 0)
                ->map(function ($passenger) use ($booking, $documents, $schedule) {
                    $file = fn (string $key) => ($doc = $booking->documents
                        ->where('booking_passenger_id', $passenger->id)
                        ->where('requirement_key', $key)
                        ->sortByDesc('id')
                        ->first()) ? $documents->filePayload($doc) : null;

                    return [
                        'passenger_id' => $passenger->id,
                        'booking_ref' => $booking->booking_ref,
                        'title' => $passenger->title,
                        'name' => $passenger->name,
                        'nickname' => $passenger->nickname,
                        'id_card' => $passenger->id_card,
                        'birth_date' => $passenger->birth_date?->format('Y-m-d'),
                        'phone' => $passenger->phone,
                        'front' => $file(TripDocumentRequirements::BORDER_PASS_FRONT),
                        'back' => $file(TripDocumentRequirements::BORDER_PASS_BACK),
                        // เปลี่ยนเป็นพาสปอร์ตไปแล้ว (รูปบัตรถูกลบทิ้งตามนโยบาย)
                        'switched_to_passport' => $schedule->trip->resolveTravelDocument($passenger->travel_document, $passenger->nationality) !== Trip::DOC_BORDER_PASS,
                        'fee' => (float) $passenger->border_pass_fee,
                        'submitted_at' => $passenger->border_pass_submitted_at?->toIso8601String(),
                        // ยอดค้างของทั้งใบ (รวมค่าทำ) — 0 = จ่ายครบแล้ว
                        'booking_extra_due' => $booking->extraDueAmount(),
                        'booking_status' => $booking->status,
                    ];
                });
        })->values();

        $active = $rows->where('switched_to_passport', false);

        return $this->success([
            'schedule_id' => $schedule->id,
            'trip_title' => $schedule->trip->title,
            'departure_date' => $schedule->departure_date?->format('Y-m-d'),
            'retention_days' => PurgeBorderPassDocumentsJob::RETENTION_DAYS,
            'fee' => $schedule->trip->borderPassFee(),
            'lock_days' => BorderPassFeeService::lockDays(),
            'passengers' => $rows,
            'missing_count' => $active->filter(fn ($row) => ! $row['front'] || ! $row['back'])->count(),
            'submitted_count' => $active->whereNotNull('submitted_at')->count(),
        ]);
    }

    /**
     * ทีมงานยื่นทำ Border Pass ของคนเหล่านี้แล้ว — ล็อกไม่ให้ลูกค้าเปลี่ยนเป็นพาสปอร์ตเอง
     * และค่าทำไม่คืน (`submitted: false` = เอาเครื่องหมายออก กรณีกดผิด)
     */
    public function markBorderPassSubmitted(Request $request, int $id, BorderPassFeeService $fees): JsonResponse
    {
        $data = $request->validate([
            'passenger_ids' => ['required', 'array', 'min:1'],
            'passenger_ids.*' => ['integer'],
            'submitted' => ['required', 'boolean'],
        ]);

        $schedule = TripSchedule::findOrFail($id);
        $passengers = BookingPassenger::whereIn('id', $data['passenger_ids'])
            ->whereHas('booking', fn ($q) => $q->where('schedule_id', $schedule->id))
            ->get();

        $changed = $fees->markSubmitted($passengers, (bool) $data['submitted'], $request->user()?->id);

        return $this->success(['changed' => $changed], $data['submitted'] ? 'บันทึกว่ายื่นทำ Border Pass แล้ว' : 'เอาเครื่องหมายยื่นทำออกแล้ว');
    }

    /**
     * เรียกเก็บค่าทำ Border Pass ย้อนหลัง — ใบจองที่ทีมงานยื่นทำให้ไปแล้วแต่ยอดยังไม่มีค่าทำ
     * (รวมคนที่เปลี่ยนเป็นพาสปอร์ตทีหลัง) ยอดเข้า total_amount → ลูกค้าเห็นเป็นยอดเพิ่มเติม
     * จ่ายในแอปได้ + ได้ push แจ้ง · ไม่ส่ง amount = ราคาที่ตั้งไว้ในทริป
     */
    public function chargeBorderPassFee(Request $request, string $ref, BorderPassFeeService $fees): JsonResponse
    {
        $data = $request->validate([
            'passenger_ids' => ['required', 'array', 'min:1'],
            'passenger_ids.*' => ['integer'],
            'amount' => ['nullable', 'numeric', 'min:1', 'max:100000'],
            'notify' => ['nullable', 'boolean'],
        ]);

        $booking = Booking::with('schedule.trip')->where('booking_ref', $ref)->firstOrFail();
        $amount = (float) ($data['amount'] ?? 0) ?: (float) ($booking->schedule?->trip?->border_pass_fee ?? 0);

        if ($amount <= 0) {
            return $this->error('ทริปนี้ยังไม่ได้ตั้งค่าทำ Border Pass กรุณาระบุจำนวนเงิน', 422);
        }

        try {
            $charged = $fees->chargeManually(
                $booking,
                $data['passenger_ids'],
                $amount,
                $request->user()?->id,
                $request->boolean('notify', true),
            );
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        if ($charged->isEmpty()) {
            return $this->error('คนที่เลือกมีค่าทำ Border Pass ในยอดจองอยู่แล้ว', 422);
        }

        $booking->refresh();

        return $this->success([
            'charged' => $charged->count(),
            'amount' => round($amount * $charged->count(), 2),
            'total_amount' => (float) $booking->total_amount,
            'extra_due' => $booking->extraDueAmount(),
        ], 'เพิ่มค่าทำ Border Pass เข้ายอดจองแล้ว');
    }

    /**
     * เอกสารทั้งรอบ — ใครเซ็นแบบฟอร์มอุทยานแล้ว/ยัง (พร้อมลิงก์ส่งให้เจ้าตัว) และไฟล์ที่
     * แต่ละคนแนบมา โหลดตอนกดเปิดเท่านั้นเหมือนรายชื่อ Border Pass
     */
    public function scheduleDocuments(int $id, ScheduleDocumentService $documents): JsonResponse
    {
        return $this->success($documents->summary(TripSchedule::findOrFail($id)));
    }

    /** ช่องติ๊ก "จะเอาข้อมูลอะไรบ้าง" ของปุ่มข้อมูลกรอกฟอร์ม — มาจาก config/form_fill.php */
    public function formFillOptions(FormFillExportService $export): JsonResponse
    {
        return $this->success(['groups' => $export->options()]);
    }

    /**
     * ข้อมูลผู้เดินทางทั้งรอบให้สคริปต์กรอกฟอร์มออนไลน์ — ZIP โฟลเดอร์ละคน (data.json +
     * id_card.* + permit.pdf) + data.json ทั้งรอบ หรือ `?format=json` ได้แค่ JSON array
     * `?fields=first_name,last_name,...` = ช่องที่ติ๊ก (ไม่ส่ง = ค่าเริ่มต้นใน config)
     */
    public function formFillExport(Request $request, int $id, FormFillExportService $export): Response|JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);
        $raw = $request->query('fields');
        $fields = is_array($raw) || is_string($raw) ? $raw : null;

        if ($fields !== null && $export->selection($fields) === []) {
            return $this->error('เลือกข้อมูลที่จะส่งออกอย่างน้อย 1 ช่อง', 422);
        }

        // มีเลขบัตรประชาชน/เบอร์โทร — ห้ามเก็บไว้ใน cache ของเบราว์เซอร์หรือ proxy
        if ($request->query('format') === 'json') {
            return response()->json($export->rows($schedule, $fields), 200, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE);
        }

        return response()->download($export->zip($schedule, $fields), $export->zipName($schedule), [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend();
    }

    /** ZIP เอกสารทั้งรอบ (โฟลเดอร์ละคน) หรือ `?passenger_id=` / `?staff_user_id=` เฉพาะคนเดียว */
    public function downloadScheduleDocuments(Request $request, int $id, ScheduleDocumentService $documents, PermitFormService $forms): Response|JsonResponse
    {
        $schedule = TripSchedule::with('trip.permitForm')->findOrFail($id);
        $passengerId = $request->filled('passenger_id') ? (int) $request->query('passenger_id') : null;
        $staffUserId = $request->filled('staff_user_id') ? (int) $request->query('staff_user_id') : null;
        $passenger = null;

        if ($passengerId !== null) {
            $passenger = $documents->passengers($schedule)->firstWhere('id', $passengerId);
            if (! $passenger) {
                return $this->error('ไม่พบผู้เดินทางคนนี้ในรอบ', 404);
            }
        } elseif ($staffUserId !== null) {
            $passenger = $forms->staffFor($schedule)->first(fn (array $m) => $m['user']->id === $staffUserId)['passenger'] ?? null;
            if (! $passenger) {
                return $this->error('ไม่พบทีมงานคนนี้ในรอบ', 404);
            }
        }

        $path = $documents->zip($schedule, $passengerId, $staffUserId);

        if ($path === null) {
            return $this->error('ยังไม่มีเอกสารให้ดาวน์โหลด', 422);
        }

        return response()->download($path, $documents->zipName($schedule, $passenger), [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend();
    }

    public function passportFollowup(Request $request, BookingDocumentService $documents): JsonResponse
    {
        $bookings = Booking::query()
            ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES)
            ->whereHas('schedule', fn ($s) => $s->whereDate('departure_date', '>=', now()->toDateString())
                ->whereHas('trip', fn ($t) => $t->where('destination_type', 'international')))
            ->with(['user', 'schedule.trip', 'passengers', 'documents'])
            ->get()
            ->map(function ($b) use ($documents) {
                // รูปบัตรประชาชน (Border Pass) ที่ยังไม่ได้แนบ — ตามเก็บที่ลิงก์เดียวกัน
                $b->setAttribute('missing_id_names', collect($documents->missingRequirements($b))
                    ->filter(fn ($row) => TripDocumentRequirements::isBorderPassKey($row['key']))
                    ->flatMap(fn ($row) => $row['passengers'])
                    ->unique()
                    ->values());

                return $b;
            })
            ->filter(fn ($b) => $b->needsPassportInfo() || $b->missing_id_names->isNotEmpty())
            ->sortBy(fn ($b) => $b->schedule?->departure_date)
            ->map(function ($b) {
                $total = $b->passengers->count();
                $missing = $b->passengersMissingPassport()->count();

                return [
                    'booking_id' => $b->id,
                    'booking_ref' => $b->booking_ref,
                    'customer_name' => $b->user?->name,
                    'customer_phone' => $b->user?->phone,
                    'trip_title' => $b->schedule?->trip?->title,
                    'country_label' => $b->schedule?->trip?->countryLabel(),
                    'departure_date' => $b->schedule?->departure_date?->format('Y-m-d'),
                    'total_passengers' => $total,
                    'filled_count' => $total - $missing,
                    'missing_count' => $missing,
                    'missing_names' => $b->passengersMissingPassport()->pluck('name')->values(),
                    // คนทำ Border Pass ที่ยังไม่ส่งรูปบัตรประชาชนหน้า/หลัง
                    'missing_id_names' => $b->missing_id_names,
                    'link' => $b->passportUrl(), // lazily mints the token
                ];
            })
            ->values();

        return $this->success($bookings);
    }

    // ─── Customer Management ───────────────────────────────────

    public function customers(Request $request): JsonResponse
    {
        $query = User::role('customer')
            ->withCount('bookings')
            ->with('roles');

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->whereLike('name', "%{$request->search}%")
                    ->orWhereLike('email', "%{$request->search}%")
                    ->orWhereLike('phone', "%{$request->search}%");
            });
        }

        if ($request->filled('sort')) {
            match ($request->sort) {
                'bookings' => $query->orderByDesc('bookings_count'),
                'name' => $query->orderBy('name'),
                'newest' => $query->orderByDesc('created_at'),
                default => $query->orderByDesc('created_at'),
            };
        } else {
            $query->orderByDesc('created_at');
        }

        $customers = $query->paginate($request->get('per_page', 15));

        return $this->paginated($customers->through(function ($user) {
            $totalSpent = Booking::where('user_id', $user->id)
                ->where('status', 'confirmed')
                ->sum('paid_amount');

            $lastBooking = Booking::where('user_id', $user->id)
                ->orderByDesc('created_at')
                ->first();

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar_url' => $user->avatar_url,
                'bookings_count' => $user->bookings_count,
                'total_spent' => (float) $totalSpent,
                'last_booking_at' => $lastBooking?->created_at?->toISOString(),
                'created_at' => $user->created_at?->toISOString(),
            ];
        }));
    }

    public function customerDetail(int $id): JsonResponse
    {
        $user = User::withCount('bookings')->findOrFail($id);

        $bookings = Booking::where('user_id', $id)
            ->with(['schedule.trip', 'passengers', 'seats'])
            ->orderByDesc('created_at')
            ->get();
        // ลูกค้าประจำมีหลายสิบใบ — นับสถิติทริปรวดเดียว ไม่ใช่ใบละ 5 คิวรี
        Trip::loadListStats($bookings->map(fn ($b) => $b->schedule?->trip)->filter()->unique('id'));
        $bookings = $bookings->map(fn ($b) => (new BookingResource($b))->forStaffList());

        $totalSpent = Booking::where('user_id', $id)
            ->where('status', 'confirmed')
            ->sum('paid_amount');

        $stats = [
            'total_bookings' => $user->bookings_count,
            'confirmed' => Booking::where('user_id', $id)->where('status', 'confirmed')->count(),
            'cancelled' => Booking::where('user_id', $id)->where('status', 'cancelled')->count(),
            'total_spent' => (float) $totalSpent,
            'total_passengers' => BookingPassenger::whereHas('booking', fn ($q) => $q->where('user_id', $id))->count(),
        ];

        return $this->success([
            'customer' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar_url' => $user->avatar_url,
                'created_at' => $user->created_at?->toISOString(),
            ],
            'stats' => $stats,
            'bookings' => $bookings,
        ]);
    }

    // ─── Vehicle Maintenance ───────────────────────────────────

    public function maintenances(Request $request): JsonResponse
    {
        $query = VehicleMaintenance::with('vehicle');

        if ($request->filled('vehicle_id')) {
            $query->where('vehicle_id', $request->vehicle_id);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        $maintenances = $query->orderByDesc('scheduled_date')->paginate($request->get('per_page', 15));

        return $this->paginated($maintenances->through(function ($m) {
            return [
                'id' => $m->id,
                'vehicle_id' => $m->vehicle_id,
                'vehicle_name' => $m->vehicle->name,
                'vehicle_type' => $m->vehicle->type,
                'type' => $m->type,
                'title' => $m->title,
                'description' => $m->description,
                'scheduled_date' => $m->scheduled_date?->format('Y-m-d'),
                'completed_date' => $m->completed_date?->format('Y-m-d'),
                'status' => $m->status,
                'cost' => (float) $m->cost,
                'performed_by' => $m->performed_by,
                'notes' => $m->notes,
                'next_km' => $m->next_km,
                'created_at' => $m->created_at?->toISOString(),
            ];
        }));
    }

    public function storeMaintenance(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'vehicle_id' => ['required', 'exists:vehicles,id'],
            'type' => ['required', 'in:routine,repair,inspection,insurance,registration'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'scheduled_date' => ['required', 'date'],
            'completed_date' => ['nullable', 'date'],
            'status' => ['sometimes', 'in:scheduled,in_progress,completed,overdue'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'performed_by' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'next_km' => ['nullable', 'integer', 'min:0'],
        ]);

        $maintenance = VehicleMaintenance::create($validated);

        return $this->success($maintenance->load('vehicle'), 'สร้างรายการบำรุงรักษาสำเร็จ', 201);
    }

    public function updateMaintenance(Request $request, int $id): JsonResponse
    {
        $maintenance = VehicleMaintenance::findOrFail($id);

        $validated = $request->validate([
            'vehicle_id' => ['sometimes', 'exists:vehicles,id'],
            'type' => ['sometimes', 'in:routine,repair,inspection,insurance,registration'],
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'scheduled_date' => ['sometimes', 'date'],
            'completed_date' => ['nullable', 'date'],
            'status' => ['sometimes', 'in:scheduled,in_progress,completed,overdue'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'performed_by' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'next_km' => ['nullable', 'integer', 'min:0'],
        ]);

        $maintenance->update($validated);

        return $this->success($maintenance->fresh()->load('vehicle'), 'อัปเดตรายการบำรุงรักษาสำเร็จ');
    }

    public function deleteMaintenance(int $id): JsonResponse
    {
        $maintenance = VehicleMaintenance::findOrFail($id);
        $maintenance->delete();

        return $this->success(null, 'ลบรายการบำรุงรักษาสำเร็จ');
    }

    // ─── Reports Export ────────────────────────────────────────

    public function reportBookings(Request $request): JsonResponse
    {
        $query = Booking::with(['schedule.trip', 'user', 'passengers', 'seats']);

        $dateField = $request->get('date_type') === 'travel' ? 'trip_schedules.departure_date' : 'bookings.created_at';

        if ($request->get('date_type') === 'travel') {
            $query->join('trip_schedules', 'bookings.schedule_id', '=', 'trip_schedules.id')
                ->select('bookings.*');
        }

        if ($request->filled('from')) {
            $query->whereDate($dateField, '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate($dateField, '<=', $request->to);
        }
        if ($request->filled('status')) {
            $query->where('bookings.status', $request->status);
        }
        if ($request->filled('trip_id')) {
            $query->whereHas('schedule', fn ($q) => $q->where('trip_id', $request->trip_id));
        }

        $bookings = $query->orderByDesc('created_at')->get();

        $summary = [
            'total_bookings' => $bookings->count(),
            'confirmed' => $bookings->where('status', 'confirmed')->count(),
            'pending' => $bookings->where('status', 'pending')->count(),
            'cancelled' => $bookings->where('status', 'cancelled')->count(),
            'total_revenue' => (float) $bookings->where('status', 'confirmed')->sum('paid_amount'),
            'total_passengers' => $bookings->sum(fn ($b) => $b->passengers->count()),
        ];

        $rows = $bookings->map(function ($b) {
            return [
                'booking_ref' => $b->booking_ref,
                'customer_name' => $b->user?->name ?? '-',
                'customer_email' => $b->user?->email ?? '-',
                'customer_phone' => $b->user?->phone ?? '-',
                'trip_title' => $b->schedule?->trip?->title ?? '-',
                'departure_date' => $b->schedule?->departure_date?->format('Y-m-d') ?? '-',
                'passengers_count' => $b->passengers->count(),
                'seats' => $b->seats->pluck('seat_id')->join(', '),
                'status' => $b->status,
                'total_amount' => (float) $b->total_amount,
                'paid_amount' => (float) $b->paid_amount,
                'payment_method' => $b->payment_method,
                'is_group' => $b->is_group ? 'ใช่' : 'ไม่',
                'group_name' => $b->group_name ?? '-',
                'created_at' => $b->created_at?->format('Y-m-d H:i'),
            ];
        });

        return $this->success([
            'summary' => $summary,
            'rows' => $rows,
        ]);
    }

    /**
     * รายงานรายได้ — ยอดขาย / เงินที่รับแล้ว / ยอดค้าง ของช่วงเวลาหนึ่ง
     *
     * เกณฑ์ที่ใช้ (เดิมเหมารวมใบ pending เข้ายอดขาย แล้วเอา total − paid เป็นยอดค้าง
     * ทั้งก้อน ตัวเลขจึงบวมด้วยตะกร้าที่หมดอายุไปแล้วและใบที่แอดมินยกเว้นการชำระ):
     *
     *   ยอดขายรวม     = total_amount ของใบที่ "ยืนยันแล้ว" เท่านั้น
     *   ชำระแล้ว      = paid_amount ของใบเดียวกัน
     *   ยกเว้นชำระ    = ส่วนที่ไม่มีวันเก็บได้ ของใบที่แอดมินยืนยันโดยข้ามการชำระเงิน
     *   ยังไม่ชำระ    = ยอดขายรวม − ชำระแล้ว − ยกเว้นชำระ (ไม่ติดลบรายใบ)
     *   เหลือผ่อนชำระ = ผลรวมงวดที่ยังไม่จ่ายจริง — เป็นส่วนหนึ่งของ "ยังไม่ชำระ"
     *
     * ใบ pending (ยังไม่จ่าย/สลิปรอแอดมินตรวจ) กับใบที่คืนเงินแล้ว แยกไปเป็นตัวเลข
     * ของตัวเอง ไม่ปนกับยอดขาย ส่วน "เงินเข้าสุทธิ" หักคืนเงินออกแล้วตามเกณฑ์
     * เดียวกับหน้าบัญชี (AdminFinanceController): เงินที่รับจริง = paid − refund
     */
    public function reportRevenue(Request $request): JsonResponse
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $from = $request->get('from') ?: Carbon::now(self::REPORT_TZ)->startOfYear()->toDateString();
        $to = $request->get('to') ?: Carbon::now(self::REPORT_TZ)->toDateString();

        $bookings = Booking::query()
            ->whereBetween('created_at', $this->reportDateRange($from, $to))
            ->whereIn('status', ['pending', 'confirmed', 'refunded'])
            ->with(['schedule.trip', 'installmentPayments'])
            ->withCount('passengers')
            ->get();

        $rows = $bookings->map(fn (Booking $booking) => $this->revenueRow($booking));

        $confirmed = $rows->where('status', 'confirmed');
        $pending = $rows->where('status', 'pending');
        $refunded = $rows->where('status', 'refunded');

        $summary = array_merge($this->revenueTotals($confirmed), [
            'period' => "$from ถึง $to",
            'pending_bookings' => $pending->count(),
            'pending_amount' => round((float) $pending->sum('total_amount'), 2),
            'refunded_bookings' => $refunded->count(),
            'refunded_amount' => round((float) $refunded->sum('refund_amount'), 2),
            // เงินที่ยังอยู่ในมือ: ที่รับมาทั้งจากใบที่ยืนยันและใบที่ภายหลังคืนเงิน ลบยอดที่คืนไป
            'net_amount' => round(
                (float) $confirmed->sum('paid_amount')
                + (float) $refunded->sum('paid_amount')
                - (float) $refunded->sum('refund_amount'),
                2
            ),
        ]);

        $byPaymentType = $confirmed
            ->groupBy('payment_type')
            ->map(fn ($group, $type) => array_merge(['payment_type' => $type], $this->revenueTotals($group)))
            ->values();

        $monthly = $confirmed
            ->groupBy('month')
            ->sortKeys()
            ->map(fn ($group, $month) => array_merge(['month' => $month], $this->revenueTotals($group)))
            ->values();

        $byTrip = $confirmed
            ->groupBy('trip')
            ->map(fn ($group, $trip) => array_merge(['trip' => $trip], $this->revenueTotals($group)))
            ->sortByDesc('total_amount')
            ->values();

        return $this->success([
            'summary' => $summary,
            'by_payment_type' => $byPaymentType,
            'monthly' => $monthly,
            'by_trip' => $byTrip,
        ]);
    }

    /**
     * ตัวเลขเงินของใบจองหนึ่งใบ — คิดครั้งเดียวแล้วเอาไปรวมได้ทุกมุมมอง
     *
     * @return array<string, mixed>
     */
    private function revenueRow(Booking $booking): array
    {
        $isConfirmed = $booking->status === 'confirmed';
        $total = round((float) $booking->total_amount, 2);
        $paid = round((float) $booking->paid_amount, 2);

        // ใบที่แอดมินยืนยันโดยข้ามการชำระเงิน — ไม่มีเงินก้อนนี้ให้ตามเก็บอีกแล้ว
        // ถ้าปล่อยให้ตกไปอยู่ "ยังไม่ชำระ" ยอดลูกหนี้จะค้างอยู่อย่างนั้นตลอดไป
        $waived = $isConfirmed && $booking->payment_method === Booking::PAYMENT_METHOD_ADMIN_SKIP
            ? max(0, round($total - $paid, 2))
            : 0.0;

        // ยอดค้างของใบผ่อนคิดจากงวดที่ยังไม่จ่ายจริง ไม่ใช่ total − paid เพราะแอดมิน
        // แก้ยอดรายงวดได้จนผลรวมของงวดไม่เท่ากับ total_amount เป๊ะ
        $installments = $booking->installmentPayments;
        $installmentOutstanding = $isConfirmed && $booking->payment_type === 'installment'
            ? round((float) $installments->where('status', '!=', 'paid')->sum('amount'), 2)
            : 0.0;

        $outstanding = match (true) {
            ! $isConfirmed, $waived > 0 => 0.0,
            $booking->payment_type === 'installment' && $installments->isNotEmpty() => $installmentOutstanding,
            default => max(0, round($total - $paid, 2)),
        };

        return [
            'status' => $booking->status,
            'payment_type' => $booking->payment_type ?: 'full',
            // จัดกลุ่มตามเดือนไทย ให้ตรงกับช่วงวันที่ที่ผู้ใช้เลือก
            'month' => $booking->created_at?->copy()->setTimezone(self::REPORT_TZ)->format('Y-m') ?? '-',
            'trip' => $booking->schedule?->trip?->title ?? 'ไม่ทราบ',
            'passengers_count' => (int) ($booking->passengers_count ?? 0),
            'total_amount' => $total,
            'paid_amount' => $paid,
            'refund_amount' => round((float) $booking->refund_amount, 2),
            'waived_amount' => $waived,
            'outstanding_amount' => $outstanding,
            'installment_outstanding_amount' => $installmentOutstanding,
        ];
    }

    /**
     * รวมแถวจาก revenueRow() เป็นยอดของกลุ่มหนึ่ง (ทั้งช่วง / รายเดือน / รายทริป)
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function revenueTotals($rows): array
    {
        return [
            'bookings_count' => $rows->count(),
            'passengers_count' => (int) $rows->sum('passengers_count'),
            'total_amount' => round((float) $rows->sum('total_amount'), 2),
            'paid_amount' => round((float) $rows->sum('paid_amount'), 2),
            'outstanding_amount' => round((float) $rows->sum('outstanding_amount'), 2),
            'installment_outstanding_amount' => round((float) $rows->sum('installment_outstanding_amount'), 2),
            'waived_amount' => round((float) $rows->sum('waived_amount'), 2),
        ];
    }

    /**
     * ขอบช่วงวันที่ของรายงาน — รับวันแบบเวลาไทย คืนเป็นช่วง UTC
     *
     * created_at เก็บเป็น UTC การ whereDate ตรง ๆ ทำให้ใบจองที่เกิดระหว่างเที่ยงคืน
     * ถึงเจ็ดโมงเช้าตามเวลาไทยตกไปนับเป็นของเมื่อวานเสมอ
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function reportDateRange(string $from, string $to): array
    {
        return [
            Carbon::parse($from, self::REPORT_TZ)->startOfDay()->utc(),
            Carbon::parse($to, self::REPORT_TZ)->endOfDay()->utc(),
        ];
    }

    public function reportVehicles(Request $request): JsonResponse
    {
        $vehicles = Vehicle::withCount(['schedules', 'maintenances'])->get();

        $rows = $vehicles->map(function ($v) {
            $totalMaintenanceCost = $v->maintenances()->sum('cost');
            $upcomingMaintenance = $v->maintenances()
                ->where('status', 'scheduled')
                ->where('scheduled_date', '>=', now())
                ->orderBy('scheduled_date')
                ->first();

            $totalTrips = $v->schedules()->where('departure_date', '<', now())->count();
            $upcomingTrips = $v->schedules()->where('departure_date', '>=', now())->count();

            return [
                'id' => $v->id,
                'name' => $v->name,
                'type' => $v->type,
                'capacity' => $v->capacity,
                'total_trips' => $totalTrips,
                'upcoming_trips' => $upcomingTrips,
                'total_maintenances' => $v->maintenances_count,
                'total_maintenance_cost' => (float) $totalMaintenanceCost,
                'next_maintenance' => $upcomingMaintenance?->scheduled_date?->format('Y-m-d'),
                'next_maintenance_type' => $upcomingMaintenance?->type,
            ];
        });

        return $this->success($rows);
    }

    // ─── QR Code Check-in ──────────────────────────────────────

    /**
     * เช็คอินจากหน้าแอดมิน — สแกนได้ทั้ง QR ของใบจอง (ทุกคนที่ยังรอ) และบัตรรายคน
     * (เฉพาะคนนั้น) กติกาเดียวกับแอปสตาฟ ผ่าน PassengerCheckInService
     */
    public function checkIn(Request $request, PassengerCheckInService $checkIns): JsonResponse
    {
        $request->validate([
            'qr_code' => ['required', 'string'],
        ]);

        $resolved = $checkIns->resolve($request->qr_code, ['schedule.trip', 'user', 'passengers', 'seats']);

        if (! $resolved) {
            return $this->error('ไม่พบการจองสำหรับ QR Code นี้', 404);
        }

        /** @var Booking $booking */
        $booking = $resolved['booking'];
        $scanned = $resolved['passenger'];

        if ($booking->status !== 'confirmed') {
            return $this->error('การจองนี้ยังไม่ได้รับการยืนยัน (สถานะ: '.$booking->status.')', 422);
        }

        if ($scanned && $scanned->isCheckedIn()) {
            return $this->error(
                $scanned->displayName().' เช็คอินแล้วเมื่อ '.$scanned->checked_in_at->copy()->timezone('Asia/Bangkok')->format('d/m/Y H:i'),
                422,
            );
        }

        $nobodyWaiting = $booking->passengers->isEmpty()
            ? (bool) $booking->checked_in
            : ! $booking->passengers->contains(fn ($p) => $p->isAwaitingBoarding());

        if (! $scanned && $nobodyWaiting) {
            return $this->error('เช็คอินแล้วเมื่อ '.$booking->checked_in_at?->copy()->timezone('Asia/Bangkok')->format('d/m/Y H:i'), 422);
        }

        if ($unpaid = $this->unpaidBoarding($booking)) {
            return $unpaid;
        }

        $result = $checkIns->checkIn($booking, $scanned ? [(int) $scanned->id] : null, now());

        $fresh = $booking->fresh(['schedule.trip', 'user', 'passengers', 'seats']);
        $aboard = $fresh->passengers->filter(fn ($p) => $p->isCheckedIn())->count();
        $new = $fresh->passengers->whereIn('id', $result['checked_in_ids']);

        $message = $new->count() === 1
            ? 'เช็คอิน '.$new->first()->displayName().' สำเร็จ'
            : 'เช็คอินสำเร็จ';
        if ($fresh->passengers->count() > 1) {
            $message .= " (ขึ้นรถแล้ว {$aboard}/{$fresh->passengers->count()})";
        }

        return $this->success(new BookingResource($fresh), $message);
    }

    public function checkInByRef(string $ref): JsonResponse
    {
        $booking = Booking::where('booking_ref', $ref)
            ->with(['schedule.trip', 'user', 'passengers', 'seats'])
            ->firstOrFail();

        if ($booking->status !== 'confirmed') {
            return $this->error('การจองนี้ยังไม่ได้รับการยืนยัน', 422);
        }

        if ($booking->checked_in) {
            return $this->error('เช็คอินแล้วเมื่อ '.$booking->checked_in_at->format('d/m/Y H:i'), 422);
        }

        if ($unpaid = $this->unpaidBoarding($booking)) {
            return $unpaid;
        }

        $booking->update([
            'checked_in' => true,
            'checked_in_at' => now(),
        ]);

        return $this->success(new BookingResource($booking->fresh()), 'เช็คอินสำเร็จ');
    }

    /** จ่ายครบก่อนขึ้นรถ — หน้าแอดมินใช้กติกาเดียวกับสตาฟ แค่กดอนุญาตเองได้จากหน้านี้ */
    private function unpaidBoarding(Booking $booking): ?JsonResponse
    {
        $boarding = app(BoardingPaymentService::class);
        if (! $boarding->blocks($booking)) {
            return null;
        }

        return $this->error('ใบจองนี้ค้างชำระ ฿'.BoardingPaymentService::baht($boarding->dueAmount($booking)).' ต้องชำระให้ครบก่อนขึ้นรถ', 422, [
            'boarding_payment' => $boarding->presentBooking($booking),
        ]);
    }

    // ─── Admin Review Management ───────────────────────────────

    public function adminReviews(Request $request): JsonResponse
    {
        $query = Review::with(['user', 'trip', 'booking', 'repliedBy']);

        if ($request->filled('trip_id')) {
            $query->where('trip_id', $request->trip_id);
        }
        if ($request->filled('rating')) {
            $query->where('rating', $request->rating);
        }
        if ($request->filled('is_approved')) {
            $query->where('is_approved', $request->boolean('is_approved'));
        }
        // pending = รอแอดมินอนุมัติ, approved = แสดงอยู่, hidden = ซ่อน/ไม่อนุมัติ
        match ($request->input('status')) {
            'pending' => $query->where('awaiting_approval', true),
            'approved' => $query->where('is_approved', true),
            'hidden' => $query->where('is_approved', false)->where('awaiting_approval', false),
            default => null,
        };
        if ($request->filled('search')) {
            $search = $request->search;
            // ครอบด้วย where() — orWhere ลอย ๆ จะหลุดตัวกรองอื่นทั้งหมด
            $query->where(fn ($q) => $q
                ->whereHas('user', fn ($u) => $u->whereLike('name', "%{$search}%"))
                ->orWhereLike('reviewer_name', "%{$search}%")
                ->orWhereLike('comment', "%{$search}%"));
        }

        $reviews = $query->orderByDesc('awaiting_approval')
            ->orderByDesc('created_at')
            ->paginate($request->get('per_page', 15));
        $approval = app(ReviewApprovalService::class);

        return $this->paginated($reviews->through(fn ($r) => [
            'id' => $r->id,
            'user_name' => $r->authorName('-'),
            'user_email' => $r->user?->email ?? '-',
            // รีวิวที่แอดมินส่งแทนลูกค้า — บอกว่าใครกดส่ง ชื่อบนรีวิวเป็นของลูกค้า
            'posted_by' => $r->reviewer_name ? $r->user?->name : null,
            'trip_title' => $r->trip?->title ?? '-',
            'booking_ref' => $r->booking?->booking_ref ?? '-',
            'rating' => $r->rating,
            'comment' => $r->comment,
            'images' => $r->images ?? [],
            'videos' => $r->videos ?? [],
            'admin_reply' => $r->admin_reply,
            'admin_replied_by' => $r->repliedBy?->name,
            'admin_replied_at' => $r->admin_replied_at?->toISOString(),
            'is_approved' => $r->is_approved,
            'awaiting_approval' => (bool) $r->awaiting_approval,
            'created_at' => $r->created_at?->toISOString(),
        ]), meta: [
            'pending_count' => $approval->pendingCount(),
            'requires_approval' => $approval->required(),
        ]);
    }

    /** ป้ายบนเมนูแอดมิน — รีวิวที่รออนุมัติ */
    public function adminReviewSummary(ReviewApprovalService $approval): JsonResponse
    {
        return $this->success([
            'pending' => $approval->pendingCount(),
            'requires_approval' => $approval->required(),
        ]);
    }

    public function adminApproveReview(int $id, ReviewApprovalService $approval): JsonResponse
    {
        $review = Review::with(['trip', 'booking'])->findOrFail($id);
        $approval->approve($review);

        return $this->success(['is_approved' => true, 'awaiting_approval' => false], 'อนุมัติรีวิวแล้ว');
    }

    public function adminRejectReview(int $id, ReviewApprovalService $approval): JsonResponse
    {
        $review = Review::findOrFail($id);
        $approval->reject($review);

        return $this->success(['is_approved' => false, 'awaiting_approval' => false], 'ไม่แสดงรีวิวนี้แล้ว');
    }

    public function adminApprovePendingReviews(ReviewApprovalService $approval): JsonResponse
    {
        $count = $approval->approveAllPending();

        return $this->success(['approved' => $count], 'อนุมัติรีวิวแล้ว '.$count.' รายการ');
    }

    public function adminReplyReview(Request $request, int $id): JsonResponse
    {
        $review = Review::findOrFail($id);

        $validated = $request->validate([
            'reply' => ['required', 'string', 'max:2000'],
        ]);

        $review->update([
            'admin_reply' => $validated['reply'],
            'admin_replied_by' => $request->user()->id,
            'admin_replied_at' => now(),
        ]);

        return $this->success(null, 'ตอบกลับรีวิวสำเร็จ');
    }

    public function adminToggleReviewApproval(int $id): JsonResponse
    {
        $review = Review::with(['trip', 'booking'])->findOrFail($id);

        // ซ่อนรีวิว = ถอน Coin ที่ได้ไป, เปิดกลับ/อนุมัติ = ให้ตามเนื้อหา (+ แจ้งลูกค้าถ้ารออยู่)
        $approval = app(ReviewApprovalService::class);
        $review->is_approved ? $approval->reject($review) : $approval->approve($review);

        $msg = $review->is_approved ? 'อนุมัติรีวิวแล้ว' : 'ซ่อนรีวิวแล้ว';

        return $this->success(['is_approved' => $review->is_approved], $msg);
    }

    public function adminDeleteReview(int $id): JsonResponse
    {
        $review = Review::findOrFail($id);
        app(CoinService::class)->revokeReviewReward($review, 'ทีมงานลบรีวิว — ถอน Coin คืน');
        $review->delete();

        return $this->success(null, 'ลบรีวิวสำเร็จ');
    }

    // ─── Admin Loyalty Reward CRUD ─────────────────────────────

    public function adminRewards(Request $request): JsonResponse
    {
        $rewards = LoyaltyReward::withCount('redemptions')
            ->orderByDesc('created_at')
            ->paginate($request->get('per_page', 15));

        return $this->paginated($rewards->through(fn ($r) => [
            'id' => $r->id,
            'name' => $r->name,
            'description' => $r->description,
            'image' => $r->image,
            'type' => $r->type,
            'points_required' => $r->points_required,
            'discount_value' => $r->discount_value,
            'is_active' => $r->is_active,
            'stock' => $r->stock,
            'redemptions_count' => $r->redemptions_count,
            'created_at' => $r->created_at?->toISOString(),
        ]));
    }

    public function adminStoreReward(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            // รูปประจำของรางวัล — URL จากคลังสื่อ (admin/upload-image)
            'image' => ['nullable', 'string', 'max:2048'],
            // free_item เดิมสร้างได้แต่ใช้ไม่ได้จริง (ไม่มี flow ส่งมอบของ) จึงตัดออก
            // จนกว่าจะมีระบบให้สตาฟยืนยันการส่งมอบที่จุดขึ้นรถ
            'type' => ['required', Rule::in(LoyaltyReward::TYPES)],
            'points_required' => ['required', 'integer', 'min:1'],
            'discount_value' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'stock' => ['nullable', 'integer', 'min:0'],
        ]);

        $reward = LoyaltyReward::create($validated);

        return $this->success($reward, 'สร้างของรางวัลสำเร็จ', 201);
    }

    public function adminUpdateReward(Request $request, int $id): JsonResponse
    {
        $reward = LoyaltyReward::findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'image' => ['nullable', 'string', 'max:2048'],
            'type' => ['sometimes', Rule::in(LoyaltyReward::TYPES)],
            'points_required' => ['sometimes', 'integer', 'min:1'],
            'discount_value' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'stock' => ['nullable', 'integer', 'min:0'],
        ]);

        $reward->update($validated);

        return $this->success($reward->fresh(), 'อัปเดตของรางวัลสำเร็จ');
    }

    public function adminDeleteReward(int $id): JsonResponse
    {
        LoyaltyReward::findOrFail($id)->delete();

        return $this->success(null, 'ลบของรางวัลสำเร็จ');
    }

    public function adminLoyaltyStats(): JsonResponse
    {
        $totalAccounts = LoyaltyAccount::count();
        $tierCounts = LoyaltyAccount::selectRaw('tier, COUNT(*) as count')
            ->groupBy('tier')
            ->pluck('count', 'tier')
            ->toArray();

        // แต้มที่เพื่อนโอนให้ และแต้มที่คืนจากใบจองที่ยกเลิก (อ้างแถวใช้แต้ม) เป็นล็อต earn
        // แต่ไม่ใช่แต้มที่ออกใหม่ — นับซ้ำไม่ได้
        $notIssued = [LoyaltyPointTransfer::class, LoyaltyTransaction::class];
        $totalPointsIssued = LoyaltyTransaction::where('type', 'earn')
            ->where(fn ($q) => $q->whereNull('reference_type')->orWhereNotIn('reference_type', $notIssued))
            ->sum('points');
        $restored = (int) LoyaltyTransaction::where('type', 'earn')
            ->where('reference_type', LoyaltyTransaction::class)
            ->sum('points');
        $totalPointsRedeemed = max(0, abs((int) LoyaltyTransaction::where('type', 'redeem')->sum('points')) - $restored);
        $pointsPaidForTrips = max(0, abs((int) LoyaltyTransaction::where('type', 'redeem')
            ->where('reference_type', Booking::class)
            ->sum('points')) - $restored);

        return $this->success([
            'total_accounts' => $totalAccounts,
            'tier_counts' => [
                'regular' => (int) ($tierCounts['regular'] ?? 0),
                'silver' => (int) ($tierCounts['silver'] ?? 0),
                'gold' => (int) ($tierCounts['gold'] ?? 0),
            ],
            'total_points_issued' => (int) $totalPointsIssued,
            'total_points_redeemed' => (int) $totalPointsRedeemed,
            // ส่วนหนึ่งของยอดแลก: แต้มที่ใช้ลดค่าทริปตอนจอง (หักส่วนที่คืนจากการยกเลิกแล้ว)
            'points_paid_for_trips' => (int) $pointsPaidForTrips,
        ]);
    }
}
