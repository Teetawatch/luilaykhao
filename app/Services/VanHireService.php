<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\SmartNotification;
use App\Models\TransferBooking;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\VanHire;
use App\Models\VanHirePackage;
use App\Support\MediaDisk;
use App\Support\PaymentGateway;
use App\Support\SlipStatus;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * เหมารถตู้พร้อมคนขับรายวัน — บริการแยกจากทริป ลูกค้าไม่ต้องมีใบจองทริป
 *
 * ลูกค้าขอ (requested) → ทีมงานเช็กรถว่างแล้วยืนยันราคา (awaiting_payment, จ่ายภายใน
 * payment_hours) → ลูกค้าจ่าย: แนบสลิปรอทีมงานตรวจ (payment_review) หรือ Beam ยืนยันเอง
 * → confirmed → ทีมงานจัดรถ+คนขับ ที่มีใบอนุญาตครบเท่านั้น (TransportCompliance เดียวกับ
 * รถรับส่ง) → completed (ทีมงานปิด หรือปิดเองหลังวันสุดท้าย)
 *
 * เงินเข้าบัญชีบริษัททั้งหมด (PromptPay/Beam) — การคืนเงินเป็นการโอนคืนด้วยมือ
 * (refund_status pending → refunded) เหมือนที่พัก
 */
class VanHireService
{
    public function __construct(
        private PromptPayService $promptPay,
        private TransferBookingService $transfers,
    ) {}

    // ─── ลูกค้า ────────────────────────────────────────────────────────────

    /** @return Collection<int, VanHirePackage> */
    public function activePackages(): Collection
    {
        return VanHirePackage::active()->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * ขอเหมารถ — ยังไม่จองรถ ทีมงานเช็กว่างแล้วยืนยันราคาก่อน
     *
     * @param  array<string, mixed>  $data  ผ่าน validation ของ controller แล้ว
     *
     * @throws \Exception ข้อความไทยพร้อมโชว์ลูกค้า
     */
    public function request(User $user, array $data): VanHire
    {
        $package = VanHirePackage::active()->find((int) $data['van_hire_package_id']);
        if (! $package) {
            throw new \Exception('แพ็กเกจนี้ปิดรับแล้ว');
        }

        $start = Carbon::parse($data['start_date'], 'Asia/Bangkok')->startOfDay();
        $days = (int) $data['days'];
        $today = now('Asia/Bangkok')->startOfDay();

        if ($start->lt($today->copy()->addDays($package->min_days_ahead))) {
            throw new \Exception(__('ต้องขอล่วงหน้าอย่างน้อย :days วัน', ['days' => $package->min_days_ahead]));
        }
        if ($days < $package->min_days || $days > $package->max_days) {
            throw new \Exception(__('เหมาได้ :min–:max วัน', ['min' => $package->min_days, 'max' => $package->max_days]));
        }
        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $data['start_time'])) {
            throw new \Exception('เวลารับไม่ถูกต้อง');
        }
        if (! $package->serves((float) $data['pickup_lat'], (float) $data['pickup_lng'])) {
            throw new \Exception('จุดรับอยู่นอกพื้นที่ให้บริการของแพ็กเกจนี้ ทักทีมงานเพื่อสอบถามได้');
        }

        $tier = $package->tier((string) $data['vehicle_key']);
        if (! $tier) {
            throw new \Exception('ขนาดรถที่เลือกไม่มีแล้ว');
        }
        $translated = collect($package->tr('vehicle_tiers', $package->vehicleTiers()));
        $label = $translated->firstWhere('key', $tier['key'])['label'] ?? $tier['label'];
        $passengers = (int) $data['passengers'];
        $luggage = (int) ($data['luggage'] ?? 0);
        if ($passengers > $tier['max_passengers']) {
            throw new \Exception(__(':vehicle นั่งได้ไม่เกิน :count คน เลือกรถคันใหญ่ขึ้น', ['vehicle' => $label, 'count' => $tier['max_passengers']]));
        }
        if ($tier['max_luggage'] !== null && $luggage > $tier['max_luggage']) {
            throw new \Exception(__(':vehicle ใส่กระเป๋าใหญ่ได้ไม่เกิน :count ใบ เลือกรถคันใหญ่ขึ้น', ['vehicle' => $label, 'count' => $tier['max_luggage']]));
        }

        $open = VanHire::where('user_id', $user->id)->whereIn('status', VanHire::OPEN_STATUSES)->count();
        if ($open >= (int) config('van_hire.max_open_per_user', 3)) {
            throw new \Exception('มีคำขอเหมารถที่ยังเปิดอยู่หลายใบแล้ว ปิดหรือยกเลิกใบเก่าก่อน');
        }

        // ค่าค้างคืนคนขับ — เหมาหลายวันและลูกค้าบอกว่าคนขับต้องค้างคืน = (วัน − 1) คืน
        $overnightFee = $package->overnightFee();
        $nights = $overnightFee !== null && $days > 1 && filter_var($data['driver_overnight'] ?? false, FILTER_VALIDATE_BOOLEAN)
            ? $days - 1
            : 0;
        $overnightTotal = $nights * ($overnightFee ?? 0);

