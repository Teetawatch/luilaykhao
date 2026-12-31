<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\InstallmentPayment;
use App\Models\SmsLog;
use App\Support\AppLocale;
use App\Support\PickupWaitPolicy;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SmsService
{
    /** sms_type ของ SMS "รอบนี้คนไม่ครบ ขอคืนเงินได้" ที่ทีมงานกดส่งเอง */
    public const UNDERFILLED_NOTICE = 'trip_underfilled_notice';

    /** sms_type ของ SMS ที่ระบบส่งเองคู่กับอีเมลแจ้งคนไม่ครบ (D-7) */
    public const UNDERFILLED_WARNING = 'trip_underfilled_warning';

    /** SMS ที่ค้าง/ล้มเหลว ลองส่งซ้ำได้ภายในกี่ชั่วโมงนับจากที่สร้าง */
    public const RETRY_WITHIN_HOURS = 24;

    public function __construct(
        private ThaiBulkSmsClient $client,
    ) {}

    public function sendPaymentConfirmed(Booking $booking, string $paymentType = 'full'): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking, $paymentType) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip']);

            // ข้อความนี้จะค้างอยู่ในเครื่องลูกค้าไปจนถึงวันเดินทาง จึงต้องตอบได้ด้วยตัวเอง
            // ว่าไปทริปไหน วันไหน และกดดูรายละเอียดการเดินทางต่อได้ที่ไหน
            return $this->queueOrSend(
                booking: $booking,
                type: 'payment_confirmed',
                dedupeKey: $paymentType,
                message: sprintf(
                    __('ยืนยันที่นั่งแล้ว %s %s %s ขอบคุณครับ ดูกำหนดการและจุดขึ้นรถ %s'),
                    $this->tripTitle($booking),
                    $this->departureDate($booking),
                    $booking->booking_ref,
                    $this->briefUrl($booking),
                ),
            );
        });
    }

    public function sendInstallmentPaid(Booking $booking, InstallmentPayment $installment): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking, $installment) {
            $booking->loadMissing(['user', 'passengers', 'installmentPayments']);
            $nextInstallmentText = $this->nextInstallmentText($booking, $installment);

            return $this->queueOrSend(
                booking: $booking,
                type: 'installment_paid',
                dedupeKey: 'installment:'.$installment->installment_no,
                message: sprintf(
                    __('รับชำระงวดที่ %d จำนวน %s บาท สำหรับ booking %s แล้ว%s'),
                    $installment->installment_no,
                    $this->money($installment->amount),
                    $booking->booking_ref,
                    $nextInstallmentText,
                ),
            );
        });
    }

    public function sendBookingCancelled(Booking $booking, ?string $reason = null): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking, $reason) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip']);

            $trimmedReason = $this->clip($reason, 60);
            $reasonText = $trimmedReason !== '' ? ' '.__('เหตุผล: :reason', ['reason' => $trimmedReason]) : '';

            return $this->queueOrSend(
                booking: $booking,
                type: 'booking_cancelled',
                dedupeKey: 'default',
                message: sprintf(
                    __('หมายเลขการจอง %s ทริป %s ถูกยกเลิก%s ติดต่อทีมงานหากต้องการความช่วยเหลือ'),
                    $booking->booking_ref,
                    $this->tripTitle($booking),
                    $reasonText,
                ),
            );
        });
    }

    /**
     * รอบถูกเลื่อนเพราะเหตุสุดวิสัย — ข่าวที่ลูกค้าต้องรู้แม้ไม่มีแอปและไม่ได้ผูก LINE
     * (เคยจ่ายเงินไปแล้ว ถ้าไม่รู้ก็จะมายืนรอรถที่ไม่มา)
     */
    public function sendTripPostponed(Booking $booking): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip']);

            return $this->queueOrSend(
                booking: $booking,
                type: 'trip_postponed',
                // ผูกกับครั้งที่เลื่อน — ย้อนแล้วเลื่อนใหม่ (หรือรอบใหม่ถูกเลื่อนซ้ำ) ต้องส่งได้อีก
                dedupeKey: 's'.($booking->force_majeure_schedule_id ?? $booking->schedule_id)
                    .':'.$booking->force_majeure_at?->timestamp,
                message: $booking->isUnderfilledPostponement()
                    ? sprintf(
                        __('ทริป %s %s ไม่ได้ออกเดินทางเนื่องจาก%s เลือกรอบใหม่ฟรีหรือรับเงินคืนเต็มจำนวน ภายใน %s %s'),
                        $this->tripTitle($booking),
                        AppLocale::shortDate($booking->schedule?->departure_date),
                        $this->clip($booking->force_majeure_reason, 40),
                        AppLocale::shortDate($booking->postpone_decide_by),
                        ForceMajeureService::chooseUrl($booking),
                    )
                    : sprintf(
                        __('ทริป %s %s ต้องเลื่อนเนื่องจาก%s ยอดที่ชำระยังอยู่ครบ เลือกรอบใหม่ได้ฟรีถึง %s %s'),
                        $this->tripTitle($booking),
                        AppLocale::shortDate($booking->schedule?->departure_date),
                        $this->clip($booking->force_majeure_reason, 40),
                        AppLocale::shortDate($booking->force_majeure_until),
                        ForceMajeureService::chooseUrl($booking),
                    ),
            );
        });
    }

    /**
     * รอบไม่ได้ออกเพราะคนไม่ครบ — ลูกค้าขอคืนเงิน (หรือเลยกำหนดแล้วระบบคืนให้)
     * แยกจาก booking_cancelled เพราะต้องบอกยอดคืนเต็มจำนวน ไม่ใช่นโยบายยกเลิกปกติ
     */
    public function sendUnderfilledRefund(Booking $booking): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip']);
            $amount = (float) ($booking->refund_amount ?? 0);

            return $this->queueOrSend(
                booking: $booking,
                type: 'trip_refund_requested',
                dedupeKey: 'fm:'.$booking->force_majeure_at?->timestamp,
                message: $amount > 0
                    ? sprintf(
                        __('การจอง %s ยกเลิกแล้ว เราจะคืนเงิน %s บาทเต็มจำนวน%s'),
                        $booking->booking_ref,
                        number_format($amount, 0),
                        $booking->refundAccountSummary()
                            ? __(' เข้าบัญชีที่แจ้งไว้ภายใน 3-7 วันทำการ')
                            : __(' กรุณาแจ้งบัญชีรับเงินคืนในแอป (การจองของฉัน) หรือติดต่อทีมงาน'),
                    )
                    : sprintf(__('การจอง %s ยกเลิกแล้ว ไม่มียอดที่ต้องคืน'), $booking->booking_ref),
            );
        });
    }

    /**
     * เปิดเรื่องคืนเงิน (RefundService::open) — ทริปถูกยกเลิกทั้งรอบ หรือทีมงานคืนเงินรายใบ
     * ลูกค้าที่ไม่มีแอปต้องรู้ว่าทริปไม่ออก และต้องแจ้งบัญชีถึงจะได้เงินคืน
     */
    public function sendRefundOpened(Booking $booking, bool $tripCancelled): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking, $tripCancelled) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip']);
            $needsAccount = $booking->refund_status === RefundService::AWAITING_ACCOUNT;

            return $this->queueOrSend(
                booking: $booking,
                type: 'refund_opened',
                dedupeKey: 'default',
                message: sprintf(
                    __('%sเราจะคืนเงิน %s บาท%s'),
                    $tripCancelled
                        ? sprintf(__('ขออภัย ทริป %s %s ถูกยกเลิก '), $this->tripTitle($booking), AppLocale::shortDate($booking->schedule?->departure_date))
                        : sprintf(__('การจอง %s '), $booking->booking_ref),
                    number_format((float) $booking->refund_amount, 0),
                    $needsAccount
                        ? __(' กรุณาแจ้งบัญชีรับเงินคืนในแอป (การจองของฉัน) หรือติดต่อทีมงาน')
                        : __(' เข้าบัญชีที่แจ้งไว้ ').RefundService::ETA_LABEL,
                ),
            );
        });
    }

    /**
     * ทีมงานย้อนการเลื่อน (กดผิดรอบ) — คนที่ได้ SMS ว่ารอบเลื่อนไปแล้วต้องได้ SMS แก้
     */
    public function sendTripResumed(Booking $booking, int $postponedAt): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking, $postponedAt) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip']);

            return $this->queueOrSend(
                booking: $booking,
                type: 'trip_resumed',
                dedupeKey: 'fm:'.$postponedAt,
                message: sprintf(
                    __('ขออภัยครับ ทริป %s %s เดินทางตามกำหนดเดิม ข้อความเลื่อนรอบก่อนหน้าส่งผิด ไม่ต้องเลือกรอบใหม่ (%s)'),
                    $this->tripTitle($booking),
                    AppLocale::shortDate($booking->schedule?->departure_date),
                    $booking->booking_ref,
                ),
            );
        });
    }

    public function sendTripPostponedReminder(Booking $booking): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip']);

            return $this->queueOrSend(
                booking: $booking,
                type: 'trip_postponed_reminder',
                dedupeKey: $booking->isUnderfilledPostponement()
                    ? 'decide:'.$booking->postpone_decide_by?->toDateString()
                    : 'until:'.$booking->force_majeure_until?->toDateString(),
                message: $booking->isUnderfilledPostponement()
                    ? sprintf(
                        __('การจอง %s ยังไม่ได้เลือกรอบใหม่ เลือกรอบฟรีหรือรับเงินคืนได้ถึง %s ถ้าไม่เลือกเราจะคืนเงินให้ %s'),
                        $booking->booking_ref,
                        AppLocale::shortDate($booking->postpone_decide_by),
                        ForceMajeureService::chooseUrl($booking),
                    )
                    : sprintf(
                        __('การจอง %s ยังไม่ได้เลือกรอบใหม่ เลือกได้ถึง %s ราคาเดิม %s'),
                        $booking->booking_ref,
                        AppLocale::shortDate($booking->force_majeure_until),
                        ForceMajeureService::chooseUrl($booking),
                    ),
            );
        });
    }

    /**
     * แจ้งลูกค้าของรอบที่คนยังไม่ครบ ว่าขอเงินคืนเต็มจำนวนได้ทางไลน์ — ทีมงานกดส่งเอง
     * จากหน้ารอบเสี่ยงไม่ออก ข้อความทั้งก้อนมาจากหน้าแอดมิน (แก้ได้ก่อนส่ง)
     *
     * ผูกกับรอบ: ส่งให้ใบจองเดิมในรอบเดิมได้ครั้งเดียว กดซ้ำไม่เปลืองเครดิตซ้ำ
     */
    public function sendUnderfilledNotice(Booking $booking, string $message): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking, $message) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip']);

            return $this->queueOrSend(
                booking: $booking,
                type: self::UNDERFILLED_NOTICE,
                dedupeKey: self::underfilledNoticeKey($booking->schedule_id),
                message: trim($message),
            );
        });
    }

    /**
     * คู่ของอีเมลแจ้งคนไม่ครบที่ระบบส่งเอง — อีเมลเข้าถังขยะหรือลูกค้าไม่เปิดอ่าน
     * บ่อยจนพึ่งไม่ได้ SMS นี้จึงต้องอ่านจบในตัว: รอบไหน ขาดกี่คน และทำอะไรได้บ้าง
     *
     * ผูกกับรอบเหมือน UNDERFILLED_NOTICE: ใบเดิมในรอบเดิมได้ครั้งเดียว
     */
    public function sendUnderfilledWarning(Booking $booking, int $bookedSeats, int $minSeats, bool $emailed): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking, $bookedSeats, $minSeats, $emailed) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip']);

            return $this->queueOrSend(
                booking: $booking,
                type: self::UNDERFILLED_WARNING,
                dedupeKey: self::underfilledNoticeKey($booking->schedule_id),
                message: sprintf(
                    __('ทริป %s %s ตอนนี้มีผู้ร่วมทริป %d/%d ท่าน รถออกเมื่อครบ %d ท่าน หากรอบนี้ไม่ได้ออก เราคืนเงินเต็มจำนวน ย้ายรอบหรือขอคืนเงินได้เลยที่ไลน์ %s (%s)%s'),
                    $this->tripTitle($booking),
                    AppLocale::shortDate($booking->schedule?->departure_date),
                    $bookedSeats,
                    $minSeats,
                    $minSeats,
                    config('app.support_line_id'),
                    $booking->booking_ref,
                    $emailed ? __(' รายละเอียดส่งทางอีเมลแล้ว') : '',
                ),
            );
        });
    }

    public static function underfilledNoticeKey(int $scheduleId): string
    {
        return 's'.$scheduleId;
    }

    public function sendInstallmentReminder(InstallmentPayment $installment, string $reminderType): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($installment->booking?->user, function () use ($installment, $reminderType) {
            $installment->loadMissing(['booking.user', 'booking.passengers']);
            $booking = $installment->booking;

            if (! $booking) {
                return null;
            }

            $prefix = match ($reminderType) {
                'due_soon' => __('ใกล้ครบกำหนดชำระในอีก 2 วัน'),
                'due_today' => __('ครบกำหนดชำระวันนี้'),
                'overdue' => __('เลยกำหนดชำระแล้ว'),
                default => __('แจ้งเตือนชำระเงิน'),
            };

            return $this->queueOrSend(
                booking: $booking,
                type: 'installment_'.$reminderType,
                dedupeKey: 'installment:'.$installment->installment_no.':'.$installment->due_date?->toDateString(),
                message: sprintf(
                    __('%s งวดที่ %d จำนวน %s บาท booking %s กำหนด %s ชำระที่ %s'),
                    $prefix,
                    $installment->installment_no,
                    $this->money($installment->amount),
                    $booking->booking_ref,
                    AppLocale::shortDate($installment->due_date),
                    $this->payUrl($booking),
                ),
            );
        });
    }

    public function sendDepositPaid(Booking $booking): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip']);

            $balance = (float) ($booking->balance_amount ?? 0);
            $due = AppLocale::shortDate($booking->balance_due_at);

            return $this->queueOrSend(
                booking: $booking,
                type: 'deposit_paid',
                dedupeKey: 'default',
                message: sprintf(
                    __('รับมัดจำ %s บาทแล้ว %s ยอดคงเหลือ %s บาท ครบกำหนด %s ชำระที่ %s'),
                    $this->money($booking->deposit_amount),
                    $booking->booking_ref,
                    $this->money($balance),
                    $due,
                    $this->payUrl($booking),
                ),
            );
        });
    }

    public function sendBalanceDueReminder(Booking $booking): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip']);

            $due = AppLocale::shortDate($booking->balance_due_at);

            return $this->queueOrSend(
                booking: $booking,
                type: 'balance_due_reminder',
                dedupeKey: $booking->balance_due_at?->toDateString() ?? 'default',
                message: sprintf(
                    __('เตือนชำระยอดคงเหลือ %s บาท %s ภายใน %s ชำระที่ %s'),
                    $this->money($booking->balance_amount),
                    $booking->booking_ref,
                    $due,
                    $this->payUrl($booking),
                ),
            );
        });
    }

    /**
     * ยอดที่ต้องชำระก่อนขึ้นรถ — [daysLeft] null = ทีมงานกดส่งลิงก์เอง
     */
    public function sendBoardingPaymentDue(Booking $booking, float $due, ?int $daysLeft = null): ?SmsLog
    {
        return AppLocale::withUser($booking->user, function () use ($booking, $due, $daysLeft) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip']);
            $departure = $booking->schedule?->departure_date?->toDateString() ?? 'default';

            return $this->queueOrSend(
                booking: $booking,
                type: 'boarding_payment_due',
                dedupeKey: $daysLeft === null ? 'manual:'.now('Asia/Bangkok')->toDateString() : "{$departure}:{$daysLeft}",
                message: $daysLeft === 1
                    ? sprintf(
                        __('พรุ่งนี้เดินทาง %s ยังค้างชำระ %s บาท กรุณาชำระก่อนขึ้นรถที่ %s'),
                        $booking->booking_ref,
                        $this->money($due),
                        $this->payUrl($booking),
                    )
                    : sprintf(
                        __('การจอง %s ยังค้างชำระ %s บาท กรุณาชำระให้ครบก่อนขึ้นรถที่ %s'),
                        $booking->booking_ref,
                        $this->money($due),
                        $this->payUrl($booking),
                    ),
            );
        });
    }

    public function sendBalancePaid(Booking $booking): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip']);

            return $this->queueOrSend(
                booking: $booking,
                type: 'balance_paid',
                dedupeKey: 'default',
                message: sprintf(
                    __('รับชำระครบแล้ว %s บาท %s ขอบคุณครับ ดูกำหนดการและจุดขึ้นรถ %s'),
                    $this->money($booking->balance_amount),
                    $booking->booking_ref,
                    $this->briefUrl($booking),
                ),
            );
        });
    }

    /** รอบนี้มีรถมารับที่จุดรับจริงไหม — รอบเครื่องบินและจอยทริปไปเจอกันเอง */
    private function hasVanPickup(Booking $booking): bool
    {
        return ! $booking->is_join_trip && ! $booking->schedule?->isFlight();
    }

    public function sendDepartureReminder(Booking $booking, int $daysBefore): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking, $daysBefore) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip', 'pickupPoint']);

            return $this->queueOrSend(
                booking: $booking,
                type: 'departure_reminder',
                // ใบที่ย้ายรอบมาแล้วต้องได้เตือนของรอบใหม่ด้วย — ใบที่ไม่เคยย้ายคงคีย์เดิมไว้
                dedupeKey: $daysBefore.'_days_before'
                    .($booking->roundChangedAt() ? ':s'.$booking->schedule_id : ''),
                // กติการถรอได้ไม่เกิน N นาที (PickupWaitPolicy) — SMS คือช่องทางเดียวที่ถึง
                // ลูกค้าที่ไม่มีแอปและไม่ได้ใช้ LINE รอบเครื่องบิน/จอยทริปไม่มีรถมารับ ไม่ต้องบอก
                // ทริปที่แอดมินไม่ใช้กติกานี้ก็ไม่ต้องบอกเช่นกัน
                message: $this->hasVanPickup($booking) && PickupWaitPolicy::appliesTo($booking->schedule)
                    ? sprintf(
                        __('อีก %d วันถึงทริป %s %s จุดนัดพบ %s มาก่อนเวลานัด 10 นาที รถรอไม่เกิน %d นาที ใบเดินทาง %s'),
                        $daysBefore,
                        $this->tripTitle($booking),
                        $this->departureDate($booking),
                        $this->meetingPoint($booking),
                        PickupWaitPolicy::minutes(),
                        $this->briefUrl($booking),
                    )
                    : sprintf(
                        __('อีก %d วันถึงทริป %s %s จุดนัดพบ %s ใบเดินทาง %s'),
                        $daysBefore,
                        $this->tripTitle($booking),
                        $this->departureDate($booking),
                        $this->meetingPoint($booking),
                        $this->briefUrl($booking),
                    ),
            );
        });
    }

    /**
     * ลิงก์ "เปิดใช้บัญชี" สำหรับใบจองที่ทีมงานเปิดให้แทนลูกค้า — ลูกค้ายังไม่มี
     * รหัสผ่าน จึงเข้าแอปมาดูใบจองของตัวเองไม่ได้จนกว่าจะกดลิงก์นี้
     *
     * ส่งทาง SMS เท่านั้นโดยตั้งใจ: บัญชีแบบนี้ส่วนใหญ่ไม่มีอีเมลจริงในระบบ และ
     * การที่ลิงก์ไปโผล่ในเครื่องที่ถือเบอร์นั้นอยู่ คือสิ่งที่ยืนยันว่าเป็นเจ้าของจริง
     */
    public function sendAccountClaimLink(Booking $booking, string $url, string $dedupeKey = 'default', bool $selfBooked = false): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking, $url, $dedupeKey, $selfBooked) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip']);

            return $this->queueOrSend(
                booking: $booking,
                type: 'account_claim',
                dedupeKey: $dedupeKey,
                message: sprintf(
                    // ลูกค้าที่จองเองจากลิงก์กรอกข้อมูลไม่ได้คุยกับทีมงาน — "ทีมงานเปิดให้"
                    // จะทำให้เขาสงสัยว่ามีใครจองซ้อนให้อีกใบหรือเปล่า
                    $selfBooked
                        ? __('ยืนยันการจอง %s ทริป %s แล้ว เปิดใช้บัญชีเพื่อดูในแอป %s')
                        : __('ทีมงานเปิดการจอง %s ทริป %s ให้คุณแล้ว เปิดใช้บัญชีเพื่อดูในแอป %s'),
                    $booking->booking_ref,
                    $this->tripTitle($booking),
                    $url,
                ),
            );
        });
    }

    /**
     * ลิงก์ "ใบเดินทาง" ก่อนถึงวันเดินทาง
     *
     * ช่องทางหลักของลูกค้าที่ทีมงานเปิดใบจองแทนให้ — บัญชีกลุ่มนี้ส่วนใหญ่ไม่มี
     * อีเมลจริงในระบบ (ได้ที่อยู่ปลอม manual_...@luilaykhao.com ติดตัวมา) และ
     * ไม่ได้โหลดแอป SMS หนึ่งข้อความที่พาไปหน้าเดียวจึงเป็นทางเดียวที่ถึงตัวจริง
     *
     * [$dedupeKey] แยกฉบับแรกออกจากฉบับ "อัปเดต" เมื่อข้อมูลรอบเปลี่ยน
     */
    public function sendTripBrief(Booking $booking, string $url, string $dedupeKey = 'default'): ?SmsLog
    {
        // ข้อความ SMS ในภาษาของเจ้าของการจอง (users.locale) — ลูกค้าไทยได้ข้อความเดิม
        return AppLocale::withUser($booking->user, function () use ($booking, $url, $dedupeKey) {
            $booking->loadMissing(['user', 'passengers', 'schedule.trip']);

            return $this->queueOrSend(
                booking: $booking,
                type: 'trip_brief',
                dedupeKey: $dedupeKey,
                message: sprintf(
                    __('ใบเดินทาง %s %s จุดขึ้นรถ กำหนดการ และเบอร์ทีมงานดูได้ที่ %s'),
                    $this->tripTitle($booking),
                    $this->departureDate($booking),
                    $url,
                ),
            );
        });
    }

    public function sendPending(int $limit = 100): int
    {
        if (! $this->isConfigured()) {
            Log::info('SMS pending send skipped: ThaiBulkSMS is not enabled or configured.');

            return 0;
        }

        $sent = 0;

        SmsLog::whereIn('status', ['pending', 'failed'])
            ->whereIn('sms_type', $this->sendableSmsTypes())
            ->where('attempts', '<', 3)
            // ข้อความที่ค้างนานกว่านี้หมดความหมายแล้ว (ยืนยันจองของทริปที่จบไปแล้ว
            // เตือนจ่ายงวดที่เลยมาแล้ว) — ส่งตอนนี้มีแต่ทำให้ลูกค้างง ปล่อยค้างไว้เป็นหลักฐาน
            ->where('created_at', '>=', now()->subHours(self::RETRY_WITHIN_HOURS))
            ->where(function ($query) {
                $query->whereNull('scheduled_at')
                    ->orWhere('scheduled_at', '<=', now());
            })
            ->orderBy('scheduled_at')
            ->limit($limit)
            ->get()
            ->each(function (SmsLog $log) use (&$sent) {
                if ($this->dispatch($log)) {
                    $sent++;
                }
            });

        return $sent;
    }

    private function queueOrSend(Booking $booking, string $type, string $dedupeKey, string $message): ?SmsLog
    {
        try {
            if (! in_array($type, $this->sendableSmsTypes(), true)) {
                return SmsLog::firstOrCreate(
                    [
                        'booking_id' => $booking->id,
                        'provider' => 'thaibulksms',
                        'sms_type' => $type,
                        'dedupe_key' => $dedupeKey,
                    ],
                    [
                        'recipient' => null,
                        'message' => $message,
                        'status' => 'skipped',
                        'error_message' => 'SMS type is disabled.',
                        'scheduled_at' => now(),
                    ],
                );
            }

            $recipient = $this->recipientFor($booking);

            if (! $recipient) {
                return SmsLog::firstOrCreate(
                    [
                        'booking_id' => $booking->id,
                        'provider' => 'thaibulksms',
                        'sms_type' => $type,
                        'dedupe_key' => $dedupeKey,
                    ],
                    [
                        'recipient' => null,
                        'message' => $message,
                        'status' => 'skipped',
                        'error_message' => 'No customer phone number available.',
                        'scheduled_at' => now(),
                    ],
                );
            }

            $log = SmsLog::firstOrCreate(
                [
                    'booking_id' => $booking->id,
                    'provider' => 'thaibulksms',
                    'sms_type' => $type,
                    'dedupe_key' => $dedupeKey,
                ],
                [
                    'recipient' => $recipient,
                    'message' => Str::limit($message, 450, ''),
                    'status' => 'pending',
                    'scheduled_at' => now(),
                ],
            );

            if ($log->wasRecentlyCreated && $this->isConfigured()) {
                $this->dispatch($log);
            }

            return $log;
        } catch (\Throwable $e) {
            Log::error('Failed to queue SMS', [
                'booking_id' => $booking->id,
                'sms_type' => $type,
                'dedupe_key' => $dedupeKey,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function dispatch(SmsLog $log): bool
    {
        try {
            $result = $this->client->send($log->recipient, $log->message);
            $providerId = data_get($result, 'body.id')
                ?? data_get($result, 'body.message_id')
                ?? data_get($result, 'body.data.0.id');

            $log->update([
                'status' => $result['ok'] ? 'sent' : 'failed',
                'attempts' => $log->attempts + 1,
                'request_payload' => $result['payload'],
                'response_payload' => $result['body'],
                'provider_message_id' => $providerId,
                'sent_at' => $result['ok'] ? now() : null,
                'failed_at' => $result['ok'] ? null : now(),
                'error_message' => $result['ok'] ? null : 'ThaiBulkSMS returned HTTP '.$result['status'],
            ]);

            return $result['ok'];
        } catch (\Throwable $e) {
            $log->update([
                'status' => 'failed',
                'attempts' => $log->attempts + 1,
                'failed_at' => now(),
                'error_message' => $e->getMessage(),
            ]);

            Log::error('Failed to send SMS', [
                'sms_log_id' => $log->id,
                'booking_id' => $log->booking_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function isConfigured(): bool
    {
        $config = config('services.thaibulksms');

        return (bool) $config['enabled']
            && filled($config['api_key'])
            && filled($config['api_secret'])
            && filled($config['sender']);
    }

    /**
     * ชนิดข้อความที่ยิงจริง — ที่ไม่อยู่ในลิสต์จะถูกบันทึกเป็น skipped เฉย ๆ
     *
     * `booking_created` ตั้งใจไม่ส่ง: ตอนเพิ่งกดจองลูกค้ายังอยู่หน้าจอ และมีทั้ง
     * อีเมลกับ push อยู่แล้ว ไม่คุ้มค่าเครดิต SMS
     */
    private function sendableSmsTypes(): array
    {
        return [
            'payment_confirmed',
            'installment_paid',
            'installment_due_soon',
            'installment_due_today',
            'installment_overdue',
            'booking_cancelled',
            'departure_reminder',
            'deposit_paid',
            'balance_due_reminder',
            'boarding_payment_due',
            'balance_paid',
            'account_claim',
            'trip_brief',
            'trip_postponed',
            'trip_postponed_reminder',
            'trip_resumed',
            'trip_refund_requested',
            'refund_opened',
            self::UNDERFILLED_NOTICE,
            self::UNDERFILLED_WARNING,
        ];
    }

    public function recipientFor(Booking $booking): ?string
    {
        // ผู้เดินทางคนแรกที่ไม่ได้กรอกเบอร์ ต้องไม่ทำให้ใบนั้นหลุดจาก SMS ทุกฉบับ —
        // ถอยไปใช้เบอร์ของบัญชีที่จอง
        $phone = $booking->passengers->first()?->phone ?: $booking->user?->phone;
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '66'.substr($digits, 1);
        }

        if (str_starts_with($digits, '66')) {
            return $digits;
        }

        return $digits;
    }

    private function tripTitle(Booking $booking): string
    {
        return $this->clip($booking->schedule?->trip?->tr('title'), 45) ?: __('ทริปของคุณ');
    }

    private function departureDate(Booking $booking): string
    {
        // แสดงวัน-เวลาออกรถจริง (เช่น 12/06/2026 23:30 น.) ถ้ารอบนั้นกำหนดไว้
        return $booking->schedule?->departureLabelShortLocalized() ?? '-';
    }

    private function meetingPoint(Booking $booking): string
    {
        $name = $booking->pickupPoint?->name
            ?? $booking->schedule?->trip?->tr('departure_point');

        return $this->clip($name, 45) ?: __('ตามรายละเอียดการจอง');
    }

    /**
     * ลิงก์ "ใบเดินทาง" สาธารณะ /t/{token} — เปิดได้โดยไม่ต้องล็อกอินตั้งแต่วันที่จอง
     * และอัปเดตตัวเองจนถึงวันเดินทาง (กำหนดการ จุดขึ้นรถ ของที่ต้องเตรียม ยอดค้าง
     * เพิ่มลงปฏิทิน แล้ว QR เช็คอินตอนใกล้วัน)
     *
     * ไม่ใช่หน้าติดตามรถ /track/ — หน้านั้นมีประโยชน์แค่วันรถออก ก่อนหน้านั้น
     * ลูกค้าที่กดจาก SMS ยืนยันจะเจอแค่ "จะติดตามรถได้ในวันออกเดินทาง" ใบเดินทาง
     * มีปุ่มไปหน้าติดตามรถให้อยู่แล้วเมื่อถึงวัน
     */
    private function briefUrl(Booking $booking): string
    {
        return $booking->briefUrl();
    }

    /** ลิงก์หน้าชำระเงินสาธารณะ /pay/{token} — ตัวเดียวกับที่อีเมลแจ้งยอดค้างใช้ */
    private function payUrl(Booking $booking): string
    {
        return $booking->payUrl();
    }

    /**
     * ตัดข้อความอิสระ (ชื่อทริป จุดนัดพบ เหตุผลยกเลิกที่แอดมินพิมพ์เอง) ให้สั้นพอ
     * ไม่งั้นมันจะดันลิงก์ท้ายข้อความให้ตกขอบตอน [queueOrSend] ตัดที่ 450 ตัวอักษร
     */
    private function clip(?string $value, int $max): string
    {
        return Str::limit(trim((string) $value), $max, '');
    }

    /** 1500 -> "1,500" แต่ 1500.50 -> "1,500.50" — ทศนิยมลอย ๆ กินเครดิต SMS เปล่า ๆ */
    private function money(mixed $amount): string
    {
        $value = (float) $amount;

        return number_format($value, fmod($value, 1) === 0.0 ? 0 : 2);
    }

    private function nextInstallmentText(Booking $booking, ?InstallmentPayment $currentInstallment = null): string
    {
        $installments = $booking->installmentPayments;

        if ($installments->isEmpty()) {
            return '';
        }

        $nextInstallment = $installments
            ->filter(function (InstallmentPayment $installment) use ($currentInstallment) {
                if ($installment->status === 'paid') {
                    return false;
                }

                return ! $currentInstallment
                    || $installment->installment_no > $currentInstallment->installment_no;
            })
            ->sortBy('installment_no')
            ->first();

        if (! $nextInstallment) {
            return __(' ชำระครบทุกงวดแล้ว');
        }

        return sprintf(
            __(' งวดถัดไปงวดที่ %d จำนวน %s บาท กำหนด %s ชำระที่ %s'),
            $nextInstallment->installment_no,
            $this->money($nextInstallment->amount),
            AppLocale::shortDate($nextInstallment->due_date),
            $this->payUrl($booking),
        );
    }
}
