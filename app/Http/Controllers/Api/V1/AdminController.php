<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\PaymentConfirmed;
use App\Events\SeatBooked;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreScheduleRequest;
use App\Http\Requests\Admin\StoreTripRequest;
use App\Http\Requests\Admin\StoreVehicleRequest;
use App\Http\Resources\BookingResource;
use App\Http\Resources\DriverResource;
use App\Http\Resources\SchedulePickupPointResource;
use App\Http\Resources\ScheduleVehicleOptionResource;
use App\Http\Resources\TripResource;
use App\Http\Resources\TripScheduleResource;
use App\Http\Resources\VehicleResource;
use App\Jobs\ProcessWaitlistJob;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\BookingPassengerOption;
use App\Models\BookingSeat;
use App\Models\CharterRequest;
use App\Models\CustomerIntake;
use App\Models\CustomerIntakePerson;
use App\Models\Driver;
use App\Models\GalleryImage;
use App\Models\HeroSlide;
use App\Models\InstallmentPayment;
use App\Models\LoyaltyReward;
use App\Models\ParkStamp;
use App\Models\Review;
use App\Models\SchedulePickupPoint;
use App\Models\ScheduleStaffAssignment;
use App\Models\ScheduleVehicleOption;
use App\Models\Setting;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\VanHire;
use App\Models\VanHirePackage;
use App\Models\Vehicle;
use App\Models\VehiclePickupPoint;
use App\Observers\TripObserver;
use App\Observers\TripScheduleObserver;
use App\Services\AccountClaimService;
use App\Services\BookingDocumentService;
use App\Services\BookingService;
use App\Services\BorderPassFeeService;
use App\Services\BroadcastNotificationService;
use App\Services\CharterRequestService;
use App\Services\CustomerAccountService;
use App\Services\DriverLoginCodeService;
use App\Services\ForceMajeureService;
use App\Services\MailService;
use App\Services\PermitSignatureService;
use App\Services\RefundService;
use App\Services\RouteTrackService;
use App\Services\ScheduleFinanceService;
use App\Services\ScheduleSeatNotifier;
use App\Services\SeatLayoutConflict;
use App\Services\SeatLayoutGuard;
use App\Services\SmsService;
use App\Services\StaffAssignmentService;
use App\Services\TripAlertService;
use App\Services\TripBriefService;
use App\Services\TripOptionService;
use App\Services\VehicleDriverService;
use App\Support\ClientChannel;
use App\Support\CustomPickupPricing;
use App\Support\GoogleMapsUrl;
use App\Support\MediaDisk;
use App\Support\PaymentQuote;
use App\Support\Polyline;
use App\Support\SlipStatus;
use App\Support\ThaiDate;
use App\Support\TransitLines;
use App\Support\TripDocumentRequirements;
use App\Support\TripLodgingPlan;
use App\Support\TripMealPlan;
use App\Support\TripRentalItems;
use App\Support\TripWaterPlan;
use App\Support\UrgentPopupSettings;
use App\Traits\ApiResponse;
use App\Traits\RemapsBookingPickup;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Spatie\Permission\Guard as SpatieGuard;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AdminController extends Controller
{
    use ApiResponse, RemapsBookingPickup;

    public function __construct(
        private BookingService $bookingService,
        private MailService $mailService,
        private VehicleDriverService $vehicleDriverService,
        private DriverLoginCodeService $driverLoginCodes,
        private ScheduleSeatNotifier $seatNotifier,
        private SeatLayoutGuard $seatLayoutGuard,
    ) {}

    // ─── Dashboard Stats ──────────────────────────────────────

    public function dashboard(): JsonResponse
    {
        $totalTrips = Trip::count();
        $activeTrips = Trip::where('status', 'active')->count();

        $totalBookings = Booking::count();
        $pendingBookings = Booking::where('status', 'pending')->count();
        $confirmedBookings = Booking::where('status', 'confirmed')->count();
        $cancelledBookings = Booking::where('status', 'cancelled')->count();

        // Total Revenue: sum of paid_amount from all confirmed bookings
        $totalRevenue = Booking::whereIn('status', ['confirmed', 'completed'])->sum('paid_amount');

        // Monthly Revenue:
        // 1. Full payments made this month
        $monthlyFull = Booking::whereIn('status', ['confirmed', 'completed'])
            ->where('payment_type', 'full')
            ->whereMonth('transfer_datetime', now()->month)
            ->whereYear('transfer_datetime', now()->year)
            ->sum('total_amount');

        // 2. Installment payments made this month
        $monthlyInst = InstallmentPayment::where('status', 'paid')
            ->whereMonth('transfer_datetime', now()->month)
            ->whereYear('transfer_datetime', now()->year)
            ->sum('amount');

        $monthlyRevenue = $monthlyFull + $monthlyInst;

        $totalCustomers = User::role('customer')->count();
        $totalVehicles = Vehicle::count();

        $totalJoinTripBookings = Booking::where('is_join_trip', true)->count();
        $confirmedJoinTripBookings = Booking::where('is_join_trip', true)->where('status', 'confirmed')->count();

        $upcomingSchedules = TripSchedule::where('departure_date', '>=', now())
            ->where('status', 'open')
            ->count();

        $recentBookings = Booking::with(['schedule.trip', 'user', 'pickupPoint', 'installmentPayments', 'seats'])
            ->orderByDesc('created_at')
            ->take(5)
            ->get()
            ->map(fn ($b) => new BookingResource($b));

        // Monthly revenue chart data (last 6 months)
        $revenueChart = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $revenueChart[] = [
                'month' => $date->format('M Y'),
                'revenue' => (float) (
                    Booking::whereIn('status', ['confirmed', 'completed'])
                        ->where('payment_type', 'full')
                        ->whereMonth('transfer_datetime', $date->month)
                        ->whereYear('transfer_datetime', $date->year)
                        ->sum('total_amount')
                    +
                    InstallmentPayment::where('status', 'paid')
                        ->whereMonth('transfer_datetime', $date->month)
                        ->whereYear('transfer_datetime', $date->year)
                        ->sum('amount')
                ),
            ];
        }

        // Bookings by trip type
        $bookingsByType = Booking::selectRaw('trips.type, COUNT(*) as count')
            ->join('trip_schedules', 'bookings.schedule_id', '=', 'trip_schedules.id')
            ->join('trips', 'trip_schedules.trip_id', '=', 'trips.id')
            ->groupBy('trips.type')
            ->pluck('count', 'type');

        return $this->success([
            'total_trips' => $totalTrips,
            'active_trips' => $activeTrips,
            'total_bookings' => $totalBookings,
            'pending_bookings' => $pendingBookings,
            'confirmed_bookings' => $confirmedBookings,
            'cancelled_bookings' => $cancelledBookings,
            'total_revenue' => (float) $totalRevenue,
            'monthly_revenue' => (float) $monthlyRevenue,
            'total_customers' => $totalCustomers,
            'total_vehicles' => $totalVehicles,
            'upcoming_schedules' => $upcomingSchedules,
            'join_trip_bookings' => $totalJoinTripBookings,
            'confirmed_join_trip_bookings' => $confirmedJoinTripBookings,
            'recent_bookings' => $recentBookings,
            'revenue_chart' => $revenueChart,
            'bookings_by_type' => $bookingsByType,
        ]);
    }

    // ─── Trips ────────────────────────────────────────────────

    /**
     * รายการทริปของแอดมิน
     *
     * ยอดรวมแยกตามสถานะคิดจาก "ทั้งชุดที่ค้นเจอ" ไม่ใช่แค่หน้าปัจจุบัน เพราะแถบสรุป
     * ด้านบนของหน้าใช้เป็นปุ่มกรองสถานะไปในตัว — ตัวเลขที่นับแค่หน้าเดียวจะโกหก
     * ทันทีที่ทริปเกิน 15 รายการ ตัวกรองสถานะจึงไม่ถูกนับรวมในยอดพวกนี้
     */
    public function trips(Request $request): JsonResponse
    {
        $filtered = fn () => Trip::query()
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->when($request->filled('search'), fn ($q) => $q->where(
                fn ($inner) => $inner->whereLike('title', "%{$request->search}%")
                    ->orWhereLike('location', "%{$request->search}%")
            ));

        $query = $filtered()->withCount([
            'schedules',
            // รอบที่ยังขายได้จริง — ทริปที่เหลือศูนย์คือทริปที่ลูกค้ากดจองไม่ได้
            // แม้สถานะจะเป็น "ใช้งาน" อยู่ ซึ่งเป็นสิ่งที่หน้ารายการต้องเตือนให้เห็น
            'schedules as open_schedules_count' => fn ($q) => $q
                ->where('status', 'open')
                ->whereDate('departure_date', '>=', now('Asia/Bangkok')->toDateString()),
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->boolean('featured')) {
            $query->where('is_featured', true);
        }

        // ตัดสินเสมอด้วย id ต่อท้าย — หลายทริปมีราคา/วันที่สร้างเท่ากันได้ ถ้าไม่มี
        // ตัวตัดสิน แถวเดิมอาจโผล่ซ้ำหรือหายไปเมื่อไล่ดูทีละหน้า
        $sorts = [
            'newest' => ['created_at', 'desc'],
            'oldest' => ['created_at', 'asc'],
            'title' => ['title', 'asc'],
            'price_low' => ['price_per_person', 'asc'],
            'price_high' => ['price_per_person', 'desc'],
            'views' => ['views_count', 'desc'],
        ];
        [$column, $direction] = $sorts[$request->input('sort')] ?? $sorts['newest'];

        $trips = $query->orderBy($column, $direction)
            ->orderByDesc('id')
            ->paginate($request->get('per_page', 15));

        $byStatus = $filtered()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return $this->paginated($trips->through(fn ($t) => new TripResource($t)), meta: [
            'summary' => [
                'total' => (int) $byStatus->sum(),
                'active' => (int) ($byStatus['active'] ?? 0),
                'inactive' => (int) ($byStatus['inactive'] ?? 0),
                'full' => (int) ($byStatus['full'] ?? 0),
                'featured' => $filtered()->where('is_featured', true)->count(),
            ],
        ]);
    }

    public function showTrip(int $id): JsonResponse
    {
        $trip = Trip::findOrFail($id);

        return $this->success(new TripResource($trip), meta: [
            'new_trip_announcement' => $this->newTripAnnouncement($trip),
        ]);
    }

    /**
     * ประกาศ "ทริปใหม่เปิดให้จองแล้ว" ถึงลูกค้าทุกคนตอนนี้ — สำหรับทริปที่สร้าง/เปิด
     * แบบไม่แจ้งไว้ก่อน ประกาศได้ครั้งเดียวต่อทริป (คีย์กันซ้ำเดียวกับการประกาศอัตโนมัติ)
     * ช่วงเวลาเงียบยังรอส่งตอนเช้าตามปกติ
     */
    public function announceTrip(int $id, BroadcastNotificationService $broadcast): JsonResponse
    {
        $trip = Trip::findOrFail($id);
        if ($trip->status !== 'active') {
            return $this->error('เปิดใช้งานทริปก่อน แล้วจึงแจ้งลูกค้าว่ามีทริปใหม่', 422);
        }
        if (! $broadcast->broadcastNewTrip($trip)) {
            return $this->error('ทริปนี้แจ้งลูกค้าไปแล้ว', 422);
        }

        return $this->success([
            'new_trip_announcement' => $this->newTripAnnouncement($trip),
        ], 'ส่งแจ้งเตือนทริปใหม่แล้ว');
    }

    /** @return array{announced: bool, announced_at: ?string, quiet_until: ?string} */
    private function newTripAnnouncement(Trip $trip): array
    {
        $broadcast = app(BroadcastNotificationService::class);
        $dispatch = $broadcast->newTripDispatch($trip);

        return [
            'announced' => $dispatch !== null,
            'announced_at' => $dispatch?->created_at?->toIso8601String(),
            // ตอนนี้อยู่ในช่วงเงียบ = ประกาศใหม่จะรอส่งถึงเวลานี้
            'quiet_until' => $broadcast->quietHoursDelay()?->toIso8601String(),
        ];
    }

    public function storeTrip(StoreTripRequest $request): JsonResponse
    {
        $data = $this->withNormalizedDocuments($request->validated());
        $slugBase = Str::slug($data['title']);
        if (empty($slugBase)) {
            $slugBase = 'trip-'.Str::random(3);
        }
        $data['slug'] = $slugBase.'-'.Str::lower(Str::random(5));

        // notify_customers=false → สร้างแบบเงียบ ไม่ยิง push "ทริปใหม่" (ประกาศทีหลังได้)
        $create = fn () => Trip::create($data);
        $trip = $request->boolean('notify_customers', true)
            ? $create()
            : TripObserver::withoutNewTripNotice($create);

        return $this->success(new TripResource($trip), 'สร้างทริปสำเร็จ', 201, [
            'new_trip_announcement' => $this->newTripAnnouncement($trip),
        ]);
    }

    public function updateTrip(StoreTripRequest $request, int $id): JsonResponse
    {
        $trip = Trip::findOrFail($id);
        $data = $this->withNormalizedDocuments($request->validated(), $trip);
        // เปิดใช้ทริปที่เคยปิด = ประกาศ "ทริปใหม่" อัตโนมัติ เว้นแต่แอดมินปิดสวิตช์ไว้
        $update = fn () => $trip->update($data);
        $request->boolean('notify_customers', true)
            ? $update()
            : TripObserver::withoutNewTripNotice($update);

        $trip = $trip->fresh();

        return $this->success(new TripResource($trip), 'อัปเดตทริปสำเร็จ', 200, [
            'new_trip_announcement' => $this->newTripAnnouncement($trip),
        ]);
    }

    /**
     * เขียน `key` ของเอกสารแนบลงฐานข้อมูลเสมอ
     *
     * key เป็นตัวผูกไฟล์ที่ลูกค้าส่งมาแล้วกับข้อกำหนด ถ้าปล่อยให้คำนวณจากชื่อ
     * ตอนอ่าน วันที่แอดมินแก้ชื่อเอกสารคือวันที่ไฟล์เก่าทั้งกองหลุดจากช่องของมัน
     */
    private function withNormalizedDocuments(array $data, ?Trip $trip = null): array
    {
        if (array_key_exists('document_requirements', $data)) {
            $data['document_requirements'] = TripDocumentRequirements::normalize($data['document_requirements']);
        }

        // อุปกรณ์ให้เช่าก็ผูกด้วย key ด้วยเหตุผลเดียวกัน — ใบจองที่แช่ไว้แล้ว
        // ต้องตามหาชุดของมันเจอแม้แอดมินจะแก้ชื่อรายการทีหลัง
        if (array_key_exists('rental_items', $data)) {
            $data['rental_items'] = TripRentalItems::normalize($data['rental_items']);
        }

        // ตารางมื้ออาหารต้องยาวไม่เกินจำนวนวันของทริป — วันที่เกินมาจะกลายเป็น
        // "วันที่ 4" บนหน้าทริป 3 วัน
        if (array_key_exists('meal_plan', $data)) {
            $data['meal_plan'] = TripMealPlan::normalize(
                $data['meal_plan'],
                isset($data['duration_days']) ? (int) $data['duration_days'] : $trip?->duration_days,
            );
        }

        // ลำดับแพ็กเกจในกลุ่ม — ช่องว่าง = 0 (คอลัมน์ไม่รับ null)
        if (array_key_exists('package_sort', $data)) {
            $data['package_sort'] = (int) ($data['package_sort'] ?? 0);
        }

        if (array_key_exists('water_plan', $data)) {
            $data['water_plan'] = TripWaterPlan::normalize($data['water_plan']);
        }

        if (array_key_exists('lodging_plan', $data)) {
            $data['lodging_plan'] = TripLodgingPlan::normalize($data['lodging_plan']);
        }

        return $data;
    }

    /**
     * เดาตารางมื้ออาหารจากกำหนดการที่อยู่ในฟอร์ม (ยังไม่ได้บันทึกก็เดาได้)
     * ผลนี้แค่เติมฟอร์มให้แอดมินตรวจ — ไม่ได้บันทึกอะไร
     */
    public function guessTripMealPlan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'itinerary' => ['nullable', 'array'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:'.TripMealPlan::MAX_DAYS],
        ]);

        return $this->success(TripMealPlan::guess($data['itinerary'] ?? [], (int) $data['duration_days']));
    }

    public function bulkUpdateTripField(Request $request): JsonResponse
    {
        $request->validate([
            'trip_ids' => ['required', 'array'],
            'trip_ids.*' => ['exists:trips,id'],
            'field' => ['required', 'string', 'in:highlights,itinerary,preparations,inclusions,exclusions,must_know,meal_plan,lodging_plan,pickup_wait_enabled'],
            // ตารางมื้ออาหารที่ปิดไว้ (null) ก็คัดลอกไปปิดทริปอื่นได้
            'value' => match ($request->input('field')) {
                'meal_plan', 'lodging_plan' => ['present'],
                'pickup_wait_enabled' => ['required', 'boolean'],
                default => ['required'],
            },
        ]);

        $trips = Trip::whereIn('id', $request->trip_ids)->get();
        foreach ($trips as $trip) {
            // ทริปปลายทางมีจำนวนวันของตัวเอง — ตัดตารางให้พอดีทีละทริป
            $value = match ($request->field) {
                'meal_plan' => TripMealPlan::normalize($request->value, $trip->duration_days),
                'lodging_plan' => TripLodgingPlan::normalize($request->value),
                'pickup_wait_enabled' => $request->boolean('value'),
                default => $request->value,
            };

            $trip->update([
                $request->field => $value,
            ]);
        }

        return $this->success(null, 'อัปเดตข้อมูลทริปที่เลือกสำเร็จ');
    }

    public function deleteTrip(int $id): JsonResponse
    {
        $trip = Trip::findOrFail($id);

        // check if trip has any confirmed bookings
        $hasBookings = Booking::whereHas('schedule', fn ($q) => $q->where('trip_id', $id))
            ->whereIn('status', ['pending', 'confirmed'])
            ->exists();

        if ($hasBookings) {
            return $this->error('ไม่สามารถลบทริปที่มีการจองอยู่', 422);
        }

        $trip->schedules()->delete();
        $trip->delete();

        return $this->success(null, 'ลบทริปสำเร็จ');
    }

    /**
     * อัปโหลดไฟล์ GPX ของเส้นทางเดิน — แปลงเป็นโปรไฟล์ความชันเก็บไว้ที่ทริป
     * และเติมระยะทาง/ความสูงสะสมให้อัตโนมัติถ้ายังไม่ได้กรอกไว้ เพราะค่าที่วัด
     * จากเส้นทางจริงแม่นกว่าที่คนกรอกเอง
     */
    public function uploadTripRouteTrack(int $id, Request $request, RouteTrackService $routeTracks): JsonResponse
    {
        $request->validate([
            // GPX เป็น XML — บาง OS ส่ง mime เป็น text/xml, application/xml หรือ
            // application/octet-stream จึงตรวจที่นามสกุลแทน
            'gpx' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('gpx');

        if (strtolower($file->getClientOriginalExtension()) !== 'gpx') {
            return $this->error('รองรับเฉพาะไฟล์ .gpx เท่านั้น', 422);
        }

        $trip = Trip::findOrFail($id);

        try {
            $track = $routeTracks->fromGpx((string) file_get_contents($file->getRealPath()));
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        $trip->route_track = $track;

        if ($trip->distance_km === null && $track['distance_km'] > 0) {
            $trip->distance_km = $track['distance_km'];
        }
        if ($trip->elevation_gain_m === null && $track['elevation_gain_m'] > 0) {
            $trip->elevation_gain_m = $track['elevation_gain_m'];
        }

        $trip->save();

        return $this->success([
            'route_track' => $track,
            'distance_km' => (float) $trip->distance_km,
            'elevation_gain_m' => $trip->elevation_gain_m,
        ], 'อัปโหลดเส้นทางสำเร็จ');
    }

    public function deleteTripRouteTrack(int $id): JsonResponse
    {
        $trip = Trip::findOrFail($id);
        $trip->route_track = null;
        $trip->save();

        return $this->success(null, 'ลบเส้นทางสำเร็จ');
    }

    // ─── Schedules ────────────────────────────────────────────

    public function schedules(Request $request): JsonResponse
    {
        $query = TripSchedule::with(['trip', 'vehicle', 'pickupPoints', 'vehicleOptions']);

        $query->withCount([
            'bookings as active_bookings_count' => fn ($q) => $q->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES),
            'waitlistEntries as waitlist_count' => fn ($q) => $q->whereIn('status', ['waiting', 'offered']),
            'photos as photos_count',
        ]);

        if (Schema::hasTable('schedule_staff_assignments')) {
            $query->withCount('activeStaff as assigned_staff_count');
        }

        if ($request->filled('trip_id')) {
            $query->where('trip_id', $request->trip_id);
        }
        if ($request->filled('search')) {
            $query->whereHas('trip', fn ($q) => $q->whereLike('title', "%{$request->search}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('upcoming')) {
            $query->where('departure_date', '>=', now()->startOfDay());
        }
        if ($request->filled('from')) {
            $query->whereDate('departure_date', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('departure_date', '<=', $request->to);
        }

        // เรียงตามวันเดินทางใหม่→เก่า และตัดสินเสมอด้วย id เพื่อให้ลำดับคงที่
        // ข้ามหน้า (หลายรอบมีวันเดินทางวันเดียวกันได้ ถ้าไม่มีตัวตัดสิน แถวเดิม
        // อาจโผล่ซ้ำหรือหายไปเมื่อไล่ดูทีละหน้า)
        //
        // order=asc สำหรับหน้าที่ให้ "เลือกรอบข้างหน้า" — เรียงใหม่→เก่าแล้วตัดหน้าแรก
        // จะได้รอบที่ไกลที่สุดมาก่อน ซึ่งตรงข้ามกับที่ตัวเลือกควรเห็น
        $direction = $request->input('order') === 'asc' ? 'asc' : 'desc';
        $schedules = $query
            ->orderBy('departure_date', $direction)
            ->orderBy('id', $direction)
            ->paginate($request->get('per_page', 15));

        // หน้ารอบเดินทางขอทีละ 500 รอบ — นับที่นั่งและสถิติทริปทั้งหน้าในไม่กี่คิวรี
        // (เดิมนับทีละรอบ ~7 คิวรีต่อรอบ และนับสถิติทริปเดียวกันซ้ำทุกรอบ)
        // eager load ผูกทริปตัวเดียวกันให้ทุกรอบของทริปนั้นอยู่แล้ว
        $rounds = $schedules->getCollection();
        TripSchedule::syncBookedSeatsFor($rounds);
        Trip::loadListStats($rounds->pluck('trip')->filter()->unique('id'));
        // หน้าจองแทนลูกค้า/แก้ใบจอง เลือกตัวเลือกของทริปจากรายการนี้
        app(TripOptionService::class)->attach($rounds);
        $withOptions = app(TripOptionService::class)->tripIdsWithOptions($rounds->pluck('trip_id')->unique()->all());
        $rounds->each(fn (TripSchedule $round) => $round->tripHasOptions = in_array($round->trip_id, $withOptions, true));

        // ทุกหน้าที่ใช้รายการนี้อ่านแค่ชื่อ/รูป/พิกัดของทริป — ไม่ส่งเนื้อหายาวซ้ำทุกรอบ
        return $this->paginated($schedules->through(fn ($s) => (new TripScheduleResource($s))->briefTrip()->withDriverContact()));
    }

    public function storeSchedule(StoreScheduleRequest $request): JsonResponse
    {
        // ทริปที่ยังมีรอบเดินทางจบแล้วแต่ไม่ปิดงบ เปิดรอบใหม่ไม่ได้ — นี่คือจุดที่
        // ทำให้ "ทุกรอบต้องทำบัญชี" ไม่ใช่แค่คำขอ ปิดสวิตช์ได้ที่หน้าตั้งค่าระบบ
        try {
            app(ScheduleFinanceService::class)
                ->assertNoOverdueRounds((int) $request->validated()['trip_id']);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        // ติ๊ก "ไม่ต้องแจ้งเตือน" = เปิดรอบเงียบ ๆ (ไม่ส่ง = แจ้งตามเดิม)
        $attributes = $request->validated();
        if (array_key_exists('water_plan', $attributes)) {
            $attributes['water_plan'] = TripWaterPlan::normalize($attributes['water_plan']);
        }
        if (array_key_exists('lodging_plan', $attributes)) {
            $attributes['lodging_plan'] = TripLodgingPlan::normalize($attributes['lodging_plan']);
        }
        $create = fn () => TripSchedule::create($attributes);
        $schedule = $request->boolean('notify_customers', true)
            ? $create()
            : TripScheduleObserver::withoutNewRoundNotice($create);

        // คัดลอกจุดรับจากรอบล่าสุดของทริปเดียวกันให้อัตโนมัติ (ราคา/เวลานัดติดมาด้วย)
        $seeded = $this->autoSeedPickupPoints($schedule);

        $message = $seeded > 0
            ? "สร้างรอบเดินทางสำเร็จ — คัดลอกจุดรับ {$seeded} จุดจากรอบก่อนหน้าให้อัตโนมัติ"
            : 'สร้างรอบเดินทางสำเร็จ';

        return $this->success(
            (new TripScheduleResource($schedule->load('trip', 'vehicle', 'pickupPoints', 'vehicleOptions')))->withDriverContact(),
            $message,
            201,
        );
    }

    /**
     * เติมจุดรับให้รอบใหม่จากรอบล่าสุดของทริปเดียวกันที่มีจุดรับอยู่ — คืนจำนวนที่คัดลอก
     */
    private function autoSeedPickupPoints(TripSchedule $schedule): int
    {
        if ($schedule->pickupPoints()->exists()) {
            return 0;
        }

        $source = TripSchedule::where('trip_id', $schedule->trip_id)
            ->where('id', '!=', $schedule->id)
            ->whereHas('pickupPoints')
            ->with('pickupPoints')
            ->orderByDesc('departure_date')
            ->orderByDesc('id')
            ->first();

        return $source ? $this->clonePickupPoints($source, $schedule) : 0;
    }

    /**
     * คัดลอกจุดรับจากรอบต้นทางไปยังรอบปลายทาง ข้ามจุดที่ซ้ำ (ภูมิภาค+ชื่อจุด) — คืนจำนวนที่คัดลอกจริง
     */
    private function clonePickupPoints(TripSchedule $source, TripSchedule $target): int
    {
        $existing = $target->pickupPoints()
            ->get(['region', 'pickup_location'])
            ->map(fn ($p) => $p->region.'|'.$p->pickup_location)
            ->flip();

        $copied = 0;
        foreach ($source->pickupPoints as $point) {
            $key = $point->region.'|'.$point->pickup_location;
            if ($existing->has($key)) {
                continue;
            }

            SchedulePickupPoint::create([
                'schedule_id' => $target->id,
                'region' => $point->region,
                'region_label' => $point->region_label,
                'pickup_location' => $point->pickup_location,
                'price' => $point->price,
                'map_url' => $point->map_url,
                'image_url' => $point->image_url,
                'latitude' => $point->latitude,
                'longitude' => $point->longitude,
                'notes' => $point->notes,
                'pickup_time' => $point->pickup_time,
                'sort_order' => $point->sort_order,
                ...$point->meetingAttributes(),
            ]);

            $existing->put($key, true);
            $copied++;
        }

        return $copied;
    }

    public function updateSchedule(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::findOrFail($id);

        $validated = $request->validate([
            'departure_date' => ['sometimes', 'date'],
            'departs_at' => ['sometimes', 'nullable', 'date'],
            'return_date' => ['sometimes', 'date'],
            'total_seats' => ['sometimes', 'integer', 'min:1'],
            'transport_type' => ['sometimes', Rule::in(TripSchedule::TRANSPORT_TYPES)],
            'vehicle_id' => ['nullable', 'exists:vehicles,id'],
            'status' => ['sometimes', 'in:open,closed,full,cancelled'],
            'price_override' => ['nullable', 'numeric', 'min:0'],
            'deposit_enabled' => ['nullable', 'boolean'],
            'deposit_type' => ['nullable', 'in:amount,percent'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
            'deposit_percent' => ['nullable', 'integer', 'min:1', 'max:99'],
            'join_trip_enabled' => ['nullable', 'boolean'],
            'join_trip_price' => ['nullable', 'numeric', 'min:0'],
            // เพดานคนจอยทริป — ไม่ส่ง/ส่ง null = ไม่จำกัด
            'join_trip_seats' => ['nullable', 'integer', 'min:1', 'max:500'],
            'is_charter' => ['nullable', 'boolean'],
            'flash_sale_enabled' => ['sometimes', 'boolean'],
            'flash_sale_price' => ['nullable', 'numeric', 'min:0', 'required_if:flash_sale_enabled,true'],
            'flash_sale_starts_at' => ['nullable', 'date'],
            'flash_sale_ends_at' => ['nullable', 'date', 'after:now', 'after:flash_sale_starts_at'],
            // ข้อมูลเที่ยวบินมักถูกกรอกที่หน้านี้ ไม่ใช่ตอนสร้างรอบ (กว่าจะออกตั๋วจริง
            // ก็เปิดขายไปแล้วหลายสัปดาห์) — กฎเดียวกับตอนสร้าง
            ...StoreScheduleRequest::flightPlanRules(),
            ...StoreScheduleRequest::slotRules(),
        ]);

        if (array_key_exists('water_plan', $validated)) {
            $validated['water_plan'] = TripWaterPlan::normalize($validated['water_plan']);
        }
        if (array_key_exists('lodging_plan', $validated)) {
            $validated['lodging_plan'] = TripLodgingPlan::normalize($validated['lodging_plan']);
        }

        // ลูกค้าของรอบนี้กำลังเลือกรอบใหม่อยู่ — เปิดรอบเดิมกลับมาจะมีใบจองสองสถานะ
        // ในรอบเดียว (ย้ายไปแล้ว / ยังค้าง) ให้สร้างรอบใหม่แทน
        if ($schedule->force_majeure_at !== null
            && isset($validated['status']) && $validated['status'] !== 'cancelled') {
            return $this->error('รอบนี้ถูกยกเลิกเพราะเหตุสุดวิสัยและลูกค้ากำลังเลือกรอบใหม่ เปิดกลับไม่ได้ — สร้างรอบใหม่แทน', 422);
        }

        // เปิดรอบที่ปิดอยู่กลับมา = "เปิดรอบใหม่" ในสายตาลูกค้า — แอดมินเลือกไม่แจ้งได้
        $update = fn () => $schedule->update($validated);
        if (! $request->boolean('notify_customers', true)) {
            $update = fn () => TripScheduleObserver::withoutNewRoundNotice(fn () => $schedule->update($validated));
        }

        // เปลี่ยนรถ/ชนิดรถ/จำนวนที่นั่งเปลี่ยนผังของรอบ — ห้ามทำให้ที่นั่งที่ขายแล้วหลุดผัง
        try {
            $this->seatLayoutGuard->guard(fn () => [$schedule], $update);
        } catch (SeatLayoutConflict $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            (new TripScheduleResource($schedule->fresh()->load('trip', 'vehicle')))->withDriverContact(),
            'อัปเดตรอบเดินทางสำเร็จ',
        );
    }

    public function bulkUpdateSchedules(Request $request): JsonResponse
    {
        $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'exists:trip_schedules,id'],
            'data' => ['required', 'array'],
        ]);

        $status = $request->input('data.status');
        if ($status !== null && $status !== 'cancelled'
            && TripSchedule::whereIn('id', $request->ids)->whereNotNull('force_majeure_at')->exists()) {
            return $this->error('มีรอบที่ถูกยกเลิกเพราะเหตุสุดวิสัยอยู่ในรายการ เปิดกลับไม่ได้ — สร้างรอบใหม่แทน', 422);
        }

        try {
            $this->seatLayoutGuard->guard(
                fn () => TripSchedule::whereIn('id', $request->ids)->get(),
                fn () => TripSchedule::whereIn('id', $request->ids)->update($request->data),
            );
        } catch (SeatLayoutConflict $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(null, 'อัปเดตรอบเดินทางสำเร็จ');
    }

    /**
     * ประกาศ "เปิดรอบใหม่" รวมครั้งเดียวให้หลายรอบของทริปเดียวกัน — ฟอร์มสร้างหลายรอบ
     * สร้างทุกรอบแบบเงียบก่อน แล้วเรียกที่นี่ครั้งเดียว ลูกค้าเห็นแจ้งเตือนเดียว
     * "เปิดจองเพิ่ม 12 รอบ" แทนที่จะเด้ง 12 ครั้ง
     */
    public function announceSchedules(
        Request $request,
        BroadcastNotificationService $broadcast,
        TripAlertService $tripAlerts,
    ): JsonResponse {
        $request->validate([
            'schedule_ids' => ['required', 'array', 'min:1', 'max:200'],
            'schedule_ids.*' => ['integer', 'exists:trip_schedules,id'],
        ]);

        $schedules = TripSchedule::whereIn('id', $request->schedule_ids)->get();
        if ($schedules->pluck('trip_id')->unique()->count() !== 1) {
            return $this->error('ประกาศรวมได้ทีละทริป — รอบที่เลือกมาจากหลายทริป', 422);
        }

        $trip = Trip::findOrFail($schedules->first()->trip_id);
        $broadcasted = $broadcast->broadcastNewRounds($trip, $schedules);
        $subscribers = $tripAlerts->notifyNewSchedules($trip, $schedules);

        $message = match (true) {
            $broadcasted => 'ส่งแจ้งเตือนเปิดรอบใหม่ให้ลูกค้าแล้ว (ครั้งเดียว)',
            $subscribers > 0 => "แจ้งเฉพาะคนที่กดติดตามทริปนี้ {$subscribers} คน — ไม่ประกาศถึงลูกค้าทั้งหมด เพราะทริปยังไม่เผยแพร่หรือยังไม่มีรอบอื่นเปิดจองอยู่",
            default => 'ไม่มีแจ้งเตือนที่ต้องส่ง',
        };

        return $this->success([
            'broadcasted' => $broadcasted,
            'subscribers_notified' => $subscribers,
        ], $message);
    }

    public function deleteSchedule(int $id): JsonResponse
    {
        $schedule = TripSchedule::findOrFail($id);

        $hasBookings = $schedule->bookings()
            ->whereIn('status', ['pending', 'confirmed'])
            ->exists();

        if ($hasBookings) {
            return $this->error('ไม่สามารถลบรอบที่มีการจองอยู่', 422);
        }

        $schedule->delete();

        return $this->success(null, 'ลบรอบเดินทางสำเร็จ');
    }

    public function moveBookings(Request $request): JsonResponse
    {
        $request->validate([
            'source_schedule_id' => ['required', 'exists:trip_schedules,id'],
            'target_schedule_id' => ['required', 'exists:trip_schedules,id'],
            'passenger_ids' => ['nullable', 'array'],
            'passenger_ids.*' => ['integer', 'exists:booking_passengers,id'],
            'seat_assignments' => ['nullable', 'array'],
            'seat_assignments.*' => ['nullable', 'string', 'max:30'],
        ]);

        $source = TripSchedule::with(['bookings.passengers', 'bookings.seats', 'bookings.installmentPayments', 'pickupPoints'])->findOrFail($request->source_schedule_id);
        $target = TripSchedule::with('pickupPoints')->findOrFail($request->target_schedule_id);
        $sameSchedule = (int) $source->id === (int) $target->id;
        $source->syncBookedSeats();
        $target->syncBookedSeats();
        $bookedBeforeMove = (int) $target->booked_seats;
        $sourceBookedBeforeMove = (int) $source->booked_seats;

        $bookings = $source->bookings->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES);
        $selectedPassengerIds = collect($request->input('passenger_ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($selectedPassengerIds->isEmpty()) {
            $selectedPassengerIds = $bookings
                ->flatMap(fn ($booking) => $booking->passengers->pluck('id'))
                ->values();
        }

        $seatAssignments = collect($request->input('seat_assignments', []))
            ->mapWithKeys(fn ($seatId, $passengerId) => [(int) $passengerId => trim((string) $seatId)])
            ->filter(fn ($seatId, $passengerId) => $seatId !== '' && $selectedPassengerIds->contains((int) $passengerId));

        // รอบปลายทางที่บินไปไม่มีผังที่นั่งของเรา — เบอร์ที่นั่งบนรถตู้ไม่มีความหมาย
        // บนเครื่อง ปล่อยคืนไปเลยดีกว่าลากตัวเลขเดิมข้ามไปให้ลูกค้าเห็นผิด ๆ
        // แล้วทีมงานค่อยกรอกเลขที่นั่งจริงจากสายการบินให้ทีหลัง
        $dropSeats = ! $sameSchedule && ! $target->allowsSeatSelection();
        if ($dropSeats) {
            $seatAssignments = collect();
        }

        $bookings = $bookings
            ->filter(fn ($booking) => $booking->passengers->pluck('id')->intersect($selectedPassengerIds)->isNotEmpty())
            ->values();
        $bookingsCount = $bookings->count();

        if ($bookingsCount === 0) {
            return $this->error('ไม่พบผู้โดยสารที่เลือกในรอบต้นทาง', 422);
        }

        $totalPassengers = $bookings->sum(fn ($booking) => $booking->passengers->pluck('id')->intersect($selectedPassengerIds)->count());
        $seatPassengers = $bookings->sum(function ($booking) use ($selectedPassengerIds) {
            if ($booking->is_join_trip) {
                return 0;
            }

            return $booking->passengers->pluck('id')->intersect($selectedPassengerIds)->count();
        });

        // Check capacity if not join trip
        if (! $sameSchedule && $seatPassengers > 0 && $target->available_seats < $seatPassengers) {
            return $this->error("ที่นั่งในรอบปลายทางไม่เพียงพอ (ต้องการ $seatPassengers, ว่าง {$target->available_seats})", 422);
        }

        // Prepare pickup point mapping
        $pickupMap = $this->pickupPointMap($source, $target);

        // ประเภทรถผูกกับรอบ — ใบที่ย้ายไปหาคันชื่อเดียวกันในรอบปลายทาง ไม่เจอก็ไป
        // อยู่กองรถคันเดียวของรอบนั้น (0) ที่นั่งของแต่ละใบจึงตรวจกันคนละกอง
        $targetOptionIds = $bookings
            ->mapWithKeys(fn ($booking) => [
                $booking->id => (int) ($target->vehicleOptionByLabel($booking->vehicle_option_label)?->id ?? 0),
            ]);
        $targetOptionIdFor = fn (Booking $booking) => (int) ($targetOptionIds[$booking->id] ?? 0);

        $seatMoves = $dropSeats
            ? collect()
            : $bookings
                ->flatMap(fn ($booking) => $this->seatMovesForBooking($booking, $selectedPassengerIds, $seatAssignments)
                    ->map(fn ($move) => [...$move, 'target_option_id' => $targetOptionIdFor($booking)]))
                ->values();

        $seatIdsToMove = $seatMoves
            ->pluck('target_seat_id')
            ->filter()
            ->values();

        // ซ้ำกันเฉพาะเมื่ออยู่คันเดียวกัน — A1 ของบัสกับ A1 ของตู้เป็นคนละที่นั่ง
        $duplicateSeatIds = $seatMoves
            ->filter(fn ($move) => filled($move['target_seat_id']))
            ->groupBy(fn ($move) => $move['target_option_id'].':'.$move['target_seat_id'])
            ->filter(fn ($group) => $group->count() > 1)
            ->map(fn ($group) => $group->first()['target_seat_id'])
            ->unique()
            ->values();

        if ($duplicateSeatIds->isNotEmpty()) {
            return $this->error('เลือกที่นั่งปลายทางซ้ำ: '.$duplicateSeatIds->join(', '), 422);
        }

        $unknownSeatIds = $seatMoves
            ->filter(fn ($move) => filled($move['target_seat_id']))
            ->groupBy('target_option_id')
            ->flatMap(fn ($moves, $optionId) => $this->seatLayoutGuard->unknownSeatIds(
                $target,
                (int) $optionId ? $target->vehicleOptions()->find((int) $optionId) : null,
                $moves->pluck('target_seat_id'),
            ))
            ->unique()
            ->values();

        if ($unknownSeatIds->isNotEmpty()) {
            return $this->error('ไม่มีที่นั่ง '.$unknownSeatIds->join(', ').' ในผังที่นั่งของรอบปลายทาง', 422);
        }

        if ($seatIdsToMove->isNotEmpty()) {
            $movingSeatRowIds = $seatMoves
                ->map(fn ($move) => $move['seat']->id)
                ->unique()
                ->values();

            $occupiedSeatIds = collect($seatMoves)
                ->filter(fn ($move) => filled($move['target_seat_id']))
                ->groupBy('target_option_id')
                ->flatMap(function ($moves, $optionId) use ($target, $sameSchedule, $movingSeatRowIds) {
                    $query = BookingSeat::where('schedule_id', $target->id)
                        ->where('vehicle_option_id', (int) $optionId)
                        ->whereIn('seat_id', $moves->pluck('target_seat_id')->unique()->all());

                    if ($sameSchedule) {
                        $query->whereNotIn('id', $movingSeatRowIds);
                    }

                    return $query->pluck('seat_id');
                })
                ->unique()
                ->values();

            if ($occupiedSeatIds->isNotEmpty()) {
                return $this->error('ที่นั่ง '.$occupiedSeatIds->join(', ').' ในรอบปลายทางถูกจองแล้ว กรุณาเลือกปลายทางอื่นหรือแก้ผังที่นั่งก่อน', 422);
            }
        }

        DB::transaction(function () use ($source, $target, $sameSchedule, $bookings, $pickupMap, $selectedPassengerIds, $seatAssignments, $dropSeats, $targetOptionIdFor) {
            foreach ($bookings as $booking) {
                $selectedInBooking = $booking->passengers
                    ->whereIn('id', $selectedPassengerIds->all())
                    ->values();
                $seatMoves = $this->seatMovesForBooking($booking, $selectedPassengerIds, $seatAssignments);

                if ($dropSeats) {
                    // ย้ายไปรอบที่บินไป — คืนที่นั่งเดิมให้รอบต้นทาง ไม่ลากไปด้วย
                    $seatMoves->each(fn ($move) => $move['seat']->delete());
                    $seatMoves = collect();
                }

                if ($sameSchedule) {
                    $seatMoves->each(fn ($move) => $move['seat']->update([
                        'seat_id' => $move['target_seat_id'],
                    ]));

                    continue;
                }

                if ($selectedInBooking->count() === $booking->passengers->count()) {
                    $updateData = array_merge(
                        [
                            'schedule_id' => $target->id,
                            'vehicle_option_id' => $targetOptionIdFor($booking) ?: null,
                        ],
                        $this->resolveMovedPickup($booking, $source, $target, $pickupMap),
                    );

                    $booking->update($updateData);
                    $this->settleMovedBooking($booking, $source, $target);

                    // จุดรับรายคนก็ผูกกับรอบเดิม ต้องย้ายตามด้วย ไม่งั้นสตาฟจะเห็นเวลารับของทริปเดิม
                    $this->remapPassengerPickupPoints($booking, $pickupMap);

                    $seatMoves->each(fn ($move) => $move['seat']->update([
                        'schedule_id' => $target->id,
                        'vehicle_option_id' => $targetOptionIdFor($booking),
                        'seat_id' => $move['target_seat_id'],
                    ]));
                } else {
                    $newBooking = $this->splitBookingForMove($booking, $selectedInBooking, $source, $target, $pickupMap);
                    $this->settleMovedBooking($newBooking, $source, $target);

                    $selectedInBooking
                        ->each(fn ($passenger) => $passenger->update([
                            'booking_id' => $newBooking->id,
                            'pickup_point_id' => $passenger->pickup_point_id
                                ? ($pickupMap[$passenger->pickup_point_id] ?? null)
                                : null,
                        ]));

                    $seatMoves
                        ->each(fn ($move) => $move['seat']->update([
                            'booking_id' => $newBooking->id,
                            'schedule_id' => $target->id,
                            'vehicle_option_id' => $targetOptionIdFor($booking),
                            'seat_id' => $move['target_seat_id'],
                        ]));
                }
            }

            $source->syncBookedSeats();
            $target->syncBookedSeats();
            $source->syncVehicleOptionSeats();
            $target->syncVehicleOptionSeats();
        });

        // ที่นั่งรอบปลายทางเพิ่มขึ้นเหมือนมีคนจอง — ต้องแจ้งเตือนเหมือนกัน (เต็ม /
        // เหลือน้อย / ข้ามแถบสถานะการันตี) เดิมย้ายจนรอบเต็มแล้วเงียบสนิท
        if (! $sameSchedule) {
            $this->seatNotifier->seatsIncreased(
                $target->id,
                $bookedBeforeMove,
                (int) $target->fresh()->booked_seats,
            );

            // ...และรอบต้นทางก็ได้ที่นั่งคืนมาเหมือนมีคนยกเลิก
            ProcessWaitlistJob::dispatch($source->id);
            $this->seatNotifier->seatsFreed(
                $source->id,
                $sourceBookedBeforeMove,
                (int) $source->fresh()->booked_seats,
            );
        }

        return $this->success(null, "ย้ายผู้โดยสาร $totalPassengers ท่าน จาก $bookingsCount รายการจอง ไปยังรอบเดินทางวันที่ ".ThaiDate::full($target->departure_date).' สำเร็จ');
    }

    /**
     * ใบที่ย้ายไปรอบอื่นแล้ว: ปิดสิทธิ์เลือกรอบจากเหตุสุดวิสัย (ทีมงานเลือกให้แล้ว)
     * และเลื่อนวันครบกำหนดชำระตามรอบใหม่ — กติกาเดียวกับที่ลูกค้าเลือกรอบเอง
     */
    private function settleMovedBooking(Booking $booking, TripSchedule $source, TripSchedule $target): void
    {
        app(ForceMajeureService::class)->markResolved($booking);
        $this->bookingService->realignPaymentDueDates($booking, $source, $target);
    }

    private function seatMovesForBooking(Booking $booking, $selectedPassengerIds, $seatAssignments)
    {
        $selectedIds = collect($selectedPassengerIds)->map(fn ($id) => (int) $id);
        $assignments = collect($seatAssignments)->mapWithKeys(fn ($seatId, $passengerId) => [(int) $passengerId => $seatId]);
        $orderedPassengers = $booking->passengers->sortBy('id')->values();
        $orderedSeats = $booking->seats->sortBy('id')->values();

        return $orderedPassengers
            ->map(function ($passenger, $index) use ($selectedIds, $orderedSeats) {
                if (! $selectedIds->contains((int) $passenger->id)) {
                    return null;
                }

                $seatByName = $orderedSeats->firstWhere('passenger_name', $passenger->name);

                $seat = $seatByName ?: $orderedSeats->get($index);

                if (! $seat) {
                    return null;
                }

                return [
                    'passenger_id' => (int) $passenger->id,
                    'seat' => $seat,
                ];
            })
            ->filter()
            ->unique(fn ($move) => $move['seat']->id)
            ->map(function ($move) use ($assignments) {
                $move['target_seat_id'] = $assignments->get($move['passenger_id'], $move['seat']->seat_id);

                return $move;
            })
            ->values();
    }

    private function splitBookingForMove(Booking $booking, $selectedPassengers, TripSchedule $source, TripSchedule $target, array $pickupMap): Booking
    {
        $originalPassengerCount = max(1, $booking->passengers->count());
        $selectedCount = max(1, $selectedPassengers->count());
        $ratio = $selectedCount / $originalPassengerCount;

        // ตัวเลือกของทริปราคาไม่เท่ากันรายคน — หารหัวเท่ากันจะทำให้คนที่ไม่ซื้อตั๋วเครื่องบิน
        // แบกค่าตั๋วของเพื่อนไปด้วย จึงแบ่งเฉพาะค่าทริปตามหัว แล้วบวกตัวเลือกของคนที่ย้าย
        $movedOptions = 0.0;
        if ((float) $booking->options_total > 0) {
            $movedOptions = round((float) BookingPassengerOption::whereIn('booking_passenger_id', $selectedPassengers->pluck('id'))->sum('price'), 2);
            $gross = (float) $booking->total_amount + (float) $booking->voucher_amount + (float) $booking->discount_amount;
            if ($gross > 0) {
                $tripOnly = max(0, $gross - (float) $booking->options_total);
                $ratio = min(1, ($tripOnly * $ratio + $movedOptions) / $gross);
            }
        }

        // null = ใบนี้ไม่มียอดแบบนั้น (จ่ายเต็ม/ผ่อน) ต้องคง null ไว้
        $share = fn (string $field) => $booking->{$field} === null
            ? null
            : round(((float) $booking->{$field}) * $ratio, 2);

        $movedPickup = $this->resolveMovedPickup($booking, $source, $target, $pickupMap);

        // คอลัมน์ที่ unique ทั้งหมดต้องไม่ถูกคัดลอก ไม่งั้น insert ชน unique index (500)
        // token เหล่านี้สร้างเมื่อถูกเรียกใช้ครั้งแรกอยู่แล้ว (ensureShareToken ฯลฯ) จึงปล่อยว่างได้
        $newBooking = $booking->replicate([
            'booking_ref',
            'qr_code',
            'share_token',
            'story_token',
            'payment_token',
            'reschedule_token',
            'birthdate_token',
            'passport_token',
            'brief_token',
            'gift_code',
            'created_at',
            'updated_at',
            'checked_in',
            'checked_in_at',
        ]);

        $newBooking->fill(array_merge([
            'booking_ref' => Booking::generateRef(),
            'qr_code' => Booking::generateQrCode(),
            'share_token' => null,
            'story_token' => null,
            'payment_token' => null,
            'reschedule_token' => null,
            'birthdate_token' => null,
            'passport_token' => null,
            'brief_token' => null,
            'gift_code' => null,
            'schedule_id' => $target->id,
            // ประเภทรถของรอบปลายทาง — ใบที่แยกออกมาไปคนละรอบแล้ว จะชี้คันของรอบเดิมไม่ได้
            'vehicle_option_id' => $target->vehicleOptionByLabel($booking->vehicle_option_label)?->id,
            'is_group' => $selectedCount > 1,
            'total_amount' => round(((float) $booking->total_amount) * $ratio, 2),
            'paid_amount' => round(((float) $booking->paid_amount) * $ratio, 2),
            // มัดจำ/ส่วนที่เหลือ/ยอดยกเว้น ต้องแบ่งด้วย — ไม่งั้นทั้งสองใบทวงส่วนที่เหลือเต็มจำนวน
            'deposit_amount' => $share('deposit_amount'),
            'balance_amount' => $share('balance_amount'),
            'waived_amount' => $share('waived_amount') ?? 0,
            'discount_amount' => round(((float) $booking->discount_amount) * $ratio, 2),
            // ยอดที่จ่ายด้วยบัตรของขวัญแบ่งตามสัดส่วนเดียวกับเงินสด — ไม่งั้นทั้งสองใบ
            // ถือยอดบัตรเต็มจำนวน รายรับของรอบนับซ้ำ และคืนเข้าบัตรได้เกินที่ใช้ไปจริง
            'voucher_amount' => round(((float) $booking->voucher_amount) * $ratio, 2),
            'voucher_restored_amount' => round(((float) $booking->voucher_restored_amount) * $ratio, 2),
            'options_total' => $movedOptions,
        ], $movedPickup));
        $newBooking->save();

        $rest = fn (string $field) => $booking->{$field} === null
            ? null
            : max(0, round(((float) $booking->{$field}) - ((float) $newBooking->{$field}), 2));

        $booking->update([
            'is_group' => ($originalPassengerCount - $selectedCount) > 1,
            'total_amount' => max(0, round(((float) $booking->total_amount) - ((float) $newBooking->total_amount), 2)),
            'paid_amount' => max(0, round(((float) $booking->paid_amount) - ((float) $newBooking->paid_amount), 2)),
            'deposit_amount' => $rest('deposit_amount'),
            'balance_amount' => $rest('balance_amount'),
            'waived_amount' => $rest('waived_amount') ?? 0,
            'discount_amount' => max(0, round(((float) $booking->discount_amount) - ((float) $newBooking->discount_amount), 2)),
            'voucher_amount' => max(0, round(((float) $booking->voucher_amount) - ((float) $newBooking->voucher_amount), 2)),
            'voucher_restored_amount' => max(0, round(((float) $booking->voucher_restored_amount) - ((float) $newBooking->voucher_restored_amount), 2)),
            'options_total' => max(0, round(((float) $booking->options_total) - $movedOptions, 2)),
        ]);

        foreach ($booking->installmentPayments as $payment) {
            $newAmount = round(((float) $payment->amount) * $ratio, 2);
            $payment->replicate(['created_at', 'updated_at'])->fill([
                'booking_id' => $newBooking->id,
                'amount' => $newAmount,
            ])->save();

            $payment->update([
                'amount' => max(0, round(((float) $payment->amount) - $newAmount, 2)),
            ]);
        }

        return $newBooking;
    }

    public function scheduleStaff(int $id): JsonResponse
    {
        $schedule = TripSchedule::with(['trip', 'vehicle'])
            ->withCount([
                'bookings as active_bookings_count' => fn ($q) => $q->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES),
            ])
            ->findOrFail($id);

        if (! Schema::hasTable('schedule_staff_assignments')) {
            return $this->success($this->formatScheduleStaffPayload($schedule));
        }

        $this->loadScheduleStaffRelations($schedule);

        return $this->success($this->formatScheduleStaffPayload($schedule));
    }

    /**
     * ปลดสตาฟทุกคนออกจากรอบนี้พร้อมกัน — ปุ่ม "รีเซ็ตสตาฟ" หลังจบทริป สำหรับรอบ
     * ที่แอดมินอยากเคลียร์เองก่อน ReleaseEndedTripStaffJob จะกวาดตอนตีสาม
     */
    public function releaseScheduleStaff(int $id): JsonResponse
    {
        $schedule = TripSchedule::findOrFail($id);

        if (! Schema::hasTable('schedule_staff_assignments')) {
            return $this->error('ยังไม่ได้ตั้งค่าตารางมอบหมายสตาฟในระบบ', 422);
        }

        $released = ScheduleStaffAssignment::where('schedule_id', $schedule->id)
            ->whereNull('released_at')
            ->update(['released_at' => now()]);

        $schedule->load(['trip', 'vehicle']);
        $schedule->loadCount([
            'bookings as active_bookings_count' => fn ($q) => $q->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES),
        ]);
        $this->loadScheduleStaffRelations($schedule);

        return $this->success(
            $this->formatScheduleStaffPayload($schedule),
            $released > 0 ? "ปลดสตาฟออกจากรอบนี้แล้ว {$released} คน" : 'รอบนี้ไม่มีสตาฟค้างอยู่แล้ว',
        );
    }

    private function loadScheduleStaffRelations(TripSchedule $schedule): void
    {
        $withStats = function ($query) {
            // roles come along so the payload can flag anyone on the round who no
            // longer holds the staff role — otherwise they are invisible in the UI.
            $query->with('roles')->withCount('assignedSchedules');

            if (Schema::hasTable('staff_reviews')) {
                $query->withCount('staffReviewsReceived')
                    ->withAvg('staffReviewsReceived as avg_staff_rating', 'rating');
            }
        };

        $schedule->loadCount('activeStaff as assigned_staff_count');
        $schedule->load([
            'activeStaff' => $withStats,
            'releasedStaff' => $withStats,
        ]);
    }

    public function syncScheduleStaff(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::findOrFail($id);

        if (! Schema::hasTable('schedule_staff_assignments')) {
            return $this->error('ยังไม่ได้ตั้งค่าตารางมอบหมายสตาฟในระบบ', 422);
        }

        $validated = $request->validate([
            'staff_ids' => ['nullable', 'array'],
            'staff_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);

        $staffIds = collect($validated['staff_ids'] ?? [])->values();
        $assignments = app(StaffAssignmentService::class);

        // Only the people being *added* need the staff role. Someone already on the
        // round whose role changed afterwards must not block every later edit of it —
        // the admin can still see them on the round and take them off.
        $this->ensureRoleNameExists('staff');
        $missingRole = $assignments->missingStaffRole($schedule, $staffIds);
        if ($missingRole->isNotEmpty()) {
            return $this->error(
                "เพิ่ม {$missingRole->pluck('name')->implode(', ')} ไม่ได้ เพราะบัญชีนี้ยังไม่ได้ตั้งสิทธิ์เป็นสตาฟ — แก้สิทธิ์ที่หน้าผู้ใช้งานก่อน",
                422,
            );
        }

        // ออกจากรอบ = ลบแถว active + แจ้งในแชท + เปิดตำแหน่งบนกระดานงานคืน (แถวที่ปลดแล้ว
        // คือประวัติการทำงาน ไม่แตะ) / เข้ารอบ = push สตาฟ + แจ้งลูกค้า + แนะนำตัวในแชท
        $assignments->sync($schedule, $staffIds, $request->user());

        $schedule->load(['trip', 'vehicle']);
        $schedule->loadCount([
            'bookings as active_bookings_count' => fn ($q) => $q->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES),
        ]);
        $this->loadScheduleStaffRelations($schedule);

        return $this->success($this->formatScheduleStaffPayload($schedule), 'อัปเดตรายชื่อสตาฟประจำรอบสำเร็จ');
    }

    private function formatScheduleStaffPayload(TripSchedule $schedule): array
    {
        return [
            'schedule' => [
                'id' => $schedule->id,
                'trip_id' => $schedule->trip_id,
                'trip_title' => $schedule->trip?->title,
                'trip_location' => $schedule->trip?->location,
                'departure_date' => $schedule->departure_date?->toDateString(),
                'return_date' => $schedule->return_date?->toDateString(),
                'status' => $schedule->status,
                'transport_type' => $schedule->transport_type,
                'vehicle' => $schedule->vehicle ? [
                    'id' => $schedule->vehicle->id,
                    'name' => $schedule->vehicle->name,
                    'type' => $schedule->vehicle->type,
                    'license_plate' => $schedule->vehicle->license_plate,
                ] : null,
                'total_seats' => (int) $schedule->total_seats,
                'booked_seats' => (int) $schedule->booked_seats,
                'available_seats' => (int) $schedule->available_seats,
                'active_bookings_count' => (int) ($schedule->active_bookings_count ?? 0),
                'assigned_staff_count' => (int) ($schedule->assigned_staff_count
                    ?? ($schedule->relationLoaded('activeStaff') ? $schedule->activeStaff->count() : 0)),
                'details' => $this->formatScheduleRoundDetails($schedule),
            ],
            'staff' => $schedule->relationLoaded('activeStaff')
                ? $schedule->activeStaff->map(fn ($user) => $this->formatScheduleStaffMember($user))->values()
                : [],
            'released_staff' => $schedule->relationLoaded('releasedStaff')
                ? $schedule->releasedStaff->map(fn ($user) => $this->formatScheduleStaffMember($user))->values()
                : [],
        ];
    }

    /**
     * รายละเอียดของรอบเดินทางสำหรับหน้าจัดสตาฟ — คนจัดตารางต้องตอบตัวเองได้ว่า
     * "รอบนี้ออกกี่โมง มีคนกี่คน ขึ้นรถจุดไหนบ้าง มีใครต้องดูแลเป็นพิเศษไหม"
     * ก่อนจะตัดสินใจว่าจะส่งใครไป ไม่ใช่เห็นแค่ชื่อทริปกับช่วงวันที่
     */
    private function formatScheduleRoundDetails(TripSchedule $schedule): array
    {
        $bookings = $schedule->bookings()
            ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES)
            ->with('passengers')
            ->get();

        $passengers = $bookings->flatMap(fn (Booking $booking) => $booking->passengers);

        return [
            'departure' => $this->scheduleDepartureDetails($schedule),
            'trip' => [
                'type' => $schedule->trip?->type,
                'difficulty' => $schedule->trip?->difficulty,
                'duration_days' => $schedule->trip?->duration_days,
            ],
            'vehicle' => $schedule->vehicle ? [
                'capacity' => (int) $schedule->vehicle->capacity,
                'color' => $schedule->vehicle->color,
                'driver_name' => $schedule->vehicle->driver_name,
                'driver_phone' => $schedule->vehicle->driver_phone,
            ] : null,
            'people' => $this->schedulePeopleDetails($schedule, $bookings, $passengers),
            'money' => $this->scheduleMoneyDetails($schedule, $bookings),
            'pickups' => $this->schedulePickupDetails($schedule, $bookings),
            'care' => $this->scheduleCareDetails($passengers),
            'itinerary' => $this->scheduleItineraryDetails($schedule),
        ];
    }

    /**
     * เวลาออกเดินทางและวันที่ — departs_at เก็บ "เวลาไทย" ไว้ในคอลัมน์ชนิด UTC
     * จึงอ่านออกมาตรง ๆ ห้ามแปลงโซนเวลา และรอบที่ไม่ได้ตั้งเวลาไว้ต้องคืน null
     * ไม่ใช่เที่ยงคืนปลอม ๆ (กฎเดียวกับ TripActivityService::departTimeLabel)
     */
    private function scheduleDepartureDetails(TripSchedule $schedule): array
    {
        $today = now('Asia/Bangkok')->startOfDay();
        $departureDate = $schedule->departure_date?->copy()->startOfDay();

        return [
            'departs_at' => $schedule->departs_at?->toISOString(),
            'depart_time_label' => $schedule->departs_at?->format('H:i'),
            'departs_before_trip_day' => $schedule->departsBeforeTripDay(),
            'days_departing_early' => $schedule->daysDepartingEarly(),
            'date_label' => $schedule->dateRangeLabelThai(),
            'days_until' => $departureDate ? (int) $today->diffInDays($departureDate, false) : null,
            'is_flight' => $schedule->isFlight(),
            'is_charter' => (bool) $schedule->is_charter,
            'meeting_point' => $schedule->meeting_point,
            'meeting_time' => $schedule->meeting_time,
            'meeting_map_url' => $schedule->meeting_map_url,
            'baggage_allowance' => $schedule->baggage_allowance,
            'flights' => $schedule->flightLegs(),
        ];
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @param  Collection<int, BookingPassenger>  $passengers
     */
    private function schedulePeopleDetails(
        TripSchedule $schedule,
        Collection $bookings,
        Collection $passengers,
    ): array {
        $checkedIn = $bookings->filter(fn (Booking $booking) => (bool) $booking->checked_in);

        return [
            'passengers_count' => $passengers->count(),
            'join_trip_passengers' => $bookings->where('is_join_trip', true)
                ->sum(fn (Booking $booking) => $booking->passengers->count()),
            'confirmed_bookings' => $bookings->where('status', 'confirmed')->count(),
            'pending_bookings' => $bookings->where('status', 'pending')->count(),
            'group_bookings' => $bookings->where('is_group', true)->count(),
            'gift_bookings' => $bookings->where('is_gift', true)->count(),
            'checked_in_bookings' => $checkedIn->count(),
            // รายคน — ใบจองเดียวกันมาไม่ครบได้
            'checked_in_passengers' => $checkedIn->sum(
                fn (Booking $booking) => $booking->passengers->filter(fn ($p) => $p->checked_in_at !== null)->count()
            ),
            'not_going_passengers' => $bookings->sum(
                fn (Booking $booking) => $booking->passengers
                    ->filter(fn ($p) => $p->not_going_at !== null && $p->checked_in_at === null)
                    ->count()
            ),
            'waitlist_waiting' => $schedule->waitlistEntries()->where('status', 'waiting')->count(),
            'waitlist_offered' => $schedule->waitlistEntries()->where('status', 'offered')->count(),
            'departure_status' => $schedule->departureStatus(),
            'seats_to_guarantee' => $schedule->seatsToGuarantee(),
            'guarantee_min_seats' => $schedule->guaranteeThreshold(),
            'join_trip_enabled' => (bool) $schedule->join_trip_enabled,
            'join_trip_seats' => $schedule->join_trip_seats !== null ? (int) $schedule->join_trip_seats : null,
            'join_trip_booked_seats' => (int) $schedule->join_trip_booked_seats,
        ];
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     */
    private function scheduleMoneyDetails(TripSchedule $schedule, Collection $bookings): array
    {
        $total = (float) $bookings->sum(fn (Booking $booking) => (float) $booking->total_amount);
        $paid = (float) $bookings->sum(fn (Booking $booking) => (float) $booking->paid_amount);

        return [
            'price_per_person' => round($schedule->effective_price, 2),
            'total_amount' => round($total, 2),
            'paid_amount' => round($paid, 2),
            'outstanding_amount' => round($bookings->sum(
                fn (Booking $booking) => max(0, (float) $booking->total_amount - (float) $booking->paid_amount),
            ), 2),
            'unpaid_bookings' => $bookings->filter(
                fn (Booking $booking) => (float) $booking->paid_amount < (float) $booking->total_amount,
            )->count(),
        ];
    }

    /**
     * ใครขึ้นรถจุดไหน — จุดรับอยู่สองที่ (ใบจองและรายชื่อผู้โดยสาร) คนในใบเดียวกัน
     * ขึ้นคนละจุดได้ ค่าบนรายชื่อจึงชนะเมื่อกรอกไว้ ส่วนคนจอยทริปไม่ได้ขึ้นรถ
     * จึงไม่ถูกนับว่า "ยังไม่ระบุจุดขึ้นรถ"
     *
     * @param  Collection<int, Booking>  $bookings
     */
    private function schedulePickupDetails(TripSchedule $schedule, Collection $bookings): array
    {
        $counts = [];
        $unassigned = 0;
        $custom = [];
        $addCustom = function (string $label, ?string $status, int $heads) use (&$custom) {
            $key = $label.'|'.($status ?? '');
            $custom[$key] ??= [
                'label' => $label,
                'status' => $status,
                'passengers_count' => 0,
            ];
            $custom[$key]['passengers_count'] += $heads;
        };

        foreach ($bookings as $booking) {
            if ($booking->is_join_trip) {
                continue;
            }

            if ($booking->custom_pickup_label && $booking->passengers->isEmpty()) {
                $addCustom($booking->custom_pickup_label, $booking->custom_pickup_status, 1);

                continue;
            }

            foreach ($booking->passengers as $passenger) {
                // หมุดรายคนชนะทุกอย่าง แล้วค่อยหมุดของใบจอง แล้วค่อยจุดตายตัว
                if ($ownPin = $passenger->ownPickupPin()) {
                    $addCustom($ownPin['label'] ?: 'จุดรับที่ปักหมุดเอง', Booking::CUSTOM_PICKUP_APPROVED, 1);

                    continue;
                }

                if ($booking->custom_pickup_label) {
                    $addCustom($booking->custom_pickup_label, $booking->custom_pickup_status, 1);

                    continue;
                }

                $pointId = $passenger->pickup_point_id ?? $booking->pickup_point_id;
                if ($pointId) {
                    $counts[(int) $pointId] = ($counts[(int) $pointId] ?? 0) + 1;
                } else {
                    $unassigned++;
                }
            }

            if ($booking->passengers->isEmpty()) {
                $booking->pickup_point_id
                    ? $counts[(int) $booking->pickup_point_id] = ($counts[(int) $booking->pickup_point_id] ?? 0) + 1
                    : $unassigned++;
            }
        }

        $points = $schedule->pickupPoints()->get()->map(fn (SchedulePickupPoint $point) => [
            'id' => $point->id,
            'label' => $point->pickup_location,
            'region_label' => $point->region_label ?: $point->region,
            'pickup_time' => $point->pickup_time,
            'map_url' => $point->map_url,
            'notes' => $point->notes,
            'passengers_count' => $counts[(int) $point->id] ?? 0,
        ])->values()->all();

        return [
            'points' => $points,
            'unassigned_passengers' => $unassigned,
            'custom' => array_values($custom),
        ];
    }

    /**
     * สิ่งที่สตาฟต้องรู้ล่วงหน้าเกี่ยวกับตัวคน — แพ้อาหาร/ยา โรคประจำตัว อาหารฮาลาล
     * คืนเป็นจำนวนคนเท่านั้น รายละเอียดอ่านได้ที่ใบรายชื่อผู้โดยสาร
     *
     * @param  Collection<int, BookingPassenger>  $passengers
     */
    private function scheduleCareDetails(Collection $passengers): array
    {
        // แพ้อาหารและโรคประจำตัวถูกเข้ารหัสไว้ — แถวที่ถอดไม่ออกต้องไม่ล้มทั้งหน้า
        // จัดสตาฟ นับเป็น "ไม่มี" แล้วปล่อยให้ใบรายชื่อผู้โดยสารเป็นคนรายงานปัญหา
        $hasSecret = fn (BookingPassenger $p, string $field) => rescue(
            fn () => filled($p->{$field}),
            false,
            false,
        );

        return [
            'allergies' => $passengers->filter(fn (BookingPassenger $p) => $hasSecret($p, 'allergies'))->count(),
            'health_notes' => $passengers->filter(fn (BookingPassenger $p) => $hasSecret($p, 'health_notes'))->count(),
            'halal_food' => $passengers->filter(fn (BookingPassenger $p) => (bool) $p->halal_food)->count(),
            'missing_emergency_contact' => $passengers->filter(fn (BookingPassenger $p) => blank($p->emergency_phone))->count(),
        ];
    }

    private function scheduleItineraryDetails(TripSchedule $schedule): array
    {
        $items = $schedule->itineraryItems()->get();

        return [
            'total' => $items->count(),
            'reached' => $items->whereNotNull('reached_at')->count(),
            'next' => $items->firstWhere('reached_at', null)?->title,
        ];
    }

    private function formatScheduleStaffMember(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'nickname' => $user->nickname,
            'email' => $user->email,
            'phone' => $user->phone,
            'avatar_url' => $user->avatar_url,
            'assigned_schedules_count' => (int) ($user->assigned_schedules_count ?? 0),
            'total_staff_reviews' => (int) ($user->staff_reviews_received_count ?? 0),
            'avg_staff_rating' => $user->avg_staff_rating ? round((float) $user->avg_staff_rating, 2) : null,
            'has_staff_role' => $user->relationLoaded('roles')
                ? $user->roles->contains('name', 'staff')
                : true,
            'assigned_at' => $user->pivot?->created_at?->toISOString(),
            'released_at' => $user->pivot?->released_at
                ? Carbon::parse($user->pivot->released_at)->toISOString()
                : null,
        ];
    }

    private function usersWithRoleName(string $roleName)
    {
        return User::whereHas('roles', fn ($query) => $query->where('name', $roleName));
    }

    private function ensureRoleNameExists(string $roleName): void
    {
        if (Role::where('name', $roleName)->exists()) {
            return;
        }

        $this->ensureAssignableRole($roleName);
    }

    /** เปิด/ปิดสิทธิ์เห็นบัญชีของบริษัท โดยไม่แตะบทบาทหลักของผู้ใช้ */
    private function syncFinanceAccess(User $user, mixed $enabled): void
    {
        $this->syncExtraRole($user, 'finance', $enabled);
    }

    /**
     * เปิด/ปิดสิทธิ์ดูใบเตรียมของในแอป — ให้คนที่จัดของในโกดังได้ ไม่ว่าบทบาทหลักจะเป็นอะไร
     * (คนจัดของหลายคนเป็นแค่บัญชีลูกค้า ไม่ได้เป็นสตาฟที่ออกทริป)
     */
    private function syncPackerAccess(User $user, mixed $enabled): void
    {
        $this->syncExtraRole($user, 'packer', $enabled);
    }

    /** บทบาทเสริมที่ซ้อนบนบทบาทหลัก — null = ไม่ได้ส่งมา ปล่อยไว้ตามเดิม */
    private function syncExtraRole(User $user, string $roleName, mixed $enabled): void
    {
        if ($enabled === null) {
            return;
        }

        if ($enabled) {
            $user->assignRole($this->ensureAssignableRole($roleName));
        } else {
            // ถอดเฉพาะบทบาทที่ถืออยู่จริง — removeRole('ชื่อ') ต้องค้นบทบาทก่อน ถ้าระบบยัง
            // ไม่เคยสร้างบทบาทนี้ (finance/packer ถูกสร้างตอนเปิดสิทธิ์ครั้งแรก) จะโยน
            // RoleDoesNotExist แล้วการตั้งสิทธิ์หลักทุกครั้งพังเป็น 500
            $held = $user->roles->where('name', $roleName);
            if ($held->isNotEmpty()) {
                $user->removeRole(...$held->all());
            }
        }
    }

    private function ensureAssignableRole(string $roleName): Role
    {
        $role = Role::firstOrCreate([
            'name' => $roleName,
            'guard_name' => SpatieGuard::getDefaultName(User::class),
        ]);

        if ($role->wasRecentlyCreated) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        return $role;
    }

    // ─── Bookings ─────────────────────────────────────────────

    public function bookings(Request $request): JsonResponse
    {
        $query = Booking::with([
            'schedule.trip',
            'schedule.vehicle',
            'schedule.pickupPoints',
            'schedule.staff',
            'user',
            'passengers.options.group',
            'passengers.options.choice',
            'seats',
            'installmentPayments',
            'pickupPoint',
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('date')) {
            $query->whereDate('created_at', $request->date);
        }
        // คิวงาน "คืนเงินรอโอน" ลิงก์มาที่ ?refund_status=requested
        // "open" = ทุกใบที่เรื่องคืนเงินยังไม่ปิด (รอบัญชี / รอโอน / กำลังโอน)
        if ($request->filled('refund_status')) {
            $request->refund_status === 'open'
                ? $query->whereIn('refund_status', RefundService::OPEN_STATES)
                : $query->where('refund_status', $request->refund_status);
        }
        if ($request->filled('payment_type')) {
            $query->where('payment_type', $request->payment_type);
        }
        if ($request->filled('custom_pickup_status')) {
            $query->where('custom_pickup_status', $request->custom_pickup_status);
        }
        // ช่องทางที่จอง — 'unknown' = ใบจองก่อนมีการบันทึกช่องทาง
        if ($request->filled('source')) {
            $request->source === 'unknown'
                ? $query->whereNull('source')
                : $query->where('source', $request->source);
        }
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->whereLike('booking_ref', "%{$request->search}%")
                    ->orWhereHas('user', fn ($u) => $u->whereLike('name', "%{$request->search}%")
                        ->orWhereLike('email', "%{$request->search}%")
                        ->orWhereLike('phone', "%{$request->search}%"))
                    ->orWhereHas('passengers', fn ($p) => $p->whereLike('name', "%{$request->search}%")
                        ->orWhereLike('phone', "%{$request->search}%"))
                    ->orWhereHas('schedule.trip', fn ($trip) => $trip->whereLike('title', "%{$request->search}%"));
            });
        }
        if ($request->filled('booking_type')) {
            if ($request->booking_type === 'join_trip') {
                $query->where('is_join_trip', true);
            } elseif ($request->booking_type === 'regular') {
                $query->where(function ($q) {
                    $q->where('is_join_trip', false)->orWhereNull('is_join_trip');
                });
            }
        }

        $bookings = $query->orderByDesc('created_at')->paginate($request->get('per_page', 15));
        // สถิติทริปที่ฝังในแต่ละใบนับรวดเดียวทั้งหน้า (เดิมใบละ 5 คิวรี)
        Trip::loadListStats($bookings->getCollection()->map(fn ($b) => $b->schedule?->trip)->filter()->unique('id'));

        return $this->paginated($bookings->through(fn ($b) => (new BookingResource($b))->forStaffList()));
    }

    public function showBooking(string $ref): JsonResponse
    {
        $booking = Booking::with([
            'schedule.trip',
            'schedule.vehicle',
            'schedule.pickupPoints',
            'schedule.staff',
            'user',
            // จุดรับรายคน — แสดงและแก้ได้ทีละคนในหน้าจัดการการจอง
            'passengers.pickupPoint',
            'passengers.options.group',
            'passengers.options.choice',
            'seats',
            'installmentPayments',
            'pickupPoint',
            // เอกสารแนบ — เฉพาะหน้ารายละเอียด ไม่ใส่ในหน้ารายการ เพราะแต่ละไฟล์
            // ต้อง mint ลิงก์ signed ใหม่ทุกครั้ง
            'documents',
            // หลักฐานการยอมรับเงื่อนไข — ของที่ต้องเปิดดูเวลามีข้อพิพาท
            'termAcceptance',
        ])
            ->where('booking_ref', $ref)
            ->firstOrFail();

        return $this->success(new BookingResource($booking));
    }

    public function updateBookingStatus(Request $request, string $ref): JsonResponse
    {
        $request->validate([
            'status' => ['required', 'in:pending,confirmed,cancelled,refunded'],
            'cancellation_reason' => ['nullable', 'string'],
        ]);

        $booking = Booking::with('seats')->where('booking_ref', $ref)->firstOrFail();

        if ($request->status === 'cancelled' || $request->status === 'refunded') {
            $booking = $this->bookingService->cancelBooking($booking, $request->cancellation_reason);
            if ($request->status === 'refunded') {
                $booking->update([
                    'status' => 'refunded',
                    // ลูกค้าขอคืนเงินไว้ (รอบคนไม่ครบ) — ปิดเรื่องในคิวงาน "เงินคืนที่ต้องโอน" ด้วย
                    ...(in_array($booking->refund_status, RefundService::OPEN_STATES, true)
                        ? ['refund_status' => RefundService::REFUNDED, 'refunded_at' => now()]
                        : []),
                ]);
            }
        } else {
            $oldStatus = $booking->status;
            $booking->update(['status' => $request->status]);

            // If changed from cancelled back to active, sync seats
            if (in_array($oldStatus, ['cancelled', 'refunded'])) {
                $booking->schedule?->syncBookedSeats();
            }
        }

        // Send status change email notification to customer
        $this->mailService->sendBookingStatusChangedEmail($booking->fresh(), $request->status);
        if ($request->status !== 'cancelled') {
            // ลูกค้าต้องไม่เห็นชื่อสถานะภาษาอังกฤษของระบบ (เคยส่ง "เปลี่ยนสถานะเป็น confirmed")
            [$title, $body] = match ($request->status) {
                'refunded' => ['ดำเนินการคืนเงินแล้ว', "การจอง {$booking->booking_ref} ได้รับการคืนเงินเรียบร้อยแล้ว ดูรายละเอียดได้ในแอปครับ"],
                'confirmed' => ['ยืนยันการจองแล้ว', "การจอง {$booking->booking_ref} ได้รับการยืนยันแล้ว"],
                'pending' => ['อัปเดตสถานะการจอง', "การจอง {$booking->booking_ref} อยู่ระหว่างรอดำเนินการ ตรวจสอบรายละเอียดได้ในแอปครับ"],
                default => ['อัปเดตสถานะการจอง', "การจอง {$booking->booking_ref} มีการอัปเดตสถานะ ตรวจสอบรายละเอียดได้ในแอปครับ"],
            };
            SmartNotification::send(
                $booking->user_id,
                $request->status === 'refunded' ? 'booking_refunded' : 'booking_status_changed',
                $title,
                $body,
                [
                    'booking_ref' => $booking->booking_ref,
                    'status' => $request->status,
                    'route' => 'booking',
                ],
            );
        }

        return $this->success(new BookingResource($booking->fresh()), 'อัปเดตสถานะสำเร็จ');
    }

    /**
     * GET /admin/bookings/{ref}/refund-preview
     * คำนวณยอดคืนเงินตาม policy โดยไม่บันทึกจริง
     */
    public function refundPreview(string $ref): JsonResponse
    {
        $booking = Booking::where('booking_ref', $ref)
            ->with('schedule', 'passengers')
            ->firstOrFail();

        if (! in_array($booking->status, ['confirmed', 'cancelled'])) {
            return $this->error('สามารถดูตัวอย่างการคืนเงินได้เฉพาะการจองที่ยืนยันแล้วหรือยกเลิกแล้ว', 422);
        }

        $preview = $this->bookingService->calculateRefundAmount($booking);
        $voucher = $this->bookingService->voucherRestoreSuggestion($booking);
        $account = $booking->refund_account;

        return $this->success([
            'booking_ref' => $booking->booking_ref,
            'payment_type' => $booking->payment_type ?? 'full',
            'paid_amount' => (float) $booking->paid_amount,
            'refund_percent' => $preview['refund_percent'],
            'refund_amount' => $preview['refund_amount'],
            'policy_note' => $preview['policy_note'],
            // ลูกค้าขอคืนเงินเองจากรอบที่คนไม่ครบ — บัญชีที่เขากรอกไว้ให้โอนเข้า
            'refund_status' => RefundService::stateOf($booking) ?? $booking->refund_status,
            'refund_account' => is_array($account) && ! empty($account['number']) ? $account : null,
            'refund_requested_amount' => $booking->refund_amount !== null ? (float) $booking->refund_amount : null,
            'refund_full' => $booking->owesFullRefund(),
            'refund_note' => $booking->refund_note,
            'refund_opened_at' => $booking->refund_opened_at?->toISOString(),
            'refund_account_at' => $booking->refund_account_at?->toISOString(),
            'refund_processing_at' => $booking->refund_processing_at?->toISOString(),
            // ส่วนที่จ่ายด้วยบัตรของขวัญ — คืนกลับเข้าบัตร ไม่ใช่โอนเป็นเงิน
            'voucher_amount' => (float) $booking->voucher_amount,
            'voucher_restorable' => $voucher['remaining'],
            'voucher_restore_percent' => $voucher['percent'],
            'voucher_restore_amount' => $voucher['amount'],
        ]);
    }

    /**
     * POST /admin/bookings/{ref}/refund
     * Admin บันทึกการคืนเงิน — ยืนยันยอดและเหตุผล
     */
    public function processRefund(Request $request, string $ref): JsonResponse
    {
        $request->validate([
            'refund_amount' => ['required', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:500'],
            'refund_slip' => ['nullable', 'image', 'max:5120'],
            // ไม่ส่ง = คืนเข้าบัตรตามนโยบาย (refund-preview บอกยอดไว้แล้ว)
            'voucher_restore_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $booking = Booking::where('booking_ref', $ref)
            ->with('schedule', 'passengers')
            ->firstOrFail();

        if ($booking->status === 'refunded') {
            return $this->error('การจองนี้ถูกคืนเงินไปแล้ว', 422);
        }

        if (! in_array($booking->status, ['confirmed', 'cancelled'])) {
            return $this->error('ไม่สามารถคืนเงินการจองที่มีสถานะนี้ได้', 422);
        }

        $refundAmount = (float) $request->refund_amount;
        if ($refundAmount > (float) $booking->paid_amount) {
            return $this->error('ยอดคืนเงินต้องไม่เกิน ฿'.number_format($booking->paid_amount, 2), 422);
        }

        // Store the transfer slip on the private disk (same as payment slips).
        $slipPath = null;
        if ($request->hasFile('refund_slip')) {
            $slipPath = $request->file('refund_slip')->store('refund-slips/'.date('Y/m'), MediaDisk::slipDisk());
        }

        $voucherRestore = $request->filled('voucher_restore_amount')
            ? (float) $request->voucher_restore_amount
            : null;
        if ($voucherRestore !== null && $voucherRestore > $booking->netVoucherAmount()) {
            return $this->error('ยอดคืนเข้าบัตรของขวัญต้องไม่เกิน ฿'.number_format($booking->netVoucherAmount(), 2), 422);
        }

        $booking = $this->bookingService->processRefund(
            $booking,
            $refundAmount,
            $request->note,
            $slipPath,
            $voucherRestore,
            $request->user()?->id,
        );

        $this->mailService->sendBookingStatusChangedEmail($booking, 'refunded');

        app(RefundService::class)->notifyRefunded($booking);

        return $this->success([
            'booking_ref' => $booking->booking_ref,
            'status' => $booking->status,
            'refund_amount' => (float) $booking->refund_amount,
            'refunded_at' => $booking->refunded_at?->toISOString(),
            'refund_slip_url' => MediaDisk::slipUrl($booking->refund_slip_path),
            'voucher_restored_amount' => (float) $booking->voucher_restored_amount,
        ], 'คืนเงิน ฿'.number_format($refundAmount, 0).' สำเร็จ');
    }

    /**
     * POST /admin/bookings/{ref}/claim-link
     *
     * ส่ง SMS ลิงก์ "เปิดใช้บัญชี" ให้ลูกค้าที่ทีมงานเปิดใบจองแทนให้ ปลายทางคือหน้า
     * /claim/{token} ที่ตั้งรหัสผ่านแล้วเห็นใบจองในแอปได้เลย
     *
     * ใช้กับใบที่เจ้าของยังเป็นบัญชีเงาเท่านั้น — ใบที่ลูกค้าสมัครเองแล้วไม่ต้องใช้
     */
    public function sendBookingClaimLink(string $ref, AccountClaimService $claims): JsonResponse
    {
        $booking = Booking::with(['user', 'passengers', 'schedule.trip'])
            ->where('booking_ref', $ref)
            ->firstOrFail();

        if (! $claims->sendClaimLink($booking, force: true)) {
            return $this->error('ลูกค้ารายนี้มีบัญชีของตัวเองแล้ว ไม่ต้องส่งลิงก์เปิดใช้บัญชี', 422);
        }

        return $this->success([
            'booking_ref' => $booking->booking_ref,
            'claim_url' => $claims->claimUrl($booking->user),
            'sent_to' => $booking->user->phone,
        ], 'ส่งลิงก์เปิดใช้บัญชีให้ลูกค้าแล้ว');
    }

    /**
     * POST /admin/bookings/{ref}/trip-brief
     * ส่ง "ใบเดินทาง" ให้ลูกค้าเดี๋ยวนี้ (ปกติงานตามตารางจะส่งเองตอน D-2 18:05)
     *
     * มีไว้สำหรับตอนลูกค้าโทรมาบอกว่าไม่ได้รับ หรือทีมงานเพิ่งกรอกข้อมูลรถเสร็จ
     * แล้วอยากให้ถึงมือลูกค้าทันทีโดยไม่รอรอบถัดไป — ช่องทางเลือกเองตามข้อมูลที่
     * ลูกค้ามีเหมือนงานตามตารางทุกประการ (อีเมลจริงก่อน ไม่มีค่อย SMS)
     */
    public function sendTripBrief(string $ref, TripBriefService $briefs, MailService $mail, SmsService $sms): JsonResponse
    {
        $booking = Booking::with($briefs->relations())->where('booking_ref', $ref)->firstOrFail();

        if (! $briefs->isViewable($booking)) {
            return $this->error('ใบจองนี้ยกเลิกแล้วหรือทริปจบไปแล้ว จึงไม่มีใบเดินทางให้ส่ง', 422);
        }

        $isUpdate = $booking->brief_sent_at !== null;
        $url = $booking->briefUrl();
        $channel = null;

        if ($mail->sendTripBriefEmail($booking, $isUpdate)) {
            $channel = 'email';
        } else {
            // ส่งซ้ำด้วยมือต้องออกจริงทุกครั้ง ไม่ติดกันซ้ำของ SmsLog เพราะแอดมิน
            // กดตอนลูกค้ากำลังถืออยู่ในสาย
            $log = $sms->sendTripBrief($booking, $url, 'manual:'.now()->timestamp);
            $channel = ($log && $log->status !== 'skipped') ? 'sms' : null;
        }

        if ($channel === null) {
            return $this->error('ใบจองนี้ไม่มีทั้งอีเมลและเบอร์โทรที่ส่งถึงลูกค้าได้ กรุณาเพิ่มข้อมูลติดต่อก่อน', 422);
        }

        $booking->forceFill([
            'brief_sent_at' => now(),
            'brief_digest' => $briefs->digest($booking),
        ])->save();

        return $this->success([
            'booking_ref' => $booking->booking_ref,
            'brief_url' => $url,
            'channel' => $channel,
        ], $channel === 'email' ? 'ส่งใบเดินทางทางอีเมลแล้ว' : 'ส่งลิงก์ใบเดินทางทาง SMS แล้ว');
    }

    /**
     * POST /admin/bookings/{ref}/transfer
     * ย้ายการจองไปยังบัญชีผู้ใช้อื่น
     */
    public function transferBooking(Request $request, string $ref): JsonResponse
    {
        $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string'],
        ]);

        $booking = Booking::where('booking_ref', $ref)->firstOrFail();

        if (in_array($booking->status, ['cancelled', 'refunded'])) {
            return $this->error('ไม่สามารถย้ายการจองที่ยกเลิกแล้วหรือคืนเงินแล้วได้', 422);
        }

        $targetUser = null;
        if ($request->filled('user_id')) {
            $targetUser = User::find($request->user_id);
        } elseif ($request->filled('email')) {
            $targetUser = User::findByEmail($request->email);
        } elseif ($request->filled('phone')) {
            $targetUser = User::where('phone', $request->phone)->first();
        }

        if (! $targetUser) {
            return $this->error('ไม่พบบัญชีผู้ใช้ที่ต้องการ', 404);
        }

        if ($targetUser->id === $booking->user_id) {
            return $this->error('การจองนี้อยู่ในบัญชีนี้อยู่แล้ว', 422);
        }

        $previousUserId = $booking->user_id;
        $booking->update(['user_id' => $targetUser->id]);

        SmartNotification::send(
            $targetUser->id,
            'booking_transferred',
            'ได้รับการจองใหม่',
            "การจอง {$booking->booking_ref} ถูกโอนมาที่บัญชีของคุณแล้ว",
            ['booking_ref' => $booking->booking_ref, 'route' => 'booking'],
        );

        \Log::info('Booking transferred', [
            'booking_ref' => $booking->booking_ref,
            'from_user_id' => $previousUserId,
            'to_user_id' => $targetUser->id,
            'transferred_by' => $request->user()->id,
        ]);

        return $this->success([
            'booking_ref' => $booking->booking_ref,
            'new_user' => [
                'id' => $targetUser->id,
                'name' => $targetUser->name,
                'email' => $targetUser->email,
                'phone' => $targetUser->phone,
            ],
        ], "ย้ายการจองไปยัง {$targetUser->name} สำเร็จ");
    }

    /**
     * แอดมินแก้ยอดจน "ชำระแล้ว" ครบยอดเต็ม = ส่วนที่เหลือของมัดจำถูกจ่ายแล้ว ต้องปิดให้ด้วย
     *
     * ฟอร์มขึ้นว่า "ชำระครบแล้ว" แต่ระบบทวงจาก balance_paid_at ลูกค้าจึงยังโดนทวงซ้ำ
     * ปิดเฉพาะเมื่อการแก้ครั้งนี้ทำให้ครบ — ใบที่ยอดขัดกันอยู่ก่อนแล้วต้องให้คนตรวจ
     *
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    private function balanceClosedByEdit(Booking $booking, array $updates): array
    {
        $value = fn (string $field) => array_key_exists($field, $updates) ? $updates[$field] : $booking->{$field};

        if ($value('payment_type') !== 'deposit'
            || filled($value('balance_paid_at'))
            || (float) $value('paid_amount') <= 0) {
            return [];
        }

        $due = (float) $value('total_amount') - (float) $value('paid_amount') - (float) $value('waived_amount');
        $dueBefore = (float) $booking->total_amount - (float) $booking->paid_amount - (float) $booking->waived_amount;

        return $due < 1 && $dueBefore >= 1 ? ['balance_paid_at' => now()] : [];
    }

    public function updateBooking(Request $request, string $ref): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:pending,confirmed,cancelled,refunded'],
            'schedule_id' => ['nullable', 'exists:trip_schedules,id'],
            // ย้ายคันภายในรอบเดียวกัน (บัส → ตู้) — ว่าง = ไม่ระบุคัน (รอบที่มีรถคันเดียว)
            'vehicle_option_id' => ['nullable', 'integer', 'exists:schedule_vehicle_options,id'],
            'pickup_region' => ['nullable', 'string', 'max:100'],
            'pickup_point_id' => ['nullable', 'exists:schedule_pickup_points,id'],
            'custom_pickup_label' => ['nullable', 'string', 'max:255'],
            'custom_pickup_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:custom_pickup_lng'],
            'custom_pickup_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:custom_pickup_lat'],
            'custom_pickup_note' => ['nullable', 'string', 'max:1000'],
            'custom_pickup_price' => ['nullable', 'numeric', 'min:0'],
            'clear_custom_pickup' => ['nullable', 'boolean'],
            'is_join_trip' => ['nullable', 'boolean'],
            'is_group' => ['nullable', 'boolean'],
            'group_name' => ['nullable', 'string', 'max:255'],
            'group_notes' => ['nullable', 'string'],
            'qr_code' => ['nullable', 'string', 'max:255'],
            'checked_in' => ['nullable', 'boolean'],
            'checked_in_at' => ['nullable', 'date'],
            'cancellation_reason' => ['nullable', 'string'],
            'cancelled_at' => ['nullable', 'date'],
            'user.name' => ['nullable', 'string', 'max:255'],
            'user.email' => ['nullable', 'email', 'max:255'],
            'user.phone' => ['nullable', 'string', 'max:30'],
            'total_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            // ยอดที่ยกเว้นไม่เก็บจากลูกค้า — ลดยอดเพิ่มเติมที่แอปทวงโดยไม่ปั่นรายรับ
            'waived_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['nullable', 'string', 'max:100'],
            'payment_type' => ['nullable', 'in:full,deposit,installment'],
            'installment_count' => ['nullable', 'integer', 'min:1', 'max:12'],
            'installment_interval_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
            'balance_amount' => ['nullable', 'numeric', 'min:0'],
            'balance_due_at' => ['nullable', 'date'],
            'balance_paid_at' => ['nullable', 'date'],
            'balance_payment_ref' => ['nullable', 'string', 'max:255'],
            'balance_transfer_datetime' => ['nullable', 'date'],
            'delete_balance_slip' => ['nullable', 'boolean'],
            'balance_slip_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            'payment_ref' => ['nullable', 'string', 'max:255'],
            'paid_at' => ['nullable', 'date'],
            'transfer_datetime' => ['nullable', 'date'],
            'delete_slip' => ['nullable', 'boolean'],
            'slip_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            'seat_ids' => ['nullable', 'array'],
            'seat_ids.*' => ['nullable', 'string', 'max:30'],
            'passengers' => ['nullable', 'array'],
            'passengers.*.id' => ['nullable', 'integer', 'exists:booking_passengers,id'],
            'passengers.*.title' => ['nullable', 'string', 'max:50'],
            'passengers.*.name' => ['required_with:passengers', 'string', 'max:255'],
            'passengers.*.nickname' => ['nullable', 'string', 'max:100'],
            'passengers.*.id_card' => ['nullable', 'string', 'max:50'],
            'passengers.*.phone' => ['nullable', 'string', 'max:30'],
            'passengers.*.email' => ['nullable', 'email', 'max:255'],
            'passengers.*.blood_group' => ['nullable', 'string', 'max:20'],
            'passengers.*.allergies' => ['nullable', 'string'],
            'passengers.*.health_notes' => ['nullable', 'string'],
            'passengers.*.emergency_contact' => ['nullable', 'string', 'max:255'],
            'passengers.*.emergency_relation' => ['nullable', 'string', 'max:50'],
            'passengers.*.emergency_phone' => ['nullable', 'string', 'max:30'],
            'passengers.*.dive_cert_level' => ['nullable', 'string', 'max:255'],
            'passengers.*.cert_number' => ['nullable', 'string', 'max:255'],
            'passengers.*.weight' => ['nullable', 'numeric', 'min:0'],
            'passengers.*.halal_food' => ['nullable', 'boolean'],
            // ตัวเลือกของทริปที่คนนี้เลือก (TripOptionService) — ว่างได้ แปลว่ายังไม่ระบุ
            'passengers.*.option_choice_ids' => ['nullable', 'array', 'max:20'],
            'passengers.*.option_choice_ids.*' => ['integer'],
            // จุดรับรายคน — คนในกลุ่มเดียวกันขึ้นคนละจุดได้ (ว่าง = ตามจุดของการจอง)
            'passengers.*.pickup_point_id' => ['nullable', 'exists:schedule_pickup_points,id'],
            // หมุดรายคน — ส่ง lat/lng ว่าง = ลบหมุดของคนนี้ ไม่ส่งคีย์มาเลย = ไม่แตะ
            'passengers.*.custom_pickup_label' => ['nullable', 'string', 'max:255'],
            'passengers.*.custom_pickup_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:passengers.*.custom_pickup_lng'],
            'passengers.*.custom_pickup_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:passengers.*.custom_pickup_lat'],
            'passengers.*.custom_pickup_note' => ['nullable', 'string', 'max:1000'],
            'installments' => ['nullable', 'array'],
            'installments.*.id' => ['nullable', 'integer', 'exists:installment_payments,id'],
            'installments.*.installment_no' => ['required_with:installments', 'integer', 'min:1', 'max:12'],
            'installments.*.amount' => ['required_with:installments', 'numeric', 'min:0'],
            'installments.*.due_date' => ['nullable', 'date'],
            'installments.*.status' => ['nullable', 'in:pending,paid,failed,cancelled'],
            'installments.*.payment_method' => ['nullable', 'string', 'max:100'],
            'installments.*.payment_ref' => ['nullable', 'string', 'max:255'],
            'installments.*.paid_at' => ['nullable', 'date'],
            'installments.*.transfer_datetime' => ['nullable', 'date'],
            'installments.*.delete_slip' => ['nullable', 'boolean'],
            'installments.*.slip_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            // อุปกรณ์เช่าเพิ่มเติม — ส่ง sync_rentals=1 เพื่อเขียนทับทั้งชุด (ชุดว่าง = ลบทั้งหมด)
            'sync_rentals' => ['nullable', 'boolean'],
            'selected_rentals' => ['nullable', 'array'],
            'selected_rentals.*.key' => ['nullable', 'string', 'max:64'],
            'selected_rentals.*.name' => ['required_with:selected_rentals', 'string', 'max:255'],
            'selected_rentals.*.unit_price' => ['required_with:selected_rentals', 'numeric', 'min:0'],
            'selected_rentals.*.quantity' => ['required_with:selected_rentals', 'integer', 'min:1', 'max:50'],
            'selected_rentals.*.image_url' => ['nullable', 'string', 'max:2048'],
        ]);

        $booking = Booking::with(['user', 'passengers', 'seats', 'installmentPayments', 'schedule'])
            ->where('booking_ref', $ref)
            ->firstOrFail();

        // ที่นั่งของรอบปลายทางก่อนแก้ไข — ใช้เทียบว่าการแก้ครั้งนี้ทำให้ที่นั่งเพิ่มจนต้องแจ้งเตือนไหม
        $destinationBefore = TripSchedule::find($data['schedule_id'] ?? $booking->schedule_id);
        $destinationBefore?->syncBookedSeats();
        $bookedBeforeUpdate = $destinationBefore ? (int) $destinationBefore->booked_seats : null;

        try {
            DB::transaction(function () use ($request, $data, $booking) {
                $oldSchedule = $booking->schedule;

                // จุดรับรายคนมาก่อนจุดระดับการจองเสมอ (สตาฟ/คนขับจัดกลุ่มจากรายคน)
                // จำไว้ว่าใคร "ยืนจุดเดียวกับหัวการจอง" ก่อนแก้ เพื่อย้ายตามเมื่อแอดมิน
                // เปลี่ยนจุดรับ — คนที่เลือกจุดของตัวเองไว้ต่างหากจะไม่ถูกทับ
                // คันที่ใบนี้นั่งอยู่ก่อนแก้ — ที่นั่งผูกกับคัน (A1 ของบัสกับ A1 ของตู้
                // เป็นคนละที่) แถวที่นั่งจึงต้องย้ายตามเมื่อแอดมินเปลี่ยนคันให้
                $originalOptionId = (int) ($booking->vehicle_option_id ?? 0);
                $newOption = null;
                $optionChosen = array_key_exists('vehicle_option_id', $data);

                $originalPickupPointId = $booking->pickup_point_id ? (int) $booking->pickup_point_id : null;
                $pickupFollowerIds = $booking->passengers
                    ->filter(function ($passenger) use ($originalPickupPointId) {
                        $own = $passenger->pickup_point_id ? (int) $passenger->pickup_point_id : null;

                        return $own === null || $own === $originalPickupPointId;
                    })
                    ->pluck('id')
                    ->all();

                if ($booking->user && isset($data['user'])) {
                    $booking->user->update(array_filter([
                        'name' => $data['user']['name'] ?? null,
                        'email' => $data['user']['email'] ?? null,
                        'phone' => $data['user']['phone'] ?? null,
                    ], fn ($value) => $value !== null));
                }

                $bookingUpdates = [];
                foreach ([
                    'status', 'schedule_id', 'pickup_region', 'pickup_point_id', 'group_name', 'group_notes',
                    'qr_code', 'cancellation_reason', 'total_amount', 'paid_amount', 'waived_amount', 'payment_method',
                    'payment_type', 'installment_count', 'installment_interval_days', 'payment_ref',
                    'paid_at', 'transfer_datetime', 'cancelled_at', 'checked_in_at',
                    'deposit_amount', 'balance_amount', 'balance_due_at', 'balance_payment_ref',
                    'balance_paid_at', 'balance_transfer_datetime',
                ] as $field) {
                    if (array_key_exists($field, $data)) {
                        $bookingUpdates[$field] = $data[$field];
                    }
                }

                if (array_key_exists('is_join_trip', $data)) {
                    $bookingUpdates['is_join_trip'] = (bool) $data['is_join_trip'];
                }
                if (array_key_exists('is_group', $data)) {
                    $bookingUpdates['is_group'] = (bool) $data['is_group'];
                }

                // ย้ายคันภายในรอบ (บัส → ตู้) — ทางเดียวที่จะเอาใบจองออกจากตัวเลือก
                // ที่แอดมินอยากเลิกใช้ โดยไม่ต้องยกเลิกใบจองหรือย้ายรอบ
                if ($optionChosen) {
                    $targetScheduleId = (int) ($bookingUpdates['schedule_id'] ?? $booking->schedule_id);
                    $joinTrip = (bool) ($bookingUpdates['is_join_trip'] ?? $booking->is_join_trip);
                    $paxCount = array_key_exists('passengers', $data) && $data['passengers'] !== null
                        ? count($data['passengers'])
                        : $booking->passengers->count();

                    // จอยทริปไม่กินที่นั่งบนรถ จึงไม่มีคันให้เลือก (เหมือนตอนลูกค้าจอง)
                    if (filled($data['vehicle_option_id']) && ! $joinTrip) {
                        $newOption = ScheduleVehicleOption::where('schedule_id', $targetScheduleId)
                            ->find((int) $data['vehicle_option_id']);

                        if (! $newOption) {
                            throw new \RuntimeException('ประเภทรถที่เลือกไม่ได้อยู่ในรอบเดินทางนี้');
                        }
                    }

                    // โควตาของคันปลายทางต้องรับไหว — นับใหม่จากใบจองจริงก่อนตัดสิน
                    if ($newOption && (int) $newOption->id !== $originalOptionId && $newOption->seats !== null) {
                        TripSchedule::with('vehicleOptions')->find($targetScheduleId)?->syncVehicleOptionSeats();
                        $newOption->refresh();

                        if (! $newOption->canFit($paxCount)) {
                            throw new \RuntimeException(
                                $newOption->label.' เหลือ '.(int) $newOption->available_seats.' ที่ ไม่พอสำหรับ '.$paxCount.' ท่าน'
                            );
                        }
                    }

                    // สำเนาชื่อ/ส่วนต่างไว้บนใบจองเหมือนตอนจอง — ใบนี้ต้องอธิบายยอดของ
                    // ตัวเองได้ตลอดไปแม้ตัวเลือกจะถูกแก้ราคาหรือปิดทีหลัง
                    $bookingUpdates['vehicle_option_id'] = $newOption?->id;
                    $bookingUpdates['vehicle_option_label'] = $newOption?->label;
                    $bookingUpdates['vehicle_option_adjustment'] = $newOption ? (float) $newOption->price_adjustment : null;

                    // ส่วนต่างต่อคนเปลี่ยนตามคัน — ผู้เรียกที่ไม่ได้ส่งยอดมาเองให้ปรับให้
                    // (หน้าแอดมินคิดให้เห็นก่อนกดบันทึกและส่ง total_amount มาเสมอ)
                    $adjustmentDelta = ((float) ($newOption?->price_adjustment ?? 0)
                        - (float) ($booking->vehicle_option_adjustment ?? 0)) * $paxCount;

                    if ($adjustmentDelta != 0.0) {
                        if (! array_key_exists('total_amount', $data)) {
                            $bookingUpdates['total_amount'] = max(0, (float) $booking->total_amount + $adjustmentDelta);
                        }
                        if (! array_key_exists('balance_amount', $data) && $booking->balance_amount !== null) {
                            $bookingUpdates['balance_amount'] = max(0, (float) $booking->balance_amount + $adjustmentDelta);
                        }
                    }
                }

                // อุปกรณ์เช่า — แอดมินเพิ่ม/แก้จำนวนให้ลูกค้าที่ขอทีหลังได้ (เต็นท์ ถุงนอน หมอน)
                // เก็บเป็น snapshot เหมือนตอนจอง เพราะ catalog ของทริปแก้ราคาทีหลังได้
                $rentalNames = null;
                if ($request->boolean('sync_rentals')) {
                    $rentalSnapshots = [];
                    $rentalsTotal = 0.0;

                    foreach ($data['selected_rentals'] ?? [] as $rental) {
                        $quantity = (int) $rental['quantity'];
                        $unitPrice = (float) $rental['unit_price'];
                        $linePrice = $unitPrice * $quantity;
                        $rentalsTotal += $linePrice;

                        // แถวที่มาจากปุ่มลัดแคตตาล็อกจะพก key มาด้วย ส่วนแถวที่แอดมิน
                        // พิมพ์เองไม่มี — หาให้จากชื่อ เพื่อให้ใบเตรียมของยังแตกชุดได้
                        $name = trim($rental['name']);
                        $key = trim((string) ($rental['key'] ?? ''));
                        $option = $key !== ''
                            ? TripRentalItems::find($booking->schedule?->trip?->rental_items, $key)
                            : collect($booking->schedule?->trip?->rentalItems() ?? [])->firstWhere('name', $name);

                        $rentalSnapshots[] = [
                            'key' => (string) ($option['key'] ?? $key),
                            'name' => $name,
                            'unit_price' => $unitPrice,
                            'quantity' => $quantity,
                            'total_price' => $linePrice,
                            'image_url' => (string) ($rental['image_url'] ?? ''),
                            'parts' => TripRentalItems::normalizeParts($option['parts'] ?? []),
                        ];
                    }

                    $bookingUpdates['selected_rentals'] = $rentalSnapshots;
                    $bookingUpdates['rentals_total'] = $rentalsTotal;
                    $rentalNames = array_column($rentalSnapshots, 'name');
                }

                // จุดรับที่ปักหมุดเอง — แอดมินปักหมุด/แก้ไข/ลบได้จากหน้าแก้ไขการจอง
                $customPickupSet = false;
                if ($request->boolean('clear_custom_pickup')) {
                    $bookingUpdates['custom_pickup_label'] = null;
                    $bookingUpdates['custom_pickup_lat'] = null;
                    $bookingUpdates['custom_pickup_lng'] = null;
                    $bookingUpdates['custom_pickup_note'] = null;
                    $bookingUpdates['custom_pickup_status'] = null;
                    $bookingUpdates['custom_pickup_price'] = null;
                    $bookingUpdates['custom_pickup_reject_reason'] = null;
                    $bookingUpdates['custom_pickup_resolved_at'] = null;
                } elseif (($data['custom_pickup_lat'] ?? null) !== null && ($data['custom_pickup_lng'] ?? null) !== null) {
                    $bookingUpdates['custom_pickup_label'] = $data['custom_pickup_label'] ?? $booking->custom_pickup_label;
                    $bookingUpdates['custom_pickup_lat'] = $data['custom_pickup_lat'];
                    $bookingUpdates['custom_pickup_lng'] = $data['custom_pickup_lng'];
                    $bookingUpdates['custom_pickup_note'] = $data['custom_pickup_note'] ?? null;
                    if (array_key_exists('custom_pickup_price', $data) && $data['custom_pickup_price'] !== null) {
                        $bookingUpdates['custom_pickup_price'] = $data['custom_pickup_price'];
                    }
                    // จุดที่แอดมินปักเองถือว่าอนุมัติแล้ว (ตั้งราคาเริ่มต้น 0 หากยังไม่เคยมี)
                    if ($booking->custom_pickup_status === null) {
                        $bookingUpdates['custom_pickup_status'] = Booking::CUSTOM_PICKUP_APPROVED;
                        $bookingUpdates['custom_pickup_price'] = $bookingUpdates['custom_pickup_price'] ?? ($booking->custom_pickup_price ?? 0);
                        $bookingUpdates['custom_pickup_resolved_at'] = now();
                    }
                    // จุดปักหมุดกับจุดรับที่กำหนดไว้ใช้ร่วมกันไม่ได้ — ล้างจุดรับตายตัวออก
                    // เพื่อให้หน้าสตาฟ (buildPickupGroups) แสดงหมุดของลูกค้าได้ (เงื่อนไข ! pickup_point_id)
                    $bookingUpdates['pickup_point_id'] = null;
                    $bookingUpdates['pickup_region'] = null;
                    $customPickupSet = true;
                }
                if (array_key_exists('checked_in', $data)) {
                    $bookingUpdates['checked_in'] = (bool) $data['checked_in'];
                    if (! $bookingUpdates['checked_in']) {
                        $bookingUpdates['checked_in_at'] = null;
                    } elseif (empty($bookingUpdates['checked_in_at']) && ! $booking->checked_in_at) {
                        $bookingUpdates['checked_in_at'] = now();
                    }
                }

                if (($data['delete_slip'] ?? false) && $booking->slip_path) {
                    Storage::disk(MediaDisk::slipDisk())->delete($booking->slip_path);
                    $bookingUpdates['slip_path'] = null;
                }
                if ($request->hasFile('slip_image')) {
                    if ($booking->slip_path) {
                        Storage::disk(MediaDisk::slipDisk())->delete($booking->slip_path);
                    }
                    $bookingUpdates['slip_path'] = $request->file('slip_image')->store('slips/'.date('Y/m'), MediaDisk::slipDisk());
                }

                if (($data['delete_balance_slip'] ?? false) && $booking->balance_slip_path) {
                    Storage::disk(MediaDisk::slipDisk())->delete($booking->balance_slip_path);
                    $bookingUpdates['balance_slip_path'] = null;
                }
                if ($request->hasFile('balance_slip_image')) {
                    if ($booking->balance_slip_path) {
                        Storage::disk(MediaDisk::slipDisk())->delete($booking->balance_slip_path);
                    }
                    $bookingUpdates['balance_slip_path'] = $request->file('balance_slip_image')->store('slips/'.date('Y/m'), MediaDisk::slipDisk());
                }

                // ย้ายรอบเดินทาง (รวมข้ามทริป) — จุดรับผูกกับรอบ ถ้าไม่ย้ายตาม การจองจะยัง
                // ชี้จุดรับของรอบเดิม ทำให้เวลารับที่สตาฟเห็นตอนเช็คอินเป็นเวลาของทริปเดิม
                $newScheduleId = (int) ($bookingUpdates['schedule_id'] ?? $booking->schedule_id);
                if ($oldSchedule && $newScheduleId !== (int) $oldSchedule->id) {
                    $newSchedule = TripSchedule::with('pickupPoints')->find($newScheduleId);

                    if ($newSchedule) {
                        $pickupMap = $this->pickupPointMap($oldSchedule, $newSchedule);
                        $this->remapPassengerPickupPoints($booking, $pickupMap);

                        // แอดมินระบุจุดรับใหม่มาเอง หรือเพิ่งปักหมุด → เคารพค่าที่ส่งมา
                        if (! $customPickupSet && ! array_key_exists('pickup_point_id', $data)) {
                            $bookingUpdates = array_merge(
                                $bookingUpdates,
                                $this->resolveMovedPickup($booking, $oldSchedule, $newSchedule, $pickupMap),
                            );
                        }
                    }
                }

                $bookingUpdates = array_merge($bookingUpdates, $this->balanceClosedByEdit($booking, $bookingUpdates));

                if ($bookingUpdates) {
                    $booking->update($bookingUpdates);
                }

                // ใบแจกอุปกรณ์อ้างด้วยชื่อ — รายการที่ถูกลบ/เปลี่ยนชื่อจึงต้องเก็บกวาด
                // ไม่งั้นหน้าสตาฟจะค้างสถานะแจก/คืนของอุปกรณ์ที่ไม่มีอยู่แล้ว
                if ($rentalNames !== null) {
                    $booking->rentalHandouts()
                        ->when($rentalNames, fn ($query) => $query->whereNotIn('item_name', $rentalNames))
                        ->delete();
                }

                if (array_key_exists('passengers', $data)) {
                    $keptIds = [];
                    $optionIdsByPassenger = [];
                    foreach ($data['passengers'] ?? [] as $passengerData) {
                        $passengerId = $passengerData['id'] ?? null;
                        $payload = [
                            'title' => $passengerData['title'] ?? '',
                            'name' => $passengerData['name'],
                            'nickname' => $passengerData['nickname'] ?? null,
                            'id_card' => $passengerData['id_card'] ?? null,
                            'phone' => $passengerData['phone'] ?? null,
                            'email' => $passengerData['email'] ?? null,
                            'blood_group' => $passengerData['blood_group'] ?? null,
                            'allergies' => $passengerData['allergies'] ?? null,
                            'health_notes' => $passengerData['health_notes'] ?? null,
                            'emergency_contact' => $passengerData['emergency_contact'] ?? null,
                            'emergency_phone' => $passengerData['emergency_phone'] ?? null,
                            'dive_cert_level' => $passengerData['dive_cert_level'] ?? null,
                            'cert_number' => $passengerData['cert_number'] ?? null,
                            'weight' => $passengerData['weight'] ?? null,
                            'halal_food' => array_key_exists('halal_food', $passengerData) ? (bool) $passengerData['halal_food'] : null,
                        ];

                        // หน้าแอดมินรุ่นที่ยังไม่มีช่องนี้ต้องไม่ล้างค่าที่ลูกค้าเลือกไว้
                        if (array_key_exists('emergency_relation', $passengerData)) {
                            $payload['emergency_relation'] = $passengerData['emergency_relation'] ?: null;
                        }

                        // แอดมินระบุจุดรับให้คนนี้เอง — ค่าว่างแปลว่า "ตามจุดของการจอง"
                        if (array_key_exists('pickup_point_id', $passengerData)) {
                            $payload['pickup_point_id'] = $passengerData['pickup_point_id'] ?: null;
                        }

                        // หมุดรายคนกับจุดตายตัวรายคนใช้ร่วมกันไม่ได้ — ปักหมุดแล้วล้างจุดของคนนี้
                        if (array_key_exists('custom_pickup_lat', $passengerData)) {
                            $pinned = filled($passengerData['custom_pickup_lat'] ?? null)
                                && filled($passengerData['custom_pickup_lng'] ?? null);
                            $payload['custom_pickup_label'] = $pinned ? ($passengerData['custom_pickup_label'] ?? null) : null;
                            $payload['custom_pickup_lat'] = $pinned ? $passengerData['custom_pickup_lat'] : null;
                            $payload['custom_pickup_lng'] = $pinned ? $passengerData['custom_pickup_lng'] : null;
                            $payload['custom_pickup_note'] = $pinned ? ($passengerData['custom_pickup_note'] ?? null) : null;
                            if ($pinned) {
                                $payload['pickup_point_id'] = null;
                            }
                        }

                        $passenger = $passengerId
                            ? $booking->passengers()->whereKey($passengerId)->first()
                            : null;

                        if ($passenger) {
                            $passenger->update($payload);
                        } else {
                            $passenger = $booking->passengers()->create($payload);
                        }
                        $keptIds[] = $passenger->id;
                        // ไม่ส่งช่องนี้มา = ไม่แตะ / ส่งค่าว่างมา = ล้างให้เป็น "ยังไม่ระบุ"
                        if (array_key_exists('option_choice_ids', $passengerData)) {
                            $optionIdsByPassenger[$passenger->id] = $passengerData['option_choice_ids'] ?? [];
                        }
                    }

                    $booking->passengers()->whereNotIn('id', $keptIds ?: [0])->delete();
                    $this->applyPassengerOptions($booking, $optionIdsByPassenger, $data);
                }

                // ปักหมุดเองเป็นระดับการจอง — ล้างจุดรับรายคนที่ค้างจากจุดตายตัวเดิม
                // ไม่งั้นหน้าสตาฟจะจัดกลุ่มผู้โดยสารเข้าจุดเก่าแทนหมุด
                // แอดมินส่งจุดรับรายคนมาเอง = ค่าที่ตั้งไว้ต่อคนเป็นใหญ่ อย่าให้การ
                // ย้ายตามจุดของการจองด้านล่างมาทับสิ่งที่เพิ่งเลือกให้แต่ละคน
                $explicitPassengerPickup = collect($data['passengers'] ?? [])
                    ->contains(fn ($passengerData) => array_key_exists('pickup_point_id', $passengerData));

                if ($customPickupSet) {
                    $booking->passengers()->update(['pickup_point_id' => null]);
                } elseif (! $explicitPassengerPickup && array_key_exists('pickup_point_id', $data)) {
                    // เปลี่ยนจุดรับระดับการจอง — ผู้โดยสารที่ยังยืนจุดเดิมต้องย้ายตามด้วย
                    // ไม่งั้นหน้าสตาฟ/คนขับที่อ่านจุดรายคนก่อนจะยังเห็นจุดเก่า
                    $newPickupPointId = $data['pickup_point_id'] ? (int) $data['pickup_point_id'] : null;
                    if ($newPickupPointId !== $originalPickupPointId && $pickupFollowerIds) {
                        $booking->passengers()
                            ->whereKey($pickupFollowerIds)
                            ->update(['pickup_point_id' => $newPickupPointId]);
                    }
                }

                if (array_key_exists('seat_ids', $data)) {
                    // ล็อกรอบเดินทางก่อนแก้ที่นั่ง — ลบของเดิมแล้วค่อยตรวจ จึงไม่ติดที่นั่งตัวเอง
                    $seatSchedule = TripSchedule::lockForUpdate()->find($booking->schedule_id);
                    $booking->seats()->delete();
                    if (! ($booking->fresh()->is_join_trip)) {
                        // ที่นั่งส่งมาเรียงตามผู้โดยสาร ช่องที่เว้นว่างคือคนที่ยังไม่ระบุที่นั่ง
                        // จึงต้องคงลำดับเดิมไว้ ไม่งั้นชื่อบนที่นั่งจะเลื่อนไปคนถัดไป
                        $seatInputs = $data['seat_ids'] ?? [];
                        $newSeatIds = array_values(array_filter($seatInputs, fn ($seatId) => filled($seatId)));

                        // กันที่นั่งซ้ำภายในคำขอเดียว ก่อนตรวจกับแถวอื่น
                        $duplicateSeatIds = collect($newSeatIds)->duplicates()->unique()->values();
                        if ($duplicateSeatIds->isNotEmpty()) {
                            throw new \RuntimeException('เลือกที่นั่งซ้ำกัน: '.$duplicateSeatIds->join(', ').' กรุณาเลือกที่นั่งใหม่');
                        }

                        // ที่นั่งเหล่านี้ต้องไม่มีแถวค้างของ booking อื่นเลย (unique constraint ไม่สนสถานะ)
                        // ที่นั่งผูกกับคัน — A1 ของบัสกับ A1 ของตู้ไม่ชนกัน
                        $seatOptionId = (int) ($booking->vehicle_option_id ?? 0);

                        // ช่องนี้พิมพ์เองได้ — รหัสที่ไม่มีบนผังทำให้ผู้โดยสารหายจากผัง
                        // (รอบที่บินไปเป็นเลขที่นั่งของสายการบิน ไม่ตรวจ)
                        $unknownSeatIds = $this->seatLayoutGuard->unknownSeatIds(
                            $seatSchedule,
                            $seatOptionId ? ScheduleVehicleOption::find($seatOptionId) : null,
                            $newSeatIds,
                        );
                        if ($unknownSeatIds !== []) {
                            throw new \RuntimeException('ไม่มีที่นั่ง '.implode(', ', $unknownSeatIds).' ในผังที่นั่งของรถคันนี้');
                        }

                        $occupied = BookingSeat::where('schedule_id', $booking->schedule_id)
                            ->where('vehicle_option_id', $seatOptionId)
                            ->whereIn('seat_id', $newSeatIds)
                            ->pluck('seat_id')
                            ->unique()
                            ->values();

                        if ($occupied->isNotEmpty()) {
                            throw new \RuntimeException('ที่นั่ง '.$occupied->join(', ').' ถูกจองแล้ว');
                        }

                        $seatPassengers = $booking->passengers()->orderBy('id')->get();

                        foreach ($seatInputs as $index => $seatId) {
                            if (! filled($seatId)) {
                                continue;
                            }

                            $booking->seats()->create([
                                'schedule_id' => $booking->schedule_id,
                                'vehicle_option_id' => $seatOptionId,
                                'seat_id' => $seatId,
                                'passenger_name' => $seatPassengers->get($index)?->name,
                            ]);
                        }
                    }
                }

                // ย้ายรอบ/ย้ายคันโดยไม่ได้เลือกที่นั่งใหม่ — แถวที่นั่งยังค้างอยู่ใต้รอบและคันเดิม
                // ต้องย้ายตามไปด้วย ไม่งั้นที่นั่งค้างกินโควตาของเดิม รอบใหม่นับที่นั่งไม่ตรง
                // และที่นั่งผูกกับคัน (A1 ของบัสกับ A1 ของตู้เป็นคนละที่) ลูกค้าจะถือ
                // ที่นั่งของคันที่ไม่ได้นั่งอีกแล้ว
                $scheduleChanged = $oldSchedule && $oldSchedule->id !== $booking->schedule_id;
                $optionChanged = $optionChosen && (int) ($booking->vehicle_option_id ?? 0) !== $originalOptionId;

                if (! array_key_exists('seat_ids', $data) && ($scheduleChanged || $optionChanged)) {
                    $movingSeats = $booking->seats()
                        ->where('schedule_id', $oldSchedule?->id ?? $booking->schedule_id)
                        ->where('vehicle_option_id', $originalOptionId)
                        ->get();

                    if ($movingSeats->isNotEmpty()) {
                        $newSchedule = TripSchedule::lockForUpdate()->find($booking->schedule_id);

                        // แอดมินระบุคันมาเองในคำขอนี้ = คำสั่งตรง ไม่ต้องเดา; ย้ายรอบเฉย ๆ
                        // ให้หาคันชื่อเดียวกันในรอบปลายทาง ไม่เจอก็ไปอยู่กองรถคันเดียว
                        // ของรอบนั้น (0) พร้อมกับตัวใบจองเอง
                        if ($optionChosen) {
                            $movedOption = $newOption;
                        } else {
                            $movedOption = $newSchedule?->vehicleOptionByLabel($booking->vehicle_option_label);
                            $booking->update(['vehicle_option_id' => $movedOption?->id]);
                        }
                        $movedOptionId = (int) ($movedOption?->id ?? 0);

                        // คันที่ทีมงานจัดที่นั่งหน้างานไม่มีผังให้ลูกค้ายึด — ปล่อยที่นั่งคืน
                        // เหมือนตอนจอง แทนที่จะยกเลขที่นั่งของคันเดิมข้ามมา
                        if ($movedOption && ! $movedOption->seat_selection) {
                            $booking->seats()->whereKey($movingSeats->pluck('id'))->delete();
                        } else {
                            $taken = BookingSeat::where('schedule_id', $booking->schedule_id)
                                ->where('vehicle_option_id', $movedOptionId)
                                ->whereIn('seat_id', $movingSeats->pluck('seat_id'))
                                ->whereNot('booking_id', $booking->id)
                                ->pluck('seat_id')
                                ->unique()
                                ->values();

                            if ($taken->isNotEmpty()) {
                                throw new \RuntimeException('ที่นั่ง '.$taken->join(', ').' ปลายทางถูกจองแล้ว กรุณาเลือกที่นั่งใหม่ให้การจองนี้');
                            }

                            $booking->seats()->whereKey($movingSeats->pluck('id'))
                                ->update([
                                    'schedule_id' => $booking->schedule_id,
                                    'vehicle_option_id' => $movedOptionId,
                                ]);
                        }
                    }
                }

                // ที่นั่งบนผังผูกกับผู้โดยสารแบบ 1:1 — ลบผู้โดยสารแล้วต้องปล่อยที่นั่งคืนด้วย
                // ไม่งั้นแถวที่นั่งค้างไว้ทำให้คนอื่นจองเบอร์นั้นซ้ำไม่ได้ (unique schedule_id+seat_id)
                // แม้ booked_seats จะลดลงแล้วก็ตาม
                // ถ้าคำขอนี้ส่งที่นั่งมาเอง แถวที่นั่งเพิ่งถูกสร้างพร้อมชื่อที่ถูกต้อง
                // ตามช่องของแต่ละคนแล้ว การจับคู่ใหม่ตามลำดับจะทำให้ชื่อเพี้ยน
                // เมื่อมีคนเว้นที่นั่งว่างไว้ตรงกลาง
                $this->syncSeatRowsToPassengers(
                    $booking->fresh(['passengers', 'seats']),
                    relabel: ! array_key_exists('seat_ids', $data),
                );

                $effectiveType = $data['payment_type'] ?? $booking->payment_type;
                if ($effectiveType !== 'installment') {
                    // เปลี่ยนเป็นชำระเต็ม/มัดจำ — เคลียร์งวดผ่อนเดิมทิ้งพร้อมสลิป
                    if (array_key_exists('payment_type', $data)) {
                        foreach ($booking->installmentPayments as $payment) {
                            if ($payment->slip_path) {
                                Storage::disk(MediaDisk::slipDisk())->delete($payment->slip_path);
                            }
                        }
                        $booking->installmentPayments()->delete();
                        $booking->update([
                            'installment_count' => null,
                            'installment_interval_days' => null,
                        ]);
                    }
                } elseif (array_key_exists('installments', $data)) {
                    $keptInstallmentIds = [];
                    foreach ($data['installments'] ?? [] as $index => $installmentData) {
                        $installment = isset($installmentData['id'])
                            ? $booking->installmentPayments()->whereKey($installmentData['id'])->first()
                            : null;

                        $paymentPayload = [
                            'installment_no' => $installmentData['installment_no'],
                            'amount' => $installmentData['amount'],
                            'due_date' => $installmentData['due_date'] ?? null,
                            'status' => $installmentData['status'] ?? 'pending',
                            'payment_method' => $installmentData['payment_method'] ?? null,
                            'payment_ref' => $installmentData['payment_ref'] ?? null,
                            'paid_at' => $installmentData['paid_at'] ?? null,
                            'transfer_datetime' => $installmentData['transfer_datetime'] ?? null,
                        ];

                        if ($installment) {
                            $installment->update($paymentPayload);
                        } else {
                            $installment = $booking->installmentPayments()->create($paymentPayload);
                        }

                        if (($installmentData['delete_slip'] ?? false) && $installment->slip_path) {
                            Storage::disk(MediaDisk::slipDisk())->delete($installment->slip_path);
                            $installment->update(['slip_path' => null]);
                        }

                        $file = $request->file("installments.$index.slip_image");
                        if ($file) {
                            if ($installment->slip_path) {
                                Storage::disk(MediaDisk::slipDisk())->delete($installment->slip_path);
                            }
                            $installment->update([
                                'slip_path' => $file->store('slips/'.date('Y/m'), MediaDisk::slipDisk()),
                            ]);
                        }

                        $keptInstallmentIds[] = $installment->id;
                    }

                    $removedPayments = $booking->installmentPayments()->whereNotIn('id', $keptInstallmentIds ?: [0])->get();
                    foreach ($removedPayments as $payment) {
                        if ($payment->slip_path) {
                            Storage::disk(MediaDisk::slipDisk())->delete($payment->slip_path);
                        }
                        $payment->delete();
                    }
                }

                // โหลดตัวเลือกยานพาหนะมาด้วย เพื่อให้ตัวนับรายคัน (booked_seats ของ
                // บัส/ตู้) นับใหม่ตามไปพร้อมกัน — syncBookedSeats() แตะตัวเลือกเฉพาะ
                // เมื่อความสัมพันธ์ถูกโหลดมาแล้วเท่านั้น
                TripSchedule::with('vehicleOptions')->find($booking->fresh()->schedule_id)?->syncBookedSeats();
                if ($oldSchedule && $oldSchedule->id !== $booking->schedule_id) {
                    $oldSchedule->load('vehicleOptions');
                    $oldSchedule->syncBookedSeats();
                }
            });
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        }

        // ย้ายการจองเข้ารอบใหม่ก็ทำให้ที่นั่งรอบนั้นเพิ่ม — แจ้งเตือนเหมือนตอนลูกค้าจอง
        $destination = TripSchedule::find($booking->fresh()->schedule_id);
        if ($destination) {
            $this->seatNotifier->seatsIncreased(
                $destination->id,
                $bookedBeforeUpdate,
                (int) $destination->booked_seats,
                $booking->booking_ref,
            );
        }

        $booking = Booking::with([
            'schedule.trip',
            'schedule.vehicle',
            'schedule.pickupPoints',
            'schedule.staff',
            'user',
            'passengers.options.group',
            'passengers.options.choice',
            'seats',
            'installmentPayments',
            'pickupPoint',
        ])->where('booking_ref', $ref)->firstOrFail();

        return $this->success(new BookingResource($booking), 'อัปเดตข้อมูลการจองสำเร็จ');
    }

    /**
     * เปลี่ยนตัวเลือกของทริปให้ผู้เดินทางหลังจอง — ส่วนต่างราคาบวก/ลบเข้ายอดใบจองเมื่อ
     * คำขอนี้ไม่ได้ส่งยอดรวมมาเอง (หน้าแก้ใบจองส่งยอดที่แอดมินเห็นและยืนยันแล้วมาเสมอ)
     *
     * @param  array<int, list<int>>  $choiceIdsByPassenger
     */
    private function applyPassengerOptions(Booking $booking, array $choiceIdsByPassenger, array $data): void
    {
        $options = app(TripOptionService::class);
        if ($choiceIdsByPassenger === []) {
            // ลบผู้เดินทางออก ตัวเลือกของคนนั้นหายไปด้วย
            $options->syncTotal($booking);

            return;
        }

        $schedule = TripSchedule::lockForUpdate()->findOrFail($booking->schedule_id);
        try {
            $delta = $options->change($booking, $schedule, $choiceIdsByPassenger);
        } catch (\Exception $e) {
            throw new \RuntimeException($e->getMessage(), previous: $e);
        }

        if (abs($delta) < 0.01) {
            return;
        }
        $updates = [];
        if (! array_key_exists('total_amount', $data)) {
            $updates['total_amount'] = max(0, round((float) $booking->total_amount + $delta, 2));
        }
        if (! array_key_exists('balance_amount', $data) && $booking->balance_amount !== null) {
            $updates['balance_amount'] = max(0, round((float) $booking->balance_amount + $delta, 2));
        }
        if ($updates) {
            $booking->update($updates);
        }
    }

    /**
     * บังคับให้แถว booking_seats มีจำนวนไม่เกินผู้โดยสาร และชื่อบนที่นั่งตรงกับผู้โดยสาร
     * ที่นั่งส่วนเกิน (จากการลบผู้โดยสาร) จะถูกปล่อยคืนโดยตัดจากท้ายรายการ
     *
     * ต้องรับ booking ที่โหลด passengers + seats มาแล้ว
     */
    /**
     * @param  bool  $relabel  จับคู่ชื่อบนแถวที่นั่งกับผู้โดยสารตามลำดับใหม่ ใช้ได้เฉพาะ
     *                         ตอนที่ที่นั่งเรียงชิดกันตั้งแต่คนแรก (ไม่มีช่องเว้นกลาง)
     */
    private function syncSeatRowsToPassengers(Booking $booking, bool $relabel = true): void
    {
        if ($booking->is_join_trip) {
            return;
        }

        $passengers = $booking->passengers->sortBy('id')->values();
        $seats = $booking->seats->sortBy('id')->values();

        // ยังไม่มีผู้โดยสารเลย = ข้อมูลยังกรอกไม่ครบ ไม่ใช่การลบ จึงไม่แตะที่นั่ง
        if ($passengers->isEmpty() || $seats->isEmpty()) {
            return;
        }

        if ($seats->count() > $passengers->count()) {
            $surplus = $seats->slice($passengers->count());
            BookingSeat::whereKey($surplus->pluck('id'))->delete();
            $seats = $seats->take($passengers->count());
        }

        if (! $relabel) {
            return;
        }

        foreach ($seats as $index => $seat) {
            $name = $passengers[$index]->name;
            if ($seat->passenger_name !== $name) {
                $seat->update(['passenger_name' => $name]);
            }
        }
    }

    public function storeManualBooking(Request $request): JsonResponse
    {
        $request->validate([
            'schedule_id' => ['required', 'exists:trip_schedules,id'],
            'name' => ['nullable', 'required_without:customer_name', 'string', 'max:255'],
            'surname' => ['nullable', 'required_without:customer_name', 'string', 'max:255'],
            'customer_name' => ['nullable', 'required_without:name', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'passenger_count' => ['nullable', 'integer', 'min:1'],
            'passengers' => ['nullable', 'array', 'min:1'],
            'passengers.*.title' => ['nullable', 'string', 'max:50'],
            'passengers.*.name' => ['required_with:passengers', 'string', 'max:255'],
            'passengers.*.nickname' => ['nullable', 'string', 'max:100'],
            'passengers.*.phone' => ['nullable', 'string', 'max:20'],
            'passengers.*.email' => ['nullable', 'email', 'max:255'],
            'passengers.*.id_card' => ['nullable', 'string', 'max:100'],
            // เอกสารเดินทางของทริปต่างประเทศ — มักมาจากลิงก์ที่ลูกค้ากรอกเอง (intake)
            // แอดมินเว้นว่างได้ ระบบตามเก็บต่อเองผ่านหน้า /admin/passport-followup
            'passengers.*.nationality' => ['nullable', 'string', 'size:2'],
            'passengers.*.name_en' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z\s.\'-]+$/'],
            'passengers.*.passport_no' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9]{5,20}$/'],
            'passengers.*.passport_expires_at' => ['nullable', 'date'],
            'passengers.*.travel_document' => ['nullable', Rule::in([Trip::DOC_PASSPORT, Trip::DOC_BORDER_PASS])],
            'passengers.*.birth_date' => ['nullable', 'date', 'before:today'],
            'passengers.*.blood_group' => ['nullable', 'string', 'max:10'],
            'passengers.*.allergies' => ['nullable', 'string'],
            'passengers.*.health_notes' => ['nullable', 'string'],
            'passengers.*.emergency_contact' => ['nullable', 'string', 'max:255'],
            'passengers.*.emergency_relation' => ['nullable', 'string', 'max:50'],
            'passengers.*.emergency_phone' => ['nullable', 'string', 'max:20'],
            'passengers.*.dive_cert_level' => ['nullable', 'string', 'max:255'],
            'passengers.*.cert_number' => ['nullable', 'string', 'max:255'],
            'passengers.*.weight' => ['nullable', 'numeric', 'min:0'],
            'passengers.*.halal_food' => ['nullable', 'boolean'],
            // ตัวเลือกของทริปที่คนนี้เลือก (TripOptionService) — ว่างได้ แปลว่ายังไม่ระบุ
            'passengers.*.option_choice_ids' => ['nullable', 'array', 'max:20'],
            'passengers.*.option_choice_ids.*' => ['integer'],
            // จุดรับรายคน — กลุ่มเดียวกันขึ้นคนละจุดเป็นเรื่องปกติ
            'passengers.*.pickup_point_id' => ['nullable', 'integer'],
            // หมุดที่ลูกค้าปักเองตอนกรอกลิงก์เก็บข้อมูล — มีหมุดแล้วไม่ใช้จุดรับของรอบ
            'passengers.*.custom_pickup_label' => ['nullable', 'string', 'max:255'],
            'passengers.*.custom_pickup_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:passengers.*.custom_pickup_lng'],
            'passengers.*.custom_pickup_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:passengers.*.custom_pickup_lat'],
            'passengers.*.custom_pickup_note' => ['nullable', 'string', 'max:1000'],
            'seat_ids' => ['nullable', 'array'],
            'seat_ids.*' => ['nullable', 'string', 'max:30'],
            // อุปกรณ์ให้เช่าของทริป — ส่งมาเป็น key ของรายการ + จำนวน ราคามาจาก
            // แคตตาล็อกฝั่งเซิร์ฟเวอร์เสมอ ไม่ใช่ตัวเลขที่ฟอร์มส่งมา
            'selected_rentals' => ['nullable', 'array', 'max:50'],
            'selected_rentals.*.key' => ['required_with:selected_rentals', 'string', 'max:64'],
            'selected_rentals.*.quantity' => ['required_with:selected_rentals', 'integer', 'min:1', 'max:50'],
            'pickup_point_id' => ['nullable', 'exists:schedule_pickup_points,id'],
            'pickup_region' => ['nullable', 'string', 'max:80'],
            'vehicle_option_id' => ['nullable', 'integer', 'exists:schedule_vehicle_options,id'],
            'is_join_trip' => ['nullable', 'boolean'],
            'status' => ['required', 'in:pending,confirmed'],
            'payment_method' => ['nullable', 'string', 'max:100'],
            'payment_type' => ['nullable', 'in:full,deposit,installment'],
            'installment_count' => ['nullable', 'integer', 'min:2', 'max:'.PaymentQuote::MAX_INSTALLMENT_COUNT],
            'slip_image' => ['nullable', 'image', 'max:5120'],
            'transfer_date' => ['nullable', 'date'],
            'transfer_time' => ['nullable', 'string', 'regex:/^\d{1,2}:\d{2}(:\d{2})?$/'],
            'send_email' => ['nullable', 'boolean'],
            // ล็อกที่นั่งไว้ก่อน: ข้ามขั้นชำระเงิน แล้วกันที่นั่งไว้ให้ถึงเวลานี้
            'hold_until' => ['nullable', 'date'],
            'hold_note' => ['nullable', 'string', 'max:255'],
            // มาจากหน้า "ข้อมูลลูกค้า" — ปิดกลุ่มนั้นทันทีที่เปิดการจองให้แล้ว
            // หลายกลุ่มพร้อมกันได้ เพราะลูกค้าที่มาด้วยกันมักกดลิงก์ทีมงานคนละครั้ง
            // จนกลายเป็นคนละกลุ่ม แต่ต้องขึ้นรถคันเดียวกันและเลือกที่นั่งพร้อมกัน
            'intake_id' => ['nullable', 'exists:customer_intakes,id'],
            'intake_ids' => ['nullable', 'array', 'max:20'],
            'intake_ids.*' => ['integer', 'exists:customer_intakes,id'],
            // มาจากหน้า "คำขอเหมาทริป" — ใบจองต้องอยู่ในบัญชีของคนที่ขอ แล้วผูกกลับไปที่คำขอ
            'charter_request_id' => ['nullable', 'integer', 'exists:charter_requests,id'],
        ]);

        $charterRequest = $request->filled('charter_request_id')
            ? CharterRequest::with('user')->find($request->integer('charter_request_id'))
            : null;
        if ($charterRequest && ! in_array($charterRequest->status, [CharterRequest::STATUS_ACCEPTED, CharterRequest::STATUS_BOOKED], true)) {
            return $this->error('คำขอเหมานี้ยังไม่ได้ตอบรับใบเสนอราคา', 422);
        }

        $schedule = TripSchedule::with(['trip', 'pickupPoints', 'vehicleOptions'])->findOrFail($request->schedule_id);
        $schedule->syncBookedSeats();

        $fullName = trim($request->input('customer_name') ?: trim(($request->input('name') ?? '').' '.($request->input('surname') ?? '')));
        $passengers = collect($request->input('passengers', []))
            ->filter(fn ($passenger) => filled($passenger['name'] ?? null))
            ->values();

        if ($passengers->isEmpty()) {
            $count = (int) ($request->input('passenger_count') ?: 1);
            $passengers = collect(range(1, $count))->map(fn ($number) => [
                'title' => '',
                'name' => $number === 1 ? $fullName : "ผู้ติดตามคนที่ {$number}",
                'phone' => $number === 1 ? $request->phone : null,
                'email' => $number === 1 ? $request->input('email') : null,
            ]);
        }

        $participantCount = $passengers->count();
        $isJoinTrip = (bool) $request->boolean('is_join_trip');
        $paymentType = $request->input('payment_type', 'full');
        $isPaid = $request->status === 'confirmed';

        // โหมด "ล็อกที่นั่งไว้ก่อน" — รับได้เฉพาะใบที่ยังไม่ได้ชำระ
        $holdUntil = $isPaid ? null : $this->resolveManualHoldUntil($request->input('hold_until'), $schedule);
        if ($holdUntil && $holdUntil->gt(now()->addDays(Booking::HOLD_MAX_DAYS))) {
            return $this->error('ล็อกที่นั่งได้ไม่เกิน '.Booking::HOLD_MAX_DAYS.' วัน', 422);
        }

        if ($isJoinTrip && ! $schedule->join_trip_enabled) {
            return $this->error('รอบเดินทางนี้ยังไม่ได้เปิดจอยทริป', 422);
        }

        // จอยทริปมีโควตาแยกจากที่นั่งบนรถ (ไม่กำหนดเพดาน = ไม่จำกัด)
        if ($isJoinTrip && ! $schedule->canFitJoinTrip($participantCount)) {
            return $this->error(
                $schedule->join_trip_available_seats > 0
                    ? 'จอยทริปรอบนี้เหลือ '.$schedule->join_trip_available_seats.' ที่ ไม่พอสำหรับ '.$participantCount.' ท่าน'
                    : 'จอยทริปรอบนี้เต็มแล้ว',
                422,
            );
        }

        // ผ่อนชำระเปิดให้อัตโนมัติเมื่อเหลือเวลาพอ (PaymentQuote) ไม่มีสวิตช์ที่รอบแล้ว
        $maxInstallmentCount = $isJoinTrip ? 0 : PaymentQuote::maxInstallmentCount($schedule);

        if ($paymentType === 'installment' && $maxInstallmentCount < 2) {
            return $this->error(
                $isJoinTrip
                    ? 'จอยทริปไม่รองรับการผ่อนชำระ'
                    : 'รอบนี้ใกล้วันเดินทางเกินกว่าจะผ่อนชำระได้แล้ว',
                422,
            );
        }

        // จอยทริปมัดจำได้เหมือนจองปกติ — ติดแค่สวิตช์มัดจำของรอบ
        if ($paymentType === 'deposit' && ! $schedule->deposit_enabled) {
            return $this->error('รอบเดินทางนี้ไม่รองรับการชำระแบบมัดจำ', 422);
        }

        if (! $isJoinTrip && $schedule->available_seats < $participantCount) {
            return $this->error('ที่นั่งไม่เพียงพอสำหรับรอบเดินทางนี้', 422);
        }

        $seatIds = collect($request->input('seat_ids', []))->filter()->values();
        if (! $isJoinTrip && $seatIds->isNotEmpty()) {
            if ($seatIds->count() !== $participantCount) {
                return $this->error('จำนวนที่นั่งต้องเท่ากับจำนวนผู้เดินทาง', 422);
            }

            // กันที่นั่งซ้ำภายในคำขอเดียว — insert ตัวที่สองจะชนตัวแรกในธุรกรรมเดียวกัน
            $duplicateSeatIds = $seatIds->duplicates()->unique()->values();
            if ($duplicateSeatIds->isNotEmpty()) {
                return $this->error('เลือกที่นั่งซ้ำกัน: '.$duplicateSeatIds->join(', ').' กรุณาเลือกที่นั่งใหม่', 422);
            }

            $occupiedSeatIds = BookingSeat::where('schedule_id', $schedule->id)
                ->where('vehicle_option_id', (int) ($request->vehicle_option_id ?: 0))
                ->whereIn('seat_id', $seatIds)
                ->pluck('seat_id');

            if ($occupiedSeatIds->isNotEmpty()) {
                return $this->error('ที่นั่ง '.$occupiedSeatIds->join(', ').' ถูกจองแล้ว', 422);
            }
        }

        $pickupPoint = null;
        if (! $isJoinTrip && $request->filled('pickup_point_id')) {
            $pickupPoint = $schedule->pickupPoints->firstWhere('id', (int) $request->pickup_point_id);
            if (! $pickupPoint) {
                return $this->error('จุดรับไม่อยู่ในรอบเดินทางนี้', 422);
            }
        }

        // จุดรับรายคน — ไปรับที่รังสิตสองคน ที่ลาดพร้าวอีกคนในใบจองเดียวกันเป็น
        // เรื่องปกติ ราคาต่อคนจึงเป็นราคาของจุดที่คนนั้นขึ้น เพราะราคาจุดรับคือ
        // "ราคาต่อคนของโซนนั้น" ไม่ใช่ค่าบริการที่บวกเพิ่มจากราคารอบ
        // คนที่ไม่ได้เลือกเอง ใช้จุดรับหลักของใบจอง
        $passengerPickups = [];
        // ราคาของคนที่ปักหมุดเอง (index => ราคา) — คิดเท่าจุดรับที่ใกล้หมุดที่สุด
        // กติกาเดียวกับลูกค้าจองเองใน BookingService
        $pinPrices = [];
        foreach ($passengers as $index => $passenger) {
            if ($isJoinTrip) {
                $passengerPickups[] = null;

                continue;
            }

            if (is_numeric($passenger['custom_pickup_lat'] ?? null) && is_numeric($passenger['custom_pickup_lng'] ?? null)) {
                $pinPrices[$index] = CustomPickupPricing::resolvePrice(
                    (float) $schedule->effective_price,
                    $schedule->pickupPoints->each(fn ($point) => $point->setRelation('schedule', $schedule)),
                    (float) $passenger['custom_pickup_lat'],
                    (float) $passenger['custom_pickup_lng'],
                );
                $passengerPickups[] = null;

                continue;
            }

            $ownId = $passenger['pickup_point_id'] ?? null;
            if (blank($ownId)) {
                $passengerPickups[] = $pickupPoint;

                continue;
            }

            $own = $schedule->pickupPoints->firstWhere('id', (int) $ownId);
            if (! $own) {
                return $this->error(
                    'จุดรับของ '.($passenger['name'] ?? 'ผู้เดินทาง').' ไม่อยู่ในรอบเดินทางนี้',
                    422,
                );
            }

            $passengerPickups[] = $own;
        }

        // หัวการจองยังต้องมีจุดรับไว้ให้หน้าที่อ่านทีละใบ (ใบเสร็จ/อีเมล/สตาฟที่ยัง
        // fallback มาที่หัว) ถ้าแอดมินไม่ได้เลือกจุดหลัก ใช้จุดของคนแรกที่เลือกไว้
        $pickupPoint ??= collect($passengerPickups)->first(fn ($point) => $point !== null);

        // ประเภทรถที่แอดมินเลือกให้ลูกค้า (รอบที่วิ่งทั้งบัสและตู้) — ส่วนต่างคิด
        // ต่อคนบนราคาที่ได้จากจุดรับ เหมือนฝั่งลูกค้าใน BookingService
        $vehicleOption = null;
        if (! $isJoinTrip && $request->filled('vehicle_option_id')) {
            $vehicleOption = $schedule->vehicleOptions->firstWhere('id', (int) $request->vehicle_option_id);
            if (! $vehicleOption) {
                return $this->error('ประเภทรถที่เลือกไม่อยู่ในรอบเดินทางนี้', 422);
            }
            if (! $vehicleOption->canFit($participantCount)) {
                return $this->error($vehicleOption->label.'ของรอบนี้เหลือไม่พอสำหรับ '.$participantCount.' ท่าน', 422);
            }
        }

        if (! $isJoinTrip) {
            $unknownSeatIds = $this->seatLayoutGuard->unknownSeatIds($schedule, $vehicleOption, $seatIds);
            if ($unknownSeatIds !== []) {
                return $this->error('ไม่มีที่นั่ง '.implode(', ', $unknownSeatIds).' ในผังที่นั่งของรถคันนี้', 422);
            }
        }

        // คำขอเหมาทริปมาจากบัญชีที่ลูกค้าล็อกอินอยู่แล้ว — ใช้บัญชีนั้นตรง ๆ ไม่ต้องเดา
        // จากเบอร์/อีเมล และไม่ทับชื่อในบัญชีด้วยชื่อผู้ติดต่อของคำขอ
        $user = $charterRequest?->user
            ?? app(CustomerAccountService::class)->findOrCreate(
                $fullName,
                (string) $request->phone,
                $request->input('email'),
                mayUpdateRealAccount: true,
            );

        // ยอดรวมบวกทีละคนตามจุดที่คนนั้นขึ้น — คูณราคาเดียวด้วยจำนวนคนไม่ได้อีกแล้ว
        // เมื่อในใบเดียวกันมีหลายจุดรับ (ตรรกะเดียวกับฝั่งลูกค้าใน BookingService)
        // ราคาทุกชนิดอ่านผ่านตัวรอบ เพื่อให้แคมเปญวันพิเศษลดให้ลูกค้าที่ทีมงาน
        // จองแทนเหมือนกับลูกค้าที่กดจองเอง
        $totalAmount = $isJoinTrip
            ? ($schedule->effective_join_trip_price ?? $schedule->effective_price) * $participantCount
            : array_sum(array_map(
                fn ($point, $index) => $pinPrices[$index] ?? ($point
                    ? $schedule->pickupPriceFor((float) $point->price)
                    : (float) $schedule->effective_price),
                $passengerPickups,
                array_keys($passengerPickups),
            )) + ((float) ($vehicleOption?->price_adjustment ?? 0) * $participantCount);

        // ค่าเช่าอุปกรณ์รวมเข้ายอดก่อนคิดมัดจำ/งวดผ่อน เหมือนฝั่งลูกค้าใน
        // BookingService — ไม่งั้นมัดจำที่คิดเป็นเปอร์เซ็นต์จะไม่ตรงกันสองทาง
        $rentalQuantities = collect($request->input('selected_rentals', []))
            ->mapWithKeys(fn ($row) => [(string) ($row['key'] ?? '') => (int) ($row['quantity'] ?? 0)])
            ->all();
        $rentalCatalog = $schedule->trip?->rentalItems() ?? [];
        $selectedRentals = TripRentalItems::snapshotSelection($rentalQuantities, $rentalCatalog);

        // key ที่หาไม่เจอแปลว่าแคตตาล็อกถูกแก้ไประหว่างที่หน้านี้เปิดค้างอยู่ —
        // บันทึกเงียบ ๆ โดยไม่มีของชิ้นนั้นคือใบจองที่ยอดไม่ตรงกับที่ตกลงกับลูกค้า
        if (count($selectedRentals) !== count(array_filter($rentalQuantities, fn ($quantity) => $quantity > 0))) {
            return $this->error('อุปกรณ์เช่าที่เลือกไม่อยู่ในทริปนี้แล้ว กรุณาโหลดหน้าใหม่แล้วเลือกอีกครั้ง', 422);
        }

        $rentalsTotal = round(array_sum(array_column($selectedRentals, 'total_price')), 2);
        $totalAmount += $rentalsTotal;

        // ค่าทำ Border Pass ต่อคน — สูตรเดียวกับลูกค้าจองเอง (BorderPassFeeService)
        $borderPassFees = app(BorderPassFeeService::class)->feesForNewPassengers(
            $schedule->trip,
            $passengers->map(fn ($passenger) => [
                'travel_document' => $passenger['travel_document'] ?? null,
                'nationality' => filled($passenger['nationality'] ?? null) ? strtoupper($passenger['nationality']) : 'TH',
            ])->all(),
        );
        $borderPassTotal = round(array_sum($borderPassFees), 2);
        $totalAmount += $borderPassTotal;

        // ตัวเลือกของทริป — ทีมงานจองแทนโดยยังไม่ระบุได้ แล้วค่อยแก้ในใบจองทีหลัง
        $tripOptions = app(TripOptionService::class);
        try {
            $optionPicks = $tripOptions->resolve($schedule, $passengers->all(), required: false);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
        $optionsTotal = $tripOptions->total($optionPicks);
        $totalAmount += $optionsTotal;
        $installmentCount = null;
        $installmentIntervalDays = null;
        $installmentDueDates = [];
        $depositAmount = null;
        $balanceAmount = null;
        $balanceDueAt = null;
        $paidAmount = $isPaid ? $totalAmount : 0;

        if ($paymentType === 'installment') {
            $installmentCount = (int) ($request->input('installment_count') ?: $maxInstallmentCount);
            if ($installmentCount < 2 || $installmentCount > $maxInstallmentCount) {
                return $this->error("รอบนี้ผ่อนได้ 2-{$maxInstallmentCount} งวด", 422);
            }
            $installmentDueDates = PaymentQuote::installmentDueDates($schedule, $installmentCount);
            $installmentIntervalDays = PaymentQuote::installmentIntervalDays($schedule, $installmentCount);
            $paidAmount = $isPaid ? round($totalAmount / $installmentCount, 2) : 0;
        }

        if ($paymentType === 'deposit') {
            // ส่ง user id ไปด้วยเสมอ — ส่วนลดมัดจำตามระดับสมาชิกเป็นสิทธิ์ของลูกค้าคนนี้
            // และ PaymentQuote ฝั่งลูกค้าหักให้อยู่แล้ว ถ้าตรงนี้ไม่หัก ยอดมัดจำที่แอดมิน
            // บันทึกไว้จะไม่ตรงกับยอดที่หน้าชำระเงินของลูกค้าเรียกเก็บจริง
            $depositAmount = $schedule->resolveDepositAmount($totalAmount, $participantCount, $user->id);
            if (! $depositAmount || $depositAmount >= $totalAmount) {
                return $this->error('ไม่สามารถคำนวณยอดมัดจำสำหรับรอบเดินทางนี้', 422);
            }
            $balanceAmount = round($totalAmount - $depositAmount, 2);
            // กำหนดชำระยอดส่วนที่เหลือ: ก่อนเดินทาง 15 วัน (เหมือนฝั่งลูกค้าใน PaymentController)
            $balanceDueAt = $schedule->departure_date
                ? CarbonImmutable::parse($schedule->departure_date)->subDays(15)->startOfDay()
                : null;
            $paidAmount = $isPaid ? $depositAmount : 0;
        }

        $transferDt = $this->resolveManualTransferDatetime($request);
        if ($isPaid && (! $request->hasFile('slip_image') || ! $transferDt)) {
            return $this->error('กรุณาแนบสลิปและระบุวันเวลาที่โอนเงิน', 422);
        }
        $slipPath = null;
        if ($request->hasFile('slip_image')) {
            $slipPath = $request->file('slip_image')->store('slips/'.date('Y/m'), MediaDisk::slipDisk());
        }
        $paymentRef = $isPaid ? 'PAY-MANUAL-'.strtoupper(uniqid()) : null;

        try {
            $booking = DB::transaction(function () use (
                $request, $schedule, $user, $pickupPoint, $participantCount, $totalAmount,
                $paidAmount, $paymentType, $installmentCount, $installmentIntervalDays,
                $depositAmount, $balanceAmount, $balanceDueAt,
                $isPaid, $paymentRef, $slipPath, $transferDt, $isJoinTrip, $passengers, $seatIds,
                $holdUntil, $passengerPickups, $pinPrices, $vehicleOption, $selectedRentals, $rentalsTotal,
                $borderPassFees, $borderPassTotal, $tripOptions, $optionPicks, $optionsTotal
            ) {
                // ล็อกรอบเดินทางแล้วตรวจที่นั่งซ้ำใต้ lock — ทำให้ check-แล้ว-insert เป็น atomic
                // กัน race กับการจองอื่น (ของลูกค้า/แอดมินคนอื่น) ที่ทำให้ชน unique constraint
                $lockedSchedule = TripSchedule::lockForUpdate()->findOrFail($schedule->id);

                if (! $isJoinTrip && $seatIds->isNotEmpty()) {
                    $occupied = BookingSeat::where('schedule_id', $lockedSchedule->id)
                        ->where('vehicle_option_id', (int) ($vehicleOption?->id ?? 0))
                        ->whereIn('seat_id', $seatIds->all())
                        ->pluck('seat_id')
                        ->unique()
                        ->values();

                    if ($occupied->isNotEmpty()) {
                        throw new \RuntimeException('ที่นั่ง '.$occupied->join(', ').' ถูกจองแล้ว');
                    }
                }

                // ตัวเลือกที่จำกัดจำนวนอาจถูกคนอื่นจองไประหว่างนี้ — ตรวจอีกครั้งใต้ lock
                try {
                    $tripOptions->resolve($lockedSchedule, $passengers->all(), required: false);
                } catch (\Exception $e) {
                    throw new \RuntimeException($e->getMessage(), previous: $e);
                }

                $booking = Booking::create([
                    'booking_ref' => Booking::generateRef(),
                    'user_id' => $user->id,
                    'schedule_id' => $request->schedule_id,
                    'source' => ClientChannel::ADMIN,
                    'pickup_region' => $pickupPoint?->region ?: $request->input('pickup_region'),
                    'pickup_point_id' => $pickupPoint?->id,
                    'vehicle_option_id' => $vehicleOption?->id,
                    'vehicle_option_label' => $vehicleOption?->label,
                    'vehicle_option_adjustment' => $vehicleOption ? (float) $vehicleOption->price_adjustment : null,
                    'is_group' => $participantCount > 1,
                    'status' => $request->status,
                    'total_amount' => $totalAmount,
                    'paid_amount' => $paidAmount,
                    'payment_type' => $paymentType,
                    'installment_count' => $installmentCount,
                    'installment_interval_days' => $installmentIntervalDays,
                    'deposit_amount' => $depositAmount,
                    'balance_amount' => $balanceAmount,
                    'balance_due_at' => $balanceDueAt,
                    'payment_method' => $request->input('payment_method', 'promptpay'),
                    'payment_ref' => $paymentRef,
                    'paid_at' => $isPaid ? now() : null,
                    'slip_path' => $slipPath,
                    'transfer_datetime' => $transferDt,
                    'qr_code' => Booking::generateQrCode(),
                    'is_join_trip' => $isJoinTrip,
                    // snapshot ชุดเดียวกับที่ลูกค้าจองเองได้ — ใบเตรียมของกับหน้าแจกของ
                    // หน้างานอ่านคอลัมน์นี้ ไม่ได้อ่านว่าใบนี้เปิดมาจากทางไหน
                    'selected_rentals' => $selectedRentals ?: null,
                    'rentals_total' => $rentalsTotal,
                    'border_pass_total' => $borderPassTotal,
                    'options_total' => $optionsTotal,
                    'hold_until' => $holdUntil,
                    'hold_note' => $holdUntil ? $request->input('hold_note') : null,
                    'hold_by_id' => $holdUntil ? $request->user()?->id : null,
                ]);

                $passengerModels = $passengers->map(function ($passenger, $index) use ($booking, $passengerPickups, $pinPrices, $schedule, $borderPassFees, $tripOptions, $optionPicks) {
                    // Border Pass / ฉบับจริงหน้างาน — ทริปตัดสินว่าเก็บช่องพาสปอร์ตไหม
                    $documents = $schedule->trip->applyTravelDocument([
                        'nationality' => filled($passenger['nationality'] ?? null) ? strtoupper($passenger['nationality']) : 'TH',
                        'name_en' => filled($passenger['name_en'] ?? null) ? strtoupper(trim($passenger['name_en'])) : null,
                        'passport_no' => filled($passenger['passport_no'] ?? null) ? strtoupper(trim($passenger['passport_no'])) : null,
                        'passport_expires_at' => ($passenger['passport_expires_at'] ?? null) ?: null,
                        'travel_document' => $passenger['travel_document'] ?? null,
                    ]);

                    $model = new BookingPassenger([
                        ...$documents,
                        'booking_id' => $booking->id,
                        // แถวรายคนคือสิ่งที่หน้าสตาฟและแอปคนขับอ่านก่อนหัวการจอง
                        'pickup_point_id' => ($passengerPickups[$index] ?? null)?->id,
                        ...(isset($pinPrices[$index]) ? [
                            'custom_pickup_label' => ($passenger['custom_pickup_label'] ?? null) ?: 'จุดรับที่ลูกค้าปักหมุด',
                            'custom_pickup_lat' => (float) $passenger['custom_pickup_lat'],
                            'custom_pickup_lng' => (float) $passenger['custom_pickup_lng'],
                            'custom_pickup_note' => $passenger['custom_pickup_note'] ?? null,
                        ] : []),
                        'title' => $passenger['title'] ?? '',
                        'name' => $passenger['name'],
                        'nickname' => $passenger['nickname'] ?? null,
                        'phone' => $passenger['phone'] ?? null,
                        'email' => $passenger['email'] ?? null,
                        'id_card' => $passenger['id_card'] ?? null,
                        'birth_date' => $passenger['birth_date'] ?? null,
                        'blood_group' => $passenger['blood_group'] ?? null,
                        'allergies' => $passenger['allergies'] ?? null,
                        'health_notes' => $passenger['health_notes'] ?? null,
                        'emergency_contact' => $passenger['emergency_contact'] ?? null,
                        'emergency_relation' => $passenger['emergency_relation'] ?? null,
                        'emergency_phone' => $passenger['emergency_phone'] ?? null,
                        'dive_cert_level' => $passenger['dive_cert_level'] ?? null,
                        'cert_number' => $passenger['cert_number'] ?? null,
                        'weight' => $passenger['weight'] ?? null,
                        'halal_food' => (bool) ($passenger['halal_food'] ?? false),
                    ]);
                    // คิดไว้ใน total_amount แล้ว — ใส่ยอดก่อนบันทึก ตัวคิดเงินจะได้ไม่บวกซ้ำ
                    $model->border_pass_fee = ($borderPassFees[$index] ?? 0) > 0 ? $borderPassFees[$index] : null;
                    $model->save();
                    $tripOptions->store($model, $optionPicks[$index] ?? []);

                    return $model;
                });

                if (! $isJoinTrip && $seatIds->isNotEmpty()) {
                    foreach ($seatIds as $index => $seatId) {
                        BookingSeat::create([
                            'booking_id' => $booking->id,
                            'schedule_id' => $lockedSchedule->id,
                            'vehicle_option_id' => (int) ($vehicleOption?->id ?? 0),
                            'seat_id' => $seatId,
                            'passenger_name' => $passengerModels->get($index)?->name,
                        ]);
                    }
                }

                if ($paymentType === 'installment' && $isPaid) {
                    $perInstallment = round($totalAmount / $installmentCount, 2);
                    for ($i = 1; $i <= $installmentCount; $i++) {
                        $amount = $i === $installmentCount
                            ? round($totalAmount - ($perInstallment * ($installmentCount - 1)), 2)
                            : $perInstallment;

                        InstallmentPayment::create([
                            'booking_id' => $booking->id,
                            'installment_no' => $i,
                            'amount' => $amount,
                            'due_date' => $installmentDueDates[$i - 1],
                            'status' => $i === 1 ? 'paid' : 'pending',
                            'payment_method' => $i === 1 ? $booking->payment_method : null,
                            'payment_ref' => $i === 1 ? $paymentRef : null,
                            'paid_at' => $i === 1 ? $booking->paid_at : null,
                            'slip_path' => $i === 1 ? $slipPath : null,
                            'transfer_datetime' => $i === 1 ? $transferDt : null,
                        ]);
                    }
                }

                $lockedSchedule->syncBookedSeats();
                // รอบที่เพิ่งล็อกมายังไม่ได้โหลดตัวเลือกรถ syncBookedSeats() จึงข้ามไป
                $lockedSchedule->syncVehicleOptionSeats();

                return $booking;
            });
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        }

        $booking->load(['schedule.trip', 'schedule.vehicle', 'pickupPoint', 'user', 'passengers.pickupPoint', 'passengers.options.group', 'passengers.options.choice', 'seats', 'installmentPayments']);

        if ($request->boolean('send_email', true) && $user->email && ! $user->hasPlaceholderEmail()) {
            app(MailService::class)->sendBookingCreatedEmail($booking);
            if ($booking->status === 'confirmed') {
                app(MailService::class)->sendPaymentConfirmedEmail($booking, $paymentType);
            }
        }

        if ($booking->status === 'confirmed') {
            app(SmsService::class)->sendPaymentConfirmed($booking, $paymentType);
        }

        // ลูกค้าที่ยังไม่เคยสมัครเอง จะไม่มีทางเห็นใบจองนี้ในแอปเลยถ้าไม่ได้ลิงก์นี้ —
        // ส่งให้ตั้งแต่ตอนเปิดใบจอง ไม่ต้องรอให้ลูกค้าทักมาถามว่าทำไมแอปว่างเปล่า
        if ($user->is_shadow) {
            app(AccountClaimService::class)->sendClaimLink($booking);
        }

        $this->markIntakesBooked(
            array_merge((array) $request->input('intake_ids', []), [$request->input('intake_id')]),
            $booking,
        );

        $charterWarning = null;
        if ($charterRequest) {
            try {
                app(CharterRequestService::class)->linkBooking($charterRequest, $booking);
            } catch (\Exception $e) {
                // ใบจองเกิดแล้ว — ไม่ล้มทั้งคำขอเพราะผูกไม่ได้ บอกทีมงานให้ผูกเองทีหลัง
                $charterWarning = 'ผูกกับคำขอเหมาไม่สำเร็จ: '.$e->getMessage();
            }
        }

        $message = match (true) {
            $holdUntil !== null => 'ล็อกที่นั่งให้ลูกค้าแล้ว ถึง '.ThaiDate::shortTime($holdUntil->setTimezone('Asia/Bangkok')).' น.',
            $request->boolean('send_email', true) => 'บันทึกการจองและส่งอีเมลสำเร็จ',
            default => 'บันทึกการจองสำเร็จ',
        };

        if ($charterWarning) {
            $message .= ' — '.$charterWarning;
        }

        return $this->success(new BookingResource($booking), $message, 201);
    }

    /**
     * ปิดกลุ่มข้อมูลลูกค้าที่ถูกดึงมาเปิดการจอง
     *
     * ไม่ลบแถวทิ้งทันทีทั้งที่ข้อมูลไปอยู่บนการจองแล้ว เพราะการจองที่เพิ่งเปิด
     * อาจถูกยกเลิกในไม่กี่ชั่วโมงถัดมา แล้วจะไม่เหลืออะไรให้ดึงกลับมาใช้เลย
     * งานลบอัตโนมัติเก็บให้เองหลังจากนี้ {@see CustomerIntake::CONVERTED_RETENTION_DAYS} วัน
     */
    /**
     * ปิดกลุ่มข้อมูลลูกค้าที่ถูกดึงมาเปิดการจองใบนี้ — ปิดทุกกลุ่มที่รวมกันมา
     * ไม่งั้นกลุ่มที่เหลือจะยังค้างเป็น "ใหม่" ให้แอดมินไล่ปิดเองทีหลัง
     *
     * @param  array<int, mixed>  $intakeIds
     */
    private function markIntakesBooked(array $intakeIds, Booking $booking): void
    {
        $ids = collect($intakeIds)->reject(fn ($id) => blank($id))->map(fn ($id) => (int) $id)->unique()->all();

        if ($ids === []) {
            return;
        }

        // รูปบัตรประชาชน (Border Pass) ที่ลูกค้าแนบมากับลิงก์ — ผูกเข้าใบจองด้วยเลขบัตร
        app(BookingDocumentService::class)->adoptIntakeIdFiles(
            $booking,
            CustomerIntakePerson::whereIn('customer_intake_id', $ids)->get(),
        );

        CustomerIntake::whereIn('id', $ids)->where('status', 'new')->update([
            'status' => 'booked',
            'booking_id' => $booking->id,
            'converted_at' => now(),
            // ใบนี้ทีมงานเปิดให้ — ล้างร่องรอยว่าลูกค้าเคยกดจองเองครั้งก่อน
            // หน้ากลุ่มจะได้ไม่บอกลูกค้าว่า "คุณจองเอง" ทั้งที่ทีมงานเป็นคนเปิด
            'self_booked_at' => null,
            'updated_at' => now(),
        ]);
    }

    /**
     * POST /admin/bookings/{ref}/hold
     * ต่อเวลา/แก้เส้นตายของที่นั่งที่ทีมงานกันไว้ให้ลูกค้า
     *
     * ไม่มีทางเลือก "ปลดล็อก" โดยตั้งใจ: การจองใบนี้ถูกสร้างมานานแล้ว ถ้าล้าง
     * hold_until ทิ้ง ExpirePendingBookingsJob จะเห็นเป็นใบค้างเกินสิบนาทีแล้ว
     * ยกเลิกทันทีในนาทีถัดไป — ถ้าจะเลิกกันที่นั่งให้ใช้ยกเลิกการจองตามปกติ
     */
    public function updateBookingHold(Request $request, string $ref): JsonResponse
    {
        $request->validate([
            'hold_until' => ['required', 'date'],
            'hold_note' => ['nullable', 'string', 'max:255'],
        ]);

        $booking = Booking::with('schedule')->where('booking_ref', $ref)->firstOrFail();

        if ($booking->status !== 'pending') {
            return $this->error('ล็อกที่นั่งได้เฉพาะการจองที่ยังไม่ได้ชำระเงิน', 422);
        }

        if (! $booking->schedule) {
            return $this->error('การจองนี้ไม่มีรอบเดินทางแล้ว', 422);
        }

        $holdUntil = $this->resolveManualHoldUntil($request->input('hold_until'), $booking->schedule);

        if ($holdUntil->gt(now()->addDays(Booking::HOLD_MAX_DAYS))) {
            return $this->error('ล็อกที่นั่งได้ไม่เกิน '.Booking::HOLD_MAX_DAYS.' วัน', 422);
        }

        $booking->update([
            'hold_until' => $holdUntil,
            'hold_note' => $request->filled('hold_note') ? $request->input('hold_note') : $booking->hold_note,
            'hold_by_id' => $booking->hold_by_id ?: $request->user()?->id,
        ]);

        $booking->load(['schedule.trip', 'user', 'passengers', 'seats']);

        return $this->success(
            new BookingResource($booking),
            'ล็อกที่นั่งถึง '.ThaiDate::shortTime($holdUntil->setTimezone('Asia/Bangkok')).' น.',
        );
    }

    /**
     * เส้นตายล็อกที่นั่งที่แอดมินกรอก — ช่อง datetime-local ส่งค่าที่ไม่มีโซนเวลามา
     * ซึ่งคือเวลาไทยที่แอดมินเห็นบนจอ ไม่ใช่ UTC ตามที่ Carbon จะเดาให้
     */
    private function resolveManualHoldUntil(?string $value, TripSchedule $schedule): ?CarbonImmutable
    {
        if (! filled($value)) {
            return null;
        }

        $parsed = preg_match('/(Z|[+-]\d{2}:?\d{2})$/', $value)
            ? Carbon::parse($value)
            : Carbon::parse($value, 'Asia/Bangkok');

        return CarbonImmutable::instance(Booking::capHoldUntil($parsed->utc(), $schedule));
    }

    private function resolveManualTransferDatetime(Request $request): ?string
    {
        $date = trim((string) $request->input('transfer_date', ''));
        $time = trim((string) $request->input('transfer_time', ''));

        if ($date === '') {
            return null;
        }

        if ($time === '') {
            $time = '00:00';
        }

        $format = substr_count($time, ':') === 2 ? 'Y-m-d H:i:s' : 'Y-m-d H:i';
        $parsed = CarbonImmutable::createFromFormat($format, "{$date} {$time}");

        return $parsed ? $parsed->format('Y-m-d H:i:s') : null;
    }

    public function deleteBooking(string $ref): JsonResponse
    {
        $booking = Booking::with(['seats', 'schedule', 'installmentPayments'])->where('booking_ref', $ref)->firstOrFail();
        $schedule = $booking->schedule;
        $bookedBefore = $schedule ? (int) $schedule->booked_seats : null;

        // ลบทิ้งตรง ๆ ยอดบัตรของขวัญที่ใบนี้ใช้ไปจะหายโดยไม่มีบันทึกคืน — ให้ผ่านการ
        // ยกเลิก/คืนเงินก่อน ซึ่งคืนยอดเข้าบัตรตามกติกาและลงสมุดบัญชีของบัตรให้
        if ($booking->netVoucherAmount() > 0) {
            return $this->error(
                'การจองนี้จ่ายด้วยบัตรของขวัญ ฿'.number_format($booking->netVoucherAmount(), 2)
                .' — ยกเลิกหรือบันทึกคืนเงินก่อน ยอดจะได้คืนเข้าบัตรของลูกค้า แล้วค่อยลบ',
                422,
            );
        }

        // 1. Delete associated files
        if ($booking->slip_path) {
            Storage::disk(MediaDisk::slipDisk())->delete($booking->slip_path);
        }

        // Also delete slip for installment payments
        foreach ($booking->installmentPayments as $payment) {
            if ($payment->slip_path) {
                Storage::disk(MediaDisk::slipDisk())->delete($payment->slip_path);
            }
        }

        // 2. Delete records
        $booking->seats()->delete();
        $booking->passengers()->delete();
        $booking->installmentPayments()->delete();
        $booking->delete();
        $schedule?->syncBookedSeats();

        if ($schedule) {
            // ที่นั่งว่างคืนมา — เสนอให้คนในคิวรอก่อน แล้วค่อยประกาศให้คนทั่วไป
            // (seatsFreed เงียบเองถ้ายังมีคิวรออยู่ ไม่ให้แซงคิว)
            ProcessWaitlistJob::dispatch($schedule->id);
            $this->seatNotifier->seatsFreed(
                $schedule->id,
                $bookedBefore,
                (int) $schedule->fresh()->booked_seats,
            );
        }

        return $this->success(null, 'ลบการจองสำเร็จ');
    }

    public function manifest(int $scheduleId): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($scheduleId);
        $schedule->syncBookedSeats(); // Auto-sync count when manifest is viewed

        $passengers = BookingPassenger::whereHas('booking', function ($q) use ($scheduleId) {
            $q->where('schedule_id', $scheduleId)
                ->whereIn('status', ['confirmed', 'pending']);
        })->with(['booking.seats', 'booking.pickupPoint', 'booking.user'])->get()->map(function ($p) {
            $p->is_join_trip = $p->booking->is_join_trip ?? false;
            // รอบที่วิ่งทั้งบัสและตู้ — ใบรายชื่อต้องบอกได้ว่าใครขึ้นคันไหน
            $p->vehicle_option_label = $p->booking->vehicle_option_label;
            // ภาษาไกด์ที่ใบจองนี้เลือก (ทัวร์ครึ่งวัน) — ทีมงานเตรียมไกด์ให้ตรง
            $p->guide_language = $p->booking->guide_language;

            return $p;
        });

        $regularPassengersCount = $passengers->where('is_join_trip', false)->count();
        $joinTripPassengersCount = $passengers->where('is_join_trip', true)->count();

        return $this->success([
            'schedule' => (new TripScheduleResource($schedule))->withDriverContact(),
            'passengers' => $passengers,
            'total_passengers' => $passengers->count(),
            'regular_passengers_count' => $regularPassengersCount,
            'join_trip_passengers_count' => $joinTripPassengersCount,
            // แบบฟอร์มอุทยานที่ทริปนี้ต้องยื่น — มีเมื่อไหร่ หน้ารายชื่อโชว์ปุ่มโหลด PDF
            // ลิงก์เซ็นของคนที่ยังไม่เซ็น — ทีมงานก๊อปส่งลูกค้าทางไลน์ได้จากหน้ารายชื่อ
            'permit_links' => $this->permitLinks($schedule, $passengers),
            'permit_form' => $schedule->trip?->permitForm
                ? [
                    ...$schedule->trip->permitForm->only(['id', 'name']),
                    'sign_due_days' => $schedule->trip->permitForm->signDueDays(),
                    'requires_signature' => $schedule->trip->permitForm->requiresSignature(),
                ]
                : null,
        ]);
    }

    /**
     * @return array<int, array{url: string, share_text: string}> passenger_id => ลิงก์
     */
    private function permitLinks(TripSchedule $schedule, $passengers): array
    {
        $form = $schedule->trip?->permitForm;
        $signatures = app(PermitSignatureService::class);

        if (! $form?->requiresSignature()) {
            return [];
        }

        $links = [];
        foreach ($passengers as $p) {
            if ($p->not_going_at === null && ! $p->hasCompletedPermitForm($form)) {
                $links[$p->id] = [
                    'url' => $signatures->signUrl($p),
                    'share_text' => $signatures->shareText($p, $p->booking, $form),
                ];
            }
        }

        return $links;
    }

    // ─── Vehicles ─────────────────────────────────────────────

    public function vehicles(Request $request): JsonResponse
    {
        $query = Vehicle::withUsage()->with(['pickupPoints', 'driverUser', 'driver']);

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        // active | never_used | past — 'retired' คือชื่อเดิมของ past ส่วน active เดิมรวมรถที่
        // ยังไม่เคยใช้ด้วย (หน้าจัดการยานพาหนะกรองฝั่งหน้าเว็บ พารามิเตอร์นี้ไว้ให้ผู้เรียกอื่น)
        if ($request->filled('status')) {
            match ($request->status) {
                'retired' => $query->usage('past'),
                'active' => $query->whereNot(fn ($q) => $q->usage('past')),
                default => $query->usage($request->status),
            };
        }

        $vehicles = $query->orderBy('name')->paginate($request->get('per_page', 15));

        return $this->paginated($vehicles->through(fn ($v) => new VehicleResource($v)));
    }

    public function storeVehicle(StoreVehicleRequest $request): JsonResponse
    {
        $vehicle = new Vehicle($request->validated());

        // ถ้าเลือกคนขับจากทะเบียน ดึงชื่อ/เบอร์/รูปมาเก็บเป็น snapshot บนรถ
        $this->vehicleDriverService->applyDriverSnapshot($vehicle);
        $vehicle->save();

        return $this->success(new VehicleResource($vehicle->load(['pickupPoints', 'driverUser', 'driver'])), 'สร้างยานพาหนะสำเร็จ', 201);
    }

    public function updateVehicle(StoreVehicleRequest $request, int $id): JsonResponse
    {
        $vehicle = Vehicle::findOrFail($id);
        $previousPinAccountId = $vehicle->driver_user_id;
        $previousDriverId = $vehicle->driver_id;
        $vehicle->fill($request->validated());

        // ถ้าเลือกคนขับจากทะเบียน ดึงชื่อ/เบอร์/รูป (และบัญชีรหัส GPS ของเขา) มาทับบนรถ
        $this->vehicleDriverService->applyDriverSnapshot($vehicle);
        // เลิกผูก/เปลี่ยนคนขับแล้วต้องไม่ค้างบัญชีของคนเดิมไว้ ไม่งั้นเขายังเห็นรถคันนี้ในแอป
        $this->vehicleDriverService->detachInheritedPinAccount($vehicle, $previousDriverId);

        // ผัง/ชนิด/ความจุของรถคือผังของทุกรอบที่ใช้รถคันนี้ — แก้แล้วที่นั่งที่ขายไป
        // ต้องยังอยู่บนผังครบ ไม่งั้นลูกค้าหายจากผังและผังโชว์ที่ว่างทั้งที่รอบเต็ม
        try {
            $this->seatLayoutGuard->guard(
                fn () => $this->seatLayoutGuard->upcomingSchedulesUsingVehicle($vehicle->id),
                fn () => $vehicle->save(),
            );
        } catch (SeatLayoutConflict $e) {
            return $this->error($e->getMessage(), 422);
        }

        // ย้ายไปใช้บัญชีของคนขับในทะเบียนแล้ว บัญชีเดิมของรถคันนี้อาจไม่เหลือใครใช้
        if ($previousPinAccountId && $previousPinAccountId !== $vehicle->driver_user_id) {
            $this->vehicleDriverService->releaseOrphanedPin($previousPinAccountId);
        }

        // ซิงก์ชื่อ/เบอร์ของบัญชีคนขับที่ผูกไว้ ให้ตรงกับข้อมูลรถที่เพิ่งแก้
        $this->vehicleDriverService->syncDriverProfile($vehicle);

        return $this->success(new VehicleResource($vehicle->fresh()->load(['pickupPoints', 'driverUser', 'driver'])), 'อัปเดตยานพาหนะสำเร็จ');
    }

    /**
     * ตั้ง/เปลี่ยนรหัสส่ง GPS (PIN) ของคนขับประจำรถ — ใช้ล็อกอินที่ /driver/track
     */
    public function setVehicleDriverPin(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'driver_pin' => ['required', 'string', 'regex:/^\d{4,8}$/'],
        ]);

        $vehicle = Vehicle::findOrFail($id);

        try {
            $this->vehicleDriverService->setPin($vehicle, $validated['driver_pin']);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            new VehicleResource($vehicle->fresh()->load(['pickupPoints', 'driverUser', 'driver'])),
            'ตั้งรหัสส่ง GPS สำเร็จ',
        );
    }

    /**
     * สร้าง QR ให้คนขับสแกนเข้าแอปโดยไม่ต้องพิมพ์ PIN — ใช้ได้ครั้งเดียว หมดอายุใน 24 ชม.
     */
    public function createVehicleDriverLoginQr(int $id): JsonResponse
    {
        $vehicle = Vehicle::findOrFail($id);
        $driver = $vehicle->driverUser;

        if (! $driver || ! $driver->driver_pin_hash) {
            return $this->error('รถคันนี้ยังไม่มีบัญชีคนขับ กรุณาตั้งรหัสส่ง GPS ก่อน', 422);
        }

        $issued = $this->driverLoginCodes->issue($driver);

        return $this->success([
            'code' => $issued['code'],
            'expires_at' => $issued['expires_at']->toISOString(),
            'expires_at_label' => ThaiDate::full($issued['expires_at']).' เวลา '.$issued['expires_at']->format('H:i').' น.',
            'expires_in_seconds' => DriverLoginCodeService::TTL_HOURS * 3600,
            'driver_name' => $driver->name,
            'vehicle_name' => $vehicle->name,
        ], 'สร้าง QR เข้าสู่ระบบสำเร็จ');
    }

    /**
     * ลบรหัสส่ง GPS ของคนขับประจำรถ
     */
    public function clearVehicleDriverPin(int $id): JsonResponse
    {
        $vehicle = Vehicle::findOrFail($id);
        $this->vehicleDriverService->clearPin($vehicle);

        return $this->success(
            new VehicleResource($vehicle->fresh()->load(['pickupPoints', 'driverUser', 'driver'])),
            'ลบรหัสส่ง GPS แล้ว',
        );
    }

    public function deleteVehicle(int $id): JsonResponse
    {
        $vehicle = Vehicle::findOrFail($id);

        if ($vehicle->isInUse()) {
            return $this->error('ไม่สามารถลบยานพาหนะที่มีรอบเดินทางอยู่', 422);
        }

        $this->destroyVehicle($vehicle);

        return $this->success(null, 'ลบยานพาหนะสำเร็จ');
    }

    /**
     * เคลียร์รถทีละหลายคัน — ลบได้เฉพาะคันที่ไม่มีรอบที่ยังไม่จบ (เกณฑ์เดียวกับลบทีละคัน)
     * คันที่ยังมีงานจะถูกข้ามและบอกกลับมา ไม่ทำให้ทั้งชุดล้ม
     *
     * ส่ง `ids` = ลบคันที่เลือก · ส่ง `status` (+ `type`) = เคลียร์ทั้งกองฝั่งเซิร์ฟเวอร์
     * (never_used | past | inactive = ทั้งสองกอง) ไม่ต้องให้หน้าเว็บไล่ส่ง id ทีละคัน
     */
    public function bulkDeleteVehicles(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required_without:status', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'distinct'],
            'status' => ['required_without:ids', 'string', Rule::in(['never_used', 'past', 'inactive'])],
            'type' => ['nullable', 'string', Rule::in(Vehicle::TYPES)],
        ]);

        $query = isset($validated['ids'])
            ? Vehicle::whereIn('id', $validated['ids'])
            : Vehicle::usage($validated['status'])
                ->when($validated['type'] ?? null, fn ($q, $type) => $q->where('type', $type));

        $deleted = 0;
        $skipped = [];

        foreach ($query->get() as $vehicle) {
            if ($vehicle->isInUse()) {
                $skipped[] = ['id' => $vehicle->id, 'name' => $vehicle->name];

                continue;
            }

            $this->destroyVehicle($vehicle);
            $deleted++;
        }

        $message = "ลบยานพาหนะแล้ว {$deleted} คัน";
        if ($skipped) {
            $message .= ' · ข้าม '.count($skipped).' คันที่ยังมีรอบเดินทางอยู่';
        }

        return $this->success(['deleted' => $deleted, 'skipped' => $skipped], $message);
    }

    private function destroyVehicle(Vehicle $vehicle): void
    {
        // คืนรหัสหลังลบ ถ้าไม่มีรถคันอื่นและไม่มีคนขับในทะเบียนใช้บัญชีนั้นแล้ว
        // (ลบรถหนึ่งคันต้องไม่ไปล้างรหัสของคนขับที่ยังขับคันอื่นอยู่)
        $pinAccountId = $vehicle->driver_user_id;

        $vehicle->delete();

        $this->vehicleDriverService->releaseOrphanedPin($pinAccountId);
    }

    // ─── Drivers (ทะเบียนคนขับ) ───────────────────────────────

    public function drivers(Request $request): JsonResponse
    {
        $today = now('Asia/Bangkok')->toDateString();

        // ดึงข้อมูลรถและการใช้งานมาให้ครบในรอบเดียว — หน้าทะเบียนคนขับต้องตอบได้ทันที
        // ว่าคนขับคนนี้ขับรถคันไหน ทะเบียนอะไร และยังถูกใช้งานอยู่หรือเปล่า
        $query = Driver::withCount('vehicles')
            ->with(['pinUser', 'vehicles' => fn ($q) => $q->orderBy('name')->with('driverUser')])
            ->withMax(
                ['schedules as last_trip_date' => fn ($q) => $q->whereDate('return_date', '<', $today)],
                'return_date',
            )
            ->withCount(['schedules as upcoming_trips_count' => fn ($q) => $q->whereDate('departure_date', '>=', $today)]);

        if ($request->filled('search')) {
            $term = '%'.$request->search.'%';
            $query->where(fn ($q) => $q->where('name', 'like', $term)
                ->orWhere('phone', 'like', $term)
                ->orWhere('license_number', 'like', $term)
                ->orWhereHas('vehicles', fn ($v) => $v->where('name', 'like', $term)->orWhere('license_plate', 'like', $term)));
        }

        if ($request->boolean('active_only')) {
            $query->where('is_active', true);
        }

        // คนขับที่ยังไม่ผูกรถ = ลบได้ (deleteDriver กันไม่ให้ลบคนที่ยังผูกรถอยู่)
        if ($request->boolean('unlinked_only')) {
            $query->whereDoesntHave('vehicles');
        }

        $drivers = $query->orderBy('name')->paginate($request->get('per_page', 20));

        return $this->paginated($drivers->through(fn ($d) => new DriverResource($d)));
    }

    public function storeDriver(Request $request): JsonResponse
    {
        $driver = Driver::create($this->validateDriver($request));

        return $this->success(
            new DriverResource($driver->fresh()->load('pinUser')->loadCount('vehicles')),
            'เพิ่มคนขับสำเร็จ',
            201,
        );
    }

    public function updateDriver(Request $request, int $id): JsonResponse
    {
        $driver = Driver::findOrFail($id);
        $driver->update($this->validateDriver($request));

        // อัปเดต snapshot บนรถทุกคันที่ผูกคนขับคนนี้ + ซิงก์บัญชี PIN
        $driver->vehicles()->get()->each(function (Vehicle $vehicle) {
            $this->vehicleDriverService->applyDriverSnapshot($vehicle);
            $vehicle->save();
            $this->vehicleDriverService->syncDriverProfile($vehicle);
        });

        return $this->success(
            new DriverResource($driver->fresh()->load('pinUser')->loadCount('vehicles')),
            'อัปเดตคนขับสำเร็จ',
        );
    }

    public function deleteDriver(int $id): JsonResponse
    {
        $driver = Driver::withCount('vehicles')->findOrFail($id);

        if ($driver->vehicles_count > 0) {
            return $this->error('ไม่สามารถลบคนขับที่ยังผูกกับรถอยู่ กรุณาเปลี่ยนคนขับของรถก่อน', 422);
        }

        // เอกสารประจำตัวไม่ควรค้างอยู่บนดิสก์หลังลบคนขับออกจากทะเบียนแล้ว
        if ($driver->license_photo) {
            Storage::disk(MediaDisk::slipDisk())->delete($driver->license_photo);
        }

        $driver->delete();

        return $this->success(null, 'ลบคนขับสำเร็จ');
    }

    /**
     * อัปโหลดรูปใบขับขี่ — เก็บบนดิสก์ส่วนตัวเหมือนสลิป ไม่ใช่คลังมีเดียสาธารณะ
     * เพราะเป็นเอกสารประจำตัว ส่งกลับเป็นลิงก์เซ็นชื่ออายุสั้น
     */
    public function uploadDriverLicensePhoto(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'license_photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ]);

        $driver = Driver::findOrFail($id);

        if ($driver->license_photo) {
            Storage::disk(MediaDisk::slipDisk())->delete($driver->license_photo);
        }

        $path = $request->file('license_photo')
            ->store(Driver::DOCUMENT_FOLDER.'/'.date('Y/m'), MediaDisk::slipDisk());

        $driver->forceFill(['license_photo' => $path])->save();

        return $this->success(
            new DriverResource($driver->fresh()->load('pinUser')->loadCount('vehicles')),
            'อัปโหลดรูปใบขับขี่สำเร็จ',
        );
    }

    public function deleteDriverLicensePhoto(int $id): JsonResponse
    {
        $driver = Driver::findOrFail($id);

        if ($driver->license_photo) {
            Storage::disk(MediaDisk::slipDisk())->delete($driver->license_photo);
            $driver->forceFill(['license_photo' => null])->save();
        }

        return $this->success(
            new DriverResource($driver->fresh()->load('pinUser')->loadCount('vehicles')),
            'ลบรูปใบขับขี่แล้ว',
        );
    }

    private function validateDriver(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'photo' => ['nullable', 'string', 'max:500'],
            'line_id' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],

            'license_number' => ['nullable', 'string', 'max:50'],
            'license_type' => ['nullable', 'string', 'max:50'],
            // ใบที่หมดอายุไปแล้วยังบันทึกได้ — ต้องคีย์ของจริงเพื่อให้ระบบเตือนว่าขาดอายุ
            'license_expires_at' => ['nullable', 'date'],

            'id_card' => ['nullable', 'string', 'max:20'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'address' => ['nullable', 'string', 'max:500'],
            'emergency_contact' => ['nullable', 'string', 'max:100'],
            'emergency_phone' => ['nullable', 'string', 'max:20'],
        ], [
            'birth_date.before' => 'วัน/เดือน/ปีเกิดไม่ถูกต้อง',
        ]);
    }

    // ─── Vehicle Pickup Points ────────────────────────────────

    public function vehiclePickupPoints(int $vehicleId): JsonResponse
    {
        $vehicle = Vehicle::findOrFail($vehicleId);
        $points = $vehicle->pickupPoints()->orderBy('sort_order')->orderBy('id')->get();

        return $this->success($points->map(fn ($p) => [
            'id' => $p->id,
            'region' => $p->region,
            'region_label' => $p->region_label,
            'pickup_location' => $p->pickup_location,
            'map_url' => $p->map_url,
            'image_url' => $p->image_url,
            'latitude' => $p->latitude,
            'longitude' => $p->longitude,
            'notes' => $p->notes,
            'sort_order' => $p->sort_order,
        ]));
    }

    public function storeVehiclePickupPoint(Request $request, int $vehicleId): JsonResponse
    {
        Vehicle::findOrFail($vehicleId);

        $validated = $request->validate([
            'region' => ['required', 'string', 'max:50'],
            'region_label' => ['required', 'string', 'max:100'],
            'pickup_location' => ['required', 'string', 'max:255'],
            'map_url' => ['nullable', 'url', 'max:500'],
            'image_url' => ['nullable', 'url', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $validated['vehicle_id'] = $vehicleId;

        $point = VehiclePickupPoint::create($validated);

        return $this->success([
            'id' => $point->id,
            'region' => $point->region,
            'region_label' => $point->region_label,
            'pickup_location' => $point->pickup_location,
            'map_url' => $point->map_url,
            'image_url' => $point->image_url,
            'latitude' => $point->latitude,
            'longitude' => $point->longitude,
            'notes' => $point->notes,
            'sort_order' => $point->sort_order,
        ], 'เพิ่มจุดรับผู้โดยสารสำเร็จ', 201);
    }

    public function updateVehiclePickupPoint(Request $request, int $vehicleId, int $pointId): JsonResponse
    {
        $point = VehiclePickupPoint::where('vehicle_id', $vehicleId)->findOrFail($pointId);

        $validated = $request->validate([
            'region' => ['sometimes', 'string', 'max:50'],
            'region_label' => ['sometimes', 'string', 'max:100'],
            'pickup_location' => ['sometimes', 'string', 'max:255'],
            'map_url' => ['nullable', 'url', 'max:500'],
            'image_url' => ['nullable', 'url', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $point->update($validated);

        return $this->success([
            'id' => $point->id,
            'region' => $point->region,
            'region_label' => $point->region_label,
            'pickup_location' => $point->pickup_location,
            'map_url' => $point->map_url,
            'image_url' => $point->image_url,
            'latitude' => $point->latitude,
            'longitude' => $point->longitude,
            'notes' => $point->notes,
            'sort_order' => $point->sort_order,
        ], 'อัปเดตจุดรับผู้โดยสารสำเร็จ');
    }

    public function deleteVehiclePickupPoint(int $vehicleId, int $pointId): JsonResponse
    {
        $point = VehiclePickupPoint::where('vehicle_id', $vehicleId)->findOrFail($pointId);
        $point->delete();

        return $this->success(null, 'ลบจุดรับผู้โดยสารสำเร็จ');
    }

    // ─── Users ────────────────────────────────────────────────

    public function users(Request $request): JsonResponse
    {
        $query = User::withCount(['bookings', 'assignedSchedules'])->with('roles');

        // บัญชีคนขับ (role: driver) ใช้แค่ PIN ส่ง GPS — จัดการในหน้ายานพาหนะ ไม่แสดงที่นี่
        $query->whereDoesntHave('roles', fn ($r) => $r->where('name', VehicleDriverService::DRIVER_ROLE));

        if ($request->filled('role')) {
            $requestedRole = $request->role;
            if ($requestedRole === 'customer') {
                // Customers = users with no Spatie role, or explicitly assigned 'customer' role
                $query->where(function ($q) {
                    $q->whereDoesntHave('roles')
                        ->orWhereHas('roles', fn ($r) => $r->where('name', 'customer'));
                });
            } else {
                try {
                    $query->role($requestedRole);
                } catch (RoleDoesNotExist $e) {
                    // Role not created yet — return empty set without throwing
                    $query->whereRaw('0 = 1');
                }
            }
        }
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->whereLike('name', "%{$request->search}%")
                    ->orWhereLike('email', "%{$request->search}%")
                    ->orWhereLike('phone', "%{$request->search}%");
            });
        }

        $users = $query->orderByDesc('created_at')->paginate($request->get('per_page', 15));

        return $this->paginated($users->through(function ($user) {
            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar_url' => $user->avatar_url,
                'social_provider' => $user->social_provider,
                'roles' => $user->roles->pluck('name'),
                'finance_access' => $user->roles->contains('name', 'finance'),
                'packer_access' => $user->roles->contains('name', 'packer'),
                'staff_day_rate' => $user->staff_day_rate !== null ? (float) $user->staff_day_rate : null,
                'has_driver_pin' => ! empty($user->driver_pin_hash),
                'bookings_count' => $user->bookings_count,
                'assigned_schedules_count' => $user->assigned_schedules_count,
                'created_at' => $user->created_at?->toISOString(),
            ];
        }));
    }

    public function staffUsers(Request $request): JsonResponse
    {
        $this->ensureRoleNameExists('staff');

        $hasAssignmentsTable = Schema::hasTable('schedule_staff_assignments');
        $hasReviewsTable = Schema::hasTable('staff_reviews');

        $query = $this->usersWithRoleName('staff');

        if ($hasAssignmentsTable) {
            $query->withCount('assignedSchedules');
        }

        if ($hasReviewsTable) {
            $query->withCount('staffReviewsReceived')
                ->withAvg('staffReviewsReceived as avg_staff_rating', 'rating');
        }

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->whereLike('name', "%{$request->search}%")
                    ->orWhereLike('email', "%{$request->search}%")
                    ->orWhereLike('phone', "%{$request->search}%");
            });
        }

        $staff = $query->orderBy('name')->paginate($request->get('per_page', 30));

        return $this->paginated($staff->through(fn ($user) => [
            'id' => $user->id,
            'name' => $user->name,
            'nickname' => $user->nickname,
            'email' => $user->email,
            'phone' => $user->phone,
            'avatar_url' => $user->avatar_url,
            'assigned_schedules_count' => $user->assigned_schedules_count ?? 0,
            'total_staff_reviews' => $user->staff_reviews_received_count ?? 0,
            'avg_staff_rating' => $user->avg_staff_rating ? round((float) $user->avg_staff_rating, 2) : null,
        ]));
    }

    public function staffRoster(Request $request): JsonResponse
    {
        $from = $request->filled('from')
            ? Carbon::parse($request->from)->startOfDay()
            : now()->startOfDay();

        $to = $request->filled('to')
            ? Carbon::parse($request->to)->endOfDay()
            : $from->copy()->addDays(29)->endOfDay();

        if (! Schema::hasTable('schedule_staff_assignments')) {
            return $this->success(['staff' => [], 'schedules' => [], 'assignments' => []]);
        }

        $schedules = TripSchedule::with(['trip', 'vehicle'])
            ->whereBetween('departure_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('departure_date')
            ->get();

        $scheduleIds = $schedules->pluck('id');

        $assignments = ScheduleStaffAssignment::with('user')
            ->whereIn('schedule_id', $scheduleIds)
            ->whereNull('released_at')
            ->get()
            ->groupBy('schedule_id');

        $staffIds = $assignments->flatten()->pluck('user_id')->unique();
        $staffUsers = User::whereIn('id', $staffIds)->orderBy('name')->get();

        return $this->success([
            'staff' => $staffUsers->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'nickname' => $u->nickname,
                'phone' => $u->phone,
                'avatar_url' => $u->avatar_url,
            ])->values(),
            'schedules' => $schedules->map(fn ($s) => [
                'id' => $s->id,
                'trip_title' => $s->trip?->title ?? 'ไม่ระบุทริป',
                'trip_location' => $s->trip?->location,
                'departure_date' => $s->departure_date?->toDateString(),
                'return_date' => $s->return_date?->toDateString(),
                'status' => $s->status,
                'transport_type' => $s->transport_type,
                'vehicle_name' => $s->vehicle?->name,
            ])->values(),
            'assignments' => $assignments->map(fn ($rows) => $rows->pluck('user_id')->values())->toArray(),
        ]);
    }

    public function storeUser(Request $request): JsonResponse
    {
        // unique:users,email เทียบตรง ๆ — ต้องเป็นรูปเดียวกับที่เก็บ (ตัวเล็ก)
        if (is_string($request->input('email'))) {
            $request->merge(['email' => User::normalizeEmail($request->input('email'))]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:6'],
            'driver_pin' => ['nullable', 'string', 'regex:/^\d{4,8}$/'],
            'role' => ['required', 'in:admin,operator,staff,customer'],
            'finance_access' => ['sometimes', 'boolean'],
            'packer_access' => ['sometimes', 'boolean'],
            'staff_day_rate' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);

        // PIN ใช้เลขชุดเดียวกับคนขับประจำรถ — ถ้าซ้ำ pinLogin จะพาไปเข้าบัญชีผิดคน
        if (! empty($validated['driver_pin'])) {
            try {
                app(VehicleDriverService::class)->assertPinAvailable($validated['driver_pin'], null);
            } catch (\RuntimeException $e) {
                return $this->error($e->getMessage(), 422);
            }
        }

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'driver_pin_hash' => ! empty($validated['driver_pin'])
                ? Hash::make($validated['driver_pin'])
                : null,
            'staff_day_rate' => $validated['staff_day_rate'] ?? null,
        ]);

        $user->assignRole($this->ensureAssignableRole($validated['role']));
        $this->syncFinanceAccess($user, $validated['finance_access'] ?? null);
        $this->syncPackerAccess($user, $validated['packer_access'] ?? null);

        return $this->success([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'roles' => $user->fresh()->roles->pluck('name'),
            'finance_access' => $user->fresh()->hasRole('finance'),
            'packer_access' => $user->fresh()->hasRole('packer'),
            'staff_day_rate' => $user->staff_day_rate !== null ? (float) $user->staff_day_rate : null,
            'has_driver_pin' => ! empty($user->driver_pin_hash),
        ], 'สร้างผู้ใช้สำเร็จ', 201);
    }

    public function updateUser(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        // unique:users,email เทียบตรง ๆ — ต้องเป็นรูปเดียวกับที่เก็บ (ตัวเล็ก)
        if (is_string($request->input('email'))) {
            $request->merge(['email' => User::normalizeEmail($request->input('email'))]);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'unique:users,email,'.$id],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['nullable', 'string', 'min:6'],
            'driver_pin' => ['nullable', 'string', 'regex:/^\d{4,8}$/'],
            'role' => ['sometimes', 'in:admin,operator,staff,customer'],
            // สิทธิ์เห็นตัวเลขกำไร/ต้นทุน — เป็นบทบาทเสริมบนบทบาทหลัก ไม่ใช่แทนที่
            'finance_access' => ['sometimes', 'boolean'],
            // สิทธิ์ดูใบเตรียมของในแอป — บทบาทเสริมเหมือนกัน
            'packer_access' => ['sometimes', 'boolean'],
            'staff_day_rate' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);

        $userData = collect($validated)->except(['password', 'driver_pin', 'role', 'finance_access', 'packer_access'])->toArray();
        if (! empty($validated['password'])) {
            $userData['password'] = Hash::make($validated['password']);
        }
        if (isset($validated['driver_pin']) && $validated['driver_pin'] !== '') {
            // PIN ใช้เลขชุดเดียวกับคนขับประจำรถ — ถ้าซ้ำ pinLogin จะพาไปเข้าบัญชีผิดคน
            try {
                app(VehicleDriverService::class)->assertPinAvailable($validated['driver_pin'], $user->id);
            } catch (\RuntimeException $e) {
                return $this->error($e->getMessage(), 422);
            }

            $userData['driver_pin_hash'] = Hash::make($validated['driver_pin']);
        }

        $user->update($userData);

        if (isset($validated['role'])) {
            // syncRoles ล้างบทบาทเดิมทั้งหมด — สิทธิ์การเงิน/จัดของเป็นสวิตช์แยก
            // จึงต้องใส่กลับหลังจากนี้เสมอ ไม่งั้นแก้ชื่อผู้ใช้ทีสิทธิ์หลุดที
            $hadFinance = $user->hasRole('finance');
            $hadPacker = $user->hasRole('packer');
            $user->syncRoles([$this->ensureAssignableRole($validated['role'])]);
            $this->syncFinanceAccess($user, $validated['finance_access'] ?? $hadFinance);
            $this->syncPackerAccess($user, $validated['packer_access'] ?? $hadPacker);
        } else {
            $this->syncFinanceAccess($user, $validated['finance_access'] ?? null);
            $this->syncPackerAccess($user, $validated['packer_access'] ?? null);
        }

        return $this->success([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'roles' => $user->fresh()->roles->pluck('name'),
            'finance_access' => $user->fresh()->hasRole('finance'),
            'packer_access' => $user->fresh()->hasRole('packer'),
            'staff_day_rate' => $user->staff_day_rate !== null ? (float) $user->staff_day_rate : null,
            'has_driver_pin' => ! empty($user->driver_pin_hash),
        ], 'อัปเดตผู้ใช้สำเร็จ');
    }

    public function deleteUser(int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        if ($user->id === auth()->id()) {
            return $this->error('ไม่สามารถลบบัญชีตัวเอง', 422);
        }

        $hasBookings = $user->bookings()
            ->whereIn('status', ['pending', 'confirmed'])
            ->exists();

        if ($hasBookings) {
            return $this->error('ไม่สามารถลบผู้ใช้ที่มีการจองอยู่', 422);
        }

        // ลบผ่านโมเดลให้ไฟล์รูปหน้าสมุดถูกกวาดด้วย — cascade ของฐานข้อมูลลบแค่แถว
        ParkStamp::where('user_id', $user->id)->get()->each->delete();
        $user->delete();

        return $this->success(null, 'ลบผู้ใช้สำเร็จ');
    }

    // ─── Schedule Pickup Points ───────────────────────────────

    public function pickupPoints(int $scheduleId): JsonResponse
    {
        $schedule = TripSchedule::findOrFail($scheduleId);
        $points = $schedule->pickupPoints()->orderBy('sort_order')->orderBy('id')->get();

        return $this->success(SchedulePickupPointResource::collection($points));
    }

    public function storePickupPoint(Request $request, int $scheduleId): JsonResponse
    {
        TripSchedule::findOrFail($scheduleId);

        $validated = $request->validate([
            'region' => ['required', 'string', 'max:50'],
            'region_label' => ['required', 'string', 'max:100'],
            'pickup_location' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'map_url' => ['nullable', 'url', 'max:500'],
            'image_url' => ['nullable', 'url', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:500'],
            'pickup_time' => ['nullable', 'date_format:H:i'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            ...$this->meetingGuideRules(),
        ]);
        $validated = $this->normalizeMeetingGuide($validated);

        // Prevent duplicate pickup points (same schedule + region + location)
        $exists = SchedulePickupPoint::where('schedule_id', $scheduleId)
            ->where('region', $validated['region'])
            ->where('pickup_location', $validated['pickup_location'])
            ->exists();

        if ($exists) {
            return $this->error('จุดรับนี้มีอยู่แล้วในรอบเดินทางนี้', 422);
        }

        $validated['schedule_id'] = $scheduleId;

        $point = SchedulePickupPoint::create($validated);

        return $this->success(new SchedulePickupPointResource($point), 'บันทึกจุดรับผู้โดยสารสำเร็จ', 201);
    }

    // Copy only the images from this schedule's pickup points onto matching
    // points (same region + location) in other rounds. This is an UPDATE-only
    // operation — it never creates or deletes points, so bookings that reference
    // a pickup_point_id are never affected.
    public function syncPickupImages(Request $request, int $scheduleId): JsonResponse
    {
        $validated = $request->validate([
            'schedule_ids' => ['required', 'array', 'min:1'],
            'schedule_ids.*' => ['integer'],
        ]);

        $source = TripSchedule::with('pickupPoints')->findOrFail($scheduleId);

        // Map of "region::location" => image_url for source points that have an image
        $imageMap = [];
        foreach ($source->pickupPoints as $p) {
            if (filled($p->image_url)) {
                $imageMap[$p->region.'::'.$p->pickup_location] = $p->image_url;
            }
        }

        if (empty($imageMap)) {
            return $this->error('รอบต้นทางยังไม่มีรูปจุดรับให้ซิงค์', 422);
        }

        $updatedPoints = 0;
        $updatedSchedules = 0;
        $targetIds = array_values(array_diff($validated['schedule_ids'], [$scheduleId]));

        foreach ($targetIds as $targetId) {
            $changed = 0;
            $points = SchedulePickupPoint::where('schedule_id', $targetId)->get();
            foreach ($points as $point) {
                $key = $point->region.'::'.$point->pickup_location;
                if (isset($imageMap[$key]) && $point->image_url !== $imageMap[$key]) {
                    $point->update(['image_url' => $imageMap[$key]]);
                    $changed++;
                }
            }
            if ($changed > 0) {
                $updatedPoints += $changed;
                $updatedSchedules++;
            }
        }

        return $this->success([
            'updated_schedules' => $updatedSchedules,
            'updated_points' => $updatedPoints,
        ], "ซิงค์รูปจุดรับไป {$updatedSchedules} รอบสำเร็จ");
    }

    /**
     * คัดลอกเวลาขึ้นรถของรอบนี้ไปทับจุดรับที่ชื่อตรงกันในรอบอื่น
     *
     * ทริปเดียวกันมักใช้เวลานัดชุดเดิมทุกรอบ แต่เดิมต้องไล่แก้ทีละรอบทีละจุด
     * จับคู่ด้วย region + ชื่อจุดแบบเดียวกับการซิงค์รูป และไม่สร้าง/ไม่ลบจุดไหนเลย
     * ใบจองที่ผูกกับจุดรับเดิมจึงไม่ขยับตาม
     *
     * ไม่ส่ง schedule_ids มา = ทุกรอบที่เหลือของทริปเดียวกัน (ปุ่ม "คัดลอกเวลาไปทุกรอบ")
     * ส่งมาก็ยังถูกกรองให้เหลือเฉพาะรอบของทริปนี้ — เวลานัดของทริปหนึ่งไม่ควรรั่ว
     * ไปทับอีกทริปที่บังเอิญมีจุดรับชื่อเดียวกัน
     */
    public function syncPickupTimes(Request $request, int $scheduleId): JsonResponse
    {
        $validated = $request->validate([
            'schedule_ids' => ['nullable', 'array'],
            'schedule_ids.*' => ['integer'],
        ]);

        $source = TripSchedule::with('pickupPoints')->findOrFail($scheduleId);

        $timeMap = [];
        foreach ($source->pickupPoints as $point) {
            if (filled($point->pickup_time)) {
                $timeMap[$point->region.'::'.$point->pickup_location] = $point->pickup_time;
            }
        }

        if (empty($timeMap)) {
            return $this->error('รอบต้นทางยังไม่ได้กรอกเวลาขึ้นรถให้จุดไหนเลย', 422);
        }

        $targetIds = TripSchedule::where('trip_id', $source->trip_id)
            ->whereKeyNot($source->id)
            ->when(
                filled($validated['schedule_ids'] ?? null),
                fn ($query) => $query->whereIn('id', $validated['schedule_ids'])
            )
            ->pluck('id');

        $updatedPoints = 0;
        $updatedSchedules = 0;

        foreach ($targetIds as $targetId) {
            $changed = 0;

            foreach (SchedulePickupPoint::where('schedule_id', $targetId)->get() as $point) {
                $time = $timeMap[$point->region.'::'.$point->pickup_location] ?? null;

                if ($time !== null && $point->pickup_time !== $time) {
                    $point->update(['pickup_time' => $time]);
                    $changed++;
                }
            }

            if ($changed > 0) {
                $updatedPoints += $changed;
                $updatedSchedules++;
            }
        }

        return $this->success([
            'updated_schedules' => $updatedSchedules,
            'updated_points' => $updatedPoints,
        ], "คัดลอกเวลาขึ้นรถไป {$updatedSchedules} รอบสำเร็จ");
    }

    public function updatePickupPoint(Request $request, int $scheduleId, int $pointId): JsonResponse
    {
        $point = SchedulePickupPoint::where('schedule_id', $scheduleId)->findOrFail($pointId);

        $validated = $request->validate([
            'region' => ['sometimes', 'string', 'max:50'],
            'region_label' => ['sometimes', 'string', 'max:100'],
            'pickup_location' => ['sometimes', 'string', 'max:255'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'map_url' => ['nullable', 'url', 'max:500'],
            'image_url' => ['nullable', 'url', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:500'],
            'pickup_time' => ['nullable', 'date_format:H:i'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            ...$this->meetingGuideRules(),
        ]);
        $validated = $this->normalizeMeetingGuide($validated);

        $point->update($validated);

        return $this->success(new SchedulePickupPointResource($point->fresh()), 'อัปเดตจุดรับผู้โดยสารสำเร็จ');
    }

    /**
     * คู่มือ "รอตรงไหน" ของจุดรับ — จุดสังเกต ลิงก์จุดยืนจริง และรูปนำทางทีละขั้น
     *
     * @return array<string, array<int, mixed>>
     */
    private function meetingGuideRules(): array
    {
        return [
            'meeting_spot' => ['nullable', 'string', 'max:255'],
            'meeting_map_url' => ['nullable', 'string', 'max:500'],
            'meeting_steps' => ['nullable', 'array', 'max:'.SchedulePickupPoint::MAX_MEETING_STEPS],
            'meeting_steps.*.image_url' => ['nullable', 'url', 'max:500'],
            'meeting_steps.*.caption' => ['nullable', 'string', 'max:200'],
            // BTS/MRT ใกล้จุด — แถวที่ไม่มีชื่อสถานีถูกตัดทิ้งใน normalizeMeetingGuide()
            'transit' => ['nullable', 'array', 'max:'.TransitLines::MAX_STATIONS],
            'transit.*.line' => ['required_with:transit.*.station', 'nullable', Rule::in(TransitLines::keys())],
            'transit.*.station' => ['nullable', 'string', 'max:80'],
            'transit.*.code' => ['nullable', 'string', 'max:8'],
            'transit.*.exit' => ['nullable', 'string', 'max:20'],
            'transit.*.walk_minutes' => ['nullable', 'integer', 'min:0', 'max:60'],
        ];
    }

    /**
     * ลิงก์จุดยืนจริงต้องอ่านพิกัดได้ (ลิงก์ Google Maps หรือ "lat, lng") ไม่งั้น
     * ปุ่มนำทางของลูกค้าจะพาไปผิดที่ — แถวรูปที่ว่างทั้งแถวถูกตัดทิ้ง
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalizeMeetingGuide(array $validated): array
    {
        if (array_key_exists('meeting_spot', $validated)) {
            $validated['meeting_spot'] = trim((string) $validated['meeting_spot']) ?: null;
        }

        if (array_key_exists('meeting_map_url', $validated)) {
            $link = trim((string) $validated['meeting_map_url']) ?: null;

            if ($link !== null
                && SchedulePickupPoint::parseMeetingPin($link) === null
                && ! GoogleMapsUrl::isShortLink($link)) {
                throw ValidationException::withMessages([
                    'meeting_map_url' => 'อ่านพิกัดจากลิงก์นี้ไม่ได้ — วางลิงก์จาก Google Maps หรือพิกัดแบบ 13.7563, 100.5018',
                ]);
            }

            $validated['meeting_map_url'] = $link;
        }

        if (array_key_exists('meeting_steps', $validated)) {
            $validated['meeting_steps'] = SchedulePickupPoint::cleanMeetingSteps($validated['meeting_steps']) ?: null;
        }

        if (array_key_exists('transit', $validated)) {
            $validated['transit'] = TransitLines::clean($validated['transit']) ?: null;
        }

        return $validated;
    }

    /**
     * ใช้คู่มือ "รอตรงไหน" ของจุดนี้กับจุดชื่อเดียวกันในรอบที่ยังไม่ออก
     *
     * จุดยืนจริงของสถานที่หนึ่งแทบไม่เปลี่ยน จึงกรอกครั้งเดียวแล้วกระจายไป —
     * `scope=trip` เฉพาะรอบของทริปนี้, `scope=all` (ค่าเริ่มต้น) ทุกทริปที่มีจุดรับ
     * ชื่อเดียวกัน (สถานที่เดียวกันคือที่ยืนเดียวกัน) แก้แค่ช่องคู่มือ ไม่สร้าง/ลบจุด
     * ใบจองจึงไม่ขยับ
     */
    public function syncPickupMeetingGuide(Request $request, int $scheduleId, int $pointId): JsonResponse
    {
        $validated = $request->validate([
            'scope' => ['nullable', Rule::in(['trip', 'all'])],
        ]);
        $scope = $validated['scope'] ?? 'all';

        $source = SchedulePickupPoint::where('schedule_id', $scheduleId)->with('schedule')->findOrFail($pointId);

        if (! $source->hasMeetingGuide()) {
            return $this->error('จุดนี้ยังไม่ได้กรอกคู่มือรอตรงไหน', 422);
        }

        $attributes = $source->meetingAttributes();
        $today = now('Asia/Bangkok')->toDateString();

        $targets = SchedulePickupPoint::query()
            ->whereKeyNot($source->id)
            ->where('pickup_location', $source->pickup_location)
            ->whereHas('schedule', function ($query) use ($scope, $source, $today) {
                $query->whereDate('departure_date', '>=', $today);
                if ($scope === 'trip') {
                    $query->where('trip_id', $source->schedule?->trip_id);
                }
            })
            ->get();

        $updatedPoints = 0;
        $schedules = [];

        foreach ($targets as $point) {
            $point->fill($attributes);
            if ($point->isDirty()) {
                $point->save();
                $updatedPoints++;
                $schedules[$point->schedule_id] = true;
            }
        }

        return $this->success([
            'updated_points' => $updatedPoints,
            'updated_schedules' => count($schedules),
        ], $updatedPoints > 0
            ? 'ใช้คู่มือนี้กับ '.count($schedules).' รอบแล้ว'
            : 'ทุกรอบที่ยังไม่ออกใช้คู่มือนี้อยู่แล้ว');
    }

    public function deletePickupPoint(int $scheduleId, int $pointId): JsonResponse
    {
        $point = SchedulePickupPoint::where('schedule_id', $scheduleId)->findOrFail($pointId);
        $point->delete();

        return $this->success(null, 'ลบจุดรับผู้โดยสารสำเร็จ');
    }

    // ─── Schedule Vehicle Options ─────────────────────────────
    // รอบที่วิ่งหลายคันคนละราคา (บัส/ตู้) — ลูกค้าเลือกเองในหน้าจอง

    public function vehicleOptions(int $scheduleId): JsonResponse
    {
        $schedule = TripSchedule::with('vehicleOptions')->findOrFail($scheduleId);
        $schedule->syncVehicleOptionSeats();

        return $this->success(ScheduleVehicleOptionResource::collection($schedule->vehicleOptions));
    }

    public function storeVehicleOption(Request $request, int $scheduleId): JsonResponse
    {
        TripSchedule::findOrFail($scheduleId);

        $validated = $request->validate($this->vehicleOptionRules());
        $validated['schedule_id'] = $scheduleId;

        // รอบที่ขายที่นั่งไปตอนยังมีรถคันเดียว — พอมีตัวเลือก หน้าจองวาดเฉพาะผังของ
        // ตัวเลือก ที่นั่งเดิมจะไม่มีผังไหนแสดง ต้องย้ายใบจองเข้าคันก่อน
        try {
            $option = $this->seatLayoutGuard->guard(
                fn () => [TripSchedule::find($scheduleId)],
                fn () => ScheduleVehicleOption::create($validated),
            );
        } catch (SeatLayoutConflict $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new ScheduleVehicleOptionResource($option), 'เพิ่มประเภทรถสำเร็จ', 201);
    }

    public function updateVehicleOption(Request $request, int $scheduleId, int $optionId): JsonResponse
    {
        $option = ScheduleVehicleOption::where('schedule_id', $scheduleId)->findOrFail($optionId);

        $validated = $request->validate($this->vehicleOptionRules(updating: true));

        // ลดโควตาต่ำกว่าคนที่จองคันนี้ไปแล้วไม่ได้ — ที่นั่งที่ขายไปแล้วต้องมีที่นั่งจริงรองรับ
        if (array_key_exists('seats', $validated)
            && $validated['seats'] !== null
            && $validated['seats'] < (int) $option->booked_seats) {
            return $this->error(
                'ลดที่นั่งเหลือ '.$validated['seats'].' ไม่ได้ เพราะมีคนจอง'.$option->label.'ไปแล้ว '.$option->booked_seats.' ที่',
                422
            );
        }

        try {
            $this->seatLayoutGuard->guard(
                fn () => [TripSchedule::find($scheduleId)],
                fn () => $option->update($validated),
            );
        } catch (SeatLayoutConflict $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new ScheduleVehicleOptionResource($option->fresh()), 'อัปเดตประเภทรถสำเร็จ');
    }

    public function deleteVehicleOption(int $scheduleId, int $optionId): JsonResponse
    {
        $option = ScheduleVehicleOption::where('schedule_id', $scheduleId)->findOrFail($optionId);

        // ใบจองที่เลือกคันนี้ไว้ยังอ้างถึงอยู่ — ปิดการใช้งานแทนการลบ เพื่อให้
        // ใบจองเดิมยังชี้ไปที่ตัวเลือกเดิมได้ และคนใหม่เลือกไม่ได้แล้ว
        // (ที่นั่งผูกกับคัน ลบทิ้งเลยจะทำให้แถวใน booking_seats ชี้คันที่ไม่มีอยู่
        //  แล้วที่นั่งที่ลูกค้าจ่ายไปแล้วหลุดจากผัง)
        $blocking = $option->bookings()
            ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES)
            ->orderBy('id')
            ->pluck('booking_ref');

        if ($blocking->isNotEmpty()) {
            $option->update(['is_active' => false]);

            // บอกไปเลยว่าติดใบไหน แอดมินจะได้เข้าไปย้ายคันในหน้าแก้ไขการจองแล้ว
            // กลับมาลบได้ โดยไม่ต้องไล่หาเองว่าใครจองคันนี้ไว้
            $refs = $blocking->take(5)->join(', ')
                .($blocking->count() > 5 ? ' และอีก '.($blocking->count() - 5).' ใบ' : '');

            return $this->success(
                new ScheduleVehicleOptionResource($option->fresh()),
                'มีการจองที่เลือก'.$option->label.'อยู่ ('.$refs.') จึงปิดไม่ให้เลือกใหม่แทนการลบ'
                .' — ย้ายใบจองเหล่านี้ไปคันอื่นในหน้าแก้ไขการจองก่อน แล้วจึงลบได้'
            );
        }

        $option->delete();

        return $this->success(null, 'ลบประเภทรถสำเร็จ');
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function vehicleOptionRules(bool $updating = false): array
    {
        $required = $updating ? 'sometimes' : 'required';

        return [
            'label' => [$required, 'string', 'max:60'],
            'transport_type' => ['nullable', 'string', Rule::in(Vehicle::TYPES)],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            // ติดลบได้ = คันนี้ถูกกว่าราคาปกติของรอบ
            'price_adjustment' => [$required, 'numeric', 'between:-100000,100000'],
            'seats' => ['nullable', 'integer', 'min:0', 'max:200'],
            // ปิด = ทีมงานจัดที่นั่งหน้างาน คันนั้นข้ามขั้นเลือกที่นั่งไปเลย
            'seat_selection' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * บันทึกเส้นทางเดินรถที่แอดมินวาดเอง — ลำดับพิกัดที่คลิกบนแผนที่
     * ตั้งแต่ 2 จุดขึ้นไปจะ override เส้นจาก Google ในหน้าลูกค้า; ส่ง [] เพื่อลบ
     * แล้วกลับไปใช้เส้นอัตโนมัติ
     * PUT /api/v1/admin/schedules/{id}/route
     */
    public function updateScheduleRoute(Request $request, int $scheduleId): JsonResponse
    {
        $schedule = TripSchedule::findOrFail($scheduleId);

        $validated = $request->validate([
            'points' => ['present', 'array', 'max:2000'],
            'points.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'points.*.lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $points = array_values(array_map(fn ($p) => [
            'lat' => round((float) $p['lat'], 6),
            'lng' => round((float) $p['lng'], 6),
        ], $validated['points']));

        if (count($points) === 1) {
            return $this->error('เส้นทางต้องมีอย่างน้อย 2 จุด หรือส่งค่าว่างเพื่อลบเส้นทาง', 422);
        }

        $schedule->custom_route = $points === [] ? null : $points;
        $schedule->save();

        return $this->success([
            'schedule_id' => $schedule->id,
            'custom_route' => $schedule->custom_route,
            'distance' => count($points) >= 2 ? Polyline::pathDistanceMeters($points) : 0,
        ], $points === [] ? 'ลบเส้นทางที่วาดเองแล้ว กลับไปใช้เส้นทางอัตโนมัติ' : 'บันทึกเส้นทางเดินรถสำเร็จ');
    }

    /**
     * รอบอื่นของทริปเดียวกันที่มีจุดรับ — ใช้เป็นตัวเลือกให้ปุ่ม "ดึงจุดรับจากรอบอื่น"
     */
    public function pickupCopySources(int $scheduleId): JsonResponse
    {
        $schedule = TripSchedule::findOrFail($scheduleId);

        $sources = TripSchedule::where('trip_id', $schedule->trip_id)
            ->where('id', '!=', $scheduleId)
            ->whereHas('pickupPoints')
            ->withCount('pickupPoints')
            ->orderByDesc('departure_date')
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'departure_date' => $s->departure_date?->toDateString(),
                'departure_date_label' => $s->departure_date ? ThaiDate::short($s->departure_date) : null,
                'pickup_points_count' => $s->pickup_points_count,
            ]);

        return $this->success($sources);
    }

    /**
     * ดึง (คัดลอก) จุดรับจากรอบต้นทางมาไว้ในรอบนี้ — ข้ามจุดที่ซ้ำอยู่แล้ว
     */
    public function copyPickupPointsFrom(Request $request, int $scheduleId): JsonResponse
    {
        $target = TripSchedule::findOrFail($scheduleId);

        $validated = $request->validate([
            'source_schedule_id' => ['required', 'integer', 'exists:trip_schedules,id'],
        ]);

        if ((int) $validated['source_schedule_id'] === $scheduleId) {
            return $this->error('ไม่สามารถคัดลอกจากรอบเดียวกันได้', 422);
        }

        $source = TripSchedule::with('pickupPoints')->findOrFail($validated['source_schedule_id']);

        $copied = $this->clonePickupPoints($source, $target);

        $points = $target->pickupPoints()->orderBy('sort_order')->orderBy('id')->get();

        return $this->success([
            'copied' => $copied,
            'pickup_points' => SchedulePickupPointResource::collection($points),
        ], $copied > 0
            ? "คัดลอกจุดรับ {$copied} จุดสำเร็จ"
            : 'ไม่มีจุดรับใหม่ให้คัดลอก (ซ้ำกับที่มีอยู่แล้วทั้งหมด)');
    }

    // ─── Pickup Point Image Upload ────────────────────────────
    public function uploadPickupPointImage(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:jpeg,jpg,png,webp,heic,heif', 'max:15360'], // max 15MB
        ]);

        $file = $request->file('file');

        $disk = MediaDisk::name();

        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
        $filename = date('YmdHis').'_'.Str::random(10).'.'.$ext;
        $path = 'pickup-points/'.$filename;

        $stream = fopen($file->getRealPath(), 'r');
        Storage::disk($disk)->put($path, $stream, [
            'visibility' => 'public',
            'ContentType' => $file->getMimeType(),
        ]);
        if (is_resource($stream)) {
            fclose($stream);
        }

        return $this->success([
            'url' => Storage::disk($disk)->url($path),
        ], 'อัปโหลดรูปจุดรับผู้โดยสารสำเร็จ', 201);
    }

    // Distinct pickup point images already in use (schedules + vehicles),
    // so admins can reuse a previously uploaded image instead of re-uploading.
    public function pickupPointImages(): JsonResponse
    {
        $rows = SchedulePickupPoint::whereNotNull('image_url')->where('image_url', '!=', '')
            ->orderByDesc('id')
            ->get(['image_url', 'pickup_location'])
            ->concat(
                VehiclePickupPoint::whereNotNull('image_url')->where('image_url', '!=', '')
                    ->orderByDesc('id')
                    ->get(['image_url', 'pickup_location'])
            );

        $images = $rows
            ->unique('image_url')
            ->values()
            ->map(fn ($r) => [
                'url' => $r->image_url,
                'label' => $r->pickup_location,
            ]);

        return $this->success($images);
    }

    // Distinct add-on (must-know) item images already used across trips, so an
    // admin can reuse e.g. a "tent" photo instead of re-uploading it each time.
    public function mustKnowImages(): JsonResponse
    {
        $images = collect();

        Trip::whereNotNull('must_know')->get(['must_know'])->each(function ($trip) use ($images) {
            foreach (($trip->must_know['items'] ?? []) as $item) {
                $url = is_array($item) ? ($item['image_url'] ?? null) : null;
                if (is_string($url) && $url !== '') {
                    $images->push([
                        'url' => $url,
                        'label' => is_array($item) ? (string) ($item['name'] ?? '') : '',
                    ]);
                }
            }
        });

        return $this->success($images->unique('url')->values());
    }

    // ─── Media Upload ─────────────────────────────────────────

    /** Upload size ceilings in bytes — video is far bigger than any image needs. */
    private const MEDIA_MAX_VIDEO_BYTES = 204800 * 1024;   // 200MB

    private const MEDIA_MAX_IMAGE_BYTES = 15360 * 1024;    // 15MB

    /** Content types accepted by both the direct and the presigned upload paths. */
    private const MEDIA_CONTENT_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'video/mp4' => 'mp4',
        'video/quicktime' => 'mov',
        'video/x-m4v' => 'm4v',
        'video/x-msvideo' => 'avi',
    ];

    /**
     * Hand the browser a presigned PUT so a large file goes straight to R2
     * instead of through PHP. Routing a 200MB clip through the server meant
     * uploading it twice over (client → server → R2) and squeezing it past
     * post_max_size and the proxy body limit; this does neither.
     *
     * Falls back to `supported: false` on disks that can't presign (local dev
     * runs on the 'public' disk), which tells the client to POST as before.
     */
    public function presignMedia(Request $request): JsonResponse
    {
        $data = $request->validate([
            'filename' => ['required', 'string', 'max:255'],
            'content_type' => ['required', 'string', Rule::in(array_keys(self::MEDIA_CONTENT_TYPES))],
            'size' => ['required', 'integer', 'min:1'],
        ]);

        $isVideo = str_starts_with($data['content_type'], 'video/');
        $maxBytes = $isVideo ? self::MEDIA_MAX_VIDEO_BYTES : self::MEDIA_MAX_IMAGE_BYTES;

        if ($data['size'] > $maxBytes) {
            return $this->error(
                $isVideo ? 'วิดีโอต้องมีขนาดไม่เกิน 200MB' : 'รูปภาพต้องมีขนาดไม่เกิน 15MB',
                422
            );
        }

        $disk = MediaDisk::name();

        if ($disk !== 'r2') {
            return $this->success(['supported' => false], 'ดิสก์นี้ไม่รองรับการอัปโหลดตรง');
        }

        // Build the key ourselves — never trust the client's filename in a path.
        $ext = self::MEDIA_CONTENT_TYPES[$data['content_type']];
        $path = 'media/'.time().'_'.Str::random(8).'.'.$ext;

        // Only 'host' ends up in X-Amz-SignedHeaders, so don't sign a content
        // type — the browser sends the File's own and R2 stores that.
        $signed = Storage::disk($disk)->temporaryUploadUrl($path, now()->addMinutes(30));

        // Whitelist, not blacklist. The signer hands back every header it built
        // the request with — Host, X-Amz-Content-Sha256, and whatever else the
        // SDK adds — and any one of them the browser forwards has to appear in
        // the bucket's CORS AllowedHeaders or the preflight is refused outright.
        // Nothing but the payload's own type is needed here (SignedHeaders=host
        // means the signature covers no header at all), so send only that.
        $headers = collect($signed['headers'])
            ->filter(fn ($v, $k) => strtolower($k) === 'content-type')
            ->map(fn ($v) => is_array($v) ? implode(', ', $v) : $v)
            ->all();

        return $this->success([
            'supported' => true,
            'path' => $path,
            'upload_url' => $signed['url'],
            'headers' => $headers,
        ]);
    }

    /**
     * Called once the browser's PUT lands. The size the client declared at
     * presign time is only a claim, so re-check the object that actually
     * arrived and drop it if it's over the cap.
     */
    public function confirmMedia(Request $request): JsonResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:255'],
        ]);

        $path = $data['path'];

        // Confine confirmations to keys presignMedia could have issued.
        if (! preg_match('#^media/\d+_[A-Za-z0-9]+\.[A-Za-z0-9]+$#', $path)) {
            return $this->error('เส้นทางไฟล์ไม่ถูกต้อง', 422);
        }

        $disk = Storage::disk(MediaDisk::name());

        if (! $disk->exists($path)) {
            return $this->error('ไม่พบไฟล์ที่อัปโหลด', 404);
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $isVideo = in_array($ext, ['mp4', 'mov', 'm4v', 'avi'], true);
        $maxBytes = $isVideo ? self::MEDIA_MAX_VIDEO_BYTES : self::MEDIA_MAX_IMAGE_BYTES;

        if ($disk->size($path) > $maxBytes) {
            $disk->delete($path);

            return $this->error(
                $isVideo ? 'วิดีโอต้องมีขนาดไม่เกิน 200MB' : 'รูปภาพต้องมีขนาดไม่เกิน 15MB',
                422
            );
        }

        return $this->success([
            'url' => $disk->url($path),
            'filename' => basename($path),
        ], 'อัปโหลดสื่อสำเร็จ');
    }

    public function uploadMedia(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:jpeg,jpg,png,webp,gif,mp4,mov,avi'],
        ]);

        $file = $request->file('file');
        $isVideo = str_starts_with((string) $file->getMimeType(), 'video/');

        // วิดีโอไฟล์ใหญ่ได้ถึง 200MB, รูปภาพจำกัดที่ 15MB
        $request->validate([
            'file' => ['max:'.($isVideo ? 204800 : 15360)],
        ], [
            'file.max' => $isVideo
                ? 'วิดีโอต้องมีขนาดไม่เกิน 200MB'
                : 'รูปภาพต้องมีขนาดไม่เกิน 15MB',
        ]);

        $filename = time().'_'.Str::random(8).'.'.$file->getClientOriginalExtension();

        $path = $file->storeAs('media', $filename, MediaDisk::name());
        $url = Storage::disk(MediaDisk::name())->url($path);

        return $this->success([
            'url' => $url,
            'filename' => $filename,
        ], 'อัปโหลดสื่อสำเร็จ');
    }

    public function listMedia(): JsonResponse
    {
        $files = Storage::disk(MediaDisk::name())->files('media');

        $extractFilename = function ($url) {
            return basename(parse_url((string) $url, PHP_URL_PATH));
        };

        // Collect all in-use filenames from Trips
        $trips = Trip::select('cover_image', 'gallery', 'medal_image')->get();
        $inUseFilenames = collect();
        foreach ($trips as $trip) {
            if ($trip->cover_image) {
                $inUseFilenames->push($extractFilename($trip->cover_image));
            }
            // ภาพเหรียญที่ออกแบบเอง — ลบจากคลังสื่อแล้วเหรียญในตู้ของลูกค้าทุกคนจะว่าง
            if ($trip->medal_image) {
                $inUseFilenames->push($extractFilename($trip->medal_image));
            }
            if ($trip->gallery && is_array($trip->gallery)) {
                foreach ($trip->gallery as $img) {
                    $inUseFilenames->push($extractFilename($img));
                }
            }
        }

        // รูปของรางวัลแลกแต้ม — ลบจากคลังแล้วการ์ดของรางวัลในแอปจะว่าง
        foreach (LoyaltyReward::whereNotNull('image')->pluck('image') as $image) {
            $inUseFilenames->push($extractFilename($image));
        }

        // รถ/คนขับ/เหมารถตู้ — รูปที่ลูกค้าเห็น ลบจากคลังแล้วการ์ดรถและรูปคนขับจะว่าง
        foreach (Vehicle::select('images', 'cutout_image', 'driver_photo')->get() as $vehicle) {
            foreach ([...(array) $vehicle->images, $vehicle->cutout_image, $vehicle->driver_photo] as $img) {
                if ($img) {
                    $inUseFilenames->push($extractFilename($img));
                }
            }
        }
        foreach (Driver::whereNotNull('photo')->pluck('photo') as $img) {
            $inUseFilenames->push($extractFilename($img));
        }
        foreach (VanHirePackage::select('cover_image', 'vehicle_photos')->get() as $package) {
            foreach ([$package->cover_image, ...(array) $package->vehicle_photos] as $img) {
                if ($img) {
                    $inUseFilenames->push($extractFilename($img));
                }
            }
        }
        foreach (VanHire::select('vehicle_photo', 'driver_photo')->get() as $hire) {
            foreach ([$hire->vehicle_photo, $hire->driver_photo] as $img) {
                if ($img) {
                    $inUseFilenames->push($extractFilename($img));
                }
            }
        }

        // Collect from Reviews
        $reviews = Review::select('images')->get();
        foreach ($reviews as $review) {
            if ($review->images && is_array($review->images)) {
                foreach ($review->images as $img) {
                    $inUseFilenames->push($extractFilename($img));
                }
            }
        }

        // Unique filenames only
        $inUseFilenames = $inUseFilenames->unique()->values();

        $media = collect($files)->map(function ($path) use ($inUseFilenames) {
            $filename = basename($path);
            $url = Storage::disk(MediaDisk::name())->url($path);

            return [
                'filename' => $filename,
                'url' => $url,
                'size' => Storage::disk(MediaDisk::name())->size($path),
                'last_modified' => Storage::disk(MediaDisk::name())->lastModified($path),
                'in_use' => $inUseFilenames->contains($filename),
            ];
        })->sortByDesc('last_modified')->values();

        return $this->success($media);
    }

    public function deleteMedia(Request $request): JsonResponse
    {
        $request->validate([
            'filename' => ['required', 'string'],
        ]);

        $path = 'media/'.$request->filename;

        if (Storage::disk(MediaDisk::name())->exists($path)) {
            Storage::disk(MediaDisk::name())->delete($path);

            return $this->success(null, 'ลบไฟล์สำเร็จ');
        }

        return $this->error('ไม่พบไฟล์ที่ต้องการลบ', 404);
    }

    // ─── Hero Slides ──────────────────────────────────────────

    public function publicHeroSlides(): JsonResponse
    {
        $slides = HeroSlide::where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'image_url', 'alt_text']);

        return $this->success($slides->map(fn (HeroSlide $slide) => [
            'id' => $slide->id,
            'image_url' => $slide->image_url,
            'alt_text' => $slide->tr('alt_text'),
        ])->values());
    }

    public function heroSlides(): JsonResponse
    {
        $slides = HeroSlide::orderBy('sort_order')->get();

        return $this->success($slides);
    }

    public function storeHeroSlide(Request $request): JsonResponse
    {
        $request->validate([
            'image_url' => ['required', 'string', 'url'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        $maxOrder = HeroSlide::max('sort_order') ?? -1;

        $slide = HeroSlide::create([
            'image_url' => $request->image_url,
            'alt_text' => $request->alt_text ?? 'ลุยเลเขา',
            'sort_order' => $maxOrder + 1,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return $this->success($slide, 'เพิ่มภาพสไลด์สำเร็จ');
    }

    public function updateHeroSlide(Request $request, int $id): JsonResponse
    {
        $slide = HeroSlide::findOrFail($id);

        $request->validate([
            'image_url' => ['sometimes', 'string', 'url'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        $slide->update($request->only(['image_url', 'alt_text', 'is_active']));

        return $this->success($slide, 'อัปเดตภาพสไลด์สำเร็จ');
    }

    public function deleteHeroSlide(int $id): JsonResponse
    {
        $slide = HeroSlide::findOrFail($id);
        $slide->delete();

        return $this->success(null, 'ลบภาพสไลด์สำเร็จ');
    }

    public function reorderHeroSlides(Request $request): JsonResponse
    {
        $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ]);

        foreach ($request->ids as $order => $id) {
            HeroSlide::where('id', $id)->update(['sort_order' => $order]);
        }
        // update() แบบ query builder ไม่ยิง event ของโมเดล — ล้างแคชเอง
        HeroSlide::flushPublicCache();

        return $this->success(null, 'จัดเรียงสไลด์สำเร็จ');
    }

    // ──────────────────────────────────────────────────────────────
    // Urgent-trips popup — ป๊อปอัพทริปด่วนหน้าเว็บ (flash sale + ที่นั่งใกล้เต็ม)

    public function urgentPopupSettings(): JsonResponse
    {
        return $this->success(UrgentPopupSettings::get());
    }

    public function updateUrgentPopupSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'show_flash_sale' => ['required', 'boolean'],
            'show_almost_full' => ['required', 'boolean'],
            'seat_threshold' => ['required', 'integer', 'min:1', 'max:20'],
            'title' => ['nullable', 'string', 'max:120'],
        ]);

        Setting::put(UrgentPopupSettings::KEY, $data);

        return $this->success(UrgentPopupSettings::get(), 'บันทึกการตั้งค่าป๊อปอัพแล้ว');
    }

    // ──────────────────────────────────────────────────────────────
    // Gallery — แกลเลอรีภาพประทับใจ (รูปที่แอดมินคัดเลือกเอง โชว์หน้า /gallery)

    public function publicGallery(): JsonResponse
    {
        $images = GalleryImage::where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'image_url', 'caption', 'location']);

        return $this->success($images);
    }

    public function galleryImages(): JsonResponse
    {
        $images = GalleryImage::orderBy('sort_order')->get();

        return $this->success($images);
    }

    public function storeGalleryImage(Request $request): JsonResponse
    {
        $request->validate([
            'image_url' => ['required', 'string', 'url'],
            'caption' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        $maxOrder = GalleryImage::max('sort_order') ?? -1;

        $image = GalleryImage::create([
            'image_url' => $request->image_url,
            'caption' => $request->caption,
            'location' => $request->location,
            'sort_order' => $maxOrder + 1,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return $this->success($image, 'เพิ่มภาพเข้าแกลเลอรีสำเร็จ');
    }

    public function updateGalleryImage(Request $request, int $id): JsonResponse
    {
        $image = GalleryImage::findOrFail($id);

        $request->validate([
            'image_url' => ['sometimes', 'string', 'url'],
            'caption' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        $image->update($request->only(['image_url', 'caption', 'location', 'is_active']));

        return $this->success($image, 'อัปเดตภาพสำเร็จ');
    }

    public function deleteGalleryImage(int $id): JsonResponse
    {
        $image = GalleryImage::findOrFail($id);
        $image->delete();

        return $this->success(null, 'ลบภาพออกจากแกลเลอรีสำเร็จ');
    }

    public function reorderGalleryImages(Request $request): JsonResponse
    {
        $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ]);

        foreach ($request->ids as $order => $id) {
            GalleryImage::where('id', $id)->update(['sort_order' => $order]);
        }

        return $this->success(null, 'จัดเรียงภาพสำเร็จ');
    }

    // ──────────────────────────────────────────────────────────────
    // Slip OCR Review
    // ──────────────────────────────────────────────────────────────

    /**
     * POST /admin/bookings/{ref}/slip/approve
     * อนุมัติสลิปด้วยตนเอง (main slip หรือ balance slip)
     */
    public function approveSlip(Request $request, string $ref): JsonResponse
    {
        $data = $request->validate([
            'slip_type' => ['nullable', 'in:main,balance,installment'],
            'installment_no' => ['nullable', 'integer', 'min:1'],
        ]);

        $type = $data['slip_type'] ?? 'main';
        $booking = Booking::where('booking_ref', $ref)->firstOrFail();

        if ($type === 'installment') {
            $no = $data['installment_no'] ?? null;
            if (! $no) {
                return $this->error('ระบุหมายเลขงวด', 422);
            }

            $installment = InstallmentPayment::where('booking_id', $booking->id)
                ->where('installment_no', $no)
                ->firstOrFail();

            $installment->update(['slip_ocr_status' => SlipStatus::APPROVED]);

            return $this->success(null, "อนุมัติสลิปงวดที่ {$no} สำเร็จ");
        }

        $col = $type === 'balance' ? 'balance_slip_ocr_status' : 'slip_ocr_status';
        $booking->update([$col => SlipStatus::APPROVED]);

        // ถ้าเป็นสลิปหลักของการจองที่ถูก "กันไว้รอตรวจ" (ยอดไม่ตรงตอนชำระ) — การอนุมัติ
        // คือการยืนยันการจองจริง: confirm + ส่งอีเมล/SMS ยืนยัน + broadcast
        if ($type === 'main' && $booking->status === 'pending') {
            $this->confirmHeldBooking($booking);

            return $this->success(null, 'อนุมัติและยืนยันการจองสำเร็จ');
        }

        SmartNotification::send(
            $booking->user_id,
            'slip_approved',
            'สลิปได้รับการอนุมัติแล้ว',
            "ทีมงานตรวจสอบและอนุมัติการชำระเงินของการจอง {$booking->booking_ref} แล้ว",
            ['booking_ref' => $booking->booking_ref, 'route' => 'booking'],
        );

        return $this->success(null, 'อนุมัติสลิปสำเร็จ');
    }

    /**
     * ยืนยันการจองที่ถูกกันไว้รอตรวจ (status = pending + ส่งสลิปแล้ว) หลังแอดมินอนุมัติ
     * — เดินตาม tail เดียวกับตอนชำระเงินสำเร็จ: confirm ตามชนิดการชำระ + แจ้งลูกค้า
     */
    private function confirmHeldBooking(Booking $booking): void
    {
        $type = $booking->payment_type ?: 'full';
        $method = $booking->payment_method ?: 'promptpay';
        $ref = $booking->payment_ref ?: ('PAY-'.strtoupper(uniqid()));
        $isSplit = $booking->splitShares()->exists();

        $amount = match ($type) {
            'installment' => (float) optional(
                $booking->installmentPayments()->where('installment_no', 1)->first()
            )->amount,
            'deposit' => (float) $booking->deposit_amount,
            default => (float) $booking->total_amount,
        };

        $booking = $this->bookingService->confirmBooking($booking->fresh(), $method, $ref, $amount ?: null);
        $booking = $booking->fresh()->load(['seats', 'schedule.trip', 'passengers']);

        try {
            foreach ($booking->seats as $seat) {
                broadcast(new SeatBooked($booking->schedule_id, $seat->seat_id, $booking->schedule->available_seats));
            }
            broadcast(new PaymentConfirmed(
                $booking->user_id,
                $booking->booking_ref,
                'confirmed',
                $booking->seats->pluck('seat_id')->toArray(),
            ));
        } catch (\Exception $e) {
            \Log::warning('confirmHeldBooking broadcast failed: '.$e->getMessage());
        }

        $sms = app(SmsService::class);

        if ($type === 'deposit') {
            $this->mailService->sendDepositPaidEmail($booking);
            if (! $isSplit) {
                $sms->sendDepositPaid($booking);
            }
            $balanceDueText = ThaiDate::full($booking->balance_due_at);
            SmartNotification::send(
                $booking->user_id,
                $isSplit ? 'split_started' : 'deposit_paid',
                $isSplit ? 'รับชำระส่วนของคุณแล้ว' : 'รับชำระเงินมัดจำแล้ว',
                $isSplit
                    ? "ทีมงานยืนยันส่วนของคุณสำหรับการจอง {$booking->booking_ref} แล้ว สามารถแบ่งยอดที่เหลือให้เพื่อนร่วมทริปชำระได้ในแอปครับ"
                    : "รับชำระมัดจำของการจอง {$booking->booking_ref} แล้ว กรุณาชำระยอดส่วนที่เหลือภายในวันที่ {$balanceDueText}",
                ['booking_ref' => $booking->booking_ref, 'route' => 'booking'],
            );

            return;
        }

        $variant = $type === 'installment' ? 'installment' : 'full';
        $this->mailService->sendPaymentConfirmedEmail($booking, $variant);
        $sms->sendPaymentConfirmed($booking, $variant);
        SmartNotification::send(
            $booking->user_id,
            'payment_confirmed',
            'ยืนยันการชำระเงินแล้ว',
            "ทีมงานยืนยันการชำระเงินของการจอง {$booking->booking_ref} แล้ว ที่นั่งของคุณได้รับการยืนยัน",
            ['booking_ref' => $booking->booking_ref, 'route' => 'booking'],
        );
    }

    /**
     * POST /admin/bookings/{ref}/slip/reject
     * ปฏิเสธสลิป — แจ้งลูกค้าให้อัพโหลดใหม่
     */
    public function rejectSlip(Request $request, string $ref): JsonResponse
    {
        $data = $request->validate([
            'slip_type' => ['nullable', 'in:main,balance,installment'],
            'installment_no' => ['nullable', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $type = $data['slip_type'] ?? 'main';
        $reason = $data['reason'] ?? 'สลิปไม่ถูกต้อง';
        $booking = Booking::where('booking_ref', $ref)->firstOrFail();

        if ($type === 'installment') {
            $no = $data['installment_no'] ?? null;
            if (! $no) {
                return $this->error('ระบุหมายเลขงวด', 422);
            }

            $installment = InstallmentPayment::where('booking_id', $booking->id)
                ->where('installment_no', $no)
                ->firstOrFail();

            $installment->update(['slip_ocr_status' => SlipStatus::REJECTED]);

            SmartNotification::send(
                $booking->user_id,
                'slip_rejected',
                'กรุณาตรวจสอบสลิปการชำระเงิน',
                "ไม่สามารถยืนยันสลิปงวดที่ {$no} ของการจอง {$booking->booking_ref} ได้ ({$reason}) กรุณาอัปโหลดสลิปใหม่ในแอปครับ",
                ['booking_ref' => $booking->booking_ref, 'route' => 'booking'],
            );

            return $this->success(null, "ปฏิเสธสลิปงวดที่ {$no} สำเร็จ");
        }

        $col = $type === 'balance' ? 'balance_slip_ocr_status' : 'slip_ocr_status';
        $booking->update([$col => SlipStatus::REJECTED]);

        SmartNotification::send(
            $booking->user_id,
            'slip_rejected',
            'กรุณาตรวจสอบสลิปการชำระเงิน',
            "ไม่สามารถยืนยันสลิปของการจอง {$booking->booking_ref} ได้ ({$reason}) กรุณาอัปโหลดสลิปใหม่ในแอปครับ",
            ['booking_ref' => $booking->booking_ref, 'route' => 'booking'],
        );

        return $this->success(null, 'ปฏิเสธสลิปสำเร็จ');
    }
}