        $hire = VanHire::create([
            'ref' => VanHire::generateRef(),
            'van_hire_package_id' => $package->id,
            'user_id' => $user->id,
            'start_date' => $start->toDateString(),
            'end_date' => $start->copy()->addDays($days - 1)->toDateString(),
            'days' => $days,
            'start_time' => $data['start_time'],
            'pickup_name' => trim((string) $data['pickup_name']),
            'pickup_address' => filled($data['pickup_address'] ?? null) ? trim((string) $data['pickup_address']) : null,
            'pickup_lat' => (float) $data['pickup_lat'],
            'pickup_lng' => (float) $data['pickup_lng'],
            'itinerary' => filled($data['itinerary'] ?? null) ? trim((string) $data['itinerary']) : null,
            'passengers' => $passengers,
            'luggage' => $luggage,
            'vehicle_key' => $tier['key'],
            'vehicle_label' => $tier['label'],
            'price_per_day' => $tier['price'],
            'price_per_day_max' => $tier['price_max'] ?? null,
            'overnight_nights' => $nights,
            'overnight_fee' => $nights > 0 ? $overnightFee : null,
            // ช่วงราคา: ยอดตอนขอคิดจากราคาต่ำสุด ทีมงานยืนยันราคาสุดท้ายตอนรับคำขอ
            'total_amount' => round($tier['price'] * $days + $overnightTotal, 2),
            'contact_name' => trim((string) $data['contact_name']),
            'contact_phone' => trim((string) $data['contact_phone']),
            'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
            'status' => VanHire::STATUS_REQUESTED,
        ]);

        $this->notifyTeam($hire, 'van_hire_requested', 'มีคำขอเหมารถตู้ใหม่',
            "{$hire->ref} · {$hire->vehicle_label} {$hire->days} วัน เริ่ม ".$hire->start_date->format('d/m/Y')
            .' · ฿'.number_format((float) $hire->total_amount)
            .($hire->totalAmountMax() !== null ? '–'.number_format($hire->totalAmountMax()) : '')
            .($nights > 0 ? " (รวมค่าค้างคืนคนขับ {$nights} คืน)" : '')
            .' เช็กรถว่างแล้วยืนยันราคาให้ลูกค้า');

