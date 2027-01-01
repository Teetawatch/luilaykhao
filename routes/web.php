<?php

use App\Http\Controllers\AdminPaymentWebController;
use App\Http\Controllers\Api\V1\EmailVerificationController;
use App\Http\Controllers\Api\V1\PublicAlbumController;
use App\Http\Controllers\Api\V1\WalletPassController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\MedalPageController;
use App\Http\Controllers\PaymentCheckoutController;
use App\Http\Controllers\PaymentReturnController;
use App\Http\Controllers\PublicAccountClaimController;
use App\Http\Controllers\PublicBirthdateController;
use App\Http\Controllers\PublicFriendPassController;
use App\Http\Controllers\PublicGiftController;
use App\Http\Controllers\PublicGiftVoucherController;
use App\Http\Controllers\PublicIntakeBookingController;
use App\Http\Controllers\PublicIntakeController;
use App\Http\Controllers\PublicPassengerFillController;
use App\Http\Controllers\PublicPassportController;
use App\Http\Controllers\PublicPaymentController;
use App\Http\Controllers\PublicPermitFormController;
use App\Http\Controllers\PublicProfileController;
use App\Http\Controllers\PublicReceiptController;
use App\Http\Controllers\PublicRescheduleController;
use App\Http\Controllers\PublicSharePaymentController;
use App\Http\Controllers\PublicTripBriefController;
use App\Http\Controllers\SlipController;
use App\Http\Controllers\StaffTaxCertificateController;
use App\Http\Controllers\TripStoryController;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ContentTranslation;
use App\Models\PartnerLink;
use App\Models\Place;
use App\Models\Stay;
use App\Models\Tag;
use App\Models\Trip;
use App\Services\PartnerLinkTracker;
use App\Support\CalendarShell;
use App\Support\HomeFeaturedShell;
use App\Support\MediaDisk;
use App\Support\PageTrip;
use App\Support\PostShell;
use App\Support\SeoMeta;
use App\Support\SiteLocale;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Google Search Console verification
Route::get('/google2a5171f00ca2654e.html', function () {
    return response('google-site-verification: google2a5171f00ca2654e.html')
        ->header('Content-Type', 'text/html');
});

// XML Sitemap — สร้างครั้งละหลายคิวรี (ทริป สถานที่ ที่พัก บทความ คำแปล) แต่บอตเรียกบ่อย
// จึงเก็บผลไว้ 30 นาที เนื้อหาใหม่ขึ้นช้าสุดครึ่งชั่วโมง ซึ่ง Google เองก็ไม่ได้อ่านถี่กว่านั้น
Route::get('/sitemap.xml', function () {
    // ห้ามแยกเป็นฟังก์ชันระดับไฟล์: prod ใช้ route:cache ไฟล์นี้จึงไม่ถูกโหลด ฟังก์ชันจะหายไป
    $xml = Cache::remember('sitemap.xml:v2', now()->addMinutes(30), function () {
        $trips = Trip::whereIn('status', ['published', 'active'])
            // Opening a round changes what the trip page says without touching the
            // trip row, so <lastmod> takes the later of the two (see the view).
            ->withMax('schedules', 'updated_at')
            ->get();

        // ชื่อทริปที่แปลแล้ว (อังกฤษ จีน) สำหรับคำบรรยายรูปของหน้า /en และ /zh — คิวรีเดียว
        $translatedTitles = ContentTranslation::query()
            ->where('translatable_type', 'trip')
            ->whereIn('locale', ['en', 'zh'])
            ->where('path', 'title')
            ->whereIn('translatable_id', $trips->modelKeys())
            ->get(['locale', 'translatable_id', 'text'])
            ->groupBy('locale')
            ->map(fn ($rows) => $rows->pluck('text', 'translatable_id')->all())
            ->all();

        return view('sitemap', [
            'trips' => $trips,
            'translatedTitles' => $translatedTitles,
            'places' => Place::published()->orderBy('name')->get(),
            'stays' => Stay::active()->orderBy('name')->get(),
            'articles' => Article::published()->orderByDesc('published_at')->get(),
            'articleCategories' => ArticleCategory::whereHas('articles', fn ($q) => $q->published())->get(),
            'articleTags' => Tag::whereHas('articles', fn ($q) => $q->published())->get(),
        ])->render();
    });

    return response($xml)->header('Content-Type', 'text/xml');
});

