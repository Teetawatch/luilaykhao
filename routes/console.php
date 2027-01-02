<?php

use App\Jobs\AbandonedBookingWinbackJob;
use App\Jobs\AnnounceDepartedTripsJob;
use App\Jobs\AnnounceSaleCampaignJob;
use App\Jobs\ApprovePartnerCommissionsJob;
use App\Jobs\AskTripAttendanceJob;
use App\Jobs\AwardTripMedalsJob;
use App\Jobs\BroadcastLowSeatsJob;
use App\Jobs\ClearEndedTripDriverPinsJob;
use App\Jobs\ExpireFlexiOffersJob;
use App\Jobs\ExpireGroupPlansJob;
use App\Jobs\ExpireLoyaltyPointsJob;
use App\Jobs\ExpirePendingBookingsJob;
use App\Jobs\ExpireRentalOrdersJob;
use App\Jobs\ExpireTransferBookingsJob;
use App\Jobs\ExpireWaitlistOffersJob;
use App\Jobs\IssueBirthdayCouponsJob;
use App\Jobs\NotifyStalledIntakesJob;
use App\Jobs\NotifyTripBirthdaysJob;
use App\Jobs\PingHeartbeatJob;
use App\Jobs\PostTripChatTimelineJob;
use App\Jobs\ProcessStayBookingsJob;
use App\Jobs\ProcessTripAlertsJob;
use App\Jobs\PrunePartnerTrafficJob;
use App\Jobs\PruneSosPhotosJob;
use App\Jobs\PruneVehicleLocationsJob;
use App\Jobs\PurgeBorderPassDocumentsJob;
use App\Jobs\PurgeEndedTripChatsJob;
use App\Jobs\PurgeExpiredSchedulePhotosJob;
use App\Jobs\PurgePermitSignaturesJob;
use App\Jobs\PurgeStaleCustomerIntakesJob;
use App\Jobs\PurgeTravelFilesJob;
use App\Jobs\ReconcileBeamChargesJob;
use App\Jobs\ReleaseEndedTripStaffJob;
use App\Jobs\ReleaseForceMajeureHoldsJob;
use App\Jobs\ReleasePrivateTourHoldsJob;
use App\Jobs\RemindPermitSignaturesJob;
use App\Jobs\RemindStaffToShareLocationJob;
use App\Jobs\SendBookingDocumentRemindersJob;
use App\Jobs\SendCheckInRemindersJob;
use App\Jobs\SendDailyPicksJob;
use App\Jobs\SendDepartureSoonRemindersJob;
use App\Jobs\SendFinanceCloseRemindersJob;
use App\Jobs\SendForceMajeureRemindersJob;
use App\Jobs\SendMeetingSpotRemindersJob;
use App\Jobs\SendOnlineCheckInRemindersJob;
use App\Jobs\SendRefundAccountRemindersJob;
use App\Jobs\SendRentalOrderRemindersJob;
use App\Jobs\SendReviewInvitesJob;
use App\Jobs\SendReviewRemindersJob;
use App\Jobs\SendSafeTravelsJob;
use App\Jobs\SendStaffShiftRemindersJob;
use App\Jobs\SendTravelDocumentRemindersJob;
use App\Jobs\SendTravelReadinessRemindersJob;
use App\Jobs\SendTripBriefsJob;
use App\Jobs\SendTripDayGuideRemindersJob;
use App\Jobs\SendTripPaymentRemindersJob;
use App\Jobs\SendTripReminderNotificationsJob;
use App\Jobs\SendUnderfilledTripWarningsJob;
use App\Jobs\SendWeatherAlertsJob;
use App\Jobs\SendYearReviewReadyJob;
use App\Jobs\SettleChatPollsJob;
use App\Jobs\StartScheduledFlashSalesJob;
use App\Jobs\SweepVanHiresJob;
use App\Jobs\SyncPublicHolidaysJob;
use App\Jobs\SyncStaffEarningsJob;
use App\Jobs\ValidatePartnerRewardsJob;
use App\Jobs\WarnExpiringLoyaltyPointsJob;
use App\Services\ChatCallService;
use App\Services\OpsHealthService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// เฝ้าระบบเบื้องหลัง — ต้องอยู่บนสุด: scheduler รันงานตามลำดับ ตัวนับนี้จึงได้เวลา
// ของนาทีที่ cron เรียกจริง ไม่ถูกงานช้า ๆ ข้างบนดันเลื่อนออกไป (ดู OpsHealthService)
Schedule::call(fn () => app(OpsHealthService::class)->recordSchedulerTick())->everyMinute()->name('ops:scheduler-tick');
// สายโทรในแอปที่ค้าง: ดังจนหมดเวลา = ไม่ได้รับ, แอปเงียบหาย = วางให้ (ไม่คิดนาทีที่ตายไปแล้ว)
Schedule::call(fn () => app(ChatCallService::class)->expireStale())->everyMinute()->name('chat-calls:expire')->withoutOverlapping();
// คิวค้าง / Horizon ตาย / งานสำคัญเงียบหาย → อีเมลหาแอดมิน (ส่งตรงไม่ผ่านคิว)
Schedule::command('ops:alert')->everyTenMinutes()->environments(['production'])->withoutOverlapping(30)->runInBackground();
// สัญญาณ "ยังอยู่" ไปบริการภายนอก ผ่านคิวจริง — ปิดอยู่จนกว่าจะตั้ง HEARTBEAT_URL
Schedule::job(new PingHeartbeatJob)->everyFiveMinutes()->when(fn () => filled(config('ops.heartbeat_url')));

