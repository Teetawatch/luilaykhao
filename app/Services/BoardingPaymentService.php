<?php

namespace App\Services;

use App\Models\BoardingAllowance;
use App\Models\Booking;
use App\Models\BookingExtraPayment;
use App\Models\BookingRentalOrder;
use App\Models\InstallmentPayment;
use App\Models\OnsiteBookingPayment;
use App\Models\TransferBooking;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\AfterCommit;
use App\Support\ClientRequest;
use App\Support\SlipStatus;
use App\Support\StaffTeamNotifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "จ่ายครบก่อนขึ้นรถ" (เจ้าของสั่ง 2026-12-27)
 *
 * - [dues] ยอดที่ต้องจ่ายก่อนขึ้นรถของใบจอง แหล่งเดียวที่ทุกหน้าใช้
 * - [blocks] เช็คอินไม่ได้ เว้นแต่แอดมินอนุญาตเป็นรายใบ ([decide])
 * - [collect] สตาฟรับเงินหน้างานแล้วลงใบจองทันที ผ่าน service ชำระเงินเดิม
 */
class BoardingPaymentService
{
    public const KIND_BALANCE = 'balance';

    public const KIND_INSTALLMENT = 'installment';

    public const KIND_EXTRA = 'extra';

    /** ต่ำกว่านี้ถือว่าครบ — เศษสตางค์ไม่ควรกันใครไว้ข้างรถ (เกณฑ์เดียวกับ extraDueAmount) */
    private const MIN_DUE = 1.0;

    public function __construct(
        private BalancePaymentService $balances,
        private InstallmentPaymentService $installments,
        private ExtraPaymentService $extras,
    ) {}

    /** ความสัมพันธ์ที่ใช้คิดยอดของหลายใบพร้อมกัน — โหลดก่อนวนลูปเพื่อไม่ให้ query ต่อใบ */
    public static function relations(): array
    {
        return ['schedule', 'installmentPayments', 'rentalOrders', 'transferBookings', 'boardingAllowances', 'unappliedPayments'];
    }

    /**
     * ยอดที่ต้องจ่ายก่อนขึ้นรถ แยกเป็นก้อน
     *
     * ไม่นับ: ก้อนที่ตกลงกันไว้ว่าครบกำหนดหลังวันเดินทาง, รถรับส่ง/อุปกรณ์ที่สั่งเพิ่มแล้ว
     * ยังไม่จ่าย (ไม่จ่าย = ระบบถอดออกเอง ไม่ใช่หนี้ค่าทริป) และใบที่เงินเข้า Beam แล้ว
     * แต่ยังลงยอดไม่สำเร็จ — ลูกค้าจ่ายแล้วจริง
     *
     * @return array<int, array{kind: string, label: string, amount: float, due_date: ?string, installment_no: ?int, id: ?int}>
     */
    public function dues(Booking $booking): array
    {
        if ($booking->status !== 'confirmed' || $booking->awaitsNewRound()) {
            return [];
        }

        // จ่ายครบตามยอดรวมแล้ว — ใบเก่าบางใบมียอดคงเหลือค้างทั้งที่รับเงินครบ อย่ากันลูกค้าไว้
        $owed = (float) $booking->total_amount - (float) $booking->paid_amount - (float) $booking->waived_amount;
        if ($owed < self::MIN_DUE) {
            return [];
        }

        $travelDate = $booking->schedule?->departure_date?->toDateString();
        $afterTrip = fn (?string $due) => $due !== null && $travelDate !== null && $due > $travelDate;
        $items = [];

        if ($this->balances->hasOutstandingBalance($booking)) {
            $due = $booking->balance_due_at?->toDateString();
            if (! $afterTrip($due)) {
                $items[] = $this->item(self::KIND_BALANCE, 'ยอดคงเหลือ', (float) $booking->balance_amount, $due);
            }
        }

        if ($booking->payment_type === 'installment') {
            $booking->loadMissing('installmentPayments');
            foreach ($booking->installmentPayments->where('status', '!=', 'paid') as $row) {
                $due = $row->due_date?->toDateString();
                if (! $afterTrip($due)) {
                    $items[] = $this->item(
                        self::KIND_INSTALLMENT, "งวดที่ {$row->installment_no}", (float) $row->amount, $due,
                        (int) $row->installment_no, (int) $row->id,
                    );
                }
            }
        }

        $extra = $booking->extraDueAmount();
        if ($extra > 0) {
            $extra -= $this->unpaidAddOnOrders($booking);
            if ($extra >= self::MIN_DUE) {
                $items[] = $this->item(self::KIND_EXTRA, 'ยอดเพิ่มเติม', round($extra, 2), $travelDate);
            }
        }

        if ($items !== [] && $this->moneyArrivedUnapplied($booking)) {
            return [];
        }

        return $items;
    }

