<?php

namespace App\Services;

use App\Jobs\ProcessWaitlistJob;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\BookingSeat;
use App\Models\BookingTermAcceptance;
use App\Models\GiftVoucher;
use App\Models\LoyaltyRedemption;
use App\Models\LoyaltyReward;
use App\Models\Promotion;
use App\Models\SchedulePickupPoint;
use App\Models\ScheduleVehicleOption;
use App\Models\SmartNotification;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\AppLocale;
use App\Support\CancellationPolicy;
use App\Support\CustomPickupPricing;
use App\Support\LegalPolicy;
use App\Support\PaymentQuote;
use App\Support\TermsConsent;
use App\Support\ThaiDate;
use App\Support\TripRentalItems;
use App\Traits\RemapsBookingPickup;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BookingService
{
    use RemapsBookingPickup;

    public function __construct(
        private SeatLockService $seatLockService,
        private MailService $mailService,
        private SmsService $smsService,
        private WaitlistService $waitlistService,
        private ReferralService $referralService,
        private BroadcastNotificationService $broadcastService,
        private TripAlertService $tripAlertService,
        private ScheduleSeatNotifier $seatNotifier,
        private GiftVoucherService $giftVoucherService,
        private SeatLayoutGuard $seatLayoutGuard,
        private CoinService $coinService,
        private LoyaltyService $loyaltyService,
        private TripOptionService $tripOptions,
    ) {}

    public function createBooking(
        int $userId,
        int $scheduleId,
        array $passengers,
        array $seatIds = [],
        ?int $pickupPointId = null,
        ?string $pickupRegion = null,
        bool $isGroup = false,
        ?string $groupName = null,
        ?string $groupNotes = null,
        ?string $promotionCode = null,
        bool $isJoinTrip = false,
        array $selectedAddons = [],
        array $selectedRentals = [],
        ?array $customPickup = null,
        bool $verifySeatLocks = true,
        bool $isGift = false,
        ?string $giftFromName = null,
        ?string $giftMessage = null,
        ?int $vehicleOptionId = null,
        bool $skipPayment = false,
        bool $waivePayment = false,
        ?TermsConsent $termsConsent = null,
        ?string $giftVoucherCode = null,
        int $coinsToUse = 0,
        // แต้มสะสมที่ขอใช้ลดค่าทริป (ระบบแต้มเฟส 2) — ปัดลงตามเพดานใน LoyaltyService
        int $pointsToUse = 0,
        // ช่องทางที่จอง — ว่างไว้ = ให้ BookingObserver อ่านจาก request เอง
        ?string $source = null,
        // ลูกค้าจองเอง (เว็บ/แอป/LIFF) — ทริปรับที่โรงแรมต้องมีหมุดที่พักในเขตที่รับได้
        // (รวมลูกค้าที่กดจองเองจากลิงก์กลุ่ม) แอดมินจองแทน ทีมงานจัดจุดรับให้ภายหลังได้
        bool $requireHotelPickup = false,
        // ภาษาไกด์ที่ลูกค้าเลือก (หน้าตัวเลือกทัวร์ครึ่งวัน) — ภาษาที่ทริปไม่มีถูกทิ้งเงียบ ๆ
        ?string $guideLanguage = null,
        // รหัสคำขอจากเครื่องลูกค้า — กันใบจองซ้ำเมื่อเน็ตหลุดแล้วส่งใหม่ (BookingController::store)
        ?string $clientRequestId = null,
    ): Booking {
        // Whether THIS booking is the one that sold out the schedule — drives
        // the "trip is now full" admin push sent after the transaction commits.
        $scheduleBecameFull = false;
        // Seats left right after this booking — drives the real-time "almost
        // sold out" customer blast (3-2-1 left). Null = join trip / not counted.
        $availableAfterBooking = null;
        // Booked-seat count before/after this booking — drives the real-time
        // "ระบบสถานะการันตีออกเดินทาง" push when the round crosses into the
        // Almost Ready (5-7) or Guaranteed (8+) band. Null = join trip.
        $bookedBeforeBooking = null;
        $bookedAfterBooking = null;
        // บัตรของขวัญจ่ายครบทั้งยอด — ยืนยันใบจองทันทีหลัง transaction
        $coveredByVoucher = false;

        // เว็บและ LIFF ไม่มีช่องบัตรของขวัญแยก ลูกค้าใส่รหัสบัตรในช่องโค้ดส่วนลด
        // แทน — รหัสที่เป็นบัตรของขวัญจริงจึงถูกย้ายมาใช้เป็นบัตร (ใช้คู่กับโค้ด
        // ส่วนลดได้เฉพาะช่องทางที่มีช่องแยก คือแอป)
        if ($promotionCode !== null && blank($giftVoucherCode) && GiftVoucher::looksLikeCode($promotionCode)
            && GiftVoucher::where('code', GiftVoucher::normalizeCode($promotionCode))->exists()) {
            $giftVoucherCode = $promotionCode;
            $promotionCode = null;
        }

        // โค้ดโปรโมชัน/คูปองเก็บเป็นตัวพิมพ์ใหญ่ — ลูกค้าพิมพ์ "summer10" ก็ต้องเจอ
        // ทุกฐานข้อมูล ไม่ใช่แค่บน MySQL ที่เทียบแบบไม่สนตัวพิมพ์ให้
        $promotionCode = filled($promotionCode) ? Promotion::normalizeCode($promotionCode) : null;

        $booking = DB::transaction(function () use ($userId, $scheduleId, $passengers, $seatIds, $pickupPointId, $pickupRegion, $isGroup, $groupName, $groupNotes, $promotionCode, $isJoinTrip, $selectedAddons, $selectedRentals, $customPickup, $verifySeatLocks, $isGift, $giftFromName, $giftMessage, $vehicleOptionId, $termsConsent, $skipPayment, $giftVoucherCode, $coinsToUse, $pointsToUse, $source, $requireHotelPickup, &$coveredByVoucher, &$scheduleBecameFull, &$availableAfterBooking, &$bookedBeforeBooking, &$bookedAfterBooking, $guideLanguage, $clientRequestId) {
            $schedule = TripSchedule::with('trip')->lockForUpdate()->findOrFail($scheduleId);
            $schedule->syncBookedSeats();

            if ($schedule->is_charter && ! $schedule->isPrivate()) {
                throw new \Exception('รอบเดินทางนี้เป็นรอบเหมา ไม่สามารถจองได้');
            }

            // ทัวร์ส่วนตัว: เจ้าของรอบเท่านั้น และจองครบจำนวนคนที่กันไว้ (ราคาต่อคนผูกกับขนาดกลุ่ม)
            // แอดมินที่ลงให้แบบข้ามการชำระเงินจัดการเองได้
            if ($schedule->isPrivate() && ! $skipPayment) {
                if ((int) $schedule->private_user_id !== (int) $userId) {
                    throw new \Exception(__('ทัวร์ส่วนตัวรอบนี้เป็นของลูกค้าท่านอื่น กรุณาเลือกวันและเวลาใหม่'));
                }
                if (count($passengers) !== (int) $schedule->total_seats) {
                    throw new \Exception(__('ทัวร์ส่วนตัวนี้จองไว้ :count คน กรุณากรอกผู้เดินทางให้ครบ :count คน', [
                        'count' => (int) $schedule->total_seats,
                    ]));
                }
            }
            if ($schedule->isPrivate() && $schedule->private_hold_until !== null) {
                // มีการจองแล้ว — เลิกนับเวลากันคิว (ล้มทั้งธุรกรรม = ยังกันคิวอยู่ตามเดิม)
                TripSchedule::whereKey($schedule->id)->update(['private_hold_until' => null]);
            }

            // รอบถูกยกเลิกไปแล้วแต่หน้าจองยังเปิดค้างอยู่ — ห้ามรับเงินเข้ารอบที่ไม่ออก
            if (! $skipPayment && $schedule->status === 'cancelled') {
                throw new \Exception('รอบนี้ถูกยกเลิกแล้ว ไม่สามารถจองได้ กรุณาเลือกรอบอื่น');
            }

            // แอดมินปิดรับจองแล้ว — รอบหายจากลิสต์ แต่หน้าที่ค้างไว้/ลิงก์ตรงยังส่งมาได้
            if (! $skipPayment && $schedule->bookingClosed()) {
                throw new \Exception(TripSchedule::bookingClosedMessage());
            }

            // รถออกไปแล้ว — หน้าที่ค้างไว้ในเครื่อง/ลิงก์เก่าต้องจองไม่ผ่าน ยกเว้นแอดมิน
            // ที่ลงใบจองแบบข้ามการชำระเงิน (บันทึกคนที่ขึ้นรถหน้างานย้อนหลัง)
            if (! $skipPayment && $schedule->hasDeparted()) {
                throw new \Exception(__('รอบนี้ออกเดินทางไปแล้ว ไม่สามารถจองได้ กรุณาเลือกรอบอื่น'));
            }

            // รอบที่ตั้งเวลาเปิดจองไว้ — สมาชิกระดับสูงเข้าได้ก่อนตามชั่วโมงของระดับ
            if (! $schedule->isBookableBy($userId)) {
                $opensAt = $schedule->bookingOpensAtFor($userId);

                throw new \Exception(__('รอบนี้ยังไม่เปิดจอง จะเปิดให้คุณจองได้วันที่ :date เวลา :time น.', [
                    'date' => AppLocale::shortDate($opensAt),
                    'time' => $opensAt->timezone('Asia/Bangkok')->format('H:i'),
                ]));
            }

            if ($isJoinTrip && ! $schedule->join_trip_enabled) {
                throw new \Exception('รอบเดินทางนี้ไม่เปิดให้จองแบบ Join Trip');
            }

            // รอบที่บินไปไม่มีผังที่นั่งของเรา — ที่นั่งที่ส่งมาได้อย่างเดียวคือของค้าง
            // จากแอปรุ่นเก่า ทิ้งไปเงียบ ๆ ดีกว่าทำให้จองไม่ผ่าน แล้วให้ทีมงานกรอก
            // เลขที่นั่งจริงจากสายการบินทีหลัง
            if (! $schedule->allowsSeatSelection()) {
                $seatIds = [];
            }

            $participantCount = count($passengers);

            // รถที่ลูกค้าเลือก (รอบที่วิ่งทั้งบัสและตู้) — จอยทริปไม่ขึ้นรถของเรา
            // และรอบที่บินไปไม่มีรถ ทั้งสองกรณีจึงไม่มีตัวเลือกให้เลือก
            $vehicleOption = ($isJoinTrip || $schedule->isFlight())
                ? null
                : $this->resolveVehicleOption($schedule, $vehicleOptionId, $participantCount);

            // คันที่แอดมินปิดการเลือกที่นั่งไว้ (ทีมงานจัดหน้างาน) — ที่นั่งที่ส่งมา
            // เป็นของค้างจากผังของคันก่อนหน้า ทิ้งเงียบ ๆ เหมือนรอบที่บินไป
            if ($vehicleOption && ! $vehicleOption->seat_selection) {
                $seatIds = [];
            }

            // ที่นั่งผูกกับคัน — 0 คือรอบที่มีรถคันเดียว (ดูไมเกรชัน booking_seats)
            $seatOptionId = (int) ($vehicleOption?->id ?? 0);

            // จอยทริปไม่กินที่นั่งบนรถ แต่มีโควตาของตัวเองถ้าแอดมินกำหนดเพดานไว้
            // (ไม่กำหนด = ไม่จำกัด เหมือนพฤติกรรมเดิม)
            if ($isJoinTrip && ! $schedule->canFitJoinTrip($participantCount)) {
                throw new \Exception(
                    $schedule->join_trip_available_seats > 0
                        ? __('จอยทริปรอบนี้เหลือ :left ที่ ไม่พอสำหรับ :count ท่าน', [
                            'left' => $schedule->join_trip_available_seats,
                            'count' => $participantCount,
                        ])
                        : 'จอยทริปรอบนี้เต็มแล้ว'
                );
            }

            // Join trip doesn't take van seats — skip the seat availability check
            if (! $isJoinTrip) {
                // ที่นั่งที่เพิ่งว่างและถูกเสนอให้คนในคิวรอ ถูกกันไว้ให้เขาจนหมดเวลา
                // มิฉะนั้นคำสัญญา "จองภายใน N นาที" ไม่มีอะไรรองรับ — คนที่เดิน
                // เข้ามาพอดีจะจองตัดหน้าคนที่รอคิวมาทั้งอาทิตย์ได้
                $heldForOthers = $this->waitlistService->heldSeats($scheduleId, exceptUserId: $userId);
                $bookableSeats = max(0, $schedule->available_seats - $heldForOthers);

                if ($bookableSeats < $participantCount) {
                    throw new \Exception(
                        $heldForOthers > 0 && $schedule->available_seats >= $participantCount
                            ? 'ที่นั่งที่ว่างอยู่ถูกกันไว้ให้ผู้ที่รอคิวก่อนหน้า กรุณาลงชื่อรอที่นั่งว่าง'
                            : 'ที่นั่งไม่เพียงพอ'
                    );
                }
            }

            // Verify seat locks if seat-based booking and NOT join trip
            if (! $isJoinTrip && ! empty($seatIds)) {
                // กันที่นั่งซ้ำ "ภายในคำขอเดียวกัน" — ถ้า seat_ids มี A2 ซ้ำสองครั้ง
                // insert ตัวที่สองจะชนตัวแรกในธุรกรรมเดียวกัน (unique constraint) แล้ว rollback ทั้งก้อน
                $duplicateSeatIds = collect($seatIds)
                    ->duplicates()
                    ->unique()
                    ->values();

                if ($duplicateSeatIds->isNotEmpty()) {
                    throw new \Exception('เลือกที่นั่งซ้ำกัน: '.$duplicateSeatIds->join(', ').' กรุณาเลือกที่นั่งใหม่');
                }

                // รหัสที่ไม่มีบนผังจะไม่มีผังไหนวาดให้ — ใบจองหายจากผังทั้งที่นับเป็นที่นั่งแล้ว
                $this->seatLayoutGuard->assertSeatsInLayout($schedule, $vehicleOption, $seatIds);

                // ตรวจ Redis soft-lock เฉพาะ flow ที่ผู้ใช้ล็อกที่นั่งเองก่อนจอง (เช่น booking flow ปกติ)
                // สำหรับ group checkout การจองที่นั่งถูกยึดถาวรไว้ใน group_plan_members แล้ว Redis lock เป็นแค่
                // ตัวช่วยชั่วคราวที่อาจหมดอายุ/ถูก evict ระหว่างที่กลุ่มรวมตัวกัน จึงข้ามได้ — การกันจองซ้ำจริง
                // อาศัย DB guard ด้านล่าง (booking_seats + lockForUpdate ของ schedule) ซึ่งเป็น source of truth
                if ($verifySeatLocks) {
                    foreach ($seatIds as $seatId) {
                        if (! $this->seatLockService->isLockedByUser($scheduleId, $seatId, $userId, $seatOptionId)) {
                            throw new \Exception(__('หมดเวลาถือที่นั่ง :seat แล้ว กรุณาเลือกที่นั่งใหม่อีกครั้ง', ['seat' => $seatId]));
                        }
                    }
                }

                // ตรวจกับ booking_seats ซึ่งเป็น source of truth จริง — Redis lock เป็นของชั่วคราว
                // (TTL หมด/ล่ม/ถูก forceUnlock หลังจองสำเร็จ) จึงกันที่นั่งซ้ำไม่ได้เสมอ
                // เราถือ lockForUpdate ของ schedule อยู่แล้ว การอ่านตรงนี้จึง race-safe กับการจองพร้อมกันบนรอบเดียวกัน
                $alreadyBookedSeats = BookingSeat::where('schedule_id', $scheduleId)
                    ->where('vehicle_option_id', $seatOptionId)
                    ->whereIn('seat_id', $seatIds)
                    ->whereHas('booking', fn ($query) => $query
                        ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES))
                    ->with('booking:id,user_id,booking_ref')
                    ->get();

                if ($alreadyBookedSeats->isNotEmpty()) {
                    // ชนกับใบจองของตัวเองบ่อยกว่าชนกับคนอื่นมาก (กดยืนยันซ้ำ / ย้อนกลับ
                    // มาจองรอบเดิมด้วยที่นั่งเดิม) — บอกไปตรง ๆ ว่าเป็นใบจองของเขาเอง
                    // ไม่งั้นข้อความ "ถูกจองไปแล้ว" ทำให้เข้าใจว่ามีคนอื่นแย่งไป
                    $ownBooking = $alreadyBookedSeats
                        ->first(fn (BookingSeat $seat) => (int) $seat->booking?->user_id === (int) $userId)
                        ?->booking;

                    $seatLabels = $alreadyBookedSeats->pluck('seat_id')->unique()->values()->join(', ');

                    if ($ownBooking && $alreadyBookedSeats->every(fn (BookingSeat $seat) => (int) $seat->booking?->user_id === (int) $userId)) {
                        throw new \Exception(__('ที่นั่ง :seats อยู่ในการจอง :ref ของคุณอยู่แล้ว หากต้องการเพิ่มผู้เดินทาง กรุณาเลือกที่นั่งอื่น', [
                            'seats' => $seatLabels,
                            'ref' => $ownBooking->booking_ref,
                        ]));
                    }

                    throw new \Exception(__('ที่นั่ง :seats ถูกจองไปแล้ว กรุณาเลือกที่นั่งอื่น', ['seats' => $seatLabels]));
                }
            }

            // หมุดของผู้เดินทางแต่ละคน (คีย์ = ลำดับผู้เดินทาง) — ใบจองเดียวกันขึ้นคนละที่ได้
            $ownPins = [];

            // Use join trip price if applicable
            if ($isJoinTrip) {
                $pricePerPerson = $schedule->effective_join_trip_price ?? $schedule->effective_price;
                $defaultOriginalPrice = (float) ($schedule->join_trip_price ?? $schedule->priceWithoutCampaign());
                $pickupPoint = null;
                $pickupRegion = null; // Join trip might not need pickup region if they meet at destination?
                // But user didn't specify. I'll keep pickup logic if they provided it.
            } elseif ($schedule->isFlight()) {
                // รอบที่บินไปไม่มีรถวิ่งรับ — จุดรับที่หลุดมาจากรอบเดิมหรือจากไคลเอนต์
                // เก่าถูกทิ้งทั้งหมด รวมถึงหมุดที่ปักเอง ไม่งั้นการจองจะพกจุดขึ้นรถ
                // (และราคาโซนของจุดนั้น) ติดไปกับทริปที่นัดเจอกันที่สนามบิน
                $pickupPoint = null;
                $pickupRegion = null;
                $customPickup = null;
                $passengerPickupPoints = array_fill(0, count($passengers), null);
                // ทุกคนจ่ายราคารอบเท่ากัน ไม่มีราคาโซนของจุดรับมาแทนที่
                $defaultPrice = $schedule->effective_price;
                $defaultOriginalPrice = $schedule->priceWithoutCampaign();
                $pricePerPerson = $defaultPrice;
            } else {
                $defaultPrice = $schedule->effective_price;
                $defaultOriginalPrice = $schedule->priceWithoutCampaign();
                $pickupPoint = null;

                if ($pickupPointId) {
                    $pickupPoint = SchedulePickupPoint::where('id', $pickupPointId)
                        ->where('schedule_id', $scheduleId)
                        ->first();
                } elseif ($pickupRegion) {
                    $pickupPoint = SchedulePickupPoint::where('schedule_id', $scheduleId)
                        ->where('region', $pickupRegion)
                        ->orderBy('sort_order')
                        ->orderBy('id')
                        ->first();
                }

                if ($pickupPoint) {
                    // ราคาจุดขึ้นรถเป็นราคาเต็มต่อคน แคมเปญวันพิเศษลดมันด้วย —
                    // ถามผ่านรอบเพื่อไม่ต้องยิง query หารอบกลับ
                    $pickupPoint->setRelation('schedule', $schedule);
                    $defaultPrice = $pickupPoint->effective_price;
                    $defaultOriginalPrice = $schedule->pickupPriceWithoutCampaign((float) $pickupPoint->price);
                    $pickupRegion = $pickupPoint->region;
                } elseif (self::hasCustomPin($customPickup)) {
                    // หมุดที่ปักเองไม่มีราคาของตัวเอง ราคาจึงเคยร่วงกลับไปเป็นราคาฐาน
                    // ของรอบ — คิดเท่าจุดรับที่ใกล้หมุดที่สุดแทน (ขั้นต่ำ = ราคารอบ)
                    $defaultPrice = CustomPickupPricing::resolvePrice(
                        (float) $schedule->effective_price,
                        $schedule->pickupPoints->each(fn ($point) => $point->setRelation('schedule', $schedule)),
                        (float) $customPickup['lat'],
                        (float) $customPickup['lng'],
                    );
                    // ราคาเดียวกันแบบไม่คิดแคมเปญ ไว้รู้ว่าแคมเปญลดไปเท่าไหร่
                    $nearestPoint = CustomPickupPricing::nearestPoint(
                        $schedule->pickupPoints,
                        (float) $customPickup['lat'],
                        (float) $customPickup['lng'],
                    );
                    $defaultOriginalPrice = max(
                        $schedule->priceWithoutCampaign(),
                        $nearestPoint ? $schedule->pickupPriceWithoutCampaign((float) $nearestPoint->price) : 0.0,
                    );
                }

                // Resolve per-passenger pickup points; fall back to booking-level pickup
                $passengerPickupPoints = [];
                foreach (array_values($passengers) as $index => $passengerData) {
                    // คนที่ปักหมุดของตัวเอง — คิดเท่าจุดรับที่ใกล้หมุดของเขา ไม่ใช่ราคา
                    // ของจุดรับหัวใบจอง และไม่ผูกกับจุดรับตายตัวจุดใด
                    if ($ownPin = self::passengerPin($passengerData)) {
                        $ownPins[$index] = [
                            ...$ownPin,
                            'price' => CustomPickupPricing::resolvePrice(
                                (float) $schedule->effective_price,
                                $schedule->pickupPoints->each(fn ($point) => $point->setRelation('schedule', $schedule)),
                                $ownPin['lat'],
                                $ownPin['lng'],
                            ),
                            'original_price' => max(
                                $schedule->priceWithoutCampaign(),
                                ($near = CustomPickupPricing::nearestPoint($schedule->pickupPoints, $ownPin['lat'], $ownPin['lng']))
                                    ? $schedule->pickupPriceWithoutCampaign((float) $near->price)
                                    : 0.0,
                            ),
                        ];
                        $passengerPickupPoints[] = null;

                        continue;
                    }

                    $pPickupId = $passengerData['pickup_point_id'] ?? null;
                    if ($pPickupId && $pPickupId !== $pickupPointId) {
                        $pp = SchedulePickupPoint::where('id', $pPickupId)
                            ->where('schedule_id', $scheduleId)
                            ->first();
                        $pp?->setRelation('schedule', $schedule);
                        $passengerPickupPoints[] = $pp ?? $pickupPoint;
                    } else {
                        $passengerPickupPoints[] = $pickupPoint;
                    }
                }

                $pricePerPerson = $defaultPrice; // kept for join-trip path compatibility
            }

            // รายการเสริมเลือกได้เป็นจำนวน (เช่น ไป 4 คน แต่เช่าเสื่อแค่ 2 ผืน)
            // payload เก่าที่ส่งมาเป็น index เปล่า ๆ ยังใช้ได้ และคิดจำนวนตามชนิด
            // ราคาเหมือนเดิม: ต่อคน = จำนวนผู้เดินทาง, ต่อการจอง = 1
            $addonSelections = collect($selectedAddons)
                ->map(function ($addon) {
                    if (is_array($addon)) {
                        return [
                            'index' => (int) ($addon['index'] ?? -1),
                            'quantity' => isset($addon['quantity']) ? (int) $addon['quantity'] : null,
                        ];
                    }

                    return ['index' => (int) $addon, 'quantity' => null];
                })
                ->filter(fn ($addon) => $addon['quantity'] === null || $addon['quantity'] > 0)
                ->keyBy('index')
                ->values();
            $addonOptions = collect($schedule->trip?->must_know['items'] ?? [])->values();
            $selectedAddonSnapshots = [];
            $addonsTotal = 0;

            foreach ($addonSelections as $selection) {
                $option = $addonOptions->get($selection['index']);
                if (! $option || ! is_array($option) || empty($option['name'])) {
                    throw new \Exception('รายการเสริมที่เลือกไม่ถูกต้อง');
                }

                $unitPrice = (float) ($option['price'] ?? 0);
                $priceType = ($option['price_type'] ?? 'per_booking') === 'per_person'
                    ? 'per_person'
                    : 'per_booking';
                $quantity = $selection['quantity']
                    ?? ($priceType === 'per_person' ? $participantCount : 1);

                if ($priceType === 'per_person' && $quantity > $participantCount) {
                    throw new \Exception('จำนวนรายการเสริมต่อคนมากกว่าจำนวนผู้เดินทาง');
                }

                $totalPrice = $unitPrice * $quantity;
                $addonsTotal += $totalPrice;

                $selectedAddonSnapshots[] = [
                    'name' => (string) $option['name'],
                    'unit_price' => $unitPrice,
                    'price_type' => $priceType,
                    'quantity' => $quantity,
                    'total_price' => $totalPrice,
                ];
            }

            // Equipment rentals — chosen by index into trip.rental_items with a
            // per-item quantity (e.g. 2 sleeping bags). Snapshotted like add-ons.
            // อ่านผ่าน rentalItems() ให้ตรงกับที่ฝั่งจองเห็น (TripResource ก็ส่งชุดนี้)
            // ไม่งั้น index ที่ลูกค้าส่งมาจะเลื่อนเมื่อแคตตาล็อกมีแถวเสียปนอยู่
            $rentalOptions = collect($schedule->trip?->rentalItems() ?? [])->values();
            $selectedRentalSnapshots = [];
            $rentalsTotal = 0;

            foreach ($selectedRentals as $rental) {
                $rentalIndex = (int) ($rental['index'] ?? -1);
                $quantity = (int) ($rental['quantity'] ?? 0);
                if ($quantity <= 0) {
                    continue;
                }

                $option = $rentalOptions->get($rentalIndex);
                if (! $option || ! is_array($option) || empty($option['name'])) {
                    throw new \Exception('อุปกรณ์เช่าที่เลือกไม่ถูกต้อง');
                }

                $unitPrice = (float) ($option['price'] ?? 0);
                $totalPrice = $unitPrice * $quantity;
                $rentalsTotal += $totalPrice;

                $selectedRentalSnapshots[] = [
                    // key ถาวรของรายการ — ตัวผูกกลับไปหาแคตตาล็อกแม้ชื่อจะถูกแก้ทีหลัง
                    'key' => (string) ($option['key'] ?? ''),
                    'name' => (string) $option['name'],
                    'unit_price' => $unitPrice,
                    'quantity' => $quantity,
                    'total_price' => $totalPrice,
                    'image_url' => (string) ($option['image_url'] ?? ''),
                    // ส่วนประกอบของชุด แช่ไว้เผื่ออุปกรณ์ชิ้นนี้ถูกถอดออกจากทริปทีหลัง
                    // ใบเตรียมของยังแตกเป็นชิ้นได้ (ปกติอ่านจาก catalog ปัจจุบัน)
                    'parts' => TripRentalItems::normalizeParts($option['parts'] ?? []),
                ];
            }

            if ($isJoinTrip) {
                $passengersSubtotal = $pricePerPerson * $participantCount;
                $passengersSubtotalBeforeCampaign = $defaultOriginalPrice * $participantCount;
            } else {
                $passengersSubtotal = array_sum(array_map(
                    fn ($pp, $index) => (float) ($ownPins[$index]['price'] ?? $pp?->effective_price ?? $defaultPrice),
                    $passengerPickupPoints,
                    array_keys($passengerPickupPoints),
                ));
                $passengersSubtotalBeforeCampaign = array_sum(array_map(
                    fn ($pp, $index) => $ownPins[$index]['original_price']
                        ?? ($pp ? $schedule->pickupPriceWithoutCampaign((float) $pp->price) : $defaultOriginalPrice),
                    $passengerPickupPoints,
                    array_keys($passengerPickupPoints),
                ));
            }

            // แคมเปญวันพิเศษไม่ได้เปลี่ยนวิธีคิดเงิน มันลดราคาต่อคนไปแล้วตั้งแต่
            // effective_price — บันทึกไว้เฉย ๆ ว่ารอบนี้ลดไปเท่าไหร่ เพื่อให้หน้างบ
            // ตอบได้ว่าแคมเปญ 9.9 แลกยอดขายมาด้วยส่วนลดเท่าไหร่
            $saleCampaign = $schedule->saleCampaign();
            $campaignDiscount = $saleCampaign
                ? round(max(0.0, $passengersSubtotalBeforeCampaign - $passengersSubtotal), 2)
                : 0.0;

            // ส่วนต่างของรถที่เลือก คิดต่อคนหลังราคาจุดขึ้นรถ — ไม่ทับราคาโซน
            // แต่บวก/ลบจากราคาที่ลูกค้าเห็นอยู่แล้ว (ดูคอมเมนต์ในไมเกรชัน)
            $vehicleAdjustment = $vehicleOption
                ? (float) $vehicleOption->price_adjustment * $participantCount
                : 0.0;

            // ตัวเลือกของทริปที่แต่ละคนเลือก (ตั๋วเครื่องบิน / เอทีวี) — ตรวจและนับที่
            // เหลือใต้ล็อกของรอบ คิดเงินแบบเดียวกับรายการเสริม
            $optionPicks = $this->tripOptions->resolve($schedule, $passengers);
            $optionsTotal = $this->tripOptions->total($optionPicks);

            $totalAmount = $passengersSubtotal + $vehicleAdjustment + $addonsTotal + $optionsTotal + $rentalsTotal;

            // ... rest of the logic remains the same until Booking::create
            // I need to include the rest of the logic here because I'm replacing a large block.

            $promotionId = null;
            $discountAmount = 0;

            // คูปองส่วนบุคคล (แลกด้วยแต้ม หรือของขวัญวันเกิด) ใช้ช่องกรอกโค้ดเดียวกับ
            // โค้ดโปรโมชัน — เดิมช่องนี้ดูแค่ตาราง promotions คูปองที่ลูกค้าแลกมาจึง
            // ใช้ไม่ได้เลยสักใบ
            $redemption = $promotionCode
                ? LoyaltyRedemption::with('reward')
                    ->where('coupon_code', $promotionCode)
                    ->lockForUpdate()
                    ->first()
                : null;

            if ($redemption) {
                if (! $redemption->isUsableBy($userId)) {
                    throw new \Exception('คูปองนี้ใช้ไม่ได้ (อาจถูกใช้ไปแล้ว หมดอายุ หรือไม่ใช่ของบัญชีนี้)');
                }

                // ส่งยอดค่าเช่าอุปกรณ์ไปด้วย เพราะคูปองเช่าฟรีหักได้เฉพาะส่วนนั้น
                $discountAmount = $redemption->discountFor($totalAmount, $rentalsTotal);

                if ($discountAmount <= 0) {
                    throw new \Exception(
                        $redemption->rewardType() === LoyaltyReward::TYPE_FREE_RENTAL
                            ? 'คูปองนี้ใช้กับค่าเช่าอุปกรณ์ กรุณาเลือกอุปกรณ์ที่ต้องการเช่าก่อน'
                            : 'คูปองนี้ไม่มีส่วนลดเหลืออยู่'
                    );
                }

                $totalAmount -= $discountAmount;
            } elseif ($promotionCode) {
                // ล็อกแถวก่อนตรวจ — คนจองพร้อมกันจึงไม่ใช้เกิน max_uses / ไม่เก็บเกิน
                // จำนวนใบที่แจก กติกาทั้งหมดอยู่ใน PromotionService ที่เดียวกับปุ่มใช้โค้ด
                $promotion = Promotion::where('code', $promotionCode)->lockForUpdate()->first();
                if (! $promotion) {
                    throw new \Exception('ไม่พบโค้ดส่วนลดนี้');
                }

                $promotions = app(PromotionService::class);
                $problem = $promotions->problemFor($promotion, $userId, (int) $schedule->trip_id);
                if ($problem !== null) {
                    throw new \Exception($problem);
                }

                // คูปองแจกจำนวนจำกัดที่กรอกโค้ดมาโดยยังไม่ได้เก็บ (เว็บ/LIFF) — เก็บ
                // ให้ตอนนี้ ใบจองนี้ถูกยกเลิกทีหลัง ใบยังอยู่กับลูกค้าให้ใช้ใหม่ได้
                if ($promotion->isClaimLimited() && ! $promotions->holdsClaim($promotion, $userId)) {
                    $promotions->claim($promotion, $userId);
                }

                $promotionId = $promotion->id;
                $discountAmount = $promotion->type === 'percent'
                    ? ($totalAmount * $promotion->value) / 100
                    : (float) $promotion->value;
                $discountAmount = min($discountAmount, $totalAmount);

                $totalAmount -= $discountAmount;
                $promotion->increment('used_count');
            }

            // Coin จากการรีวิว — เป็นส่วนลด (ต้นทุนการตลาด ไม่ใช่เงินที่จ่ายมาแล้ว)
            // หักหลังโค้ดส่วนลดและก่อนบัตรของขวัญ เพดานคิดจากยอดหลังส่วนลด ขอเกิน
            // เพดานถูกปัดลงเงียบ ๆ (แอปคิดเพดานเดียวกันจาก rules) ยอดที่ใช้บวกเข้า
            // discount_amount ด้วย ใบเสร็จ/งบรอบ/คอมพาร์ทเนอร์จึงเห็นเป็นส่วนลดเอง
            $coinsUsed = 0;
            if ($coinsToUse > 0 && ! $skipPayment) {
                $coinsUsed = min($coinsToUse, $this->coinService->maxSpendable($userId, (float) $totalAmount));
                if ($coinsUsed > 0) {
                    $totalAmount = round((float) $totalAmount - $coinsUsed, 2);
                    $discountAmount = round((float) $discountAmount + $coinsUsed, 2);
                }
            }

            // แต้มสะสม — ส่วนลดเหมือน Coin (ต้นทุนการตลาด) หักต่อจาก Coin ก่อนบัตร
            // ของขวัญ เพดาน % คิดจากยอดที่เหลือตอนนี้ แอปคิดสูตรเดียวกันจาก
            // loyalty/account.pay_with_points ขอเกินเพดาน/เกินที่มีถูกปัดลงเงียบ ๆ
            $pointsUsed = 0;
            $pointsDiscount = 0.0;
            if ($pointsToUse > 0 && ! $skipPayment && $userId) {
                $pointsUsed = min($pointsToUse, $this->loyaltyService->maxPayablePoints($userId, (float) $totalAmount));
                if ($pointsUsed > 0) {
                    $pointsDiscount = $this->loyaltyService->pointsToBaht($pointsUsed);
                    $totalAmount = round((float) $totalAmount - $pointsDiscount, 2);
                    $discountAmount = round((float) $discountAmount + $pointsDiscount, 2);
                }
            }

            // ค่าทำ Border Pass — ค่าบริการยื่นเอกสารตามจริงต่อคน ไม่ร่วมส่วนลด/Coin/แต้ม
            // จึงบวกหลังส่วนลดทุกชนิด แต่ก่อนบัตรของขวัญ (บัตรคือเงิน จ่ายค่าทำได้)
            // แช่ยอดรายคนไว้ที่ผู้เดินทาง — BorderPassFeeService ดูแลต่อเมื่อเปลี่ยนเอกสารทีหลัง
            $borderPassFees = app(BorderPassFeeService::class)->feesForNewPassengers($schedule->trip, $passengers);
            $borderPassTotal = round(array_sum($borderPassFees), 2);
            $totalAmount = round((float) $totalAmount + $borderPassTotal, 2);

            // รับที่โรงแรม — ทุกการจองต้องมีหมุดที่พัก (ยกเว้นเลือกจุดรับที่ตั้งไว้/จอยทริป)
            // หมุดนอกโซนรับฟรี: ทริปที่ตั้งค่ารับนอกโซนไว้คิดเพิ่มต่อการจอง (ไม่ร่วมส่วนลด
            // เหมือนค่า Border Pass) ที่ไม่ได้ตั้ง = รับไม่ได้ แอดมินจองแทนข้ามการบังคับได้
            $hotelPickupFee = 0.0;
            $trip = $schedule->trip;
            if ($trip?->isHotelPickup() && ! $isJoinTrip && ! $schedule->isFlight()) {
                $hotelPins = array_values($ownPins);
                if (! $pickupPoint && self::hasCustomPin($customPickup)) {
                    $hotelPins[] = $customPickup;
                }

                if ($hotelPins === [] && ! $pickupPoint && $requireHotelPickup) {
                    throw new \Exception(__('กรุณาปักหมุดโรงแรมหรือที่พักที่ให้ไปรับ'));
                }

                // ค่ารับนอกเขตคิดต่อการจองครั้งเดียว แม้ในใบเดียวกันมีหลายหมุด
                foreach ($hotelPins as $pin) {
                    $zone = $trip->pickupZoneCheck((float) $pin['lat'], (float) $pin['lng']);
                    if (! $zone['allowed'] && $requireHotelPickup) {
                        throw new \Exception(__('ที่พักนี้อยู่นอกเขตรับส่งของทริปนี้ กรุณาเลือกที่พักในเขตบนแผนที่ หรือทักทีมงาน'));
                    }
                    $hotelPickupFee = max($hotelPickupFee, (float) $zone['fee']);
                }

                $totalAmount = round((float) $totalAmount + $hotelPickupFee, 2);
            }

            // บัตรของขวัญ — หักหลังส่วนลดทุกชนิด เพราะบัตรคือ "เงินที่จ่ายมาแล้ว" ไม่ใช่
            // ส่วนลด total_amount ที่เหลือคือยอดที่ยังต้องจ่ายเป็นเงิน PaymentQuote
            // (มัดจำ/งวด/แบ่งจ่าย) จึงคิดต่อจากยอดนี้ได้เองโดยไม่ต้องรู้จักบัตร
            $voucher = null;
            $voucherAmount = 0.0;
            if (filled($giftVoucherCode)) {
                if ($skipPayment) {
                    throw new \Exception('การจองที่ข้ามการชำระเงินใช้บัตรของขวัญไม่ได้');
                }

                $voucher = $this->giftVoucherService->lockForRedemption($giftVoucherCode, $userId);
                $voucherAmount = round(min((float) $voucher->balance, max(0.0, (float) $totalAmount)), 2);

                if ($voucherAmount <= 0) {
                    throw new \Exception('ยอดที่ต้องชำระเป็น 0 บาทแล้ว ไม่ต้องใช้บัตรของขวัญครับ');
                }

                $totalAmount = round((float) $totalAmount - $voucherAmount, 2);
                $coveredByVoucher = $totalAmount <= 0;
            }

            // จุดรับแบบ custom (ลูกค้าปักหมุดเอง) จะถูกใช้ก็ต่อเมื่อไม่ได้เลือกจุดที่กำหนดไว้
            // และไม่ใช่ join trip — รับอัตโนมัติทันที ลูกค้าชำระเงินได้เลย ไม่มีค่าบริการ
            // แยกต่างหาก (custom_pickup_price) เพราะราคาโซนถูกคิดรวมในค่าทริปต่อคนแล้ว
            // (บันทึกตำแหน่งไว้ให้แอดมินเห็นเพื่อใช้จัดเส้นทางรับ)
            $useCustomPickup = ! $isJoinTrip && ! $pickupPoint && self::hasCustomPin($customPickup);

            $booking = Booking::create([
                'booking_ref' => Booking::generateRef(),
                'user_id' => $userId,
                'schedule_id' => $scheduleId,
                'pickup_region' => $pickupRegion,
                'pickup_point_id' => $pickupPoint?->id,
                'vehicle_option_id' => $vehicleOption?->id,
                'vehicle_option_label' => $vehicleOption?->label,
                'vehicle_option_adjustment' => $vehicleOption ? (float) $vehicleOption->price_adjustment : null,
                'guide_language' => $guideLanguage !== null
                    && in_array($guideLanguage, $schedule->trip->guideLanguages(), true)
                    ? $guideLanguage : null,
                'custom_pickup_label' => $useCustomPickup ? $customPickup['label'] : null,
                'custom_pickup_lat' => $useCustomPickup ? $customPickup['lat'] : null,
                'custom_pickup_lng' => $useCustomPickup ? $customPickup['lng'] : null,
                'custom_pickup_note' => $useCustomPickup ? ($customPickup['note'] ?? null) : null,
                'custom_pickup_status' => $useCustomPickup ? Booking::CUSTOM_PICKUP_APPROVED : null,
                // ค่ารับนอกโซนของทริปรับที่โรงแรม (รวมใน total_amount แล้ว) — 0 สำหรับหมุดทั่วไป
                'custom_pickup_price' => $useCustomPickup || $hotelPickupFee > 0 ? $hotelPickupFee : null,
                'custom_pickup_resolved_at' => $useCustomPickup ? now() : null,
                'is_group' => $isGroup || $participantCount > 1,
                'group_name' => $groupName,
                'group_notes' => $groupNotes,
                'qr_code' => Booking::generateQrCode(),
                'status' => 'pending',
                'total_amount' => $totalAmount,
                'selected_addons' => $selectedAddonSnapshots,
                'addons_total' => $addonsTotal,
                'options_total' => $optionsTotal,
                'selected_rentals' => $selectedRentalSnapshots,
                'rentals_total' => $rentalsTotal,
                'border_pass_total' => $borderPassTotal,
                'promotion_id' => $promotionId,
                'promotion_code' => ($promotionId || $redemption) ? $promotionCode : null,
                'discount_amount' => $discountAmount,
                'coins_used' => $coinsUsed,
                'points_used' => $pointsUsed,
                'points_discount' => $pointsDiscount,
                'gift_voucher_id' => $voucher?->id,
                'voucher_amount' => $voucherAmount,
                'sale_campaign_id' => $saleCampaign?->id,
                'campaign_discount' => $campaignDiscount,
                'is_join_trip' => $isJoinTrip,
                'is_gift' => $isGift,
                'gift_code' => $isGift ? Booking::generateGiftCode() : null,
                'gift_from_name' => $isGift ? $giftFromName : null,
                'gift_message' => $isGift ? $giftMessage : null,
                // หลักฐานว่าลูกค้ากดยอมรับเงื่อนไขฉบับใด ณ เวลาใด — ช่องทางที่
                // ยังไม่ได้ขอความยินยอม (แอดมินจองแทน, แอปรุ่นก่อน) ปล่อยว่างไว้
                // ตามความจริง ดีกว่าประทับเวลาให้ทั้งที่ไม่มีใครกด
                'source' => $source,
                'client_request_id' => $clientRequestId,
                'terms_accepted_at' => $termsConsent ? now() : null,
                'terms_version' => $termsConsent?->version,
            ]);

            // ตัวหลักฐานเต็ม (ข้อความทุกข้อ ช่องทาง เครื่อง) — ใน transaction
            // เดียวกับใบจอง ใบจองที่บอกว่ายอมรับแล้วจึงไม่มีทางขาดหลักฐาน
            if ($termsConsent) {
                $this->recordTermsAcceptance($booking, $termsConsent);
            }

            // ตัดคูปองทิ้งทันทีที่ผูกกับการจองแล้ว อยู่ใน transaction เดียวกับการ
            // สร้างการจอง คูปองใบเดียวจึงใช้ได้ครั้งเดียวแม้กดพร้อมกันสองหน้าต่าง
            if ($redemption) {
                $redemption->update([
                    'is_used' => true,
                    'booking_id' => $booking->id,
                ]);
            }

            // หัก Coin ใน transaction เดียวกัน — ยอดไม่พอ (กดจองพร้อมกันสองเครื่อง)
            // โยนข้อผิดพลาด ใบจองทั้งใบจึงไม่เกิด
            if ($coinsUsed > 0) {
                $this->coinService->spendForBooking($booking, $coinsUsed);
            }

            // ตัดแต้มใน transaction เดียวกัน — แต้มไม่พอ (ใช้ไปจากอีกเครื่อง) ใบจองไม่เกิด
            if ($pointsUsed > 0) {
                $this->loyaltyService->spendForBooking($booking, $pointsUsed);
            }

            // หักยอดจากบัตรใน transaction เดียวกัน — บัตรใบเดียวกดจองพร้อมกันสองหน้าต่าง
            // ได้ยอดไม่เกินที่มีอยู่จริง (lockForRedemption ล็อกแถวบัตรไว้แล้ว)
            if ($voucher) {
                $this->giftVoucherService->redeem($voucher, $booking, $voucherAmount, $userId);
            }

            // Create passengers
            foreach ($passengers as $index => $passengerData) {
                if ($isJoinTrip || $schedule->isFlight()) {
                    // ไม่มีรถไปรับ — หมุดที่ติดมาจากฟอร์มต้องไม่ค้างไว้ที่ผู้เดินทาง
                    $passengerData = [...$passengerData, ...array_fill_keys(
                        ['custom_pickup_label', 'custom_pickup_lat', 'custom_pickup_lng', 'custom_pickup_note'],
                        null,
                    )];
                }
                $resolvedPickupPoint = $isJoinTrip ? null : ($passengerPickupPoints[$index] ?? null);
                $passenger = new BookingPassenger([
                    'booking_id' => $booking->id,
                    'pickup_point_id' => $resolvedPickupPoint?->id,
                    ...$schedule->trip->applyTravelDocument(array_diff_key($passengerData, ['pickup_point_id' => null, 'option_choice_ids' => null])),
                ]);
                // คิดไว้ใน total_amount แล้ว — ใส่ยอดก่อนบันทึก ตัวคิดเงินจะได้ไม่บวกซ้ำ
                $passenger->border_pass_fee = ($borderPassFees[$index] ?? 0) > 0 ? $borderPassFees[$index] : null;
                $passenger->save();
                $this->tripOptions->store($passenger, $optionPicks[$index] ?? []);
            }

            // Create seats if seat-based and NOT join trip
            if (! $isJoinTrip && ! empty($seatIds)) {
                foreach ($seatIds as $index => $seatId) {
                    BookingSeat::create([
                        'booking_id' => $booking->id,
                        'schedule_id' => $scheduleId,
                        'vehicle_option_id' => $seatOptionId,
                        'seat_id' => $seatId,
                        'passenger_name' => $passengers[$index]['name'] ?? null,
                    ]);
                }
                foreach ($seatIds as $seatId) {
                    $this->seatLockService->forceUnlock($scheduleId, $seatId, $seatOptionId);
                }
            }

            if (! $isJoinTrip) {
                // โควตาของตัวเลือกรถเป็นกองย่อยในเพดานรวมของรอบ ต้องขยับพร้อมกัน
                // ไม่งั้นคันที่เต็มแล้วจะยังดูว่างจนกว่าจะมีใครเรียก syncBookedSeats()
                $vehicleOption?->increment('booked_seats', $participantCount);

                $bookedBeforeBooking = (int) $schedule->booked_seats;
                $schedule->increment('booked_seats', $participantCount);
                // increment() also updates the in-memory attribute, so the
                // available_seats accessor reflects the post-booking count.
                // We already passed the availability check above, so reaching
                // zero here means this booking is what filled the last seats.
                $scheduleBecameFull = $schedule->available_seats <= 0;
                $availableAfterBooking = $schedule->available_seats;
                $bookedAfterBooking = (int) $schedule->booked_seats;
            } else {
                // จอยทริปมีตัวนับของตัวเอง — ต้องขยับที่นี่เหมือน booked_seats
                // ไม่งั้นโควตาจะดูว่างอยู่จนกว่าจะมีใครเรียก syncBookedSeats()
                $schedule->increment('join_trip_booked_seats', $participantCount);
            }

            $booking->load(['passengers.pickupPoint', 'passengers.options', 'seats', 'schedule.trip']);

            return $booking;
        });

        if ($skipPayment) {
            // สิทธิ์แอดมินเท่านั้น (กันไว้ที่ BookingController) — ยืนยันใบจองทันที
            // โดยไม่มีเงินเข้า จึงลง paid_amount เป็น 0 ให้รายงานรายรับไม่บวมขึ้นมา
            // แล้วแยกสองทาง: ให้ลูกค้าจ่ายทีหลัง (ยอดทั้งหมดกลายเป็น "ยอดเพิ่มเติม"
            // ที่จ่ายในแอปได้) หรือยกเว้น (waived_amount = ยอดเต็ม ไม่ทวงใคร)
            $booking = $this->confirmBooking(
                $booking,
                Booking::PAYMENT_METHOD_ADMIN_SKIP,
                'ADMIN-'.strtoupper(Str::random(8)),
                0,
            );

            if ($waivePayment) {
                $booking->update(['waived_amount' => (float) $booking->total_amount]);
                // ทีมงานรับเงินแล้ว — ลูกค้าต้องได้ใบเสร็จเหมือนจ่ายผ่านระบบ
                $this->mailService->sendAdminSkipConfirmedEmail($booking);
            }

            $due = $booking->extraDueAmount();
            SmartNotification::send(
                $booking->user_id,
                'booking_confirmed',
                'ยืนยันการจองแล้ว',
                $due > 0
                    ? "การจอง {$booking->booking_ref} ได้รับการยืนยันแล้ว มียอดคงเหลือ ".number_format($due, 2).' บาท กรุณาชำระในแอปก่อนวันเดินทางครับ'
                    : "การจอง {$booking->booking_ref} ได้รับการยืนยันแล้ว",
                [
                    'booking_ref' => $booking->booking_ref,
                    'route' => 'booking',
                ],
            );
        } elseif ($coveredByVoucher) {
            $booking = $this->confirmPaidByVoucher($booking);
        } else {
            // Send emails outside of DB transaction
            $this->mailService->sendBookingCreatedEmail($booking);
            // ทริปต่างประเทศที่จองจากช่องทางที่ยังไม่มีช่องกรอกพาสปอร์ต (แอปรุ่นก่อนหน้า)
            // — ส่งลิงก์ให้มากรอกบนเว็บทีหลัง ตัวเมธอดเงียบเองเมื่อข้อมูลครบอยู่แล้ว
            $this->mailService->sendPassportInfoNeededEmail($booking);
            SmartNotification::send(
                $booking->user_id,
                'booking_created',
                'สร้างการจองสำเร็จ',
                "การจอง {$booking->booking_ref} ถูกสร้างแล้ว กรุณาชำระเงินเพื่อยืนยันที่นั่ง",
                [
                    'booking_ref' => $booking->booking_ref,
                    'route' => 'booking',
                ],
            );
        }

        // Mark user's waitlist entry as booked (if they came from the waitlist)
        $this->waitlistService->markBooked($userId, $scheduleId);

        // แจ้งเตือนที่นั่ง: เต็ม (staff FCM + ชวนเข้า waitlist) / เหลือน้อย 3-2-1 /
        // ข้ามแถบสถานะการันตีออกเดินทาง — ทุกอย่าง self-guard และ dedupe ในตัว
        $this->seatNotifier->seatsIncreased(
            $scheduleId,
            $bookedBeforeBooking,
            $bookedAfterBooking,
            $booking->booking_ref,
        );

        return $booking;
    }

    /**
     * บัตรของขวัญจ่ายครบทั้งยอด — ยืนยันผ่านท่อเดียวกับการจ่ายเต็มจำนวนปกติ
     * (บันทึก → ยืนยัน → แจ้งทุกฝ่าย) ใบเสร็จ อีเมล SMS และแต้มจึงออกเหมือนจ่ายเอง
     */
    private function confirmPaidByVoucher(Booking $booking): Booking
    {
        $settlement = app(BookingSettlementService::class);
        $ref = 'GV-'.strtoupper(Str::random(10));

        DB::transaction(function () use ($settlement, $booking, $ref) {
            $settlement->record($booking, 'full', [
                'payment_method' => Booking::PAYMENT_METHOD_GIFT_VOUCHER,
                'payment_ref' => $ref,
            ]);
            $settlement->confirm($booking, 'full', Booking::PAYMENT_METHOD_GIFT_VOUCHER, $ref);
        });

        $settlement->announce($booking, 'full');

        // ของขวัญทริปที่จ่ายด้วยบัตร — ผู้ซื้อยังต้องได้อีเมลโค้ดของขวัญไว้ส่งต่อ
        if ($booking->is_gift) {
            $this->mailService->sendBookingCreatedEmail($booking->fresh());
        }

        return $booking->fresh(['passengers.pickupPoint', 'seats', 'schedule.trip']);
    }

    /**
     * ยอดที่ควรคืนกลับเข้าบัตรของขวัญเมื่อใบที่ยืนยันแล้วถูกคืนเงิน — สัดส่วนเดียวกับ
     * นโยบายยกเลิกของเงินสด (รอบคนไม่ครบที่เราเป็นฝ่ายยกเลิก = คืนเต็ม)
     */
    public function voucherRestoreSuggestion(Booking $booking): array
    {
        $remaining = $booking->netVoucherAmount();

        if ($remaining <= 0) {
            return ['percent' => 0, 'amount' => 0.0, 'remaining' => 0.0];
        }

        $percent = $booking->owesFullRefund() ? 100 : $this->calculateRefundPercent($booking);

        return [
            'percent' => $percent,
            'amount' => round($remaining * $percent / 100, 2),
            'remaining' => $remaining,
        ];
    }

    /**
     * หมุดจุดรับของผู้เดินทางคนนี้เอง — null = ใช้จุดรับของใบจอง
     *
     * @param  array<string, mixed>  $passenger
     * @return array{lat: float, lng: float}|null
     */
    private static function passengerPin(array $passenger): ?array
    {
        $lat = $passenger['custom_pickup_lat'] ?? null;
        $lng = $passenger['custom_pickup_lng'] ?? null;

        return is_numeric($lat) && is_numeric($lng)
            ? ['lat' => (float) $lat, 'lng' => (float) $lng]
            : null;
    }

    /** payload หมุดที่ลูกค้าปักเองครบพอที่จะใช้งานได้หรือยัง (ต้องมีทั้งพิกัดและชื่อจุด) */
    private static function hasCustomPin(?array $customPickup): bool
    {
        return $customPickup !== null
            && isset($customPickup['lat'], $customPickup['lng'], $customPickup['label']);
    }

    /**
     * ยกเลิกการจองที่ค้างสถานะ pending เกินกำหนด (ลูกค้าไม่ชำระเงินต่อ) เพื่อคืนที่นั่งให้คนอื่นจองได้
     * เรียกเป็นระยะจาก ExpirePendingBookingsJob — คืนค่าจำนวนการจองที่ถูกยกเลิก
     */
    public function expireStalePendingBookings(): int
    {
        $threshold = now()->subMinutes(Booking::PENDING_TTL_MINUTES);

        // ยกเว้นรายการที่ส่งสลิปแล้วแต่กำลัง "รอตรวจสอบยอด" (slip_ocr_status ถูกตั้งค่า):
        // ลูกค้าจ่ายมาแล้ว รอแอดมินอนุมัติ ต้อง hold ที่นั่งไว้ ไม่ให้ timer ยกเลิกทิ้ง
        //
        // และยกเว้นรายการที่มี QR ของเกตเวย์ค้างอยู่และยังไม่หมดอายุ: ลูกค้าอาจกำลัง
        // สแกนจ่ายอยู่พอดี ถ้าคืนที่นั่งตอนนี้แล้ว webhook ตามมาอีกสิบวินาที เราจะรับเงิน
        // ไว้ทั้งที่ที่นั่งถูกปล่อยให้คนอื่นไปแล้ว
        $candidateIds = Booking::where('status', 'pending')
            ->whereNull('slip_ocr_status')
            ->where(function ($query) use ($threshold) {
                // การจองปกติ: ค้างเกินหน้าต่างชำระเงินนับจากตอนสร้าง
                $query->where(fn ($q) => $q->whereNull('hold_until')->where('created_at', '<=', $threshold))
                    // ที่ทีมงานล็อกที่นั่งไว้ให้ลูกค้า: เดินตามเส้นตายที่แอดมินตั้งไว้
                    // ไม่ใช่สิบนาที ไม่งั้นล็อกที่นั่งให้ก็โดนยกเลิกก่อนลูกค้าจะรู้ตัว
                    ->orWhere(fn ($q) => $q->whereNotNull('hold_until')->where('hold_until', '<=', now()));
            })
            // เงินที่เข้ามาแล้วแต่ยังลงใบจองไม่สำเร็จก็ห้ามคืนที่นั่งเหมือนกัน (holdingSeat)
            ->whereDoesntHave('payments', fn ($q) => $q->holdingSeat())
            ->pluck('id');

        $expiredBookings = [];
        // booked_seats ของแต่ละรอบ "ก่อน" คืนที่นั่งรายการแรก — ใช้เทียบตอนแจ้งเตือนที่ว่าง
        $bookedBefore = [];

        foreach ($candidateIds as $bookingId) {
            $expired = DB::transaction(function () use ($bookingId, $threshold, &$bookedBefore) {
                $booking = Booking::with('seats')->lockForUpdate()->find($bookingId);

                // ตรวจซ้ำใต้ lock — ลูกค้าอาจเพิ่งชำระเงินไประหว่างนี้ (สถานะเปลี่ยนเป็น confirmed)
                // หรือแอดมินเพิ่งต่อเวลาล็อกที่นั่งให้ใบนี้
                if (! $booking || $booking->status !== 'pending' || $booking->slip_ocr_status !== null) {
                    return null;
                }

                $wasHold = $booking->hold_until !== null;
                $dueForRelease = $wasHold
                    ? $booking->hold_until->lte(now())
                    : $booking->created_at->lte($threshold);

                if (! $dueForRelease) {
                    return null;
                }

                $booking->update([
                    'status' => 'cancelled',
                    'cancellation_reason' => $wasHold
                        ? 'หมดเวลาที่ทีมงานล็อกที่นั่งไว้ให้ — ระบบคืนที่นั่งอัตโนมัติ'
                        : 'หมดเวลาชำระเงิน — ระบบยกเลิกอัตโนมัติเพื่อคืนที่นั่งภายใน '.Booking::PENDING_TTL_MINUTES.' นาที',
                    'cancelled_at' => now(),
                    // ล็อกที่นั่งที่ทีมงานกันไว้แล้วหมดอายุ ไม่ใช่ "ลูกค้าทิ้งตะกร้า"
                    // จึงไม่ตั้งธงนี้ ไม่งั้น win-back จะไปตามลูกค้าที่ยังไม่เคยกดจองเอง
                    'was_auto_expired' => ! $wasHold,
                ]);

                $schedule = $booking->schedule()->lockForUpdate()->first();
                if ($schedule) {
                    $bookedBefore[$schedule->id] ??= (int) $schedule->booked_seats;
                }

                // ปล่อย soft lock ที่นั่งและลบ booking seats แล้วปรับตัวนับที่นั่งให้ตรง
                foreach ($booking->seats as $seat) {
                    $this->seatLockService->forceUnlock($booking->schedule_id, $seat->seat_id, (int) $seat->vehicle_option_id);
                }
                $booking->seats()->delete();

                $schedule?->syncBookedSeats();

                return $booking;
            });

            if ($expired) {
                $expiredBookings[] = $expired;
            }
        }

        $scheduleIds = [];
        foreach ($expiredBookings as $expired) {
            $scheduleIds[$expired->schedule_id] = true;

            // แจ้งทางอีเมล (ไม่มีค่าส่ง) — งดส่ง SMS เพื่อประหยัดค่าส่งสำหรับการจองที่ถูกทิ้ง
            $this->mailService->sendBookingCancelledEmail($expired, $expired->cancellation_reason);

            SmartNotification::send(
                $expired->user_id,
                'booking_expired',
                $expired->hold_until ? 'ที่นั่งที่สำรองไว้หมดเวลาแล้ว' : 'การจองหมดเวลาชำระเงิน',
                $expired->hold_until
                    ? "ที่นั่งที่ทีมงานสำรองไว้ให้สำหรับการจอง {$expired->booking_ref} ครบกำหนดแล้ว ระบบจึงคืนที่นั่งให้รอบเดินทาง หากยังสนใจ ติดต่อทีมงานผ่านแชทในแอปได้ครับ"
                    : "การจอง {$expired->booking_ref} เกินเวลาชำระเงิน ".Booking::PENDING_TTL_MINUTES.' นาที ระบบจึงคืนที่นั่งให้รอบเดินทาง หากยังสนใจ สามารถจองใหม่ได้ในแอปครับ',
                [
                    'booking_ref' => $expired->booking_ref,
                    'route' => 'booking',
                ],
            );
        }

        // ปล่อยที่นั่งคืน — เสนอให้คนใน waitlist ของรอบที่ได้ที่นั่งคืน
        // แล้วประกาศที่ว่างให้คนทั่วไป (เงียบเองถ้ายังมีคิวรออยู่)
        foreach (array_keys($scheduleIds) as $scheduleId) {
            ProcessWaitlistJob::dispatch($scheduleId);
            $this->seatNotifier->seatsFreed(
                $scheduleId,
                $bookedBefore[$scheduleId] ?? null,
                (int) (TripSchedule::find($scheduleId)?->booked_seats ?? 0),
            );
        }

        return count($expiredBookings);
    }

    /**
     * นัดกลับลูกค้าที่จองค้าง (abandoned booking win-back): การจองที่ถูกยกเลิก
     * อัตโนมัติเพราะไม่ชำระเงิน ถ้ารอบยังเปิดจองและลูกค้ายังไม่กลับมาจองใหม่
     * จะส่งการแจ้งเตือนชวนกลับมาจองให้เสร็จ — ส่งครั้งเดียวต่อการจอง
     *
     * เรียกเป็นระยะจาก AbandonedBookingWinbackJob — คืนจำนวนที่ส่งสำเร็จ
     */
    public function sendAbandonedWinbacks(): int
    {
        // รอสัก 2 ชม. ก่อนตาม (กันรบกวนคนที่แค่สะดุดชั่วครู่) และตามภายใน 48 ชม.
        // ที่ความสนใจยังสด — เลยกว่านั้นถือว่าเย็นเกินไป
        $candidates = Booking::query()
            ->where('was_auto_expired', true)
            ->whereNull('winback_sent_at')
            ->where('cancelled_at', '<=', now()->subHours(2))
            ->where('cancelled_at', '>=', now()->subHours(48))
            ->with(['schedule.trip', 'user'])
            ->get();

        $sent = 0;

        foreach ($candidates as $booking) {
            $schedule = $booking->schedule;
            $trip = $schedule?->trip;

            // ไม่มีรอบ/ทริปแล้ว หรือลูกค้าหาย — ปิดไม่ให้ตามซ้ำ
            if (! $schedule || ! $trip || ! $booking->user) {
                $booking->update(['winback_sent_at' => now()]);

                continue;
            }

            // ลูกค้ากลับมาจองรอบนี้แล้ว (pending/confirmed) — ไม่ต้องตาม
            $alreadyRebooked = Booking::where('user_id', $booking->user_id)
                ->where('schedule_id', $booking->schedule_id)
                ->whereIn('status', ['pending', 'confirmed'])
                ->exists();

            // รอบต้องยังเปิดจองได้จริง: ไม่ถูกยกเลิก ยังไม่ออกเดินทาง และมีที่ว่าง
            $schedule->syncBookedSeats();
            $bookable = $schedule->status !== 'cancelled'
                && $schedule->effectiveDepartsAt()
                && $schedule->effectiveDepartsAt()->isFuture()
                && $schedule->available_seats > 0;

            if ($alreadyRebooked || ! $bookable) {
                $booking->update(['winback_sent_at' => now()]);

                continue;
            }

            SmartNotification::send(
                $booking->user_id,
                'booking_winback',
                'ทริปที่คุณเลือกไว้ยังมีที่นั่งว่างครับ 🎒',
                "ทริป \"{$trip->title}\" ยังเปิดรับจองอยู่ ดำเนินการจองต่อได้ในแอปครับ",
                [
                    'trip_slug' => $trip->slug,
                    'schedule_id' => (string) $schedule->id,
                    'route' => 'trip',
                ],
            );

            $booking->update(['winback_sent_at' => now()]);
            $sent++;
        }

        return $sent;
    }

    public function confirmBooking(Booking $booking, string $paymentMethod, string $paymentRef, ?float $amount = null): Booking
    {
        return DB::transaction(function () use ($booking, $paymentMethod, $paymentRef, $amount) {
            $booking->update([
                'status' => 'confirmed',
                'paid_amount' => $amount ?? $booking->total_amount,
                'payment_method' => $paymentMethod,
                'payment_ref' => $paymentRef,
                'paid_at' => now(),
            ]);

            // Release seat locks
            if ($booking->seats->isNotEmpty()) {
                foreach ($booking->seats as $seat) {
                    $this->seatLockService->forceUnlock($booking->schedule_id, $seat->seat_id, (int) $seat->vehicle_option_id);
                }
            }

            // แต้มและจำนวนทริปสะสมถูกบันทึกโดย BookingObserver ตอน status เปลี่ยน
            // เป็น confirmed ด้านบนแล้ว — ครอบคลุมทางที่แอดมินยืนยันใบจองเองด้วย

            // Reward the referrer + friend on the friend's first paid booking.
            $this->referralService->qualifyFromBooking($booking);

            return $booking->fresh(['passengers', 'seats', 'schedule.trip']);
        });
    }

    /**
     * @param  bool  $notify  false = ผู้เรียกแจ้งลูกค้าเอง (เช่นขอคืนเงินเพราะรอบคนไม่ครบ
     *                        ซึ่งอีเมลยกเลิกปกติจะแสดงนโยบายคืนเงินที่ไม่ตรงกับกรณีนั้น)
     * @param  bool  $sms  false = ไม่ส่ง SMS (อีเมลและแจ้งเตือนในแอปยังส่งตาม $notify) —
     *                     ลูกค้ายกเลิกใบที่ยังไม่จ่ายของตัวเอง รู้อยู่แล้วว่ายกเลิก และ
     *                     ใครก็สร้างใบจองด้วยเบอร์คนอื่นแล้วกดยกเลิกวนได้ เปลืองเครดิตฟรี ๆ
     */
    public function cancelBooking(Booking $booking, ?string $reason = null, bool $notify = true, bool $sms = true): Booking
    {
        $bookedBefore = null;

        $cancelled = DB::transaction(function () use ($booking, $reason, &$bookedBefore) {
            $booking->update([
                'status' => 'cancelled',
                'cancellation_reason' => $reason,
                'cancelled_at' => now(),
            ]);

            // Keep the cached counter aligned with active, non-join-trip bookings.
            $schedule = $booking->schedule()->lockForUpdate()->first();
            $bookedBefore = $schedule ? (int) $schedule->booked_seats : null;
            $schedule?->syncBookedSeats();

            // Release seat locks & delete booking seats
            foreach ($booking->seats as $seat) {
                $this->seatLockService->forceUnlock($booking->schedule_id, $seat->seat_id, (int) $seat->vehicle_option_id);
            }
            $booking->seats()->delete();

            return $booking->fresh(['passengers', 'schedule.trip']);
        });

        // Send cancellation email outside of DB transaction
        if ($notify) {
            $this->mailService->sendBookingCancelledEmail($cancelled, $reason);
            if ($sms) {
                $this->smsService->sendBookingCancelled($cancelled, $reason);
            }
            SmartNotification::send(
                $cancelled->user_id,
                'booking_cancelled',
                'การจองถูกยกเลิก',
                "การจอง {$cancelled->booking_ref} ถูกยกเลิกแล้ว หากมีข้อสงสัย ติดต่อทีมงานผ่านแชทในแอปได้ครับ",
                [
                    'booking_ref' => $cancelled->booking_ref,
                    'route' => 'booking',
                ],
            );
        }

        // Notify next users in the waitlist now that seats are freed
        ProcessWaitlistJob::dispatch($cancelled->schedule_id);

        // ใบที่รอเลือกรอบใหม่ (เหตุสุดวิสัย) ถูกยกเลิก/คืนเงิน — ปล่อยที่นั่งที่กันไว้ให้
        app(ForceMajeureService::class)->releaseHolds($cancelled);

        // ไม่มีคิวรอ = ที่นั่งที่คืนมากลับสู่สาธารณะ ประกาศให้คนที่พลาดรอบนี้รู้
        $this->seatNotifier->seatsFreed(
            $cancelled->schedule_id,
            $bookedBefore,
            (int) ($cancelled->schedule?->booked_seats ?? 0),
        );

        return $cancelled;
    }

    /**
     * ลูกค้าเปลี่ยนวันเดินทาง (ย้ายไปอีกรอบของทริปเดียวกัน) — คงราคาเดิม เลือกที่นั่งใหม่
     * ใช้ได้กับสถานะ pending/confirmed และก่อนเดินทาง 1 วันเท่านั้น
     *
     * @param  string[]  $seatIds  ที่นั่งใหม่บนรอบปลายทาง (จำเป็นถ้าการจองเดิมเป็นแบบเลือกที่นั่ง)
     */
    public function rescheduleBooking(Booking $booking, int $targetScheduleId, array $seatIds = [], ?int $pickupPointId = null): Booking
    {
        $originalScheduleId = $booking->schedule_id;
        $forceMajeure = false;

        $rescheduled = DB::transaction(function () use ($booking, $targetScheduleId, $seatIds, $pickupPointId, &$forceMajeure) {
            // ล็อกแถวแล้วอ่านค่าล่าสุด — กดยืนยันซ้ำ (หรือสองเครื่องพร้อมกัน) ต้องไม่ย้าย
            // ซ้ำ หรือใช้สิทธิ์เหตุสุดวิสัยสองครั้ง
            Booking::whereKey($booking->id)->lockForUpdate()->first();
            $booking->refresh();
            $booking->load(['schedule.trip', 'passengers', 'seats']);

            // รอบเดิมถูกเลื่อนเพราะเหตุสุดวิสัย (เงื่อนไขข้อ 6) — สิทธิ์แยกจากการเลื่อนปกติ:
            // ไม่ติดกติกา 20 วัน ไม่นับเป็น "ได้ครั้งเดียว" แต่ต้องเลือกรอบภายในกรอบเวลา
            $forceMajeure = $booking->awaitsNewRound();

            if ($forceMajeure) {
                if (! $booking->canChooseForceMajeureRound()) {
                    throw new \Exception('เลยกำหนดเลือกรอบเดินทางใหม่แล้ว (ภายใน '.ThaiDate::full($booking->forceMajeureDeadline()).') กรุณาติดต่อทีมงาน');
                }
            } else {
                if (! in_array($booking->status, Booking::MODIFIABLE_STATUSES, true)) {
                    throw new \Exception('การจองนี้ไม่สามารถเปลี่ยนวันเดินทางได้');
                }

                if ($booking->rescheduled_at !== null) {
                    throw new \Exception('การจองนี้เปลี่ยนวันเดินทางได้เพียงครั้งเดียว (ใช้สิทธิ์ไปแล้ว)');
                }

                if (! $booking->canBeRescheduled()) {
                    throw new \Exception('เปลี่ยนวันเดินทางได้ก่อนเดินทางอย่างน้อย '.Booking::RESCHEDULE_LEAD_DAYS.' วันเท่านั้น');
                }
            }

            $source = TripSchedule::lockForUpdate()->findOrFail($booking->schedule_id);
            $target = TripSchedule::lockForUpdate()->findOrFail($targetScheduleId);

            if ($target->id === $source->id) {
                throw new \Exception('กรุณาเลือกรอบเดินทางอื่น');
            }

            if ((int) $target->trip_id !== (int) $source->trip_id) {
                throw new \Exception('เปลี่ยนได้เฉพาะรอบเดินทางของทริปเดียวกัน');
            }

            if ($target->status !== 'open') {
                throw new \Exception('รอบเดินทางปลายทางไม่เปิดรับจอง');
            }

            if ($target->departure_date->lt(now()->startOfDay())) {
                throw new \Exception('ไม่สามารถเปลี่ยนไปยังรอบเดินทางที่ผ่านมาแล้ว');
            }

            // สิทธิ์เหตุสุดวิสัยครอบคลุมรอบที่ออกเดินทางภายในกรอบเวลาเท่านั้น
            if ($forceMajeure
                && $target->departure_date->toDateString() > $booking->force_majeure_until->toDateString()) {
                throw new \Exception('เลือกได้เฉพาะรอบที่ออกเดินทางภายใน '.ThaiDate::full($booking->force_majeure_until));
            }

            $source->syncBookedSeats();
            $target->syncBookedSeats();

            $passengerCount = $booking->passengers->count();
            // รอบปลายทางที่บินไปไม่มีผังที่นั่ง — ไม่ต้องเลือกที่นั่งใหม่ และเบอร์ที่นั่ง
            // บนรถของรอบเดิมก็ใช้ไม่ได้ ต้องปล่อยคืนแทนการลากข้ามไป
            $targetUsesSeatMap = $target->allowsSeatSelection();
            $usesSeats = ! $booking->is_join_trip
                && $booking->seats->isNotEmpty()
                && $targetUsesSeatMap;

            if ($booking->is_join_trip && ! $target->join_trip_enabled) {
                throw new \Exception('รอบเดินทางปลายทางไม่เปิดให้จองแบบ Join Trip');
            }

            // โควตาจอยทริปของรอบปลายทางต้องรับไหว — คนที่ย้ายมายังไม่ถูกนับในนั้น
            if ($booking->is_join_trip && ! $target->canFitJoinTrip($passengerCount)) {
                throw new \Exception("จอยทริปในรอบปลายทางไม่เพียงพอ (ต้องการ {$passengerCount}, ว่าง {$target->join_trip_available_seats})");
            }

            // ย้ายรอบก็กินที่นั่งจากกองเดียวกัน — ห้ามแซงคนที่ถูกกันที่นั่งไว้ในคิวรอ
            if (! $booking->is_join_trip) {
                $heldForOthers = $this->waitlistService->heldSeats($target->id, exceptUserId: $booking->user_id);

                if ($heldForOthers > 0 && $target->available_seats - $heldForOthers < $passengerCount) {
                    throw new \Exception('ที่นั่งที่ว่างในรอบปลายทางถูกกันไว้ให้ผู้ที่รอคิวก่อนหน้า');
                }
            }

            // ตัวเลือกที่ถืออยู่ (ตั๋วเครื่องบิน / เอทีวี) ต้องมีในรอบใหม่และยังไม่เต็ม
            $this->tripOptions->assertFits($booking, $target);

            // ประเภทรถผูกกับรอบ — ใบที่ย้ายรอบจึงต้องหาคันของรอบปลายทางที่ชื่อ
            // ตรงกัน ไม่เจอก็ปล่อยว่าง (ราคายังคงเดิมตามกติกาการย้ายรอบ และสำเนา
            // ชื่อ/ส่วนต่างบนใบจองยังอธิบายยอดที่เก็บไปแล้วได้)
            $targetOption = $target->vehicleOptionByLabel($booking->vehicle_option_label);
            $targetOptionId = (int) ($targetOption?->id ?? 0);

            // ตรวจที่นั่งสำหรับการจองแบบเลือกที่นั่ง
            $newSeatIds = [];
            if ($usesSeats) {
                $newSeatIds = collect($seatIds)
                    ->map(fn ($id) => trim((string) $id))
                    ->filter()
                    ->values();

                // ไม่ได้เลือกที่นั่งมาเลย (LIFF ไม่มีผังให้เลือก / ลูกค้าให้ทีมงานจัดให้)
                // — จัดที่ว่างของรอบใหม่ให้เอง แทนที่จะปฏิเสธจนลูกค้าเลื่อนรอบไม่ได้
                if ($newSeatIds->isEmpty()) {
                    $newSeatIds = $this->freeSeatIds($target, $targetOption, $targetOptionId, $booking->user_id)
                        ->take($passengerCount)
                        ->values();

                    if ($newSeatIds->count() < $passengerCount) {
                        throw new \Exception("ที่นั่งในรอบปลายทางไม่เพียงพอ (ต้องการ {$passengerCount}, ว่าง {$newSeatIds->count()})");
                    }
                }

                if ($newSeatIds->count() !== $passengerCount) {
                    throw new \Exception("กรุณาเลือกที่นั่งใหม่ให้ครบ {$passengerCount} ที่นั่ง");
                }

                $this->seatLayoutGuard->assertSeatsInLayout($target, $targetOption, $newSeatIds);

                if ($newSeatIds->duplicates()->isNotEmpty()) {
                    throw new \Exception('เลือกที่นั่งซ้ำกัน กรุณาเลือกใหม่');
                }

                if ($target->available_seats < $passengerCount) {
                    throw new \Exception("ที่นั่งในรอบปลายทางไม่เพียงพอ (ต้องการ {$passengerCount}, ว่าง {$target->available_seats})");
                }

                $occupied = BookingSeat::where('schedule_id', $target->id)
                    ->where('vehicle_option_id', $targetOptionId)
                    ->whereIn('seat_id', $newSeatIds->all())
                    ->pluck('seat_id')
                    ->unique()
                    ->values();

                if ($occupied->isNotEmpty()) {
                    throw new \Exception('ที่นั่ง '.$occupied->join(', ').' ในรอบปลายทางถูกจองแล้ว กรุณาเลือกที่นั่งอื่น');
                }
            } elseif (! $booking->is_join_trip && $target->available_seats < $passengerCount) {
                throw new \Exception("ที่นั่งในรอบปลายทางไม่เพียงพอ (ต้องการ {$passengerCount}, ว่าง {$target->available_seats})");
            }

            // กำหนดจุดรับใหม่ (ถ้าระบุ) — ต้องอยู่ในรอบปลายทาง; คงราคาเดิมเสมอ
            $pickupPoint = null;
            if ($pickupPointId) {
                $pickupPoint = SchedulePickupPoint::where('id', $pickupPointId)
                    ->where('schedule_id', $target->id)
                    ->first();

                if (! $pickupPoint) {
                    throw new \Exception('จุดรับที่เลือกไม่อยู่ในรอบเดินทางปลายทาง');
                }
            }

            // ย้ายที่นั่งไปรอบปลายทาง
            if ($usesSeats) {
                $passengerNames = $booking->passengers->pluck('name')->values();
                $booking->seats()->delete();

                foreach ($newSeatIds as $index => $seatId) {
                    $this->seatLockService->forceUnlock($target->id, $seatId, $targetOptionId);
                    BookingSeat::create([
                        'booking_id' => $booking->id,
                        'schedule_id' => $target->id,
                        'vehicle_option_id' => $targetOptionId,
                        'seat_id' => $seatId,
                        'passenger_name' => $passengerNames->get($index),
                    ]);
                }
            } elseif (! $targetUsesSeatMap) {
                // ย้ายไปรอบที่บินไป — คืนที่นั่งเดิมให้รอบต้นทาง แล้วรอทีมงานกรอก
                // เลขที่นั่งจากสายการบินให้ใหม่
                foreach ($booking->seats as $seat) {
                    $this->seatLockService->forceUnlock($source->id, $seat->seat_id, (int) $seat->vehicle_option_id);
                }
                $booking->seats()->delete();
            }

            // จุดรับผูกกับรอบ — จุดรับรายคนที่ค้างจากรอบเดิมต้องย้ายตาม (จับคู่จากชื่อจุด)
            // ไม่งั้นสตาฟจะเห็นจุดรับ/เวลารับของรอบเดิมตอนเช็คอิน
            $pickupMap = $this->pickupPointMap($source, $target);
            $this->remapPassengerPickupPoints($booking, $pickupMap);

            // ไม่ได้เลือกจุดรับใหม่มา — ใช้จุดชื่อเดียวกันของรอบใหม่ (เดิมล้างทิ้งจนลูกค้า
            // ที่เลื่อนรอบกลายเป็น "ไม่มีจุดรับ" ทั้งที่รอบใหม่มีจุดเดิมอยู่)
            $pickupFields = $pickupPoint
                ? ['pickup_point_id' => $pickupPoint->id, 'pickup_region' => $pickupPoint->region]
                : array_merge(
                    ['pickup_point_id' => null, 'pickup_region' => null],
                    $this->resolveMovedPickup($booking, $source, $target, $pickupMap),
                );

            $booking->update([
                'schedule_id' => $target->id,
                ...$pickupFields,
                // ชี้ไปที่คันของรอบปลายทาง (null เมื่อไม่มีคันชื่อเดียวกัน) — ปล่อยให้
                // ชี้ค้างที่คันของรอบเดิมไม่ได้ โควตาที่นั่งจะนับข้ามรอบ
                'vehicle_option_id' => $targetOption?->id,
                // สิทธิ์เหตุสุดวิสัยไม่กินสิทธิ์เลื่อนปกติ — ปิดเรื่องแทนการประทับ rescheduled_at
                ...($forceMajeure
                    ? ['force_majeure_resolved_at' => now()]
                    : ['rescheduled_at' => now()]),
                // "กำลังไป / ถึงแล้ว" ที่เคยกดไว้เป็นของรอบเดิม
                'pickup_status' => null,
                'pickup_status_at' => null,
                'pickup_status_eta_minutes' => null,
            ]);

            $this->realignPaymentDueDates($booking, $source, $target);

            $source->syncBookedSeats();
            $target->syncBookedSeats();
            $source->syncVehicleOptionSeats();
            $target->syncVehicleOptionSeats();

            return $booking->fresh(['passengers', 'seats', 'schedule.trip', 'pickupPoint']);
        });

        // แจ้งเตือนนอก transaction
        SmartNotification::send(
            $rescheduled->user_id,
            'booking_rescheduled',
            $forceMajeure ? 'ได้รอบเดินทางใหม่แล้ว' : 'เปลี่ยนวันเดินทางสำเร็จ',
            "การจอง {$rescheduled->booking_ref} ย้ายไปวันที่ ".$rescheduled->schedule->departureLabelShort().' แล้ว',
            [
                'booking_ref' => $rescheduled->booking_ref,
                'route' => 'booking',
            ],
        );

        // ปล่อยที่นั่งคืนรอบเดิม — แจ้ง waitlist
        ProcessWaitlistJob::dispatch($originalScheduleId);

        // ใช้สิทธิ์เหตุสุดวิสัยแล้ว — ที่นั่งที่กันไว้ให้ในรอบอื่นคืนสู่คิว/คนทั่วไป
        if ($forceMajeure) {
            app(ForceMajeureService::class)->releaseHolds($rescheduled, (int) $rescheduled->schedule_id);
        }

        return $rescheduled;
    }

    /**
     * ที่นั่งที่ยังว่างจริงของรอบ/คันหนึ่ง เรียงตามผัง (หน้าไปหลัง) — ไม่นับที่จองแล้ว
     * และที่มีคนอื่นกำลังล็อกอยู่
     */
    private function freeSeatIds(TripSchedule $schedule, ?ScheduleVehicleOption $option, int $optionId, ?int $userId): Collection
    {
        $layoutIds = collect($schedule->resolveSeatLayout($option)['seats'] ?? [])
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->filter()
            ->values();

        $taken = BookingSeat::where('schedule_id', $schedule->id)
            ->where('vehicle_option_id', $optionId)
            ->pluck('seat_id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $statuses = $this->seatLockService->getSeatStatus($schedule->id, $layoutIds->all(), $userId, $optionId);

        return $layoutIds->filter(function (string $id) use ($taken, $statuses) {
            if (in_array($id, $taken, true)) {
                return false;
            }

            $status = $statuses[$id] ?? ['status' => 'available'];

            return $status['status'] === 'available'
                || ($status['status'] === 'locked' && ! empty($status['locked_by_current_user']));
        })->values();
    }

    /**
     * ย้ายรอบแล้ววันครบกำหนดชำระต้องย้ายตาม — ยอดคงเหลือของใบมัดจำและค่างวด
     * ผ่อนคิดจากวันเดินทาง ปล่อยวันเดิมไว้ คนที่เลื่อนไปรอบหลังจะโดนทวงเร็วเกินจริง
     * (ใบที่เลื่อนเพราะเหตุสุดวิสัยโดนทวงยอดที่ "เลยกำหนด" ไปแล้วทันที) ส่วนคน
     * ที่ย้ายมารอบที่เร็วขึ้นจะมีกำหนดจ่ายหลังวันเดินทาง
     *
     * ยอดคงเหลือใช้สูตรเดียวกับตอนจอง (วันเดินทาง − BALANCE_DUE_LEAD_DAYS) งวดผ่อน
     * เลื่อนตามจำนวนวันที่รอบขยับ เพื่อคงระยะห่างที่ตกลงกันไว้ ไม่มีวันไหนถูกดันไป
     * อยู่ในอดีต — อย่างเร็วสุดคือวันนี้ (เวลาไทย)
     */
    public function realignPaymentDueDates(Booking $booking, TripSchedule $from, TripSchedule $to): void
    {
        if (! $from->departure_date || ! $to->departure_date || (int) $from->id === (int) $to->id) {
            return;
        }

        $today = now('Asia/Bangkok')->toDateString();
        $notPast = fn (string $date) => max($date, $today);

        if ($booking->payment_type === 'deposit' && $booking->balance_paid_at === null && $booking->balance_due_at !== null) {
            $booking->forceFill([
                'balance_due_at' => $notPast(PaymentQuote::balanceDueAt($to)->toDateString()),
            ])->save();
        }

        $shiftDays = (int) Carbon::parse($from->departure_date->toDateString())
            ->diffInDays(Carbon::parse($to->departure_date->toDateString()), false);

        if ($shiftDays === 0) {
            return;
        }

        $booking->installmentPayments()
            ->whereIn('status', ['pending', 'overdue'])
            ->whereNotNull('due_date')
            ->get()
            ->each(fn ($installment) => $installment->update([
                'due_date' => $notPast($installment->due_date->copy()->addDays($shiftDays)->toDateString()),
                // วันใหม่ไม่อยู่ในอดีตแล้ว — งวดที่เลยกำหนดเพราะรอบเดิมกลับมารอชำระ
                'status' => 'pending',
            ]));
    }

    /**
     * ลูกค้าเปลี่ยนจุดรับ — คงราคาเดิม ใช้ได้ก่อนเดินทาง 1 วัน
     */
    /**
     * หาตัวเลือกยานพาหนะที่ลูกค้าเลือก พร้อมตรวจว่ายังจองได้จริง
     *
     * ไม่ได้ส่งมา = ช่องทางที่ยังไม่รู้จักฟีเจอร์นี้ (แอปรุ่นก่อนหน้า, LIFF) —
     * ให้ตกลงมาที่ตัวเลือกแรกที่ "ราคาปกติ" (ส่วนต่าง 0) เท่านั้น เพื่อไม่ให้
     * ใครถูกชาร์จส่วนต่างของรถที่เขาไม่เคยเห็นหน้าจอให้เลือก
     */
    private function resolveVehicleOption(TripSchedule $schedule, ?int $optionId, int $participantCount): ?ScheduleVehicleOption
    {
        // นับที่นั่งของแต่ละคันใหม่ก่อนตัดสินว่ายังว่างไหม — การยกเลิกการจองเรียก
        // syncBookedSeats() โดยไม่ได้โหลดตัวเลือกมาด้วย ตัวนับจึงอาจค้างสูงเกินจริง
        $schedule->syncVehicleOptionSeats();

        $options = $schedule->activeVehicleOptions()->get();
        if ($options->isEmpty()) {
            return null;
        }

        if (! $optionId) {
            return $options->firstWhere(fn (ScheduleVehicleOption $option) => (float) $option->price_adjustment === 0.0);
        }

        $option = $options->firstWhere('id', $optionId);

        if (! $option) {
            throw new \Exception('ตัวเลือกยานพาหนะที่เลือกไม่อยู่ในรอบเดินทางนี้');
        }

        if (! $option->canFit($participantCount)) {
            throw new \Exception(
                $option->available_seats > 0
                    ? $option->label.'เหลือ '.$option->available_seats.' ที่ ไม่พอสำหรับ '.$participantCount.' ท่าน'
                    : $option->label.'ของรอบนี้เต็มแล้ว กรุณาเลือกคันอื่น'
            );
        }

        return $option;
    }

    public function changePickupPoint(Booking $booking, int $pickupPointId): Booking
    {
        return DB::transaction(function () use ($booking, $pickupPointId) {
            $booking->loadMissing('schedule');

            if (! $booking->canBeModified()) {
                throw new \Exception('การจองนี้ไม่สามารถเปลี่ยนจุดรับได้ (เปลี่ยนได้ถึงก่อนเดินทาง 1 วัน)');
            }

            $pickupPoint = SchedulePickupPoint::where('id', $pickupPointId)
                ->where('schedule_id', $booking->schedule_id)
                ->first();

            if (! $pickupPoint) {
                throw new \Exception('จุดรับที่เลือกไม่อยู่ในรอบเดินทางนี้');
            }

            $previousPointId = $booking->pickup_point_id ? (int) $booking->pickup_point_id : null;

            $booking->update([
                'pickup_point_id' => $pickupPoint->id,
                'pickup_region' => $pickupPoint->region,
            ]);

            // จุดรับรายคนมาก่อนจุดระดับการจองในหน้าสตาฟ/คนขับ — คนที่ยังยืนจุดเดิม
            // ต้องย้ายตาม ส่วนคนที่เลือกจุดของตัวเองไว้ต่างหากคงไว้ตามเดิม
            if ($previousPointId !== (int) $pickupPoint->id) {
                $booking->passengers()
                    ->where(function ($query) use ($previousPointId) {
                        $query->whereNull('pickup_point_id');
                        if ($previousPointId) {
                            $query->orWhere('pickup_point_id', $previousPointId);
                        }
                    })
                    ->update(['pickup_point_id' => $pickupPoint->id]);
            }

            return $booking->fresh(['passengers', 'seats', 'schedule.trip', 'pickupPoint']);
        });
    }

    public function calculateRefundPercent(Booking $booking): int
    {
        $schedule = $booking->schedule;
        // นับถอยหลังจากวันออกรถจริง (อาจเป็นคืนก่อนวันทริป)
        $daysUntilDeparture = now()->diffInDays($schedule->effectiveDepartureDate(), false);

        // ทริปต่างประเทศใช้บันไดคนละชุด — ตั๋วเครื่องบินออกเป็นชื่อผู้เดินทางและ
        // สายการบินไม่คืนเงิน ยกเลิกก่อนเดินทาง 10 วันจึงคืน 80% ไม่ได้ เพราะเงิน
        // ก้อนนั้นจ่ายออกไปแล้วและเราเอาคืนไม่ได้
        if ($schedule?->trip?->isInternational()) {
            return $this->internationalRefundPercent($booking, (int) $daysUntilDeparture);
        }

        if ($daysUntilDeparture >= 7) {
            return 80;
        }
        if ($daysUntilDeparture >= 3) {
            return 50;
        }

        return 0;
    }

    /**
     * คำอธิบายยอดคืนของทริปต่างประเทศ — ต้องบอกด้วยว่าทำไม ไม่ใช่แค่กี่เปอร์เซ็นต์
     * รอบที่นั่งรถไปไม่มีตั๋วเครื่องบินให้อ้าง เหตุผลจึงเป็นคนละเรื่องกัน
     */
    private function internationalPolicyNote(Booking $booking, int $percent): string
    {
        $policy = CancellationPolicy::forSchedule($booking->schedule);
        $free = (int) ($policy['free_change_days'] ?? 60);
        $partial = (int) ($policy['partial_refund_days'] ?? 45);
        $flies = $booking->schedule->isFlight();

        if ($percent === 100) {
            return "ยกเลิกก่อนเดินทาง {$free}+ วัน".($flies ? ' (ยังไม่ออกตั๋ว)' : '').' คืนเต็มจำนวน';
        }

        if ($percent > 0) {
            $when = $booking->hasTicketedPassenger() ? 'ออกตั๋วเครื่องบินแล้ว' : "ยกเลิกก่อนเดินทาง {$partial}–{$free} วัน";

            return "{$when} คืน {$percent}% ".($flies
                ? '(หักค่าตั๋วเครื่องบินและมัดจำที่ปลายทางซึ่งคืนไม่ได้)'
                : '(หักมัดจำที่ปลายทางซึ่งคืนไม่ได้)');
        }

        return "ยกเลิกก่อนเดินทางน้อยกว่า {$partial} วัน ไม่คืนเงิน ".($flies
            ? 'เพราะตั๋วเครื่องบินและค่าธรรมเนียมวีซ่าคืนไม่ได้'
            : 'เพราะค่าที่พัก ค่ารถ และใบอนุญาตที่ปลายทางคืนไม่ได้');
    }

    /**
     * บันไดคืนเงินของทริปต่างประเทศ — อ่านเส้นแบ่งจาก config ที่หน้าทริปใช้แสดง
     * ตัวเดียวกัน ({@see CancellationPolicy}) ตัวเลขที่ลูกค้าเห็นตอนจองกับตัวเลขที่
     * ระบบคืนจริงจะได้ไม่หลุดจากกัน
     *
     * ออกตั๋วแล้ว = ไม่มีขั้น "คืนเต็มจำนวน" อีก แม้จะยังเหลือเกิน 60 วัน: ค่าตั๋ว
     * จ่ายออกไปแล้วตั้งแต่วันที่ออก ไม่ใช่วันที่นับถอยหลังถึง
     */
    private function internationalRefundPercent(Booking $booking, int $daysUntilDeparture): int
    {
        $policy = CancellationPolicy::forSchedule($booking->schedule);
        $partialPercent = (int) ($policy['partial_refund_percent'] ?? 50);

        if ($daysUntilDeparture >= (int) ($policy['free_change_days'] ?? 60)) {
            return $booking->hasTicketedPassenger() ? $partialPercent : 100;
        }

        return $daysUntilDeparture >= (int) ($policy['partial_refund_days'] ?? 45) ? $partialPercent : 0;
    }

    /**
     * คำนวณยอดคืนเงินจริงตาม payment_type และวันที่ยกเลิก
     * - full/installment: คำนวณ % จาก paid_amount
     * - deposit: คืนแค่ balance ถ้ายังไม่ได้ชำระ (มัดจำไม่คืน)
     */
    public function calculateRefundAmount(Booking $booking): array
    {
        $paidAmount = (float) $booking->paid_amount;
        $paymentType = $booking->payment_type ?? 'full';

        // ทริปไม่ออก (ยกเลิกทั้งรอบ) — เราเป็นฝ่ายยกเลิก คืนทุกบาทรวมมัดจำ
        if ($booking->refund_full) {
            return [
                'refund_percent' => 100,
                'refund_amount' => round($paidAmount, 2),
                'paid_amount' => $paidAmount,
                'policy_note' => 'ทริปถูกยกเลิกโดยผู้จัด คืนเต็มจำนวนรวมมัดจำ',
            ];
        }

        // รอบไม่ได้ออกเพราะผู้ร่วมทริปไม่ครบ — เราเป็นฝ่ายยกเลิก คืนทุกบาทรวมมัดจำ
        if ($booking->owesUnderfilledFullRefund()) {
            return [
                'refund_percent' => 100,
                'refund_amount' => round($paidAmount, 2),
                'paid_amount' => $paidAmount,
                'policy_note' => 'รอบไม่ได้ออกเดินทางเพราะผู้ร่วมทริปไม่ครบ คืนเต็มจำนวนรวมมัดจำ',
            ];
        }

        if ($paymentType === 'deposit') {
            // มัดจำไม่คืนทุกกรณี — คืนแค่ส่วนที่เหลือ ถ้าชำระแล้ว
            $balancePaid = (float) ($booking->balance_amount ?? 0);
            $refundable = $booking->balance_paid_at ? $balancePaid : 0.0;

            return [
                'refund_percent' => $refundable > 0 ? 100 : 0,
                'refund_amount' => $refundable,
                'deposit_amount' => (float) ($booking->deposit_amount ?? 0),
                'policy_note' => 'มัดจำไม่คืนทุกกรณี คืนเฉพาะยอดส่วนที่เหลือที่ชำระแล้ว',
            ];
        }

        $percent = $this->calculateRefundPercent($booking);
        $refundAmount = round($paidAmount * $percent / 100, 2);

        return [
            'refund_percent' => $percent,
            'refund_amount' => $refundAmount,
            'paid_amount' => $paidAmount,
            'policy_note' => $booking->schedule?->trip?->isInternational()
                ? $this->internationalPolicyNote($booking, $percent)
                : match (true) {
                    $percent === 80 => 'ยกเลิกก่อนเดินทาง 7+ วัน คืน 80%',
                    $percent === 50 => 'ยกเลิกก่อนเดินทาง 3–6 วัน คืน 50%',
                    default => 'ยกเลิกก่อนเดินทางน้อยกว่า 3 วัน ไม่คืนเงิน',
                },
        ];
    }

    /**
     * Admin: บันทึกการคืนเงิน — อัปเดต refund fields และเปลี่ยนสถานะเป็น 'refunded'
     */
    /**
     * @param  float|null  $voucherRestore  ยอดที่คืนกลับเข้าบัตรของขวัญ (null = ตามนโยบาย
     *                                      ดู voucherRestoreSuggestion)
     */
    public function processRefund(Booking $booking, float $refundAmount, ?string $note = null, ?string $slipPath = null, ?float $voucherRestore = null, ?int $actorId = null): Booking
    {
        // คิดก่อนเปลี่ยนสถานะ — นโยบายอ่านวันเดินทางและสถานะของใบ ณ ตอนนี้
        $voucherRestore ??= $this->voucherRestoreSuggestion($booking)['amount'];

        $refunded = DB::transaction(function () use ($booking, $refundAmount, $note, $slipPath, $voucherRestore, $actorId) {
            $booking->loadMissing('seats');

            $booking->update([
                'status' => 'refunded',
                'refund_status' => 'refunded',
                'refund_amount' => $refundAmount,
                'refunded_at' => now(),
                'refund_slip_path' => $slipPath ?? $booking->refund_slip_path,
                'cancellation_reason' => $note ?? $booking->cancellation_reason,
                'cancelled_at' => $booking->cancelled_at ?? now(),
            ]);

            // ปล่อยที่นั่งคืน — booking ที่ refund แล้วต้องไม่ถือที่นั่งไว้ (เหมือน cancelBooking)
            // มิฉะนั้นแถว booking_seats จะค้างและไปชน unique constraint ตอนมีคนจองที่นั่งเดิมซ้ำ
            foreach ($booking->seats as $seat) {
                $this->seatLockService->forceUnlock($booking->schedule_id, $seat->seat_id, (int) $seat->vehicle_option_id);
            }
            $booking->seats()->delete();

            // Sync seats back
            $schedule = $booking->schedule()->lockForUpdate()->first();
            $schedule?->syncBookedSeats();

            if ($voucherRestore > 0) {
                $this->giftVoucherService->restoreForBooking(
                    $booking,
                    $voucherRestore,
                    'คืนเงินการจอง '.$booking->booking_ref,
                    $actorId,
                );
            }

            return $booking->fresh(['passengers', 'schedule.trip']);
        });

        // Notify next users in the waitlist now that seats are freed
        ProcessWaitlistJob::dispatch($booking->schedule_id);

        return $refunded;
    }

    /**
     * บันทึกหลักฐานว่าผู้จองเห็นข้อความเงื่อนไขอะไร และกดยอมรับจากที่ไหน
     *
     * ข้อความที่เก็บคือฉบับที่เซิร์ฟเวอร์ประกาศใช้ ซึ่ง TermsConsent ยืนยันแล้ว
     * ว่าเป็นฉบับเดียวกับที่ไคลเอนต์แสดง (เว็บ build จาก policy.js ที่
     * LegalPolicySyncTest คุมให้ตรงกัน, แอปและ LIFF อ่านจาก GET /legal/policy)
     */
    private function recordTermsAcceptance(Booking $booking, TermsConsent $consent): void
    {
        $user = User::find($booking->user_id);
        $lines = LegalPolicy::bookingTerms();

        BookingTermAcceptance::create([
            'booking_id' => $booking->id,
            'booking_ref' => $booking->booking_ref,
            'user_id' => $user?->id,
            'accepted_by_name' => $user?->name,
            'accepted_by_email' => $user?->email,
            'accepted_by_phone' => $user?->phone,
            'terms_version' => $consent->version,
            'terms_lines' => $lines,
            'terms_hash' => LegalPolicy::fingerprint($consent->version, $lines),
            'channel' => $consent->channel,
            'ip_address' => $consent->ipAddress,
            'user_agent' => $consent->userAgent,
            'accepted_at' => $booking->terms_accepted_at ?? now(),
        ]);
    }
}
