<?php

namespace Tests\Feature;

use App\Models\SchedulePickupPoint;
use App\Models\Trip;
use App\Models\TripSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ตัวกรองช่วงราคาบนหน้ารวมทริป (min_price / max_price) — ทริปตรงเมื่อมีราคาที่จองได้จริง
 * อย่างน้อยหนึ่งราคาอยู่ในช่วง ไม่ใช่แค่ราคาตั้งต้นของทริป
 */
class TripPriceFilterTest extends TestCase
{
    use RefreshDatabase;

    private function makeTrip(string $title, int $price): Trip
    {
        return Trip::create([
            'title' => $title,
            'slug' => str()->slug($title),
            'type' => 'trekking',
            'location' => 'Chiang Mai',
            'difficulty' => 'easy',
            'duration_days' => 2,
            'max_participants' => 10,
            'price_per_person' => $price,
            'status' => 'active',
        ]);
    }

    private function round(Trip $trip, array $attributes = []): TripSchedule
    {
        return TripSchedule::create(array_merge([
            'trip_id' => $trip->id,
            'departure_date' => now('Asia/Bangkok')->addDays(20)->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDays(21)->toDateString(),
            'total_seats' => 12,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ], $attributes));
    }

    private function titles(string $query): array
    {
        return collect($this->getJson('/api/v1/trips?'.$query)->assertOk()->json('data'))
            ->pluck('title')->sort()->values()->all();
    }

    public function test_trip_price_without_rounds_is_filtered_by_range(): void
    {
        $this->makeTrip('Cheap', 900);
        $this->makeTrip('Mid', 2000);
        $this->makeTrip('Pricey', 5000);

        $this->assertSame(['Cheap', 'Mid'], $this->titles('max_price=2000'));
        $this->assertSame(['Mid', 'Pricey'], $this->titles('min_price=1500'));
        $this->assertSame(['Mid'], $this->titles('min_price=1500&max_price=3000'));
    }

    public function test_round_price_override_counts(): void
    {
        $trip = $this->makeTrip('Override', 5000);
        $this->round($trip, ['price_override' => 1800]);

        $this->assertSame(['Override'], $this->titles('max_price=2000'));
        // ทริปที่มีรอบเปิดแล้ว ราคาตั้งต้น (5000) ไม่ใช่ราคาที่จองได้อีกต่อไป
        $this->assertSame([], $this->titles('min_price=4000'));
    }

    public function test_pickup_point_prices_count(): void
    {
        $trip = $this->makeTrip('Pickups', 3000);
        $round = $this->round($trip);
        foreach ([[1, 2500], [2, 3200]] as [$order, $price]) {
            SchedulePickupPoint::create([
                'schedule_id' => $round->id,
                'region' => 'bkk-'.$order,
                'region_label' => 'กรุงเทพฯ',
                'pickup_location' => 'จุด '.$order,
                'pickup_time' => '05:00',
                'price' => $price,
                'sort_order' => $order,
            ]);
        }

        $this->assertSame(['Pickups'], $this->titles('max_price=2600'));
        $this->assertSame(['Pickups'], $this->titles('min_price=3100'));
        $this->assertSame([], $this->titles('max_price=2000'));
    }

    public function test_closed_rounds_are_ignored(): void
    {
        $trip = $this->makeTrip('Closed', 5000);
        $this->round($trip, ['price_override' => 1000, 'status' => 'closed']);

        // รอบปิดไม่นับ — ทริปไม่มีรอบเปิด จึงใช้ราคาทริป
        $this->assertSame([], $this->titles('max_price=2000'));
        $this->assertSame(['Closed'], $this->titles('min_price=4000'));
    }

    public function test_garbage_values_are_ignored(): void
    {
        $this->makeTrip('Cheap', 900);

        $this->assertSame(['Cheap'], $this->titles('min_price=abc&max_price='));
    }
}