Schedule::command('installment:remind')->dailyAt('08:00')->timezone('Asia/Bangkok');
// token เว็บหมดอายุเมื่อไม่ได้ใช้ (ClientChannel) — ลบแถวที่หมดอายุเกิน 1 วันทิ้ง
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('04:20')->timezone('Asia/Bangkok');
// สตาฟที่ยังถือเงินหน้างานของรอบที่จบแล้ว — เตือนทุกเช้าจนกว่าจะกดส่งเงิน
Schedule::command('onsite-money:remind')->dailyAt('09:00')->timezone('Asia/Bangkok')->withoutOverlapping();
Schedule::command('deposit:remind-balance')->dailyAt('08:10')->timezone('Asia/Bangkok');
Schedule::command('sms:booking-reminders')->dailyAt('08:15')->timezone('Asia/Bangkok');
Schedule::job(new SendTripReminderNotificationsJob)->dailyAt('08:20')->timezone('Asia/Bangkok');
// "พรุ่งนี้ไปครบไหม" — ใบจองหลายคน ถามคนจองวันก่อนรถออก สตาฟจะได้ไม่ยืนรอคนที่ไม่มา
Schedule::job(new AskTripAttendanceJob)->dailyAt('10:30')->timezone('Asia/Bangkok')->withoutOverlapping();
// "พรุ่งนี้รอรถตรงนี้" — คู่มือจุดนัด (จุดสังเกต + รูปทีละขั้น) ของที่นั่งแต่ละคน คืนก่อนรถออก
Schedule::job(new SendMeetingSpotRemindersJob)->dailyAt('18:00')->timezone('Asia/Bangkok')->withoutOverlapping();
// "พรุ่งนี้เดินทางแล้ว" — คนที่มีแอป แตะแล้วเปิดคู่มือวันเดินทาง (แทนข้อความจุดรอรถข้างบน)
Schedule::job(new SendTripDayGuideRemindersJob)->dailyAt('18:00')->timezone('Asia/Bangkok')->withoutOverlapping();
// เตือนเซ็นแบบฟอร์มอุทยานก่อนวันที่ทีมงานต้องลงทะเบียน (กำหนดต่อแบบฟอร์ม)
Schedule::job(new RemindPermitSignaturesJob)->dailyAt('11:00')->timezone('Asia/Bangkok')->withoutOverlapping();
// เอกสารแนบที่ทริปบังคับแต่ยังไม่ได้แนบ — push D-7 / D-3 / D-1 (ลูกค้าจองก่อนแนบทีหลังได้)
Schedule::job(new SendBookingDocumentRemindersJob)->dailyAt('10:00')->timezone('Asia/Bangkok')->withoutOverlapping();
// เตือน push ~2–3 ชม. ก่อนเวลาออกรถจริง (departs_at) — เติมช่องว่างระหว่าง
// เตือน 1 วันก่อน กับ ETA จุดรับ; รองรับรถที่ออกคืนก่อนวันทริป
Schedule::job(new SendDepartureSoonRemindersJob)->everyFifteenMinutes()->withoutOverlapping();
// ~45 นาทีก่อนออกรถจริง เตือนลูกค้าที่ยังไม่เช็คอิน (แสดง QR) + สรุปให้สตาฟว่าเหลือใคร
Schedule::job(new SendCheckInRemindersJob)->everyFiveMinutes()->withoutOverlapping();
// ยิงประกาศ flash sale ที่ตั้งเวลาเริ่มไว้ ทันทีที่ถึงเวลาเริ่ม (ก่อนหน้านั้นเงียบ)
Schedule::job(new StartScheduledFlashSalesJob)->everyMinute()->withoutOverlapping();
// ประกาศแคมเปญวันพิเศษ (9.9/10.10) ทันทีที่ถึงเวลาเริ่ม — ราคาลดเองอยู่แล้วตั้งแต่
// วินาทีแรก งานนี้แค่บอกลูกค้าว่ามันเริ่มแล้ว
Schedule::job(new AnnounceSaleCampaignJob)->everyMinute()->withoutOverlapping();
// "รถออกเดินทางแล้ว" — อ่านจากพิกัดที่ไหลเข้ามา ไม่ต้องมีใครกดปุ่ม (คนขับไม่ได้
// ใช้แอป ส่วนสตาฟกำลังเช็คอินลูกค้าอยู่ตอนรถออกพอดี)
Schedule::job(new AnnounceDepartedTripsJob)->everyFiveMinutes()->withoutOverlapping();
// ~90 นาทีก่อนรถออก เตือนสตาฟที่ยังไม่ได้เปิดแชร์ตำแหน่งรถ (คนขับไม่ได้ใช้แอป
// มือถือสตาฟคือ GPS ของรถ) — รอบที่เปิดอยู่แล้วจะไม่ได้รับอะไรเลย
Schedule::job(new RemindStaffToShareLocationJob)->everyTenMinutes()->withoutOverlapping();
// เตือนสตาฟที่ถูกมอบหมายงาน เย็นก่อนวันเดินทาง 1 วัน ให้เตรียมอุปกรณ์/ความพร้อม
Schedule::job(new SendStaffShiftRemindersJob)->dailyAt('18:00')->timezone('Asia/Bangkok')->withoutOverlapping();

