<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ใบที่จ่ายเต็มผ่าน Beam แล้ว แต่แผนมัดจำยังค้างอยู่บนใบ (บั๊กก่อน 2026-11-07) —
 * ลูกค้าจะถูกทวงส่วนที่เหลือซ้ำ ต้องซ่อมเฉพาะใบที่มีหลักฐานว่าเงินเข้าเต็มจริง
 */
class RepairPaidDepositsTest extends TestCase
{
    use RefreshDatabase;

    private function booking(string $ref, float $paid): Booking
    {
        $trip = Trip::create([
            'title' => 'Trip', 'slug' => 'trip-'.uniqid(), 'type' => 'trekking',
            'location' => 'Pai', 'difficulty' => 'easy', 'duration_days' => 2,
            'max_participants' => 10, 'price_per_person' => 3800, 'status' => 'active',
        ]);
        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now()->addMonth()->toDateString(),
            'return_date' => now()->addMonth()->toDateString(),
            'total_seats' => 10, 'booked_seats' => 1,
            'transport_type' => 'van', 'status' => 'open',
        ]);

        return Booking::create([
            'booking_ref' => $ref,
            'user_id' => User::factory()->create()->id,
            'schedule_id' => $schedule->id,
            'status' => 'confirmed',
            'payment_type' => 'deposit',
            'payment_method' => 'beam_qr_prompt_pay',
            'total_amount' => 3800,
            'paid_amount' => $paid,
            'deposit_amount' => 1500,
            'balance_amount' => 2300,
            'balance_due_at' => now()->addWeeks(2)->toDateString(),
        ]);
    }

    private function money(Booking $booking, string $purpose, float $amount): void
    {
        Payment::create([
            'booking_id' => $booking->id,
            'purpose' => $purpose,
            'provider' => 'beam',
            'reference_id' => 'REF-'.uniqid(),
            'amount' => $amount,
            'currency' => 'THB',
            'status' => Payment::STATUS_SUCCEEDED,
            'payment_method_type' => 'QR_PROMPT_PAY',
            'succeeded_at' => now(),
        ]);
    }

    public function test_it_only_lists_until_told_to_apply(): void
    {
        $booking = $this->booking('LLK-A', 3800);
        $this->money($booking, Payment::PURPOSE_FULL, 3800);

        $this->artisan('bookings:repair-paid-deposits')
            ->expectsOutputToContain('LLK-A')
            ->assertSuccessful();

        $this->assertSame('deposit', $booking->fresh()->payment_type);
    }

    public function test_apply_turns_a_booking_paid_in_full_back_into_a_full_payment(): void
    {
        $booking = $this->booking('LLK-A', 3800);
        $this->money($booking, Payment::PURPOSE_FULL, 3800);

        $this->artisan('bookings:repair-paid-deposits', ['--apply' => true])->assertSuccessful();

        $booking->refresh();
        $this->assertSame('full', $booking->payment_type);
        $this->assertNull($booking->deposit_amount);
        $this->assertNull($booking->balance_amount);
        $this->assertNull($booking->balance_due_at);
        $this->assertEquals(3800, (float) $booking->paid_amount);
        $this->assertTrue($booking->isFullyPaid());
    }

    public function test_bookings_without_proof_of_full_payment_are_left_for_a_person(): void
    {
        // เงินเข้าจริงแค่มัดจำ แต่ช่อง "ชำระแล้ว" ถูกแก้เป็นยอดเต็ม
        $unproven = $this->booking('LLK-B', 3800);
        $this->money($unproven, Payment::PURPOSE_DEPOSIT, 1500);
        // มัดจำปกติ
        $normal = $this->booking('LLK-C', 1500);
        $this->money($normal, Payment::PURPOSE_DEPOSIT, 1500);

        $this->artisan('bookings:repair-paid-deposits', ['--apply' => true])
            ->expectsOutputToContain('LLK-B')
            ->doesntExpectOutputToContain('LLK-C')
            ->assertSuccessful();

        $this->assertSame('deposit', $unproven->fresh()->payment_type);
        $this->assertEquals(2300, (float) $unproven->fresh()->balance_amount);
        $this->assertSame('deposit', $normal->fresh()->payment_type);
    }
}
