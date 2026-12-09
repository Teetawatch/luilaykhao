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
 * เมนู "ค้างชำระ" กับ "ต้องจ่าย" ขึ้นวงแดงทุกรอบที่ยังไม่จบ ไกลแค่ไหนก็ตาม
 * (เจ้าของ 2026-12-10: เห็นคนค้างจ่ายอยู่แต่ไอคอนเงียบ — ต้องย้ำเตือนสตาฟ)
 * ส่วน "อุปกรณ์" กับ "ซื้อของ" นับเฉพาะรอบที่ใกล้ออก ([WINDOW_DAYS]) เพราะของ
 * เตรียมกันช่วงใกล้วันเดินทาง รอบอีกสองเดือนจะขึ้นเลขซื้อของเต็มแม่แบบค้างไว้ทั้งเดือน
 *
 * `total` = ยอดที่นับเข้าวงแดงบนแท็บ "งานสตาฟ" ที่แถบล่าง — นับเฉพาะรอบที่ใกล้ออก
 * (`near`) รอบไกลเป็น 0 แอปรุ่นเก่าที่รวม `total` ทุกรอบจึงไม่ขึ้นเลขค้างทั้งเดือน
 * ทุกตัวเลขใช้กติกาเดียวกับหน้าที่มันพาไป เปิดหน้าไหนแล้วจะเห็นจำนวนแถวตรงกับวงแดง
 */
class StaffTodoService
{
    /** รอบที่จะออกภายในกี่วันถึงนับ อุปกรณ์/ซื้อของ และนับเข้าวงแดงบนแท็บ */
    public const WINDOW_DAYS = 7;

    public function __construct(
        private OutstandingPaymentService $outstanding,
        private RentalHandoutService $rentals,
        private StaffFeeService $fees,
    ) {}

    /** รอบที่ยังไม่จบ (ยังไม่เลยวันกลับ และไม่ได้ยกเลิก) */
    public function applies(TripSchedule $schedule, ?CarbonImmutable $today = null): bool
    {
        if ($schedule->status === 'cancelled' || ! $schedule->departure_date) {
            return false;
        }

        $today = ($today ?? CarbonImmutable::now('Asia/Bangkok'))->toDateString();
        $return = ($schedule->return_date ?? $schedule->departure_date)->toDateString();

        return $return >= $today;
    }

    /** รอบจะออกภายใน [WINDOW_DAYS] วัน หรือกำลังเดินทางอยู่ */
    public function isNear(TripSchedule $schedule, CarbonImmutable $today): bool
    {
        return $schedule->departure_date->toDateString()
            <= $today->addDays(self::WINDOW_DAYS)->toDateString();
    }

    /**
     * null = รอบจบไปแล้วหรือยกเลิก ไม่ต้องขึ้นวงแดง
     *
     * @return array{outstanding: int, rentals: int, shopping: int, fees: int, total: int, near: bool}|null
     */
    public function forSchedule(TripSchedule $schedule, ?CarbonImmutable $today = null): ?array
    {
        $today ??= CarbonImmutable::now('Asia/Bangkok');

        if (! $this->applies($schedule, $today)) {
            return null;
        }

        $near = $this->isNear($schedule, $today);

        $counts = [
            'outstanding' => $this->outstanding->rows($schedule->id)->count(),
            'rentals' => $near ? $this->rentalCount($schedule, $today->toDateString()) : 0,
            'shopping' => $near ? $this->shoppingCount($schedule) : 0,
            'fees' => $this->feeCount($schedule),
        ];

        return $counts + [
            'total' => $near ? array_sum($counts) : 0,
            'near' => $near,
        ];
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
