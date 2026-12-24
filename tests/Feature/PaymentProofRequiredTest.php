<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\MediaDisk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ยืนยันที่นั่ง / ปิดยอดได้ต่อเมื่อ (1) เป็นคนของใบจองนั้น และ (2) มีสลิป —
 * เดิมบัญชีไหนก็ยิง payments/charge ด้วยรหัสการจองเปล่า ๆ แล้วได้ใบที่ "จ่ายแล้ว"
 */
class PaymentProofRequiredTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake(MediaDisk::slipDisk());
        config()->set('services.thaibulksms.enabled', false);
    }

    /** @param  array<string, mixed>  $overrides */
    private function booking(array $overrides = []): Booking
    {
        $trip = Trip::create([
            'title' => 'ทริป', 'slug' => 'proof-'.uniqid(), 'type' => 'trekking', 'location' => 'น่าน',
            'difficulty' => 'easy', 'duration_days' => 2, 'max_participants' => 10,
            'price_per_person' => 3000, 'status' => 'active',
        ]);
        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now()->addMonths(3)->toDateString(),
            'return_date' => now()->addMonths(3)->addDay()->toDateString(),
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
        ]);
        $booking = Booking::create($overrides + [
            'booking_ref' => Booking::generateRef(),
            'user_id' => User::factory()->create()->id,
            'schedule_id' => $schedule->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'pending', 'payment_type' => 'full',
            'total_amount' => 3000, 'paid_amount' => 0,
        ]);
        BookingPassenger::create(['booking_id' => $booking->id, 'name' => 'ผู้เดินทาง', 'phone' => '0800000001']);

        return $booking->fresh();
    }

    private function depositBooking(): Booking
    {
        return $this->booking([
            'status' => 'confirmed', 'payment_type' => 'deposit',
            'paid_amount' => 1000, 'deposit_amount' => 1000, 'balance_amount' => 2000,
        ]);
    }

    private function slip(): UploadedFile
    {
        return UploadedFile::fake()->image('slip.jpg', 400, 300);
    }

    private function storedSlips(): int
    {
        return count(Storage::disk(MediaDisk::slipDisk())->allFiles());
    }

    public function test_a_booking_is_never_confirmed_without_a_slip(): void
    {
        $booking = $this->booking();

        $this->actingAs($booking->user, 'sanctum')
            ->postJson('/api/v1/payments/charge', ['booking_ref' => $booking->booking_ref, 'amount' => 3000])
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('slip_image');

        $this->assertSame('pending', $booking->fresh()->status);
        $this->assertSame(0.0, (float) $booking->fresh()->paid_amount);
    }

    public function test_a_stranger_cannot_pay_or_look_at_somebody_elses_booking(): void
    {
        $stranger = User::factory()->create();
        $pending = $this->booking();
        $deposit = $this->depositBooking();
        $instalment = $this->booking(['status' => 'confirmed', 'payment_type' => 'installment', 'paid_amount' => 1000]);
        $row = $instalment->installmentPayments()->create([
            'installment_no' => 2, 'amount' => 1000, 'due_date' => now()->addMonth()->toDateString(), 'status' => 'pending',
        ]);

        $this->actingAs($stranger, 'sanctum');

        $this->postJson('/api/v1/payments/charge', ['booking_ref' => $pending->booking_ref, 'amount' => 3000, 'slip_image' => $this->slip()])->assertForbidden();
        $this->postJson('/api/v1/payments/charge-balance', ['booking_ref' => $deposit->booking_ref, 'slip_image' => $this->slip()])->assertForbidden();
        $this->postJson('/api/v1/payments/charge-installment', ['booking_ref' => $instalment->booking_ref, 'installment_no' => 2, 'slip_image' => $this->slip()])->assertForbidden();
        $this->getJson("/api/v1/payments/{$pending->booking_ref}")->assertForbidden();

        $this->assertSame('pending', $pending->fresh()->status);
        $this->assertNull($deposit->fresh()->balance_paid_at);
        $this->assertSame('pending', $row->fresh()->status);
        $this->assertSame(0, $this->storedSlips());
    }

    public function test_the_balance_needs_a_slip_and_is_recorded_once(): void
    {
        $booking = $this->depositBooking();
        $this->actingAs($booking->user, 'sanctum');

        $this->postJson('/api/v1/payments/charge-balance', ['booking_ref' => $booking->booking_ref])->assertStatus(422);
        $this->assertNull($booking->fresh()->balance_paid_at);

        $this->postJson('/api/v1/payments/charge-balance', ['booking_ref' => $booking->booking_ref, 'slip_image' => $this->slip()])->assertOk();
        $this->assertSame(3000.0, (float) $booking->fresh()->paid_amount);

        $this->postJson('/api/v1/payments/charge-balance', ['booking_ref' => $booking->booking_ref, 'slip_image' => $this->slip()])->assertStatus(404);
        $this->assertSame(3000.0, (float) $booking->fresh()->paid_amount);
        $this->assertSame(1, $this->storedSlips());
    }

    public function test_the_owner_pays_once_and_a_resend_changes_nothing(): void
    {
        $booking = $this->booking();
        $payload = fn () => ['booking_ref' => $booking->booking_ref, 'amount' => 3000, 'slip_image' => $this->slip()];

        $this->actingAs($booking->user, 'sanctum')->postJson('/api/v1/payments/charge', $payload())->assertOk();
        $this->assertSame('confirmed', $booking->fresh()->status);

        $this->postJson('/api/v1/payments/charge', $payload())->assertStatus(404);
        $this->assertSame(3000.0, (float) $booking->fresh()->paid_amount);
        $this->assertSame(1, $this->storedSlips());
        $this->getJson("/api/v1/payments/{$booking->booking_ref}")->assertOk();
    }

    public function test_an_extra_amount_is_recorded_once(): void
    {
        $booking = $this->booking(['status' => 'confirmed', 'total_amount' => 3500, 'paid_amount' => 3000]);
        $this->assertSame(500.0, (float) $booking->extraDueAmount());
        $payload = fn () => ['booking_ref' => $booking->booking_ref, 'slip_image' => $this->slip()];

        $this->actingAs($booking->user, 'sanctum')->postJson('/api/v1/payments/charge-extra', $payload())
            ->assertOk()->assertJsonPath('data.amount', 500);
        $this->postJson('/api/v1/payments/charge-extra', $payload())->assertStatus(422);

        $this->assertSame(3500.0, (float) $booking->fresh()->paid_amount);
        $this->assertSame(1, $this->storedSlips());
    }
}
