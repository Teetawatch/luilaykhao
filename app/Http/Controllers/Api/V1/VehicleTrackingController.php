<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\TripSchedule;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use App\Services\PickupArrivalService;
use App\Services\VehicleLocationService;
use App\Support\GuestBookingPresenter;
use App\Support\MediaDisk;
use App\Support\PhoneNumber;
use App\Support\TrackingCrewCard;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

class VehicleTrackingController extends Controller
{
    use ApiResponse;

    public function __construct(private VehicleLocationService $locations) {}

    /** departs_at/departure_date เก็บเป็นเวลาไทย ส่วน app tz เป็น UTC */
    public const TIMEZONE = 'Asia/Bangkok';

    /** ค้นการจองผิดกี่ครั้งต่อชั่วโมงก่อนพักการค้นด้วยรหัส/ชื่อนั้น */
    private const LOOKUP_MAX_MISSES = 20;

    /**
     * รับข้อมูล GPS จากมือถือคนขับ (single update) — ต้องล็อกอินและเป็นทีมงานของรถคันนั้น
     */
    public function updateLocation(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'vehicle_id' => 'required|exists:vehicles,id',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'speed' => 'nullable|numeric|min:0',
            'heading' => 'nullable|numeric|between:0,360',
            'accuracy' => 'nullable|numeric|min:0',
            'recorded_at' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return $this->error('ข้อมูลไม่ถูกต้อง', 422, $validator->errors());
        }

        $vehicle = Vehicle::findOrFail($request->vehicle_id);

        if (! $this->locations->canReportFor($request->user(), $vehicle)) {
            return $this->error('คุณไม่ได้รับผิดชอบรถคันนี้', 403);
        }

        // บันทึก + แคช + กระจาย event ทางเดียวกับที่สตาฟยิงเข้ามา
        $location = $this->locations->record(
            $vehicle,
            $validator->validated(),
            $request->user()->id,
        );