    public function dueAmount(Booking $booking): float
    {
        return $this->total($this->dues($booking));
    }

    /** ใบนี้ขึ้นรถไม่ได้จนกว่าจะจ่ายหรือแอดมินอนุญาต */
    public function blocks(Booking $booking): bool
    {
        $due = $this->dueAmount($booking);

        return $due > 0 && $this->allowanceFor($booking, $due) === null;
    }

    /** ข้อความที่สตาฟเห็นตอนถูกกันไว้ — แอปรุ่นเก่าแสดงข้อความนี้ตรง ๆ */
    public function blockMessage(float $due): string
    {
        return 'ค้างชำระ ฿'.self::baht($due).' ต้องชำระให้ครบก่อนขึ้นรถ — ให้ลูกค้าจ่ายที่เมนู "ยอดค้างชำระ" หรือขอให้แอดมินอนุญาต';
    }

    /**
     * สรุปสำหรับหน้าสแกน/หน้ายอดค้าง/หน้าแอดมิน
     *
     * @return array<string, mixed>
     */
    public function status(Booking $booking): array
    {
        $items = $this->dues($booking);
        $due = $this->total($items);
        $allowance = $due > 0 ? $this->allowanceFor($booking, $due) : null;
        $latest = $due > 0 ? $this->latest($booking) : null;

        return [
            'due' => $due,
            'items' => array_map(fn ($i) => array_diff_key($i, ['id' => true]), $items),
            'blocked' => $due > 0 && $allowance === null,
            'allowance' => $allowance ? $this->presentAllowance($allowance) : null,
            // คำขอล่าสุดที่ยังไม่มีคำตอบ หรือถูกปฏิเสธ — สตาฟหน้างานต้องรู้ว่าตอบมาแล้วหรือยัง
            'request' => $latest && in_array($latest->status, [BoardingAllowance::STATUS_REQUESTED, BoardingAllowance::STATUS_DENIED], true)
                ? $this->presentAllowance($latest)
                : null,
            // สลิปที่ทีมงานตีกลับไม่ได้เปิดยอดค้างกลับมา — เตือนไว้ ไม่กันขึ้นรถ
            'slip_rejected' => $this->hasRejectedSlip($booking),
            // ให้สตาฟเปิดเป็น QR ให้ลูกค้าสแกนจ่ายที่หน้ารถได้ทันที
            'pay_url' => $due > 0 ? $booking->payUrl() : null,
        ];
    }

    // ── ขอ / อนุญาต ──────────────────────────────────────────────────────────

