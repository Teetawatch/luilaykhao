<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\CancelBookingRequest;
use App\Http\Requests\Booking\ChangePickupRequest;
use App\Http\Requests\Booking\CreateBookingRequest;
use App\Http\Requests\Booking\RescheduleBookingRequest;
use App\Http\Resources\BookingResource;
use App\Http\Resources\SchedulePhotoResource;
use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\Review;
use App\Models\StayBooking;
use App\Models\Trip;
use App\Models\TripPost;
use App\Models\TripSchedule;
use App\Models\VanHire;
use App\Services\BookingService;
use App\Services\ConvoyService;
use App\Services\ForceMajeureService;
use App\Services\ModerationService;
use App\Services\MyBookingsFeedService;
use App\Services\PartnerRewardService;
use App\Services\PartnerService;
use App\Services\PickupStatusService;
use App\Services\PickupWaitService;
use App\Services\RefundService;
use App\Services\StayPresenter;
use App\Services\VanHireService;
use App\Services\WeatherService;
use App\Support\ClientChannel;
use App\Support\TermsConsent;
use App\Traits\ApiResponse;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    use ApiResponse;

    public function __construct(
        private BookingService $bookingService,
        private WeatherService $weatherService,
        private ModerationService $moderation,
        private PartnerService $partnerService,
    ) {}

    /** ใบจองที่ยังมีผลอยู่ — คำขอรหัสเดิมได้ใบนี้คืนแทนการจองใหม่ */
    private const LIVE_STATUSES = ['pending', 'confirmed', 'completed'];

    /**
     * สร้างใบจอง — ส่งคำขอเดิมซ้ำ (client_request_id เดียวกัน) ได้ใบเดิมคืนเสมอ
     *
     * เน็ตหลุดหลังเซิร์ฟเวอร์สร้างใบจองแล้ว ลูกค้าเห็นแค่ "เชื่อมต่อไม่ได้" แล้วกดใหม่
     * รอบที่มีผังที่นั่งชนที่นั่งเดิมจึงไม่ซ้ำ แต่รอบไม่มีผัง/จอยทริปได้ใบจองสองใบจริง
     */
    public function store(CreateBookingRequest $request): JsonResponse
    {
        $requestId = $request->filled('client_request_id') ? (string) $request->input('client_request_id') : null;
        if ($requestId === null) {
            return $this->createFromRequest($request, null);
        }

        $userId = $request->user()->id;
        // ใบแรกอาจยังสร้างไม่เสร็จตอนที่คำขอซ้ำมาถึง — รอให้จบก่อนค่อยดูว่ามีใบแล้วหรือยัง
        $lock = Cache::lock("booking-create:{$userId}:{$requestId}", 60);

        try {
            $lock->block(15);
        } catch (LockTimeoutException) {
            return $this->error('กำลังสร้างการจองของคุณอยู่ กรุณารอสักครู่แล้วดูที่การจองของฉัน', 409);
        } catch (\Throwable $e) {
            // cache ล่มต้องไม่ทำให้จองไม่ได้ — unique index ยังกันใบซ้ำอยู่ชั้นสุดท้าย
            Log::warning('Booking create continues without the request lock', ['error' => $e->getMessage()]);
            $lock = null;
        }

        try {
            $existing = Booking::where('user_id', $userId)->where('client_request_id', $requestId)->first();

            if ($existing && in_array($existing->status, self::LIVE_STATUSES, true)) {
                return $this->success(
                    new BookingResource($existing->load(['passengers.pickupPoint', 'passengers.options.group', 'passengers.options.choice', 'seats', 'schedule.trip'])),
                    'สร้างการจองสำเร็จ',
                );
            }

            // ใบเดิมถูกยกเลิก/หมดเวลาไปแล้ว — คำขอนี้คือการจองใหม่จริง ๆ
            $existing?->forceFill(['client_request_id' => null])->saveQuietly();

            return $this->createFromRequest($request, $requestId);
        } finally {
            $lock?->release();
        }
    }

    /**
     * คำขอจองที่ไม่รู้ผล (เน็ตหลุด/ปิดแอปกลางทาง) ได้ใบจองแล้วหรือยัง
     *
     * แอปถามก่อนส่งข้อมูลชุดใหม่ — ลูกค้าแก้ข้อมูลหลังเน็ตหลุดแล้วกดจองอีกครั้ง ต้องได้
     * รู้ว่าใบแรกเกิดแล้ว ไม่ใช่ได้ใบเดิมที่ข้อมูลเก่ากลับไปเงียบ ๆ
     */
    public function byRequest(Request $request, string $requestId): JsonResponse
    {
        $userId = $request->user()->id;
        $lock = Cache::lock("booking-create:{$userId}:{$requestId}", 60);

        // คำขอแรกอาจยังสร้างใบจองอยู่ — ตอบ "ไม่มี" ตอนนี้จะกลายเป็นใบที่สอง
        try {
            $lock->block(15);
            $lock->release();
        } catch (LockTimeoutException) {
            return $this->error('กำลังสร้างการจองของคุณอยู่ กรุณารอสักครู่แล้วดูที่การจองของฉัน', 409);
        } catch (\Throwable $e) {
            Log::warning('Booking request lookup continues without the lock', ['error' => $e->getMessage()]);
        }

        $booking = Booking::where('user_id', $userId)
            ->where('client_request_id', $requestId)
            ->whereIn('status', self::LIVE_STATUSES)
            ->first();

        return $this->success([
            'booking' => $booking ? [
                'booking_ref' => $booking->booking_ref,
                'status' => $booking->status,
                'schedule_id' => $booking->schedule_id,
            ] : null,
        ]);
    }

    private function createFromRequest(CreateBookingRequest $request, ?string $requestId): JsonResponse
    {
        // ข้ามขั้นชำระเงินแล้วยืนยันใบจองทันที — สิทธิ์ของบัญชีแอดมินเท่านั้น
        // ผู้ใช้ทั่วไปที่ส่งธงนี้มาเองจะได้ใบจอง pending ตามปกติ ไม่ใช่ข้อผิดพลาด
        // เพราะไม่มีอะไรให้เดา และช่องทางเก่าที่ยังไม่รู้จักธงนี้ต้องทำงานเหมือนเดิม
        $skipPayment = $request->boolean('skip_payment') && $request->user()->hasRole('admin');
        $waivePayment = $skipPayment && $request->input('skip_payment_mode') === 'waive';

        try {
            // อ่านก่อนสร้างใบจอง — เวอร์ชันที่ลูกค้าเห็นไม่ตรงฉบับปัจจุบันต้องไม่ได้ใบจอง
            $termsConsent = TermsConsent::fromRequest($request);

            $booking = $this->bookingService->createBooking(
                userId: $request->user()->id,
                scheduleId: $request->schedule_id,
                passengers: $request->passengers,
                seatIds: $request->seat_ids ?? [],
                pickupPointId: $request->pickup_point_id,
                vehicleOptionId: $request->vehicle_option_id ? (int) $request->vehicle_option_id : null,
                pickupRegion: $request->pickup_region,
                isGroup: (bool) $request->is_group,
                groupName: $request->group_name,
                groupNotes: $request->group_notes,
                promotionCode: $request->promotion_code,
                isJoinTrip: (bool) $request->is_join_trip,
                selectedAddons: $request->selected_addons ?? [],
                selectedRentals: $request->selected_rentals ?? [],
                customPickup: $request->filled('custom_pickup_lat') ? [
                    'label' => $request->custom_pickup_label,
                    'lat' => (float) $request->custom_pickup_lat,
                    'lng' => (float) $request->custom_pickup_lng,
                    'note' => $request->custom_pickup_note,
                ] : null,
                isGift: $request->boolean('is_gift'),
                giftFromName: $request->gift_from_name,
                giftMessage: $request->gift_message,
                skipPayment: $skipPayment,
                waivePayment: $waivePayment,
                // แอดมินข้ามขั้นชำระเงิน = จองให้ลูกค้า ไม่ใช่ลูกค้าจองผ่านเว็บเอง
                source: $skipPayment ? ClientChannel::ADMIN : null,
                termsConsent: $termsConsent,
                giftVoucherCode: $request->gift_voucher_code,
                coinsToUse: (int) $request->input('coins_to_use', 0),
                pointsToUse: (int) $request->input('points_to_use', 0),
                requireHotelPickup: ! $skipPayment,
                guideLanguage: $request->filled('guide_language') ? (string) $request->guide_language : null,
                clientRequestId: $requestId,
            );

            $attributed = $request->filled('partner_code') && $this->partnerService->attributeFromCode(
                $booking,
                $request->partner_code,
                $request->input('partner_source', 'link'),
                $request->filled('partner_post_id') ? (int) $request->input('partner_post_id') : null,
                $request->filled('partner_link') ? (string) $request->input('partner_link') : null,
            );
            if (! $attributed && ! $skipPayment) {
                // เครื่องนี้ไม่ได้จำโค้ดไว้ (จองจากอีกเครื่อง/แอป) หรือโค้ดที่จำไว้ใช้ไม่ได้แล้ว —
                // ใช้คลิกล่าสุดของบัญชีที่ยังอยู่ในช่วง (ตรงกับ "แนะนำโดย …" ที่ partners/check บอกหน้าจอง)
                $this->partnerService->attributeFromAccount($booking);
            }

            if (! $skipPayment && $booking->partner_id) {
                app(PartnerRewardService::class)->bookingStarted($booking);
            }

            return $this->success(
                new BookingResource($booking),
                match (true) {
                    $waivePayment => 'ยืนยันการจองสำเร็จ (ไม่ต้องเก็บเงินจากลูกค้า)',
                    $skipPayment => 'ยืนยันการจองสำเร็จ ลูกค้าชำระเงินทีหลังในแอปได้',
                    $booking->payment_method === Booking::PAYMENT_METHOD_GIFT_VOUCHER => 'ยืนยันการจองสำเร็จ ชำระครบด้วยบัตรของขวัญ',
                    default => 'สร้างการจองสำเร็จ',
                },
                201,
            );
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * รายละเอียดการจองหนึ่งรายการ
     *
     * booking_ref เป็นรูปแบบที่เดาได้ (LLK-วันที่-เลขสี่หลัก) จึงกันสิทธิ์ที่ตัวผู้เรียก
     * ไม่ใช่ที่ความลับของรหัส — เจ้าของ เพื่อนที่ถูกเชิญ และทีมงานเท่านั้นที่เปิดดูได้
     * (กติกาเดียวกับ VehicleTrackingController::bookingTracking)
     */
    public function show(Request $request, string $ref): JsonResponse
    {
        $booking = Booking::where('booking_ref', $ref)
            ->with([
                'user',
                'schedule.trip',
                // ปุ่ม "รถรับส่ง" (สนามบิน/โรงแรม) — BookingResource.transfer_ordering
                'schedule.trip.transferServices',
                'transferBookings',
                'schedule.pickupPoints',
                'schedule.staff',
                'schedule.vehicle',
                'pickupPoint',
                'seats',
                'passengers.pickupPoint',
                'passengers.options.group',
                'passengers.options.choice',
                // ที่นั่งของใคร — meeting_guide ราย viewer (TripActivityViewer)
                'members',
                // เอกสารแนบที่ทริปขอ — หน้ารายละเอียดคือที่ที่ลูกค้าตามมาแนบทีหลัง
                'documents',
                // เงื่อนไขที่ลูกค้ากดยอมรับตอนจอง — ให้ย้อนอ่านได้ว่าตกลงอะไรไว้
                'termAcceptance',
                'installmentPayments',
                'splitShares',
                // เฉพาะรีวิวของผู้ที่กำลังดู (เจ้าของหรือเพื่อนร่วมเดินทาง) เพื่อให้ can_review เป็นรายคน
                'review' => fn ($q) => $q->where('user_id', auth()->id()),
                'staffReviews' => fn ($q) => $q->where('reviewer_user_id', auth()->id()),
            ])
            ->firstOrFail();

        $user = $request->user();
        $isTeam = $user->hasAnyRole(['admin', 'operator', 'staff']);

        if (! $isTeam && ! $booking->isAccessibleByUser($user->id)) {
            return $this->error('คุณไม่มีสิทธิ์ดูข้อมูลการจองนี้', 403);
        }

        $this->attachWeather($booking);
        $this->attachConvoy($booking);

        return $this->success(new BookingResource($booking));
    }

    /**
     * "คุณอยู่รถคัน 2 จาก 4" — เฉพาะรอบที่ออกเป็นขบวน (ทริปเดียวกันวันเดียวกันหลายคัน)
     * การ์ดฝั่งลูกค้าไม่มีเบอร์ทีมงานและข้อมูลคันอื่น ดู ConvoyService::customerCard
     */
    private function attachConvoy(Booking $booking): void
    {
        $schedule = $booking->schedule;
        if (! $schedule) {
            return;
        }

        try {
            $card = app(ConvoyService::class)->customerCard($schedule);
            if ($card) {
                $schedule->convoy_card = $card;
            }
        } catch (\Throwable $e) {
            Log::warning('Unable to attach convoy to booking', [
                'booking_ref' => $booking->booking_ref,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Best-effort: attach the departure-day forecast to the booking's schedule
     * so the booking detail screen can surface it. Never let a weather lookup
     * failure break the booking response, and never wait on the provider here —
     * cachedForecastFor() reads the stored row and queues a refresh.
     */
    private function attachWeather(Booking $booking): void
    {
        $schedule = $booking->schedule;
        $trip = $schedule?->trip;

        if (! $schedule || ! $trip || $trip->latitude === null || $trip->longitude === null) {
            return;
        }

        $this->attachTripWeather($schedule);

        $date = $schedule->departure_date?->toDateString();
        if (! $date) {
            return;
        }

        try {
            $forecast = $this->weatherService->cachedForecastFor(
                (float) $trip->latitude,
                (float) $trip->longitude,
                $date,
            );

            if ($forecast) {
                $schedule->weather_forecast = $forecast->toPayload();
            }
        } catch (\Throwable $e) {
            Log::warning('Unable to attach weather to booking', [
                'booking_ref' => $booking->booking_ref,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /** ทริปต่างประเทศ: อากาศทั้งทริป ให้หน้าจัดกระเป๋าบอกว่าต้องเตรียมอะไรไปบ้าง */
    private function attachTripWeather(TripSchedule $schedule): void
    {
        if ($schedule->trip?->isInternational()) {
            $schedule->trip_weather = $this->weatherService->daysOf($schedule, $schedule->trip);
        }
    }

    /** สถานะที่ถือว่า "กำลังจะมาถึง" และ "ผ่านมาแล้ว" — ต้องตรงกับแท็บบนหน้าเว็บ. */
    private const UPCOMING_STATUSES = ['pending', 'confirmed'];

    private const PAST_STATUSES = ['cancelled', 'refunded', 'completed'];

    private const CANCELLED_STATUSES = ['cancelled', 'refunded'];

    /**
     * รายการจองของผู้ใช้
     *
     * ค่าเริ่มต้นคืนทั้งหมดในครั้งเดียว เพราะแอปมือถือที่ปล่อยไปแล้วเก็บผลลัพธ์ลง
     * offline cache ทั้งก้อน — ถ้าเปลี่ยนไปแบ่งหน้าโดยปริยาย แอปจะเห็นแค่หน้าแรก
     * เงียบ ๆ. เว็บที่ต้องการแบ่งหน้าให้ส่ง per_page มาเอง
     *
     * scope มีสองชุด:
     * - upcoming / past — แบ่งตามสถานะ (หน้าเว็บ)
     * - current / history — แบ่งตามวันที่ (แอป) ใบที่เดินทางจบแล้วส่วนใหญ่ยังเป็น
     *   confirmed ตลอดไป การแบ่งตามสถานะจึงไม่ทำให้รายการ "กำลังจะถึง" เล็กลงเลย
     *   current = ยังไม่จบ (โหลดครบทีเดียว จำนวนจำกัดโดยธรรมชาติ)
     *   history = ส่วนที่เหลือทั้งหมด เรียงวันเดินทางล่าสุดก่อน แบ่งหน้าได้
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'scope' => ['nullable', 'string', 'in:upcoming,past,current,history'],
        ]);
        $scope = $data['scope'] ?? null;

        $userId = $request->user()->id;

        // การจองที่ผู้ใช้เป็นเจ้าของ หรือถูกเชิญเข้าร่วมในฐานะเพื่อน (companion)
        // เก็บแถวไว้ด้วย — BookingResource ต้องรู้ว่าผู้ดูเป็นสมาชิกใบไหน (primeMemberships)
        $memberships = BookingMember::where('user_id', $userId)
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->orderBy('id')
            ->get();
        $memberBookingIds = $memberships->pluck('booking_id')->unique()->values();

        // สร้างใหม่ทุกครั้งแทนการ clone เพื่อให้แน่ใจว่า query นับจำนวนไม่ติดเงื่อนไข
        // scope หรือ eager load ของ query หลักมาด้วย
        $mine = fn () => Booking::query()->where(function ($inner) use ($userId, $memberBookingIds) {
            $inner->where('user_id', $userId)
                ->orWhereIn('id', $memberBookingIds);
        });

        $query = $mine()
            ->when(
                in_array($scope, ['upcoming', 'past'], true),
                fn ($q) => $q->whereIn(
                    'status',
                    $scope === 'upcoming' ? self::UPCOMING_STATUSES : self::PAST_STATUSES,
                ),
            )
            ->when($scope === 'current', fn ($q) => $this->whereStillCurrent($q))
            ->when($scope === 'history', fn ($q) => $q->whereNot(fn ($inner) => $this->whereStillCurrent($inner)))
            ->with($this->listRelations($userId))
            // ประวัติแบ่งหน้าตามวันเดินทาง (ล่าสุดก่อน) ตรงกับที่แอปเรียงแสดง — ถ้าแบ่ง
            // ตามวันที่จอง หน้าถัดไปจะมีทริปที่ต้องแทรกขึ้นไปเหนือรายการที่เห็นอยู่แล้ว
            ->when(
                $scope === 'history',
                fn ($q) => $q->orderByDesc(
                    TripSchedule::select('departure_date')
                        ->whereColumn('trip_schedules.id', 'bookings.schedule_id')
                        ->limit(1),
                )->orderByDesc('bookings.id'),
                fn ($q) => $q->orderByDesc('created_at'),
            );

        // จำนวนของแต่ละแท็บต้องนับจากการจองทั้งหมดของผู้ใช้ ไม่ใช่จากหน้าที่กำลังดู
        // หรือจาก scope ที่กรองอยู่ ไม่งั้นตัวเลขบนแท็บจะเปลี่ยนไปมาตามหน้า
        // นับต่อสถานะทีเดียวแล้วรวมเอง แทน COUNT แยกทีละแท็บ
        $byStatus = $this->countByStatus($mine());
        $meta = [
            'upcoming_count' => $this->sumStatuses($byStatus, self::UPCOMING_STATUSES),
            'past_count' => $this->sumStatuses($byStatus, self::PAST_STATUSES),
        ];

        if (in_array($scope, ['current', 'history'], true)) {
            $history = fn () => $mine()->whereNot(fn ($inner) => $this->whereStillCurrent($inner));
            $travelled = fn () => $history()->whereNotIn('bookings.status', self::CANCELLED_STATUSES);
            $historyByStatus = $this->countByStatus($history());
            $historyCount = array_sum($historyByStatus);
            $cancelledCount = $this->sumStatuses($historyByStatus, self::CANCELLED_STATUSES);

            $meta += [
                'current_count' => $this->whereStillCurrent($mine())->count(),
                'history_count' => $historyCount,
                // แท็บ "เดินทางแล้ว" / "ยกเลิก" ของแอปนับจากตรงนี้ เพราะแอปถือประวัติไว้แค่บางหน้า
                'travelled_count' => $historyCount - $cancelledCount,
                'cancelled_count' => $cancelledCount,
                // แท็บ "กำลังคืนเงิน/คืนเงินแล้ว" ของแอป = ใบยกเลิกที่มีเรื่องคืนเงิน (ตรงกับ
                // RefundService::stateOf ไม่เป็น null) ใบยกเลิกที่ไม่มีเงินคืนไปอยู่ "ที่ผ่านมา"
                'refund_count' => $history()
                    ->whereIn('bookings.status', self::CANCELLED_STATUSES)
                    ->where(fn ($q) => $q
                        ->whereIn('bookings.refund_status', [...RefundService::OPEN_STATES, RefundService::REFUNDED])
                        ->orWhere(fn ($inner) => $inner
                            ->whereNull('bookings.refund_status')
                            ->where('bookings.status', 'refunded')))
                    ->count(),
                'destinations_count' => Trip::query()
                    ->whereIn('id', TripSchedule::query()
                        ->select('trip_id')
                        ->whereIn('id', $travelled()->select('bookings.schedule_id')))
                    ->whereNotNull('location')
                    ->where('location', '!=', '')
                    ->distinct()
                    ->count('location'),
            ];
        }

        if (! isset($data['per_page'])) {
            $bookings = $query->get();
            $this->primeMemberships($bookings, $userId, $memberships);
            $this->attachNextTripWeather($bookings);
            // ทริปที่ฝังในแต่ละใบนับยอดจอง/รีวิวรวดเดียว แทนใบละ 7 คิวรี
            Trip::loadListStats($bookings->map(fn ($b) => $b->schedule?->trip));

            return $this->success(
                $bookings->map(fn ($b) => new BookingResource($b))->values(),
                meta: $meta,
            );
        }

        $bookings = $query->paginate($data['per_page']);
        $this->primeMemberships($bookings->getCollection(), $userId, $memberships);
        $this->attachNextTripWeather($bookings->getCollection());
        Trip::loadListStats($bookings->getCollection()->map(fn ($b) => $b->schedule?->trip));

        return $this->paginated(
            $bookings->through(fn ($b) => new BookingResource($b)),
            meta: $meta,
        );
    }

    /**
     * ทุกการจองของผู้ใช้ในรายการเดียว (ทริป เที่ยวบิน ที่พัก) สำหรับหน้า "การจองของฉัน"
     * บนเว็บ — แท็บ all|upcoming|past|refund และประเภท trip|flight|stay แบ่งหน้าที่นี่
     * แต่ละรายการคือ {type, kind, bucket, booking} โดย booking เป็นรูปเดียวกับ
     * `GET bookings` (ทริป) หรือ `GET stay-bookings` (ที่พัก)
     */
    public function feed(Request $request, MyBookingsFeedService $feed): JsonResponse
    {
        $data = $request->validate([
            'tab' => ['nullable', 'string', Rule::in(MyBookingsFeedService::TABS)],
            'kind' => ['nullable', 'string', Rule::in(MyBookingsFeedService::KINDS)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);
        $userId = $request->user()->id;
        $perPage = (int) ($data['per_page'] ?? 8);
        $page = (int) ($data['page'] ?? 1);

        $result = $feed->entries(
            $userId,
            fn ($q) => $this->whereStillCurrent($q),
            $data['kind'] ?? null,
            $data['tab'] ?? 'all',
        );
        $total = $result['entries']->count();
        $slice = $result['entries']->forPage($page, $perPage)->values();

        $memberships = BookingMember::where('user_id', $userId)
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->orderBy('id')
            ->get();
        $trips = Booking::with($this->listRelations($userId))
            ->whereIn('id', $slice->where('type', 'trip')->pluck('id'))
            ->get();
        $this->primeMemberships($trips, $userId, $memberships);
        Trip::loadListStats($trips->map(fn ($b) => $b->schedule?->trip));
        $trips = $trips->keyBy('id');
        $stays = StayBooking::with(['stay', 'roomType', 'review', 'tripBooking'])
            ->whereIn('id', $slice->where('type', 'stay')->pluck('id'))
            ->get()
            ->keyBy('id');
        $vans = VanHire::with(['package', 'vehicle', 'driver'])
            ->whereIn('id', $slice->where('type', 'van')->pluck('id'))
            ->get()
            ->keyBy('id');
        $vanHires = app(VanHireService::class);

        $items = $slice->map(function (array $entry) use ($trips, $stays, $vans, $vanHires, $request) {
            $booking = match ($entry['type']) {
                'trip' => $trips->has($entry['id']) ? (new BookingResource($trips[$entry['id']]))->resolve($request) : null,
                'van' => $vans->has($entry['id']) ? $vanHires->present($vans[$entry['id']]) : null,
                default => $stays->has($entry['id']) ? StayPresenter::booking($stays[$entry['id']]) : null,
            };

            return $booking === null ? null : [
                'type' => $entry['type'],
                'kind' => $entry['kind'],
                'bucket' => $entry['bucket'],
                'booking' => $booking,
            ];
        })->filter()->values();

        return $this->success($items, meta: [
            'current_page' => $page,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'per_page' => $perPage,
            'total' => $total,
            'counts' => $result['counts'],
            'kinds' => $result['kinds'],
        ]);
    }

    /** ความสัมพันธ์ที่ BookingResource ใช้ในรายการจอง — ใช้ร่วมกันทั้ง index และ feed */
    private function listRelations(int $userId): array
    {
        return [
            'user',
            'schedule.trip',
            'schedule.pickupPoints',
            'schedule.staff',
            'schedule.vehicle',
            // ผู้ร่วมเดินทางทั้งหมดในรอบ (ทุกการจองที่ยัง active) สำหรับแสดงอวาตาร์
            'schedule.bookings' => fn ($q) => $q->select('id', 'schedule_id', 'user_id', 'status')
                ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES),
            // เอาเฉพาะคอลัมน์ที่ใช้แสดงชื่อ — ไม่ดึง id_card/allergies/health_notes
            // ที่เข้ารหัสไว้ ไม่งั้นแค่เปิดหน้า "การจองของฉัน" ก็ต้องถอดรหัส
            // 3 ฟิลด์ต่อผู้โดยสารทุกคนของทุกรอบที่เกี่ยวข้อง
            'schedule.bookings.passengers' => fn ($q) => $q->select('id', 'booking_id', 'name', 'nickname'),
            'pickupPoint',
            'seats',
            'passengers.pickupPoint',
            'passengers.options.group',
            'passengers.options.choice',
            'installmentPayments',
            // ยอดที่ต้องจ่ายก่อนขึ้นรถ (BookingResource.boarding_payment)
            'rentalOrders',
            'transferBookings',
            'boardingAllowances',
            'unappliedPayments',
            'splitShares',
            // เฉพาะรีวิวของผู้ที่กำลังดู (เจ้าของหรือเพื่อนร่วมเดินทาง) เพื่อให้ can_review เป็นรายคน
            'review' => fn ($q) => $q->where('user_id', $userId),
            'staffReviews' => fn ($q) => $q->where('reviewer_user_id', $userId),
        ];
    }

    /**
     * @return array<string, int> สถานะ => จำนวนใบ
     */
    private function countByStatus($query): array
    {
        return $query->toBase()
            ->reorder()
            ->groupBy('bookings.status')
            ->selectRaw('bookings.status as status, COUNT(*) as aggregate')
            ->pluck('aggregate', 'status')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /** @param  array<string, int>  $byStatus */
    private function sumStatuses(array $byStatus, array $statuses): int
    {
        return array_sum(array_intersect_key($byStatus, array_flip($statuses)));
    }

    /**
     * บอกทุกใบว่าผู้ดูเป็นสมาชิกด้วยแถวไหน — สมาชิกภาพทั้งหมดของผู้ดูโหลดมาแล้วตอนหาใบจอง
     *
     * @param  Collection<int, Booking>  $bookings
     * @param  Collection<int, BookingMember>  $memberships  เรียงตาม id แล้ว
     */
    private function primeMemberships(Collection $bookings, int $userId, Collection $memberships): void
    {
        $byBooking = $memberships->unique('booking_id')->keyBy('booking_id');

        foreach ($bookings as $booking) {
            $booking->primeMembership($userId, $byBooking->get($booking->id));
        }
    }

    /**
     * ใบจองที่ "ยังไม่จบ" — ยังไม่ยกเลิก และรอบยังไม่ผ่านวันกลับ (เวลาไทย) หรือยังรอเลือก
     * รอบใหม่จากเหตุสุดวิสัย ต้องตรงกับ `_isUpcomingBooking` / `_isPastBooking` ของแอป:
     * ใบที่วันกลับ < วันนี้ คือ "เดินทางแล้ว" แม้สถานะยัง confirmed
     *
     * history คือ whereNot ของเงื่อนไขนี้ทั้งก้อน สองชุดจึงไม่มีใบไหนตกหล่นหรือซ้ำ
     */
    private function whereStillCurrent($query)
    {
        $today = now('Asia/Bangkok')->toDateString();

        return $query->whereIn('bookings.status', Booking::MODIFIABLE_STATUSES)
            ->where(fn ($q) => $q
                ->where(fn ($fm) => $fm->awaitingNewRound())
                // ใบที่รอบหายไปแล้ว — แอปไม่มีวันให้เทียบจึงถือว่ายังไม่จบ
                ->orWhereDoesntHave('schedule')
                ->orWhereHas('schedule', fn ($s) => $s->whereDate('return_date', '>=', $today)));
    }

    /**
     * พยากรณ์อากาศของทริปถัดไป — หน้าแรกของแอปเอาไปแทนบรรทัดใต้ชื่อ
     * ("ภูชี้ฟ้า เสาร์นี้ · ฝน 60%") แนบให้แค่ใบเดียวที่ออกเดินทางใกล้ที่สุด
     * เพื่อให้รายการจองเรียก OpenWeather ได้ไม่เกินครั้งเดียวต่อคำขอ
     * (และส่วนใหญ่ได้จากแคชในตาราง weather_forecasts)
     *
     * @param  Collection<int, Booking>  $bookings
     */
    private function attachNextTripWeather(Collection $bookings): void
    {
        $today = now()->startOfDay();

        $next = $bookings
            ->filter(fn (Booking $b) => in_array($b->status, self::UPCOMING_STATUSES, true)
                && $b->schedule?->departure_date
                && ! $b->schedule->departure_date->isBefore($today))
            ->sortBy(fn (Booking $b) => $b->schedule->departure_date->timestamp)
            ->first();

        if ($next) {
            // attach() คุมช่วงวันพยากรณ์ (วันนี้..+6 วัน) และไม่โยน exception เอง
            $this->weatherService->attach($next->schedule, $next->schedule->trip);
            $this->attachTripWeather($next->schedule);
        }
    }

    public function cancel(CancelBookingRequest $request, string $ref): JsonResponse
    {
        $booking = Booking::where('booking_ref', $ref)
            ->where('user_id', $request->user()->id)
            ->where('status', 'pending')
            ->firstOrFail();

        try {
            // ลูกค้ายกเลิกใบที่ยังไม่จ่ายของตัวเอง (เว็บ แอป LIFF) — ไม่ส่ง SMS: เจ้าตัวเพิ่งกด
            // เอง และกันคนสร้างใบจองด้วยเบอร์คนอื่นแล้วกดยกเลิกวนให้เราเสียเครดิต
            $booking = $this->bookingService->cancelBooking($booking, $request->reason, sms: false);

            return $this->success(new BookingResource($booking), 'ยกเลิกการจองสำเร็จ');
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * ลิงก์การ์ดนับถอยหลังสำหรับแชร์ลงฟีด/สตอรี่ สร้างโทเคนให้ในครั้งแรกที่เรียก
     *
     * เป็น POST เพราะครั้งแรกมันเขียนโทเคนลงการจอง ไม่ใช่การอ่านอย่างเดียว
     * การจองที่ยกเลิกแล้วไม่ได้ลิงก์ — หน้าปลายทางก็ไม่ยอมแสดงอยู่แล้ว
     */
    public function storyLink(Request $request, string $ref): JsonResponse
    {
        $booking = Booking::where('booking_ref', $ref)
            ->where('user_id', $request->user()->id)
            ->whereNot('status', 'cancelled')
            ->firstOrFail();

        return $this->success([
            'url' => $booking->storyUrl(),
            'image_url' => route('trip.story.og', ['token' => $booking->ensureStoryToken()]),
        ]);
    }

    public function reschedule(RescheduleBookingRequest $request, string $ref): JsonResponse
    {
        $booking = Booking::where('booking_ref', $ref)
            ->where('user_id', $request->user()->id)
            ->whereIn('status', Booking::MODIFIABLE_STATUSES)
            ->firstOrFail();

        try {
            $booking = $this->bookingService->rescheduleBooking(
                $booking,
                (int) $request->target_schedule_id,
                $request->seat_ids ?? [],
                $request->pickup_point_id,
            );

            return $this->success(new BookingResource($booking), 'เปลี่ยนวันเดินทางสำเร็จ');
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * รอบไม่ได้ออกเพราะผู้ร่วมทริปไม่ครบ — ลูกค้าขอรับเงินคืนเต็มจำนวนแทนการเลือกรอบใหม่
     * (บัญชีรับเงินจำเป็นเมื่อมียอดที่จ่ายแล้ว ทีมงานจะได้โอนได้ทันที)
     */
    public function requestPostponementRefund(Request $request, string $ref): JsonResponse
    {
        $validated = $request->validate([
            'bank' => ['nullable', 'string', 'max:60'],
            'account_number' => ['nullable', 'string', 'max:30'],
            'account_name' => ['nullable', 'string', 'max:120'],
        ]);

        $booking = Booking::where('booking_ref', $ref)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        try {
            $booking = app(ForceMajeureService::class)->requestRefund(
                $booking,
                self::refundAccountFrom($validated),
            );
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            new BookingResource($booking->fresh(['schedule.trip', 'passengers', 'forceMajeureSchedule'])),
            (float) $booking->refund_amount > 0 ? 'รับเรื่องคืนเงินแล้ว' : 'ยกเลิกการจองแล้ว',
        );
    }

    /**
     * ลูกค้ากรอก/แก้บัญชีรับเงินคืน (ทริปถูกยกเลิก หรือทีมงานเปิดเรื่องคืนเงินให้)
     * แก้ได้จนกว่าทีมงานจะเริ่มโอน — ดู RefundService
     */
    public function submitRefundAccount(Request $request, string $ref): JsonResponse
    {
        $validated = $request->validate([
            'bank' => ['required', 'string', 'max:60'],
            'account_number' => ['required', 'string', 'max:30'],
            'account_name' => ['required', 'string', 'max:120'],
        ]);

        $booking = Booking::where('booking_ref', $ref)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        try {
            $booking = app(RefundService::class)->submitAccount($booking, self::refundAccountFrom($validated) ?? []);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            new BookingResource($booking->fresh(['schedule.trip', 'passengers', 'forceMajeureSchedule'])),
            'บันทึกบัญชีรับเงินคืนแล้ว ทีมงานจะโอนให้'.RefundService::ETA_LABEL,
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{bank: string, number: string, name: string}|null
     */
    public static function refundAccountFrom(array $input): ?array
    {
        $any = trim((string) ($input['bank'] ?? '')).trim((string) ($input['account_number'] ?? ''))
            .trim((string) ($input['account_name'] ?? ''));

        return $any === '' ? null : [
            'bank' => (string) ($input['bank'] ?? ''),
            'number' => (string) ($input['account_number'] ?? ''),
            'name' => (string) ($input['account_name'] ?? ''),
        ];
    }

    public function changePickup(ChangePickupRequest $request, string $ref): JsonResponse
    {
        $booking = Booking::where('booking_ref', $ref)
            ->where('user_id', $request->user()->id)
            ->whereIn('status', Booking::MODIFIABLE_STATUSES)
            ->firstOrFail();

        try {
            $booking = $this->bookingService->changePickupPoint($booking, (int) $request->pickup_point_id);

            return $this->success(new BookingResource($booking), 'เปลี่ยนจุดรับสำเร็จ');
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * ลูกค้ากดบอกเองว่าตอนนี้อยู่ตรงไหนของการนัดเจอที่จุดรับ
     *
     * เปิดให้เพื่อนร่วมใบจองกดได้ด้วย (ไม่ใช่เฉพาะคนจอง) เพราะคนที่ยืนอยู่ที่
     * จุดนัดจริง ๆ บ่อยครั้งไม่ใช่คนที่กดจอง
     */
    public function reportPickupStatus(Request $request, string $ref, PickupStatusService $pickupStatus): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(Booking::PICKUP_STATUSES)],
            // "สายกี่นาที" เป็นการประมาณของลูกค้า ไม่ใช่สัญญา — ให้กรอกได้เท่าที่
            // ยังมีความหมายกับการตัดสินใจของสตาฟ เกินสองชั่วโมงคือคนละเรื่องแล้ว
            'eta_minutes' => ['nullable', 'integer', 'min:1', 'max:120'],
        ]);

        $booking = Booking::where('booking_ref', $ref)
            ->with(['schedule', 'pickupPoint', 'passengers', 'user'])
            ->firstOrFail();

        if (! $booking->isAccessibleByUser($request->user()->id)) {
            return $this->error('ไม่พบการจองนี้', 404);
        }

        try {
            $booking = $pickupStatus->report(
                $booking,
                $validated['status'],
                $validated['eta_minutes'] ?? null,
            );
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        // กด "อาจมาสาย" = บอกกติการถรอได้ไม่เกิน N นาที พร้อมเวลารถออกจริงทันที
        $waitNote = $booking->pickup_status === Booking::PICKUP_STATUS_LATE
            ? app(PickupWaitService::class)->lateNote($booking)
            : null;

        return $this->success([
            'booking_ref' => $booking->booking_ref,
            'pickup_status' => $booking->pickup_status,
            'pickup_status_at' => $booking->pickup_status_at?->toISOString(),
            'pickup_status_eta_minutes' => $booking->pickup_status_eta_minutes,
            'label' => PickupStatusService::label($booking->pickup_status, $booking->pickup_status_eta_minutes),
            'wait_note' => $waitNote,
        ], $waitNote ? __('แจ้งทีมงานแล้ว').' · '.$waitNote : 'แจ้งทีมงานแล้ว');
    }

    /**
     * Photos taken by staff during the customer's trip, downloadable from
     * the customer app. Restricted to the booking owner; cancelled bookings
     * are excluded.
     */
    public function photos(Request $request, string $ref): JsonResponse
    {
        // เพื่อนที่เข้าร่วมใบจองก็อยู่ในรูปเหมือนกัน และได้แจ้งเตือน "รูปทริปมาแล้ว"
        // ({@see \App\Jobs\NotifyAlbumPhotosAddedJob}) จึงเปิดดูได้เท่าเจ้าของ
        $booking = Booking::where('booking_ref', $ref)
            ->whereNotIn('status', ['cancelled'])
            ->with('schedule.photos')
            ->first();

        if (! $booking || ! $booking->isAccessibleByUser($request->user()->id)) {
            return $this->error('ไม่พบการจองนี้', 404);
        }

        $photos = $booking->schedule?->photos ?? collect();

        return $this->success(SchedulePhotoResource::collection($photos));
    }

    /**
     * Trip Recap — การ์ดสรุปทริปแบบ story หลังจบทริป (สายเดินป่า Wrapped รายทริป).
     * รวมสถิติจากทริป/รอบ/กลุ่ม + รูปเด่นจากฟีดหลังทริป เพื่อให้ลูกค้าแชร์อวดได้.
     */
    public function recap(Request $request, string $ref): JsonResponse
    {
        $booking = Booking::where('booking_ref', $ref)
            ->with(['schedule.trip', 'passengers'])
            ->firstOrFail();

        if (! $booking->isAccessibleByUser($request->user()->id)) {
            return $this->error('ไม่พบการจองนี้', 404);
        }

        if ($booking->status === 'cancelled') {
            return $this->error('การจองนี้ถูกยกเลิกแล้ว', 422);
        }

        $schedule = $booking->schedule;
        $trip = $schedule?->trip;

        if (! $schedule || ! $trip) {
            return $this->error('ไม่พบข้อมูลทริปสำหรับการจองนี้', 404);
        }

        // รอบนี้ถือว่า "จบทริป" เมื่อวันเดินทาง (หรือวันกลับ) ผ่านมาแล้ว.
        $endDate = $schedule->return_date ?? $schedule->departure_date;
        $tripCompleted = $endDate !== null && $endDate->copy()->endOfDay()->isPast();

        // รูปเด่น: โพสต์ที่เผยแพร่ในฟีดของรอบนี้ (fallback เป็นทั้งทริป) เรียงตามยอดไลก์.
        $photos = TripPost::query()
            ->where('status', TripPost::STATUS_PUBLISHED)
            ->where(function ($q) use ($schedule, $trip) {
                $q->where('schedule_id', $schedule->id)
                    ->orWhere('trip_id', $trip->id);
            })
            ->orderByDesc('likes_count')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->flatMap(fn (TripPost $post) => collect($post->photos ?? [])
                ->pluck('url')
                ->filter())
            ->take(6)
            ->values()
            ->all();

        // รูปจากรีวิว — ใช้เป็นพื้นหลังของสไลด์สรุป แทนพื้นสีล้วน รูปของคนที่ไป
        // "รอบเดียวกัน" มาก่อนเสมอ เพราะเป็นวิวเดียวกับที่เจ้าของ recap เห็นจริง
        $blockedAuthors = $this->moderation->hiddenAuthorIds($request->user());

        $reviews = Review::with(['user', 'booking:id,schedule_id'])
            ->where('trip_id', $trip->id)
            ->where('is_approved', true)
            ->whereNotNull('images')
            ->when($blockedAuthors, fn ($q) => $q->whereNotIn('user_id', $blockedAuthors))
            ->orderByDesc('created_at')
            ->limit(60)
            ->get();

        $sameRound = fn (Review $r) => $r->booking?->schedule_id === $schedule->id;

        $reviewPhotos = $reviews->filter($sameRound)
            ->concat($reviews->reject($sameRound))
            ->flatMap(fn (Review $r) => collect($r->images ?? [])
                ->filter()
                ->map(fn ($url) => [
                    'url' => $url,
                    'user_name' => $r->authorName('เพื่อนร่วมทาง'),
                    'user_avatar' => $r->authorAvatar(),
                    'rating' => $r->rating,
                    'same_round' => $sameRound($r),
                ]))
            ->take(8)
            ->values()
            ->all();

        $difficultyLabels = [
            'easy' => 'สายชิล',
            'medium' => 'ปานกลาง',
            'hard' => 'สายโหด',
        ];

        $hasReviewed = $booking->review()
            ->where('user_id', $request->user()->id)
            ->exists();

        return $this->success([
            'booking_ref' => $booking->booking_ref,
            'trip_completed' => $tripCompleted,
            'trip' => [
                'title' => $trip->title,
                'slug' => $trip->slug,
                'location' => $trip->location,
                'region' => $trip->region,
                'difficulty' => $trip->difficulty,
                'difficulty_label' => $difficultyLabels[$trip->difficulty] ?? $trip->difficulty,
                'cover_image' => $trip->cover_image,
            ],
            'departure_date' => $schedule->departure_date?->toDateString(),
            'return_date' => $schedule->return_date?->toDateString(),
            'departs_at' => $schedule->departs_at?->toISOString(),
            'duration_days' => $trip->duration_days,
            'distance_km' => $trip->distance_km !== null ? (float) $trip->distance_km : null,
            'elevation_gain_m' => $trip->elevation_gain_m,
            'group_size' => $booking->passengers->count(),
            'total_travelers' => (int) $schedule->booked_seats,
            'photos' => $photos,
            'review_photos' => $reviewPhotos,
            'has_reviewed' => $hasReviewed,
        ]);
    }
}
