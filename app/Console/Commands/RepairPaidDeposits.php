<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * ใบมัดจำที่ "จ่ายแล้ว + ส่วนที่เหลือ" เกินยอดเต็ม — ระบบยังทวงส่วนที่เหลือทั้งที่รับเงินมาแล้ว
 *
 * ที่มาหลัก: ก่อน 2026-11-07 ลูกค้าเปิด QR เต็ม + QR มัดจำไว้คู่กันแล้วจ่ายใบเต็ม ใบจองยังค้าง
 * เป็นแผนมัดจำ (โค้ดแก้แล้ว แต่ใบเก่าไม่เคยถูกซ่อม)
 *
 * ซ่อมให้เองเฉพาะใบที่มีรายการเงินเข้าแบบ "เต็มจำนวน" ยืนยัน ใบอื่นแค่แจ้งให้คนตรวจ เพราะ
 * อาจเป็นช่อง "ชำระแล้ว" ที่ผิด ไม่ใช่ส่วนที่เหลือ
 */
class RepairPaidDeposits extends Command
{
    protected $signature = 'bookings:repair-paid-deposits {--apply : บันทึกการซ่อมจริง (ไม่ใส่ = แสดงรายการเฉย ๆ)}';

    protected $description = 'Find deposit bookings whose balance is still chased after the full amount was paid';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $repaired = 0;
        $manual = 0;

        Booking::query()
            ->where('payment_type', 'deposit')
            ->whereIn('status', ['confirmed', 'completed'])
            ->whereNull('balance_paid_at')
            ->where('paid_amount', '>', 0)
            ->where('balance_amount', '>', 0)
            ->whereRaw('paid_amount + waived_amount + balance_amount - total_amount >= 1')
            ->chunkById(200, function ($bookings) use ($apply, &$repaired, &$manual) {
                foreach ($bookings as $booking) {
                    $summary = sprintf(
                        '%s: ยอดเต็ม %s / จ่ายแล้ว %s / ระบบทวงอีก %s',
                        $booking->booking_ref,
                        number_format((float) $booking->total_amount, 2),
                        number_format((float) $booking->paid_amount, 2),
                        number_format((float) $booking->balance_amount, 2),
                    );

                    if (! $this->paidInFull($booking)) {
                        $this->warn("[ต้องตรวจเอง] {$summary}");
                        $manual++;

                        continue;
                    }

                    if ($apply) {
                        DB::transaction(fn () => $booking->update([
                            'payment_type' => 'full',
                            'deposit_amount' => null,
                            'balance_amount' => null,
                            'balance_due_at' => null,
                        ]));
                    }

                    $this->line(($apply ? '[ซ่อมแล้ว] ' : '[จะซ่อม] ').$summary);
                    $repaired++;
                }
            });

        $this->info(($apply ? 'ซ่อมแล้ว' : 'จะซ่อม')." {$repaired} ใบ, ต้องตรวจเอง {$manual} ใบ");

        if (! $apply && $repaired > 0) {
            $this->line('ใส่ --apply เพื่อบันทึกจริง');
        }

        return self::SUCCESS;
    }

    /** มีเงินก้อน "เต็มจำนวน" เข้าจริง และช่องชำระแล้วครบยอดด้วย */
    private function paidInFull(Booking $booking): bool
    {
        $received = (float) Payment::where('booking_id', $booking->id)
            ->where('purpose', Payment::PURPOSE_FULL)
            ->where('status', Payment::STATUS_SUCCEEDED)
            ->max('amount');

        $due = (float) $booking->total_amount - (float) $booking->waived_amount;

        return $received > 0
            && $due - $received < 1
            && $due - (float) $booking->paid_amount < 1
            && ! $booking->splitShares()->exists();
    }
}
