<?php

namespace App\Services;

use App\Models\ScheduleShoppingItem;
use App\Models\ScheduleShoppingReport;
use App\Models\TripSchedule;
use App\Models\TripShoppingItem;
use Carbon\CarbonImmutable;

/**
 * งานที่สตาฟยังค้างในรอบหนึ่ง — ตัวเลขวงแดงบนเมนูของแท็บ "งานสตาฟ" ในแอป
 *
 * นับเฉพาะรอบที่ใกล้ถึงหรือกำลังเดินทาง ([WINDOW_DAYS]) — ยอดผ่อนของรอบที่อีก
 * สองเดือนค่อยออกยังไม่ใช่งานของสตาฟวันนี้ ถ้านับด้วยวงแดงจะค้างทั้งเดือนจนไม่มีใครดู
 * ทุกตัวเลขใช้กติกาเดียวกับหน้าที่มันพาไป (ค้างชำระ / อุปกรณ์ / ซื้อของ / ต้องจ่าย)
 * เปิดหน้าไหนแล้วจะเห็นจำนวนแถวตรงกับวงแดง
 */
class StaffTodoService
{
    /** เริ่มนับงานค้างเมื่อรอบจะออกภายในกี่วัน */
    public const WINDOW_DAYS = 7;

    public function __construct(
        private OutstandingPaymentService $outstanding,
        private RentalHandoutService $rentals,
        private StaffFeeService $fees,
    ) {}

    public function applies(TripSchedule $schedule, ?CarbonImmutable $today = null): bool
    {
        if ($schedule->status === 'cancelled' || ! $schedule->departure_date) {
            return false;
        }

        $today = ($today ?? CarbonImmutable::now('Asia/Bangkok'))->toDateString();
        $departure = $schedule->departure_date->toDateString();
        $return = ($schedule->return_date ?? $schedule->departure_date)->toDateString();

        return $return >= $today
            && $departure <= CarbonImmutable::parse($today)->addDays(self::WINDOW_DAYS)->toDateString();
    }

    /**
     * null = รอบนี้ยังไกลหรือจบไปแล้ว ไม่ต้องขึ้นวงแดง
     *
     * @return array{outstanding: int, rentals: int, shopping: int, fees: int, total: int}|null
     */
    public function forSchedule(TripSchedule $schedule, ?CarbonImmutable $today = null): ?array
    {
        $today ??= CarbonImmutable::now('Asia/Bangkok');

        if (! $this->applies($schedule, $today)) {
            return null;
        }

        $counts = [
            'outstanding' => $this->outstanding->rows($schedule->id)->count(),
            'rentals' => $this->rentalCount($schedule, $today->toDateString()),
            'shopping' => $this->shoppingCount($schedule),
            'fees' => $this->feeCount($schedule),
        ];

        return $counts + ['total' => array_sum($counts)];
    }

    /**
     * ใบจองที่ยังต้องแจกอุปกรณ์ — ส่วนการรับคืนนับตั้งแต่วันกลับ
     * (ระหว่างทริปทุกคนถืออุปกรณ์อยู่เป็นปกติ ไม่ใช่งานค้าง)
     */
    private function rentalCount(TripSchedule $schedule, string $today): int
    {
        $returnDay = ($schedule->return_date ?? $schedule->departure_date)->toDateString();
        $collectBack = $today >= $returnDay;

        return collect($this->rentals->forSchedule($schedule)['bookings'])
            ->filter(fn (array $row) => ! $row['all_handed_out'] || ($collectBack && ! $row['all_returned']))
            ->count();
    }

    /**
     * ของที่ยังไม่ได้ซื้อ — ส่งรายงานแล้วถือว่าจบ รอบที่ยังไม่มีใครเปิดหน้าซื้อของ
     * (รายการยังไม่ถูกคัดลอกจากแม่แบบของทริป) นับจากแม่แบบ ไม่เขียนอะไรลงฐานข้อมูล
     */
    private function shoppingCount(TripSchedule $schedule): int
    {
        $submitted = ScheduleShoppingReport::where('schedule_id', $schedule->id)
            ->whereNotNull('submitted_at')
            ->exists();

        if ($submitted) {
            return 0;
        }

        if ($schedule->shopping_seeded_at === null) {
            return TripShoppingItem::where('trip_id', $schedule->trip_id)->count();
        }

        return ScheduleShoppingItem::where('schedule_id', $schedule->id)
            ->whereNull('bought_at')
            ->count();
    }

    /** รายการเงินหน้างานที่ยังไม่ได้ลงว่าจ่ายแล้ว — ปิดงบรอบแล้วไม่นับ (ลงเพิ่มไม่ได้แล้ว) */
    private function feeCount(TripSchedule $schedule): int
    {
        if ($schedule->financeClosed()) {
            return 0;
        }

        $summary = $this->fees->forSchedule($schedule)['summary'];

        return max(0, (int) $summary['items_count'] - (int) $summary['paid_count']);
    }
}