        return $this->success([
            'location_id' => $location->id,
            'recorded_at' => $location->recorded_at,
        ], 'อัปเดตตำแหน่งสำเร็จ');
    }

    /**
     * รับข้อมูล GPS แบบ batch (Offline Sync)
     */
    public function batchUpdateLocation(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'locations' => 'required|array|min:1|max:100',
            // ไม่ใช้ exists: — กฎนั้นยิงหนึ่ง query ต่อหนึ่งจุด (ร้อยจุด = ร้อย query)
            // ตรวจรวดเดียวใน after() ข้างล่างแทน
            'locations.*.vehicle_id' => 'required|integer',
            'locations.*.latitude' => 'required|numeric|between:-90,90',
            'locations.*.longitude' => 'required|numeric|between:-180,180',
            'locations.*.speed' => 'nullable|numeric|min:0',
            'locations.*.heading' => 'nullable|numeric|between:0,360',
            'locations.*.accuracy' => 'nullable|numeric|min:0',
            'locations.*.recorded_at' => 'nullable|date',
        ]);

        $vehicles = Vehicle::whereIn('id', collect($request->input('locations', []))
            ->pluck('vehicle_id')->filter(fn ($id) => is_numeric($id))->unique()->values())
            ->get()
            ->keyBy('id');

        $validator->after(function ($validator) use ($request, $vehicles) {
            foreach ((array) $request->input('locations', []) as $i => $loc) {
                $id = $loc['vehicle_id'] ?? null;
                if (is_numeric($id) && ! $vehicles->has((int) $id)) {
                    $attribute = "locations.{$i}.vehicle_id";
                    $validator->errors()->add($attribute, __('validation.exists', ['attribute' => $attribute]));
                }
            }
        });

        if ($validator->fails()) {
            return $this->error('ข้อมูลไม่ถูกต้อง', 422, $validator->errors());
        }

        foreach ($vehicles as $vehicle) {
            if (! $this->locations->canReportFor($request->user(), $vehicle)) {
                return $this->error('คุณไม่ได้รับผิดชอบรถคันนี้', 403);
            }
        }

        $userId = $request->user()->id;
        $now = now();
        $rows = [];
        $latestByVehicle = [];

        foreach ($request->locations as $loc) {
            // ผ่านโมเดลเพื่อให้ cast แปลงค่าเหมือน create() ทุกอย่าง แต่เขียนลงตาราง
            // ทีเดียวทั้งชุด — กล่อง GPS ส่งมาครั้งละหลายสิบจุด ไม่ต้องเป็นหลายสิบ INSERT
            $location = (new VehicleLocation)->forceFill([
                'vehicle_id' => $loc['vehicle_id'],
                'user_id' => $userId,
                'latitude' => $loc['latitude'],
                'longitude' => $loc['longitude'],
                'speed' => $loc['speed'] ?? null,
                'heading' => $loc['heading'] ?? null,
                'accuracy' => $loc['accuracy'] ?? null,
                'recorded_at' => $this->locations->recordedAt($loc['recorded_at'] ?? null),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $rows[] = $location->getAttributes();

            // เก็บเฉพาะตัวล่าสุดของแต่ละรถ
            $vid = $loc['vehicle_id'];
            if (! isset($latestByVehicle[$vid]) || $location->recorded_at > $latestByVehicle[$vid]->recorded_at) {
                $latestByVehicle[$vid] = $location;
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            VehicleLocation::insert($chunk);
        }
        $inserted = count($rows);

        // Broadcast เฉพาะตำแหน่งล่าสุดของแต่ละคัน
        foreach ($latestByVehicle as $vid => $location) {
            $vehicle = $vehicles->get((int) $vid);
            if (! $vehicle) {
                continue;
            }

            $this->locations->broadcastLatest($vehicle, $location);
        }

        return $this->success([
            'inserted' => $inserted,
        ], "บันทึก {$inserted} ตำแหน่งสำเร็จ");
    }

    /**
     * ดึงตำแหน่งล่าสุดของรถทุกคัน — สาธารณะ ไม่มีเบอร์คนขับ
     */
    public function currentLocations(): JsonResponse
    {
        return $this->success($this->currentRows(), 'ตำแหน่งล่าสุดของรถที่กำลังเดินทาง');
    }

    /**
     * แอดมิน: เหมือน [currentLocations] แต่มีเบอร์คนขับให้กดโทร — ใต้ /admin เท่านั้น
     */
    public function adminCurrentLocations(): JsonResponse
    {
        return $this->success($this->currentRows(withDriverPhone: true), 'ตำแหน่งล่าสุดของรถที่กำลังเดินทาง');
    }

    /** @return Collection<int, array<string, mixed>> */
    private function currentRows(bool $withDriverPhone = false): Collection
    {
        // รถที่ "กำลังวิ่งงานอยู่" = รถของรอบที่ยังเดินทางไม่จบเท่านั้น
        //
        // เดิมหน้านี้ไล่ Vehicle::all() แล้วหยิบพิกัดล่าสุดของแต่ละคันมาโดยไม่ดูอายุ
        // รถที่จบทริปไปเป็นเดือนจึงค้างอยู่บนแผนที่ตลอดไปด้วยพิกัดจุดสุดท้ายของรอบเก่า
        $schedules = TripSchedule::with(['trip', 'vehicle'])
            ->whereNotNull('vehicle_id')
            ->where('status', '!=', 'cancelled')
            ->inProgressOn(now(self::TIMEZONE))
            ->orderBy('departure_date')
            ->get()
            ->filter(fn ($schedule) => $schedule->vehicle !== null)
            // รถคันเดียวอาจถูกผูกไว้หลายรอบ — ยึดรอบที่ออกเดินทางก่อน
            ->unique('vehicle_id');

        return $schedules->map(function (TripSchedule $schedule) use ($withDriverPhone) {
            $trackingSince = $this->locations->trackingSince($schedule);

            // พิกัดต้องอยู่ในกรอบเวลาของรอบนี้ ไม่งั้นจะได้จุดสุดท้ายของทริปก่อนหน้า
            $latest = $this->locations->latestPoint((int) $schedule->vehicle_id, $trackingSince);

            return $this->locations->format($schedule->vehicle, $latest, $schedule, $trackingSince)
                + ($withDriverPhone ? ['driver_phone' => $schedule->vehicle->driver_phone] : []);
        })->values();
    }

    /**
     * แอดมิน: รอบไหนแชร์ตำแหน่งรถแล้ว รอบไหนยังไม่แชร์ พร้อมชื่อและเบอร์สตาฟให้โทรตาม
     *
     * แยกจาก [currentLocations] ตั้งใจ — ตัวนั้นมีเส้นทางสาธารณะด้วย ส่วนตัวนี้มีเบอร์
     * โทรของทีมงาน จึงอยู่ใต้ /admin เท่านั้น
     */
    public function sharingStatus(): JsonResponse
    {
        return $this->success(
            $this->locations->sharingBoard(),
            'สถานะการแชร์ตำแหน่งรถของรอบที่กำลังเดินทาง',
        );
    }

    /**
     * ดึงตำแหน่งล่าสุดของรถคันเดียว
     */
    public function currentLocation(Request $request, int $vehicleId): JsonResponse
    {
        $vehicle = Vehicle::findOrFail($vehicleId);

        // นับเฉพาะพิกัดของรอบที่ลูกค้ากำลังรอ — จุดสุดท้ายของทริปก่อนหน้าไม่ใช่
        // "ตำแหน่งล่าสุด" ของรอบนี้ ถึงจะเป็นรถคันเดียวกันก็ตาม
        $schedule = $this->locations->scheduleForTracking(
            $vehicleId,
            $request->integer('schedule_id') ?: null,
        );
        $location = $schedule ? $this->locations->latestForSchedule($vehicle, $schedule) : null;

        if (! $location) {
            return $this->error('รถยังไม่เริ่มส่งตำแหน่งของรอบนี้', 404);
        }

        return $this->success($location, 'ตำแหน่งล่าสุด');
    }

    /**
     * ดึงประวัติการเดินทาง (Geo-history)
     */
    public function locationHistory(Request $request, int $vehicleId): JsonResponse
    {
        Vehicle::findOrFail($vehicleId);

        $validator = Validator::make($request->all(), [
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
            'limit' => 'nullable|integer|min:1|max:1000',
        ]);

        if ($validator->fails()) {
            return $this->error('ข้อมูลไม่ถูกต้อง', 422, $validator->errors());
        }

        $query = VehicleLocation::where('vehicle_id', $vehicleId)
            ->orderByDesc('recorded_at');

        if ($request->from) {
            $query->where('recorded_at', '>=', $request->from);
        }
        if ($request->to) {
            $query->where('recorded_at', '<=', $request->to);
        }

        $limit = $request->limit ?? 200;
        $locations = $query->limit($limit)->get();

        return $this->success($locations, 'ประวัติการเดินทาง');
    }

    // ─── Customer App Endpoints ───────────────────────────────

    /**
     * Guest lookup: ค้นหาการจองโดยไม่ต้องล็อกอิน ใช้ booking_ref + เบอร์โทร 4 หลักท้าย
     * POST /api/v1/bookings/guest-lookup  (public, no auth required)
     */
    public function guestLookup(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'booking_ref' => 'required|string|max:60',
            'phone' => 'required|string|min:4|max:30',
        ]);

        // ต้องมี "ตัวเลข" 4 ตัวจริง ๆ — เคยส่ง "xxxx" แล้วเหลือสตริงว่างซึ่งตรงกับทุกเบอร์
        $last4 = PhoneNumber::last4(is_string($request->phone) ? $request->phone : null);

        if ($validator->fails() || $last4 === '') {
            return $this->error('กรุณากรอกรหัสการจองและเบอร์โทร', 422, $validator->errors());
        }

        $ref = strtoupper(trim($request->booking_ref));
        $missKey = 'guest-lookup:'.sha1($ref);

        // รหัสการจองเดาต่อกันได้ และเบอร์ 4 ตัวท้ายมีแค่หมื่นแบบ — นับครั้งที่ผิดต่อรหัส
        // ไม่ใช่ต่อ IP คนไล่เดาจากหลายเครื่องจึงถูกหยุดเหมือนกัน
        if (RateLimiter::tooManyAttempts($missKey, self::LOOKUP_MAX_MISSES)) {
            return $this->error('ค้นหาผิดหลายครั้งเกินไป กรุณาลองใหม่ภายหลัง', 429);
        }

        $booking = Booking::with(self::guestLookupRelations())
            ->where('booking_ref', $ref)
            ->first();

        if (! $booking) {
            return $this->error('ไม่พบข้อมูลการจอง กรุณาตรวจสอบรหัสอีกครั้ง', 404);
        }

        // ตรวจสอบเบอร์โทรด้วย 4 หลักท้าย
        $matched = $booking->passengers
            ->contains(fn ($p) => PhoneNumber::endsWithLast4($p->phone, $last4));

        if (! $matched) {
            RateLimiter::hit($missKey, 3600);

            return $this->error('เบอร์โทรไม่ตรงกับข้อมูลการจอง กรุณาตรวจสอบอีกครั้ง', 403);
        }

        [$pickupLat, $pickupLng] = $this->resolvePickupCoords($booking);

        $arrival = app(PickupArrivalService::class)->freshArrivalFor($booking);
        $trip = $booking->schedule?->trip;

        return $this->success(GuestBookingPresenter::present($booking, true) + [
            'pickup_lat' => $pickupLat,
            'pickup_lng' => $pickupLng,
            'pickup_point_id' => $this->etaPickupPointId($booking),
            'destination_lat' => $trip?->latitude,
            'destination_lng' => $trip?->longitude,
        ], 'พบข้อมูลการจอง');
    }

    /**
     * ทุกอย่างที่หน้า "ค้นหาการจอง" ของคนที่ยังไม่ล็อกอินต้องใช้ในคำขอเดียว
     *
     * @return list<string>
     */
    private static function guestLookupRelations(): array
    {
        return [
            'schedule.trip',
            'schedule.vehicle',
            'schedule.activeStaff',
            'schedule.itineraryItems',
            'passengers.pickupPoint',
            'seats',
            'pickupPoint',
            'installmentPayments',
        ];
    }

    /**
     * Guest lookup by name: ค้นหาการจองด้วยชื่อผู้เดินทาง + เบอร์โทรเต็ม
     * ไม่เปิดเผย booking_ref / qr_code / share_url และไม่บอกจำนวนเงิน เพราะชื่อ
     * กับเบอร์เป็นสิ่งที่คนอื่นรู้ได้ (ดูกติกาเต็มใน GuestBookingPresenter)
     * POST /api/v1/bookings/guest-lookup-by-name  (public, no auth required)
     */
    public function guestLookupByName(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|min:2|max:150',
            'phone' => 'required|string|min:8|max:30',
        ]);

        // นับเฉพาะตัวเลข — "xxxxxxxx" ยาวพอแต่ไม่มีเบอร์ให้เทียบ
        $inputDigits = preg_replace('/\D/', '', is_string($request->phone) ? $request->phone : '');

        if ($validator->fails() || strlen($inputDigits) < 8) {
            return $this->error('กรุณากรอกชื่อและเบอร์โทรให้ครบถ้วน', 422, $validator->errors());
        }

        $inputName = trim($request->name);
        $missKey = 'guest-lookup-name:'.sha1(mb_strtolower($inputName));

        if (RateLimiter::tooManyAttempts($missKey, self::LOOKUP_MAX_MISSES)) {
            return $this->error('ค้นหาผิดหลายครั้งเกินไป กรุณาลองใหม่ภายหลัง', 429);
        }

        $passengers = BookingPassenger::with(
            collect(self::guestLookupRelations())
                ->map(fn (string $relation) => 'booking.'.$relation)
                ->all()
        )
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($inputName)])
            ->get()
            ->filter(function ($p) use ($inputDigits) {
                $stored = preg_replace('/\D/', '', $p->phone ?? '');

                return $stored !== '' && str_ends_with($stored, substr($inputDigits, -8));
            })
            // จองหมู่คณะที่กรอกชื่อเดียวกันสองแถวเคยได้การ์ดซ้ำสองใบของการจองเดียว
            ->unique(fn ($p) => $p->booking_id);

        if ($passengers->isEmpty()) {
            RateLimiter::hit($missKey, 3600);

            return $this->error('ไม่พบข้อมูลการจองที่ตรงกับชื่อและเบอร์โทรนี้', 404);
        }

        $results = $passengers->map(function ($p) {
            $booking = $p->booking;

            if (! $booking) {
                return null;
            }

            [$pickupLat, $pickupLng] = $this->resolvePickupCoords($booking);

            $arrival = app(PickupArrivalService::class)->freshArrivalFor($booking);

            return GuestBookingPresenter::present($booking, false) + [
                'pickup_lat' => $pickupLat,
                'pickup_lng' => $pickupLng,
                'pickup_point_id' => $this->etaPickupPointId($booking),
                'destination_lat' => $booking->schedule?->trip?->latitude,
                'destination_lng' => $booking->schedule?->trip?->longitude,
            ];
        })->filter()->values()->all();

        return $this->success($results, 'พบข้อมูลการจอง');
    }

    /**
     * ดึงข้อมูลการจอง + ข้อมูลรถ สำหรับ Customer Tracking App
     * GET /api/v1/bookings/{ref}/tracking  (ref = booking_ref เช่น LLK-20250409-0001)
     */
    public function bookingTracking(Request $request, string $ref): JsonResponse
    {
        $booking = Booking::with(['schedule.trip', 'schedule.vehicle', 'schedule.activeStaff', 'pickupPoint'])
            ->where('booking_ref', $ref)
            ->first();

        if (! $booking) {
            return $this->error('ไม่พบข้อมูลการจอง กรุณาตรวจสอบรหัสการจอง', 404);
        }

        $user = $request->user();
        $canViewAnyBooking = $user?->hasAnyRole(['admin', 'operator', 'staff']) ?? false;
        // เจ้าของ, เพื่อนที่ถูกเชิญ (companion) หรือสตาฟ/แอดมิน ดูได้
        $canView = $user && ($canViewAnyBooking || $booking->isAccessibleByUser($user->id));
        if (! $canView) {
            return $this->error('คุณไม่มีสิทธิ์ดูข้อมูลการจองนี้', 403);
        }

        $schedule = $booking->schedule;
        $trip = $schedule?->trip;
        $vehicle = $schedule?->vehicle;

        [$pickupLat, $pickupLng] = $this->resolvePickupCoords($booking);

        $arrival = app(PickupArrivalService::class)->freshArrivalFor($booking);

        // ช่วงที่ลูกค้าดูรถได้ — นับจากเวลารถออกจริง (ไม่ใช่กรอบรับพิกัดที่เปิดกว้าง
        // 12 ชม.) แอปเปิดแผนที่เฉพาะในช่วงนี้ นอกช่วงขึ้นหน้า "รอวันเดินทาง" แทน
        // ไม่ต้องโหลดแผนที่ที่ไม่มีรถให้ดูอยู่แล้ว
        [$opensAt, $closesAt] = $schedule ? $this->locations->viewerWindow($schedule) : [null, null];

        $data = [
            'id' => $booking->id,
            'booking_ref' => $booking->booking_ref,
            'schedule_id' => $booking->schedule_id,
            'vehicle_id' => $schedule?->vehicle_id,
            'trip_title' => $trip?->tr('title') ?? '',
            'departure_point' => $trip?->departure_point ?? '',
            'pickup_lat' => $pickupLat,
            'pickup_lng' => $pickupLng,
            'pickup_point_id' => $this->etaPickupPointId($booking),
            'destination_lat' => $trip?->latitude,
            'destination_lng' => $trip?->longitude,
            'departure_date' => $schedule?->departure_date?->toDateString() ?? '',
            'departs_at' => $schedule?->departs_at?->format('Y-m-d H:i:s'),
            // เวลาไทยแบบตัวเลขนาฬิกา เหมือน departs_at
            'tracking_opens_at' => $opensAt?->format('Y-m-d H:i:s'),
            'tracking_closes_at' => $closesAt?->format('Y-m-d H:i:s'),
            'status' => $booking->status,
            // Vehicle info for driver call button
            'driver_name' => $vehicle?->driver_name,
            'driver_phone' => $vehicle?->driver_phone,
            'license_plate' => $vehicle?->license_plate,
            // หน้าตาของรถ — ทะเบียนอย่างเดียวยังต้องเดินไล่ดูท้ายรถทีละคัน
            // สีกับรูปคันจริงคือสิ่งที่คัดออกได้จากระยะสิบเมตร
            'vehicle_name' => $vehicle?->name,
            'vehicle_color' => $vehicle?->color,
            'vehicle_photo' => MediaDisk::url(is_array($vehicle?->images) ? ($vehicle->images[0] ?? null) : null),
            // รูปรถ รุ่น/สี รูปคนขับ และสตาฟพร้อมบทบาท
            ...TrackingCrewCard::for($schedule),
            // สตาฟกดว่ารถถึงจุดนี้แล้ว พร้อมรูปตรงที่จอด — ส่งเฉพาะที่ยัง "ตอนนี้"
            // จริง (ดู PickupArrivalService::freshArrivalFor) เพราะหน้าจอที่ได้ไป
            // จะพูดว่ารถจอดรออยู่ตรงนั้นเดี๋ยวนี้
            'pickup_arrived_at' => $arrival?->arrived_at?->toIso8601String(),
            'pickup_arrival_note' => $arrival?->arrival_note,
            'pickup_arrival_photo_url' => $arrival?->arrival_photo_url,
            'share_url' => $booking->shareUrl(),
            // รอบที่บินไปไม่มีรถให้ติดตามและไม่มีจุดขึ้นรถ — หน้าจอที่เคยขึ้นว่า
            // "ยังไม่มีสัญญาณรถ" ต้องรู้ว่าให้พูดถึงจุดนัดพบที่สนามบินแทน
            'transport_type' => $schedule?->transport_type,
            'meeting_point' => $schedule?->meeting_point,
            'meeting_map_url' => $schedule?->meeting_map_url,
            'meeting_at' => $schedule?->meetingAt()?->format('Y-m-d H:i:s'),
            'flight_label' => $this->outboundFlightLabel($schedule),
        ];

        return $this->success($data, 'ข้อมูลการจองสำหรับติดตาม');
    }

    /** "Thai Airways TG319" — ป้ายเที่ยวบินขาไปของรอบ; null เมื่อยังไม่ได้กรอก */
    private function outboundFlightLabel(?TripSchedule $schedule): ?string
    {
        $outbound = $schedule?->flightLegs()['outbound'][0] ?? null;
        if (! $outbound) {
            return null;
        }

        $label = trim(($outbound['airline'] ?? '').' '.($outbound['flight_no'] ?? ''));

        return $label !== '' ? $label : null;
    }

    /**
     * Live Share Link: ติดตามรถแบบสาธารณะผ่าน share token (ไม่ต้องล็อกอิน)
     * GET /api/v1/track/{token}
     */
    public function sharedTracking(string $token): JsonResponse
    {
        $booking = Booking::with(['schedule.trip', 'schedule.vehicle', 'pickupPoint'])
            ->where('share_token', strtolower(trim($token)))
            ->first();

        if (! $booking) {
            return $this->error('ไม่พบลิงก์ติดตามรถนี้ อาจหมดอายุหรือถูกยกเลิก', 404);
        }

        $schedule = $booking->schedule;
        $trip = $schedule?->trip;
        $vehicle = $schedule?->vehicle;

        [$pickupLat, $pickupLng] = $this->resolvePickupCoords($booking);

        $arrival = app(PickupArrivalService::class)->freshArrivalFor($booking);
        $pickupName = $booking->pickupPoint?->pickup_location
            ?? $trip?->departure_point
            ?? '';

        $status = $booking->status;
        $payload = [
            'trip_title' => $trip?->tr('title') ?? 'ทริปของคุณ',
            'status' => $status,
            'departure_date' => $schedule?->departure_date?->toDateString() ?? '',
            'departs_at' => $schedule?->departs_at?->format('Y-m-d H:i:s'),
            'pickup' => [
                'name' => $pickupName,
                'lat' => $pickupLat,
                'lng' => $pickupLng,
                // สตาฟกดว่ารถถึงจุดนี้แล้ว — คนที่บ้านที่เฝ้าลิงก์นี้อยู่ถามคำถาม
                // เดียวกับคนที่ยืนรออยู่: ถึงหรือยัง
                'arrived_at' => $arrival?->arrived_at?->toIso8601String(),
                'arrival_note' => $arrival?->arrival_note,
            ],
            'vehicle' => null,
            'eta' => null,
            'trackable' => false,
            'message' => '',
        ];

        if (in_array($status, ['cancelled', 'refunded'], true)) {
            $payload['message'] = 'การจองนี้ถูกยกเลิกแล้ว';

            return $this->success($payload, 'ข้อมูลการติดตาม');
        }

        // เปิดให้ติดตามตั้งแต่ "วันที่รถออกจริง" (departs_at อาจเป็นคืนก่อนวันทริป)
        // จนถึงสิ้นสุดทริป (return_date ถ้ามี ไม่งั้นวันทริป)
        // เทียบเป็น "วัน" ตามเวลาไทย — departs_at/วันทริปเก็บเวลาไทยตรง ๆ ในคอลัมน์ชนิด
        // UTC ถ้าเทียบกับ now() ตรง ๆ เช้ามืดวันเดินทาง (00:00–07:00) ยังเป็น "เมื่อวาน"
        // ของ UTC แล้วที่บ้านจะได้ข้อความว่ายังไม่ถึงวันออกเดินทาง ทั้งที่รถออกไปแล้ว
        $trackFrom = $schedule?->effectiveDepartsAt()?->toDateString();
        $trackUntil = ($schedule?->return_date ?? $schedule?->departure_date)?->toDateString();
        $today = now(TripSchedule::REVIEW_AVAILABLE_TIMEZONE)->toDateString();
        if ($trackFrom && $today < $trackFrom) {
            $payload['message'] = 'จะติดตามรถได้ในวันออกเดินทาง';

            return $this->success($payload, 'ข้อมูลการติดตาม');
        }
        if ($trackUntil && $today > $trackUntil) {
            $payload['message'] = 'ทริปนี้สิ้นสุดแล้ว';

            return $this->success($payload, 'ข้อมูลการติดตาม');
        }

        $vehicleId = $schedule?->vehicle_id;
        $location = ($vehicle && $schedule) ? $this->locations->latestForSchedule($vehicle, $schedule) : null;

        if (! $vehicleId || ! $location) {
            // คำยืนยันของสตาฟชนะการไม่มีสัญญาณ — หน้านี้เคยบอกว่า "รถยังไม่เริ่ม
            // ส่งตำแหน่ง" ทั้งที่รถจอดรับผู้โดยสารอยู่ตรงนั้นแล้ว
            $payload['message'] = $arrival
                ? 'รถถึงจุดรับแล้ว'.($arrival->arrival_note ? ' · '.$arrival->arrival_note : '')
                : 'รถยังไม่เริ่มส่งตำแหน่ง โปรดติดตามอีกครั้ง';

            return $this->success($payload, 'ข้อมูลการติดตาม');
        }

        $payload['vehicle'] = [
            'lat' => (float) $location['latitude'],
            'lng' => (float) $location['longitude'],
            'speed' => isset($location['speed']) ? (float) $location['speed'] : null,
            'heading' => isset($location['heading']) ? (float) $location['heading'] : null,
            'license_plate' => $vehicle?->license_plate,
            'driver_name' => $vehicle?->driver_name,
            'updated_at' => $location['recorded_at'] ?? null,
        ];

        if ($pickupLat !== null && $pickupLng !== null) {
            $eta = $this->haversineEta(
                (float) $location['latitude'],
                (float) $location['longitude'],
                (float) $pickupLat,
                (float) $pickupLng,
                isset($location['speed']) ? (float) $location['speed'] : null,
            );
            $payload['eta'] = $eta;
        }

        $payload['trackable'] = true;

        return $this->success($payload, 'ข้อมูลการติดตาม');
    }

    /**
     * คืนพิกัดจุดรับของการจอง — ใช้ pickup point ของการจองก่อน ถ้าไม่มีค่อย fallback เป็นพิกัดทริป
     *
     * @return array{0: ?float, 1: ?float}
     */
    /**
     * จุดรับประจำที่ใช้จับคู่กับ ETA ร่วมของรถ (tracking/schedules/{id}/eta)
     * — ปักหมุดเองไม่มีจุดประจำ แอปคิด ETA จากเส้นตรงเอง
     */
    private function etaPickupPointId(Booking $booking): ?int
    {
        if (! $booking->pickup_point_id || app(PickupArrivalService::class)->hasCustomPickup($booking)) {
            return null;
        }

        return (int) $booking->pickup_point_id;
    }

    private function resolvePickupCoords(Booking $booking): array
    {
        $point = $booking->pickupPoint;
        if ($point && $point->latitude !== null && $point->longitude !== null) {
            return [(float) $point->latitude, (float) $point->longitude];
        }

        $trip = $booking->schedule?->trip;

        return [$trip?->latitude, $trip?->longitude];
    }

    /**
     * ประมาณ ETA จากระยะ haversine — เร็ว ฟรี ไม่เรียก Google API
     *
     * @return array{minutes: int, distance_km: float}
     */
    private function haversineEta(
        float $fromLat,
        float $fromLng,
        float $toLat,
        float $toLng,
        ?float $speedKmh,
    ): array {
        $earthRadius = 6371.0; // km
        $dLat = deg2rad($toLat - $fromLat);
        $dLng = deg2rad($toLng - $fromLng);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($fromLat)) * cos(deg2rad($toLat)) * sin($dLng / 2) ** 2;
        $distanceKm = $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));

        // ใช้ความเร็วจริงถ้าเชื่อถือได้ ไม่งั้นสมมติ 35 km/h (รถวิ่งในเมือง/ต่างจังหวัด)
        $effectiveSpeed = ($speedKmh !== null && $speedKmh >= 8.0) ? $speedKmh : 35.0;
        $minutes = (int) round(($distanceKm / $effectiveSpeed) * 60);

        return [
            'minutes' => max($minutes, 0),
            'distance_km' => round($distanceKm, 2),
        ];
    }

    // ─── Public Driver App Endpoints ─────────────────────────

    /**
     * รายการรถทั้งหมด (Public - สำหรับ Driver App)
     */
    public function vehicles(): JsonResponse
    {
        // ไม่ eager load latestLocation: ไม่ได้ส่งออกไปสักฟิลด์ แต่ latestOfMany ต้อง
        // กวาดทั้งตาราง vehicle_locations ทุกครั้งที่ endpoint สาธารณะนี้ถูกเรียก
        $vehicles = Vehicle::orderBy('name')->get();

        $data = $vehicles->map(function ($v) {
            return [
                'id' => $v->id,
                'name' => $v->name,
                'type' => $v->type,
                'capacity' => $v->capacity,
                'license_plate' => $v->license_plate,
                'color' => $v->color,
                'driver_name' => $v->driver_name,
                // endpoint นี้ไม่ต้องล็อกอิน — ไม่ส่งเบอร์คนขับออกไปให้ใครก็ได้ดึงทั้งกองรถ
                'driver_photo' => $v->driver_photo,
                'images' => $v->images ?? [],
            ];
        });

        return $this->success($data, 'รายการรถทั้งหมด');
    }

    /**
     * ดึง Schedule วันนี้ของรถคันนั้น (Public)
     */
    public function vehicleTodaySchedules(int $id): JsonResponse
    {
        $vehicle = Vehicle::findOrFail($id);

        $schedules = TripSchedule::with('trip')
            ->where('vehicle_id', $id)
            // วันไทย ไม่ใช่ today() ของ UTC — ไม่งั้นช่วงเช้ามืดหน้านี้ว่างเปล่า
            ->departingOn(today('Asia/Bangkok'))
            ->whereNotIn('status', ['cancelled'])
            ->orderBy('departure_date')
            ->get();

        $data = $schedules->map(function ($s) {
            return [
                'id' => $s->id,
                'trip_title' => $s->trip?->tr('title') ?? '',
                'trip_location' => $s->trip->location ?? '',
                'departure_point' => $s->trip->departure_point ?? '',
                'destination_lat' => $s->trip->latitude,
                'destination_lng' => $s->trip->longitude,
                'departure_date' => $s->departure_date->toDateString(),
                'total_seats' => $s->total_seats,
                'booked_seats' => $s->booked_seats,
                'available_seats' => $s->available_seats,
                'status' => $s->status,
            ];
        });

        return $this->success($data, 'รอบเดินทางวันนี้');
    }
}
