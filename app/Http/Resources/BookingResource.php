<?php

namespace App\Http\Resources;

use App\Models\Booking;
use App\Models\PartnerCommission;
use App\Services\BoardingPaymentService;
use App\Services\BookingDocumentService;
use App\Services\CheckInPassService;
use App\Services\ForceMajeureService;
use App\Services\HolidayRushService;
use App\Services\PickupArrivalService;
use App\Services\PickupStatusService;
use App\Services\RefundService;
use App\Services\RentalOrderService;
use App\Services\SeatHandoverService;
use App\Services\TransferBookingService;
use App\Services\TravelDocumentService;
use App\Services\TravelHubService;
use App\Services\TripActivityViewer;
use App\Services\Wallet\WalletPasses;
use App\Support\MediaDisk;
use App\Support\PaymentGateway;
use App\Support\PaymentQuote;
use App\Support\PickupWaitPolicy;
use App\Support\TermsAcceptanceSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingResource extends JsonResource
{
    /**
     * รายการจองของแอดมิน — ทริปที่แนบมาเป็นแบบย่อ (หน้าแก้ไขโหลด /admin/bookings/{ref}
     * ตัวเต็มเอง) และไม่คำนวณบัตรขึ้นรถ/ส่งต่อที่นั่งของผู้ชม ซึ่งเป็นของลูกค้า: สำหรับ
     * แอดมินมันได้ผลว่าง ๆ แต่เสียคิวรีใบละหลายตัว
     */
    protected bool $forStaffList = false;

    public function forStaffList(): static
    {
        $this->forStaffList = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'booking_ref' => $this->booking_ref,
            'user_id' => $this->user_id,
            // ผู้เรียกเป็นเจ้าของการจองหรือไม่ (เพื่อนที่ถูกเชิญจะเป็น false)
            'viewer_is_owner' => $request->user() ? $this->user_id === $request->user()->id : null,
            'user' => $this->when($this->relationLoaded('user'), function () {
                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'email' => $this->user->email,
                    'phone' => $this->user->phone,
                    'avatar_url' => $this->user->avatar_url,
                    // บัญชีที่ทีมงานสร้างแทนลูกค้า — ลูกค้ายังเข้าแอปมาดูใบจองนี้ไม่ได้
                    // จนกว่าจะกดลิงก์เปิดใช้บัญชี หน้าแอดมินใช้ธงนี้ตัดสินใจโชว์ปุ่มส่งลิงก์
                    'is_shadow' => (bool) $this->user->is_shadow,
                ];
            }),
            'schedule' => (new TripScheduleResource($this->whenLoaded('schedule')))->briefTrip($this->forStaffList)->withDriverContact(),
            'assigned_staff' => $this->when(
                $this->relationLoaded('schedule') && $this->schedule?->relationLoaded('staff'),
                fn () => $this->schedule->staff->map(fn ($staff) => [
                    'id' => $staff->id,
                    'name' => $staff->name,
                    'nickname' => $staff->nickname,
                    'email' => $staff->email,
                    'phone' => $staff->phone,
                    'avatar_url' => $staff->avatar_url,
                ])->values(),
            ),
            // ลิงก์ "ใบเดินทาง" สาธารณะ — หน้าแอดมินเอาไว้ก๊อปส่งให้ลูกค้าทางไลน์
            // ได้ทันที และเป็นสิ่งเดียวที่ลูกค้าซึ่งไม่ได้โหลดแอปเปิดดูรอบตัวเองได้
            'brief_url' => $this->brief_token ? url('/t/'.$this->brief_token) : null,
            'brief_sent_at' => $this->brief_sent_at,
            // เปิดอ่านหรือยัง / กดรับทราบหรือยัง — ตัวตัดสินว่าทีมงานต้องโทรตามใคร
            'brief_read_at' => $this->brief_read_at,
            'brief_ack_at' => $this->brief_ack_at,
            'pickup_region' => $this->pickup_region,
            'pickup_point' => $this->when($this->relationLoaded('pickupPoint') && $this->pickupPoint, function () {
                $sameRound = (int) $this->pickupPoint->schedule_id === (int) $this->schedule_id;

                return [
                    'id' => $this->pickupPoint->id,
                    'region' => $this->pickupPoint->region,
                    'pickup_location' => $this->pickupPoint->tr('pickup_location'),
                    'region_label' => $this->pickupPoint->tr('region_label'),
                    // เวลาขึ้นรถ — ก่อนหน้านี้ client ต้องไปไล่หาเองใน schedule.pickup_points
                    'pickup_time' => $this->pickupPoint->pickup_time,
                    'map_url' => $this->pickupPoint->map_url,
                    'image_url' => $this->pickupPoint->image_url,
                    'notes' => $this->pickupPoint->tr('notes'),
                    // "รถจอดตรงไหน" ของจุดนี้ — สิ่งที่ลูกค้าเปิดหาในนาทีที่ยืน
                    // อยู่ในลานจอดที่มีรถสิบคัน ใบจองที่เคยถูกย้ายรอบมี FK ค้างชี้
                    // จุดของรอบเดิมได้ จุดที่ไม่ใช่ของรอบนี้จึงไม่มีสิทธิ์พูดแทน
                    'arrived_at' => $sameRound ? $this->pickupPoint->arrived_at?->toISOString() : null,
                    'arrival_note' => $sameRound ? $this->pickupPoint->arrival_note : null,
                    'arrival_photo_url' => $sameRound ? $this->pickupPoint->arrival_photo_url : null,
                    'meeting_guide' => $sameRound ? $this->pickupPoint->meetingGuide() : null,
                    'transit' => $this->pickupPoint->transitForCustomer(),
                ];
            }),
            // รถที่เลือกไว้ อ่านจากสำเนาบนใบจอง ไม่ใช่จากตัวเลือกปัจจุบันของรอบ
            // (แอดมินแก้ราคา/ลบตัวเลือกทีหลังได้ แต่ยอดของใบนี้ต้องอธิบายตัวเองได้)
            'vehicle_option' => $this->when($this->vehicle_option_label !== null, fn () => [
                'id' => $this->vehicle_option_id,
                'label' => $this->vehicle_option_label,
                'price_adjustment' => (float) $this->vehicle_option_adjustment,
            ]),
            // ภาษาไกด์ที่ลูกค้าเลือกตอนจอง (รหัส th/en/zh/ja/ko) — null = ไม่ได้เลือก
            'guide_language' => $this->guide_language,
            'custom_pickup' => $this->when($this->custom_pickup_status !== null, fn () => [
                'label' => $this->custom_pickup_label,
                'lat' => $this->custom_pickup_lat,
                'lng' => $this->custom_pickup_lng,
                'note' => $this->custom_pickup_note,
                'status' => $this->custom_pickup_status,
                'price' => $this->custom_pickup_price,
                'reject_reason' => $this->custom_pickup_reject_reason,
                'resolved_at' => $this->custom_pickup_resolved_at?->toISOString(),
            ]),
            'is_group' => $this->is_group,
            'group_name' => $this->group_name,
            'group_notes' => $this->group_notes,
            'is_join_trip' => (bool) $this->is_join_trip,
            // ช่องทางที่จอง (ClientChannel) — web|app|liff|admin|intake, null = ไม่รู้/ใบจองเก่า
            'source' => $this->source,
            'is_gift' => (bool) $this->is_gift,
            'gift' => $this->when((bool) $this->is_gift, function () use ($request) {
                $viewerIsGiver = $request->user() && $this->giftGiverUserId() === $request->user()->id;

                return [
                    'from_name' => $this->gift_from_name,
                    'message' => $this->gift_message,
                    'claimed' => $this->gift_claimed_at !== null,
                    'claimed_at' => $this->gift_claimed_at?->toISOString(),
                    'viewer_is_giver' => $viewerIsGiver,
                    // โค้ด + ลิงก์แชร์เป็นสิทธิ์รับของขวัญ — เปิดให้เห็นเฉพาะผู้ให้เท่านั้น
                    'code' => $viewerIsGiver ? $this->gift_code : null,
                    'share_url' => $viewerIsGiver ? $this->giftUrl() : null,
                    'is_fully_paid' => $this->isFullyPaid(),
                ];
            }),
            'qr_code' => $this->qr_code,
            // เส้นตายที่ระบบจะยกเลิกการจองอัตโนมัติเพื่อคืนที่นั่ง — มีเฉพาะรายการที่
            // ยังไม่ได้ส่งสลิป (ส่งแล้ว = ถือที่นั่งไว้รอแอดมินตรวจ ไม่มีเส้นตาย)
            // ส่งมาให้ client นับถอยหลังเอง จะได้ไม่ต้อง hardcode TTL ไว้สองที่
            // ใบที่ทีมงานล็อกที่นั่งไว้ให้เดินตาม hold_until แทนสิบนาทีมาตรฐาน — client
            // ที่ยังไม่รู้จัก hold_until ก็ยังนับถอยหลังไปยังเส้นตายที่ถูกต้องอยู่ดี
            'expires_at' => $this->status === 'pending' && $this->slip_ocr_status === null
                ? ($this->hold_until
                    ? $this->hold_until->toISOString()
                    : $this->created_at?->addMinutes(Booking::PENDING_TTL_MINUTES)->toISOString())
                : null,
            // ที่นั่งที่ทีมงานกันไว้ให้ลูกค้า (แอดมินจองแทนแล้วข้ามหน้าชำระเงิน)
            'hold_until' => $this->hold_until?->toISOString(),
            'hold_note' => $this->when(
                (bool) $request->user()?->hasAnyRole(['admin', 'operator']),
                $this->hold_note,
            ),
            // ทริปนี้ให้ผู้เดินทางเซ็นแบบฟอร์มอุทยานไหม — แอป/เว็บโชว์ปุ่ม "เซ็นแบบฟอร์ม"
            // แล้วดึงสถานะจริงจาก GET bookings/{ref}/permit-form (trips ส่วนใหญ่ไม่มี FK นี้
            // จึงไม่มี query เพิ่ม)
            'permit_sign_required' => $this->when(
                $this->relationLoaded('schedule') && $this->schedule?->relationLoaded('trip'),
                fn () => in_array($this->status, ['confirmed', 'pending'], true)
                    && (bool) $this->schedule?->trip?->permitForm?->requiresSignature(),
            ),
            // ทริปนี้ต้องยื่นแบบฟอร์มอุทยานไหม — หน้าแอดมินโชว์ปุ่มโหลด PDF ของใบนี้
            'permit_form_id' => $this->when(
                (bool) $request->user()?->hasAnyRole(['admin', 'operator'])
                    && $this->relationLoaded('schedule') && $this->schedule?->relationLoaded('trip'),
                fn () => $this->schedule?->trip?->permit_form_id,
            ),
            // พาร์ทเนอร์ที่ขายใบนี้ + สถานะคอม — ทีมงานเท่านั้น ลูกค้าไม่ต้องรู้
            'partner' => $this->when(
                $this->partner_id && (bool) $request->user()?->hasAnyRole(['admin', 'operator']),
                fn () => [
                    'id' => $this->partner_id,
                    'code' => $this->partner?->code,
                    'display_name' => $this->partner?->display_name,
                    'source' => $this->partner_source,
                    'commission' => PartnerCommission::where('booking_id', $this->id)
                        ->where('type', PartnerCommission::TYPE_COMMISSION)
                        ->first(['status', 'amount'])?->only(['status', 'amount']),
                ],
            ),
            'checked_in' => $this->checked_in,
            'checked_in_at' => $this->checked_in_at?->toISOString(),
            // บัตรขึ้นรถรายคนที่ผู้เรียกควรเห็น (เจ้าของ = ทุกคน, เพื่อน = ของตัวเอง)
            // ส่งมากับใบจองเพื่อให้แอปเปิดได้ตอนไม่มีสัญญาณ — null สำหรับคนนอกใบจอง
            'check_in_passes' => $this->when(
                ! $this->forStaffList && $request->user() !== null && $this->relationLoaded('passengers'),
                fn () => app(CheckInPassService::class)->passesFor($this->resource, $request->user()),
            ),
            // ปุ่ม "เพิ่มลง Apple Wallet / Google Wallet" — ฝั่งที่ยังไม่ได้ตั้งค่าเป็น false
            'wallet_passes' => $this->when(
                ! $this->forStaffList && $request->user() !== null && $this->relationLoaded('passengers'),
                fn () => WalletPasses::availability(),
            ),
            // มีหน้า "เอกสารและเที่ยวบิน" ให้เปิดไหม (รอบที่บิน หรือไปต่างประเทศ)
            'travel_hub' => $this->when(
                ! $this->forStaffList && $this->relationLoaded('schedule') && $this->schedule?->relationLoaded('trip'),
                fn () => app(TravelHubService::class)->available($this->resource),
            ),
            // "รอตรงไหน" ของคนที่กำลังดู — เพื่อนที่ผูกที่นั่งเห็นจุดของที่นั่งตัวเอง
            // (ขึ้นคนละจุดกับเจ้าของใบได้) ส่งมากับใบจองให้เปิดได้ตอนไม่มีสัญญาณ
            // ต้อง eager-load members มาก่อน (หน้าใบจองเดี่ยว) — หน้ารายการไม่ส่ง กัน N+1
            'meeting_guide' => $this->when(
                ! $this->forStaffList && $request->user() !== null
                    && $this->relationLoaded('passengers') && $this->relationLoaded('members')
                    && $this->relationLoaded('schedule') && $this->schedule?->relationLoaded('pickupPoints'),
                fn () => $this->viewerMeetingGuide($request->user()->id),
            ),
            // ยืนยันแล้วว่าไปกี่คน (ถามก่อนวันเดินทาง)
            'attendance_confirmed_at' => $this->attendance_confirmed_at?->toISOString(),
            // สถานะที่ลูกค้ากดบอกเองที่จุดนัด — อ่านผ่าน freshPickupStatus() เสมอ
            // เพื่อไม่ให้ป้ายของเมื่อวานกลับมาแสดงในเช้าวันเดินทาง
            'pickup_status' => $this->freshPickupStatus(),
            'pickup_status_at' => $this->freshPickupStatus() ? $this->pickup_status_at?->toISOString() : null,
            'pickup_status_eta_minutes' => $this->freshPickupStatus() ? $this->pickup_status_eta_minutes : null,
            'pickup_status_label' => PickupStatusService::label(
                $this->freshPickupStatus(),
                $this->freshPickupStatus() ? $this->pickup_status_eta_minutes : null,
            ),
            // ตอนนี้ควรโชว์ปุ่ม "กำลังไป / ถึงแล้ว / อาจสาย" ไหม — หน้าต่างเวลาเป็นเวลา
            // ไทย ให้เซิร์ฟเวอร์ตัดสิน หน้าจอไม่ต้องคิดวันเอง
            'pickup_status_open' => $this->relationLoaded('schedule')
                && app(PickupStatusService::class)->canReport($this->resource),
            // วันรถมารับตรงช่วงหยุดยาว — รถถึงจุดรับช้ากว่านัดเกือบทุกครั้ง แอปขึ้นป้ายบอก
            // ล่วงหน้า (ชื่อวันหยุดตามภาษาของ request) null = วันปกติ/เดินทางไปแล้ว
            'holiday_rush' => $this->when(
                ! $this->forStaffList && $this->relationLoaded('schedule') && $this->schedule,
                fn () => app(HolidayRushService::class)->forBooking($this->resource),
            ),
            // กติกา "รถรอที่จุดรับได้ไม่เกิน N นาที" — ใบจอง/คู่มือวันเดินทางย้ำก่อนวันเดินทาง
            'pickup_wait' => $this->when(! $this->forStaffList, fn () => PickupWaitPolicy::payloadFor(
                $this->resource->relationLoaded('schedule') && $this->schedule?->relationLoaded('trip')
                    ? $this->schedule->trip
                    : null,
            )),
            'status' => $this->status,
            'can_review' => $this->status === 'confirmed'
                && $this->relationLoaded('schedule')
                && $this->schedule
                && $this->schedule->isReviewAvailable()
                && ! ($this->relationLoaded('review') && $this->review),
            'has_reviewed' => $this->relationLoaded('review') ? (bool) $this->review : null,
            // แอดมินจองให้ลูกค้าจากบัญชีตัวเอง — หน้ารีวิวให้เลือกว่ารีวิวในนามผู้เดินทางคนไหน
            // (รีวิวจะขึ้นชื่อลูกค้า ไม่ใช่ชื่อแอดมิน) บัญชีลูกค้าทั่วไปไม่ได้ฟิลด์นี้
            'review_as' => $this->when(
                $this->relationLoaded('passengers') && $this->isBookedOnBehalfBy($request->user()),
                fn () => $this->passengers
                    ->filter(fn ($p) => trim((string) $p->name) !== '')
                    ->sortBy('id')
                    ->map(fn ($p) => ['passenger_id' => $p->id, 'name' => trim($p->name)])
                    ->values(),
            ),
            'can_modify' => $this->relationLoaded('schedule') && $this->schedule
                ? $this->canBeModified()
                : false,
            'modification_deadline' => $this->relationLoaded('schedule') && $this->schedule
                ? $this->modificationDeadline()?->toISOString()
                : null,
            'can_reschedule' => $this->relationLoaded('schedule') && $this->schedule
                ? $this->canBeRescheduled()
                : false,
            'reschedule_deadline' => $this->relationLoaded('schedule') && $this->schedule
                ? $this->rescheduleDeadline()?->toISOString()
                : null,
            'rescheduled_at' => $this->rescheduled_at?->toISOString(),
            // "standard" = เลื่อนวันปกติ (ครั้งเดียว ก่อน 20 วัน) · "force_majeure" = รอบเดิม
            // ถูกยกเลิกเพราะเหตุสุดวิสัย เลือกรอบใหม่ได้ฟรีภายในกรอบเวลา ไม่กินสิทธิ์ปกติ
            'reschedule_mode' => $this->awaitsNewRound() ? 'force_majeure' : 'standard',
            // รอบใหม่ต้องออกเดินทางไม่เกินวันนี้ — null = ไม่จำกัด (หน้าจอใช้กรองรายการรอบ)
            'reschedule_latest_departure' => $this->awaitsNewRound()
                ? $this->force_majeure_until?->toDateString()
                : null,
            'force_majeure' => ForceMajeureService::customerPayload($this->resource),
            // ส่งต่อที่นั่ง — ผู้เรียกส่งต่อได้ไหม (เจ้าของ = ทุกที่นั่ง, เพื่อนร่วมใบ =
            // ที่นั่งตัวเอง) หน้าจอใช้ตัดสินว่าจะโชว์ปุ่มหรือไม่ null = ไม่เกี่ยวกับผู้เรียก
            'seat_handover' => $this->when(
                ! $this->forStaffList && $request->user() !== null && $this->relationLoaded('schedule') && $this->schedule,
                fn () => app(SeatHandoverService::class)->summaryFor($this->resource, $request->user()),
            ),
            'total_amount' => $this->total_amount,
            // ยอดที่จ่ายด้วยบัตรของขวัญ — หักออกจาก total_amount แล้ว (total_amount = ยอดที่
            // ยังต้องจ่ายเป็นเงิน) ค่าทริปเต็มของใบนี้คือ total_amount + voucher_amount
            'voucher_amount' => (float) $this->voucher_amount,
            // Coin ที่ใช้ลดค่าทริป (1 Coin = 1 บาท) — รวมอยู่ใน discount_amount แล้ว
            'coins_used' => (int) $this->coins_used,
            // แต้มสะสมที่ใช้ลดค่าทริป และยอดบาทที่ลดให้ — รวมอยู่ใน discount_amount แล้ว
            'points_used' => (int) $this->points_used,
            'points_discount' => (float) $this->points_discount,
            'gift_voucher' => $this->when((float) $this->voucher_amount > 0, fn () => [
                'amount' => (float) $this->voucher_amount,
                'restored_amount' => (float) $this->voucher_restored_amount,
            ]),
            // ยอดที่ต้องโอน "ตอนนี้" ของแต่ละรูปแบบการชำระ คำนวณจากหลังบ้านที่เดียว
            // (เว็บ/แอปเคยคำนวณเองคนละสูตร ลูกค้าจึงโอนมาไม่เท่ากัน) ส่งเฉพาะรายการ
            // ที่ยังรอชำระ เพราะรายการที่ยืนยันแล้วอ่านยอดจริงจากฟิลด์ที่บันทึกไว้
            'payment_options' => $this->when(
                $this->status === 'pending' && $this->relationLoaded('schedule') && $this->schedule,
                fn () => PaymentQuote::forBooking($this->resource),
            ),
            // รับเงินด้วยเกตเวย์หรือให้ลูกค้าโอนเอง+แนบสลิป — client ต้องรู้ก่อนวาดหน้าจ่าย
            // ส่งเสมอ ไม่ผูกกับ status เพราะยอดคงเหลือ/ค่างวดจ่ายตอนการจอง confirmed แล้ว
            'payment_gateway' => PaymentGateway::publicConfig(),
            // ส่วนต่าง Flexi-Price ที่ตกลงจ่ายเพิ่ม (เก็บวันเดินทาง) — null เมื่อไม่เข้าร่วม
            'flexi_surcharge' => $this->flexi_surcharge,
            // ชื่อรายการที่แช่ไว้ตอนจองเป็นไทย — หน้าอังกฤษหาคำแปลจากทริป (ข้อความไทยตรงกัน)
            'selected_addons' => $this->tripText('must_know', $this->selected_addons ?? []),
            'addons_total' => $this->addons_total,
            // ตัวเลือกของผู้เดินทางรวมทั้งใบ (อยู่ใน total_amount แล้ว) รายคนอยู่ที่ passengers.options
            'options_total' => (float) $this->options_total,
            'selected_rentals' => $this->tripText('rental_items', $this->selected_rentals ?? []),
            'rentals_total' => $this->rentals_total,
            // ค่าทำ Border Pass รวมทั้งใบ (อยู่ใน total_amount แล้ว)
            'border_pass_total' => (float) $this->border_pass_total,
            // เช่าอุปกรณ์เพิ่มเองหลังจอง — แอปโชว์ปุ่มเมื่อ open (null = ทริปไม่มีของให้เช่า)
            'rental_ordering' => $this->when(
                $this->relationLoaded('schedule') && $this->schedule?->relationLoaded('trip'),
                fn () => app(RentalOrderService::class)->summaryFor($this->resource),
            ),
            // รถรับส่งที่สั่งเพิ่ม (อยู่ใน total_amount แล้ว)
            'transfers_total' => (float) $this->transfers_total,
            // รถรับส่งสนามบิน/โรงแรม — เฉพาะหน้ารายละเอียดที่โหลดบริการของทริปมา (null = ทริปไม่มีบริการ)
            'transfer_ordering' => $this->when(
                $this->relationLoaded('schedule') && $this->schedule?->relationLoaded('trip')
                    && $this->schedule->trip?->relationLoaded('transferServices'),
                fn () => app(TransferBookingService::class)->summaryFor($this->resource),
            ),
            'paid_amount' => $this->paid_amount,
            'waived_amount' => (float) $this->waived_amount,
            // ยอดเพิ่มเติมที่ยังต้องจ่ายบนใบที่ยืนยันแล้ว (แอดมินข้ามการชำระแล้วให้จ่ายทีหลัง
            // หรือเพิ่มของให้ทีหลัง) — client อ่านตัวนี้ตัวเดียว ห้ามคิด total − paid เอง
            // เพราะยอดคงเหลือของมัดจำและงวดที่นัดไว้มีทางจ่ายของมันแยกอยู่แล้ว
            'extra_due' => [
                'amount' => $this->resource->extraDueAmount(),
            ],
            // ยอดที่ต้องจ่ายก่อนขึ้นรถ (ทุกก้อนที่ถึงกำหนด) — แอป/เว็บเตือนข้าง QR ขึ้นรถ
            // หน้าแอดมินมีของตัวเองที่ละเอียดกว่า (admin/boarding-payments) จึงไม่คิดซ้ำในรายการยาว
            'boarding_payment' => $this->when(! $request->is('api/v1/admin/*'), function () use ($request) {
                $boarding = app(BoardingPaymentService::class);
                $due = $boarding->dueAmount($this->resource);

                return [
                    'due' => $due,
                    'blocked' => $due > 0 && $boarding->blocks($this->resource),
                    // หน้าจ่ายที่รวมทุกก้อน — ให้เฉพาะเจ้าของใบ เพื่อนร่วมใบเห็นแค่ว่ายังค้าง
                    // ในรายการไม่สร้างลิงก์ใหม่ (ต้องเขียนฐานข้อมูลทีละใบ) เปิดใบแล้วค่อยได้
                    'pay_url' => $due > 0 && $request->user()?->id === $this->user_id
                        && ($this->payment_token !== null || $request->route('ref') !== null)
                        ? $this->resource->payUrl()
                        : null,
                ];
            }),
            'payment_method' => $this->payment_method,
            'payment_type' => $this->payment_type ?? 'full',
            'installment_count' => $this->installment_count,
            'installment_interval_days' => $this->installment_interval_days,
            'deposit_amount' => $this->deposit_amount,
            'balance_amount' => $this->balance_amount,
            'balance_due_at' => $this->balance_due_at?->toISOString(),
            'balance_paid_at' => $this->balance_paid_at?->toISOString(),
            'balance_payment_ref' => $this->balance_payment_ref,
            'balance_slip_url' => MediaDisk::slipUrl($this->balance_slip_path),
            'balance_transfer_datetime' => $this->balance_transfer_datetime?->toISOString(),
            'payment_ref' => $this->payment_ref,
            'slip_url' => MediaDisk::slipUrl($this->slip_path),
            'slip_ocr_status' => $this->slip_ocr_status,
            'transfer_datetime' => $this->transfer_datetime?->toISOString(),
            'paid_at' => $this->paid_at?->toISOString(),
            'balance_slip_ocr_status' => $this->balance_slip_ocr_status,
            'installment_payments' => $this->when(
                $this->relationLoaded('installmentPayments'),
                fn () => $this->installmentPayments->map(fn ($ip) => [
                    'id' => $ip->id,
                    'installment_no' => $ip->installment_no,
                    'amount' => $ip->amount,
                    'due_date' => $ip->due_date?->toDateString(),
                    'status' => $ip->status,
                    'payment_method' => $ip->payment_method,
                    'slip_url' => MediaDisk::slipUrl($ip->slip_path),
                    'slip_ocr_status' => $ip->slip_ocr_status,
                    'transfer_datetime' => $ip->transfer_datetime?->toISOString(),
                    'paid_at' => $ip->paid_at?->toISOString(),
                ])
            ),
            // สรุปการแบ่งจ่ายกลุ่ม — มีเมื่อ controller โหลด splitShares มาด้วย
            'split' => $this->when(
                $this->relationLoaded('splitShares'),
                fn () => [
                    'enabled' => $this->splitShares->isNotEmpty(),
                    'total_shares' => $this->splitShares->count(),
                    'paid_shares' => $this->splitShares->where('status', 'paid')->count(),
                ]
            ),
            'seats' => BookingSeatResource::collection($this->whenLoaded('seats')),
            'passengers' => BookingPassengerResource::collection($this->whenLoaded('passengers')),
            // ทริปต่างประเทศที่ยังขาดเอกสารเดินทางของใครสักคน — ให้หน้าจอที่แสดง
            // ผู้เดินทางอยู่แล้วเตือนได้ โดยไม่ต้องไล่เช็คทีละคนเอง
            'needs_passport_info' => $this->when(
                $this->relationLoaded('passengers') && $this->relationLoaded('schedule'),
                fn () => $this->needsPassportInfo(),
            ),
            // ลิงก์หน้ากรอกพาสปอร์ตทีหลัง (/booking-passport/) — ให้เว็บมีปุ่มพาไปกรอก
            // ไม่ต้องรอเปิดอีเมล ส่งเฉพาะคนที่เปิดใบจองนี้ได้อยู่แล้ว (เจ้าของ/เพื่อนร่วม
            // ทริป) ซึ่งเท่ากับสิทธิ์ของลิงก์ในอีเมลที่ส่งต่อกันในกลุ่มอยู่แล้ว
            'passport_url' => $this->when(
                // เช็คสิทธิ์ (มี query) ไว้ท้ายสุด — ใบจองส่วนใหญ่ไม่ขาดพาสปอร์ต
                // จึงไม่เพิ่ม query ต่อใบในหน้ารายการ (TripListPerformanceTest)
                $this->relationLoaded('passengers') && $this->relationLoaded('schedule')
                    && $this->status !== 'cancelled'
                    && $request->user()
                    && $this->needsPassportInfo()
                    && $this->isAccessibleByUser($request->user()->id),
                fn () => $this->passportUrl(),
            ),
            // สถานะเอกสารเดินทางแบบละเอียด — ให้หน้าจอเตือนได้ทั้งกรณี "ยังไม่กรอก"
            // และ "กรอกแล้วแต่เล่มจะหมดอายุก่อนเกณฑ์" ซึ่งเป็นคนละเรื่องกัน และ
            // เรื่องหลังโผล่ขึ้นมาเองเมื่อเวลาผ่านไป ไม่ได้ผิดตั้งแต่วันจอง
            'passport' => $this->when(
                $this->relationLoaded('passengers') && $this->relationLoaded('schedule'),
                fn () => app(TravelDocumentService::class)->summary($this->resource),
            ),
            // เอกสารแนบที่ทริปนี้ขอ + ไฟล์ที่แต่ละคนส่งมาแล้ว ส่งมาพร้อมการจอง
            // เลย หน้ารายละเอียดจะได้ไม่ต้องยิงอีกรอบเพียงเพื่อรู้ว่ามีหรือไม่มี
            'documents' => $this->when(
                $this->relationLoaded('passengers')
                    && $this->relationLoaded('documents')
                    && $this->relationLoaded('schedule'),
                fn () => app(BookingDocumentService::class)->payload($this->resource),
            ),
            // หลักฐานการยอมรับเงื่อนไขตอนจอง — เฉพาะหน้ารายละเอียดที่โหลด relation
            // มา IP/เครื่อง/ลายนิ้วมือเปิดให้ทีมงานเท่านั้น ลูกค้าเห็นแค่ข้อความ
            // ที่ตัวเองยอมรับ ฉบับ และเวลา
            'terms_acceptance' => $this->when(
                $this->relationLoaded('termAcceptance'),
                fn () => TermsAcceptanceSummary::forBooking(
                    $this->resource,
                    withDevice: (bool) $request->user()?->hasAnyRole(['admin', 'operator']),
                ),
            ),
            'staff_reviews' => $this->when(
                $this->relationLoaded('staffReviews'),
                fn () => $this->staffReviews->map(fn ($review) => [
                    'id' => $review->id,
                    'staff_user_id' => $review->staff_user_id,
                    'rating' => $review->rating,
                    'comment' => $review->comment,
                    'created_at' => $review->created_at?->toISOString(),
                ])->values(),
            ),
            'cancellation_reason' => $this->cancellation_reason,
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'refund_status' => $this->refund_status,
            'refund_amount' => $this->refund_amount,
            'refunded_at' => $this->refunded_at?->toISOString(),
            'refund_slip_url' => MediaDisk::slipUrl($this->refund_slip_path),
            // ติดตามการคืนเงินทีละขั้น + บัญชีแบบปิดเลข — null = ไม่มีเรื่องคืนเงิน (RefundService)
            'refund' => RefundService::customerPayload($this->resource),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    /** ข้อความที่แช่ไว้ในใบจอง (ชื่อรายการเสริม/ของเช่า) ในภาษาของ request ผ่านคำแปลของทริป */
    private function tripText(string $field, mixed $value): mixed
    {
        $trip = $this->relationLoaded('schedule') && $this->schedule?->relationLoaded('trip')
            ? $this->schedule->trip
            : null;

        return $trip ? $trip->tr($field, $value) : $value;
    }

    /** คู่มือจุดนัดของที่นั่งที่ผู้ดูถือ — null เมื่อปักหมุดเอง/ไม่มีจุด/ยังไม่มีคู่มือ/ขึ้นรถแล้ว */
    private function viewerMeetingGuide(int $userId): ?array
    {
        if ($this->is_join_trip || $this->schedule?->isFlight()) {
            return null;
        }

        $viewer = TripActivityViewer::resolve($this->resource, $userId, app(PickupArrivalService::class));

        // ขึ้นรถครบแล้ว — ไม่มีใครต้องหาจุดรออีก การ์ดในแอปหายไปเอง
        if ($viewer === null || $viewer->boarded) {
            return null;
        }

        return $viewer->point?->meetingGuide();
    }
}
