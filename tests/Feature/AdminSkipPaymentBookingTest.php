<?php

namespace Tests\Feature;

use App\Mail\PaymentConfirmedMail;
use App\Models\Booking;
use App\Models\Receipt;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\ExtraPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * แอดมินจองผ่านแอปแล้วข้ามหน้าชำระเงิน — ใบจองต้องยืนยันทันที
 * แต่ห้ามนับเป็นเงินเข้า และห้ามใช้ได้จากบัญชีอื่น
 */
class AdminSkipPaymentBookingTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchedule(): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'Skip Payment Trip',
            'slug' => 'skip-payment-trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'Khao Yai',
            'difficulty' => 'easy',
            'duration_days' => 1,
            'max_participants' => 10,
            'price_per_person' => 1500,
            'status' => 'active',
        ]);

        return TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now()->addMonth()->toDateString(),
            'return_date' => now()->addMonth()->toDateString(),
            'total_seats' => 10,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function passengers(): array
    {
        return [[
            'title' => 'นาย',
            'name' => 'ผู้เดินทาง หนึ่ง',
            'nickname' => 'หนึ่ง',
            'id_card' => '1234567890121',
            'phone' => '0812345678',
            'blood_group' => 'O',
            'halal_food' => false,
            'emergency_contact' => 'แม่',
            'emergency_phone' => '0898765432',
        ]];
    }

    private function admin(): User
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    public function test_admin_booking_with_skip_payment_is_confirmed_immediately(): void
    {
        Mail::fake();

        $schedule = $this->makeSchedule();

        $response = $this->actingAs($this->admin(), 'sanctum')->postJson('/api/v1/bookings', [
            'schedule_id' => $schedule->id,
            'passengers' => $this->passengers(),
            'skip_payment' => true,
        ]);

        $response->assertCreated();
        $this->assertSame('confirmed', $response->json('data.status'));

        $booking = Booking::where('booking_ref', $response->json('data.booking_ref'))->firstOrFail();
        $this->assertSame('confirmed', $booking->status);
        // ไม่มีเงินเข้า — รายงานรายรับรวม paid_amount จึงต้องไม่ขยับ
        $this->assertEquals(0.0, (float) $booking->paid_amount);
        $this->assertEquals(1500.0, (float) $booking->total_amount);
        $this->assertSame(Booking::PAYMENT_METHOD_ADMIN_SKIP, $booking->payment_method);
        $this->assertNotNull($booking->paid_at);
        // ที่นั่งถูกหักจากรอบแล้วเหมือนการจองที่ชำระเงินจริง
        $this->assertSame(1, (int) $schedule->fresh()->booked_seats);
    }

    public function test_customer_cannot_skip_payment(): void
    {
        Mail::fake();

        $schedule = $this->makeSchedule();
        $customer = User::factory()->create();

        $response = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/bookings', [
            'schedule_id' => $schedule->id,
            'passengers' => $this->passengers(),
            'skip_payment' => true,
        ]);

        $response->assertCreated();
        $this->assertSame('pending', $response->json('data.status'));

        $booking = Booking::where('booking_ref', $response->json('data.booking_ref'))->firstOrFail();
        $this->assertSame('pending', $booking->status);
        $this->assertNull($booking->paid_at);
    }

    public function test_admin_without_the_flag_still_gets_a_pending_booking(): void
    {
        Mail::fake();

        $schedule = $this->makeSchedule();

        $response = $this->actingAs($this->admin(), 'sanctum')->postJson('/api/v1/bookings', [
            'schedule_id' => $schedule->id,
            'passengers' => $this->passengers(),
        ]);

        $response->assertCreated();
        $this->assertSame('pending', $response->json('data.status'));
    }

    /** ผู้เดินทางที่กรอกอีเมลไว้ — ใบเสร็จต้องไปถึงลูกค้า ไม่ใช่กล่องจดหมายแอดมิน */
    private function passengersWithEmail(int $count = 1): array
    {
        $base = $this->passengers()[0];

        return collect(range(1, $count))->map(fn ($i) => array_merge($base, [
            'name' => ['ลูกค้า ตัวจริง', 'สมหญิง รักเที่ยว', 'สมศักดิ์ ขึ้นเขา'][$i - 1],
            'id_card' => '123456789012'.$i,
            'email' => $i === 1 ? 'customer@example.com' : "friend{$i}@example.com",
        ]))->all();
    }

    private function bookAsAdmin(string $mode, int $passengers = 1): Booking
    {
        $schedule = $this->makeSchedule();

        $response = $this->actingAs($this->admin(), 'sanctum')->postJson('/api/v1/bookings', [
            'schedule_id' => $schedule->id,
            'passengers' => $this->passengersWithEmail($passengers),
            'skip_payment' => true,
            'skip_payment_mode' => $mode,
        ]);
        $response->assertCreated();

        return Booking::where('booking_ref', $response->json('data.booking_ref'))->firstOrFail();
    }

    public function test_already_paid_mode_issues_a_full_receipt_in_the_travellers_name(): void
    {
        Mail::fake();

        $booking = $this->bookAsAdmin('waive');

        // รายงานรายรับยังไม่ขยับ แต่ลูกค้าจ่ายทีมงานแล้ว — ใบเสร็จออกเต็มยอด
        $this->assertEquals(0.0, (float) $booking->paid_amount);
        $receipt = Receipt::where('booking_id', $booking->id)->whereNull('parent_id')->sole();
        $this->assertSame('full', $receipt->kind);
        $this->assertEquals(1500.0, (float) $receipt->amount);
        $this->assertSame('ลูกค้า ตัวจริง', data_get($receipt->snapshot, 'customer.name'));
        $this->assertSame('customer@example.com', data_get($receipt->snapshot, 'customer.email'));
        $this->assertEquals(0.0, (float) data_get($receipt->snapshot, 'summary.balance'));
        $this->assertSame('ชำระกับทีมงานโดยตรง', data_get($receipt->snapshot, 'payment.method'));

        Mail::assertQueued(PaymentConfirmedMail::class, fn ($m) => $m->hasTo('customer@example.com')
            && $m->receipt?->id === $receipt->id
            && $m->recipientName === 'ลูกค้า ตัวจริง');

        // อีเมลต้องบอกยอดที่ได้รับเต็ม ไม่ใช่ ฿0 กับยอดค้างเต็มจำนวน
        $html = (new PaymentConfirmedMail($booking->fresh(), 'full', $receipt))->render();
        $this->assertStringContainsString('฿1,500', $html);
        $this->assertStringContainsString('ชำระกับทีมงานโดยตรง', $html);
        $this->assertStringNotContainsString('คงเหลือ', $html);
    }

    public function test_already_paid_group_booking_gets_a_receipt_per_traveller(): void
    {
        Mail::fake();

        $booking = $this->bookAsAdmin('waive', 3);

        $parent = Receipt::where('booking_id', $booking->id)->whereNull('parent_id')->sole();
        $this->assertEquals(4500.0, (float) $parent->amount);
        $personal = $parent->personalReceipts()->orderBy('id')->get();
        $this->assertCount(3, $personal);
        $this->assertEquals(4500.0, (float) $personal->sum('amount'));

        Mail::assertQueued(PaymentConfirmedMail::class, fn ($m) => $m->hasTo('friend2@example.com')
            && $m->receipt?->id === $personal[1]->id);
    }

    public function test_collect_later_gets_its_receipt_when_the_customer_pays_in_full(): void
    {
        Mail::fake();

        $booking = $this->bookAsAdmin('collect_later');

        // ยังไม่มีเงินเข้า — ยังไม่มีใบเสร็จ
        $this->assertFalse(Receipt::where('booking_id', $booking->id)->exists());
        Mail::assertNotQueued(PaymentConfirmedMail::class);

        app(ExtraPaymentService::class)->recordPayment($booking->fresh(), 'beam_qr', 1500);

        $receipt = Receipt::where('booking_id', $booking->id)->whereNull('parent_id')->sole();
        $this->assertEquals(1500.0, (float) $receipt->amount);
        $this->assertSame('beam_qr', data_get($receipt->snapshot, 'payment.method'));
        $this->assertSame('ลูกค้า ตัวจริง', data_get($receipt->snapshot, 'customer.name'));
        Mail::assertQueued(PaymentConfirmedMail::class, fn ($m) => $m->hasTo('customer@example.com')
            && $m->receipt?->id === $receipt->id);
    }

    public function test_collect_later_partial_payment_waits_for_the_rest(): void
    {
        Mail::fake();

        $booking = $this->bookAsAdmin('collect_later');
        $extra = app(ExtraPaymentService::class);

        $extra->recordPayment($booking->fresh(), 'beam_qr', 500);
        $this->assertFalse(Receipt::where('booking_id', $booking->id)->exists());

        $extra->recordPayment($booking->fresh(), 'beam_qr', 1000);
        $this->assertEquals(1500.0, (float) Receipt::where('booking_id', $booking->id)->whereNull('parent_id')->sole()->amount);

        // จ่ายเพิ่มอีก (เช่นสั่งเช่าอุปกรณ์ทีหลัง) ไม่ออก/ส่งใบเต็มจำนวนซ้ำ
        $booking->fresh()->update(['total_amount' => 1800]);
        $extra->recordPayment($booking->fresh(), 'beam_qr', 300);
        $this->assertSame(1, Receipt::where('booking_id', $booking->id)->whereNull('parent_id')->count());
        Mail::assertQueued(PaymentConfirmedMail::class, 1);
    }
}
