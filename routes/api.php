<?php

use App\Http\Controllers\Api\V1\AccountClaimController;
use App\Http\Controllers\Api\V1\AdminActionQueueController;
use App\Http\Controllers\Api\V1\AdminAirlineController;
use App\Http\Controllers\Api\V1\AdminArticleController;
use App\Http\Controllers\Api\V1\AdminAtRiskScheduleController;
use App\Http\Controllers\Api\V1\AdminBoardingPaymentController;
use App\Http\Controllers\Api\V1\AdminBroadcastController;
use App\Http\Controllers\Api\V1\AdminCharterRequestController;
use App\Http\Controllers\Api\V1\AdminCompensationController;
use App\Http\Controllers\Api\V1\AdminContentTranslationController;
use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\AdminExtendedController;
use App\Http\Controllers\Api\V1\AdminFinanceController;
use App\Http\Controllers\Api\V1\AdminForceMajeureController;
use App\Http\Controllers\Api\V1\AdminGiftVoucherController;
use App\Http\Controllers\Api\V1\AdminHolidayController;
use App\Http\Controllers\Api\V1\AdminInstallmentController;
use App\Http\Controllers\Api\V1\AdminIntakeController;
use App\Http\Controllers\Api\V1\AdminNationalParkController;
use App\Http\Controllers\Api\V1\AdminOnsiteMoneyController;
use App\Http\Controllers\Api\V1\AdminPageContentController;
use App\Http\Controllers\Api\V1\AdminPartnerApplicationController;
use App\Http\Controllers\Api\V1\AdminPartnerCampaignController;
use App\Http\Controllers\Api\V1\AdminPartnerController;
use App\Http\Controllers\Api\V1\AdminPartnerOpsController;
use App\Http\Controllers\Api\V1\AdminPartnerRewardController;
use App\Http\Controllers\Api\V1\AdminPaymentController;
use App\Http\Controllers\Api\V1\AdminPermitFormController;
use App\Http\Controllers\Api\V1\AdminPickupRushController;
use App\Http\Controllers\Api\V1\AdminPlaceController;
use App\Http\Controllers\Api\V1\AdminPriceSheetController;
use App\Http\Controllers\Api\V1\AdminRefundController;
use App\Http\Controllers\Api\V1\AdminRentalController;
use App\Http\Controllers\Api\V1\AdminReviewSummaryController;
use App\Http\Controllers\Api\V1\AdminScheduleCrewController;
use App\Http\Controllers\Api\V1\AdminSeatHandoverController;
use App\Http\Controllers\Api\V1\AdminSettingsController;
use App\Http\Controllers\Api\V1\AdminSosController;
use App\Http\Controllers\Api\V1\AdminStaffApplicationController;
use App\Http\Controllers\Api\V1\AdminStaffJobController;
use App\Http\Controllers\Api\V1\AdminStaffPayController;
use App\Http\Controllers\Api\V1\AdminStaffReviewController;
use App\Http\Controllers\Api\V1\AdminStaffTeamController;
use App\Http\Controllers\Api\V1\AdminStayController;
use App\Http\Controllers\Api\V1\AdminTransferController;
use App\Http\Controllers\Api\V1\AdminTravelPrepController;
use App\Http\Controllers\Api\V1\AdminTripLessonController;
use App\Http\Controllers\Api\V1\AdminTripOptionController;
use App\Http\Controllers\Api\V1\AdminUnderfilledEmailController;
use App\Http\Controllers\Api\V1\AdminVanHireController;
use App\Http\Controllers\Api\V1\AnalyticsController;
use App\Http\Controllers\Api\V1\AnnouncementController;
use App\Http\Controllers\Api\V1\AppVersionController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BeamPaymentController;
use App\Http\Controllers\Api\V1\BeamWebhookController;
use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Api\V1\BookingDocumentController;
use App\Http\Controllers\Api\V1\BookingMemberController;
use App\Http\Controllers\Api\V1\BookingRentalController;
use App\Http\Controllers\Api\V1\BookingTransferController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CharterRequestController;
use App\Http\Controllers\Api\V1\ChatAckController;
use App\Http\Controllers\Api\V1\ChatBrowseController;
use App\Http\Controllers\Api\V1\ChatCallController;
use App\Http\Controllers\Api\V1\ChatCollectionController;
use App\Http\Controllers\Api\V1\ChatController;
use App\Http\Controllers\Api\V1\ChatDropoffController;
use App\Http\Controllers\Api\V1\ChatFoodOrderController;
use App\Http\Controllers\Api\V1\ChatPorterController;
use App\Http\Controllers\Api\V1\ChatPrivateController;
use App\Http\Controllers\Api\V1\ChatRestStopController;
use App\Http\Controllers\Api\V1\ChatSocialController;
use App\Http\Controllers\Api\V1\ChatSupplyController;
use App\Http\Controllers\Api\V1\ChatTrailController;
use App\Http\Controllers\Api\V1\ChatTranslationController;
use App\Http\Controllers\Api\V1\ChatWellnessController;
use App\Http\Controllers\Api\V1\CoinController;
use App\Http\Controllers\Api\V1\ConciergeController;
use App\Http\Controllers\Api\V1\ContactController;
use App\Http\Controllers\Api\V1\ConvoyController;
use App\Http\Controllers\Api\V1\CountryController;
use App\Http\Controllers\Api\V1\CreatorController;
use App\Http\Controllers\Api\V1\CurrencyRateController;
use App\Http\Controllers\Api\V1\DistanceController;
use App\Http\Controllers\Api\V1\DriverController;
use App\Http\Controllers\Api\V1\EmailVerificationController;
use App\Http\Controllers\Api\V1\FlexiDepartureController;
use App\Http\Controllers\Api\V1\GiftController;
use App\Http\Controllers\Api\V1\GiftVoucherController;
use App\Http\Controllers\Api\V1\GroupPlanController;
use App\Http\Controllers\Api\V1\HomeWidgetController;
use App\Http\Controllers\Api\V1\IncidentController;
use App\Http\Controllers\Api\V1\LegalController;
use App\Http\Controllers\Api\V1\LiveActivityController;
use App\Http\Controllers\Api\V1\LongWeekendController;
use App\Http\Controllers\Api\V1\LostItemController;
use App\Http\Controllers\Api\V1\LoyaltyController;
use App\Http\Controllers\Api\V1\MapsUsageController;
use App\Http\Controllers\Api\V1\MedalController;
use App\Http\Controllers\Api\V1\ModerationController;
use App\Http\Controllers\Api\V1\MyTripAssistantController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OnsiteMoneyController;
use App\Http\Controllers\Api\V1\PackingController;
use App\Http\Controllers\Api\V1\PageContentController;
use App\Http\Controllers\Api\V1\ParkStampController;
use App\Http\Controllers\Api\V1\PartnerApplicationController;
use App\Http\Controllers\Api\V1\PartnerController;
use App\Http\Controllers\Api\V1\PartyGameController;
use App\Http\Controllers\Api\V1\PassengerInviteController;
use App\Http\Controllers\Api\V1\PassportController;
use App\Http\Controllers\Api\V1\PassportPinController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PermitSignatureController;
use App\Http\Controllers\Api\V1\PhotoController;
use App\Http\Controllers\Api\V1\PickupMatesController;
use App\Http\Controllers\Api\V1\PickupVehicleClassController;
use App\Http\Controllers\Api\V1\PlaceController;
use App\Http\Controllers\Api\V1\PlaceSearchController;
use App\Http\Controllers\Api\V1\PrivateTourController;
use App\Http\Controllers\Api\V1\ProfileCoverController;
use App\Http\Controllers\Api\V1\PromotionController;
use App\Http\Controllers\Api\V1\PublicAlbumController;
use App\Http\Controllers\Api\V1\PublicArticleController;
use App\Http\Controllers\Api\V1\PublicProfileSettingsController;
use App\Http\Controllers\Api\V1\ReceiptController;
use App\Http\Controllers\Api\V1\ReferralController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\SaleCampaignController;
use App\Http\Controllers\Api\V1\SavedCardController;
use App\Http\Controllers\Api\V1\SavedTravellerController;
use App\Http\Controllers\Api\V1\ScheduleController;
use App\Http\Controllers\Api\V1\ScheduleItineraryController;
use App\Http\Controllers\Api\V1\ScheduleRallyController;
use App\Http\Controllers\Api\V1\ScheduleRoomController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\SeatController;
use App\Http\Controllers\Api\V1\SeatHandoverController;
use App\Http\Controllers\Api\V1\SharedExpenseController;
use App\Http\Controllers\Api\V1\ShoppingListController;
use App\Http\Controllers\Api\V1\SosController;
use App\Http\Controllers\Api\V1\SplitPaymentController;
use App\Http\Controllers\Api\V1\StaffApplicationController;
use App\Http\Controllers\Api\V1\StaffBriefController;
use App\Http\Controllers\Api\V1\StaffController;
use App\Http\Controllers\Api\V1\StaffEarningController;
use App\Http\Controllers\Api\V1\StaffFlightController;
use App\Http\Controllers\Api\V1\StaffJobController;
use App\Http\Controllers\Api\V1\StaffPermitController;
use App\Http\Controllers\Api\V1\StaffPhotoController;
use App\Http\Controllers\Api\V1\StayController;
use App\Http\Controllers\Api\V1\StayHostController;
use App\Http\Controllers\Api\V1\StickerController;
use App\Http\Controllers\Api\V1\SupportController;
use App\Http\Controllers\Api\V1\ThaiAddressController;
use App\Http\Controllers\Api\V1\TravelBuddyController;
use App\Http\Controllers\Api\V1\TravelDocumentController;
use App\Http\Controllers\Api\V1\TravelHubController;
use App\Http\Controllers\Api\V1\TripAlertController;
use App\Http\Controllers\Api\V1\TripAttendanceController;
use App\Http\Controllers\Api\V1\TripCalendarController;
use App\Http\Controllers\Api\V1\TripCollectionController;
use App\Http\Controllers\Api\V1\TripController;
use App\Http\Controllers\Api\V1\TripMemberLocationController;
use App\Http\Controllers\Api\V1\TripPostController;
use App\Http\Controllers\Api\V1\TripPrepController;
use App\Http\Controllers\Api\V1\TripProgressController;
use App\Http\Controllers\Api\V1\TripReadinessController;
use App\Http\Controllers\Api\V1\TripTrackController;
use App\Http\Controllers\Api\V1\VanHireController;
use App\Http\Controllers\Api\V1\VehicleTrackingController;
use App\Http\Controllers\Api\V1\WaitlistController;
use App\Http\Controllers\Api\V1\WalletPassController;
use App\Http\Controllers\Api\V1\WishlistController;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    // หน้าเว็บถามผลการสแกน QR ทุก ~1.5 วินาที — นอกกลุ่ม throttle:auth (10/นาที) ที่จะตัดกลางทาง
    Route::get('auth/qr-login/{id}', [AuthController::class, 'qrLoginPoll'])->middleware('throttle:90,1');
    // ย้าย token ของเว็บเข้า cookie HttpOnly (WebAuthCookie) — วันแรกหลัง deploy ลูกค้าทุกคนที่
    // ล็อกอินอยู่เรียกครั้งหนึ่ง คนหลังเน็ตเดียวกัน (ออฟฟิศ) จึงไม่ใช้ถัง throttle:auth
    Route::post('auth/web-session', [AuthController::class, 'webSession'])->middleware('throttle:30,1');

    // Auth
    Route::prefix('auth')->middleware('throttle:auth')->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);

        // ลืมรหัสผ่าน — unauthenticated by nature; the token mailed to the
        // address on the account is what stands in for being signed in.
        Route::post('forgot-password', [PasswordResetController::class, 'forgot']);
        Route::post('reset-password', [PasswordResetController::class, 'reset']);

        Route::post('check-email', [AuthController::class, 'checkEmail']);
        // สแกน QR เข้าสู่ระบบ: หน้าเว็บสร้าง QR (หมดอายุ 30 วิ แล้วขอใหม่เอง)
        Route::post('qr-login', [AuthController::class, 'qrLoginCreate']);
        Route::get('providers', [AuthController::class, 'socialProviders']);

        // Apple ส่งผลกลับแบบ form_post — ต้องมาก่อน {provider}/callback ที่เป็น GET
        Route::post('apple/callback', [AuthController::class, 'appleWebCallback']);
        Route::get('{provider}/redirect', [AuthController::class, 'socialRedirect']);
        Route::get('{provider}/callback', [AuthController::class, 'socialCallback']);
        Route::post('apple/native', [AuthController::class, 'appleNativeLogin']);
        Route::post('line/liff', [AuthController::class, 'lineLiffLogin']);

        Route::middleware('auth:sanctum')->group(function () {
            // แอปที่ล็อกอินอยู่สแกน QR แล้วอนุญาต/ปฏิเสธ
            Route::post('qr-login/{id}/scan', [AuthController::class, 'qrLoginScan']);
            Route::post('qr-login/{id}/approve', [AuthController::class, 'qrLoginApprove']);
            Route::post('qr-login/{id}/deny', [AuthController::class, 'qrLoginDeny']);
            Route::post('logout', [AuthController::class, 'logout']);
            Route::get('me', [AuthController::class, 'me']);
            Route::post('profile', [AuthController::class, 'updateProfile']);
            Route::delete('account', [AuthController::class, 'deleteAccount']);
            Route::post('email/resend-verification', [EmailVerificationController::class, 'resend'])
                ->middleware('throttle:email-verify');
        });
    });

    // Reverb / Pusher channel authentication for the mobile app's WebSocket
    // client. Sanctum-authenticated; channel rules live in routes/channels.php.
    Route::middleware('auth:sanctum')->post('broadcasting/auth', function () {
        return Broadcast::auth(request());
    });

    // รายชื่อตำบล/อำเภอ/จังหวัด — ช่องค้นหาที่อยู่ตอนเซ็นแบบฟอร์มอุทยาน
    Route::get('thai-address', ThaiAddressController::class)->middleware('throttle:30,1');

    // Trips (public)
    Route::middleware('throttle:api')->group(function () {
        Route::get('trips', [TripController::class, 'index']);
        Route::get('trips/featured', [TripController::class, 'featured']);
        // หมุดทุกทริปสำหรับหน้าแผนที่สำรวจ (โหลดครั้งเดียว ไม่แบ่งหน้า)
        Route::get('trips/map', [TripController::class, 'map']);
        // ภาค/ประเทศที่มีทริปอยู่จริง พร้อมจำนวน — แถบเลือกปลายทางหน้ารวมทริป
        Route::get('trips/destinations', [TripController::class, 'destinations']);
        // ทะเบียน 77 จังหวัด — ช่องเลือกจังหวัดในฟอร์มทริป (ต้องอยู่ก่อน trips/{slug})
        Route::get('trips/provinces', [TripController::class, 'provinces']);
        Route::get('trips/almost-full', [TripController::class, 'almostFull']);
        Route::get('trips/flash-sale', [TripController::class, 'flashSale']);
        // ปฏิทินทริปรายเดือน — หน้าที่ทีมงานส่งลิงก์ให้ลูกค้าเวลาถามว่าเดือนหน้ามีอะไร
        Route::get('trips/calendar', [TripCalendarController::class, 'index']);
        // ทริปไฟไหม้ทั้งหมด (เมนูลัดหน้าแรกของแอป) — นิยามเดียวกับโซนบนปฏิทิน
        Route::get('trips/hot', [TripCalendarController::class, 'hot']);
        // หยุดยาวครั้งหน้า + รอบที่ไปกลับทัน (ต้องอยู่ก่อน trips/{slug})
        Route::get('trips/long-weekends', [LongWeekendController::class, 'index']);
        Route::get('trips/urgent-popup', [TripController::class, 'urgentPopup']);
        // ค้นชื่อโรงแรม/ที่พักบนแผนที่ปักหมุดจุดรับ (แอป) — ผ่าน Nominatim + แคช
        Route::get('geo/search', [PlaceSearchController::class, 'search'])->middleware('throttle:place-search');
        Route::get('trips/{slug}', [TripController::class, 'show']);
        Route::get('trips/{slug}/related', [TripController::class, 'related']);
        Route::get('trips/{slug}/schedules', [TripController::class, 'schedules']);
        // ทัวร์ส่วนตัว — คิวว่างของวันที่เลือก
        Route::get('trips/{slug}/private-tour/availability', [PrivateTourController::class, 'availability']);
        // "ทริปนี้ไหวไหม" — public เพื่อบอกให้ล็อกอินก่อนแทนที่จะตอบ 401
        Route::get('trips/{slug}/readiness', [TripReadinessController::class, 'show']);
    });

    // Vehicles (public for driver app)
    Route::get('vehicles', [VehicleTrackingController::class, 'vehicles']);
    Route::get('vehicles/{id}/schedules/today', [VehicleTrackingController::class, 'vehicleTodaySchedules']);
    Route::post('driver/pin-login', [DriverController::class, 'pinLogin']);
    Route::post('driver/qr-login', [DriverController::class, 'qrLogin'])->middleware('throttle:auth');

    // Reviews (public read)
    Route::get('reviews', [ReviewController::class, 'index']);
    Route::get('reviews/stats', [ReviewController::class, 'stats']);
    Route::get('reviews/photos', [ReviewController::class, 'photos']);
    // ปุ่ม "Translate" ใต้รีวิว (หน้าอังกฤษ) — แปลเมื่อกดเท่านั้น เก็บไว้ใช้ซ้ำ
    Route::post('reviews/{id}/translate', [ReviewController::class, 'translate'])->whereNumber('id')->middleware('throttle:content-translate');

    // Trip posts / ฟีดรูปหลังทริป (public read — ฟีดรวม + ฟีดต่อทริป + คอมเมนต์)
    Route::middleware('throttle:api')->group(function () {
        Route::get('trip-posts', [TripPostController::class, 'index']);
        Route::get('trip-posts/{postId}', [TripPostController::class, 'show'])->whereNumber('postId');
        Route::post('trip-posts/{postId}/trip-click', [TripPostController::class, 'tripClick'])
            ->whereNumber('postId')->middleware('throttle:60,1');
        Route::get('trips/{slug}/posts', [TripPostController::class, 'tripIndex']);
        // ตัวเลขโครงการครีเอเตอร์ — หน้าชวนสมัครอ่านได้โดยไม่ต้องล็อกอิน
        Route::get('creator/terms', [CreatorController::class, 'terms']);
        Route::get('trip-posts/{postId}/comments', [TripPostController::class, 'comments']);
    });

    // แผงค้นหาบนหัวเว็บ — คำที่คนอื่นค้น / ทริปที่ถูกค้นมากสุด / ปลายทางมาแรง + นับคำค้น
    Route::get('search/discover', [SearchController::class, 'discover'])->middleware('throttle:api');
    Route::post('search/log', [SearchController::class, 'log'])->middleware('throttle:30,1');

    // สถานที่ + ปฏิทินฤดูกาล (public read) — ข้อมูลของ "ที่นั่น" ไม่ผูกกับรอบที่เปิดขาย
    Route::get('places', [PlaceController::class, 'index']);
    Route::get('places/seasons', [PlaceController::class, 'seasons']);
    Route::get('places/{slug}', [PlaceController::class, 'show']);

    // ที่พักชุมชน (public read) — ค้นหา ดูห้องว่าง/ราคา ที่พักใกล้ทริป
    Route::middleware('throttle:api')->group(function () {
        Route::get('stays', [StayController::class, 'index']);
        Route::get('stays/{slug}', [StayController::class, 'show']);
        Route::get('stays/{slug}/availability', [StayController::class, 'availability']);
        Route::post('stays/{slug}/quote', [StayController::class, 'quote']);
        Route::get('trips/{slug}/stays', [StayController::class, 'forTrip']);
        // เหมารถตู้พร้อมคนขับรายวัน — ดูแพ็กเกจได้โดยไม่ต้องล็อกอิน
        Route::get('van-hire/packages', [VanHireController::class, 'packages']);
        Route::get('van-hire/packages/{id}', [VanHireController::class, 'package'])->whereNumber('id');
    });

    // หน้าของเจ้าของที่พัก — เปิดจากลิงก์ลับ ไม่ต้องล็อกอิน (ลิงก์คือกุญแจ)
    Route::prefix('host/stays/{token}')->where(['token' => '[A-Za-z0-9]+'])->middleware('throttle:60,1')->group(function () {
        Route::get('/', [StayHostController::class, 'show']);
        Route::get('calendar', [StayHostController::class, 'calendar']);
        Route::post('nights', [StayHostController::class, 'setNights']);
        Route::post('bookings/{ref}/approve', [StayHostController::class, 'approve']);
        Route::post('bookings/{ref}/decline', [StayHostController::class, 'decline']);
        // ย้ายแขกไปห้องอื่นบนผัง (แบบห้องเดียวกัน)
        Route::get('bookings/{ref}/room-options', [StayHostController::class, 'roomOptions']);
        Route::post('bookings/{ref}/move-rooms', [StayHostController::class, 'moveRooms']);
        Route::post('reviews/{review}/reply', [StayHostController::class, 'replyReview'])->whereNumber('review');
        Route::get('threads', [StayHostController::class, 'threads']);
        Route::get('threads/{thread}', [StayHostController::class, 'thread'])->whereNumber('thread');
        Route::post('threads/{thread}/messages', [StayHostController::class, 'reply'])->whereNumber('thread');
    });

    // เนื้อหาหน้า "ข้อมูลก่อนไป" (เช็คลิสต์/ระดับความยาก/FAQ/วิธีจอง/ปัญหา)
    Route::get('content/{key}', [PageContentController::class, 'show']);

    // AI ผู้ช่วยวางทริป — ถามเป็นภาษาคนแล้วได้ทริปจริงที่เปิดจองอยู่
    Route::post('concierge', [ConciergeController::class, 'ask'])->middleware('throttle:concierge');

    // น้องนำทาง — ผู้ช่วย AI ตัวเดียว (ปุ่มลอยบนเว็บ + แอป) ไม่ล็อกอินก็ถามได้
    // ส่ง token มาด้วยก็ตอบเรื่องการจองของตัวเองได้ (อ่านจาก auth('sanctum') ในคอนโทรลเลอร์)
    Route::get('buddy/hello', [TravelBuddyController::class, 'hello']);
    Route::post('buddy/ask', [TravelBuddyController::class, 'ask'])->middleware('throttle:buddy');

    // Categories (public)
    Route::get('categories', [CategoryController::class, 'index']);
    // คอลเลกชันทริปพิเศษที่เปิดอยู่ (หน้าแรกของแอป)
    Route::get('trip-collections', [TripCollectionController::class, 'index']);

    // ประเภทรถรับ-ส่งจากจุดรับต่างภูมิภาค — ไกด์ให้ลูกค้าเห็นว่าค่าจุดรับได้รถแบบไหน
    Route::get('pickup-vehicle-classes', [PickupVehicleClassController::class, 'index']);

    // ประเทศปลายทางที่รองรับ — แอดมินใช้เติม dropdown, ฟอร์มจองใช้เลือกสัญชาติ
    Route::get('countries', [CountryController::class, 'index']);

    // Articles / blog (public read — same content the app shows)
    Route::middleware('throttle:api')->group(function () {
        Route::get('articles', [PublicArticleController::class, 'index']);
        Route::get('articles/categories', [PublicArticleController::class, 'categories']);
        Route::get('articles/{slug}', [PublicArticleController::class, 'show']);
    });

    // Promotions (public active list)
    Route::get('promotions/active', [PromotionController::class, 'publicActive']);
    // หน้าจองเช็คโค้ดพาร์ทเนอร์ (ลูกค้าอาจยังไม่ล็อกอินตอนเปิดลิงก์)
    Route::get('partners/check', [PartnerController::class, 'check'])->middleware('throttle:promotion');
    // มีคนเปิดลิงก์พาร์ทเนอร์ (เว็บ/แอป) — นับคนกดจริง ดู PartnerLinkTracker
    Route::post('partners/click', [PartnerController::class, 'click'])->middleware('throttle:30,1');
    // หน้าทริปบอกว่าคนที่เปิดลิงก์ดูจริง → ตัดสินคลิกคุณภาพ (QualifiedClickService)
    Route::post('partners/engage', [PartnerController::class, 'engage'])->middleware('throttle:30,1');
    // ลิงก์สั้น /go/{token} ที่แอปรับมา → โค้ด + หน้าปลายทาง
    Route::get('partners/go/{token}', [PartnerController::class, 'resolveShortLink'])
        ->where('token', '[A-Za-z0-9]{4,16}')->middleware('throttle:60,1');
    // หน้าชวนสมัครพาร์ทเนอร์ — อ่านได้โดยไม่ล็อกอิน ล็อกอินอยู่ = แนบใบสมัครของตัวเอง
    Route::get('partner-program', [PartnerApplicationController::class, 'show']);

    // แคมเปญวันพิเศษที่กำลังลดราคาอยู่ (9.9 / 10.10) — คืน data: null เมื่อไม่มี
    Route::get('sale-campaign/active', [SaleCampaignController::class, 'publicActive']);

    // เงื่อนไขที่ประกาศใช้อยู่ — ช่องทางที่ไม่มี build step (LIFF) อ่านจากที่นี่
    // แทนที่จะพิมพ์เงื่อนไขซ้ำไว้ในตัวเอง
    Route::get('legal/policy', [LegalController::class, 'policy']);

    // บัญชีรับเงินของบริษัท (พร้อมเพย์ + บัญชีธนาคาร) ที่หน้าจ่ายเงินโชว์/ใช้สร้าง QR
    // — เดิมเลขฝังอยู่ในโค้ดเว็บ เปลี่ยนบัญชีต้อง build ใหม่ ต้องอยู่ก่อน payments/{booking_ref}
    Route::get('payments/receiving-account', [PaymentController::class, 'receivingAccount'])->middleware('throttle:api');

    // Schedules (public)
    Route::get('schedules/{id}', [ScheduleController::class, 'show']);
    // เส้นทางเดินรถของรอบ (จุดรับ → ปลายทาง) — public เพราะโชว์ตั้งแต่หน้าทริปก่อนจอง
    Route::get('schedules/{id}/route', [DistanceController::class, 'scheduleRoute'])->middleware('throttle:60,1');

    // Authenticated routes
    Route::middleware('auth:sanctum')->group(function () {

        // ทัวร์ส่วนตัว — กันคิว (เปิดรอบเหมาให้คนเดียว) แล้วไปหน้าจองปกติ
        Route::post('trips/{slug}/private-tour/hold', [PrivateTourController::class, 'hold'])->middleware('throttle:10,1');

        // Seat lock
        Route::get('seat-locks/active', [SeatController::class, 'active']);
        Route::delete('seat-locks/{scheduleId}', [SeatController::class, 'cancelActive']);
        Route::get('schedules/{id}/seats', [ScheduleController::class, 'seats']);
        Route::post('schedules/{id}/seats/lock', [SeatController::class, 'lock'])->middleware('throttle:seat-lock');
        Route::delete('schedules/{id}/seats/lock', [SeatController::class, 'unlock']);

        // "ช่วยกันเปิดรอบ" — ชวนเพื่อนมาเติมให้รอบที่ยังไม่การันตีได้ออกเดินทาง
        Route::get('schedules/{id}/rally', [ScheduleRallyController::class, 'show']);

        // ลิงก์ให้เพื่อนร่วมทางกรอกข้อมูลของตัวเอง (คนจองไม่ต้องรู้เลขบัตรเพื่อน)
        Route::post('bookings/{ref}/passengers/{passengerId}/invite', [PassengerInviteController::class, 'store']);
        Route::delete('bookings/{ref}/passengers/{passengerId}/invite', [PassengerInviteController::class, 'destroy']);
        // ลิงก์ของเพื่อน (/f/{token}) — บัตรขึ้นรถ + กรอกข้อมูล + เข้าแอป ในลิงก์เดียว
        Route::post('bookings/{ref}/passengers/{passengerId}/pass-link', [PassengerInviteController::class, 'passLink']);
        Route::delete('bookings/{ref}/passengers/{passengerId}/pass-link', [PassengerInviteController::class, 'revokePassLink']);
        // ไปครบไหม — คนจองตอบทั้งใบ เพื่อนตอบเฉพาะตัวเอง
        Route::get('bookings/{ref}/attendance', [TripAttendanceController::class, 'show']);
        Route::post('bookings/{ref}/attendance', [TripAttendanceController::class, 'confirm']);
        Route::post('bookings/{ref}/attendance/{passengerId}', [TripAttendanceController::class, 'update']);

        // เซ็นแบบฟอร์มอุทยาน — คนจองเซ็นได้ทุกคน เพื่อนที่ผูกชื่อเซ็นได้เฉพาะตัวเอง
        Route::get('bookings/{ref}/permit-form', [PermitSignatureController::class, 'show']);
        Route::get('bookings/{ref}/permit-form/passengers/{passengerId}', [PermitSignatureController::class, 'preview'])->whereNumber('passengerId');
        Route::get('bookings/{ref}/permit-form/passengers/{passengerId}/pdf', [PermitSignatureController::class, 'pdf'])->whereNumber('passengerId');
        Route::post('bookings/{ref}/permit-form/passengers/{passengerId}/sign', [PermitSignatureController::class, 'sign'])
            ->whereNumber('passengerId')->middleware('throttle:20,1');
        // เช่าอุปกรณ์เพิ่มเองหลังจอง — ถึง 2 วันก่อนเดินทาง จ่ายผ่านยอดเพิ่มเติม
        Route::get('bookings/{ref}/rentals', [BookingRentalController::class, 'show']);
        Route::post('bookings/{ref}/rentals', [BookingRentalController::class, 'store'])->middleware('throttle:20,1');
        Route::delete('bookings/{ref}/rentals/orders/{orderId}', [BookingRentalController::class, 'cancel'])->whereNumber('orderId');
        // รถรับส่งโรงแรม ↔ สถานที่ท่องเที่ยว / สนามบิน — ขายคู่ใบจองที่ยืนยันแล้ว จ่ายผ่านยอดเพิ่มเติม
        Route::get('me/transfer-trips', [BookingTransferController::class, 'mine']);
        Route::get('bookings/{ref}/transfers', [BookingTransferController::class, 'show']);
        Route::post('bookings/{ref}/transfers', [BookingTransferController::class, 'store'])->middleware('throttle:20,1');
        Route::delete('bookings/{ref}/transfers/{orderId}', [BookingTransferController::class, 'cancel'])->whereNumber('orderId');
        // เหมารถตู้รายวัน — ขอ → ทีมงานยืนยันรถว่าง+ราคา → จ่าย (สลิป/Beam) → จัดรถ
        Route::get('van-hires', [VanHireController::class, 'index']);
        Route::post('van-hires', [VanHireController::class, 'store'])->middleware('throttle:10,1');
        Route::get('van-hires/{ref}', [VanHireController::class, 'show']);
        Route::post('van-hires/{ref}/slip', [VanHireController::class, 'uploadSlip'])->middleware('throttle:payment');
        Route::post('van-hires/{ref}/beam', [VanHireController::class, 'beamCharge'])->middleware('throttle:beam-charge');
        Route::post('van-hires/{ref}/cancel', [VanHireController::class, 'cancel']);

        // สมุดผู้ร่วมเดินทาง — เก็บคนที่พาไปบ่อยไว้กรอกซ้ำ ไม่ต้องพิมพ์ใหม่ทุกรอบ
        Route::get('saved-travellers', [SavedTravellerController::class, 'index']);
        Route::post('saved-travellers', [SavedTravellerController::class, 'store']);
        Route::put('saved-travellers/{id}', [SavedTravellerController::class, 'update']);
        Route::delete('saved-travellers/{id}', [SavedTravellerController::class, 'destroy']);
        Route::post('saved-travellers/{id}/used', [SavedTravellerController::class, 'markUsed']);
        Route::post('bookings/{ref}/save-travellers', [SavedTravellerController::class, 'importFromBooking']);

        // เอกสารเดินทางของทริปต่างประเทศ — กรอก/แก้พาสปอร์ตหลังจองแล้ว ช่องทางในแอป
        // ของลิงก์ /booking-passport/{token} ที่ส่งไปทางอีเมล
        Route::get('bookings/{ref}/travel-documents', [TravelDocumentController::class, 'show']);
        Route::post('bookings/{ref}/travel-documents', [TravelDocumentController::class, 'store']);

        // เอกสารและเที่ยวบิน — ไฟลต์สด เอกสารจากทีมงาน เช็กความพร้อม การ์ดช่วยเหลือ (TravelHubService)
        Route::get('bookings/{ref}/travel', [TravelHubController::class, 'show']);
        Route::post('bookings/{ref}/travel/readiness', [TravelHubController::class, 'confirm'])->middleware('throttle:60,60');

        // อัตราแลกเปลี่ยนแนะนำสำหรับจดค่าใช้จ่ายเป็นเงินต่างประเทศ (CurrencyService)
        Route::get('currency-rates', [CurrencyRateController::class, 'index']);

        // ไฟล์เอกสารแนบที่ทริปขอ (แอดมินกำหนดรายการเองต่อทริป) — แนบตอนจอง
        // หรือตามมาแนบทีหลังก็ได้ อัปโหลดจำกัดจำนวนครั้งเพราะเป็นไฟล์ ไม่ใช่ JSON
        Route::get('bookings/{ref}/documents', [BookingDocumentController::class, 'index']);
        Route::post('bookings/{ref}/documents', [BookingDocumentController::class, 'store'])
            ->middleware('throttle:40,60');
        Route::delete('bookings/{ref}/documents/{documentId}', [BookingDocumentController::class, 'destroy']);

        // ดูแลเนื้อหา (UGC) — รายงานเนื้อหาได้ทุกชนิด และบล็อกผู้ใช้ที่ก่อกวน
        Route::get('moderation/reasons', [ModerationController::class, 'reasons']);
        Route::post('reports', [ModerationController::class, 'report'])->middleware('throttle:20,60');
        Route::get('me/blocks', [ModerationController::class, 'blocks']);
        Route::post('me/blocks', [ModerationController::class, 'block'])->middleware('throttle:30,60');
        Route::delete('me/blocks/{userId}', [ModerationController::class, 'unblock']);

        // Passport / สมุดสะสมการเดินทาง (สถิติตลอดชีพ + ตราสะสม)
        Route::get('me/passport', [PassportController::class, 'show']);
        // แผนที่พิชิต — ทริปที่เดินจบแล้ว + ความลึกรายภาค
        Route::get('me/passport/map', [PassportController::class, 'map']);
        // หมุดความทรงจำ — ปักตรงที่ที่ไปมาจริง + แนบรูป (เห็นเฉพาะเจ้าของ)
        Route::get('me/passport/pins', [PassportPinController::class, 'index']);
        Route::post('me/passport/pins', [PassportPinController::class, 'store'])->middleware('throttle:30,60');
        Route::match(['put', 'patch'], 'me/passport/pins/{id}', [PassportPinController::class, 'update'])->whereNumber('id')->middleware('throttle:60,1');
        Route::delete('me/passport/pins/{id}', [PassportPinController::class, 'destroy'])->whereNumber('id');
        Route::post('me/passport/pins/{id}/photos', [PassportPinController::class, 'addPhotos'])->whereNumber('id')->middleware('throttle:40,60');
        Route::delete('me/passport/pins/{id}/photos/{photoId}', [PassportPinController::class, 'destroyPhoto'])->whereNumber(['id', 'photoId']);
        // สมุดตราอุทยาน — ถ่ายหน้าสมุดจริงมาเก็บ คนละหนึ่งดวงต่ออุทยาน (เห็นเฉพาะเจ้าของ)
        Route::get('me/park-stamps', [ParkStampController::class, 'index']);
        Route::post('me/park-stamps', [ParkStampController::class, 'store'])->middleware('throttle:60,60');
        Route::post('me/park-stamps/recognize', [ParkStampController::class, 'recognize'])->middleware('throttle:40,60');
        Route::match(['put', 'patch'], 'me/park-stamps/{id}', [ParkStampController::class, 'update'])->whereNumber('id')->middleware('throttle:60,1');
        Route::delete('me/park-stamps/{id}', [ParkStampController::class, 'destroy'])->whereNumber('id');
        // ตู้เหรียญพิชิต — เหรียญประจำตัวของทริปที่เดินจบจริง
        Route::get('me/medals', [MedalController::class, 'index']);
        Route::post('me/medals/seen', [MedalController::class, 'markSeen']);
        Route::match(['put', 'patch'], 'me/medals/{id}', [MedalController::class, 'update'])->whereNumber('id')->middleware('throttle:30,1');
        // ใครพิชิตรอบเดียวกันบ้าง + ปรบมือให้กัน (เห็นกันเฉพาะคนร่วมรอบ)
        Route::get('me/medals/{id}/round', [MedalController::class, 'round'])->whereNumber('id');
        Route::post('me/medals/{id}/kudos', [MedalController::class, 'kudos'])->whereNumber('id')->middleware('throttle:60,1');
        // ชาเลนจ์รายเดือน/รายปี + สรุปทั้งปี
        Route::get('me/challenges', [MedalController::class, 'challenges']);
        Route::post('me/challenges/claim', [MedalController::class, 'claimChallenge'])->middleware('throttle:promotion');
        Route::get('me/year-review', [MedalController::class, 'yearReview']);

        // โปรไฟล์นักเดินทางสาธารณะ — เจ้าตัวเปิด/ปิดและตั้งคำแนะนำตัวเอง
        Route::get('me/public-profile', [PublicProfileSettingsController::class, 'show']);
        Route::put('me/public-profile', [PublicProfileSettingsController::class, 'update']);
        // รูปปกโปรไฟล์ที่เพื่อนในห้องแชททริปเห็น
        Route::post('me/cover-photo', [ProfileCoverController::class, 'store'])->middleware('throttle:20,1');
        Route::delete('me/cover-photo', [ProfileCoverController::class, 'destroy'])->middleware('throttle:20,1');

        // ค่าอ้างอิงที่ผู้ใช้กรอกเอง สำหรับประเมิน "ทริปนี้ไหวไหม" ก่อนมีประวัติ
        Route::post('me/hiking-baseline', [TripReadinessController::class, 'updateBaseline']);

        // วิดเจ็ตหน้าโฮม — ทริปถัดไป + ยอดที่ต้องจ่ายงวดหน้า (แอปเขียนต่อให้ฝั่ง native)
        Route::get('me/home-widget', [HomeWidgetController::class, 'show']);

        // หมวดแจ้งเตือนที่ลูกค้าปิดเอง — เซิร์ฟเวอร์งด push/LINE ของหมวดนั้น (NotificationPreferenceService)
        Route::get('me/notification-preferences', [NotificationController::class, 'preferences']);
        Route::put('me/notification-preferences', [NotificationController::class, 'updatePreferences'])->middleware('throttle:30,1');

        // AI ผู้ช่วยส่วนตัว — ถามเรื่องการจองของตัวเอง (คนละตัวกับ /concierge ที่แนะนำทริป)
        Route::get('me/assistant/suggestions', [MyTripAssistantController::class, 'suggestions']);
        Route::post('me/assistant', [MyTripAssistantController::class, 'ask'])
            ->middleware('throttle:concierge');

        // Bookings
        Route::post('bookings', [BookingController::class, 'store']);
        Route::get('bookings', [BookingController::class, 'index']);
        // ทุกการจอง (ทริป/เที่ยวบิน/ที่พัก) รวมในรายการเดียว — หน้า "การจองของฉัน" บนเว็บ
        Route::get('me/bookings', [BookingController::class, 'feed']);
        // ใบจองที่ทีมงานเปิดให้ก่อนลูกค้าจะมีบัญชี — ผูกเข้าบัญชีตัวเองด้วยเลขที่จอง
        Route::get('me/claimable-bookings', [AccountClaimController::class, 'index']);
        Route::post('bookings/claim', [AccountClaimController::class, 'claim'])->middleware('throttle:10,1');
        // ลิงก์ SMS เปิดในแอป → รับเข้าบัญชีที่ล็อกอินอยู่ (LINE/Google/อีเมล) ไม่ต้องตั้งรหัสผ่าน
        Route::post('me/claim/{token}', [AccountClaimController::class, 'claimIntoMe'])->middleware('throttle:10,1');
        // คำขอจองที่เน็ตหลุดก่อนรู้ผล กลายเป็นใบจองแล้วหรือยัง
        Route::get('bookings/requests/{requestId}', [BookingController::class, 'byRequest'])
            ->where('requestId', '[A-Za-z0-9_-]{16,64}');
        Route::get('bookings/{ref}', [BookingController::class, 'show']);
        Route::post('bookings/{ref}/cancel', [BookingController::class, 'cancel']);
        Route::post('bookings/{ref}/story-link', [BookingController::class, 'storyLink']);
        Route::post('bookings/{ref}/reschedule', [BookingController::class, 'reschedule']);
        // รอบไม่ได้ออกเพราะคนไม่ครบ — ขอรับเงินคืนเต็มจำนวนแทนการเลือกรอบใหม่
        Route::post('bookings/{ref}/postponement/refund', [BookingController::class, 'requestPostponementRefund'])
            ->middleware('throttle:10,1');
        // บัญชีรับเงินคืน — กรอก/แก้ได้จนกว่าทีมงานจะเริ่มโอน (RefundService)
        Route::post('bookings/{ref}/refund/account', [BookingController::class, 'submitRefundAccount'])
            ->middleware('throttle:10,1');
        Route::post('bookings/{ref}/change-pickup', [BookingController::class, 'changePickup']);
        // ลูกค้ากดบอกสถานะตัวเองที่จุดนัด (กำลังไป/ถึงแล้ว/อาจสาย) — ให้กดซ้ำได้
        // เรื่อย ๆ ตามสถานการณ์จริง แต่ไม่ถี่จนกลายเป็นช่องยิงแจ้งเตือนใส่สตาฟ
        Route::post('bookings/{ref}/pickup-status', [BookingController::class, 'reportPickupStatus'])
            ->middleware('throttle:20,10');
        // เพื่อนรอรถจุดเดียวกัน — ใครอีกบ้างที่รออยู่จุดเดียวกับเรา + จุดสังเกตของตัวเอง
        Route::get('bookings/{ref}/pickup-mates', [PickupMatesController::class, 'show']);
        Route::put('bookings/{ref}/pickup-mates/me', [PickupMatesController::class, 'updateMine'])
            ->middleware('throttle:20,10');
        Route::get('bookings/{ref}/photos', [BookingController::class, 'photos']);
        Route::get('bookings/{ref}/recap', [BookingController::class, 'recap']);
        // ใบเสร็จดิจิทัล — คืนลิงก์หน้าตรวจสอบ/PDF ของใบที่ออกไปแล้ว
        Route::get('bookings/{ref}/receipts', [ReceiptController::class, 'index']);
        // แทร็ก GPS ที่ลูกค้าบันทึกเองระหว่างเดิน — สถิติของตัวเองจริง ๆ
        Route::get('bookings/{ref}/track', [TripTrackController::class, 'show']);
        Route::post('bookings/{ref}/track', [TripTrackController::class, 'store']);
        Route::get('me/tracks', [TripTrackController::class, 'index']);
        Route::get('bookings/{ref}/tracking', [VehicleTrackingController::class, 'bookingTracking']);
        // ความคืบหน้าตามกำหนดการที่ทีมงานกดยืนยัน (ไม่ใช้ GPS ลูกค้า)
        Route::get('bookings/{ref}/progress', [TripProgressController::class, 'show']);
        // เตรียมตัวก่อนเดินทาง — เหลืออะไรต้องทำเอง (จ่าย เอกสาร พาสปอร์ต แบบฟอร์ม ไปครบไหม)
        Route::get('bookings/{ref}/prep', [TripPrepController::class, 'show']);

        // Gifts / ซื้อทริปเป็นของขวัญ (ผู้รับกรอกโค้ดเพื่อรับการจองมาเป็นของตัวเอง)
        // เหมาทริป / จัดทริปส่วนตัว — ขอ → ใบเสนอราคา → ตอบรับ → ทีมงานเปิดการจอง
        Route::get('charter-requests', [CharterRequestController::class, 'index']);
        Route::post('charter-requests', [CharterRequestController::class, 'store'])->middleware('throttle:10,1');
        Route::get('charter-requests/{charter}', [CharterRequestController::class, 'show'])->whereNumber('charter');
        Route::post('charter-requests/{charter}/accept', [CharterRequestController::class, 'accept'])->whereNumber('charter');
        Route::post('charter-requests/{charter}/decline', [CharterRequestController::class, 'decline'])->whereNumber('charter');
        Route::post('charter-requests/{charter}/cancel', [CharterRequestController::class, 'cancel'])->whereNumber('charter');

        // สมัครเป็นสตาฟฟรีแลนซ์ — ส่ง/แก้ใบสมัคร (มีรูปบัตร+รูปถ่าย) ถอนใบสมัคร
        Route::get('me/staff-application', [StaffApplicationController::class, 'show']);
        Route::post('me/staff-application', [StaffApplicationController::class, 'store'])->middleware('throttle:10,60');
        Route::post('me/staff-application/withdraw', [StaffApplicationController::class, 'withdraw'])->middleware('throttle:10,60');

        // ที่พักชุมชน — จอง จ่าย ยกเลิก รีวิว
        Route::post('stays/{slug}/bookings', [StayController::class, 'store'])->middleware('throttle:10,1');
        Route::get('stay-bookings', [StayController::class, 'myBookings']);
        Route::get('stay-bookings/{ref}', [StayController::class, 'showBooking']);
        Route::get('stay-bookings/{ref}/payment', [StayController::class, 'payment']);
        Route::post('stay-bookings/{ref}/slip', [StayController::class, 'uploadSlip'])->middleware('throttle:payment');
        Route::post('stay-bookings/{ref}/beam', [StayController::class, 'beamCharge'])->middleware('throttle:beam-charge');
        Route::get('stay-bookings/{ref}/cancel-preview', [StayController::class, 'cancelPreview']);
        Route::post('stay-bookings/{ref}/cancel', [StayController::class, 'cancel']);
        Route::put('stay-bookings/{ref}/refund-account', [StayController::class, 'refundAccount']);
        Route::post('stay-bookings/{ref}/review', [StayController::class, 'review']);
        Route::post('stay-bookings/{ref}/email', [StayController::class, 'emailBooking'])->middleware('throttle:stay-email');
        // หัวใจ — ที่พักที่บันทึกไว้เทียบก่อนตัดสินใจ
        Route::get('saved-stays', [StayController::class, 'saved']);
        Route::post('stays/{slug}/save', [StayController::class, 'save'])->middleware('throttle:stay-save');
        Route::delete('stays/{slug}/save', [StayController::class, 'unsave'])->middleware('throttle:stay-save');
        // แชทกับที่พัก (เจ้าของตอบจากลิงก์ลับ ทีมงานตอบแทนได้)
        Route::get('stays/{slug}/messages', [StayController::class, 'messages']);
        Route::post('stays/{slug}/messages', [StayController::class, 'sendMessage'])->middleware('throttle:chat');

        // บัตรของขวัญแบบระบุยอดเงิน (ซื้อ/จ่าย/เพิ่มเข้าบัญชี — ใช้ตอนจองผ่าน gift_voucher_code)
        Route::get('gift-vouchers', [GiftVoucherController::class, 'index']);
        Route::post('gift-vouchers', [GiftVoucherController::class, 'store'])->middleware('throttle:10,1');
        Route::post('gift-vouchers/lookup', [GiftVoucherController::class, 'lookup'])->middleware('throttle:promotion');
        Route::post('gift-vouchers/claim', [GiftVoucherController::class, 'claim'])->middleware('throttle:promotion');
        Route::get('gift-vouchers/{voucher}', [GiftVoucherController::class, 'show'])->whereNumber('voucher');
        Route::get('gift-vouchers/{voucher}/payment', [GiftVoucherController::class, 'payment'])->whereNumber('voucher');
        Route::post('gift-vouchers/{voucher}/slip', [GiftVoucherController::class, 'uploadSlip'])->whereNumber('voucher')->middleware('throttle:payment');
        Route::delete('gift-vouchers/{voucher}', [GiftVoucherController::class, 'destroy'])->whereNumber('voucher');

        Route::get('gifts/sent', [GiftController::class, 'sent']);
        Route::get('gifts/{code}', [GiftController::class, 'preview']);
        Route::post('gifts/{code}/claim', [GiftController::class, 'claim'])->middleware('throttle:10,1');

        // Booking members / companion invites (เชิญเพื่อนเข้าการจองเดียวกัน)
        Route::get('bookings/{ref}/members', [BookingMemberController::class, 'index']);
        Route::post('bookings/{ref}/invites', [BookingMemberController::class, 'store']);
        Route::post('bookings/{ref}/members/me/passenger', [BookingMemberController::class, 'claimPassenger']);
        Route::delete('bookings/{ref}/members/{memberId}', [BookingMemberController::class, 'destroy']);
        Route::get('booking-invites/{token}', [BookingMemberController::class, 'showInvite']);
        Route::post('booking-invites/{token}/accept', [BookingMemberController::class, 'acceptInvite']);

        // ส่งต่อที่นั่ง — คนที่ไปไม่ได้ออกลิงก์ให้คนอื่นมารับที่นั่งแทน (SeatHandoverService)
        Route::get('bookings/{ref}/handovers', [SeatHandoverController::class, 'index']);
        Route::post('bookings/{ref}/handovers', [SeatHandoverController::class, 'store'])->middleware('throttle:20,1');
        Route::delete('bookings/{ref}/handovers/{handoverId}', [SeatHandoverController::class, 'destroy']);
        Route::get('seat-handovers/{token}', [SeatHandoverController::class, 'show'])->middleware('throttle:30,1');
        Route::post('seat-handovers/{token}/claim', [SeatHandoverController::class, 'claim'])->middleware('throttle:10,1');

        // Trip posts / ฟีดรูปหลังทริป (เขียน — โพสต์ได้เฉพาะคนที่เคยเดินทาง)
        Route::post('trips/{slug}/posts', [TripPostController::class, 'store'])->middleware('throttle:10,60');
        Route::get('me/trip-posts/trips', [TripPostController::class, 'postableTrips']);
        Route::delete('trip-posts/{postId}', [TripPostController::class, 'destroy']);
        Route::post('trip-posts/{postId}/like', [TripPostController::class, 'like'])->middleware('throttle:60,1');
        Route::post('trip-posts/{postId}/comments', [TripPostController::class, 'storeComment'])->middleware('throttle:20,1');
        Route::delete('trip-posts/{postId}/comments/{commentId}', [TripPostController::class, 'destroyComment']);
        Route::post('trip-posts/{postId}/report', [TripPostController::class, 'report'])->middleware('throttle:10,1');

        // Split payment (แบ่งจ่ายกลุ่ม) — เจ้าของแบ่งยอดคงเหลือให้เพื่อนช่วยจ่าย
        Route::get('bookings/{ref}/split', [SplitPaymentController::class, 'show']);
        Route::post('bookings/{ref}/split', [SplitPaymentController::class, 'store']);
        Route::put('bookings/{ref}/split', [SplitPaymentController::class, 'update']);
        Route::delete('bookings/{ref}/split', [SplitPaymentController::class, 'destroy']);
        Route::post('bookings/{ref}/split/shares/{shareId}/pay', [SplitPaymentController::class, 'pay'])->middleware('throttle:payment');
        Route::post('bookings/{ref}/split/shares/{shareId}/remind', [SplitPaymentController::class, 'remind'])->middleware('throttle:20,1');

        // Flexi-Price (Go Together) — ลูกค้าดู/ตอบรับข้อเสนอไปต่อ (จ่ายส่วนต่างค่ารถ)
        Route::get('bookings/{ref}/flexi-offer', [FlexiDepartureController::class, 'show']);
        Route::post('bookings/{ref}/flexi-offer/respond', [FlexiDepartureController::class, 'respond']);

        // Group chat per trip schedule (customers + assigned staff + admins)
        Route::get('chat/my-conversations', [ChatController::class, 'myConversations']);
        Route::get('chat/stickers', [StickerController::class, 'index']);
        // เกมรอบวงตอนเย็น — คลังเกม + รอบที่เปิดเล่นได้ แอปเก็บไว้เล่นตอนไม่มีสัญญาณ
        Route::get('party-games', [PartyGameController::class, 'index'])->middleware('throttle:30,1');
        Route::get('schedules/{id}/chat/messages', [ChatController::class, 'index']);
        Route::post('schedules/{id}/chat/messages', [ChatController::class, 'store'])->middleware('throttle:chat');
        Route::put('schedules/{id}/chat/messages/{messageId}', [ChatController::class, 'update']);
        Route::delete('schedules/{id}/chat/messages/{messageId}', [ChatController::class, 'destroy']);
        Route::post('schedules/{id}/chat/read', [ChatController::class, 'markRead']);
        Route::get('schedules/{id}/chat/unread-count', [ChatController::class, 'unreadCount']);
        Route::get('schedules/{id}/chat/todos', [ChatController::class, 'todos'])->middleware('throttle:60,1');
        // แถบ "คุณอยู่ไหนแล้ว" — เฉพาะช่วงใกล้เวลารถมารับจุดของคนนั้น
        Route::get('schedules/{id}/chat/pickup-prompt', [ChatController::class, 'pickupPrompt'])->middleware('throttle:60,1');
        Route::get('schedules/{id}/chat/search', [ChatBrowseController::class, 'search'])->middleware('throttle:60,1');
        Route::get('schedules/{id}/chat/media', [ChatBrowseController::class, 'media'])->middleware('throttle:60,1');
        Route::get('schedules/{id}/chat/intro', [ChatSocialController::class, 'myIntro']);
        Route::put('schedules/{id}/chat/intro', [ChatSocialController::class, 'saveIntro'])->middleware('throttle:20,1');
        Route::get('schedules/{id}/chat/members/{userId}', [ChatSocialController::class, 'memberProfile'])->whereNumber('userId')->middleware('throttle:60,1');
        Route::get('schedules/{id}/chat/birthdays', [ChatSocialController::class, 'birthdays']);
        Route::post('schedules/{id}/chat/birthdays/{passengerId}/greet', [ChatSocialController::class, 'greet']);
        Route::get('schedules/{id}/contacts', [ChatSocialController::class, 'board']);
        Route::post('schedules/{id}/contacts/{userId}/request', [ChatSocialController::class, 'requestExchange'])->middleware('throttle:30,1');
        Route::post('schedules/{id}/contacts/{userId}/respond', [ChatSocialController::class, 'respond'])->middleware('throttle:30,1');
        Route::get('me/social-handles', [ChatSocialController::class, 'myHandles']);
        Route::put('me/social-handles', [ChatSocialController::class, 'saveHandles'])->middleware('throttle:20,1');
        Route::get('me/trip-contacts', [ChatSocialController::class, 'myContacts']);
        Route::get('schedules/{id}/chat/room', [ChatController::class, 'room']);
        Route::put('schedules/{id}/chat/notifications', [ChatController::class, 'updateNotifications'])->middleware('throttle:30,1');
        Route::post('schedules/{id}/chat/messages/{messageId}/pin', [ChatController::class, 'pin']);
        Route::delete('schedules/{id}/chat/messages/{messageId}/pin', [ChatController::class, 'unpin']);
        Route::post('schedules/{id}/chat/messages/{messageId}/react', [ChatController::class, 'react']);
        Route::post('schedules/{id}/chat/messages/{messageId}/translate', [ChatTranslationController::class, 'store'])->middleware('throttle:chat-translate');
        Route::post('schedules/{id}/chat/translations', [ChatTranslationController::class, 'batch'])->middleware('throttle:chat-translate-batch');
        Route::put('me/chat-translation', [ChatTranslationController::class, 'settings'])->middleware('throttle:30,1');
        Route::post('schedules/{id}/chat/messages/{messageId}/ack-request', [ChatAckController::class, 'request']);
        Route::delete('schedules/{id}/chat/messages/{messageId}/ack-request', [ChatAckController::class, 'cancel']);
        Route::post('schedules/{id}/chat/messages/{messageId}/ack', [ChatAckController::class, 'ack'])->middleware('throttle:60,1');
        Route::get('schedules/{id}/chat/messages/{messageId}/acks', [ChatAckController::class, 'index']);
        Route::post('schedules/{id}/chat/messages/{messageId}/acks/nudge', [ChatAckController::class, 'nudge'])->middleware('throttle:20,1');
        // คำถามด่วน "ขึ้นรถกี่โมง/รอที่ไหน/ทะเบียนรถ/เบอร์ติดต่อ" + ปุ่มสรุปของสตาฟ
        Route::get('schedules/{id}/chat/trip-info', [ChatController::class, 'tripInfo']);
        Route::post('schedules/{id}/chat/trip-summary', [ChatController::class, 'postTripSummary']);
        Route::post('schedules/{id}/chat/trip-itinerary', [ChatController::class, 'postTripItinerary']);
        // โพลในห้องแชท — สร้าง/โหวต/ปิดโหวต
        Route::post('schedules/{id}/chat/polls', [ChatController::class, 'createPoll'])->middleware('throttle:chat');
        Route::post('schedules/{id}/chat/polls/{pollId}/vote', [ChatController::class, 'votePoll']);
        Route::post('schedules/{id}/chat/polls/{pollId}/close', [ChatController::class, 'closePoll']);
        // รับออเดอร์อาหาร (แวะร้านตามสั่ง) — สตาฟเปิด/ปิดรอบ ลูกทริปพิมพ์เมนูของตัวเอง
        Route::post('schedules/{id}/chat/food-rounds', [ChatFoodOrderController::class, 'store'])->middleware('throttle:chat');
        Route::put('schedules/{id}/chat/food-rounds/{roundId}/my-order', [ChatFoodOrderController::class, 'upsertMine'])->middleware('throttle:60,1');
        Route::delete('schedules/{id}/chat/food-rounds/{roundId}/my-order', [ChatFoodOrderController::class, 'destroyMine']);
        Route::post('schedules/{id}/chat/food-rounds/{roundId}/orders', [ChatFoodOrderController::class, 'storeOnBehalf'])->middleware('throttle:60,1');
        Route::delete('schedules/{id}/chat/food-rounds/{roundId}/orders/{orderId}', [ChatFoodOrderController::class, 'destroyOrder']);
        Route::post('schedules/{id}/chat/food-rounds/{roundId}/close', [ChatFoodOrderController::class, 'close']);
        Route::post('schedules/{id}/chat/food-rounds/{roundId}/reopen', [ChatFoodOrderController::class, 'reopen']);
        Route::put('schedules/{id}/chat/food-rounds/{roundId}/bill', [ChatFoodOrderController::class, 'bill']);
        Route::get('schedules/{id}/chat/food-rounds/{roundId}/dietary', [ChatFoodOrderController::class, 'dietary']);
        Route::post('schedules/{id}/chat/food-rounds/{roundId}/my-order/paid', [ChatFoodOrderController::class, 'claimPaid']);
        Route::post('schedules/{id}/chat/food-rounds/{roundId}/orders/{orderId}/paid', [ChatFoodOrderController::class, 'setPaid']);
        // จุดพัก: นัดเวลากลับรถ + เช็คชื่อขึ้นรถ / ขอแวะห้องน้ำแบบไม่บอกชื่อ
        Route::post('schedules/{id}/chat/rest-stops', [ChatRestStopController::class, 'store'])->middleware('throttle:chat');
        Route::get('schedules/{id}/chat/rest-stops/{stopId}', [ChatRestStopController::class, 'show']);
        Route::post('schedules/{id}/chat/rest-stops/{stopId}/board', [ChatRestStopController::class, 'board'])->middleware('throttle:60,1');
        Route::post('schedules/{id}/chat/rest-stops/{stopId}/extend', [ChatRestStopController::class, 'extend']);
        Route::post('schedules/{id}/chat/rest-stops/{stopId}/depart', [ChatRestStopController::class, 'depart']);
        Route::post('schedules/{id}/chat/stop-requests', [ChatRestStopController::class, 'requestStop'])->middleware('throttle:10,1');
        Route::delete('schedules/{id}/chat/stop-requests/mine', [ChatRestStopController::class, 'cancelRequest']);
        Route::post('schedules/{id}/chat/stop-requests/ack', [ChatRestStopController::class, 'acknowledge']);
        // ขอยา/ของจำเป็นจากสตาฟ ส่งถึงที่นั่ง
        // ถามทีมงานแบบส่วนตัว — เธรดแยกต่อลูกทริป ไม่ขึ้นในห้องรวม
        Route::get('schedules/{id}/chat/private/threads', [ChatPrivateController::class, 'threads']);
        Route::get('schedules/{id}/chat/private/messages', [ChatPrivateController::class, 'messages']);
        Route::post('schedules/{id}/chat/private/messages', [ChatPrivateController::class, 'store'])->middleware('throttle:chat');
        Route::delete('schedules/{id}/chat/private/messages/{messageId}', [ChatPrivateController::class, 'destroy']);
        Route::post('schedules/{id}/chat/private/read', [ChatPrivateController::class, 'read'])->middleware('throttle:60,1');
        Route::post('schedules/{id}/chat/private/messages/{messageId}/translate', [ChatPrivateController::class, 'translate'])->whereNumber('messageId')->middleware('throttle:chat-translate');
        Route::post('schedules/{id}/chat/private/translations', [ChatPrivateController::class, 'translations'])->middleware('throttle:chat-translate-batch');
        // โทรในแอป (เสียง) ลูกทริป ↔ ทีมงานของรอบ — ChatCallService
        Route::post('schedules/{id}/chat/calls', [ChatCallController::class, 'store'])->middleware('throttle:10,1');
        Route::get('chat/calls/active', [ChatCallController::class, 'active']);
        Route::get('chat/calls/{uuid}', [ChatCallController::class, 'show']);
        Route::post('chat/calls/{uuid}/accept', [ChatCallController::class, 'accept'])->middleware('throttle:20,1');
        Route::post('chat/calls/{uuid}/hangup', [ChatCallController::class, 'hangup'])->middleware('throttle:30,1');
        Route::post('chat/calls/{uuid}/heartbeat', [ChatCallController::class, 'heartbeat'])->middleware('throttle:20,1');

        Route::get('schedules/{id}/chat/supplies', [ChatSupplyController::class, 'index']);
        Route::post('schedules/{id}/chat/supplies', [ChatSupplyController::class, 'store'])->middleware('throttle:20,1');
        Route::delete('schedules/{id}/chat/supplies/{requestId}', [ChatSupplyController::class, 'destroy']);
        Route::post('schedules/{id}/chat/supplies/{requestId}/deliver', [ChatSupplyController::class, 'deliver']);
        Route::post('schedules/{id}/chat/supplies/{requestId}/decline', [ChatSupplyController::class, 'decline']);
        // เก็บเงินหน้างาน (ค่าใช้จ่ายนอกแพ็กเกจ) — สตาฟสร้าง/ติ๊กจ่าย ลูกทริปแจ้งโอน
        Route::get('schedules/{id}/chat/roster', [ChatCollectionController::class, 'roster']);
        // สรุปยอดหน้างานของรอบ + สตาฟยืนยันส่งเงิน
        Route::get('schedules/{id}/onsite-money', [OnsiteMoneyController::class, 'show']);
        Route::post('schedules/{id}/onsite-money/handover', [OnsiteMoneyController::class, 'submit'])->middleware('throttle:10,1');
        // เช็คพอยต์บนเส้นทางเดิน
        Route::post('schedules/{id}/chat/trail-checks', [ChatTrailController::class, 'store'])->middleware('throttle:chat');
        Route::get('schedules/{id}/chat/trail-checks/{checkId}', [ChatTrailController::class, 'show']);
        Route::post('schedules/{id}/chat/trail-checks/{checkId}/reach', [ChatTrailController::class, 'reach'])->middleware('throttle:60,1');
        Route::post('schedules/{id}/chat/trail-checks/{checkId}/help', [ChatTrailController::class, 'help'])->middleware('throttle:10,1');
        Route::delete('schedules/{id}/chat/trail-checks/{checkId}/help', [ChatTrailController::class, 'cancelHelp']);
        Route::post('schedules/{id}/chat/trail-checks/{checkId}/help/ack', [ChatTrailController::class, 'acknowledgeHelp']);
        Route::post('schedules/{id}/chat/trail-checks/{checkId}/close', [ChatTrailController::class, 'close']);
        // จุดลงขากลับ
        Route::post('schedules/{id}/chat/dropoffs', [ChatDropoffController::class, 'store'])->middleware('throttle:chat');
        Route::get('schedules/{id}/chat/dropoffs/{roundId}', [ChatDropoffController::class, 'show']);
        Route::put('schedules/{id}/chat/dropoffs/{roundId}/choice', [ChatDropoffController::class, 'choose'])->middleware('throttle:30,1');
        Route::post('schedules/{id}/chat/dropoffs/{roundId}/drop', [ChatDropoffController::class, 'drop']);
        Route::post('schedules/{id}/chat/dropoffs/{roundId}/close', [ChatDropoffController::class, 'close']);
        // เช็คอาการ "ยังไหวไหม"
        Route::post('schedules/{id}/chat/wellness', [ChatWellnessController::class, 'store'])->middleware('throttle:chat');
        Route::get('schedules/{id}/chat/wellness/{checkId}', [ChatWellnessController::class, 'show']);
        Route::post('schedules/{id}/chat/wellness/{checkId}/answer', [ChatWellnessController::class, 'answer'])->middleware('throttle:30,1');
        Route::post('schedules/{id}/chat/wellness/{checkId}/handled', [ChatWellnessController::class, 'handle']);
        Route::post('schedules/{id}/chat/wellness/{checkId}/close', [ChatWellnessController::class, 'close']);
        // ฝากของลูกหาบ
        Route::post('schedules/{id}/chat/porters', [ChatPorterController::class, 'store'])->middleware('throttle:chat');
        Route::get('schedules/{id}/chat/porters/{roundId}', [ChatPorterController::class, 'show']);
        Route::post('schedules/{id}/chat/porters/{roundId}/bags', [ChatPorterController::class, 'addBags'])->middleware('throttle:30,1');
        Route::put('schedules/{id}/chat/porters/{roundId}/bags/{bagId}', [ChatPorterController::class, 'weigh'])->middleware('throttle:120,1');
        Route::delete('schedules/{id}/chat/porters/{roundId}/bags/{bagId}', [ChatPorterController::class, 'removeBag']);
        Route::post('schedules/{id}/chat/porters/{roundId}/returned', [ChatPorterController::class, 'returned'])->middleware('throttle:60,1');
        Route::post('schedules/{id}/chat/porters/{roundId}/bill', [ChatPorterController::class, 'bill']);
        Route::post('schedules/{id}/chat/porters/{roundId}/close', [ChatPorterController::class, 'close']);
        Route::post('schedules/{id}/chat/collections', [ChatCollectionController::class, 'store'])->middleware('throttle:chat');
        Route::put('schedules/{id}/chat/collections/{collectionId}/payers', [ChatCollectionController::class, 'setPayers']);
        Route::post('schedules/{id}/chat/collections/{collectionId}/claim', [ChatCollectionController::class, 'claim']);
        Route::get('schedules/{id}/chat/collections/{collectionId}/slip', [ChatCollectionController::class, 'slip']);
        Route::post('schedules/{id}/chat/collections/{collectionId}/paid', [ChatCollectionController::class, 'setPaid']);
        Route::post('schedules/{id}/chat/collections/{collectionId}/close', [ChatCollectionController::class, 'close']);
        Route::post('schedules/{id}/chat/collections/{collectionId}/reopen', [ChatCollectionController::class, 'reopen']);
        // หารค่าใช้จ่ายกับเพื่อนร่วมทริป (ลูกทริปหารกันเอง ไม่ใช่ทีมงานเก็บเงิน) — SharedExpenseService
        Route::get('schedules/{id}/shared-expenses', [SharedExpenseController::class, 'index']);
        Route::post('schedules/{id}/shared-expenses', [SharedExpenseController::class, 'store'])->middleware('throttle:30,1');
        Route::put('schedules/{id}/shared-expenses/{expenseId}', [SharedExpenseController::class, 'update'])->whereNumber('expenseId')->middleware('throttle:60,1');
        Route::delete('schedules/{id}/shared-expenses/{expenseId}', [SharedExpenseController::class, 'destroy'])->whereNumber('expenseId');
        Route::post('schedules/{id}/shared-expenses/settlements', [SharedExpenseController::class, 'settle'])->middleware('throttle:30,1');
        Route::delete('schedules/{id}/shared-expenses/settlements/{settlementId}', [SharedExpenseController::class, 'unsettle'])->whereNumber('settlementId');
        Route::put('me/receive-promptpay', [SharedExpenseController::class, 'promptPay'])->middleware('throttle:20,1');
        // ของหาย / ลืมของในทริป — อยู่ต่อหลังห้องแชทถูกลบ (สิทธิ์อิงคนที่ไปทริปจริง)
        Route::get('lost-items', [LostItemController::class, 'mine']);
        Route::get('schedules/{id}/lost-items', [LostItemController::class, 'index']);
        Route::post('schedules/{id}/lost-items', [LostItemController::class, 'store'])->middleware('throttle:chat');
        Route::post('lost-items/{itemId}/claim', [LostItemController::class, 'claim'])->middleware('throttle:20,1');
        Route::delete('lost-items/{itemId}/claim', [LostItemController::class, 'unclaim']);
        Route::post('lost-items/{itemId}/returned', [LostItemController::class, 'returned']);
        Route::delete('lost-items/{itemId}', [LostItemController::class, 'destroy']);
        // ห้องพักของรอบ — ใครอยู่ในห้องแชทก็ดูได้ ทีมงานจัด/ประกาศ
        Route::get('schedules/{id}/rooms', [ScheduleRoomController::class, 'index']);
        Route::post('schedules/{id}/rooms', [ScheduleRoomController::class, 'store']);
        Route::post('schedules/{id}/rooms/auto', [ScheduleRoomController::class, 'auto']);
        Route::post('schedules/{id}/rooms/announce', [ScheduleRoomController::class, 'announce'])->middleware('throttle:10,1');
        Route::put('schedules/{id}/rooms/{roomId}', [ScheduleRoomController::class, 'update']);
        Route::delete('schedules/{id}/rooms/{roomId}', [ScheduleRoomController::class, 'destroy']);
        Route::put('schedules/{id}/rooms/{roomId}/guests', [ScheduleRoomController::class, 'setGuests']);
        Route::post('schedules/{id}/chat/typing', [ChatController::class, 'typing'])->middleware('throttle:60,1');
        Route::post('schedules/{id}/chat/joined', [ChatController::class, 'joined'])->middleware('throttle:20,1');

        // ศูนย์ช่วยเหลือในแอป (async support inbox) — ลูกค้าคุยกับทีมงาน
        Route::get('support/conversation', [SupportController::class, 'show']);
        Route::get('support/messages', [SupportController::class, 'messages']);
        Route::post('support/messages', [SupportController::class, 'send'])->middleware('throttle:chat');
        Route::post('support/read', [SupportController::class, 'markRead']);
        Route::get('support/unread-count', [SupportController::class, 'unreadCount']);
        Route::post('support/messages/{messageId}/translate', [SupportController::class, 'translate'])->whereNumber('messageId')->middleware('throttle:chat-translate');
        Route::post('support/translations', [SupportController::class, 'translations'])->middleware('throttle:chat-translate-batch');
        // น้องนำทาง → "คุยกับทีมงาน": ส่งบทสนทนาเข้าห้องศูนย์ช่วยเหลือ
        Route::post('buddy/handoff', [TravelBuddyController::class, 'handoff'])->middleware('throttle:chat');

        // Operator announcements per schedule. Read side is open to any member;
        // write side is gated to staff/operators inside the controller (canModerate),
        // so assigned staff can post from the driver app too — same as chat pinning.
        Route::get('schedules/{id}/announcements', [AnnouncementController::class, 'index']);
        Route::post('schedules/{id}/announcements/read', [AnnouncementController::class, 'markRead']);
        Route::get('schedules/{id}/announcements/unread-count', [AnnouncementController::class, 'unreadCount']);
        Route::post('schedules/{id}/announcements', [AnnouncementController::class, 'store']);
        Route::put('schedules/{id}/announcements/{announcementId}', [AnnouncementController::class, 'update']);
        Route::delete('schedules/{id}/announcements/{announcementId}', [AnnouncementController::class, 'destroy']);
        Route::post('schedules/{id}/announcements/{announcementId}/pin', [AnnouncementController::class, 'pin']);
        Route::delete('schedules/{id}/announcements/{announcementId}/pin', [AnnouncementController::class, 'unpin']);

        // กำหนดการรอบเดินทาง (itinerary) — สตาฟประจำรอบ/ทีมงานอ่าน; แอดมินจัดการในบล็อก admin
        Route::get('schedules/{id}/itinerary', [ScheduleItineraryController::class, 'index']);
        // เช็คอินจุดกำหนดการ — สตาฟกดยืนยันว่ามาถึงจุดนี้แล้ว (กันลืม/ผิดแผน)
        Route::post('schedules/{id}/itinerary/{itemId}/reach', [ScheduleItineraryController::class, 'reach']);

        // ขบวนรถ (ทริปเดียวกันวันเดียวกันหลายคัน) — การ์ดของทีมงานทุกคัน ใช้ทั้ง SPA แอปสตาฟ
        // และแอปคนขับ สิทธิ์ตัดสินใน ConvoyService (ตั้งหัวหน้าทริป = แอดมินเท่านั้น)
        Route::get('schedules/{id}/convoy', [ConvoyController::class, 'show'])->whereNumber('id');
        Route::put('schedules/{id}/convoy/order', [ConvoyController::class, 'order'])->whereNumber('id');
        Route::put('schedules/{id}/convoy/lead', [ConvoyController::class, 'lead'])->whereNumber('id');
        Route::post('schedules/{id}/convoy/stops', [ConvoyController::class, 'storeStop'])->whereNumber('id');
        Route::put('schedules/{id}/convoy/stops/{stopId}', [ConvoyController::class, 'updateStop'])->whereNumber(['id', 'stopId']);
        Route::delete('schedules/{id}/convoy/stops/{stopId}', [ConvoyController::class, 'destroyStop'])->whereNumber(['id', 'stopId']);
        // ห้องสตาฟของขบวน / กระดานขบวน / หัวหน้าทริปสั่งทุกคัน (ดู ConvoyRoomService, ConvoyBoardService)
        Route::get('schedules/{id}/convoy/room', [ConvoyController::class, 'room'])->whereNumber('id');
        Route::post('schedules/{id}/convoy/room', [ConvoyController::class, 'postRoom'])->whereNumber('id')->middleware('throttle:chat');
        Route::post('schedules/{id}/convoy/room/read', [ConvoyController::class, 'readRoom'])->whereNumber('id')->middleware('throttle:60,1');
        Route::get('schedules/{id}/convoy/board', [ConvoyController::class, 'board'])->whereNumber('id');
        Route::post('schedules/{id}/convoy/stops/{stopId}/arrive', [ConvoyController::class, 'arrive'])->whereNumber(['id', 'stopId']);
        Route::post('schedules/{id}/convoy/broadcast', [ConvoyController::class, 'broadcast'])->whereNumber('id')->middleware('throttle:20,1');
        Route::post('schedules/{id}/convoy/itinerary/{itemId}/reach', [ConvoyController::class, 'reach'])->whereNumber(['id', 'itemId']);

        // Promotions validation
        Route::post('promotions/validate', [PromotionController::class, 'validateCode'])->middleware('throttle:promotion');
        // คูปองที่ลูกค้ากด "เก็บ" ไว้ — ผูกกับบัญชี (แขกเก็บในเครื่อง แล้วย้ายเข้าบัญชีตอนล็อกอิน)
        Route::get('promotions/saved', [PromotionController::class, 'saved']);
        // หน้า "คูปองของฉัน" — รวมใบที่ใช้แล้ว/หมดอายุ พร้อมเหตุผล
        Route::get('promotions/wallet', [PromotionController::class, 'wallet']);
        Route::post('promotions/saved', [PromotionController::class, 'save']);
        Route::delete('promotions/saved/{code}', [PromotionController::class, 'unsave']);

        // Payments
        Route::post('payments/charge', [PaymentController::class, 'charge'])->middleware('throttle:payment');
        Route::post('payments/charge-installment', [PaymentController::class, 'chargeInstallment'])->middleware('throttle:payment');
        Route::post('payments/charge-balance', [PaymentController::class, 'chargeBalance'])->middleware('throttle:payment');
        Route::post('payments/charge-extra', [PaymentController::class, 'chargeExtra'])->middleware('throttle:payment');

        // Beam Checkout — ออก QR/ลิงก์จ่าย แล้วให้ webhook เป็นคนยืนยันการจอง
        // ต้องประกาศก่อน payments/{booking_ref} ไม่งั้น 'beam' จะถูกอ่านเป็นเลขการจอง
        Route::post('payments/beam/charge', [BeamPaymentController::class, 'charge'])->middleware('throttle:beam-charge');
        Route::get('payments/beam/{payment}', [BeamPaymentController::class, 'status']);
        // บัตรที่บันทึกไว้ (Beam card token) — แอปแลกเลขบัตรเป็น token กับ Beam เอง
        Route::get('me/saved-cards', [SavedCardController::class, 'index']);
        Route::post('me/saved-cards', [SavedCardController::class, 'store'])->middleware('throttle:20,1');
        Route::delete('me/saved-cards/{id}', [SavedCardController::class, 'destroy'])->whereNumber('id');

        // QR พร้อมเพย์ของยอดที่ต้องโอน "ตอนนี้" — คิดยอดจาก PaymentQuote ที่เดียว
        // แล้วคืน QR มาให้เลย client จึงไม่ต้องประกอบ EMVCo payload เอง
        // อ่านอย่างเดียวและกดสลับรูปแบบการชำระได้หลายครั้งในนาทีเดียว จึงไม่ใช้
        // ลิมิต 'payment' (5/นาที) ที่ตั้งไว้กันการยิงเก็บเงินซ้ำ
        Route::get('payments/{booking_ref}/promptpay', [PaymentController::class, 'promptPayQr'])
            ->middleware('throttle:20,1');

        // QR เช็คอินของใบจอง — วาดฝั่งเซิร์ฟเวอร์เพื่อให้ client ที่ไม่มี build step
        // (LIFF) ไม่ต้องลากไลบรารี QR มาเอง
        Route::get('bookings/{booking_ref}/check-in-qr', [PaymentController::class, 'checkInQr']);

        Route::get('payments/{booking_ref}', [PaymentController::class, 'status']);

        // Reviews (authenticated)
        Route::get('reviews/my', [ReviewController::class, 'myReviews']);
        // ปุ่มคำรีวิว + กติกา Coin ของหน้าเขียนรีวิว
        Route::get('reviews/compose-options', [ReviewController::class, 'composeOptions']);
        Route::post('reviews', [ReviewController::class, 'store']);
        // "ไม่ต้องถามอีกสำหรับทริปนี้" — หยุดข้อความเตือนให้รีวิวของใบนั้น
        Route::post('reviews/reminder-opt-out', [ReviewController::class, 'optOutOfReminders']);
        Route::put('reviews/{id}', [ReviewController::class, 'update']);
        Route::delete('reviews/{id}', [ReviewController::class, 'destroy']);
        Route::post('reviews/upload-image', [ReviewController::class, 'uploadImage']);
        Route::post('reviews/upload-video', [ReviewController::class, 'uploadVideo']);

        // Staff assignment and reviews
        Route::get('staff/schedules/my', [StaffController::class, 'mySchedules']);
        // บรีฟก่อนเดินทางของรอบ (StaffBriefService)
        Route::get('staff/schedules/{id}/brief', [StaffBriefController::class, 'show'])->whereNumber('id');
        // เที่ยวบินของรอบ — สตาฟที่สนามบินแจ้งดีเลย์/เกตให้ทั้งรอบ (FlightStatusService)
        Route::get('staff/schedules/{id}/flight', [StaffFlightController::class, 'show'])->whereNumber('id');
        Route::post('staff/schedules/{id}/flight-status', [StaffFlightController::class, 'update'])->whereNumber('id')->middleware('throttle:40,60');
        // กระดานงานสตาฟ — ดูงานที่เปิดรับ / ขอรับงาน / ถอนคำขอ (StaffJobBoardService)
        Route::get('staff/jobs', [StaffJobController::class, 'index']);
        Route::post('staff/jobs/{opening}/request', [StaffJobController::class, 'request'])->whereNumber('opening')->middleware('throttle:30,60');
        Route::post('staff/job-requests/{jobRequest}/withdraw', [StaffJobController::class, 'withdraw'])->whereNumber('jobRequest');
        // เฟส 3: ขาประจำกดรับทันที / สถานะขาประจำ + ใบเตือน / ถอนตัวจากงานที่ได้แล้ว
        Route::post('staff/jobs/{opening}/claim', [StaffJobController::class, 'claim'])->whereNumber('opening')->middleware('throttle:30,60');
        Route::get('staff/standing', [StaffJobController::class, 'standing']);
        Route::post('staff/schedules/{schedule}/drop', [StaffJobController::class, 'drop'])->whereNumber('schedule')->middleware('throttle:10,60');
        Route::post('staff/schedules/{schedule}/drop/cancel', [StaffJobController::class, 'cancelDrop'])->whereNumber('schedule');
        // เฟส 4: รายได้ของฉัน / บัญชีรับเงิน / ลิงก์ 50 ทวิ (StaffPayService)
        Route::get('staff/earnings', [StaffEarningController::class, 'index']);
        Route::put('staff/payout-account', [StaffEarningController::class, 'updateAccount'])->middleware('throttle:20,60');
        Route::get('staff/payouts/{payout}/certificate', [StaffEarningController::class, 'certificate'])->whereNumber('payout');
        Route::get('staff/reviews/my', [StaffController::class, 'myReviews']);
        // โปรไฟล์แนะนำตัวที่เด้งเป็นการ์ดในห้องแชทของรอบ
        Route::get('staff/profile', [StaffController::class, 'profile']);
        Route::put('staff/profile', [StaffController::class, 'updateProfile']);
        Route::post('staff/reviews', [StaffController::class, 'storeReview']);
        // แบบฟอร์มอุทยานของสตาฟเอง — ข้อมูลเติมจากโปรไฟล์ ดู StaffPermitService
        Route::get('staff/schedules/{id}/permit-form', [StaffPermitController::class, 'show'])->whereNumber('id');
        Route::post('staff/schedules/{id}/permit-form/sign', [StaffPermitController::class, 'sign'])
            ->whereNumber('id')->middleware('throttle:20,1');
        Route::post('staff/check-in/lookup', [DriverController::class, 'lookupCheckIn']);
        Route::post('staff/check-in/confirm', [DriverController::class, 'checkIn']);
        Route::post('staff/check-in/undo', [DriverController::class, 'undoCheckIn']);

        // ยอดค้างชำระของรอบที่สตาฟรับผิดชอบ (ทวง + ให้ลูกค้าสแกนจ่ายหน้างาน)
        Route::get('staff/schedules/{id}/outstanding', [StaffController::class, 'outstanding']);
        // ใบแจกอุปกรณ์เช่าหน้างาน — ดูรายการ + ติ๊กแจก/รับคืน
        Route::get('staff/schedules/{id}/rentals', [StaffController::class, 'rentals']);
        Route::post('staff/schedules/{id}/rentals/mark', [StaffController::class, 'markRental']);
        // ใบเตรียมของสำหรับคนจัดของในโกดัง (บทบาทเสริม packer) — ไม่มีราคา/เบอร์โทร
        Route::middleware('role:admin|operator|packer')->group(function () {
            Route::get('packing/schedules', [PackingController::class, 'schedules']);
            Route::get('packing/schedules/{id}', [PackingController::class, 'show'])->whereNumber('id');
        });
        Route::post('staff/schedules/{id}/outstanding/{ref}/send-link', [StaffController::class, 'sendPaymentLink'])
            ->middleware('throttle:payment');
        // จ่ายครบก่อนขึ้นรถ — รับเงินหน้างานเข้าใบจอง / ขอให้แอดมินอนุญาต (BoardingPaymentService)
        Route::post('staff/schedules/{id}/outstanding/{ref}/collect', [StaffController::class, 'collectOutstanding'])
            ->whereNumber('id')->middleware('throttle:30,1');
        Route::post('staff/schedules/{id}/outstanding/{ref}/boarding-request', [StaffController::class, 'requestBoarding'])
            ->whereNumber('id')->middleware('throttle:30,1');
        // จุดรับหน้างาน — "รถถึงแล้ว" + รูปตรงที่จอด แล้วลูกค้าที่รออยู่ได้รู้ทันที
        Route::get('staff/schedules/{id}/pickup-points', [StaffController::class, 'pickupPoints']);
        Route::post('staff/schedules/{id}/pickup-points/{pointId}/arrived', [StaffController::class, 'markPickupArrived']);
        Route::delete('staff/schedules/{id}/pickup-points/{pointId}/arrived', [StaffController::class, 'clearPickupArrival']);
        Route::post('staff/schedules/{id}/pickup-points/{pointId}/depart', [StaffController::class, 'departPickupPoint']);
        // ปุ่มเดียวตามจังหวะ: ออกรถ → ถึงจุดรับ → ออกจากจุดนี้ → รับครบ (PickupRunService)
        Route::post('staff/schedules/{id}/pickup-run', [StaffController::class, 'pickupRun'])
            ->whereNumber('id')->middleware('throttle:60,1');
        // มือถือของสตาฟที่นั่งไปกับรถคือ GPS ของรถ (คนขับไม่ได้ใช้แอป)
        Route::post('staff/schedules/{id}/vehicle-location', [StaffController::class, 'updateVehicleLocation'])
            ->middleware('throttle:120,1');
        // สตาฟปิดแชร์เองพร้อมเหตุผล (ถึงที่หมายแล้ว ฯลฯ) — งานเตือนจะได้ไม่ตามซ้ำ
        Route::post('staff/schedules/{id}/vehicle-location/stop', [StaffController::class, 'stopVehicleLocation'])
            ->middleware('throttle:20,1');

        // สมุดบัญชีหน้างาน — สตาฟจดรายรับ/รายจ่ายระหว่างทริปพร้อมถ่ายสลิป
        Route::get('staff/schedules/{id}/ledger', [StaffController::class, 'ledger']);
        Route::post('staff/schedules/{id}/ledger', [StaffController::class, 'storeLedgerEntry']);
        Route::post('staff/schedules/{id}/ledger/{entry}', [StaffController::class, 'updateLedgerEntry']);
        Route::delete('staff/schedules/{id}/ledger/{entry}', [StaffController::class, 'deleteLedgerEntry']);
        // เงินที่ต้องจ่ายหน้างาน (ค่าผ่านด่าน/ค่าเข้าพื้นที่) — กดจ่ายแล้วลงสมุดบัญชีข้างบน
        Route::get('staff/schedules/{id}/fees', [StaffController::class, 'fees']);
        Route::post('staff/schedules/{id}/fees/{templateId}/pay', [StaffController::class, 'payFee']);

        // อัลบั้มรอบ — สตาฟอัปรูปทริปจากมือถือขึ้น R2 ทีละหลายรูป ลบได้เฉพาะรูปของตัวเอง
        Route::get('staff/schedules/{id}/photos', [StaffPhotoController::class, 'index']);
        Route::post('staff/schedules/{id}/photos', [StaffPhotoController::class, 'store'])
            ->middleware('throttle:60,1');
        Route::delete('staff/schedules/{id}/photos/{photoId}', [StaffPhotoController::class, 'destroy']);

        // ใบซื้อของก่อนออกทริป — ติ๊กของที่ซื้อแล้ว + ส่งรายงานพร้อมรูปให้แอดมิน
        Route::get('staff/schedules/{id}/shopping', [ShoppingListController::class, 'show']);
        Route::post('staff/schedules/{id}/shopping/items', [ShoppingListController::class, 'store']);
        Route::post('staff/schedules/{id}/shopping/items/{itemId}/bought', [ShoppingListController::class, 'mark']);
        Route::delete('staff/schedules/{id}/shopping/items/{itemId}', [ShoppingListController::class, 'destroy']);
        Route::post('staff/schedules/{id}/shopping/report', [ShoppingListController::class, 'submit'])
            ->middleware('throttle:20,1');

        // SOS emergency alerts
        Route::post('sos', [SosController::class, 'trigger']);
        Route::get('sos/active', [SosController::class, 'active']);
        Route::post('sos/{id}/resolve', [SosController::class, 'resolve']);
        // ตำแหน่งสดของคนกดตลอดที่เคสเปิด + รูปที่แนบตามมาทีหลัง (เจ้าของเคสเท่านั้น)
        Route::post('sos/{id}/location', [SosController::class, 'location'])
            ->whereNumber('id')->middleware('throttle:sos-location');
        Route::post('sos/{id}/photo', [SosController::class, 'photo'])->whereNumber('id');
        // สตาฟ/คนขับของรอบกด "รับเรื่อง — ฉันกำลังไปช่วย" (คนกดได้รับแจ้ง)
        Route::post('sos/{id}/acknowledge', [SosController::class, 'acknowledge'])->whereNumber('id');
        // เบอร์สำรองที่โทร/ส่ง SMS ได้เมื่อ SOS ในแอปส่งไม่ออก — แอปดึงเก็บไว้ล่วงหน้า
        Route::get('schedules/{id}/emergency-contacts', [SosController::class, 'emergencyContacts'])
            ->whereNumber('id');

        // การ์ด "วันเดินทาง" บนหน้าจอล็อก / Dynamic Island (Live Activity)
        Route::post('live-activities', [LiveActivityController::class, 'store']);
        Route::delete('live-activities', [LiveActivityController::class, 'destroy']);
        Route::get('bookings/{ref}/live-activity', [LiveActivityController::class, 'show']);

        // บัตรขึ้นรถใน Apple Wallet / Google Wallet — คืนลิงก์ให้แอปเปิดนอกแอป
        Route::post('bookings/{ref}/wallet-pass', [WalletPassController::class, 'link'])
            ->middleware('throttle:20,1');

        // ตำแหน่งสดของเพื่อนร่วมทริป — เปิด/ปิดเองได้ตลอด และเปิดได้เฉพาะช่วงทริป
        Route::get('schedules/{id}/live-location', [TripMemberLocationController::class, 'index'])
            ->middleware('throttle:120,1');
        Route::post('schedules/{id}/live-location', [TripMemberLocationController::class, 'store'])
            ->middleware('throttle:120,1');
        Route::delete('schedules/{id}/live-location', [TripMemberLocationController::class, 'destroy']);

        // Waitlist
        Route::get('waitlist', [WaitlistController::class, 'myEntries']);
        Route::get('schedules/{id}/waitlist/status', [WaitlistController::class, 'scheduleStatus']);
        Route::post('schedules/{id}/waitlist', [WaitlistController::class, 'join']);
        Route::delete('schedules/{id}/waitlist', [WaitlistController::class, 'leave']);

        // Group trip invite (host-pays-all) — "ชวนเพื่อนมาเป็นกลุ่ม"
        Route::get('group-plans/mine', [GroupPlanController::class, 'mine']);
        Route::post('schedules/{id}/group-plans', [GroupPlanController::class, 'store'])->middleware('throttle:seat-lock');
        Route::get('group-plans/{code}', [GroupPlanController::class, 'show']);
        Route::post('group-plans/{code}/join', [GroupPlanController::class, 'join']);
        Route::post('group-plans/{code}/claim-seat', [GroupPlanController::class, 'claimSeat'])->middleware('throttle:seat-lock');
        Route::post('group-plans/{code}/release-seat', [GroupPlanController::class, 'releaseSeat']);
        Route::post('group-plans/{code}/leave', [GroupPlanController::class, 'leave']);
        Route::post('group-plans/{code}/checkout', [GroupPlanController::class, 'checkout']);
        Route::delete('group-plans/{code}', [GroupPlanController::class, 'cancel']);

        // ทริปที่ถูกใจ (หัวใจ) ผูกกับบัญชี — กดหัวใจแล้วเปิดกระดิ่งแจ้งเตือนให้ด้วย
        Route::get('wishlist', [WishlistController::class, 'index']);
        Route::post('wishlist/merge', [WishlistController::class, 'merge'])->middleware('throttle:10,1');
        Route::post('trips/{slug}/wishlist', [WishlistController::class, 'store'])->middleware('throttle:60,1');
        Route::delete('trips/{slug}/wishlist', [WishlistController::class, 'destroy'])->middleware('throttle:60,1');

        // Trip price & availability alerts (per-trip bell)
        Route::get('trip-alerts', [TripAlertController::class, 'index']);
        Route::post('trips/{slug}/alerts', [TripAlertController::class, 'store']);
        Route::delete('trips/{slug}/alerts', [TripAlertController::class, 'destroy']);

        // กระเป๋า Coin (รางวัลรีวิว ใช้ลดค่าทริป)
        Route::get('coins', [CoinController::class, 'show']);

        // Loyalty program
        Route::get('loyalty/account', [LoyaltyController::class, 'account']);
        Route::get('loyalty/rewards', [LoyaltyController::class, 'rewards']);
        Route::post('loyalty/redeem', [LoyaltyController::class, 'redeem']);
        Route::get('loyalty/coupons', [LoyaltyController::class, 'myCoupons']);
        // โอนแต้มให้เพื่อน — lookup คุมเข้มเพราะใช้ไล่เดาว่าเบอร์ไหนเป็นสมาชิกได้
        Route::get('loyalty/transfers', [LoyaltyController::class, 'transfers']);
        Route::post('loyalty/transfers/lookup', [LoyaltyController::class, 'lookupRecipient'])->middleware('throttle:promotion');
        Route::post('loyalty/transfers', [LoyaltyController::class, 'transfer'])->middleware('throttle:promotion');

        // Referral program (invite friends → both earn loyalty points)
        Route::get('referral', [ReferralController::class, 'show']);

        // พาร์ทเนอร์ช่วยขาย — โค้ด/ลิงก์ ยอดคอม ประวัติโอน (บัญชีที่ทีมงานเปิดให้เท่านั้น)
        Route::get('partner', [PartnerController::class, 'show']);
        Route::get('partner/commissions', [PartnerController::class, 'commissions']);
        Route::get('partner/payouts', [PartnerController::class, 'payouts']);
        Route::put('partner/payout-account', [PartnerController::class, 'updatePayoutAccount']);
        Route::post('partner/documents', [PartnerController::class, 'submitDocuments'])->middleware('throttle:10,60');
        Route::get('partner/stats', [PartnerController::class, 'stats']);
        Route::post('partner/links', [PartnerController::class, 'createLink'])->middleware('throttle:30,1');
        Route::put('partner/links/{link}', [PartnerController::class, 'updateLink'])->whereNumber('link');
        Route::delete('partner/links/{link}', [PartnerController::class, 'archiveLink'])->whereNumber('link');
        Route::post('partner/share', [PartnerController::class, 'share'])->middleware('throttle:60,1');
        Route::get('partner/earnings', [PartnerController::class, 'earnings']);
        Route::get('partner/activity', [PartnerController::class, 'activity']);
        Route::get('partner/link-options', [PartnerController::class, 'linkOptions']);
        Route::get('partner/withdrawals', [PartnerController::class, 'withdrawals']);
        Route::post('partner/withdrawals', [PartnerController::class, 'requestWithdrawal'])->middleware('throttle:10,60');
        Route::post('partner/withdrawals/cancel', [PartnerController::class, 'cancelWithdrawal'])->middleware('throttle:10,60');
        Route::post('me/partner-application', [PartnerApplicationController::class, 'store'])->middleware('throttle:10,60');
        Route::post('me/partner-application/withdraw', [PartnerApplicationController::class, 'withdraw'])->middleware('throttle:10,60');

        // ครีเอเตอร์ "เล่าทริป" — สมัครเองได้ (เคยเดินทางแล้ว) ใช้แถวพาร์ทเนอร์ชนิด creator
        Route::get('me/creator', [CreatorController::class, 'show']);
        Route::post('me/creator', [CreatorController::class, 'join'])->middleware('throttle:promotion');
        Route::get('me/creator/posts', [CreatorController::class, 'posts']);

        // Smart notifications
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::delete('notifications', [NotificationController::class, 'destroyAll']);
        Route::post('notifications/push-token', [NotificationController::class, 'storePushToken']);
        Route::delete('notifications/push-token', [NotificationController::class, 'destroyPushToken']);
        Route::get('notifications/{id}', [NotificationController::class, 'show'])->whereNumber('id');
        Route::put('notifications/{id}/read', [NotificationController::class, 'markRead']);
        Route::put('notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::delete('notifications/{id}', [NotificationController::class, 'destroy']);

        // Driver app
        Route::prefix('driver')->group(function () {
            Route::get('me', [DriverController::class, 'me']);
            Route::get('schedules', [DriverController::class, 'schedules']);
            Route::get('schedules/{id}/manifest', [DriverController::class, 'scheduleManifest']);
            Route::post('schedules/{id}/pickup-points/{pointId}/complete', [DriverController::class, 'completePickup']);
            Route::post('schedules/{id}/depart', [DriverController::class, 'markDeparted']);

            // Pre-trip vehicle inspection (driver-only safety checklist)
            Route::get('schedules/{id}/inspection', [DriverController::class, 'inspection']);
            Route::post('schedules/{id}/inspection', [DriverController::class, 'storeInspection']);
            Route::post('check-in/lookup', [DriverController::class, 'lookupCheckIn']);
            Route::post('check-in', [DriverController::class, 'checkIn']);
            Route::post('check-in/undo', [DriverController::class, 'undoCheckIn']);

            // On-trip incident reports (accident / injury logged by staff)
            Route::get('schedules/{id}/incidents', [IncidentController::class, 'index']);
            Route::post('schedules/{id}/incidents', [IncidentController::class, 'store']);
            Route::post('incidents/{id}/resolve', [IncidentController::class, 'resolve']);
        });
    });

    // Payment webhook (no auth, verify signature)
    Route::post('payments/webhook', [PaymentController::class, 'webhook']);

    // Beam callback — คนละสเปกลายเซ็นกับอันบน (base64 + X-Beam-Signature) จึงแยก endpoint
    Route::post('payments/beam/webhook', BeamWebhookController::class);

    // ลิงก์ "เปิดใช้บัญชี" ที่ส่งเข้าเบอร์ลูกค้า หลังทีมงานเปิดใบจองแทนให้
    Route::get('account/claim/{token}', [AccountClaimController::class, 'preview'])->middleware('throttle:30,1');
    Route::post('account/claim/{token}', [AccountClaimController::class, 'activate'])->middleware('throttle:10,1');

    // Guest booking lookup: ยืนยันตัวตนด้วย booking_ref + เบอร์โทร (ไม่ต้องล็อกอิน)
    Route::post('bookings/guest-lookup', [VehicleTrackingController::class, 'guestLookup'])->middleware('throttle:20,1');
    // Guest booking lookup by name: ค้นด้วยชื่อ + เบอร์โทรเต็ม (ไม่เปิดเผย booking_ref)
    Route::post('bookings/guest-lookup-by-name', [VehicleTrackingController::class, 'guestLookupByName'])->middleware('throttle:10,1');

    // Live Share Link: ติดตามรถแบบสาธารณะผ่าน share token (ไม่ต้องล็อกอิน)
    Route::get('track/{token}', [VehicleTrackingController::class, 'sharedTracking'])->middleware('throttle:120,1');
    // หมุดกำหนดการสำหรับลิงก์ที่แชร์ให้ที่บ้าน (ไม่มีพิกัดสด — ดู controller)
    Route::get('track/{token}/progress', [TripProgressController::class, 'shared'])->middleware('throttle:120,1');

    // Public photo album: ดาวน์โหลดรูปประจำรอบผ่านลิงก์สาธารณะ (ไม่ต้องล็อกอิน)
    Route::get('album/{token}/photos', [PublicAlbumController::class, 'photos'])->middleware('throttle:120,1');

    // Customer Tracking is authenticated above; booking refs are not public lookup keys.

    // ระยะ/เวลาเดินทาง (public) — ถาม Google จึงต้องจำกัดอัตรา (throttle:maps) + แคช + เพดานโควตา
    Route::post('distance', [DistanceController::class, 'calculate'])->middleware('throttle:maps');
    Route::get('schedules/{id}/pickup-distances', [DistanceController::class, 'pickupDistances'])->middleware('throttle:maps');

    // Vehicle GPS Tracking — ส่งพิกัดได้เฉพาะทีมงานของรถคันนั้น อ่านตำแหน่งปัจจุบันเป็นสาธารณะ
    Route::prefix('tracking')->group(function () {
        Route::middleware(['auth:sanctum', 'role:driver|staff|operator|admin', 'throttle:vehicle-gps'])->group(function () {
            Route::post('update', [VehicleTrackingController::class, 'updateLocation']);
            Route::post('batch', [VehicleTrackingController::class, 'batchUpdateLocation']);
        });
        Route::get('current', [VehicleTrackingController::class, 'currentLocations']);
        Route::get('current/{vehicleId}', [VehicleTrackingController::class, 'currentLocation']);
        Route::get('history/{vehicleId}', [VehicleTrackingController::class, 'locationHistory'])
            ->middleware(['auth:sanctum', 'role:admin|operator']);
        // แอปรุ่นเก่ายังถามเส้นนี้ทุก ~25 วิต่อคน — ตอบว่างเสมอ ไม่เรียก Google
        // (รุ่นใหม่ใช้ schedules/{id}/eta แทน)
        Route::get('route', [DistanceController::class, 'route'])->middleware('throttle:maps');
        // ETA ร่วมที่คิดไว้แล้ว (อ่านแคช ไม่เรียก Google)
        Route::get('schedules/{scheduleId}/eta', [DistanceController::class, 'scheduleEta'])->middleware('throttle:120,1');
        Route::get('{vehicleId}/eta', [DistanceController::class, 'vehicleETA'])->middleware('throttle:maps');
        Route::get('{vehicleId}/eta/schedule/{scheduleId}', [DistanceController::class, 'vehicleETAToPickups'])->middleware('throttle:maps');
    });

    // Contacts
    Route::post('contacts', [ContactController::class, 'store'])->middleware('throttle:contact');

    // Analytics (public)
    Route::get('stats', [AnalyticsController::class, 'publicStats']);
    Route::get('app/version', [AppVersionController::class, 'show']);

    // Hero Slides (public)
    Route::get('hero-slides', [AdminController::class, 'publicHeroSlides']);

    // Gallery — ภาพประทับใจ (public)
    Route::get('gallery', [AdminController::class, 'publicGallery']);

    // Admin routes
    Route::middleware(['auth:sanctum', 'role:admin|operator'])->prefix('admin')->group(function () {
        // Dashboard
        Route::get('dashboard', [AdminController::class, 'dashboard']);

        // Trip posts moderation — ฟีดรูปหลังทริป (ดูทั้งหมด/ซ่อน/ลบ)
        Route::get('trip-posts', [TripPostController::class, 'adminIndex']);
        Route::post('trip-posts/{postId}/hide', [TripPostController::class, 'adminHide']);
        Route::post('trip-posts/{postId}/unhide', [TripPostController::class, 'adminUnhide']);
        Route::delete('trip-posts/{postId}', [TripPostController::class, 'adminDestroy']);
        Route::post('trip-posts/{postId}/feature', [TripPostController::class, 'adminFeature'])->whereNumber('postId');
        Route::delete('trip-posts/{postId}/feature', [TripPostController::class, 'adminUnfeature'])->whereNumber('postId');

        // วันหยุดราชการ (หน้าวันหยุดยาวของลูกค้า) — ส่วนใหญ่ดึงเองจากปฏิทิน Google
        Route::get('holidays', [AdminHolidayController::class, 'index']);
        Route::post('holidays', [AdminHolidayController::class, 'store']);
        Route::post('holidays/sync', [AdminHolidayController::class, 'sync'])->middleware('throttle:10,1');
        Route::put('holidays/{id}', [AdminHolidayController::class, 'update'])->whereNumber('id');
        Route::delete('holidays/{id}', [AdminHolidayController::class, 'destroy'])->whereNumber('id');

        // สถานที่ (ภูเขา/เกาะ/อุทยาน) — เนื้อหาที่อยู่ต่อได้แม้ทริปปิดขาย
        Route::get('places', [AdminPlaceController::class, 'index']);
        Route::post('places', [AdminPlaceController::class, 'store']);
        Route::post('places/reorder', [AdminPlaceController::class, 'reorder']);
        Route::get('places/{id}', [AdminPlaceController::class, 'show']);
        Route::put('places/{id}', [AdminPlaceController::class, 'update']);
        Route::delete('places/{id}', [AdminPlaceController::class, 'destroy']);

        // เนื้อหาหน้า "ข้อมูลก่อนไป" — แก้ข้อความบนหน้าเว็บโดยไม่ต้องแก้โค้ด
        Route::get('content', [AdminPageContentController::class, 'index']);
        Route::get('content/{key}', [AdminPageContentController::class, 'show']);
        Route::put('content/{key}', [AdminPageContentController::class, 'update']);
        Route::post('content/{key}/reset', [AdminPageContentController::class, 'reset']);

        // Group chat — list active conversations
        Route::get('chat/conversations', [ChatController::class, 'adminConversations']);

        // ศูนย์ช่วยเหลือ — กล่องข้อความรวมของทีมงาน
        Route::get('support/conversations', [SupportController::class, 'adminIndex']);
        Route::get('support/conversations/unread-count', [SupportController::class, 'adminUnreadTotal']);
        // งบค่าแปลแชทเดือนนี้ (ทุกแชท) — การ์ดบนหน้า /admin/support
        Route::get('support/translation-usage', [SupportController::class, 'adminTranslationUsage']);
        // งบน้องนำทาง (ผู้ช่วย AI) เดือนนี้ — การ์ดบนหน้า /admin/support
        Route::get('support/buddy-usage', [TravelBuddyController::class, 'adminUsage']);
        // โทรในแอปเดือนนี้: นาที ค่าใช้จ่าย สายที่ไม่ได้รับ รอบที่โทรเยอะ — การ์ดบน /admin/support
        Route::get('support/call-usage', [ChatCallController::class, 'adminUsage']);
        Route::get('support/conversations/{id}', [SupportController::class, 'adminShow']);
        Route::post('support/conversations/{id}/read', [SupportController::class, 'adminMarkRead']);
        Route::post('support/conversations/{id}/messages', [SupportController::class, 'adminReply'])->middleware('throttle:chat');
        Route::post('support/conversations/{id}/close', [SupportController::class, 'adminClose']);
        Route::post('support/conversations/{id}/reopen', [SupportController::class, 'adminReopen']);
        Route::post('support/conversations/{id}/translations', [SupportController::class, 'adminTranslations'])->middleware('throttle:chat-translate-batch');

        // Trips CRUD
        Route::get('trips', [AdminController::class, 'trips']);
        Route::get('trips/{id}', [AdminController::class, 'showTrip']);
        Route::post('trips', [AdminController::class, 'storeTrip']);
        Route::put('trips/{id}', [AdminController::class, 'updateTrip']);
        Route::post('trips/{id}/announce', [AdminController::class, 'announceTrip']);
        Route::patch('trips/bulk-update-field', [AdminController::class, 'bulkUpdateTripField']);
        Route::post('trips/meal-plan/guess', [AdminController::class, 'guessTripMealPlan']);
        Route::delete('trips/{id}', [AdminController::class, 'deleteTrip']);
        // เส้นทางเดิน (GPX) → โปรไฟล์ความชันบนหน้าทริป
        Route::post('trips/{id}/route-track', [AdminController::class, 'uploadTripRouteTrack']);
        Route::delete('trips/{id}/route-track', [AdminController::class, 'deleteTripRouteTrack']);

        // Blog articles CRUD + publishing
        Route::get('articles', [AdminArticleController::class, 'index']);
        Route::get('article-categories', [AdminArticleController::class, 'categories']);
        Route::post('article-categories', [AdminArticleController::class, 'storeCategory']);
        Route::put('article-categories/{id}', [AdminArticleController::class, 'updateCategory']);
        Route::delete('article-categories/{id}', [AdminArticleController::class, 'destroyCategory']);
        Route::get('article-tags', [AdminArticleController::class, 'tags']);
        Route::post('articles', [AdminArticleController::class, 'store']);
        Route::get('articles/{id}', [AdminArticleController::class, 'show']);
        Route::put('articles/{id}', [AdminArticleController::class, 'update']);
        Route::patch('articles/{id}/publish', [AdminArticleController::class, 'publish']);
        Route::delete('articles/{id}', [AdminArticleController::class, 'destroy']);

        // Schedules CRUD
        Route::get('schedules', [AdminController::class, 'schedules']);
        Route::post('schedules', [AdminController::class, 'storeSchedule']);
        Route::put('schedules/{id}', [AdminController::class, 'updateSchedule']);
        Route::patch('schedules/bulk-update', [AdminController::class, 'bulkUpdateSchedules']);
        Route::post('schedules/announce', [AdminController::class, 'announceSchedules']);
        Route::delete('schedules/{id}', [AdminController::class, 'deleteSchedule']);
        Route::post('schedules/move-bookings', [AdminController::class, 'moveBookings']);
        Route::get('schedules/{id}/staff', [AdminController::class, 'scheduleStaff']);
        Route::put('schedules/{id}/staff', [AdminController::class, 'syncScheduleStaff']);
        Route::post('schedules/{id}/staff/release', [AdminController::class, 'releaseScheduleStaff']);
        // "เตรียมรถและทีม" — รถ (เลือก/สร้างจากรถต้นแบบ) + คนขับ + สตาฟ บันทึกครั้งเดียว
        Route::get('schedules/{id}/crew', [AdminScheduleCrewController::class, 'show'])->whereNumber('id');
        Route::put('schedules/{id}/crew', [AdminScheduleCrewController::class, 'update'])->whereNumber('id');
        // ยกเลิกรอบเพราะเหตุสุดวิสัย → ลูกค้าเลือกรอบใหม่ของทริปเดิมได้เอง
        Route::get('schedules/{id}/force-majeure', [AdminForceMajeureController::class, 'show']);
        Route::post('schedules/{id}/force-majeure', [AdminForceMajeureController::class, 'store']);
        Route::post('schedules/{id}/force-majeure/revert', [AdminForceMajeureController::class, 'revert']);
        Route::get('force-majeure/bookings', [AdminForceMajeureController::class, 'bookings']);
        Route::post('force-majeure/holds/{holdId}/release', [AdminForceMajeureController::class, 'releaseHold'])->whereNumber('holdId');

        // ราคาทริป — ทริป/รอบ/ราคาของช่วงเวลาหนึ่งไว้ที่เดียวสำหรับทำสื่อโปรโมท
        Route::get('price-sheet', [AdminPriceSheetController::class, 'index']);

        // เรดาร์รอบเสี่ยงไม่ออก — รวมรอบที่คนยังไม่ครบขั้นต่ำไว้พร้อมปุ่มลงมือแก้
        Route::get('schedules/at-risk', [AdminAtRiskScheduleController::class, 'index']);
        Route::post('schedules/{id}/rally-nudge', [AdminAtRiskScheduleController::class, 'nudge']);
        Route::get('schedules/{id}/underfilled-sms', [AdminAtRiskScheduleController::class, 'underfilledSmsPreview']);
        Route::post('schedules/{id}/underfilled-sms', [AdminAtRiskScheduleController::class, 'sendUnderfilledSms']);
        // ออกเดินทางแม้คนไม่ครบ — ปลดข้อความการเดินทางที่ระงับไว้ (DELETE = ย้อน)
        Route::post('schedules/{id}/confirm-departure', [AdminAtRiskScheduleController::class, 'confirmDeparture']);
        Route::delete('schedules/{id}/confirm-departure', [AdminAtRiskScheduleController::class, 'revokeDepartureConfirmation']);
        // หลักฐานการแจ้งคนไม่ครบ 7 วันก่อนเดินทาง (อีเมล + แจ้งในแอป)
        Route::get('underfilled-emails', [AdminUnderfilledEmailController::class, 'index']);
        Route::get('underfilled-emails/{id}', [AdminUnderfilledEmailController::class, 'show'])->whereNumber('id');

        // Flexi-Price (Go Together) — ผู้จัดยื่นข้อเสนอส่วนต่างค่ารถให้รอบที่คนไม่ครบ
        Route::get('flexi-offers', [FlexiDepartureController::class, 'adminIndex']);
        Route::post('flexi-offers/{id}/cancel', [FlexiDepartureController::class, 'adminCancel']);
        Route::post('schedules/{id}/flexi-offer', [FlexiDepartureController::class, 'store']);

        // Schedule Pickup Points
        Route::get('schedules/{id}/pickup-points', [AdminController::class, 'pickupPoints']);
        Route::get('schedules/{id}/pickup-points/copy-sources', [AdminController::class, 'pickupCopySources']);
        Route::post('schedules/{id}/pickup-points/copy-from', [AdminController::class, 'copyPickupPointsFrom']);
        Route::post('schedules/{id}/pickup-points', [AdminController::class, 'storePickupPoint']);
        Route::post('schedules/{id}/pickup-points/sync-images', [AdminController::class, 'syncPickupImages']);
        Route::post('schedules/{id}/pickup-points/sync-times', [AdminController::class, 'syncPickupTimes']);
        Route::post('schedules/{id}/pickup-points/shift', [AdminPickupRushController::class, 'shift']);
        Route::get('pickup-rush', [AdminPickupRushController::class, 'show']);
        Route::post('schedules/{id}/pickup-points/{pointId}/meeting-guide/sync', [AdminController::class, 'syncPickupMeetingGuide']);
        Route::put('schedules/{id}/pickup-points/{pointId}', [AdminController::class, 'updatePickupPoint']);
        Route::delete('schedules/{id}/pickup-points/{pointId}', [AdminController::class, 'deletePickupPoint']);

        // ประเภทรถของรอบ (บัส/ตู้ คนละราคา) — ลูกค้าเลือกเองในหน้าจอง
        Route::get('schedules/{id}/vehicle-options', [AdminController::class, 'vehicleOptions']);
        Route::post('schedules/{id}/vehicle-options', [AdminController::class, 'storeVehicleOption']);
        Route::put('schedules/{id}/vehicle-options/{optionId}', [AdminController::class, 'updateVehicleOption']);
        Route::delete('schedules/{id}/vehicle-options/{optionId}', [AdminController::class, 'deleteVehicleOption']);
        // เส้นทางเดินรถที่แอดมินวาดเอง — override เส้นจาก Google ในหน้าลูกค้า
        Route::put('schedules/{id}/route', [AdminController::class, 'updateScheduleRoute']);

        // Schedule Itinerary (กำหนดการรอบเดินทาง) — แอดมิน/operator สร้าง/แก้/ลบ/จัดลำดับ
        Route::get('schedules/{id}/itinerary', [ScheduleItineraryController::class, 'adminIndex']);
        Route::get('lost-items', [LostItemController::class, 'adminIndex']);
        Route::post('schedules/{id}/itinerary', [ScheduleItineraryController::class, 'store']);
        Route::post('schedules/{id}/itinerary/reorder', [ScheduleItineraryController::class, 'reorder']);
        Route::put('schedules/{id}/itinerary/{itemId}', [ScheduleItineraryController::class, 'update']);
        Route::delete('schedules/{id}/itinerary/{itemId}', [ScheduleItineraryController::class, 'destroy']);

        // ใบซื้อของก่อนออกทริป — รายการประจำทริป + ใบของแต่ละรอบ + รายงานจากสตาฟ
        Route::get('shopping/rounds', [ShoppingListController::class, 'adminRounds']);
        Route::get('trips/{id}/shopping-template', [ShoppingListController::class, 'templateShow']);
        Route::put('trips/{id}/shopping-template', [ShoppingListController::class, 'templateUpdate']);
        Route::get('schedules/{id}/shopping', [ShoppingListController::class, 'adminShow']);
        Route::post('schedules/{id}/shopping/items', [ShoppingListController::class, 'adminStore']);
        Route::put('schedules/{id}/shopping/items/{itemId}', [ShoppingListController::class, 'adminUpdate']);
        Route::delete('schedules/{id}/shopping/items/{itemId}', [ShoppingListController::class, 'adminDestroy']);
        Route::post('schedules/{id}/shopping/resync', [ShoppingListController::class, 'adminResync']);
        Route::post('schedules/{id}/shopping/acknowledge', [ShoppingListController::class, 'adminAcknowledge']);
        Route::post('schedules/{id}/shopping/reopen', [ShoppingListController::class, 'adminReopen']);

        // ลิงก์เก็บข้อมูลลูกค้า (ก่อนการจอง) — ลูกค้าที่ทักมาทางแชทกรอกเอง
        Route::get('intake-links', [AdminIntakeController::class, 'links']);
        Route::get('intake-links/{id}/qr', [AdminIntakeController::class, 'linkQr']);
        Route::post('intake-links', [AdminIntakeController::class, 'storeLink']);
        Route::put('intake-links/{id}', [AdminIntakeController::class, 'updateLink']);
        Route::delete('intake-links/{id}', [AdminIntakeController::class, 'destroyLink']);
        Route::get('intakes/summary', [AdminIntakeController::class, 'summary']);
        Route::get('intakes', [AdminIntakeController::class, 'index']);
        Route::get('intakes/{id}', [AdminIntakeController::class, 'show']);
        Route::put('intakes/{id}', [AdminIntakeController::class, 'update']);
        Route::delete('intakes/{id}', [AdminIntakeController::class, 'destroy']);
        Route::delete('intakes/{id}/people/{personId}', [AdminIntakeController::class, 'destroyPerson']);

        // Bookings
        Route::get('bookings', [AdminController::class, 'bookings']);
        Route::post('bookings/manual', [AdminController::class, 'storeManualBooking']);
        Route::get('bookings/{ref}', [AdminController::class, 'showBooking']);
        Route::post('bookings/{ref}', [AdminController::class, 'updateBooking']);
        Route::put('bookings/{ref}/status', [AdminController::class, 'updateBookingStatus']);
        Route::post('bookings/{ref}/hold', [AdminController::class, 'updateBookingHold']);
        Route::delete('bookings/{ref}', [AdminController::class, 'deleteBooking']);
        Route::get('bookings/{ref}/refund-preview', [AdminController::class, 'refundPreview']);
        Route::post('bookings/{ref}/refund', [AdminController::class, 'processRefund']);
        // ติดตามการคืนเงินทีละขั้น — เปิดเรื่อง / เริ่มโอน / ตีกลับบัญชี (RefundService)
        Route::post('bookings/{ref}/refund/open', [AdminRefundController::class, 'open']);
        Route::post('bookings/{ref}/refund/processing', [AdminRefundController::class, 'processing']);
        Route::post('bookings/{ref}/refund/reject-account', [AdminRefundController::class, 'rejectAccount']);
        // ทริปไม่ออก — ยกเลิกทั้งรอบแล้วคืนเงินเต็มจำนวนทุกคน
        Route::get('schedules/{id}/cancel-refund', [AdminRefundController::class, 'schedulePreview']);
        Route::post('schedules/{id}/cancel-refund', [AdminRefundController::class, 'cancelSchedule']);
        // ชดเชยลูกค้าทั้งรอบ (รถมาช้า/รถเสีย) — บัตรแทนเงินสดหรือโค้ดส่วนลดเข้าบัญชี; แจกได้เฉพาะ admin|finance
        Route::get('schedules/{id}/compensations', [AdminCompensationController::class, 'index'])->whereNumber('id');
        Route::post('schedules/{id}/compensations', [AdminCompensationController::class, 'store'])->whereNumber('id')->middleware('role:admin|finance');
        Route::post('bookings/{ref}/transfer', [AdminController::class, 'transferBooking']);
        Route::get('bookings/{ref}/handovers', [AdminSeatHandoverController::class, 'index']);
        Route::post('bookings/{ref}/handovers', [AdminSeatHandoverController::class, 'store']);
        Route::delete('bookings/{ref}/handovers/{handoverId}', [AdminSeatHandoverController::class, 'destroy']);
        // ส่ง SMS ลิงก์เปิดใช้บัญชีให้ลูกค้าที่ทีมงานเปิดใบจองแทนให้
        Route::post('bookings/{ref}/claim-link', [AdminController::class, 'sendBookingClaimLink']);
        // ส่ง "ใบเดินทาง" ให้ลูกค้าทันที (ปกติ SendTripBriefsJob ส่งเองตอน D-2)
        Route::post('bookings/{ref}/trip-brief', [AdminController::class, 'sendTripBrief']);
        Route::post('bookings/{ref}/slip/approve', [AdminController::class, 'approveSlip']);
        Route::post('bookings/{ref}/slip/reject', [AdminController::class, 'rejectSlip']);
        Route::get('schedules/{id}/manifest', [AdminController::class, 'manifest']);

        // On-trip incident reports (accident / injury) — ops view + close case
        Route::get('incidents', [IncidentController::class, 'adminIndex']);
        Route::post('incidents/{id}/resolve', [IncidentController::class, 'resolve']);

        // ศูนย์เฝ้าระวัง SOS — ทีมงานออฟฟิศเห็นทุกเคสจากส่วนกลาง
        Route::get('sos', [AdminSosController::class, 'index']);
        Route::get('sos/active-count', [AdminSosController::class, 'activeCount']);
        Route::post('sos/{id}/acknowledge', [AdminSosController::class, 'acknowledge'])->whereNumber('id');
        Route::post('sos/{id}/resolve', [AdminSosController::class, 'resolve'])->whereNumber('id');

        // "สิ่งที่รอคุณ" — รวมงานค้างจากทุกหน้าไว้ที่เดียว
        Route::get('action-queue', [AdminActionQueueController::class, 'index']);

        // แจ้งเตือน/ประกาศถึงลูกค้าที่ทีมงานเขียนเอง + ประวัติการส่ง
        Route::get('broadcasts', [AdminBroadcastController::class, 'index']);
        Route::get('broadcasts/audiences', [AdminBroadcastController::class, 'audiences']);
        Route::post('broadcasts', [AdminBroadcastController::class, 'store'])->middleware('throttle:20,1');

        // คะแนนรีวิวทีมงานจากลูกค้า (ภาพรวมทั้งทีม)
        Route::get('staff-reviews', [AdminStaffReviewController::class, 'index']);

        // ใบรวมอุปกรณ์เช่าที่ต้องเตรียมต่อรอบเดินทาง
        Route::get('rentals/schedules', [AdminRentalController::class, 'schedules']);
        Route::get('rentals/schedules/{id}', [AdminRentalController::class, 'show'])->whereNumber('id');
        Route::get('rentals/schedules/{id}/pdf', [AdminRentalController::class, 'pdf'])->whereNumber('id');
        // ของที่ลูกค้าสั่งเช่าเพิ่มเองในแอปหลังจอง — จ่ายแล้ว/รอจ่าย/ถูกยกเลิก
        Route::get('rentals/orders', [AdminRentalController::class, 'orders']);

        // รถรับส่ง (โรงแรม/สถานที่ และสนามบิน) — ตั้งบริการ แล้วจัดรถให้งานที่จ่ายแล้ว
        Route::get('transfer-services', [AdminTransferController::class, 'services']);
        Route::post('transfer-services', [AdminTransferController::class, 'storeService']);
        Route::put('transfer-services/{service}', [AdminTransferController::class, 'updateService'])->whereNumber('service');
        Route::delete('transfer-services/{service}', [AdminTransferController::class, 'destroyService'])->whereNumber('service');
        Route::get('transfers/options', [AdminTransferController::class, 'options']);
        Route::get('transfers/summary', [AdminTransferController::class, 'summary']);
        Route::get('transfers', [AdminTransferController::class, 'bookings']);
        Route::put('transfers/{transfer}', [AdminTransferController::class, 'update'])->whereNumber('transfer');
        Route::post('transfers/{transfer}/assign', [AdminTransferController::class, 'assign'])->whereNumber('transfer');
        Route::post('transfers/{transfer}/complete', [AdminTransferController::class, 'complete'])->whereNumber('transfer');
        Route::post('transfers/{transfer}/cancel', [AdminTransferController::class, 'cancel'])->whereNumber('transfer');
        // เหมารถตู้รายวัน — แพ็กเกจ + คำขอ (ตัวเลือกรถ/คนขับใช้ transfers/options)
        Route::get('van-hire-packages', [AdminVanHireController::class, 'packages']);
        Route::post('van-hire-packages', [AdminVanHireController::class, 'storePackage']);
        Route::put('van-hire-packages/{package}', [AdminVanHireController::class, 'updatePackage'])->whereNumber('package');
        Route::delete('van-hire-packages/{package}', [AdminVanHireController::class, 'destroyPackage'])->whereNumber('package');
        Route::get('van-hires/summary', [AdminVanHireController::class, 'summary']);
        Route::get('van-hires', [AdminVanHireController::class, 'index']);
        Route::get('van-hires/{vanHire}', [AdminVanHireController::class, 'show'])->whereNumber('vanHire');
        Route::put('van-hires/{vanHire}', [AdminVanHireController::class, 'update'])->whereNumber('vanHire');
        Route::delete('van-hires/{vanHire}', [AdminVanHireController::class, 'destroy'])->whereNumber('vanHire')->middleware('role:admin');
        Route::post('van-hires/{vanHire}/{action}', [AdminVanHireController::class, 'action'])->whereNumber('vanHire')
            ->whereIn('action', ['accept', 'decline', 'approve-slip', 'reject-slip', 'assign', 'complete', 'cancel', 'refunded']);

        // แบบฟอร์มขออนุญาตของอุทยาน — เติมข้อมูลผู้เดินทางลง PDF ต่อคน
        Route::get('permit-forms', [AdminPermitFormController::class, 'index']);
        Route::post('permit-forms', [AdminPermitFormController::class, 'store']);
        Route::put('permit-forms/{id}', [AdminPermitFormController::class, 'update'])->whereNumber('id');
        Route::delete('permit-forms/{id}', [AdminPermitFormController::class, 'destroy'])->whereNumber('id');
        Route::get('permit-forms/{id}/pages/{page}', [AdminPermitFormController::class, 'page'])->whereNumber(['id', 'page']);
        Route::post('permit-forms/{id}/preview', [AdminPermitFormController::class, 'preview'])->whereNumber('id');
        Route::get('schedules/{id}/permit-forms', [AdminPermitFormController::class, 'schedule'])->whereNumber('id');
        Route::get('bookings/{ref}/permit-form', [AdminPermitFormController::class, 'booking']);
        Route::delete('bookings/{ref}/passengers/{passengerId}/permit-signature', [AdminPermitFormController::class, 'clearSignature'])->whereNumber('passengerId');
        Route::get('bookings/{ref}/permit-signatures', [AdminPermitFormController::class, 'bookingSignatures']);
        Route::post('bookings/{ref}/permit-reminder', [AdminPermitFormController::class, 'remindBooking'])->middleware('throttle:30,1');
        // ทั้งรอบ: สรุปในห้องแชท + push ถึงทุกใบที่ยังมีคนไม่เซ็น
        Route::post('schedules/{id}/permit-reminder', [AdminPermitFormController::class, 'remindSchedule'])
            ->whereNumber('id')->middleware('throttle:10,1');
        // แบบฟอร์มของสตาฟประจำรอบ ดู StaffPermitService
        Route::post('schedules/{id}/staff/{userId}/permit-reminder', [AdminPermitFormController::class, 'remindStaff'])
            ->whereNumber(['id', 'userId'])->middleware('throttle:30,1');
        Route::delete('schedules/{id}/staff/{userId}/permit-signature', [AdminPermitFormController::class, 'clearStaffSignature'])
            ->whereNumber(['id', 'userId']);

        // ตั้งค่าระบบทั่วไป (เกณฑ์ที่นั่ง/ช่วงเวลางดรบกวน/ข้อมูลติดต่อ)
        Route::get('settings/site', [AdminSettingsController::class, 'show']);
        Route::put('settings/site', [AdminSettingsController::class, 'update']);
        Route::get('settings/daily-picks', [AdminSettingsController::class, 'dailyPicks']);

        // ภาพรวมการผ่อนชำระ — ใครจ่ายไปกี่งวด เหลือเท่าไหร่ พร้อมสลิปรายงวด
        Route::get('installments', [AdminInstallmentController::class, 'index']);
        Route::get('installments/{ref}', [AdminInstallmentController::class, 'show']);

        // จ่ายครบก่อนขึ้นรถ — ใบที่ยังค้าง คำขอจากสตาฟ อนุญาตรายใบ เงินที่รับหน้างาน
        Route::get('boarding-payments', [AdminBoardingPaymentController::class, 'index']);
        Route::get('boarding-payments/summary', [AdminBoardingPaymentController::class, 'summary']);
        Route::get('boarding-payments/{ref}', [AdminBoardingPaymentController::class, 'show']);
        Route::post('bookings/{ref}/boarding-allowance', [AdminBoardingPaymentController::class, 'decide']);
        Route::delete('bookings/{ref}/boarding-allowance', [AdminBoardingPaymentController::class, 'revoke']);

        // Outstanding payments — ติดตาม/ส่งลิงก์ชำระเงินให้ลูกค้าที่ยังค้างจ่าย
        Route::get('payments/outstanding', [AdminPaymentController::class, 'outstanding']);
        Route::post('payments/send-links', [AdminPaymentController::class, 'sendLinksBulk']);
        Route::post('payments/{ref}/send-link', [AdminPaymentController::class, 'sendLink']);
        // QR ให้ลูกค้าสแกนจ่ายตอนทีมงานเปิดการจองแทน (ลูกค้าไม่ได้อยู่ในแอป)
        Route::post('payments/{ref}/qr', [AdminPaymentController::class, 'qr'])->middleware('throttle:payment');

        // คำขอเหมาทริป — เสนอราคา ปิดคำขอ เปิดรอบเหมา ผูกการจอง
        Route::get('charter-requests', [AdminCharterRequestController::class, 'index']);
        Route::get('charter-requests/{charter}', [AdminCharterRequestController::class, 'show'])->whereNumber('charter');
        Route::post('charter-requests/{charter}/quote', [AdminCharterRequestController::class, 'quote'])->whereNumber('charter');
        Route::post('charter-requests/{charter}/reject', [AdminCharterRequestController::class, 'reject'])->whereNumber('charter');
        Route::put('charter-requests/{charter}/note', [AdminCharterRequestController::class, 'note'])->whereNumber('charter');
        Route::post('charter-requests/{charter}/schedule', [AdminCharterRequestController::class, 'createSchedule'])->whereNumber('charter');
        Route::post('charter-requests/{charter}/link-booking', [AdminCharterRequestController::class, 'linkBooking'])->whereNumber('charter');

        // ใบสมัครสตาฟฟรีแลนซ์ — อนุมัติแล้วบัญชีได้สิทธิ์ staff
        Route::get('staff-applications', [AdminStaffApplicationController::class, 'index']);
        Route::get('staff-applications/summary', [AdminStaffApplicationController::class, 'summary']);
        Route::get('staff-applications/{application}', [AdminStaffApplicationController::class, 'show'])->whereNumber('application');
        Route::post('staff-applications/{application}/approve', [AdminStaffApplicationController::class, 'approve'])->whereNumber('application');
        Route::post('staff-applications/{application}/request-info', [AdminStaffApplicationController::class, 'requestInfo'])->whereNumber('application');
        Route::post('staff-applications/{application}/reject', [AdminStaffApplicationController::class, 'reject'])->whereNumber('application');
        Route::put('staff-applications/{application}/note', [AdminStaffApplicationController::class, 'note'])->whereNumber('application');
        // กระดานงานสตาฟ — เปิดรับคนต่อรอบ/ตำแหน่ง และยืนยันคนที่ขอรับงาน
        Route::get('staff-jobs', [AdminStaffJobController::class, 'index']);
        Route::get('staff-jobs/summary', [AdminStaffJobController::class, 'summary']);
        Route::get('staff-jobs/schedules', [AdminStaffJobController::class, 'schedules']);
        Route::get('staff-jobs/{opening}', [AdminStaffJobController::class, 'show'])->whereNumber('opening');
        Route::post('schedules/{schedule}/staff-jobs', [AdminStaffJobController::class, 'store'])->whereNumber('schedule');
        Route::put('staff-jobs/{opening}', [AdminStaffJobController::class, 'update'])->whereNumber('opening');
        Route::post('staff-jobs/{opening}/close', [AdminStaffJobController::class, 'close'])->whereNumber('opening');
        Route::post('staff-jobs/{opening}/reopen', [AdminStaffJobController::class, 'reopen'])->whereNumber('opening');
        Route::post('staff-job-requests/{jobRequest}/confirm', [AdminStaffJobController::class, 'confirm'])->whereNumber('jobRequest');
        Route::post('staff-job-requests/{jobRequest}/decline', [AdminStaffJobController::class, 'decline'])->whereNumber('jobRequest');
        // ทีมสตาฟ: ขาประจำ ใบเตือน บันทึกไม่มา คำขอไปไม่ได้
        Route::get('staff-team', [AdminStaffTeamController::class, 'index']);
        Route::get('staff-team/{user}', [AdminStaffTeamController::class, 'show'])->whereNumber('user');
        Route::put('staff-team/{user}/trust', [AdminStaffTeamController::class, 'trust'])->whereNumber('user');
        Route::post('staff-team/{user}/no-show', [AdminStaffTeamController::class, 'noShow'])->whereNumber('user');
        Route::post('staff-strikes/{strike}/revoke', [AdminStaffTeamController::class, 'revokeStrike'])->whereNumber('strike');
        Route::get('staff-drop-requests', [AdminStaffTeamController::class, 'dropRequests']);
        Route::post('staff-drop-requests/{assignment}/release', [AdminStaffTeamController::class, 'releaseDrop'])->whereNumber('assignment');
        Route::post('staff-drop-requests/{assignment}/keep', [AdminStaffTeamController::class, 'keepDrop'])->whereNumber('assignment');
        // ค่าตอบแทนสตาฟ — ดูได้ admin/operator; อนุมัติ แก้ยอด ตัด และโอน ต้อง admin|finance
        Route::get('staff-pay', [AdminStaffPayController::class, 'index']);
        Route::get('staff-pay/summary', [AdminStaffPayController::class, 'summary']);
        Route::get('staff-pay/payees/{user}', [AdminStaffPayController::class, 'payee'])->whereNumber('user')->middleware('role:admin|finance');
        Route::get('staff-payouts/{payout}/certificate', [AdminStaffPayController::class, 'certificate'])->whereNumber('payout');
        Route::middleware('role:admin|finance')->group(function () {
            Route::post('staff-earnings/approve', [AdminStaffPayController::class, 'approve']);
            Route::put('staff-earnings/{earning}', [AdminStaffPayController::class, 'adjust'])->whereNumber('earning');
            Route::post('staff-earnings/{earning}/void', [AdminStaffPayController::class, 'void'])->whereNumber('earning');
            Route::post('staff-earnings/{earning}/restore', [AdminStaffPayController::class, 'restore'])->whereNumber('earning');
            Route::post('staff-pay/payees/{user}/payouts', [AdminStaffPayController::class, 'payout'])->whereNumber('user');
            Route::put('staff-team/{user}/paid-outside', [AdminStaffPayController::class, 'paidOutside'])->whereNumber('user');
        });

        // บัตรของขวัญ — ตรวจสลิป ปรับยอด ยกเลิก ออกบัตรชดเชย
        Route::get('gift-vouchers', [AdminGiftVoucherController::class, 'index']);
        Route::post('gift-vouchers', [AdminGiftVoucherController::class, 'store']);
        Route::get('gift-vouchers/{voucher}', [AdminGiftVoucherController::class, 'show'])->whereNumber('voucher');
        Route::post('gift-vouchers/{voucher}/approve', [AdminGiftVoucherController::class, 'approve'])->whereNumber('voucher');
        Route::post('gift-vouchers/{voucher}/reject', [AdminGiftVoucherController::class, 'reject'])->whereNumber('voucher');
        Route::post('gift-vouchers/{voucher}/adjust', [AdminGiftVoucherController::class, 'adjust'])->whereNumber('voucher');
        Route::post('gift-vouchers/{voucher}/cancel', [AdminGiftVoucherController::class, 'cancel'])->whereNumber('voucher');

        // พาร์ทเนอร์ช่วยขาย — เปิดบัญชี ตั้งอัตรา ผูกใบจอง ตัดคอม
        Route::get('partners', [AdminPartnerController::class, 'index']);
        Route::get('partners/candidates', [AdminPartnerController::class, 'candidates']);
        Route::post('partners', [AdminPartnerController::class, 'store']);
        Route::get('partners/{partner}', [AdminPartnerController::class, 'show'])->whereNumber('partner');
        Route::put('partners/{partner}', [AdminPartnerController::class, 'update'])->whereNumber('partner');
        Route::get('partners/{partner}/stats', [AdminPartnerController::class, 'stats'])->whereNumber('partner');
        Route::get('partner-applications', [AdminPartnerApplicationController::class, 'index']);
        Route::get('partner-applications/summary', [AdminPartnerApplicationController::class, 'summary']);
        Route::get('partner-applications/{application}', [AdminPartnerApplicationController::class, 'show'])->whereNumber('application');
        Route::post('partner-applications/{application}/approve', [AdminPartnerApplicationController::class, 'approve'])->whereNumber('application');
        Route::post('partner-applications/{application}/request-info', [AdminPartnerApplicationController::class, 'requestInfo'])->whereNumber('application');
        Route::post('partner-applications/{application}/reject', [AdminPartnerApplicationController::class, 'reject'])->whereNumber('application');
        Route::put('partner-applications/{application}/note', [AdminPartnerApplicationController::class, 'note'])->whereNumber('application');
        Route::post('partner-commissions/{commission}/void', [AdminPartnerController::class, 'voidCommission'])->whereNumber('commission');
        Route::post('partner-commissions/{commission}/clear-flag', [AdminPartnerController::class, 'clearFlag'])->whereNumber('commission');
        Route::put('bookings/{ref}/partner', [AdminPartnerController::class, 'assignBooking']);
        // การโอนเงินจริง — operator ต้องมีบทบาท finance ด้วย (กติกาเดียวกับหน้างบ)
        Route::post('partners/{partner}/payouts', [AdminPartnerController::class, 'payout'])
            ->whereNumber('partner')->middleware('role:admin|finance');
        // Creator Partner: ค่าคลิกคุณภาพ — ดูได้ทั้งทีม แก้ตัวเลข/ตัดสินรายได้ = admin|finance
        Route::get('partner-rewards', [AdminPartnerRewardController::class, 'overview']);
        Route::get('partner-rewards/events', [AdminPartnerRewardController::class, 'events']);
        Route::middleware('role:admin|finance')->group(function () {
            Route::put('partner-rewards/settings', [AdminPartnerRewardController::class, 'updateSettings']);
            Route::post('partner-withdrawals/{withdrawal}/reject', [AdminPartnerController::class, 'rejectWithdrawal'])->whereNumber('withdrawal');
            Route::post('partner-rewards/events/{event}/clear', [AdminPartnerRewardController::class, 'clear'])->whereNumber('event');
            Route::post('partner-rewards/events/{event}/reject', [AdminPartnerRewardController::class, 'reject'])->whereNumber('event');
            // เฟส 3: ตัดสินทีละหลายรายการ, แคมเปญ, ส่งออก CSV (มีเลขบัญชี)
            Route::post('partner-rewards/events/bulk', [AdminPartnerOpsController::class, 'bulk']);
            Route::post('partner-campaigns', [AdminPartnerCampaignController::class, 'store']);
            Route::put('partner-campaigns/{campaign}', [AdminPartnerCampaignController::class, 'update'])->whereNumber('campaign');
            Route::post('partner-campaigns/{campaign}/status', [AdminPartnerCampaignController::class, 'status'])->whereNumber('campaign');
            Route::delete('partner-campaigns/{campaign}', [AdminPartnerCampaignController::class, 'destroy'])->whereNumber('campaign');
            Route::get('partner-export', [AdminPartnerOpsController::class, 'export']);
        });
        // เฟส 3: คิวตรวจรวม / แคมเปญ / ภาพรวม — ดูได้ทั้งทีม
        Route::get('partner-review', [AdminPartnerOpsController::class, 'review']);
        Route::get('partner-campaigns', [AdminPartnerCampaignController::class, 'index']);
        Route::get('partner-analytics', [AdminPartnerOpsController::class, 'analytics']);

        // ที่พักชุมชน — ที่พัก ห้อง กิจกรรม ปฏิทิน ใบจอง จ่ายเจ้าของ
        Route::get('stays', [AdminStayController::class, 'index']);
        Route::post('stays', [AdminStayController::class, 'store']);
        Route::get('stays/{id}', [AdminStayController::class, 'show'])->whereNumber('id');
        Route::put('stays/{id}', [AdminStayController::class, 'update'])->whereNumber('id');
        Route::delete('stays/{id}', [AdminStayController::class, 'destroy'])->whereNumber('id');
        Route::post('stays/{id}/host-token', [AdminStayController::class, 'regenerateHostToken'])->whereNumber('id');
        Route::post('stays/{id}/rooms', [AdminStayController::class, 'storeRoom'])->whereNumber('id');
        // ผังห้องจากมุมสูง — บันทึกทั้งผังในครั้งเดียว (StayRoomMapService::saveMap)
        Route::put('stays/{id}/room-map', [AdminStayController::class, 'saveRoomMap'])->whereNumber('id');
        Route::put('stay-rooms/{room}', [AdminStayController::class, 'updateRoom'])->whereNumber('room');
        Route::delete('stay-rooms/{room}', [AdminStayController::class, 'destroyRoom'])->whereNumber('room');
        Route::post('stays/{id}/experiences', [AdminStayController::class, 'storeExperience'])->whereNumber('id');
        Route::put('stay-experiences/{experience}', [AdminStayController::class, 'updateExperience'])->whereNumber('experience');
        Route::delete('stay-experiences/{experience}', [AdminStayController::class, 'destroyExperience'])->whereNumber('experience');
        Route::get('stays/{id}/calendar', [AdminStayController::class, 'calendar'])->whereNumber('id');
        Route::post('stays/{id}/nights', [AdminStayController::class, 'setNights'])->whereNumber('id');
        Route::get('stays/{id}/payouts', [AdminStayController::class, 'payouts'])->whereNumber('id');
        // การโอนเงินจริง — กติกาเดียวกับการจ่ายพาร์ทเนอร์
        Route::post('stays/{id}/payouts', [AdminStayController::class, 'payout'])
            ->whereNumber('id')->middleware('role:admin|finance');
        Route::post('stay-reviews/{review}/toggle', [AdminStayController::class, 'toggleReview'])->whereNumber('review');
        Route::get('stay-bookings', [AdminStayController::class, 'bookings']);
        Route::get('stay-bookings/summary', [AdminStayController::class, 'summary']);
        Route::get('stay-threads', [AdminStayController::class, 'threads']);
        Route::get('stay-threads/{thread}', [AdminStayController::class, 'thread'])->whereNumber('thread');
        Route::post('stay-threads/{thread}/messages', [AdminStayController::class, 'threadReply'])->whereNumber('thread')->middleware('throttle:chat');
        Route::get('stay-bookings/{ref}', [AdminStayController::class, 'showBooking']);
        Route::get('stay-bookings/{ref}/room-options', [AdminStayController::class, 'roomOptions']);
        Route::put('stay-bookings/{ref}/note', [AdminStayController::class, 'bookingNote']);
        // ลบประวัติใบจองถาวร — แอดมินเท่านั้น (ใบที่ยังไม่จบต้องยกเลิกก่อน)
        Route::delete('stay-bookings/{ref}', [AdminStayController::class, 'destroyBooking'])->middleware('role:admin');
        Route::post('stay-bookings/{ref}/{action}', [AdminStayController::class, 'bookingAction'])
            ->whereIn('action', ['approve', 'decline', 'confirm-payment', 'reject-slip', 'cancel', 'refunded', 'move-rooms']);
        Route::get('payments/{ref}/qr/{payment}', [AdminPaymentController::class, 'qrStatus']);

        // Drivers (ทะเบียนคนขับ)
        Route::get('drivers', [AdminController::class, 'drivers']);
        Route::post('drivers', [AdminController::class, 'storeDriver']);
        Route::put('drivers/{id}', [AdminController::class, 'updateDriver']);
        Route::delete('drivers/{id}', [AdminController::class, 'deleteDriver']);
        // รูปใบขับขี่เก็บบนดิสก์ส่วนตัว จึงอัปโหลดผ่าน endpoint ของตัวเอง ไม่ผ่านคลังมีเดีย
        Route::post('drivers/{id}/license-photo', [AdminController::class, 'uploadDriverLicensePhoto']);
        Route::delete('drivers/{id}/license-photo', [AdminController::class, 'deleteDriverLicensePhoto']);

        // Vehicles CRUD
        Route::get('vehicles', [AdminController::class, 'vehicles']);
        Route::post('vehicles', [AdminController::class, 'storeVehicle']);
        Route::post('vehicles/bulk-delete', [AdminController::class, 'bulkDeleteVehicles']);
        Route::put('vehicles/{id}', [AdminController::class, 'updateVehicle']);
        Route::delete('vehicles/{id}', [AdminController::class, 'deleteVehicle']);
        Route::put('vehicles/{id}/driver-pin', [AdminController::class, 'setVehicleDriverPin']);
        Route::delete('vehicles/{id}/driver-pin', [AdminController::class, 'clearVehicleDriverPin']);
        Route::post('vehicles/{id}/login-qr', [AdminController::class, 'createVehicleDriverLoginQr']);

        // Vehicle Pickup Points
        Route::get('vehicles/{id}/pickup-points', [AdminController::class, 'vehiclePickupPoints']);
        Route::post('vehicles/{id}/pickup-points', [AdminController::class, 'storeVehiclePickupPoint']);
        Route::put('vehicles/{id}/pickup-points/{pointId}', [AdminController::class, 'updateVehiclePickupPoint']);
        Route::delete('vehicles/{id}/pickup-points/{pointId}', [AdminController::class, 'deleteVehiclePickupPoint']);

        // Users management
        Route::get('users', [AdminController::class, 'users']);
        Route::get('staff/users', [AdminController::class, 'staffUsers']);
        Route::get('staff/roster', [AdminController::class, 'staffRoster']);
        Route::post('users', [AdminController::class, 'storeUser']);
        Route::put('users/{id}', [AdminController::class, 'updateUser']);
        Route::delete('users/{id}', [AdminController::class, 'deleteUser']);

        // Trip & schedule photos (Cloudflare R2)
        Route::get('trips/{id}/photos', [PhotoController::class, 'tripIndex']);
        Route::post('trips/{id}/photos', [PhotoController::class, 'tripUpload']);
        Route::post('trips/{id}/photos/reorder', [PhotoController::class, 'tripReorder']);
        Route::delete('trips/{id}/photos/{photoId}', [PhotoController::class, 'tripDestroy']);

        Route::get('schedules/{id}/photos', [PhotoController::class, 'scheduleIndex']);
        Route::post('schedules/{id}/photos', [PhotoController::class, 'scheduleUpload']);
        Route::post('schedules/{id}/photos/apply', [PhotoController::class, 'scheduleApply']);
        Route::post('schedules/{id}/photos/reorder', [PhotoController::class, 'scheduleReorder']);
        Route::delete('schedules/{id}/photos', [PhotoController::class, 'scheduleDestroyAll']);
        Route::delete('schedules/{id}/photos/{photoId}', [PhotoController::class, 'scheduleDestroy'])
            ->whereNumber('photoId');

        // Public album share link (anyone with the link can download — no login)
        Route::get('schedules/{id}/photos/share', [PhotoController::class, 'scheduleShareShow']);
        Route::post('schedules/{id}/photos/share', [PhotoController::class, 'scheduleShareStore']);
        Route::delete('schedules/{id}/photos/share', [PhotoController::class, 'scheduleShareDestroy']);

        // ตัวเลือกหน้าตาเหรียญพิชิต (ไอคอน/สี) สำหรับฟอร์มแก้ทริป
        Route::get('medal-options', [MedalController::class, 'designOptions']);

        // Upload
        Route::post('upload-image', [AdminController::class, 'uploadMedia']);
        // Direct-to-R2 path for large files — see AdminController::presignMedia().
        Route::post('media/presign', [AdminController::class, 'presignMedia']);
        Route::post('media/confirm', [AdminController::class, 'confirmMedia']);
        Route::post('pickup-points/image', [AdminController::class, 'uploadPickupPointImage']);
        Route::get('pickup-points/images', [AdminController::class, 'pickupPointImages']);
        Route::get('must-know/images', [AdminController::class, 'mustKnowImages']);
        Route::get('media', [AdminController::class, 'listMedia']);
        Route::delete('media', [AdminController::class, 'deleteMedia']);

        // Calendar
        Route::get('calendar/schedules', [AdminExtendedController::class, 'calendarSchedules']);
        Route::get('calendar/schedules/{id}/payments', [AdminExtendedController::class, 'schedulePayments'])->whereNumber('id');
        // รายชื่อ + รูปบัตรประชาชนหน้า/หลังของคนทำ Border Pass ทั้งรอบ — ใช้ยื่นด่าน
        Route::get('calendar/schedules/{id}/border-pass', [AdminExtendedController::class, 'borderPassList'])->whereNumber('id');
        // ทีมงานยื่นทำ Border Pass แล้ว = ล็อกลูกค้าเปลี่ยนเอกสารเอง + ค่าทำไม่คืน
        Route::post('calendar/schedules/{id}/border-pass/submitted', [AdminExtendedController::class, 'markBorderPassSubmitted'])->whereNumber('id');
        // เรียกเก็บค่าทำ Border Pass ย้อนหลังเข้ายอดจอง (เป็นยอดเพิ่มเติมให้ลูกค้าจ่ายในแอป)
        Route::post('bookings/{ref}/border-pass-fee', [AdminExtendedController::class, 'chargeBorderPassFee']);
        // เอกสารทั้งรอบ: แบบฟอร์มอุทยาน (ใครยังไม่เซ็น + ลิงก์) + ไฟล์ที่ลูกค้าแนบ, ZIP ทั้งรอบ/รายคน
        Route::get('calendar/schedules/{id}/documents', [AdminExtendedController::class, 'scheduleDocuments'])->whereNumber('id');
        Route::get('calendar/schedules/{id}/documents/download', [AdminExtendedController::class, 'downloadScheduleDocuments'])
            ->whereNumber('id')->middleware('throttle:30,1');
        // data.json ให้สคริปต์ Playwright กรอกฟอร์มออนไลน์ — ZIP โฟลเดอร์ละคน (?fields= ช่องที่ติ๊ก, ?format=json ได้ JSON ล้วน)
        Route::get('form-fill/options', [AdminExtendedController::class, 'formFillOptions']);
        Route::get('calendar/schedules/{id}/form-fill', [AdminExtendedController::class, 'formFillExport'])
            ->whereNumber('id')->middleware('throttle:30,1');

        // Inline edit of a manifest passenger (e.g. backfill birth date)
        Route::patch('passengers/{id}', [AdminExtendedController::class, 'updatePassenger'])->whereNumber('id');

        // Birth-date follow-up — upcoming bookings missing DOB + ready links to send
        Route::get('birthdate-followup', [AdminExtendedController::class, 'birthdateFollowup']);

        // Passport follow-up — ทริปต่างประเทศที่ยังขาดเอกสารเดินทาง + ลิงก์ให้ลูกค้ากรอกเอง
        Route::get('passport-followup', [AdminExtendedController::class, 'passportFollowup']);

        // เตรียมบิน — ตั๋ว เอกสาร ความพร้อมรายคน เที่ยวบิน ที่พัก/ประกัน ของรอบที่ต้องใช้เอกสารเดินทาง
        Route::get('travel-prep', [AdminTravelPrepController::class, 'index']);
        Route::prefix('schedules/{id}')->whereNumber('id')->group(function () {
            Route::get('travel-prep', [AdminTravelPrepController::class, 'show']);
            Route::post('travel-files', [AdminTravelPrepController::class, 'storeFiles']);
            Route::post('travel-files/notify', [AdminTravelPrepController::class, 'notifyFiles']);
            Route::put('ticketing', [AdminTravelPrepController::class, 'ticketing']);
            Route::put('travel-readiness', [AdminTravelPrepController::class, 'readiness']);
            Route::put('travel-info', [AdminTravelPrepController::class, 'travelInfo']);
            Route::put('trip-prep', [AdminTravelPrepController::class, 'tripPrep']);
            Route::post('flight-status', [AdminTravelPrepController::class, 'flightStatus']);
        });
        Route::delete('travel-files/{fileId}', [AdminTravelPrepController::class, 'destroyFile'])->whereNumber('fileId');
        Route::get('country-contacts', [AdminTravelPrepController::class, 'contacts']);
        Route::put('country-contacts/{code}', [AdminTravelPrepController::class, 'saveContact'])->whereAlpha('code');
        Route::get('airlines', [AdminAirlineController::class, 'index']);
        Route::post('airlines/{code}', [AdminAirlineController::class, 'save'])->where('code', '[A-Za-z][A-Za-z0-9]|[0-9][A-Za-z]');
        Route::put('airlines/{code}/check-in', [AdminAirlineController::class, 'saveCheckIn'])->where('code', '[A-Za-z][A-Za-z0-9]|[0-9][A-Za-z]');
        Route::delete('airlines/{code}', [AdminAirlineController::class, 'destroy'])->where('code', '[A-Za-z][A-Za-z0-9]|[0-9][A-Za-z]');

        // Customers
        Route::get('customers', [AdminExtendedController::class, 'customers']);
        Route::get('customers/{id}', [AdminExtendedController::class, 'customerDetail']);

        // Vehicle Maintenance
        Route::get('maintenances', [AdminExtendedController::class, 'maintenances']);
        Route::post('maintenances', [AdminExtendedController::class, 'storeMaintenance']);
        Route::put('maintenances/{id}', [AdminExtendedController::class, 'updateMaintenance']);
        Route::delete('maintenances/{id}', [AdminExtendedController::class, 'deleteMaintenance']);

        // คิวตรวจเนื้อหาที่ถูกรายงาน (แชท/รีวิว/ฟีด/ผู้ใช้)
        // อยู่ใต้ moderation/ เพื่อไม่ปนกับ reports/* ที่เป็นรายงานยอดขาย
        Route::get('moderation/reports', [ModerationController::class, 'adminIndex']);
        Route::post('moderation/reports/{id}/resolve', [ModerationController::class, 'adminResolve']);
        Route::get('moderation/users/{id}', [ModerationController::class, 'adminUserHistory']);

        // Reports
        Route::get('reports/bookings', [AdminExtendedController::class, 'reportBookings']);
        Route::get('reports/revenue', [AdminExtendedController::class, 'reportRevenue']);
        Route::get('reports/vehicles', [AdminExtendedController::class, 'reportVehicles']);

        // Finance — สรุปกำไร/ค่าใช้จ่ายต่อทริปและต่อรอบเดินทาง
        //
        // ตัวเลขกำไรรวมของบริษัทไม่ใช่ของที่ operator ทุกคนควรเห็น จึงกันอีกชั้น
        // ด้วยบทบาท `finance` — แอดมินเห็นเสมอ, operator ต้องได้รับสิทธิ์นี้ก่อน
        Route::prefix('finance')->middleware('role:admin|finance')->group(function () {
            Route::get('trips', [AdminFinanceController::class, 'tripProfitSummary']);
            Route::get('dashboard', [AdminFinanceController::class, 'dashboard']);
            // รอบที่เดินทางจบแล้วแต่ยังไม่ปิดงบ — งานค้างที่ต้องเคลียร์
            Route::get('overdue', [AdminFinanceController::class, 'overdue']);
            Route::get('overdue-count', [AdminFinanceController::class, 'overdueCount']);
            // เงินหน้างาน (เก็บเงิน/ค่าลูกหาบในแชท) — เงินอยู่กับสตาฟคนไหน, รับเงินแล้ว
            Route::post('onsite-payments/{id}/void', [AdminBoardingPaymentController::class, 'void'])->whereNumber('id');
            Route::get('onsite-money', [AdminOnsiteMoneyController::class, 'index']);
            Route::get('onsite-money/{scheduleId}', [AdminOnsiteMoneyController::class, 'show']);
            Route::post('onsite-money/{scheduleId}/handovers/{userId}/receive', [AdminOnsiteMoneyController::class, 'receive']);
            Route::delete('onsite-money/{scheduleId}/handovers/{userId}/receive', [AdminOnsiteMoneyController::class, 'unreceive']);
            Route::get('trips/{tripId}/schedules', [AdminFinanceController::class, 'tripScheduleProfit']);
            Route::get('trips/{tripId}/templates', [AdminFinanceController::class, 'templates']);
            Route::post('trips/{tripId}/templates', [AdminFinanceController::class, 'storeTemplate']);
            Route::put('trips/{tripId}/templates/{id}', [AdminFinanceController::class, 'updateTemplate']);
            Route::delete('trips/{tripId}/templates/{id}', [AdminFinanceController::class, 'deleteTemplate']);
            Route::get('schedules/{scheduleId}/expenses', [AdminFinanceController::class, 'expenses']);
            Route::post('schedules/{scheduleId}/expenses', [AdminFinanceController::class, 'storeExpense']);
            Route::post('schedules/{scheduleId}/expenses/apply-templates', [AdminFinanceController::class, 'applyTemplates']);
            Route::post('schedules/{scheduleId}/expenses/copy-to', [AdminFinanceController::class, 'copyExpensesTo']);
            Route::put('schedules/{scheduleId}/expenses/{id}', [AdminFinanceController::class, 'updateExpense']);
            Route::delete('schedules/{scheduleId}/expenses/{id}', [AdminFinanceController::class, 'deleteExpense']);
            // ปิดงบรอบ — ล็อกตัวเลข, ปูมการแก้ไข, งบประมาณ, ค่าตอบแทนทีมงาน, ออกไฟล์
            Route::get('schedules/{scheduleId}/close-check', [AdminFinanceController::class, 'closeCheck']);
            Route::post('schedules/{scheduleId}/close', [AdminFinanceController::class, 'close']);
            Route::post('schedules/{scheduleId}/reopen', [AdminFinanceController::class, 'reopen']);
            Route::get('schedules/{scheduleId}/audits', [AdminFinanceController::class, 'audits']);
            Route::put('schedules/{scheduleId}/budget', [AdminFinanceController::class, 'updateBudget']);
            Route::post('schedules/{scheduleId}/staff-cost', [AdminFinanceController::class, 'applyStaffCost']);
            Route::get('schedules/{scheduleId}/export', [AdminFinanceController::class, 'exportSchedule']);
        });

        // QR Check-in
        Route::post('check-in', [AdminExtendedController::class, 'checkIn']);
        Route::post('check-in/{ref}', [AdminExtendedController::class, 'checkInByRef']);

        // Admin Reviews management
        Route::get('reviews', [AdminExtendedController::class, 'adminReviews']);
        // สรุปรีวิวด้วย AI ของทริป (ReviewSummaryService)
        Route::get('trips/{id}/review-summary', [AdminReviewSummaryController::class, 'show'])->whereNumber('id');
        Route::post('trips/{id}/review-summary/regenerate', [AdminReviewSummaryController::class, 'regenerate'])->whereNumber('id')->middleware('throttle:10,1');
        Route::put('trips/{id}/review-summary', [AdminReviewSummaryController::class, 'update'])->whereNumber('id');
        // สมุดบทเรียนของทริป — ขึ้นในบรีฟสตาฟของทุกรอบ (TripLesson)
        Route::get('trips/{id}/lessons', [AdminTripLessonController::class, 'index'])->whereNumber('id');
        Route::post('trips/{id}/lessons', [AdminTripLessonController::class, 'store'])->whereNumber('id');
        Route::put('trip-lessons/{id}', [AdminTripLessonController::class, 'update'])->whereNumber('id');
        // กลุ่มตัวเลือกที่ลูกค้าต้องเลือกตอนจอง (ตั๋วเครื่องบิน / เอทีวี) — TripOptionService
        Route::get('trips/{id}/option-groups', [AdminTripOptionController::class, 'index'])->whereNumber('id');
        Route::put('trips/{id}/option-groups', [AdminTripOptionController::class, 'update'])->whereNumber('id');
        Route::get('schedules/{id}/options', [AdminTripOptionController::class, 'schedule'])->whereNumber('id');
        Route::put('schedules/{id}/options', [AdminTripOptionController::class, 'updateSchedule'])->whereNumber('id');
        Route::get('reviews/summary', [AdminExtendedController::class, 'adminReviewSummary']);
        Route::post('reviews/approve-pending', [AdminExtendedController::class, 'adminApprovePendingReviews']);
        Route::post('reviews/{id}/reply', [AdminExtendedController::class, 'adminReplyReview']);
        Route::put('reviews/{id}/toggle-approval', [AdminExtendedController::class, 'adminToggleReviewApproval']);
        Route::post('reviews/{id}/approve', [AdminExtendedController::class, 'adminApproveReview'])->whereNumber('id');
        Route::post('reviews/{id}/reject', [AdminExtendedController::class, 'adminRejectReview'])->whereNumber('id');
        Route::delete('reviews/{id}', [AdminExtendedController::class, 'adminDeleteReview']);

        // Admin Loyalty Rewards
        Route::get('loyalty/rewards', [AdminExtendedController::class, 'adminRewards']);
        Route::post('loyalty/rewards', [AdminExtendedController::class, 'adminStoreReward']);
        Route::put('loyalty/rewards/{id}', [AdminExtendedController::class, 'adminUpdateReward']);
        Route::delete('loyalty/rewards/{id}', [AdminExtendedController::class, 'adminDeleteReward']);
        Route::get('loyalty/stats', [AdminExtendedController::class, 'adminLoyaltyStats']);

        // Categories CRUD
        Route::get('categories', [CategoryController::class, 'adminIndex']);
        Route::post('categories', [CategoryController::class, 'store']);
        Route::post('categories/reorder', [CategoryController::class, 'reorder']);
        Route::put('categories/{id}', [CategoryController::class, 'update']);
        Route::delete('categories/{id}', [CategoryController::class, 'destroy']);

        // คอลเลกชันทริปพิเศษ (เคาท์ดาวน์ สงกรานต์ …)
        // รายชื่ออุทยานในสมุดตรา
        Route::get('national-parks', [AdminNationalParkController::class, 'index']);
        Route::post('national-parks', [AdminNationalParkController::class, 'store']);
        Route::put('national-parks/{id}', [AdminNationalParkController::class, 'update'])->whereNumber('id');
        Route::delete('national-parks/{id}', [AdminNationalParkController::class, 'destroy'])->whereNumber('id');
        Route::get('trip-collections', [TripCollectionController::class, 'adminIndex']);
        Route::get('trip-collections/trips', [TripCollectionController::class, 'tripOptions']);
        Route::post('trip-collections', [TripCollectionController::class, 'store']);
        Route::post('trip-collections/reorder', [TripCollectionController::class, 'reorder']);
        Route::put('trip-collections/{id}', [TripCollectionController::class, 'update'])->whereNumber('id');
        Route::delete('trip-collections/{id}', [TripCollectionController::class, 'destroy'])->whereNumber('id');

        // ประเภทรถรับ-ส่งจุดรับต่างภูมิภาค (รูปรถใช้ตัวอัปโหลดเดียวกับรูปจุดรับ)
        Route::get('pickup-vehicle-classes', [PickupVehicleClassController::class, 'adminIndex']);
        Route::post('pickup-vehicle-classes', [PickupVehicleClassController::class, 'store']);
        Route::post('pickup-vehicle-classes/reorder', [PickupVehicleClassController::class, 'reorder']);
        Route::put('pickup-vehicle-classes/{id}', [PickupVehicleClassController::class, 'update']);
        Route::delete('pickup-vehicle-classes/{id}', [PickupVehicleClassController::class, 'destroy']);

        // Analytics Dashboard
        Route::get('analytics/overview', [AnalyticsController::class, 'overview']);
        Route::get('analytics/seat-alerts', [AnalyticsController::class, 'seatAlerts']);

        // Vehicle GPS Tracking
        Route::prefix('tracking')->group(function () {
            Route::post('update', [VehicleTrackingController::class, 'updateLocation']);
            Route::post('batch', [VehicleTrackingController::class, 'batchUpdateLocation']);
            Route::get('current', [VehicleTrackingController::class, 'adminCurrentLocations']);
            Route::get('current/{vehicleId}', [VehicleTrackingController::class, 'currentLocation']);
            Route::get('history/{vehicleId}', [VehicleTrackingController::class, 'locationHistory']);
            // รอบไหนยังไม่แชร์ตำแหน่งรถ + เบอร์สตาฟ — มีเฉพาะใต้ /admin (มีเบอร์โทรทีมงาน)
            Route::get('sharing', [VehicleTrackingController::class, 'sharingStatus']);
            // ยอดใช้ Google Maps (Routes API) เทียบโควตาฟรี + ETA ร่วมที่กำลังคิด
            Route::get('maps-usage', [MapsUsageController::class, 'show']);
        });

        // Contacts Management
        Route::get('contacts', [ContactController::class, 'index']);
        Route::put('contacts/{id}/read', [ContactController::class, 'markAsRead']);
        Route::delete('contacts/{id}', [ContactController::class, 'destroy']);

        // Promotions CRUD
        Route::get('promotions', [PromotionController::class, 'index']);
        Route::post('promotions', [PromotionController::class, 'store']);
        Route::get('promotions/{id}', [PromotionController::class, 'show']);
        Route::put('promotions/{id}', [PromotionController::class, 'update']);
        Route::delete('promotions/{id}', [PromotionController::class, 'destroy']);

        // แคมเปญวันพิเศษ (9.9 / 10.10) — ลดราคาทริปทั้งเว็บในครั้งเดียว
        // preview/trips ต้องมาก่อน {id} ไม่งั้นถูกจับเป็นไอดี
        Route::get('sale-campaigns/preview', [SaleCampaignController::class, 'preview']);
        Route::get('sale-campaigns/trips', [SaleCampaignController::class, 'tripOptions']);
        Route::get('sale-campaigns', [SaleCampaignController::class, 'index']);
        Route::post('sale-campaigns', [SaleCampaignController::class, 'store']);
        Route::get('sale-campaigns/{id}', [SaleCampaignController::class, 'show']);
        Route::put('sale-campaigns/{id}', [SaleCampaignController::class, 'update']);
        Route::delete('sale-campaigns/{id}', [SaleCampaignController::class, 'destroy']);

        // Waitlist management
        Route::get('schedules/{id}/waitlist', [WaitlistController::class, 'adminScheduleWaitlist']);

        // คำแปลเนื้อหา (แท็บ English ในหน้าแก้ไขทริป) — ดู ContentTranslationService
        Route::get('translations/{type}/{id}', [AdminContentTranslationController::class, 'show'])->whereNumber('id');
        Route::put('translations/{type}/{id}', [AdminContentTranslationController::class, 'update'])->whereNumber('id');
        Route::delete('translations/{type}/{id}', [AdminContentTranslationController::class, 'unlock'])->whereNumber('id');
        Route::post('translations/{type}/{id}/refresh', [AdminContentTranslationController::class, 'refresh'])->whereNumber('id');

        // Hero Slides CRUD
        Route::get('hero-slides', [AdminController::class, 'heroSlides']);
        Route::post('hero-slides', [AdminController::class, 'storeHeroSlide']);
        Route::put('hero-slides/{id}', [AdminController::class, 'updateHeroSlide']);
        Route::delete('hero-slides/{id}', [AdminController::class, 'deleteHeroSlide']);
        Route::post('hero-slides/reorder', [AdminController::class, 'reorderHeroSlides']);

        // สติกเกอร์ของแบรนด์ในห้องแชท
        Route::get('sticker-packs', [StickerController::class, 'adminIndex']);
        Route::post('sticker-packs', [StickerController::class, 'storePack']);
        Route::post('sticker-packs/reorder', [StickerController::class, 'reorderPacks']);
        Route::put('sticker-packs/{id}', [StickerController::class, 'updatePack']);
        Route::delete('sticker-packs/{id}', [StickerController::class, 'destroyPack']);
        Route::post('sticker-packs/{id}/stickers', [StickerController::class, 'upload']);
        Route::post('sticker-packs/{id}/stickers/reorder', [StickerController::class, 'reorderStickers']);
        Route::put('stickers/{id}', [StickerController::class, 'updateSticker']);
        Route::post('stickers/{id}/image', [StickerController::class, 'replaceImage']);
        Route::delete('stickers/{id}', [StickerController::class, 'destroySticker']);

        // คลังเกมรอบวง (สายลับ / ความจริงหรือท้า / ฉันไม่เคย / ใบ้คำ / ควิซ)
        Route::get('party-games', [PartyGameController::class, 'adminIndex']);
        Route::post('party-games', [PartyGameController::class, 'store']);
        Route::post('party-games/bulk', [PartyGameController::class, 'bulkStore']);
        Route::put('party-games/{id}', [PartyGameController::class, 'update'])->whereNumber('id');
        Route::delete('party-games/{id}', [PartyGameController::class, 'destroy'])->whereNumber('id');

        // Urgent-trips popup settings (ป๊อปอัพหน้าเว็บ)
        Route::get('settings/urgent-popup', [AdminController::class, 'urgentPopupSettings']);
        Route::put('settings/urgent-popup', [AdminController::class, 'updateUrgentPopupSettings']);

        // Gallery — ภาพประทับใจ CRUD
        Route::get('gallery', [AdminController::class, 'galleryImages']);
        Route::post('gallery', [AdminController::class, 'storeGalleryImage']);
        Route::put('gallery/{id}', [AdminController::class, 'updateGalleryImage']);
        Route::delete('gallery/{id}', [AdminController::class, 'deleteGalleryImage']);
        Route::post('gallery/reorder', [AdminController::class, 'reorderGalleryImages']);
    });
});