        return $hire;
    }

    /**
     * ข้อมูลโอนเงิน PromptPay ของใบที่รอจ่าย
     *
     * @return array<string, mixed>
     */
    public function paymentInfo(VanHire $hire): array
    {
        $amount = round((float) $hire->total_amount, 2);
        $payload = $this->promptPay->buildPayload((string) config('payment.promptpay_id'), $amount);

        return [
            'ref' => $hire->ref,
            'amount' => $amount,
            'payment_due_at' => $hire->payment_due_at?->toISOString(),
            'qr_payload' => $payload,
            'qr_data_uri' => $this->promptPay->qrDataUri($payload),
            'promptpay_id' => config('payment.promptpay_id_display'),
            'merchant_name' => config('payment.merchant_name'),
            'bank_name' => config('payment.bank_name'),
            'bank_account' => config('payment.bank_account'),
            'bank_holder' => config('payment.bank_holder'),
            'support_phone' => config('payment.support_phone'),
            'payment_gateway' => PaymentGateway::publicConfig(),
        ];
    }

    /**
     * แนบสลิป — ไม่มี OCR ทีมงานตรวจยอดแล้วยืนยัน (/admin/van-hires)
     *
     * @throws \Exception
     */
    public function submitSlip(VanHire $hire, UploadedFile $slip): VanHire
    {
        if ($hire->status !== VanHire::STATUS_AWAITING_PAYMENT) {
            throw new \Exception(match ($hire->status) {
                VanHire::STATUS_PAYMENT_REVIEW => 'ได้รับสลิปแล้ว ทีมงานกำลังตรวจสอบอยู่ครับ',
                VanHire::STATUS_CONFIRMED, VanHire::STATUS_COMPLETED => 'ใบนี้ชำระเงินเรียบร้อยแล้ว',
                VanHire::STATUS_REQUESTED => 'รอทีมงานยืนยันรถว่างก่อน แล้วค่อยชำระเงินนะครับ',
                default => 'ใบนี้ปิดไปแล้ว',
            });
        }
        if ($hire->payment_due_at && $hire->payment_due_at->isPast()) {
            throw new \Exception('เลยเวลาชำระเงินแล้ว กรุณาส่งคำขอใหม่');
        }

        $path = $slip->store('slips/van-hires/'.date('Y/m'), MediaDisk::slipDisk());

        $claimed = DB::transaction(function () use ($hire, $path) {
            $locked = VanHire::lockForUpdate()->find($hire->id);
            if (! $locked || $locked->status !== VanHire::STATUS_AWAITING_PAYMENT) {
                return null;
            }

            $locked->update([
                'slip_path' => $path,
                'slip_status' => SlipStatus::PENDING,
                'slip_uploaded_at' => now(),
                'slip_reject_reason' => null,
                'status' => VanHire::STATUS_PAYMENT_REVIEW,
                'payment_method' => 'promptpay',
                'payment_ref' => 'VANPAY-'.strtoupper(uniqid()),
            ]);

            return $locked;
        });

        if (! $claimed) {
            throw new \Exception('ได้รับสลิปแล้ว ทีมงานกำลังตรวจสอบอยู่ครับ');
        }

        $this->notifyTeam($claimed, 'van_hire_slip_review', 'สลิปค่าเหมารถตู้รอตรวจสอบ',
            "{$claimed->ref} ฿".number_format((float) $claimed->total_amount).' แนบสลิปแล้ว กรุณาตรวจยอดและยืนยัน');

        return $claimed->fresh();
    }

    /**
     * ยอดคืนถ้ายกเลิกตอนนี้ — นับวันก่อนวันใช้รถตามเวลาไทย
     *
     * @return array{refund_amount: float, refund_percent: int, paid_amount: float, days_before: int, needs_review: bool}
     */
    public function cancellationPreview(VanHire $hire): array
    {
        // แนบสลิปแล้วแต่ยังไม่ได้ตรวจ — ถือว่าจ่ายแล้วไว้ก่อน ทีมงานเช็กสลิปตอนโอนคืน
        $paid = match (true) {
            $hire->isPaid() => (float) $hire->paid_amount,
            $hire->status === VanHire::STATUS_PAYMENT_REVIEW => (float) $hire->total_amount,
            default => 0.0,
        };
        $days = (int) now('Asia/Bangkok')->startOfDay()->diffInDays($hire->start_date->copy()->startOfDay(), false);
        $percent = $paid > 0 ? $this->refundPercent($days) : 0;

        return [
            'refund_amount' => round($paid * $percent / 100, 2),
            'refund_percent' => $percent,
            'paid_amount' => $paid,
            'days_before' => max(0, $days),
            'needs_review' => $hire->status === VanHire::STATUS_PAYMENT_REVIEW,
        ];
    }

    /**
     * ลูกค้ายกเลิกเอง — ยังไม่จ่าย = ยกเลิกเฉย ๆ, จ่ายแล้ว = คืนตามนโยบาย (ทีมงานโอนคืน)
     *
     * @throws \Exception
     */
    public function cancelByCustomer(VanHire $hire, ?string $reason = null): VanHire
    {
        if (! $hire->canCancel()) {
            throw new \Exception('ใบนี้ยกเลิกเองไม่ได้แล้ว ติดต่อทีมงานได้เลยครับ');
        }

        $preview = $this->cancellationPreview($hire);
        $hire = $this->close($hire, VanHire::STATUS_CANCELLED, 'customer', filled($reason) ? $reason : 'ลูกค้ายกเลิกเอง', $preview['refund_amount']);

        $refundText = $preview['refund_amount'] > 0
            ? ' ต้องโอนคืน ฿'.number_format($preview['refund_amount'], 2)
            : '';
        $this->notifyTeam($hire, 'van_hire_cancelled_by_customer', 'ลูกค้ายกเลิกเหมารถตู้',
            "{$hire->ref} ยกเลิกโดยลูกค้า".$refundText.($hire->isAssigned() ? ' — แจ้งคนขับ/พาร์ทเนอร์ด้วย' : ''));

        return $hire;
    }

    // ─── ทีมงาน ────────────────────────────────────────────────────────────

    /**
     * ยืนยันรถว่าง + ราคา — ราคาปรับได้ (ระยะไกล ค่าทางด่วน ฯลฯ) แล้วลูกค้ามีเวลาจ่าย
     *
     * @throws \Exception
     */
    public function accept(VanHire $hire, ?float $total = null, ?string $note = null): VanHire
    {
        if ($hire->status !== VanHire::STATUS_REQUESTED) {
            throw new \Exception('ใบนี้ไม่ได้รอการยืนยันแล้ว');
        }

        $due = $this->paymentDeadline($hire);
        if ($due === null) {
            throw new \Exception('ใกล้เวลาใช้รถเกินไปที่จะรอโอนเงิน ปฏิเสธหรือคุยกับลูกค้าโดยตรง');
        }

        $amount = $total !== null ? round($total, 2) : (float) $hire->total_amount;
        if ($amount <= 0) {
            throw new \Exception('ราคาต้องมากกว่า 0');
        }

        $hire->update([
            'status' => VanHire::STATUS_AWAITING_PAYMENT,
            'total_amount' => $amount,
            'quote_note' => filled($note) ? trim((string) $note) : null,
            'quoted_at' => now(),
            'payment_due_at' => $due,
        ]);

        $this->notifyCustomer($hire, 'van_hire_quoted', 'รถว่าง ยืนยันการเหมารถตู้ได้เลย',
            "{$hire->ref} ราคา ฿".number_format($amount, 2).' ชำระภายใน '
            .$due->copy()->timezone('Asia/Bangkok')->format('d/m/Y H:i').' น. เพื่อจองรถไว้');

        return $hire->refresh();
    }

    public function decline(VanHire $hire, string $reason): VanHire
    {
        if (! in_array($hire->status, [VanHire::STATUS_REQUESTED, VanHire::STATUS_AWAITING_PAYMENT], true)) {
            throw new \Exception('ปฏิเสธได้เฉพาะใบที่ยังไม่ได้จ่าย ใบที่จ่ายแล้วให้ใช้ยกเลิก');
        }

        $hire->update([
            'status' => VanHire::STATUS_DECLINED,
            'decline_reason' => $reason,
            'cancelled_at' => now(),
            'cancelled_by' => 'staff',
        ]);

        $this->notifyCustomer($hire, 'van_hire_declined', 'ขออภัย รถตู้ไม่ว่างตามที่ขอ',
            "{$hire->ref} — {$reason}");

        return $hire->refresh();
    }

    /**
     * เงินเข้าแล้ว — จากสลิปที่ทีมงานตรวจ หรือจาก Beam
     *
     * @param  array{payment_method?: string, payment_ref?: string, paid_amount?: float|string}  $gateway
     *
     * @throws \Exception
     */
    public function confirmPayment(VanHire $hire, ?User $reviewer = null, array $gateway = []): VanHire
    {
        $confirmed = DB::transaction(function () use ($hire, $reviewer, $gateway) {
            $locked = VanHire::lockForUpdate()->findOrFail($hire->id);

            if (in_array($locked->status, [VanHire::STATUS_CONFIRMED, VanHire::STATUS_COMPLETED], true)) {
                return null;
            }
            if (! in_array($locked->status, [VanHire::STATUS_PAYMENT_REVIEW, VanHire::STATUS_AWAITING_PAYMENT], true)) {
                throw new \Exception('ใบนี้ไม่ได้รอการชำระเงิน');
            }

            $locked->update([
                'status' => VanHire::STATUS_CONFIRMED,
                'paid_at' => now(),
                'paid_amount' => $gateway['paid_amount'] ?? $locked->total_amount,
                'payment_reviewed_by_id' => $reviewer?->id,
                'slip_status' => $reviewer && $locked->slip_path ? SlipStatus::APPROVED : $locked->slip_status,
                'payment_method' => $gateway['payment_method'] ?? $locked->payment_method ?? 'promptpay',
                'payment_ref' => $gateway['payment_ref'] ?? $locked->payment_ref,
            ]);

            return $locked;
        });

        if (! $confirmed) {
            return $hire->fresh();
        }

        $this->notifyCustomer($confirmed, 'van_hire_confirmed', 'ยืนยันการเหมารถตู้แล้ว',
            "{$confirmed->ref} ชำระเรียบร้อย ทีมงานจะแจ้งทะเบียนรถและเบอร์คนขับก่อนวันใช้รถ");
        $this->notifyTeam($confirmed, 'van_hire_paid', 'เหมารถตู้ชำระแล้ว — จัดรถ',
            "{$confirmed->ref} เริ่ม ".$confirmed->start_date->format('d/m/Y')." {$confirmed->start_time} น. จัดรถและคนขับที่มีใบอนุญาต");

        return $confirmed->fresh();
    }

    public function rejectSlip(VanHire $hire, string $reason): VanHire
    {
        if ($hire->status !== VanHire::STATUS_PAYMENT_REVIEW) {
            throw new \Exception('ใบนี้ไม่มีสลิปรอตรวจ');
        }

        // ให้เวลาแก้อย่างน้อย 12 ชั่วโมง แต่ไม่เลยเส้นตายก่อนใช้รถ
        $due = $hire->payment_due_at && $hire->payment_due_at->gt(now()->addHours(12))
            ? $hire->payment_due_at
            : now()->addHours(12);
        $latest = $this->latestPaymentAt($hire);
        if ($due->gt($latest)) {
            $due = $latest;
        }

        $hire->update([
            'status' => VanHire::STATUS_AWAITING_PAYMENT,
            'slip_status' => SlipStatus::REJECTED,
            'slip_reject_reason' => $reason,
            'payment_due_at' => $due,
        ]);

        $this->notifyCustomer($hire, 'van_hire_slip_rejected', 'สลิปค่าเหมารถตู้ไม่ผ่าน',
            "{$hire->ref} — {$reason} แนบสลิปใหม่ได้ในหน้าใบเหมารถ");

        return $hire->refresh();
    }

    /**
     * จัดรถ+คนขับ — รถในทะเบียน (เช็กใบอนุญาตและรถชนวัน) หรือพาร์ทเนอร์ที่มีใบอนุญาต
     *
     * @param  array<string, mixed>  $data
     *
     * @throws \Exception
     */
    public function assign(VanHire $hire, array $data): VanHire
    {
        if ($hire->status !== VanHire::STATUS_CONFIRMED) {
            throw new \Exception('จัดรถได้เฉพาะใบที่ชำระแล้ว');
        }

        $assignment = $this->transfers->assignment($data, $hire->end_date->toDateString());

        if ($assignment['vehicle_id'] && ($clash = $this->vehicleClash($hire, (int) $assignment['vehicle_id']))) {
            throw new \Exception($clash);
        }

        $wasAssigned = $hire->isAssigned();
        $photo = fn (string $key) => filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;
        $hire->update($assignment + [
            'vehicle_photo' => $photo('vehicle_photo'),
            'driver_photo' => $photo('driver_photo'),
            'assigned_at' => now(),
        ]);

        $this->notifyCustomer($hire, 'van_hire_assigned', $wasAssigned ? 'เปลี่ยนรถ/คนขับเหมารถตู้' : 'จัดรถเหมาให้แล้ว',
            "{$hire->ref} รถทะเบียน {$hire->vehicle_plate} คนขับ {$hire->driver_name} โทร {$hire->driver_phone}");

        return $hire->refresh();
    }

    public function complete(VanHire $hire): VanHire
    {
        if ($hire->status !== VanHire::STATUS_CONFIRMED) {
            throw new \Exception('ปิดงานได้เฉพาะใบที่ยืนยันแล้ว');
        }

        $hire->update(['status' => VanHire::STATUS_COMPLETED, 'completed_at' => now()]);

        return $hire->refresh();
    }

    /**
     * ทีมงานยกเลิก — จ่ายแล้วคืนเต็มเป็นค่าตั้งต้น (ปรับยอดคืนได้)
     *
     * @throws \Exception
     */
    public function cancelByStaff(VanHire $hire, string $reason, ?float $refund = null): VanHire
    {
        if (! in_array($hire->status, VanHire::OPEN_STATUSES, true)) {
            throw new \Exception('ใบนี้ปิดไปแล้ว');
        }

        $paid = $hire->isPaid() ? (float) $hire->paid_amount
            : ($hire->status === VanHire::STATUS_PAYMENT_REVIEW ? (float) $hire->total_amount : 0.0);
        $amount = $refund === null ? $paid : max(0, min($paid, round($refund, 2)));

        $hire = $this->close($hire, VanHire::STATUS_CANCELLED, 'staff', $reason, $amount);

        $this->notifyCustomer($hire, 'van_hire_cancelled', 'ยกเลิกการเหมารถตู้',
            "{$hire->ref} — {$reason}".($amount > 0 ? ' ทีมงานจะโอนคืน ฿'.number_format($amount, 2) : ''));

        return $hire;
    }

    public function markRefunded(VanHire $hire, ?string $note = null): VanHire
    {
        if ($hire->refund_status !== VanHire::REFUND_PENDING) {
            throw new \Exception('ใบนี้ไม่มียอดรอคืน');
        }

        $hire->update([
            'refund_status' => VanHire::REFUND_DONE,
            'refunded_at' => now(),
            'refund_note' => filled($note) ? $note : $hire->refund_note,
        ]);

        $this->notifyCustomer($hire, 'van_hire_refunded', 'โอนเงินคืนแล้ว',
            "{$hire->ref} โอนคืน ฿".number_format((float) $hire->refund_amount, 2).' เรียบร้อย');

        return $hire->refresh();
    }

    /**
     * ลบคำขอทิ้งจริง (แอดมิน) — เฉพาะใบที่จบแล้ว ดู VanHire::deletionProblem()
     * แถว payments ของใบนี้ลบตาม (cascade) แล้วลบไฟล์สลิป
     *
     * @throws \Exception
     */
    public function delete(VanHire $hire): void
    {
        if ($problem = $hire->deletionProblem()) {
            throw new \Exception($problem);
        }

        $slip = $hire->slip_path;

        DB::transaction(function () use ($hire) {
            $hire->payments()->delete();
            $hire->delete();
        });

        if ($slip) {
            try {
                Storage::disk(MediaDisk::slipDisk())->delete($slip);
            } catch (\Throwable $e) {
                Log::warning('ลบสลิปเหมารถตู้ไม่สำเร็จ — '.$e->getMessage(), ['path' => $slip]);
            }
        }
    }

    /**
     * งานรอบ 15 นาที: ใบรอจ่ายที่เลยเวลา, คำขอที่ไม่มีใครตอบจนถึงวันใช้รถ, ปิดงานที่จบแล้ว
     *
     * @return array{expired: int, unanswered: int, completed: int}
     */
    public function sweep(): array
    {
        $result = ['expired' => 0, 'unanswered' => 0, 'completed' => 0];
        $today = now('Asia/Bangkok')->toDateString();

        VanHire::where('status', VanHire::STATUS_AWAITING_PAYMENT)
            ->whereNotNull('payment_due_at')->where('payment_due_at', '<', now())
            ->get()
            ->each(function (VanHire $hire) use (&$result) {
                // QR ของ Beam ยังไม่หมดอายุ — เงินอาจกำลังเข้า รอรอบหน้า
                $liveCharge = Payment::where('van_hire_id', $hire->id)
                    ->where('status', Payment::STATUS_PENDING)
                    ->where('expires_at', '>', now())
                    ->exists();
                if ($liveCharge) {
                    return;
                }

                $hire->update(['status' => VanHire::STATUS_EXPIRED, 'cancelled_at' => now(), 'cancelled_by' => 'system',
                    'cancel_reason' => 'ไม่ได้ชำระภายในเวลา']);
                $this->notifyCustomer($hire, 'van_hire_expired', 'ใบเหมารถตู้หมดเวลาชำระ',
                    "{$hire->ref} ไม่ได้ชำระภายในเวลา รถถูกปล่อยแล้ว ถ้ายังต้องการ ส่งคำขอใหม่ได้เลย");
                $result['expired']++;
            });

        VanHire::where('status', VanHire::STATUS_REQUESTED)
            ->where('start_date', '<=', $today)
            ->get()
            ->each(function (VanHire $hire) use (&$result) {
                $hire->update(['status' => VanHire::STATUS_EXPIRED, 'cancelled_at' => now(), 'cancelled_by' => 'system',
                    'cancel_reason' => 'ทีมงานยืนยันรถไม่ทันวันใช้รถ']);
                $this->notifyCustomer($hire, 'van_hire_expired', 'ขออภัย ยืนยันรถไม่ทัน',
                    "{$hire->ref} ทีมงานยืนยันรถไม่ทันวันใช้รถ ใบนี้ปิดแล้ว ยังไม่มีการเก็บเงินใด ๆ");
                $result['unanswered']++;
            });

        $cutoff = now('Asia/Bangkok')->subDays((int) config('van_hire.auto_complete_after_days', 1))->toDateString();
        $result['completed'] = VanHire::where('status', VanHire::STATUS_CONFIRMED)
            ->where('end_date', '<', $cutoff)
            ->update(['status' => VanHire::STATUS_COMPLETED, 'completed_at' => now()]);

        return $result;
    }

    /** @return array{requested: int, payment_review: int, unassigned: int, refund_pending: int, attention: int} */
    public function summary(): array
    {
        $today = now('Asia/Bangkok')->toDateString();
        $requested = VanHire::where('status', VanHire::STATUS_REQUESTED)->count();
        $review = VanHire::where('status', VanHire::STATUS_PAYMENT_REVIEW)->count();
        $unassigned = VanHire::where('status', VanHire::STATUS_CONFIRMED)->whereNull('assigned_at')
            ->where('end_date', '>=', $today)->count();
        $refunds = VanHire::where('refund_status', VanHire::REFUND_PENDING)->count();

        return [
            'requested' => $requested,
            'payment_review' => $review,
            'unassigned' => $unassigned,
            'refund_pending' => $refunds,
            'attention' => $requested + $review + $unassigned + $refunds,
        ];
    }

    // ─── การแสดงผล ─────────────────────────────────────────────────────────

    /** @return array<string, mixed> แพ็กเกจสำหรับลูกค้า (แปลแล้ว) */
    public function presentPackage(VanHirePackage $package): array
    {
        return [
            'id' => $package->id,
            'title' => $package->tr('title'),
            'description' => $package->tr('description'),
            'area' => $package->tr('area'),
            'base_lat' => $package->base_lat,
            'base_lng' => $package->base_lng,
            'service_zone' => $package->service_zone,
            'hours_per_day' => $package->hours_per_day,
            'vehicle_tiers' => $package->tr('vehicle_tiers', $package->vehicleTiers()),
            'from_price' => $package->fromPrice(),
            'from_price_max' => $package->fromPriceMax(),
            'overtime_per_hour' => $package->overtime_per_hour !== null ? (float) $package->overtime_per_hour : null,
            'driver_overnight_fee' => $package->overnightFee(),
            'includes' => $package->tr('includes', $package->listOf('includes')),
            'excludes' => $package->tr('excludes', $package->listOf('excludes')),
            'min_days' => $package->min_days,
            'max_days' => $package->max_days,
            'min_days_ahead' => $package->min_days_ahead,
            'earliest_date' => now('Asia/Bangkok')->startOfDay()->addDays($package->min_days_ahead)->toDateString(),
            'cover_image' => $package->cover_image,
            // รูปรถของแพ็กเกจ + คนขับที่โชว์ (ชื่อต้น + รูป ไม่มีเบอร์)
            'vehicle_photos' => $package->vehiclePhotos(),
            'drivers' => $package->showcaseDrivers(),
        ];
    }

    /** @return array<string, mixed> ใบเหมาสำหรับลูกค้า — ไม่มีต้นทุน/โน้ตภายใน */
    public function present(VanHire $hire): array
    {
        $hire->loadMissing(['package', 'vehicle', 'driver']);
        $assigned = $hire->isAssigned() && in_array($hire->status, [VanHire::STATUS_CONFIRMED, VanHire::STATUS_COMPLETED], true);
        $tiers = $hire->package ? collect($hire->package->tr('vehicle_tiers', $hire->package->vehicleTiers())) : collect();

        return [
            'id' => $hire->id,
            'ref' => $hire->ref,
            'status' => $hire->status,
            'package_id' => $hire->van_hire_package_id,
            'package_title' => $hire->package?->tr('title'),
            // รูปปกของแพ็กเกจ (ไม่มี = รูปรถแพ็กเกจรูปแรก) — การ์ดในหน้า "การจองของฉัน"
            'package_image' => $hire->package ? ($hire->package->cover_image ?: ($hire->package->vehiclePhotos()[0] ?? null)) : null,
            'hours_per_day' => $hire->package?->hours_per_day,
            'overtime_per_hour' => $hire->package?->overtime_per_hour !== null ? (float) $hire->package->overtime_per_hour : null,
            'start_date' => $hire->start_date->toDateString(),
            'end_date' => $hire->end_date->toDateString(),
            'days' => $hire->days,
            'start_time' => $hire->start_time,
            'pickup_name' => $hire->pickup_name,
            'pickup_address' => $hire->pickup_address,
            'pickup_lat' => $hire->pickup_lat,
            'pickup_lng' => $hire->pickup_lng,
            'itinerary' => $hire->itinerary,
            'passengers' => $hire->passengers,
            'luggage' => $hire->luggage,
            'vehicle_key' => $hire->vehicle_key,
            'vehicle_label' => $tiers->firstWhere('key', $hire->vehicle_key)['label'] ?? $hire->vehicle_label,
            'price_per_day' => (float) $hire->price_per_day,
            'price_per_day_max' => $hire->price_per_day_max !== null ? (float) $hire->price_per_day_max : null,
            'overnight_nights' => (int) $hire->overnight_nights,
            'overnight_fee' => $hire->overnight_fee !== null ? (float) $hire->overnight_fee : null,
            'total_amount' => (float) $hire->total_amount,
            // ช่วงราคา — ขึ้นเฉพาะตอนรอทีมงานยืนยัน (ยืนยันแล้วเหลือยอดเดียว)
            'total_amount_max' => $hire->totalAmountMax(),
            'contact_name' => $hire->contact_name,
            'contact_phone' => $hire->contact_phone,
            'note' => $hire->note,
            'quote_note' => $hire->quote_note,
            'decline_reason' => $hire->decline_reason,
            'payment_due_at' => $hire->payment_due_at?->toISOString(),
            'can_pay' => $hire->canPay(),
            'can_cancel' => $hire->canCancel(),
            'payment_method' => $hire->payment_method,
            'slip_status' => $hire->slip_status,
            'slip_reject_reason' => $hire->status === VanHire::STATUS_AWAITING_PAYMENT ? $hire->slip_reject_reason : null,
            'paid_amount' => (float) $hire->paid_amount,
            'paid_at' => $hire->paid_at?->toISOString(),
            'assigned' => $assigned,
            'vehicle_plate' => $assigned ? $hire->vehicle_plate : null,
            'vehicle_desc' => $assigned ? $hire->vehicle_desc : null,
            'driver_name' => $assigned ? $hire->driver_name : null,
            'driver_phone' => $assigned ? $hire->driver_phone : null,
            // รูปรถคันจริงและรูปคนขับ — ขึ้นหลังจัดรถแล้วเท่านั้น
            'vehicle_photos' => $assigned ? $hire->vehiclePhotos() : [],
            'driver_photo' => $assigned ? $hire->driverPhoto() : null,
            'cancelled_at' => $hire->cancelled_at?->toISOString(),
            'cancel_reason' => $hire->cancel_reason,
            'refund_amount' => $hire->refund_amount !== null ? (float) $hire->refund_amount : null,
            'refund_status' => $hire->refund_status,
            'refunded_at' => $hire->refunded_at?->toISOString(),
            'created_at' => $hire->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function presentAdmin(VanHire $hire): array
    {
        $hire->loadMissing(['package', 'user']);

        return [
            ...$this->present($hire),
            'package_title' => $hire->package?->title,
            'vehicle_label' => $hire->vehicle_label,
            'customer' => $hire->user ? [
                'id' => $hire->user->id,
                'name' => $hire->user->name,
                'phone' => $hire->user->phone,
                'email' => $hire->user->email,
            ] : null,
            'assigned' => $hire->isAssigned(),
            'vehicle_id' => $hire->vehicle_id,
            'driver_id' => $hire->driver_id,
            'provider_name' => $hire->provider_name,
            'provider_license_no' => $hire->provider_license_no,
            'vehicle_plate' => $hire->vehicle_plate,
            'vehicle_desc' => $hire->vehicle_desc,
            'driver_name' => $hire->driver_name,
            'driver_phone' => $hire->driver_phone,
            'vehicle_photos' => $hire->vehiclePhotos(),
            'driver_photo' => $hire->driverPhoto(),
            // รูปที่แนบเองตอนจัดรถ (ไม่รวมรูปจากทะเบียน) — ฟอร์มจัดรถใช้เติมค่าเดิม
            'assigned_vehicle_photo' => $hire->vehicle_photo,
            'assigned_driver_photo' => $hire->driver_photo,
            'cost' => $hire->cost !== null ? (float) $hire->cost : null,
            'admin_note' => $hire->admin_note,
            'slip_url' => MediaDisk::slipUrl($hire->slip_path),
            'slip_uploaded_at' => $hire->slip_uploaded_at?->toISOString(),
            'slip_reject_reason' => $hire->slip_reject_reason,
            'payment_ref' => $hire->payment_ref,
            'cancelled_by' => $hire->cancelled_by,
            'refund_note' => $hire->refund_note,
            'quoted_at' => $hire->quoted_at?->toISOString(),
            'assigned_at' => $hire->assigned_at?->toISOString(),
            'completed_at' => $hire->completed_at?->toISOString(),
            'share_text' => $this->shareText($hire),
            // null = แอดมินลบใบนี้ได้ (หน้าเว็บใช้ซ่อน/แสดงปุ่มลบ)
            'deletion_problem' => $hire->deletionProblem(),
        ];
    }

    /** ข้อความส่งต่อให้คนขับ/พาร์ทเนอร์ทาง LINE — ไม่มีข้อมูลการเงิน */
    public function shareText(VanHire $hire): string
    {
        $hire->loadMissing('package');
        $range = $hire->days > 1
            ? $hire->start_date->format('d/m/Y').' – '.$hire->end_date->format('d/m/Y')." ({$hire->days} วัน)"
            : $hire->start_date->format('d/m/Y');
        $lines = [
            "งานเหมารถตู้ {$hire->ref}",
            "วันที่ {$range}",
            "เริ่มรับ {$hire->start_time} น. · วันละ {$hire->package?->hours_per_day} ชม.",
            'จุดรับ: '.$hire->pickup_name.($hire->pickup_address ? " ({$hire->pickup_address})" : ''),
        ];
        if ($hire->pickup_lat !== null && $hire->pickup_lng !== null) {
            $lines[] = "แผนที่: https://maps.google.com/?q={$hire->pickup_lat},{$hire->pickup_lng}";
        }
        $lines[] = "ผู้โดยสาร {$hire->passengers} คน · กระเป๋า {$hire->luggage} ใบ · {$hire->vehicle_label}";
        if ($hire->itinerary) {
            $lines[] = "แผนเที่ยว: {$hire->itinerary}";
        }
        $lines[] = "ติดต่อลูกค้า: {$hire->contact_name} {$hire->contact_phone}";
        if ($hire->note) {
            $lines[] = "หมายเหตุ: {$hire->note}";
        }

        return implode("\n", $lines);
    }

    // ─── ภายใน ─────────────────────────────────────────────────────────────

    /** เวลาเริ่มใช้รถเป็นเวลาจริง (เก็บเป็นเวลาไทย wall-clock) */
    public function startsAt(VanHire $hire): Carbon
    {
        return Carbon::parse($hire->start_date->toDateString().' '.$hire->start_time, 'Asia/Bangkok');
    }

    /** ต้องจ่ายเสร็จก่อนเวลารับกี่ชั่วโมง (เวลาจัดรถ) */
    private function latestPaymentAt(VanHire $hire): Carbon
    {
        return $this->startsAt($hire)->subHours((int) config('van_hire.deadline_hours_before', 6))->utc();
    }

    /** เส้นตายจ่ายเงิน — null = เหลือเวลาไม่ถึงชั่วโมง ไม่ควรยืนยัน */
    private function paymentDeadline(VanHire $hire): ?Carbon
    {
        $due = now()->addHours((int) config('van_hire.payment_hours', 24));
        $latest = $this->latestPaymentAt($hire);
        if ($due->gt($latest)) {
            $due = $latest;
        }

        return $due->lt(now()->addHour()) ? null : $due;
    }

    private function refundPercent(int $daysBefore): int
    {
        foreach ((array) config('van_hire.refund_policy', []) as $rule) {
            if ($daysBefore >= (int) ($rule['days'] ?? PHP_INT_MAX)) {
                return (int) ($rule['percent'] ?? 0);
            }
        }

        return 0;
    }

    private function close(VanHire $hire, string $status, string $by, string $reason, float $refund): VanHire
    {
        $hire->update([
            'status' => $status,
            'cancelled_at' => now(),
            'cancelled_by' => $by,
            'cancel_reason' => $reason,
            'refund_amount' => $refund > 0 ? $refund : null,
            'refund_status' => $refund > 0 ? VanHire::REFUND_PENDING : null,
        ]);

        return $hire->refresh();
    }

    /** รถคันนี้ติดงานอื่นในช่วงวันเดียวกันไหม — ใบเหมาอื่น รอบทริป รถรับส่ง */
    private function vehicleClash(VanHire $hire, int $vehicleId): ?string
    {
        $from = $hire->start_date->toDateString();
        $to = $hire->end_date->toDateString();

        $other = VanHire::where('vehicle_id', $vehicleId)->where('id', '!=', $hire->id)
            ->whereIn('status', VanHire::HOLDING_STATUSES)
            ->where('start_date', '<=', $to)->where('end_date', '>=', $from)
            ->first();
        if ($other) {
            return __('รถคันนี้ติดงานเหมา :ref ในช่วงวันเดียวกัน', ['ref' => $other->ref]);
        }

        $round = TripSchedule::where('vehicle_id', $vehicleId)
            ->where('status', '!=', 'cancelled')
            ->whereDate('departure_date', '<=', $to)
            ->whereDate('return_date', '>=', $from)
            ->with('trip:id,title')
            ->first();
        if ($round) {
            return __('รถคันนี้วิ่งทริป :trip วันที่ :date', [
                'trip' => $round->trip?->title ?? '#'.$round->id,
                'date' => $round->departure_date->format('d/m/Y'),
            ]);
        }

        $transfer = TransferBooking::where('vehicle_id', $vehicleId)
            ->where('status', TransferBooking::STATUS_CONFIRMED)
            ->whereDate('service_date', '>=', $from)->whereDate('service_date', '<=', $to)
            ->first();
        if ($transfer) {
            return __('รถคันนี้มีงานรถรับส่ง :ref วันที่ :date', [
                'ref' => $transfer->ref,
                'date' => $transfer->service_date->format('d/m/Y'),
            ]);
        }

        return null;
    }

    private function notifyCustomer(VanHire $hire, string $type, string $title, string $body): void
    {
        try {
            SmartNotification::send($hire->user_id, $type, $title, $body, [
                'van_hire_ref' => $hire->ref,
                'route' => 'van_hire',
                'web_url' => $hire->webUrl(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('VanHireService notifyCustomer failed — '.$e->getMessage());
        }
    }

    private function notifyTeam(VanHire $hire, string $type, string $title, string $body): void
    {
        try {
            User::whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'operator']))
                ->each(function (User $admin) use ($hire, $type, $title, $body) {
                    SmartNotification::send($admin->id, $type, $title, $body, [
                        'van_hire_ref' => $hire->ref,
                        'route' => 'admin.van_hires',
                    ]);
                });
        } catch (\Throwable $e) {
            Log::warning('VanHireService notifyTeam failed — '.$e->getMessage());
        }
    }
}