// ใบเดินทาง — ส่งลิงก์ /t/{token} ให้ลูกค้าก่อนเดินทาง 2 วัน แล้วส่งฉบับ "อัปเดต"
// เมื่อข้อมูลรอบเปลี่ยน (18:00 เพราะข้อมูลรถ/สตาฟมักถูกกรอกครบช่วงเย็น และเป็น
// เวลาที่ลูกค้ายังทักกลับมาถามทันถ้ามีอะไรไม่ตรง)
Schedule::job(new SendTripBriefsJob)->dailyAt('18:05')->timezone('Asia/Bangkok')->withoutOverlapping();
Schedule::job(new SendWeatherAlertsJob)->dailyAt('18:00')->timezone('Asia/Bangkok')->withoutOverlapping();
// ตามเก็บพาสปอร์ตของทริปต่างประเทศ 45/21/10 วันก่อนเดินทาง — ทั้งของที่ยังไม่กรอก
// และเล่มที่จะหมดอายุเร็วกว่าเกณฑ์ 6 เดือน (ตกเกณฑ์ขึ้นมาเองเมื่อเวลาผ่านไป)
Schedule::job(new SendTravelDocumentRemindersJob)->dailyAt('09:30')->timezone('Asia/Bangkok')->withoutOverlapping();
// D-7 ถึง D-2 แจ้งลูกค้า (อีเมล + SMS + แอป/LINE) เมื่อรอบยังมีผู้จองไม่ถึงขั้นต่ำ — วิ่งทุกชั่วโมง
// เพื่อเก็บตกใบที่ส่งไม่ถึง/จองเข้ามาทีหลัง กันซ้ำในตัว และหยุดหลัง 20:00 ไม่ให้ SMS เด้งกลางดึก
Schedule::job(new SendUnderfilledTripWarningsJob)->hourly()->between('09:00', '20:00')->timezone('Asia/Bangkok')->withoutOverlapping();
// รอบที่เดินทางจบแล้วแต่ยังไม่ปิดงบ — เตือนทุกเช้าจนกว่าจะเคลียร์ ไม่ปล่อยให้เงียบหาย
Schedule::job(new SendFinanceCloseRemindersJob)->dailyAt('09:15')->timezone('Asia/Bangkok')->withoutOverlapping();
Schedule::job(new SendForceMajeureRemindersJob)->dailyAt('10:00')->timezone('Asia/Bangkok')->withoutOverlapping();
// มีเงินคืนรออยู่แต่ยังไม่กรอกบัญชี — เตือนวันที่ 2 และ 5 หลังเปิดเรื่อง (RefundService)
Schedule::job(new SendRefundAccountRemindersJob)->dailyAt('10:05')->timezone('Asia/Bangkok')->withoutOverlapping();