// Blog (server-rendered for SEO — must be before the SPA catch-all). The
// category/tag archives are registered before the {slug} catch so they win.
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/category/{slug}', [BlogController::class, 'category'])->name('blog.category');
Route::get('/blog/tag/{slug}', [BlogController::class, 'tag'])->name('blog.tag');
Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('blog.show');

// Email verification link. Lives on the web side, not under /api, because it is
// clicked straight out of an inbox and has to answer with a redirect into the
// SPA rather than JSON. The signature is what authenticates it.
Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->where('id', '[0-9]+')
    ->middleware('throttle:auth')
    ->name('verification.verify');

// โปรไฟล์นักเดินทางสาธารณะ — server-rendered เพื่อให้บ็อตแชร์อ่าน OG meta ได้
// (ต้องมาก่อน SPA catch-all) การ์ด OG ลงท้าย .png จึงจดก่อนตัว {handle}
Route::get('/u/{handle}/og.png', [PublicProfileController::class, 'ogImage'])
    ->where('handle', '[a-z0-9]+')
    ->middleware('throttle:120,1')
    ->name('public.profile.og');
Route::get('/u/{handle}', [PublicProfileController::class, 'show'])
    ->where('handle', '[a-z0-9]+')
    ->middleware('throttle:120,1')
    ->name('public.profile.show');

// การ์ดนับถอยหลังสาธารณะ — server-rendered เพื่อให้บ็อตแชร์อ่าน OG meta ได้
// (ต้องมาก่อน SPA catch-all) ภาพ OG ลงท้าย .png จึงจดก่อนตัว {token}
Route::get('/s/{token}/og.png', [TripStoryController::class, 'ogImage'])
    ->where('token', '[a-z0-9]+')
    ->middleware('throttle:120,1')
    ->name('trip.story.og');
Route::get('/s/{token}', [TripStoryController::class, 'show'])
    ->where('token', '[a-z0-9]+')
    ->middleware('throttle:120,1')
    ->name('trip.story.show');

// เหรียญพิชิตสาธารณะ — server-rendered เพื่อให้บ็อตแชร์อ่าน OG meta ได้
// (ต้องมาก่อน SPA catch-all) ภาพ OG ลงท้าย .png จึงจดก่อนตัว {token}
Route::get('/m/{token}/og.png', [MedalPageController::class, 'ogImage'])
    ->where('token', '[a-z0-9]+')
    ->middleware('throttle:120,1')
    ->name('medal.og');
Route::get('/m/{token}', [MedalPageController::class, 'show'])
    ->where('token', '[a-z0-9]+')
    ->middleware('throttle:120,1')
    ->name('medal.show');

// Live Share Link — standalone tracking page (must be before the SPA catch-all)
Route::get('/track/{token}', function (string $token) {
    return response()->view('track', ['token' => $token]);
})->where('token', '[A-Za-z0-9]+');

// Driver Web Tracking — no-install GPS sender for drivers
Route::get('/driver/track', function () {
    return view('driver-track');
});

// ใบเดินทาง — หน้าสรุปก่อนเดินทางสาธารณะ เปิดจากลิงก์ในอีเมล/SMS (ต้องมาก่อน SPA catch-all)
// ทางเดียวที่ลูกค้าซึ่งทีมงานเปิดใบจองแทนให้ (และไม่ได้โหลดแอป) จะเห็นข้อมูลรอบของตัวเอง
Route::get('/t/{token}', [PublicTripBriefController::class, 'show'])
    ->where('token', '[a-z0-9]+')
    ->middleware('throttle:120,1')
    ->name('public.trip-brief.show')
    ->middleware('page.locale');
