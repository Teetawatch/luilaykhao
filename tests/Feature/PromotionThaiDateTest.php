<?php

namespace Tests\Feature;

use App\Models\Promotion;
use App\Services\PromotionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * วันเริ่ม/วันสิ้นสุดโค้ดส่วนลดเป็นวันตามปฏิทินไทย — ช่วง 00:00–07:00 น.
 * เวลาไทย UTC ยังเป็นเมื่อวาน โค้ดที่เริ่ม "วันนี้" (เช่น โค้ดชดเชย SORRY…)
 * เคยขึ้นว่า "ยังไม่เริ่มใช้งาน"
 */
class PromotionThaiDateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 02:00 น. เวลาไทย 8 ธ.ค. = 19:00 UTC 7 ธ.ค.
        $this->travelTo(Carbon::parse('2026-12-08 02:00:00', 'Asia/Bangkok'));
    }

    private function promo(string $code, array $extra): Promotion
    {
        return Promotion::create(array_merge([
            'code' => $code, 'name' => $code, 'type' => 'fixed', 'value' => 100, 'is_active' => true,
        ], $extra));
    }

    public function test_a_code_starting_today_thai_time_is_usable_after_midnight(): void
    {
        $promo = $this->promo('STARTTODAY', ['start_date' => '2026-12-08']);

        $this->assertNull(app(PromotionService::class)->problemFor($promo, null, null));
        $this->getJson('/api/v1/promotions/active')
            ->assertOk()
            ->assertJsonFragment(['code' => 'STARTTODAY']);
    }

    public function test_a_code_that_ended_yesterday_thai_time_is_expired_after_midnight(): void
    {
        $promo = $this->promo('ENDEDYESTERDAY', ['end_date' => '2026-12-07']);

        $this->assertSame('โค้ดส่วนลดนี้หมดอายุแล้ว', app(PromotionService::class)->problemFor($promo, null, null));
        $this->getJson('/api/v1/promotions/active')
            ->assertOk()
            ->assertJsonMissing(['code' => 'ENDEDYESTERDAY']);
    }

    public function test_a_code_starting_tomorrow_thai_time_is_not_started_yet(): void
    {
        $promo = $this->promo('TOMORROW', ['start_date' => '2026-12-09']);

        $this->assertSame('โค้ดส่วนลดนี้ยังไม่เริ่มใช้งาน', app(PromotionService::class)->problemFor($promo, null, null));
    }

    public function test_a_code_ending_today_thai_time_still_works(): void
    {
        $promo = $this->promo('ENDSTODAY', ['end_date' => '2026-12-08']);

        $this->assertNull(app(PromotionService::class)->problemFor($promo, null, null));
        $this->getJson('/api/v1/promotions/active')->assertJsonFragment(['code' => 'ENDSTODAY']);
    }
}
