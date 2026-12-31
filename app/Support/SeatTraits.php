<?php

namespace App\Support;

/**
 * "ที่นั่งนี้เป็นแบบไหน" — คิดจากผังล้วน ๆ แอดมินไม่ต้องกรอกอะไรเพิ่ม
 *
 * เป็นที่เดียวที่ตัดสินเรื่องนี้ เว็บกับแอปแค่แปลคีย์เป็นข้อความและจัดอันดับที่ว่าง
 * (resources/js/lib/seatAdvisor.js, แอป lib/utils/seat_advisor.dart) ทั้งสองที่จึงบอก
 * ลูกค้าตรงกันเสมอ
 *
 * - position: beside_driver | front | middle | rear | last_row
 * - sides:    window, aisle (ว่าง = ที่กลาง ไม่ติดทั้งสองอย่าง)
 * - sway:     low | medium | high — ความโคลงเทียบกันในคันเดียวกัน ไม่ใช่คำรับรองว่าไม่เมา
 * - next_to:  ที่นั่งที่ติดกันจริง ไม่มีทางเดินคั่น
 */
class SeatTraits
{
    /**
     * @param  array<string, mixed>  $layout  ผังจาก TripSchedule::resolveSeatLayout()
     * @return array<string, array{position: string, sides: array<int, string>, sway: string, next_to: array<int, string>}>
     */
    public static function forLayout(array $layout): array
    {
        $frontSeat = $layout['front_seat'] ?? null;
        $isBoat = SeatLayoutFactory::normaliseKind($layout['layout_kind'] ?? null) === SeatLayoutFactory::KIND_BOAT;
        $traits = [];

        if ($frontSeat && collect($layout['seats'] ?? [])->contains('id', $frontSeat)) {
            // ข้างคนขับมีที่ของสตาฟอยู่ด้วยในบางคัน จึงไม่บอกว่าติดหน้าต่างหรือไม่
            $traits[$frontSeat] = [
                'position' => 'beside_driver',
                'sides' => [],
                'sway' => 'low',
                'next_to' => [],
            ];
        }

        $rows = self::rows($layout, $frontSeat);
        $aisleRows = array_filter($rows, fn (array $row) => $row['right'] !== []);
        $leftColumns = self::usedColumns($layout, $aisleRows, 'left');
        $rightColumns = self::usedColumns($layout, $aisleRows, 'right');
        $lastIndex = count($rows) - 1;

        foreach ($rows as $index => $row) {
            // 0 = แถวแรก, 1 = แถวหลังสุด
            $depth = $lastIndex > 0 ? $index / $lastIndex : 0.0;
            $place = [
                'position' => self::position($depth, $lastIndex),
                'sway' => $isBoat ? self::boatSway($depth, $lastIndex) : self::roadSway($depth),
            ];

            $leftOnly = $row['right'] === [] && $row['center'] === [] && $leftColumns !== []
                && array_diff(array_keys($row['left']), $leftColumns) === [];

            if ($row['center'] === [] && ($row['right'] !== [] || $leftOnly)) {
                // แถวที่มีทางเดินกลาง — หน้าต่างอยู่คอลัมน์นอกสุด ทางเดินอยู่คอลัมน์ในสุด
                // เทียบกับคอลัมน์ของทั้งคัน ที่นั่งที่ข้าง ๆ เว้นว่างไว้จึงไม่ถูกนับเป็นริมหน้าต่าง
                $traits += self::side($row['left'], $leftColumns, window: 0, aisle: count($leftColumns) - 1, place: $place);
                $traits += self::side($row['right'], $rightColumns, window: count($rightColumns) - 1, aisle: 0, place: $place);

                continue;
            }

            // แถวที่นั่งเรียงยาวไม่มีทางเดิน (แถวหลังสุด / รถเล็ก)
            $columns = array_values(array_filter($layout['columns'] ?? [], fn ($col) => (string) $col !== ''));
            $seats = $row['left'] + $row['center'] + $row['right'];
            uksort($seats, fn ($a, $b) => array_search($a, $columns, true) <=> array_search($b, $columns, true));
            $ids = array_values($seats);
            foreach ($ids as $i => $id) {
                $traits[$id] = [
                    ...$place,
                    'sides' => $i === 0 || $i === count($ids) - 1 ? ['window'] : [],
                    'next_to' => array_values(array_filter([$ids[$i - 1] ?? null, $ids[$i + 1] ?? null])),
                ];
            }
        }

        return $traits;
    }

