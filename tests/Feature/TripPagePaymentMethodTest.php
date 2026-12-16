<?php

namespace Tests\Feature;

use App\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * กล่องจองบนหน้าทริปบอกวิธีจ่ายตาม PAYMENT_PROVIDER จริง (เดิมเขียนตายตัวว่า
 * "จ่ายด้วย PromptPay แล้วอัปโหลดสลิป / ที่นั่งยืนยันหลังทีมงานตรวจสลิป" ทั้งที่ลูกค้าจ่ายผ่าน Beam แล้ว)
 */
class TripPagePaymentMethodTest extends TestCase
{
    use RefreshDatabase;

    private function makeTrip(): Trip
    {
        return Trip::create([
            'title' => 'ภูกระดึง 2 วัน 1 คืน',
            'slug' => 'pay-method-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เลย',
            'difficulty' => 'medium',
            'duration_days' => 2,
            'max_participants' => 12,
            'price_per_person' => 3200,
            'status' => 'active',
        ]);
    }

    public function test_trip_page_carries_the_live_payment_provider(): void
    {
        $trip = $this->makeTrip();

        config(['payment.provider' => 'manual']);
        $this->getJson("/api/v1/trips/{$trip->slug}")
            ->assertOk()
            ->assertJsonPath('data.payment_gateway.provider', 'manual');

        config([
            'payment.provider' => 'beam',
            'payment.beam.merchant_id' => 'm',
            'payment.beam.api_key' => 'k',
        ]);
        $this->getJson("/api/v1/trips/{$trip->slug}")
            ->assertOk()
            ->assertJsonPath('data.payment_gateway.provider', 'beam')
            ->assertJsonPath('data.payment_gateway.methods', config('payment.beam.methods'));
    }

    public function test_trip_lists_do_not_carry_it(): void
    {
        $this->makeTrip();

        $this->getJson('/api/v1/trips')
            ->assertOk()
            ->assertJsonMissingPath('data.0.payment_gateway');
    }
}