// ไฟล์ปฏิทินของรอบเดียวกัน — ต้องมาก่อนอะไรก็ตามที่จับ /t/{token} แบบกว้างกว่า
Route::get('/t/{token}/calendar.ics', [PublicTripBriefController::class, 'calendar'])
    ->where('token', '[a-z0-9]+')
    ->middleware('throttle:60,1')
    ->name('public.trip-brief.calendar');
Route::post('/t/{token}/pickup-status', [PublicTripBriefController::class, 'reportPickupStatus'])
    ->where('token', '[a-z0-9]+')
    ->middleware('throttle:30,1')
    ->name('public.trip-brief.pickup-status')
    ->middleware('page.locale');
Route::post('/t/{token}/attendance', [PublicTripBriefController::class, 'attendance'])
    ->where('token', '[a-z0-9]+')
    ->middleware('throttle:20,1')
    ->name('public.trip-brief.attendance')
    ->middleware('page.locale');
Route::post('/t/{token}/ack', [PublicTripBriefController::class, 'acknowledge'])
    ->where('token', '[a-z0-9]+')
    ->middleware('throttle:20,1')
    ->name('public.trip-brief.ack')
    ->middleware('page.locale');

// Digital Travel Receipt — หน้าตรวจสอบใบเสร็จสาธารณะจาก QR / ลิงก์ในอีเมล
Route::get('/receipt/{token}/pdf', [PublicReceiptController::class, 'pdf'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:120,1')
    ->name('public.receipt.pdf');
Route::get('/receipt/{token}', [PublicReceiptController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:120,1')
    ->name('public.receipt.show');

// หนังสือรับรองการหักภาษี ณ ที่จ่าย (50 ทวิ) ของการโอนค่าตอบแทนสตาฟ — ลิงก์ลงนามมีอายุเท่านั้น
Route::get('/staff/tax-certificate/{payout}', [StaffTaxCertificateController::class, 'show'])
    ->whereNumber('payout')
    ->middleware(['signed', 'throttle:60,1'])
    ->name('staff.tax-certificate');

// ไฟล์ .pkpass ของบัตรขึ้นรถ (Apple Wallet) — เปิดได้เฉพาะลิงก์ลงนามอายุสั้นจาก
// POST api/v1/bookings/{ref}/wallet-pass
Route::get('/wallet/apple/{booking}/{passenger}/{user}', [WalletPassController::class, 'download'])
    ->whereNumber(['booking', 'passenger', 'user'])
    ->middleware(['signed', 'throttle:30,1'])
    ->name('wallet.apple-pass');

// Gift reveal — หน้า "เปิดของขวัญ" สาธารณะจากลิงก์ที่ผู้ให้ส่งให้ผู้รับ
Route::get('/gift/{code}', [PublicGiftController::class, 'show'])
    ->where('code', '[A-Za-z0-9]+')
    ->middleware('throttle:120,1')
    ->name('public.gift.show');

// บัตรของขวัญแบบระบุยอด — ลิงก์ที่ผู้ซื้อส่งให้ผู้รับ
Route::get('/voucher/{code}', [PublicGiftVoucherController::class, 'show'])
    ->where('code', '[A-Za-z0-9-]+')
    ->middleware('throttle:60,1')
    ->name('public.voucher.show');

// Universal Links (iOS) — ผูกโดเมนกับแอปเพื่อให้ https://luilaykhao.com/gift/*
// เปิดแอปโดยตรง ต้องเสิร์ฟที่ /.well-known/ เป็น application/json ผ่าน https ห้าม redirect
// คืน 404 เมื่อยังไม่ตั้งค่า IOS_APP_ID เพื่อไม่ให้ Apple แคชไฟล์ที่ผูกผิด
Route::get('/.well-known/apple-app-site-association', function () {
    $appId = config('app.ios_app_id');
    abort_if(blank($appId), 404);

    return response()->json([
        'applinks' => [
            'apps' => [],
            'details' => [[
                'appID' => $appId,
                // /reset-password: ลิงก์ตั้งรหัสผ่านใหม่ที่เมลไปหาลูกค้า เปิดใน
                // แอปได้เลยถ้ามีแอปติดอยู่ (ถ้าไม่มี ก็ตกไปที่หน้าเดียวกันใน SPA)
                // /handover/*: ลิงก์ส่งต่อที่นั่ง — คนรับมีแอปก็รับในแอปเลย
                // /voucher/*: บัตรของขวัญ — ผู้รับที่มีแอปเพิ่มบัตรเข้าบัญชีได้เลย
                // /join/*: คำเชิญเข้าการจอง (รวมปุ่ม "เข้าร่วมทริปในแอป" บนลิงก์ของเพื่อน)
                // /claim/*: SMS "ทีมงานเปิดการจองให้คุณแล้ว" — มีแอปก็รับเข้าบัญชีที่ล็อกอิน
                // อยู่ได้เลย (ไม่ใช่ /claim* เพราะหน้า /claim-done ต้องเปิดในเว็บ) เปิดด้วย
                // CLAIM_OPENS_APP หลังแอปที่รู้จักลิงก์นี้ขึ้นสโตร์แล้ว
                'paths' => array_values(array_filter([
                    '/gift/*', '/reset-password*', '/handover/*', '/voucher/*', '/join/*',
                    // /qr-login/*: QR เข้าสู่ระบบบนคอมพิวเตอร์ — สแกนด้วยกล้องแล้วเปิดหน้ายืนยันในแอป
                    '/qr-login/*',
                    // /feed/*: โพสต์/เรื่องเล่าในฟีดนักเดินทางที่ถูกแชร์ — มีแอปก็อ่านในแอป
                    '/feed/*',
                    config('app.claim_opens_app') ? '/claim/*' : null,
                    // /go/*: ลิงก์สั้นของพาร์ทเนอร์/ครีเอเตอร์ — มีแอปก็เปิดหน้าทริปในแอป
                    config('app.partner_go_opens_app') ? '/go/*' : null,
                ])),
            ]],
        ],
    ]);
})->name('well-known.aasa');

// App Links (Android) — ผูก package + ลายนิ้วมือใบเซ็นแอปกับโดเมน
// คืน 404 เมื่อยังไม่ตั้งค่า ANDROID_CERT_FINGERPRINTS
Route::get('/.well-known/assetlinks.json', function () {
    $fingerprints = config('app.android_cert_fingerprints');
    abort_if(empty($fingerprints), 404);

    return response()->json([[
        'relation' => ['delegate_permission/common.handle_all_urls'],
        'target' => [
            'namespace' => 'android_app',
            'package_name' => config('app.android_package'),
            'sha256_cert_fingerprints' => array_values($fingerprints),
        ],
    ]]);
})->name('well-known.assetlinks');

// Public photo album — ดาวน์โหลดรูปประจำรอบจากลิงก์สาธารณะ (ไม่ต้องล็อกอิน)
Route::get('/album/{token}', function (string $token) {
    return response()->view('album', ['token' => $token]);
})->where('token', '[A-Za-z0-9]+')->middleware('throttle:120,1');

Route::get('/album/{token}/download/{photoId}', [PublicAlbumController::class, 'downloadOne'])
    ->where(['token' => '[A-Za-z0-9]+', 'photoId' => '[0-9]+'])
    ->middleware('throttle:120,1')
    ->name('album.download-one');

// Public birth-date page — ลูกค้ากรอกวัน/เดือน/ปีเกิดเองจากลิงก์เฉพาะคน (ไม่ต้องล็อกอิน)
// เพื่อนร่วมทางกรอกข้อมูลของตัวเองผ่านลิงก์เฉพาะคน (ไม่ต้องล็อกอิน ไม่ต้องมีแอป)
Route::get('/p/{token}', [PublicPassengerFillController::class, 'show'])
    ->name('public.passenger-fill.show')
    ->middleware('page.locale');
Route::post('/p/{token}', [PublicPassengerFillController::class, 'submit'])
    ->middleware('throttle:20,60')
    ->name('public.passenger-fill.submit')
    ->middleware('page.locale');
Route::get('/p-done', [PublicPassengerFillController::class, 'done'])
    ->name('public.passenger-fill.done');

// ลิงก์ของเพื่อน — บัตรขึ้นรถรายคน + กรอกข้อมูล + เข้าแอป + แจ้งไม่ไป ในลิงก์เดียว
Route::get('/f/{token}', [PublicFriendPassController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:120,1')
    ->name('public.friend-pass.show')
    ->middleware('page.locale');
Route::post('/f/{token}/fill', [PublicFriendPassController::class, 'fill'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:20,1')
    ->name('public.friend-pass.fill')
    ->middleware('page.locale');
Route::post('/f/{token}/attendance', [PublicFriendPassController::class, 'attendance'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:20,1')
    ->name('public.friend-pass.attendance')
    ->middleware('page.locale');

// เซ็นแบบฟอร์มอุทยานผ่านลิงก์ของเพื่อน + ภาพที่หน้าเซ็น/แอป/เว็บเปิดด้วย signed URL
Route::get('/f/{token}/permit', [PublicPermitFormController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:60,1')
    ->name('public.friend-permit.show')
    ->middleware('page.locale');
Route::post('/f/{token}/permit', [PublicPermitFormController::class, 'sign'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:10,1')
    ->name('public.friend-permit.sign')
    ->middleware('page.locale');
Route::get('/permit-forms/{form}/pages/{page}', [PublicPermitFormController::class, 'page'])
    ->whereNumber(['form', 'page'])
    ->middleware(['signed', 'throttle:120,1'])
    ->name('public.permit-form.page');
Route::get('/permit-signatures/{passenger}', [PublicPermitFormController::class, 'signature'])
    ->whereNumber('passenger')
    ->middleware(['signed', 'throttle:60,1'])
    ->name('public.permit-signature');
// แบบฟอร์มอุทยานของสตาฟประจำรอบ — ลิงก์ที่แอดมินก๊อปส่งให้ ดู StaffPermitService
Route::get('/staff-permit/{token}', [PublicPermitFormController::class, 'staffShow'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:60,1')
    ->name('public.staff-permit.show');
Route::post('/staff-permit/{token}', [PublicPermitFormController::class, 'staffSign'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:10,1')
    ->name('public.staff-permit.sign');
Route::get('/staff-permit-signatures/{row}', [PublicPermitFormController::class, 'staffSignature'])
    ->whereNumber('row')
    ->middleware(['signed', 'throttle:60,1'])
    ->name('public.staff-permit-signature');

// ลิงก์เก็บข้อมูลลูกค้าก่อนการจอง — แปะไว้ในไบโอไอจี / auto-reply ไลน์ได้
// `/r/` คือลิงก์ของทีมงาน (ใช้ซ้ำได้) `/g/` คือลิงก์ของกลุ่มที่คนแรกส่งต่อให้เพื่อน
//
// throttle ต้องมี prefix ของตัวเองทุกเส้น — ไม่มี prefix แล้ว Laravel นับรวมทุก route ต่อ IP
// เพื่อนห้าคนเปิดลิงก์ผ่าน Wi-Fi เดียวกันก็กินโควตา "กดจอง" จนคนกดจริงเจอ 429
Route::get('/r/{token}', [PublicIntakeController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:60,1,intake-show')
    ->name('public.intake.show')
    ->middleware('page.locale');
Route::post('/r/{token}', [PublicIntakeController::class, 'submit'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:10,1,intake-submit')
    ->name('public.intake.submit')
    ->middleware('page.locale');

Route::get('/g/{token}', [PublicIntakeController::class, 'groupShow'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:60,1,intake-group-show')
    ->name('public.intake.group.show')
    ->middleware('page.locale');
Route::post('/g/{token}', [PublicIntakeController::class, 'groupSubmit'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:10,1,intake-group-submit')
    ->name('public.intake.group.submit')
    ->middleware('page.locale');

// กลุ่มที่กรอกครบแล้วกดจองและจ่ายเงินเองได้เลย ไม่ต้องรอทีมงานส่ง QR ในแชท
// (ช่วงรอนั้นที่นั่งไม่ได้ถูกกันไว้ คนที่จองในแอปแล้วจ่ายก่อนจึงได้ไปก่อน)
Route::post('/g/{token}/book', [PublicIntakeBookingController::class, 'book'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:5,1,intake-book')
    ->name('public.intake.book')
    ->middleware('page.locale');
Route::post('/g/{token}/promo', [PublicIntakeBookingController::class, 'promo'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:10,1,intake-promo')
    ->name('public.intake.promo')
    ->middleware('page.locale');
Route::get('/g/{token}/pay', [PublicIntakeBookingController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:60,1,intake-pay-show')
    ->name('public.intake.pay.show')
    ->middleware('page.locale');
Route::post('/g/{token}/pay', [PublicIntakeBookingController::class, 'pay'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:payment')
    ->name('public.intake.pay.submit')
    ->middleware('page.locale');

// ลิงก์ "เปิดใช้บัญชี" จาก SMS หลังทีมงานเปิดใบจองแทนลูกค้า — ตั้งรหัสผ่านครั้งเดียว
// แล้วใบจองที่ค้างอยู่ในบัญชีเงาก็ขึ้นในแอปของลูกค้า
Route::get('/claim/{token}', [PublicAccountClaimController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:30,1')
    ->name('public.claim.show')
    ->middleware('page.locale');
Route::post('/claim/{token}', [PublicAccountClaimController::class, 'submit'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:10,1')
    ->name('public.claim.submit')
    ->middleware('page.locale');
Route::get('/claim-done', [PublicAccountClaimController::class, 'done'])
    ->name('public.claim.done');

Route::get('/birthdate/{token}', [PublicBirthdateController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:30,1')
    ->name('public.birthdate.show');
Route::post('/birthdate/{token}', [PublicBirthdateController::class, 'submit'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:20,1')
    ->name('public.birthdate.submit');

// Per-booking variant — คนจองกรอกวันเกิดให้ผู้เดินทางทุกคนในการจอง (จองแทนเพื่อน)
Route::get('/booking-birthdate/{token}', [PublicBirthdateController::class, 'showBooking'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:30,1')
    ->name('public.birthdate.booking.show');
Route::post('/booking-birthdate/{token}', [PublicBirthdateController::class, 'submitBooking'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:20,1')
    ->name('public.birthdate.booking.submit');

// Public passport page — ตามเก็บเอกสารเดินทางของทริปต่างประเทศ เมื่อการจองเข้ามา
// จากช่องทางที่ยังไม่มีช่องกรอก (แอปรุ่นก่อนหน้าที่ลูกค้าอีกส่วนยังใช้อยู่)
Route::get('/booking-passport/{token}', [PublicPassportController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:30,1')
    ->name('public.passport.show');
Route::post('/booking-passport/{token}', [PublicPassportController::class, 'submit'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:20,1')
    ->name('public.passport.submit');

// Public payment page — ชำระค่างวด/ยอดส่วนที่เหลือ จากลิงก์ในอีเมล (ไม่ต้องล็อกอิน)
Route::get('/pay/{token}', [PublicPaymentController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:60,1')
    ->name('public.pay.show')
    ->middleware('page.locale');
Route::post('/pay/{token}', [PublicPaymentController::class, 'pay'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:payment')
    ->name('public.pay.submit')
    ->middleware('page.locale');

// เลือกรอบใหม่หลังรอบเดิมถูกเลื่อนเพราะเหตุสุดวิสัย — จากลิงก์ในอีเมล/SMS/ไลน์
// (ไม่ต้องล็อกอิน ลูกค้าที่ทีมงานจองให้ยังไม่มีบัญชีที่ใช้งานได้)
Route::get('/reschedule/{token}', [PublicRescheduleController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:60,1')
    ->name('public.reschedule.show');
Route::post('/reschedule/{token}', [PublicRescheduleController::class, 'choose'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:20,1')
    ->name('public.reschedule.choose');
Route::post('/reschedule/{token}/refund', [PublicRescheduleController::class, 'refund'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:10,1')
    ->name('public.reschedule.refund');

// Beam returnUrl — ปลายทางหลังลูกค้าจ่ายผ่านแอปธนาคารแล้วเด้งกลับ (ไม่ต้องล็อกอิน
// เพราะเบราว์เซอร์บนมือถืออาจกลับมาโดยไม่มี session เดิม) หน้านี้แค่รอผลจาก webhook
Route::get('/payment/return', PaymentReturnController::class)
    ->middleware('throttle:60,1')
    ->name('payment.return');
Route::get('/payment/return/{payment}/status', [PaymentReturnController::class, 'status'])
    ->middleware('throttle:120,1')
    ->name('payment.return.status');

// หน้าชำระเงินของ Beam (บัตร/Apple Pay/Google Pay/ผ่อน/e-Wallet) จากหน้าลิงก์สาธารณะ —
// ลิงก์เซ็นไว้ใน payment.partials.gateway-qr เท่านั้น
Route::get('/payment/checkout/{payment}', PaymentCheckoutController::class)
    ->middleware(['signed', 'throttle:20,1'])
    ->name('payment.checkout');

// Public split-share payment — เพื่อนร่วมทริปจ่ายส่วนของตัวเองจากลิงก์ (ไม่ต้องล็อกอิน)
Route::get('/pay-share/{token}', [PublicSharePaymentController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:60,1')
    ->name('public.pay-share.show');
Route::post('/pay-share/{token}', [PublicSharePaymentController::class, 'pay'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:payment')
    ->name('public.pay-share.submit');

// Admin payment-tracking page — ดูลูกค้าที่ค้างชำระ + ส่งลิงก์ (session login, admin/operator)
Route::prefix('admin/payments')->group(function () {
    Route::get('/', [AdminPaymentWebController::class, 'index'])->name('admin.payments.index');
    Route::post('/login', [AdminPaymentWebController::class, 'login'])
        ->middleware('throttle:auth')->name('admin.payments.login');
    Route::post('/logout', [AdminPaymentWebController::class, 'logout'])->name('admin.payments.logout');
    Route::post('/{ref}/send-link', [AdminPaymentWebController::class, 'sendLink'])
        ->middleware('throttle:payment')->name('admin.payments.send-link');
});

// Signed slip viewer — streams a private payment slip; only the fallback for
// disks that can't mint presigned URLs (local dev). 'signed' enforces expiry.
Route::get('/slips/{token}', [SlipController::class, 'show'])
    ->middleware('signed')
    ->name('slips.show');

// Legacy local-media → R2 fallback. Older content embeds absolute /storage/…
// URLs from before uploads moved to R2. On production nginx serves the file
// from disk while it still exists; once it has been copied to R2 and pruned
// (`php artisan media:migrate-to-r2 --prune`) the file is gone and the request
// reaches here, where we 301 it to the R2 equivalent so nothing 404s. Guarded
// to the R2-active case so it can never loop back on itself when the local
// 'public' disk is still the media disk (e.g. local dev). The local disk's
// 'serve' is disabled (config/filesystems.php) so this route owns /storage/*.
Route::get('/storage/{path}', function (string $path) {
    abort_unless(MediaDisk::name() === 'r2', 404);

    return redirect()->away(Storage::disk('r2')->url($path), 301);
})->where('path', '.*');

// SPA catch-all (must be last!)
//
// The shell is the same for every URL, but its <head> is not: SeoMeta resolves
// the title, description and share image for the path being requested so a link
// pasted into LINE or Facebook unfurls as the actual trip. Those crawlers never
// execute the JavaScript that would otherwise set them.
//
// On a trip page the body is not the same either — the shell prints the trip
// (App\Support\TripShell). The trip is resolved here and handed to both halves
// so the <head> and the body cost one query between them, not two.
// ลิงก์สั้นของพาร์ทเนอร์ /go/{token} — ไม่มีแอป (หรือแอปยังไม่รู้จัก) = พาไปหน้าปลายทางบนเว็บ
// พร้อม ?partner=&pl=&utm_* แล้วเว็บนับคลิกตามปกติ · บอทพรีวิว (LINE/Facebook) ที่มาดึงลิงก์นี้
// = หลักฐานว่าลิงก์ถูกวางจริง บันทึกที่นี่เลย แล้วตามไปดึงพรีวิวของหน้าทริปต่อ
Route::get('/go/{token}', function (string $token) {
    $link = PartnerLink::with('partner')
        ->where('token', Str::lower(preg_replace('/[^A-Za-z0-9]/', '', $token)))
        ->first();
    $base = rtrim((string) config('app.frontend_url', config('app.url')), '/');

    if (! $link || ! $link->partner) {
        return redirect()->away($base.'/', 302);
    }

    if ($platform = PartnerLinkTracker::previewPlatform(request()->userAgent())) {
        try {
            app(PartnerLinkTracker::class)->recordPreview($link->partner, $link, $platform);
        } catch (Throwable $e) {
            report($e);
        }
    }

    return redirect()->away($link->url($link->partner), 302);
})->where('token', '[A-Za-z0-9]{4,16}')->name('partner.short-link');

Route::get('/{any?}', function (?string $any = null) {
    // ลิงก์พาร์ทเนอร์ (?partner=) ที่บอทพรีวิวของ LINE/Facebook มาดึง = ลิงก์ถูกวางในแชท/โพสต์จริง
    // บอทไม่รัน JavaScript จึงจดได้ที่นี่ที่เดียว (คนจริงนับจาก POST partners/click ของเว็บ)
    app(PartnerLinkTracker::class)->capturePreview(request());

    // หน้าอังกฤษอยู่ใต้ /en/… และหน้าจีนใต้ /zh/… — shell เดียวกัน แต่ <head> เป็น
    // ภาษานั้น และหาหน้า (ทริป ปฏิทิน) จาก path ที่ตัด prefix ออกแล้ว ดู App\Support\SiteLocale
    SiteLocale::serve(SiteLocale::fromPath($any ?? '/'));
    $path = SiteLocale::strip($any ?? '/');
    $trip = PageTrip::forPath($path);
    // ปฏิทินทริปก็เป็นหน้าที่ body ไม่เหมือนหน้าอื่นเช่นกัน และเนื้อหาของมันเปลี่ยน
    // ทุกเดือน จึงประกอบที่นี่ครั้งเดียวแล้วส่งให้ทั้ง <head> และ body ใช้ร่วมกัน
    $calendar = $trip ? null : CalendarShell::forPath($path);
    // โพสต์เดี่ยวในฟีดนักเดินทาง (/feed/{id}) — ลิงก์เรื่องเล่าที่ถูกแชร์ต่อ
    $post = $trip || $calendar ? null : PostShell::forPath($path);

    $seo = SeoMeta::for($path, $trip, $calendar, $post);
    $seo['canonical'] = SiteLocale::url($path);

    // shell อ้างไฟล์ JS/CSS ที่มี hash ของ build นั้น — ถ้าเบราว์เซอร์/CDN เก็บ shell เก่าไว้ หลัง deploy
    // จะโหลด chunk ที่ถูกลบไปแล้ว (หน้าขาว) จึงต้องถามเซิร์ฟเวอร์ทุกครั้ง ส่วนไฟล์ใน /build แคชยาวได้ตามปกติ
    return response()->view('app', array_filter([
        'seo' => $seo,
        'alternates' => SiteLocale::alternates($path),
        // Absent rather than null: the shell switches on @isset.
        'shellTrip' => $trip,
        'shellCalendar' => $calendar,
        'shellPost' => $post,
    ]) + array_filter([
        // ทริปแนะนำบนสไลด์หน้าแรก — [] = ไม่มีทริปแนะนำ (ต้องส่ง), null = นอกหน้าแรก
        // หรือหาไม่ได้ ให้เว็บไปถาม API เอง จึงกรองแค่ null
        'homeFeatured' => $trip || $calendar || $post ? null : HomeFeaturedShell::forPath($path),
    ], fn ($value) => $value !== null))->header('Cache-Control', 'no-cache, private');
})->where('any', '.*');
