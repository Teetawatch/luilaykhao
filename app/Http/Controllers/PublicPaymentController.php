<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use App\Services\BalancePaymentService;
use App\Services\BeamPaymentService;
use App\Services\ExtraPaymentService;
use App\Services\InstallmentPaymentService;
use App\Services\PaymentNotAvailableException;
use App\Services\PromptPayService;
use App\Support\MediaDisk;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * หน้าชำระเงินแบบสาธารณะ เข้าถึงผ่าน payment_token จากลิงก์ในอีเมล
 * รองรับค่างวด (installment) ยอดส่วนที่เหลือ (balance ของการจองมัดจำ) และยอดเพิ่มเติม
 * (ใบที่แอดมินจองให้จ่ายทีหลัง / เพิ่มของหลังยืนยัน) — ทีละก้อนตามลำดับนี้จนครบ
 * ลูกค้าไม่ต้องล็อกอินหรือเปิดแอป — ดู QR PromptPay แล้วแนบสลิปได้เลย
 */
class PublicPaymentController extends Controller
{
    public function __construct(
        private InstallmentPaymentService $installmentPaymentService,
        private BalancePaymentService $balancePaymentService,
        private ExtraPaymentService $extraPaymentService,
        private PromptPayService $promptPayService,
        private BeamPaymentService $beamPayments,
    ) {}

    public function show(string $token): View
    {
        $booking = $this->resolveBooking($token);

        if ($this->balancePaymentService->hasOutstandingBalance($booking)) {
            return $this->showBalance($booking);
        }

        if ($booking->payment_type === 'installment' && $this->installmentPaymentService->nextDueInstallment($booking)) {
            return $this->showInstallment($booking);
        }

        if ($booking->extraDueAmount() > 0) {
            return $this->showExtra($booking);
        }

        return view($booking->payment_type === 'installment' ? 'payment.installment-complete' : 'payment.balance-complete', compact('booking'));
    }

    public function pay(Request $request, string $token): RedirectResponse
    {
        $validated = $request->validate([
            'slip_image' => ['required', 'image', 'max:5120'],
            'payment_method' => ['nullable', 'in:promptpay,mobile_banking'],
            'transfer_datetime' => ['nullable', 'date'],
        ]);

        $booking = $this->resolveBooking($token);
        $method = $validated['payment_method'] ?? 'promptpay';
        $transferDt = ! empty($validated['transfer_datetime'])
            ? CarbonImmutable::parse($validated['transfer_datetime'])->format('Y-m-d H:i:s')
            : null;

        // ── ยอดส่วนที่เหลือ (มัดจำ) ──
        if ($this->balancePaymentService->hasOutstandingBalance($booking)) {
            $slipPath = $request->file('slip_image')->store('slips/'.date('Y/m'), MediaDisk::slipDisk());
            try {
                $this->balancePaymentService->recordPayment($booking, $method, $slipPath, $transferDt);
            } catch (PaymentNotAvailableException) {
                // กดส่งซ้ำ หรือเงินเข้าอีกทางไปก่อนพอดี — ยอดนี้ปิดไปแล้ว
                MediaDisk::discardSlip($slipPath);

                return redirect()->route('public.pay.show', $token)->with('status', __('ชำระครบแล้ว'));
            }

            return redirect()->route('public.pay.show', $token)->with('paid_balance', true);
        }

        // ── ค่างวด ──
        $installment = $booking->payment_type === 'installment'
            ? $this->installmentPaymentService->nextDueInstallment($booking)
            : null;

        // ── ยอดเพิ่มเติม ──
        if (! $installment && $booking->extraDueAmount() > 0) {
            $slipPath = $request->file('slip_image')->store('slips/'.date('Y/m'), MediaDisk::slipDisk());
            try {
                $this->extraPaymentService->recordPayment($booking, $method, null, $slipPath, $transferDt);
            } catch (PaymentNotAvailableException) {
                MediaDisk::discardSlip($slipPath);

                return redirect()->route('public.pay.show', $token)->with('status', __('ชำระครบแล้ว'));
            }

            return redirect()->route('public.pay.show', $token)->with('paid_balance', true);
        }

        if (! $installment) {
            return redirect()->route('public.pay.show', $token)
                ->with('status', __('ชำระครบทุกงวดแล้ว'));
        }

        $slipPath = $request->file('slip_image')->store('slips/'.date('Y/m'), MediaDisk::slipDisk());
        try {
            $this->installmentPaymentService->recordPayment($booking, $installment, $method, $slipPath, $transferDt);
        } catch (PaymentNotAvailableException) {
            MediaDisk::discardSlip($slipPath);
        }

        return redirect()->route('public.pay.show', $token)
            ->with('paid_installment_no', $installment->installment_no);
    }