// ของขวัญวันเกิดตามระดับสมาชิก — เช้าพอที่จะเห็นตั้งแต่ต้นวันเกิด
Schedule::job(new IssueBirthdayCouponsJob)->dailyAt('07:30')->timezone('Asia/Bangkok')->withoutOverlapping();
// แต้มมีอายุ 24 เดือน — เตือนล่วงหน้า 30 วันก่อน แล้วค่อยล้างของที่หมดอายุจริง
Schedule::job(new WarnExpiringLoyaltyPointsJob)->dailyAt('09:00')->timezone('Asia/Bangkok')->withoutOverlapping();
Schedule::job(new ExpireLoyaltyPointsJob)->dailyAt('03:30')->timezone('Asia/Bangkok')->withoutOverlapping();
// Review window opens at 20:00 (Asia/Bangkok) on the trip's last day — invite exactly then.
Schedule::job(new SendReviewInvitesJob)->dailyAt('20:00')->timezone('Asia/Bangkok')->withoutOverlapping();
// ยังไม่รีวิว — เตือนซ้ำวันที่ 1 และ 4 หลังจบทริป แล้วหยุด ส่งก่อนข่าวประจำวันรอบเที่ยง 5 นาที
// เพราะข่าวประจำวันข้ามคนที่เพิ่งได้คำเตือนนี้ ลูกค้าจึงไม่ได้สองข้อความติดกัน
Schedule::job(new SendReviewRemindersJob)->dailyAt('11:55')->timezone('Asia/Bangkok')->withoutOverlapping();
// 15 นาทีหลังชวนรีวิว — ส่งข้อความอวยพรเดินทางกลับโดยสวัสดิภาพให้ผู้ร่วมทริปวันนี้
Schedule::job(new SendSafeTravelsJob)->dailyAt('20:15')->timezone('Asia/Bangkok')->withoutOverlapping();
// เหรียญพิชิต — แจกเข้าตู้ทันทีที่ทริปจบ ส่วน push รอ 10:00 เช้าวันรุ่งขึ้น (ไม่ซ้อน
// กับชวนรีวิว/อวยพรเดินทางกลับคืนนั้น) รายชั่วโมงจึงพอสำหรับทั้งสองอย่าง
Schedule::job(new AwardTripMedalsJob)->hourlyAt(5)->withoutOverlapping();
// สรุปทั้งปี — บอกทุกคนที่มีเหรียญในปีนี้ ปลายเดือนธันวาคม ทริปส่วนใหญ่ของปีจบแล้ว
Schedule::job(new SendYearReviewReadyJob)->yearlyOn(12, 28, '10:00')->timezone('Asia/Bangkok')->withoutOverlapping();
Schedule::command('sms:send-pending')->everyFiveMinutes();
// ETA ร่วมของรถ → จุดรับ: ถาม Google ไม่เกินครั้งละรถทุก 3–5 นาที แล้วแชร์ให้ลูกค้าทุกคน
// (รันก่อน eta:notify-pickups ซึ่งอ่านผลนี้ไปใช้กับ push "รถใกล้ถึง")
Schedule::command('tracking:refresh-eta')->everyMinute()->withoutOverlapping();
Schedule::command('eta:notify-pickups')->everyMinute()->withoutOverlapping();
// กติการถรอที่จุดรับได้ไม่เกิน N นาที — เตือน "อีก 5 นาทีรถออก" คนที่ยังไม่ขึ้นรถ
Schedule::command('pickups:last-call')->everyMinute()->withoutOverlapping();
// การ์ด "วันเดินทาง" บนหน้าจอล็อก / Dynamic Island — เปิดเอง อัปเดต ETA แล้วปิดเอง
// ทุกนาที เพราะตัวเลข "อีก 8 นาที" ที่ช้าไป 5 นาทีคือตัวเลขที่ผิด
Schedule::command('trip-activity:sync')->everyMinute()->withoutOverlapping();

