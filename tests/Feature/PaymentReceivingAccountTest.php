<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * บัญชีรับเงินที่หน้าจ่ายเงินบนเว็บใช้ — เดิมเลขฝังไว้ในโค้ดเว็บ ตอนนี้มาจาก config/payment.php
 */
class PaymentReceivingAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_the_configured_account_without_login(): void
    {
        config()->set('payment.promptpay_id', '004-999239362071');
        config()->set('payment.promptpay_id_display', '004-99923936-2071');
        config()->set('payment.merchant_name', 'LUILAYKHAO');
        config()->set('payment.bank_name', 'ธนาคารกสิกรไทย');
        config()->set('payment.bank_short', 'KBANK');
        config()->set('payment.bank_account', '230-139095-8');
        config()->set('payment.account_label', 'ลุยเลเขา');

        $this->getJson('/api/v1/payments/receiving-account')
            ->assertOk()
            ->assertJsonPath('data.promptpay_id', '004999239362071')
            ->assertJsonPath('data.promptpay_id_display', '004-99923936-2071')
            ->assertJsonPath('data.merchant_name', 'LUILAYKHAO')
            ->assertJsonPath('data.bank_name', 'ธนาคารกสิกรไทย')
            ->assertJsonPath('data.bank_short', 'KBANK')
            ->assertJsonPath('data.bank_account', '2301390958')
            ->assertJsonPath('data.account_label', 'ลุยเลเขา');
    }

    public function test_never_exposes_the_personal_account_holder_name(): void
    {
        config()->set('payment.bank_holder', 'นายทดสอบ ชื่อจริง');

        $response = $this->getJson('/api/v1/payments/receiving-account')->assertOk();

        $this->assertStringNotContainsString('นายทดสอบ', $response->getContent());
        $this->assertArrayNotHasKey('bank_holder', $response->json('data'));
    }

    public function test_is_not_swallowed_by_the_booking_ref_route(): void
    {
        // payments/{booking_ref} อยู่ในกลุ่มที่ต้องล็อกอิน — ถ้าลำดับ route ผิด จะได้ 401 แทน
        $this->getJson('/api/v1/payments/receiving-account')->assertOk();
    }
}
