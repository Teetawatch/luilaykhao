<?php

namespace App\Support;

use App\Models\Trip;
use App\Models\TripSchedule;

/**
 * นโยบายยกเลิกชุดไหนใช้กับทริป/รอบไหน — ที่เดียวที่หน้าทริปและการคำนวณยอดคืนถามร่วมกัน
 *
 * ทริปต่างประเทศมีสองชุด: บินไปกับนั่งรถไป บันไดวันและเปอร์เซ็นต์เท่ากัน ต่างกันที่
 * เหตุผล — ทริปลาวที่นั่งรถไปไม่มีตั๋วเครื่องบินให้หัก บอกลูกค้าว่า "ตั๋วเครื่องบิน
 * คืนไม่ได้" คืออ้างค่าใช้จ่ายที่ไม่มีอยู่จริง
 */
class CancellationPolicy
{
    public const DOMESTIC = 'cancellation_policy';

    public const INTERNATIONAL_AIR = 'cancellation_policy_international';

    public const INTERNATIONAL_ROAD = 'cancellation_policy_international_road';

    /** นโยบายที่หน้าทริปแสดง — ดูจากรอบที่เปิดขายอยู่ */
    public static function forTrip(Trip $trip): array
    {
        if (! $trip->isInternational()) {
            return self::config(self::DOMESTIC);
        }

        $modes = $trip->travelModes();
        $flies = in_array('air', $modes, true);

        // ยังไม่มีรอบเปิดขาย (หรือไม่ได้โหลดรอบมา) = ไม่รู้ว่าไปยังไง ใช้ชุดที่บินไว้ก่อน
        // เพราะบอกเงื่อนไขครบกว่า ดีกว่าให้ลูกค้ามารู้เรื่องตั๋วทีหลัง
        if ($modes !== [] && ! $flies) {
            return self::config(self::INTERNATIONAL_ROAD);
        }

        $policy = self::config(self::INTERNATIONAL_AIR);

        // ทริปเดียวมีทั้งรอบบินและรอบนั่งรถ — บันไดเดียวกัน บอกเพิ่มว่ารอบรถไม่มีค่าตั๋ว
        if ($flies && count($modes) > 1) {
            $policy['note_road'] = self::config(self::INTERNATIONAL_ROAD)['mixed_note'] ?? null;
        }

        return $policy;
    }

    /** นโยบายของรอบที่จองไว้จริง — ใช้คำนวณยอดคืนและอธิบายเหตุผล */
    public static function forSchedule(TripSchedule $schedule): array
    {
        return self::config(self::keyFor($schedule));
    }

    public static function keyFor(TripSchedule $schedule): string
    {
        return match (true) {
            ! $schedule->trip?->isInternational() => self::DOMESTIC,
            $schedule->isFlight() => self::INTERNATIONAL_AIR,
            default => self::INTERNATIONAL_ROAD,
        };
    }

    /** @return array<string, mixed> */
    public static function config(string $key): array
    {
        return (array) config("payment.{$key}", []);
    }
}