    private function showInstallment(Booking $booking): View
    {
        $installment = $this->installmentPaymentService->nextDueInstallment($booking);

        return view('payment.installment-pay', [
            'booking' => $booking,
            'installment' => $installment,
            'qrDataUri' => $this->qrFor((float) $installment->amount),
            'beamPayment' => $this->beamChargeFor($booking, Payment::PURPOSE_INSTALLMENT_DUE, $installment->id),
        ]);
    }

    private function showBalance(Booking $booking): View
    {
        return view('payment.balance-pay', [
            'booking' => $booking,
            'isExtra' => false,
            'amountDue' => (float) $booking->balance_amount,
            'qrDataUri' => $this->qrFor((float) $booking->balance_amount),
            'beamPayment' => $this->beamChargeFor($booking, Payment::PURPOSE_BALANCE),
        ]);
    }

    private function showExtra(Booking $booking): View
    {
        $due = $booking->extraDueAmount();

        return view('payment.balance-pay', [
            'booking' => $booking,
            'isExtra' => true,
            'amountDue' => $due,
            'qrDataUri' => $this->qrFor($due),
            'beamPayment' => $this->beamChargeFor($booking, Payment::PURPOSE_EXTRA),
        ]);
    }

    /**
     * QR ของเกตเวย์สำหรับหน้านี้ — null เมื่อยังใช้วิธีโอนเอง หรือเมื่อเกตเวย์ล่ม
     *
     * ล้มแล้วต้องไม่ทำให้หน้าพัง: ลูกค้าเปิดลิงก์จากอีเมลมาเพื่อจ่ายเงิน หน้า error
     * แปลว่าเราไม่ได้เงิน — ตกกลับไปโชว์ QR ที่เราสร้างเอง + ช่องแนบสลิปแทน
     */
    private function beamChargeFor(Booking $booking, string $purpose, ?int $purposeId = null): ?Payment
    {
        if (! $this->beamPayments->enabled()) {
            return null;
        }

        try {
            return $this->beamPayments->ensureCharge($booking, $purpose, 'QR_PROMPT_PAY', [
                'purpose_id' => $purposeId,
            ]);
        } catch (\Exception $e) {
            Log::error('Public payment page could not create a Beam charge', [
                'booking_ref' => $booking->booking_ref,
                'purpose' => $purpose,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function qrFor(float $amount): string
    {
        $payload = $this->promptPayService->buildPayload(
            (string) config('payment.promptpay_id'),
            $amount,
        );

        return $this->promptPayService->qrDataUri($payload);
    }

    private function resolveBooking(string $token): Booking
    {
        return Booking::where('payment_token', strtolower(trim($token)))
            // ใบจ่ายเต็มที่ยังไม่ยืนยันจ่ายที่หน้าจองของมันเอง — หน้านี้จะบอกผิดว่า "ชำระครบแล้ว"
            ->where(fn ($q) => $q->whereIn('payment_type', ['installment', 'deposit'])
                ->orWhereIn('status', ['confirmed', 'completed']))
            ->with(['schedule.trip', 'user', 'passengers', 'installmentPayments'])
            ->firstOrFail();
    }
}
