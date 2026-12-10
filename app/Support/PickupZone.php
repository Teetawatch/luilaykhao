<?php

namespace App\Support;

/**
 * โซนรับฟรีของทริปรับที่โรงแรม — รูปหลายเหลี่ยมที่แอดมินวาดบนแผนที่
 *
 * กติกา "หมุดอยู่ในโซนไหม" (ray casting) ถูกคัดลอกไว้ฝั่ง client เพื่อพรีวิว:
 * resources/js/lib/pickupZone.js และ luilaykhao-app/lib/utils/pickup_zone.dart
 * แก้ที่นี่แล้วต้องตามไปแก้ทั้งสองที่ — เซิร์ฟเวอร์เป็นคนตัดสินจริงตอนจอง
 */
final class PickupZone
{
    public const MIN_POINTS = 3;

    public const MAX_POINTS = 200;

    /**
     * จัดรูปค่าที่รับมา — คืน null เมื่อไม่ใช่รูปหลายเหลี่ยมที่ใช้ได้ (น้อยกว่า 3 จุด)
     *
     * @return array<int, array{0: float, 1: float}>|null
     */
    public static function normalize(mixed $raw): ?array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (! is_array($raw)) {
            return null;
        }

        $points = [];
        foreach ($raw as $point) {
            if (! is_array($point)) {
                continue;
            }
            $lat = $point[0] ?? $point['lat'] ?? null;
            $lng = $point[1] ?? $point['lng'] ?? null;
            if (! is_numeric($lat) || ! is_numeric($lng)) {
                continue;
            }
            $lat = round((float) $lat, 6);
            $lng = round((float) $lng, 6);
            if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                continue;
            }
            $points[] = [$lat, $lng];
        }

        $points = array_slice($points, 0, self::MAX_POINTS);

        return count($points) >= self::MIN_POINTS ? $points : null;
    }

    /**
     * จุดอยู่ในรูปหลายเหลี่ยมไหม (ray casting บนพิกัด lat/lng — โซนระดับเมืองเล็กพอ
     * ไม่ต้องคิดความโค้งโลก)
     *
     * @param  array<int, array{0: float, 1: float}>  $polygon
     */
    public static function contains(array $polygon, float $lat, float $lng): bool
    {
        $inside = false;
        $count = count($polygon);

        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            [$latI, $lngI] = $polygon[$i];
            [$latJ, $lngJ] = $polygon[$j];

            $crosses = ($lngI > $lng) !== ($lngJ > $lng)
                && $lat < ($latJ - $latI) * ($lng - $lngI) / (($lngJ - $lngI) ?: 1e-12) + $latI;

            if ($crosses) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }
}