// ขบวนรถ: ถึงจุดรวมจาก GPS + "ทุกคันออกแล้ว" ลงห้องสตาฟขบวน (ConvoyBoardService::watch)
Schedule::command('convoy:watch')->everyMinute()->withoutOverlapping();
// ลบข้อมูลลูกค้าที่กรอกผ่านลิงก์แล้วไม่ได้ถูกใช้ต่อ — ตารางนี้เก็บเลขบัตรประชาชน
// ของคนที่ยังไม่ได้เป็นลูกค้าเราด้วยซ้ำ เก็บเกินจำเป็นคือความเสี่ยงล้วน ๆ
Schedule::job(new PurgeStaleCustomerIntakesJob)->dailyAt('03:45')->timezone('Asia/Bangkok')->withoutOverlapping();
// สำเนาบัตรประชาชนของ Border Pass — ลบเมื่อยกเลิก หรือพ้น 7 วันหลังจบทริป
Schedule::job(new PurgeBorderPassDocumentsJob)->dailyAt('03:50')->timezone('Asia/Bangkok')->withoutOverlapping();
// ตั๋ว วีซ่า กรมธรรม์ที่ส่งให้ลูกค้า — ลบเมื่อยกเลิก หรือพ้น 90 วันหลังกลับ
Schedule::job(new PurgeTravelFilesJob)->dailyAt('03:52')->timezone('Asia/Bangkok')->withoutOverlapping();
Schedule::job(new PurgePermitSignaturesJob)->dailyAt('03:55')->timezone('Asia/Bangkok')->withoutOverlapping();
// เวลารถถึงจุดรับจริงเทียบนัดของรอบที่จบแล้ว — สถิติวันปกติ/หยุดยาวที่หน้าเปิดรอบใช้เตือน
Schedule::command('pickup-arrivals:record')->dailyAt('03:35')->timezone('Asia/Bangkok')->withoutOverlapping();

// กลุ่มที่กรอกค้างแล้วเงียบไป — บอกทีมงานตอนเช้าให้ไปตามในแชท ไม่ใช่ตอนตีสาม
Schedule::job(new NotifyStalledIntakesJob)->dailyAt('09:00')->timezone('Asia/Bangkok')->withoutOverlapping();
// ที่นั่งที่ขายแล้วแต่ไม่อยู่บนผัง — ผังโชว์ว่างทั้งที่รอบเต็ม ต้องรู้ก่อนวันเดินทาง
// (ผลขึ้นการ์ดในหน้า "สิ่งที่รอคุณ" อยู่แล้ว ตัวนี้ทิ้งร่องรอยไว้ใน log ด้วย)
Schedule::command('seats:audit')->dailyAt('07:30')->timezone('Asia/Bangkok')->withoutOverlapping();
Schedule::job(new ExpireWaitlistOffersJob)->everyFiveMinutes()->withoutOverlapping();
// อุปกรณ์ที่ลูกค้าสั่งเช่าเองแต่ไม่จ่ายก่อนปิดรับ (2 วันก่อนเดินทาง) — ถอดออกจากใบจอง
Schedule::job(new ExpireRentalOrdersJob)->everyFifteenMinutes()->withoutOverlapping();
// รถรับส่งที่สั่งแล้วไม่จ่ายภายใน 24 ชม. หรือใกล้เวลารับเกินกว่าจะหารถทัน — ถอดออกจากใบจอง
Schedule::job(new ExpireTransferBookingsJob)->everyFifteenMinutes()->withoutOverlapping();
Schedule::job(new SweepVanHiresJob)->everyFifteenMinutes()->withoutOverlapping();
Schedule::job(new ReleasePrivateTourHoldsJob)->everyFifteenMinutes()->withoutOverlapping();
// วันสุดท้ายที่ยังเช่าอุปกรณ์เพิ่มได้ — เช้าพอให้มีทั้งวันตัดสินใจและโอน
Schedule::job(new SendRentalOrderRemindersJob)->dailyAt('09:30')->timezone('Asia/Bangkok')->withoutOverlapping();
// ยอดค้างก่อนเดินทาง 7/3/1 วัน — จ่ายครบก่อนขึ้นรถ (หลังงานเตือนวันครบกำหนดตอน 8 โมง)
Schedule::job(new SendTripPaymentRemindersJob)->dailyAt('10:20')->timezone('Asia/Bangkok')->withoutOverlapping();
// เอกสารเดินทางที่ลูกค้ายังไม่ได้ทำ (วีซ่า ประกัน บัตรขาเข้า) ก่อนบิน 14/7/3/1 วัน
Schedule::job(new SendTravelReadinessRemindersJob)->dailyAt('10:40')->timezone('Asia/Bangkok')->withoutOverlapping();
// สายการบินเปิดเช็กอินออนไลน์แล้ว (ไปและกลับ) — ครั้งเดียวต่อคนต่อขา
Schedule::job(new SendOnlineCheckInRemindersJob)->everyTenMinutes()->withoutOverlapping();
// คอมพาร์ทเนอร์ของรอบที่กลับมาแล้วและจ่ายครบ → รอโอน
Schedule::job(new ApprovePartnerCommissionsJob)->dailyAt('06:30')->timezone('Asia/Bangkok')->withoutOverlapping();
// ค่าคลิกคุณภาพ/หัวใจ/เริ่มจอง ที่ครบช่วงตรวจสอบ → รอโอน (รวมแถวเดียวต่อวัน)
Schedule::job(new ValidatePartnerRewardsJob)->dailyAt('06:40')->timezone('Asia/Bangkok')->withoutOverlapping();
// ลบ hash ระบุเครื่องของคลิกเก่า (PDPA) — เหลือแค่ยอดนับ
Schedule::job(new PrunePartnerTrafficJob)->dailyAt('04:20')->timezone('Asia/Bangkok')->withoutOverlapping();