    /** สตาฟขอให้แอดมินอนุญาต — กดซ้ำใช้คำขอเดิม */
    public function requestAllowance(Booking $booking, User $staff, ?string $note): BoardingAllowance
    {
        $due = $this->dueAmount($booking);
        if ($due <= 0) {
            throw new \Exception('ใบจองนี้ไม่มียอดค้างแล้ว เช็คอินได้เลย');
        }
        if ($this->allowanceFor($booking, $due)) {
            throw new \Exception('แอดมินอนุญาตใบนี้แล้ว เช็คอินได้เลย');
        }

        $request = DB::transaction(function () use ($booking, $staff, $note, $due) {
            Booking::whereKey($booking->id)->lockForUpdate()->first();
            $open = BoardingAllowance::where('booking_id', $booking->id)
                ->where('schedule_id', $booking->schedule_id)
                ->where('status', BoardingAllowance::STATUS_REQUESTED)
                ->first() ?? new BoardingAllowance([
                    'booking_id' => $booking->id,
                    'schedule_id' => $booking->schedule_id,
                    'status' => BoardingAllowance::STATUS_REQUESTED,
                ]);

            $open->fill([
                'amount' => $due,
                'requested_by_id' => $staff->id,
                'requested_at' => now(),
                'request_note' => $this->clean($note) ?? $open->request_note,
            ])->save();

            return $open;
        });

        $booking->unsetRelation('boardingAllowances');
        $name = $this->customerName($booking);
        $body = "{$booking->booking_ref} · {$name} · ค้าง ฿".self::baht($due)
            .' · ขอโดย '.$this->staffName($staff)
            .($request->request_note ? " — {$request->request_note}" : '');

        AfterCommit::run(fn () => StaffTeamNotifier::notify(
            'boarding_approval_request',
            'ขออนุญาตให้ขึ้นรถทั้งที่ยังค้างชำระ',
            $body,
            ['booking_ref' => $booking->booking_ref, 'schedule_id' => $booking->schedule_id, 'route' => 'admin.boarding_payments'],
        ));

        return $request;
    }

    /** แอดมินตอบคำขอ หรืออนุญาตล่วงหน้าเองโดยไม่มีคำขอ */
    public function decide(Booking $booking, User $admin, bool $allow, ?string $reason): BoardingAllowance
    {
        $due = $this->dueAmount($booking);
        if ($due <= 0) {
            throw new \Exception('ใบจองนี้ไม่มียอดที่ต้องชำระก่อนขึ้นรถแล้ว');
        }

        $decision = DB::transaction(function () use ($booking, $admin, $allow, $reason, $due) {
            Booking::whereKey($booking->id)->lockForUpdate()->first();
            $open = BoardingAllowance::where('booking_id', $booking->id)
                ->where('schedule_id', $booking->schedule_id)
                ->where('status', BoardingAllowance::STATUS_REQUESTED)
                ->first() ?? new BoardingAllowance([
                    'booking_id' => $booking->id,
                    'schedule_id' => $booking->schedule_id,
                ]);

            $open->fill([
                'status' => $allow ? BoardingAllowance::STATUS_ALLOWED : BoardingAllowance::STATUS_DENIED,
                'amount' => $due,
                'decided_by_id' => $admin->id,
                'decided_at' => now(),
                'reason' => $this->clean($reason),
            ])->save();

            // ไม่อนุญาต = ที่เคยอนุญาตไว้ก่อนหน้าใช้ไม่ได้ด้วย
            if (! $allow) {
                $this->revokeAllowed($booking, $admin);
            }

            return $open;
        });

        $booking->unsetRelation('boardingAllowances');
        AfterCommit::run(fn () => $this->tellCrew($booking, $decision, $allow, $due));

        return $decision;
    }

    public function revoke(Booking $booking, User $admin): void
    {
        $changed = $this->revokeAllowed($booking, $admin);
        $booking->unsetRelation('boardingAllowances');

        if ($changed === 0) {
            throw new \Exception('ใบจองนี้ไม่ได้รับอนุญาตไว้');
        }
    }

    /** เช็คอินจากคิวออฟไลน์ของใบที่ยังค้าง — คนขึ้นรถไปแล้ว ปฏิเสธไม่ได้ แต่ต้องมีคนรู้ */
    public function reportBoardedUnpaid(Booking $booking, User $staff): void
    {
        $due = $this->dueAmount($booking);
        if ($due <= 0) {
            return;
        }

        StaffTeamNotifier::notify(
            'boarded_unpaid',
            'มีคนขึ้นรถทั้งที่ยังค้างชำระ',
            "{$booking->booking_ref} · {$this->customerName($booking)} · ค้าง ฿".self::baht($due)
                .' · เช็คอินตอนไม่มีสัญญาณโดย '.$this->staffName($staff),
            ['booking_ref' => $booking->booking_ref, 'schedule_id' => $booking->schedule_id, 'route' => 'admin.boarding_payments'],
        );
    }

