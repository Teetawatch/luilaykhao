<?php

namespace Tests\Unit;

use App\Support\SeatLayoutFactory;
use App\Support\SeatTraits;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SeatTraitsTest extends TestCase
{
    public function test_a_van_says_where_each_seat_is(): void
    {
        $traits = SeatTraits::forLayout(SeatLayoutFactory::make('van', 10));

        $this->assertSame(['position' => 'beside_driver', 'sides' => [], 'sway' => 'low', 'next_to' => []], $traits['A1']);

        // แถว 1 + ทางเดิน + 2: ที่เดี่ยวฝั่งซ้ายติดทั้งหน้าต่างและทางเดิน
        $this->assertSame(['window', 'aisle'], $traits['A2']['sides']);
        $this->assertSame(['aisle'], $traits['D2']['sides']);
        $this->assertSame(['window'], $traits['E2']['sides']);
        $this->assertSame(['E2'], $traits['D2']['next_to']);
        $this->assertSame([], $traits['A2']['next_to']);

        $this->assertSame(['front', 'low'], [$traits['D2']['position'], $traits['D2']['sway']]);
        $this->assertSame(['middle', 'medium'], [$traits['D3']['position'], $traits['D3']['sway']]);

        // แถวหลังสุดนั่งเรียงยาว: สองปลายติดหน้าต่าง ตรงกลางไม่ติดอะไร
        $this->assertSame(['last_row', 'high'], [$traits['B4']['position'], $traits['B4']['sway']]);
        $this->assertSame(['window'], $traits['A4']['sides']);
        $this->assertSame([], $traits['B4']['sides']);
        $this->assertSame(['A4', 'C4'], $traits['B4']['next_to']);
        $this->assertSame(['window'], $traits['C4']['sides']);
    }

    public function test_a_seat_beside_an_empty_window_slot_is_not_called_a_window_seat(): void
    {
        // รถตู้ 9 ที่: แถว 3 มีแค่ A3 กับ D3 (ช่อง E3 เว้นว่าง)
        $traits = SeatTraits::forLayout(SeatLayoutFactory::make('van', 9));

        $this->assertSame(['aisle'], $traits['D3']['sides']);
        $this->assertSame([], $traits['D3']['next_to']);
    }

    public function test_a_bus_has_windows_outside_and_aisles_inside(): void
    {
        $traits = SeatTraits::forLayout(SeatLayoutFactory::make('bus', 40));

        $this->assertSame(['window'], $traits['A5']['sides']);
        $this->assertSame(['aisle'], $traits['B5']['sides']);
        $this->assertSame(['aisle'], $traits['C5']['sides']);
        $this->assertSame(['window'], $traits['D5']['sides']);
        $this->assertSame('low', $traits['A1']['sway']);
        $this->assertSame('medium', $traits['A5']['sway']);
        $this->assertSame('high', $traits['A9']['sway']);
        $this->assertSame('last_row', $traits['C10']['position']);
    }

    public function test_a_boat_is_steadiest_in_the_middle(): void
    {
        $traits = SeatTraits::forLayout(SeatLayoutFactory::make('boat', 20));

        $this->assertSame('high', $traits['A1']['sway']);
        $this->assertSame('low', $traits['A3']['sway']);
        $this->assertSame('medium', $traits['A5']['sway']);
    }

    public function test_a_drawn_layout_without_an_aisle_still_works(): void
    {
        $traits = SeatTraits::forLayout([
            'rows' => 2,
            'columns' => ['A', 'B', 'C'],
            'seats' => [['id' => 'A1'], ['id' => 'B1'], ['id' => 'C1'], ['id' => 'A2'], ['id' => 'B2']],
        ]);

        $this->assertSame(['window'], $traits['A1']['sides']);
        $this->assertSame([], $traits['B1']['sides']);
        $this->assertSame(['window'], $traits['C1']['sides']);
        $this->assertSame('last_row', $traits['A2']['position']);
    }

    #[DataProvider('vehicles')]
    public function test_every_seat_has_traits(string $kind, int $capacity): void
    {
        $layout = SeatLayoutFactory::make($kind, $capacity);

        $this->assertEqualsCanonicalizing(
            array_column($layout['seats'], 'id'),
            array_keys(SeatTraits::forLayout($layout)),
        );
    }

    public static function vehicles(): array
    {
        return collect(['van', 'bus', 'boat'])
            ->crossJoin([1, 4, 5, 9, 13, 16, 40, 60])
            ->mapWithKeys(fn (array $case) => ["{$case[0]} {$case[1]}" => $case])
            ->all();
    }
}