    /**
     * แถวตามที่หน้าจอวาด (กติกาเดียวกับ SeatMap.vue และ vehicle_seat_map.dart)
     *
     * @return array<int, array{left: array<string, string>, right: array<string, string>, center: array<string, string>}>
     */
    private static function rows(array $layout, ?string $frontSeat): array
    {
        $ids = array_flip(array_map('strval', array_column($layout['seats'] ?? [], 'id')));
        $center = array_flip($layout['last_row_center'] ?? []);
        $rows = [];

        for ($number = 1; $number <= (int) ($layout['rows'] ?? 0); $number++) {
            $row = ['left' => [], 'right' => [], 'center' => []];
            $side = 'left';
            foreach ($layout['columns'] ?? [] as $column) {
                $column = (string) $column;
                if ($column === '') {
                    $side = 'right';

                    continue;
                }
                $id = $column.$number;
                if ($id === $frontSeat || ! isset($ids[$id])) {
                    continue;
                }
                $row[isset($center[$id]) ? 'center' : $side][$column] = $id;
            }
            if ($row['left'] || $row['right'] || $row['center']) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** @return array<int, string> คอลัมน์ที่มีที่นั่งจริงในแถวที่มีทางเดิน เรียงซ้ายไปขวา */
    private static function usedColumns(array $layout, array $rows, string $side): array
    {
        $used = [];
        foreach ($rows as $row) {
            $used += $row[$side];
        }

        return array_values(array_filter(
            array_map('strval', $layout['columns'] ?? []),
            fn (string $column) => isset($used[$column]),
        ));
    }

    /**
     * @param  array<string, string>  $seats
     * @param  array<int, string>  $columns
     */
    private static function side(array $seats, array $columns, int $window, int $aisle, array $place): array
    {
        $traits = [];
        foreach ($columns as $i => $column) {
            if (! isset($seats[$column])) {
                continue;
            }
            $traits[$seats[$column]] = [
                ...$place,
                'sides' => array_values(array_filter([
                    $i === $window ? 'window' : null,
                    $i === $aisle ? 'aisle' : null,
                ])),
                'next_to' => array_values(array_filter([
                    $seats[$columns[$i - 1] ?? ''] ?? null,
                    $seats[$columns[$i + 1] ?? ''] ?? null,
                ])),
            ];
        }

        return $traits;
    }

    private static function position(float $depth, int $lastIndex): string
    {
        return match (true) {
            $lastIndex > 0 && $depth >= 1.0 => 'last_row',
            $depth <= 1 / 3 => 'front',
            $depth <= 0.75 => 'middle',
            default => 'rear',
        };
    }

    /** รถ: ยิ่งไปทางท้าย (หลังเพลาหลัง) ยิ่งเหวี่ยงและโยนตัว */
    private static function roadSway(float $depth): string
    {
        return match (true) {
            $depth <= 1 / 3 => 'low',
            $depth <= 0.75 => 'medium',
            default => 'high',
        };
    }

    /** เรือ: หัวเรือกระแทกคลื่นแรงสุด ช่วงกลางลำนิ่งสุด */
    private static function boatSway(float $depth, int $lastIndex): string
    {
        return match (true) {
            $lastIndex === 0 => 'medium',
            $depth < 1 / 3 => 'high',
            $depth <= 0.75 => 'low',
            default => 'medium',
        };
    }
}