    // ── รับเงินหน้างาน ────────────────────────────────────────────────────────

    /**
     * สตาฟรับเงินค้างทั้งหมดของใบนี้ — ลงใบจองทันที
     *
     * @param  array{method: string, amount: float|int|string, note?: ?string, client_request_id?: ?string}  $data
     */
    public function collect(Booking $booking, User $staff, array $data, ?string $slipPath): OnsiteBookingPayment
    {
        $requestId = $data['client_request_id'] ?? null;

        [$payment] = ClientRequest::once(
            'onsite-booking-payment',
            $staff->id,
            $requestId,
            fn () => OnsiteBookingPayment::where('collected_by_id', $staff->id)
                ->where('client_request_id', $requestId)
                ->first(),
            fn () => $this->record($booking, $staff, $data, $slipPath, $requestId),
        );

        return $payment;
    }

    private function record(Booking $booking, User $staff, array $data, ?string $slipPath, ?string $requestId): OnsiteBookingPayment
    {
        $payment = DB::transaction(function () use ($booking, $staff, $data, $slipPath, $requestId) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $items = $this->dues($locked);
            $due = $this->total($items);

            if ($due <= 0) {
                throw new PaymentNotAvailableException('ใบจองนี้ชำระครบแล้ว ไม่ต้องเก็บเงินเพิ่ม');
            }

            // ยอดบนจอสตาฟอาจเก่า (ลูกค้าเพิ่งโอนบางส่วน / แอดมินแก้ยอด) — รับเงินผิดยอดแก้ยากกว่า
            if (abs((float) $data['amount'] - $due) >= 0.01) {
                throw new \Exception('ยอดค้างตอนนี้คือ ฿'.self::baht($due).' ไม่ใช่ ฿'.self::baht((float) $data['amount']).' กรุณาตรวจยอดแล้วลองใหม่');
            }

            $method = $data['method'] === OnsiteBookingPayment::METHOD_CASH ? 'cash' : 'bank_transfer';
            $breakdown = array_map(fn (array $item) => $this->settle($locked, $item, $method, $slipPath), $items);

            return OnsiteBookingPayment::create([
                'booking_id' => $locked->id,
                'schedule_id' => $locked->schedule_id,
                'amount' => $due,
                'method' => $data['method'],
                'slip_path' => $slipPath,
                'note' => $this->clean($data['note'] ?? null),
                'breakdown' => $breakdown,
                'collected_by_id' => $staff->id,
                'collected_at' => now(),
                'client_request_id' => $requestId,
            ]);
        });

        AfterCommit::run(fn () => StaffTeamNotifier::notify(
            'onsite_payment_collected',
            'รับเงินค้างชำระหน้างานแล้ว',
            "{$booking->booking_ref} · {$this->customerName($booking)} · ฿".self::baht((float) $payment->amount)
                .($payment->method === OnsiteBookingPayment::METHOD_CASH ? ' เงินสด' : ' โอนเข้าบัญชีบริษัท (รอตรวจสลิป)')
                .' · รับโดย '.$this->staffName($staff),
            ['booking_ref' => $booking->booking_ref, 'schedule_id' => $booking->schedule_id, 'route' => 'admin.boarding_payments'],
        ));