// ที่พักชุมชน: ปิดใบที่ไม่จ่ายตามเวลา / คำขอที่ไม่มีใครตอบ / ใบที่เข้าพักจบแล้ว (ถึงรอบจ่ายเจ้าของ)
Schedule::job(new ProcessStayBookingsJob)->everyFiveMinutes()->withoutOverlapping();
Schedule::job(new ReleaseForceMajeureHoldsJob)->everyFiveMinutes()->withoutOverlapping();
Schedule::job(new ExpirePendingBookingsJob)->everyMinute()->withoutOverlapping();
// ตาข่ายรับ webhook ของ Beam ที่หายไป — ถามเกตเวย์เองว่า charge ที่ค้างอยู่จบยังไง
// no-op ทั้งหมดเมื่อ PAYMENT_PROVIDER ยังไม่ใช่ beam
Schedule::job(new ReconcileBeamChargesJob)->everyFiveMinutes()->withoutOverlapping();
// Win-back for abandoned (auto-expired) bookings — hourly, sends one nudge per
// booking a couple of hours after it lapsed.
Schedule::job(new AbandonedBookingWinbackJob)->hourly()->withoutOverlapping();
Schedule::job(new ProcessTripAlertsJob)->everyThirtyMinutes()->withoutOverlapping();
Schedule::job(new ExpireGroupPlansJob)->everyFiveMinutes()->withoutOverlapping();
Schedule::job(new ExpireFlexiOffersJob)->everyFiveMinutes()->withoutOverlapping();
// ข้อความอัตโนมัติในห้องแชทตามไทม์ไลน์ทริป (นับถอยหลัง → เตรียมของ → อากาศ →
// จุดรับคืนก่อนเดินทาง → เช้าวันเดินทาง → ปิดทริป → เตือนเซฟรูปก่อนห้องถูกลบ)
// ทุก 15 นาที เพราะข้อความ "ก่อนรถออก 3 ชม." ต้องละเอียดระดับชั่วโมง
Schedule::job(new PostTripChatTimelineJob)->everyFifteenMinutes()->withoutOverlapping();
// โหวตตัดสินในห้องแชทหมดเวลา → ประกาศผลเสียงข้างมาก / รอบรับออเดอร์อาหารหมดเวลา → ประกาศยอดรวม
Schedule::job(new SettleChatPollsJob)->everyMinute()->withoutOverlapping();
// วันเกิดลูกทริปที่ตรงวันเดินทาง — บอกทีมงานล่วงหน้า (ครั้งเดียวต่อคน) ทีมงานเลือกเองว่าจะอวยพรไหม
Schedule::job(new NotifyTripBirthdaysJob)->hourlyAt(10)->withoutOverlapping();
// Delete a trip's group chat (messages + images) 3 days after it ends, to reclaim storage.
Schedule::job(new PurgeEndedTripChatsJob)->dailyAt('03:30')->timezone('Asia/Bangkok')->withoutOverlapping();
// ลบรูปให้ลูกค้าโหลด 4 วันหลังอัปโหลด (ทั้งแถวและไฟล์บน R2) — รายชั่วโมงเพื่อให้
// ลบใกล้เวลาครบกำหนดจริง ไม่ต้องรอรอบกลางคืน
Schedule::job(new PurgeExpiredSchedulePhotosJob)->hourly()->withoutOverlapping();
// คืนรหัสส่ง GPS (PIN) ของรถที่รอบเดินทางจบไปแล้ว เพื่อให้แอดมินตั้งรหัสเดิมซ้ำได้
// โดยไม่ชนกับ PIN ที่ค้างอยู่กับรอบเก่า
Schedule::job(new ClearEndedTripDriverPinsJob)->dailyAt('03:30')->timezone('Asia/Bangkok')->withoutOverlapping();
// ปลดสตาฟออกจากรอบที่จบไปแล้ว เพื่อไม่ให้ใครค้างอยู่กับทริปเก่า (ประวัติยังอยู่ครบ)
Schedule::job(new ReleaseEndedTripStaffJob)->dailyAt('03:40')->timezone('Asia/Bangkok')->withoutOverlapping();
// ค่าตอบแทนสตาฟ — สร้างรายได้รออนุมัติให้ทีมของรอบที่จบแล้ว (StaffPayService)
Schedule::job(new SyncStaffEarningsJob)->dailyAt('04:05')->timezone('Asia/Bangkok')->withoutOverlapping();
// ลบรูปที่แนบมากับเคส SOS ที่ปิดไปเกิน 180 วัน — ตัวเคสยังอยู่ครบ ลบเฉพาะไฟล์รูป
Schedule::job(new PruneSosPhotosJob)->dailyAt('03:50')->timezone('Asia/Bangkok')->withoutOverlapping();
// วันหยุดราชการไทย (ปฏิทิน Google) — หน้าวันหยุดยาวในแอป · วันหยุดพิเศษที่ ครม. ประกาศเพิ่มมาถึงภายในสัปดาห์
Schedule::job(new SyncPublicHolidaysJob)->weeklyOn(1, '04:20')->timezone('Asia/Bangkok')->withoutOverlapping();
// พิกัดรถโตเร็วที่สุดในระบบ (~300 แถว/ชม./คันตอนวิ่งเก็บคน) และไม่มีหน้าจอไหน
// เปิดดูของเก่ากว่าไม่กี่สัปดาห์ — ตัดทิ้งทุกคืนก่อนงาน backup จะได้ไม่พาไปด้วย
Schedule::job(new PruneVehicleLocationsJob)->dailyAt('03:40')->timezone('Asia/Bangkok')->withoutOverlapping();
// "Almost sold out" fallback sweep — runs 24h so a round that dips to the low
// band overnight still blasts. Low-seat/sold-out are urgency events, so the
// service sends them immediately regardless of quiet hours.
Schedule::job(new BroadcastLowSeatsJob)
    ->everyFifteenMinutes()
    ->timezone('Asia/Bangkok')
    ->withoutOverlapping();

