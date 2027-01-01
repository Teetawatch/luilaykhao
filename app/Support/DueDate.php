<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * วันครบกำหนดชำระนับเป็น "วัน" ตามปฏิทินไทย จ่ายได้ถึงสิ้นวันนั้น
 *
 * วันครบกำหนดเก็บเป็นเที่ยงคืน UTC การเทียบกับ now() ตรง ๆ (isPast(), diffInDays())
 * จึงขึ้น "เกินกำหนด" ตั้งแต่ 7 โมงเช้าของวันที่ยังจ่ายได้อยู่
 */
final class DueDate
{
    /** เหลืออีกกี่วัน: 0 = ครบกำหนดวันนี้, ติดลบ = เกินกำหนด, null = ไม่มีกำหนด. */
    public static function daysLeft(\DateTimeInterface|string|null $due): ?int
    {
        if (blank($due)) {
            return null;
        }

        $dueDate = CarbonImmutable::parse(CarbonImmutable::parse($due)->toDateString(), 'UTC');
        $today = CarbonImmutable::parse(now('Asia/Bangkok')->toDateString(), 'UTC');

        return (int) $today->diffInDays($dueDate, false);
    }

    public static function isOverdue(\DateTimeInterface|string|null $due): bool
    {
        $daysLeft = self::daysLeft($due);

        return $daysLeft !== null && $daysLeft < 0;
    }
}