        return $payment;
    }

    /**
     * @param  array{kind: string, label: string, amount: float, installment_no: ?int, id: ?int}  $item
     * @return array<string, mixed>
     */
    private function settle(Booking $booking, array $item, string $method, ?string $slipPath): array
    {
        $at = $slipPath ? now('Asia/Bangkok')->format('Y-m-d H:i:s') : null;
        $line = ['kind' => $item['kind'], 'label' => $item['label'], 'amount' => $item['amount']];

        switch ($item['kind']) {
            case self::KIND_BALANCE:
                $this->balances->recordPayment($booking, $method, $slipPath, $at);
                $line['payment_ref'] = Booking::whereKey($booking->id)->value('balance_payment_ref');
                break;
            case self::KIND_INSTALLMENT:
                $row = InstallmentPayment::findOrFail($item['id']);
                $line['installment_no'] = $item['installment_no'];
                $line['payment_ref'] = $this->installments->recordPayment($booking, $row, $method, $slipPath, $at)->payment_ref;
                break;
            default:
                $line['payment_ref'] = $this->extras->recordPayment($booking, $method, $item['amount'], $slipPath, $at)->payment_ref;
        }

        return $line;
    }

    /**
     * การเงินยกเลิกรายการที่สตาฟบันทึกผิด — ยอดค้างกลับมาเหมือนเดิม
     */
    public function void(OnsiteBookingPayment $payment, User $admin, string $reason): OnsiteBookingPayment
    {
        $voided = DB::transaction(function () use ($payment, $admin, $reason) {
            $booking = Booking::whereKey($payment->booking_id)->lockForUpdate()->firstOrFail();
            $row = OnsiteBookingPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($row->voided_at) {
                throw new \Exception('รายการนี้ถูกยกเลิกไปแล้ว');
            }
            if ($booking->status !== 'confirmed') {
                throw new \Exception('ใบจองนี้ไม่ได้อยู่ในสถานะยืนยันแล้ว แก้ยอดที่หน้าการจองแทน');
            }

            foreach ($row->breakdown as $line) {
                $this->reverse($booking, $line);
            }

            $booking->update(['paid_amount' => max(0, round((float) $booking->paid_amount - (float) $row->amount, 2))]);
            $row->update(['voided_at' => now(), 'voided_by_id' => $admin->id, 'void_reason' => $this->clean($reason)]);

            return $row;
        });

        if ($voided->collected_by_id) {
            AfterCommit::run(fn () => StaffTeamNotifier::toStaff(
                $voided->collected_by_id,
                'onsite_payment_voided',
                'รายการรับเงินหน้างานถูกยกเลิก',
                ($voided->booking?->booking_ref ?? '').' · ฿'.self::baht((float) $voided->amount)." — {$voided->void_reason}",
                ['booking_ref' => $voided->booking?->booking_ref, 'schedule_id' => $voided->schedule_id],
            ));
        }

        return $voided;
    }

    /** @param  array<string, mixed>  $line */
    private function reverse(Booking $booking, array $line): void
    {
        $changed = new \Exception('ยอดของใบจองนี้ถูกแก้หลังรับเงินแล้ว ยกเลิกอัตโนมัติไม่ได้ แก้ยอดที่หน้าการจองแทน');
        $ref = $line['payment_ref'] ?? null;

        switch ($line['kind']) {
            case self::KIND_BALANCE:
                if ($ref === null || $booking->balance_payment_ref !== $ref || $booking->balance_paid_at === null) {
                    throw $changed;
                }
                $booking->update([
                    'balance_paid_at' => null, 'balance_payment_ref' => null, 'balance_slip_path' => null,
                    'balance_transfer_datetime' => null, 'balance_slip_ocr_status' => null,
                ]);
                break;
            case self::KIND_INSTALLMENT:
                $row = InstallmentPayment::where('booking_id', $booking->id)->where('payment_ref', $ref)->first();
                if ($ref === null || ! $row || $row->status !== 'paid') {
                    throw $changed;
                }
                $row->update([
                    'status' => 'pending', 'paid_at' => null, 'payment_ref' => null, 'payment_method' => null,
                    'slip_path' => null, 'transfer_datetime' => null, 'slip_ocr_status' => null,
                ]);
                break;
            default:
                $row = BookingExtraPayment::where('booking_id', $booking->id)->where('payment_ref', $ref)->first();
                if ($ref === null || ! $row) {
                    throw $changed;
                }
                $row->delete();
        }
    }

    // ── รายการสำหรับแอดมิน ────────────────────────────────────────────────────

    /**
     * ใบจองที่ยังค้างของรอบที่จะออกในกี่วันข้างหน้า (รวมรอบที่กำลังเดินทางวันนี้)
     *
     * @return Collection<int, Booking>
     */
    public function owingBookings(int $days): Collection
    {
        $from = now('Asia/Bangkok')->subDay()->toDateString();
        $to = now('Asia/Bangkok')->addDays($days)->toDateString();

        return Booking::query()
            ->where('status', 'confirmed')
            ->notAwaitingNewRound()
            ->whereRaw('total_amount - paid_amount - waived_amount >= 1')
            ->whereHas('schedule', fn ($q) => $q
                ->where('status', '!=', 'cancelled')
                ->whereDate('departure_date', '>=', $from)
                ->whereDate('departure_date', '<=', $to))
            ->with([...self::relations(), 'schedule.trip', 'user', 'passengers', 'boardingAllowances.requestedBy', 'boardingAllowances.decidedBy'])
            ->get()
            ->filter(fn (Booking $b) => $this->dueAmount($b) > 0)
            ->sortBy([
                fn (Booking $a, Booking $b) => $a->schedule->departure_date <=> $b->schedule->departure_date,
                fn (Booking $a, Booking $b) => $a->schedule_id <=> $b->schedule_id,
                fn (Booking $a, Booking $b) => $a->booking_ref <=> $b->booking_ref,
            ])
            ->values();
    }

    /** @return array<string, mixed> */
    public function presentBooking(Booking $booking): array
    {
        $passenger = $booking->passengers->first();

        return [
            'booking_ref' => $booking->booking_ref,
            'schedule_id' => $booking->schedule_id,
            'trip_title' => $booking->schedule?->trip?->title ?? '-',
            'departure_date' => $booking->schedule?->departure_date?->toDateString(),
            'departs_at' => $booking->schedule?->departs_at?->format('Y-m-d H:i:s'),
            'customer_name' => $this->customerName($booking),
            'phone' => $passenger?->phone ?: $booking->user?->phone,
            'passenger_count' => $booking->passengers->count(),
            'checked_in' => (bool) $booking->checked_in,
            'total_amount' => (float) $booking->total_amount,
            'paid_amount' => (float) $booking->paid_amount,
            'pay_url' => $booking->payUrl(),
            'boarding' => $this->status($booking),
        ];
    }

    /** @return array<string, mixed> */
    public function presentPayment(OnsiteBookingPayment $payment): array
    {
        return [
            'id' => $payment->id,
            'booking_ref' => $payment->booking?->booking_ref,
            'customer_name' => $payment->booking ? $this->customerName($payment->booking) : '-',
            'schedule_id' => $payment->schedule_id,
            'amount' => (float) $payment->amount,
            'method' => $payment->method,
            'note' => $payment->note,
            'items' => collect($payment->breakdown)->map(fn ($l) => ['label' => $l['label'], 'amount' => (float) $l['amount']])->all(),
            'collected_by' => $payment->collectedBy ? $this->staffName($payment->collectedBy) : null,
            'collected_at' => $payment->collected_at?->toISOString(),
            'voided_at' => $payment->voided_at?->toISOString(),
            'voided_by' => $payment->voidedBy ? $this->staffName($payment->voidedBy) : null,
            'void_reason' => $payment->void_reason,
        ];
    }

    public function customerName(Booking $booking): string
    {
        return $booking->passengers->first()?->name ?? $booking->user?->name ?? '-';
    }

    public static function baht(float $amount): string
    {
        return number_format($amount, fmod(round($amount, 2), 1.0) === 0.0 ? 0 : 2);
    }

    // ── ภายใน ───────────────────────────────────────────────────────────────

    /** การอนุญาตที่ยังใช้ได้: ของรอบนี้ และไม่ได้ค้างเพิ่มจากตอนที่อนุญาต */
    private function allowanceFor(Booking $booking, float $due): ?BoardingAllowance
    {
        $booking->loadMissing('boardingAllowances');

        return $booking->boardingAllowances->first(fn (BoardingAllowance $a) => $a->status === BoardingAllowance::STATUS_ALLOWED
            && (int) $a->schedule_id === (int) $booking->schedule_id
            && $due - (float) $a->amount < self::MIN_DUE);
    }

    private function latest(Booking $booking): ?BoardingAllowance
    {
        return $booking->boardingAllowances
            ->first(fn (BoardingAllowance $a) => (int) $a->schedule_id === (int) $booking->schedule_id);
    }

    private function revokeAllowed(Booking $booking, User $admin): int
    {
        return BoardingAllowance::where('booking_id', $booking->id)
            ->where('status', BoardingAllowance::STATUS_ALLOWED)
            ->update(['status' => BoardingAllowance::STATUS_REVOKED, 'decided_by_id' => $admin->id, 'decided_at' => now()]);
    }

    /** @return array<string, mixed> */
    private function presentAllowance(BoardingAllowance $row): array
    {
        return [
            'status' => $row->status,
            'amount' => (float) $row->amount,
            'requested_by' => $row->requestedBy ? $this->staffName($row->requestedBy) : null,
            'requested_at' => $row->requested_at?->toISOString(),
            'request_note' => $row->request_note,
            'decided_by' => $row->decidedBy ? $this->staffName($row->decidedBy) : null,
            'decided_at' => $row->decided_at?->toISOString(),
            'reason' => $row->reason,
        ];
    }

    /** คนที่ยืนรออยู่ข้างรถต้องได้คำตอบทันที — คนที่ขอ หรือทีมของรอบถ้าแอดมินอนุญาตเอง */
    private function tellCrew(Booking $booking, BoardingAllowance $decision, bool $allow, float $due): void
    {
        $schedule = TripSchedule::with('activeStaff:id')->find($booking->schedule_id);
        $ids = $decision->requested_by_id
            ? [$decision->requested_by_id]
            : ($schedule?->activeStaff->pluck('id')->all() ?? []);

        foreach (array_diff($ids, [$decision->decided_by_id]) as $id) {
            StaffTeamNotifier::toStaff(
                (int) $id,
                'boarding_approval_result',
                $allow ? 'อนุญาตให้ขึ้นรถได้' : 'ยังไม่อนุญาตให้ขึ้นรถ',
                "{$booking->booking_ref} · {$this->customerName($booking)} · ค้าง ฿".self::baht($due)
                    .($decision->reason ? " — {$decision->reason}" : ''),
                ['booking_ref' => $booking->booking_ref, 'schedule_id' => $booking->schedule_id],
            );
        }
    }

    /** ของที่สั่งเพิ่มเองแล้วยังไม่จ่าย — หมดเวลาแล้วระบบถอดออกให้ */
    private function unpaidAddOnOrders(Booking $booking): float
    {
        $booking->loadMissing(['rentalOrders', 'transferBookings']);

        return (float) $booking->rentalOrders->where('status', BookingRentalOrder::STATUS_AWAITING)->sum('amount')
            + (float) $booking->transferBookings->where('status', TransferBooking::STATUS_AWAITING)->sum('price');
    }

    private function moneyArrivedUnapplied(Booking $booking): bool
    {
        $booking->loadMissing('unappliedPayments');

        return $booking->unappliedPayments->isNotEmpty();
    }

    private function hasRejectedSlip(Booking $booking): bool
    {
        if (in_array(SlipStatus::REJECTED, [$booking->slip_ocr_status, $booking->balance_slip_ocr_status], true)) {
            return true;
        }

        return $booking->payment_type === 'installment'
            && $booking->installmentPayments->contains('slip_ocr_status', SlipStatus::REJECTED);
    }

    /** @param  array<int, array{amount: float}>  $items */
    private function total(array $items): float
    {
        return round((float) array_sum(array_column($items, 'amount')), 2);
    }

    /** @return array{kind: string, label: string, amount: float, due_date: ?string, installment_no: ?int, id: ?int} */
    private function item(string $kind, string $label, float $amount, ?string $dueDate, ?int $no = null, ?int $id = null): array
    {
        return ['kind' => $kind, 'label' => $label, 'amount' => $amount, 'due_date' => $dueDate, 'installment_no' => $no, 'id' => $id];
    }

    private function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : mb_substr($text, 0, 300);
    }

    private function staffName(User $user): string
    {
        return $user->nickname ?: $user->name;
    }
}