// ข่าวประจำวัน — push การตลาดที่ระบบเลือกให้แต่ละคน (ใกล้เต็ม หยุดยาว วันสำคัญ ทริปที่ถูกใจ)
// เวลาที่เจ้าของเลือก 2026-12-10 · รวมกับประกาศอัตโนมัติไม่เกินเพดานต่อวัน (MarketingPushCap)
Schedule::job(new SendDailyPicksJob('midday'))->dailyAt('12:00')->timezone('Asia/Bangkok')->withoutOverlapping();
Schedule::job(new SendDailyPicksJob('evening'))->dailyAt('19:30')->timezone('Asia/Bangkok')->withoutOverlapping();

// Nightly database backup to the private R2 bucket. Prune old backups first,
// then dump — DB only (media is on R2, code is in git).
Schedule::command('backup:clean')->dailyAt('03:45')->timezone('Asia/Bangkok')->withoutOverlapping();
Schedule::command('backup:run --only-db')->dailyAt('04:00')->timezone('Asia/Bangkok')->withoutOverlapping();

// สรุปรีวิวด้วย AI บนหน้าทริป — ส่งเข้าคิวเฉพาะทริปที่รีวิวเปลี่ยนและพ้นช่วงพัก 24 ชม.
// (ReviewSummaryService::sweep) ไม่มี request ไหนรอโมเดล
Schedule::command('reviews:summarize')->hourlyAt(25)->withoutOverlapping();
