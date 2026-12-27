<?php

namespace Tests\Feature;

use App\Jobs\SendTripPaymentRemindersJob;
use App\Mail\BoardingPaymentDueMail;
use App\Models\BoardingAllowance;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\BookingRentalOrder;
use App\Models\InstallmentPayment;
use App\Models\OnsiteBookingPayment;
use App\Models\SmartNotification;
use App\Models\SmsLog;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\BoardingPaymentService;
use App\Services\OnsiteMoneyService;
use App\Support\MediaDisk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * จ่ายครบก่อนขึ้นรถ — เช็คอินไม่ได้จนกว่าจะจ่าย / แอดมินอนุญาตรายใบ / สตาฟรับเงินหน้างาน
 */
class BoardingPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private User $admin;

    private TripSchedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake(MediaDisk::slipDisk());
        config()->set('services.thaibulksms.enabled', false);

        foreach (['staff', 'admin', 'operator', 'finance'] as $role) {
            Role::findOrCreate($role);
        }
        $this->staff = User::factory()->create(['nickname' => 'พี่หมู']);
        $this->staff->assignRole('staff');
        $this->admin = User::factory()->create(['nickname' => 'พี่บัญชี']);
        $this->admin->assignRole('admin');

        $this->schedule = $this->round(0);
    }

    private function round(int $daysAhead, array $attributes = [], bool $confirmed = true): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'ภูกระดึง', 'slug' => 'trip-'.uniqid(), 'type' => 'trekking',
            'location' => 'เลย', 'difficulty' => 'easy', 'duration_days' => 2,
            'max_participants' => 10, 'price_per_person' => 3000, 'status' => 'active',
        ]);
        $day = now('Asia/Bangkok')->addDays($daysAhead);
        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => $day->toDateString(),
            'return_date' => $day->copy()->addDay()->toDateString(),
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
            ...$attributes,
        ]);
        // กรอกผ่าน create() ไม่ได้ (ไม่อยู่ใน fillable)
        $schedule->forceFill(['departure_confirmed_at' => $confirmed ? now() : null])->saveQuietly();
        $schedule->staff()->attach($this->staff->id, ['assigned_by' => $this->admin->id]);

        return $schedule;
    }

    private function booking(array $attributes = [], ?TripSchedule $schedule = null): Booking
    {
        $schedule ??= $this->schedule;
        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => User::factory()->create()->id,
            'schedule_id' => $schedule->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'confirmed', 'payment_type' => 'full',
            'total_amount' => 3000, 'paid_amount' => 3000,
            ...$attributes,
        ]);
        BookingPassenger::create([
            'booking_id' => $booking->id, 'title' => 'นาย', 'name' => 'มานะ ขยัน',
            'phone' => '0810000001', 'email' => 'mana@example.test',
        ]);

        return $booking;
    }

    /** มัดจำ 1,000 เหลือ 2,000 */
    private function depositBooking(?TripSchedule $schedule = null): Booking
    {
        return $this->booking([
            'payment_type' => 'deposit', 'paid_amount' => 1000, 'deposit_amount' => 1000,
            'balance_amount' => 2000, 'balance_due_at' => now()->subDays(5)->toDateString(),
        ], $schedule);
    }

    private function scan(Booking $booking, array $extra = [])
    {
        return $this->actingAs($this->staff, 'sanctum')
            ->postJson('/api/v1/staff/check-in/confirm', ['qr_code' => $booking->qr_code, ...$extra]);
    }

    private function collect(Booking $booking, array $data)
    {
        return $this->actingAs($this->staff, 'sanctum')->post(
            "/api/v1/staff/schedules/{$booking->schedule_id}/outstanding/{$booking->booking_ref}/collect",
            $data,
            ['Accept' => 'application/json'],
        );
    }

    private function dues(Booking $booking): float
    {
        return app(BoardingPaymentService::class)->dueAmount($booking->fresh());
    }

    // ── ยอดที่ต้องจ่าย ────────────────────────────────────────────────────────

    public function test_dues_cover_balance_installments_and_extras_but_not_agreed_later_ones(): void
    {
        $this->assertSame(0.0, $this->dues($this->booking()));
        $this->assertSame(2000.0, $this->dues($this->depositBooking()));

        $installment = $this->booking(['payment_type' => 'installment', 'installment_count' => 3, 'paid_amount' => 1000]);
        foreach ([[1, 'paid', -30], [2, 'overdue', -1], [3, 'pending', 30]] as [$no, $status, $days]) {
            InstallmentPayment::create([
                'booking_id' => $installment->id, 'installment_no' => $no, 'amount' => 1000,
                'due_date' => now()->addDays($days)->toDateString(), 'status' => $status,
            ]);
        }
        // งวด 3 ตกลงกันไว้ว่าจ่ายหลังเดินทาง — ไม่ใช่เหตุให้กันขึ้นรถ
        $this->assertSame(1000.0, $this->dues($installment));

        $payLater = $this->booking(['paid_amount' => 0, 'payment_method' => Booking::PAYMENT_METHOD_ADMIN_SKIP]);
        $this->assertSame(3000.0, $this->dues($payLater));

        // ของที่สั่งเช่าเพิ่มแล้วยังไม่จ่าย ระบบถอดออกเอง
        $rental = $this->booking(['total_amount' => 3300]);
        BookingRentalOrder::create([
            'booking_id' => $rental->id, 'user_id' => $rental->user_id, 'items' => [],
            'amount' => 300, 'status' => BookingRentalOrder::STATUS_AWAITING,
        ]);
        $this->assertSame(0.0, $this->dues($rental));
    }

    // ── กันเช็คอิน ───────────────────────────────────────────────────────────

    public function test_an_unpaid_booking_cannot_board_until_admin_allows_it(): void
    {
        $booking = $this->depositBooking();

        $this->actingAs($this->staff, 'sanctum')
            ->postJson('/api/v1/staff/check-in/lookup', ['qr_code' => $booking->qr_code])
            ->assertOk()
            ->assertJsonPath('meta.can_check_in', false)
            ->assertJsonPath('meta.boarding_payment.due', 2000)
            ->assertJsonPath('meta.boarding_payment.blocked', true)
            ->assertJsonPath('meta.boarding_payment.pay_url', $booking->fresh()->payUrl());

        $this->scan($booking)
            ->assertStatus(422)
            ->assertJsonPath('errors.boarding_payment.due', 2000);
        $this->assertFalse((bool) $booking->fresh()->checked_in);

        // สตาฟขอ → แอดมินได้แจ้งเตือน
        $this->postJson("/api/v1/staff/schedules/{$booking->schedule_id}/outstanding/{$booking->booking_ref}/boarding-request", [
            'note' => 'ลูกค้าจะโอนตอนถึงที่พัก',
        ])->assertOk()->assertJsonPath('data.request.status', 'requested');
        $this->assertDatabaseHas('smart_notifications', ['user_id' => $this->admin->id, 'type' => 'boarding_approval_request']);

        $this->actingAs($this->admin, 'sanctum');
        $this->getJson('/api/v1/admin/boarding-payments/summary')->assertOk()->assertJsonPath('data.attention', 1);
        $this->getJson('/api/v1/admin/boarding-payments')->assertOk()
            ->assertJsonPath('data.summary.waiting', 1)
            ->assertJsonPath('data.bookings.0.boarding.request.request_note', 'ลูกค้าจะโอนตอนถึงที่พัก');
        $this->postJson("/api/v1/admin/bookings/{$booking->booking_ref}/boarding-allowance", ['decision' => 'allow', 'reason' => 'ลูกค้าประจำ'])
            ->assertOk()
            ->assertJsonPath('data.boarding.blocked', false)
            ->assertJsonPath('data.boarding.allowance.decided_by', 'พี่บัญชี');
        $this->assertDatabaseHas('smart_notifications', ['user_id' => $this->staff->id, 'type' => 'boarding_approval_result']);
        $this->getJson('/api/v1/admin/boarding-payments/summary')->assertJsonPath('data.attention', 0);

        $this->scan($booking)->assertOk();
        $this->assertTrue((bool) $booking->fresh()->checked_in);
        // อนุญาตให้ขึ้นรถไม่ใช่ยกหนี้
        $this->assertSame(2000.0, $this->dues($booking));
    }

    public function test_denied_revoked_or_outgrown_permission_blocks_again(): void
    {
        $booking = $this->depositBooking();
        $url = "/api/v1/admin/bookings/{$booking->booking_ref}/boarding-allowance";

        $this->actingAs($this->admin, 'sanctum');
        $this->postJson($url, ['decision' => 'deny'])->assertOk()->assertJsonPath('data.boarding.request.status', 'denied');
        $this->scan($booking)->assertStatus(422);

        $this->actingAs($this->admin, 'sanctum');
        $this->postJson($url, ['decision' => 'allow'])->assertOk();
        $this->deleteJson($url)->assertOk()->assertJsonPath('data.boarding.blocked', true);
        $this->deleteJson($url)->assertStatus(422);

        $this->postJson($url, ['decision' => 'allow'])->assertOk();
        // ค้างเพิ่มจากตอนที่อนุญาต
        $booking->update(['total_amount' => 3500]);
        $this->scan($booking)->assertStatus(422)->assertJsonPath('errors.boarding_payment.due', 2500);
    }

    public function test_only_the_office_can_allow_boarding(): void
    {
        $booking = $this->depositBooking();

        $this->actingAs($this->staff, 'sanctum')
            ->postJson("/api/v1/admin/bookings/{$booking->booking_ref}/boarding-allowance", ['decision' => 'allow'])
            ->assertForbidden();
        $this->assertSame(0, BoardingAllowance::count());
    }

    public function test_an_offline_check_in_is_kept_and_the_office_is_told(): void
    {
        $booking = $this->depositBooking();

        $this->scan($booking, ['checked_in_at' => now()->subMinutes(10)->toIso8601String()])->assertOk();

        $this->assertTrue((bool) $booking->fresh()->checked_in);
        $this->assertDatabaseHas('smart_notifications', ['user_id' => $this->admin->id, 'type' => 'boarded_unpaid']);
    }

    public function test_the_admin_check_in_page_follows_the_same_rule(): void
    {
        $booking = $this->depositBooking();
        $this->actingAs($this->admin, 'sanctum');

        $this->postJson('/api/v1/admin/check-in', ['qr_code' => $booking->qr_code])
            ->assertStatus(422)
            ->assertJsonPath('errors.boarding_payment.boarding.due', 2000)
            ->assertJsonPath('errors.boarding_payment.booking_ref', $booking->booking_ref);
    }

    public function test_the_manifest_shows_who_still_owes(): void
    {
        $booking = $this->depositBooking();
        $paid = $this->booking();

        $data = $this->actingAs($this->staff, 'sanctum')
            ->getJson("/api/v1/driver/schedules/{$this->schedule->id}/manifest")
            ->assertOk()->json('data');

        $rows = collect($data['bookings'])->keyBy('booking_ref');
        $this->assertTrue($rows[$booking->booking_ref]['boarding_payment']['blocked']);
        $this->assertFalse($rows[$paid->booking_ref]['boarding_payment']['blocked']);
        $people = collect($data['pickup_groups'])->flatMap(fn ($g) => $g['passengers'])->keyBy('booking_ref');
        $this->assertEquals(2000, $people[$booking->booking_ref]['boarding_due']);
        $this->assertFalse($people[$paid->booking_ref]['boarding_blocked']);
    }

    // ── รับเงินหน้างาน ────────────────────────────────────────────────────────

    public function test_cash_taken_on_site_settles_the_booking_with_who_and_when(): void
    {
        $booking = $this->depositBooking();
        $booking->update(['total_amount' => 3400]);
        $request = ['method' => 'cash', 'amount' => 2400, 'client_request_id' => 'onsite-cash-0001-abcd'];

        $this->collect($booking, [...$request, 'amount' => 2000])->assertStatus(422);
        $this->assertSame(0, OnsiteBookingPayment::count());

        $this->collect($booking, $request)->assertOk()
            ->assertJsonPath('data.payment.collected_by', 'พี่หมู')
            ->assertJsonPath('data.payment.amount', 2400)
            ->assertJsonPath('data.boarding_payment.blocked', false);
        // เน็ตหลุดแล้วกดซ้ำ — ได้รายการเดิม ไม่เก็บเงินสองรอบ
        $this->collect($booking, $request)->assertOk();

        $payment = OnsiteBookingPayment::sole();
        $this->assertSame($this->staff->id, (int) $payment->collected_by_id);
        $this->assertNotNull($payment->collected_at);
        $fresh = $booking->fresh();
        $this->assertEquals(3400, $fresh->paid_amount);
        $this->assertNotNull($fresh->balance_paid_at);
        $this->assertDatabaseHas('smart_notifications', ['user_id' => $this->admin->id, 'type' => 'onsite_payment_collected']);
        $this->scan($booking)->assertOk();
    }

    public function test_a_transfer_needs_a_slip_and_goes_to_slip_review(): void
    {
        $booking = $this->depositBooking();

        $this->collect($booking, ['method' => 'transfer', 'amount' => 2000])->assertStatus(422)->assertJsonValidationErrors('slip');
        $this->collect($booking, ['method' => 'transfer', 'amount' => 2000, 'slip' => UploadedFile::fake()->image('slip.jpg')])->assertOk();

        $fresh = $booking->fresh();
        $this->assertSame('pending', $fresh->balance_slip_ocr_status);
        Storage::disk(MediaDisk::slipDisk())->assertExists($fresh->balance_slip_path);
    }

    public function test_staff_can_only_collect_for_their_own_round(): void
    {
        $other = $this->round(3);
        $other->staff()->detach($this->staff->id);
        $booking = $this->depositBooking($other);

        $this->collect($booking, ['method' => 'cash', 'amount' => 2000])->assertForbidden();
    }

    public function test_cash_joins_the_money_staff_must_hand_over_but_transfers_do_not(): void
    {
        $cash = $this->depositBooking();
        $transfer = $this->depositBooking();
        $this->collect($cash, ['method' => 'cash', 'amount' => 2000])->assertOk();
        $this->collect($transfer, ['method' => 'transfer', 'amount' => 2000, 'slip' => UploadedFile::fake()->image('s.jpg')])->assertOk();

        $money = app(OnsiteMoneyService::class);
        $summary = $money->summary($this->schedule->load('trip'));

        $this->assertCount(2, $summary['booking_payments']);
        $this->assertCount(1, $summary['holders']);
        $this->assertEquals(2000, $summary['holders'][0]['cash']);
        $this->assertEquals(2000, $summary['totals']['collected']);
        $this->assertEquals(2000, $summary['pending_amount']);
        $this->assertSame([$this->schedule->id], array_column($money->recentRounds(), 'id'));

        $money->submit($this->staff, $this->schedule, null);
        $money->receive($this->admin, $this->schedule, $this->staff->id, null);
        $this->assertSame('received', $money->summary($this->schedule)['holders'][0]['status']);
    }

    public function test_finance_can_void_a_wrong_entry_and_the_debt_returns(): void
    {
        $booking = $this->depositBooking();
        $booking->update(['total_amount' => 3400]);
        $this->collect($booking, ['method' => 'cash', 'amount' => 2400])->assertOk();
        $payment = OnsiteBookingPayment::sole();

        $operator = User::factory()->create();
        $operator->assignRole('operator');
        $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/admin/finance/onsite-payments/{$payment->id}/void", ['reason' => 'กดผิดใบ'])->assertForbidden();

        $this->actingAs($this->admin, 'sanctum');
        $this->postJson("/api/v1/admin/finance/onsite-payments/{$payment->id}/void", ['reason' => 'กดผิดใบ'])
            ->assertOk()->assertJsonPath('data.voided_by', 'พี่บัญชี');
        $this->assertEquals(1000, $booking->fresh()->paid_amount);
        $this->assertSame(2400.0, $this->dues($booking));
        $this->assertDatabaseHas('smart_notifications', ['user_id' => $this->staff->id, 'type' => 'onsite_payment_voided']);
        $this->postJson("/api/v1/admin/finance/onsite-payments/{$payment->id}/void", ['reason' => 'กดผิดใบ'])->assertStatus(422);

        $this->scan($booking)->assertStatus(422);
    }

    // ── เตือนก่อนเดินทาง ──────────────────────────────────────────────────────

    public function test_reminders_go_out_7_3_and_1_days_before_departure_once(): void
    {
        $week = $this->depositBooking($this->round(7));
        $tomorrow = $this->depositBooking($this->round(1));
        $five = $this->depositBooking($this->round(5));
        $paid = $this->booking([], $this->round(1));
        $unsure = $this->depositBooking($this->round(3, ['min_seats' => 8], confirmed: false));

        SendTripPaymentRemindersJob::dispatchSync();
        SendTripPaymentRemindersJob::dispatchSync();

        $got = fn (Booking $b) => SmartNotification::where('user_id', $b->user_id)->where('type', 'boarding_payment_due')->count();
        $this->assertSame([1, 1, 0, 0, 0], [$got($week), $got($tomorrow), $got($five), $got($paid), $got($unsure)]);

        Mail::assertQueued(BoardingPaymentDueMail::class, 2);
        // SMS ประหยัดเครดิต — ไม่ส่งตอน 7 วัน
        $this->assertSame([$tomorrow->id], SmsLog::where('sms_type', 'boarding_payment_due')->pluck('booking_id')->all());

        $summary = SmartNotification::where('user_id', $this->admin->id)->where('type', 'boarding_due_summary')->get();
        $this->assertCount(1, $summary);
        $this->assertStringContainsString('2 ใบ รวม ฿4,000', $summary[0]->title);
    }

    public function test_the_reminder_email_renders_in_every_language(): void
    {
        $booking = $this->depositBooking($this->round(3));
        $booking->load(['user', 'schedule.trip', 'passengers']);
        $items = app(BoardingPaymentService::class)->dues($booking);

        foreach (['th' => 'กรุณาชำระให้ครบก่อนขึ้นรถ', 'en' => 'Please pay in full before boarding', 'zh' => '请在上车前付清'] as $locale => $text) {
            app()->setLocale($locale);
            $html = (new BoardingPaymentDueMail($booking, 2000.0, $items, 3))->render();
            $this->assertStringContainsString($text, $html);
            $this->assertStringContainsString('฿2,000', $html);
        }
        app()->setLocale('th');
    }

    // ── ลิงก์จ่ายเงิน ─────────────────────────────────────────────────────────

    public function test_the_pay_link_collects_extra_amounts_too(): void
    {
        $booking = $this->booking(['total_amount' => 3500]);
        $url = '/pay/'.$booking->ensurePaymentToken();

        $this->get($url)->assertOk()->assertSee('ชำระยอดเพิ่มเติม')->assertSee('฿500');
        $this->post($url, ['slip_image' => UploadedFile::fake()->image('slip.jpg')])->assertRedirect($url);
        $this->assertEquals(3500, $booking->fresh()->paid_amount);
        $this->get($url)->assertOk()->assertSee('ชำระครบแล้ว');

        // ใบที่ยังไม่ยืนยันไม่มีหน้านี้ — ไม่งั้นจะบอกผิดว่าจ่ายครบ
        $pending = $this->booking(['status' => 'pending', 'paid_amount' => 0]);
        $this->get('/pay/'.$pending->ensurePaymentToken())->assertNotFound();
    }

    public function test_the_customer_sees_what_must_be_paid_before_boarding(): void
    {
        $booking = $this->depositBooking();

        $this->actingAs($booking->user, 'sanctum')->getJson("/api/v1/bookings/{$booking->booking_ref}")
            ->assertOk()
            ->assertJsonPath('data.boarding_payment.due', 2000)
            ->assertJsonPath('data.boarding_payment.blocked', true)
            ->assertJsonPath('data.boarding_payment.pay_url', $booking->fresh()->payUrl());

        $paid = $this->booking();
        $this->actingAs($paid->user, 'sanctum')->getJson("/api/v1/bookings/{$paid->booking_ref}")
            ->assertOk()
            ->assertJsonPath('data.boarding_payment.due', 0)
            ->assertJsonPath('data.boarding_payment.pay_url', null);
    }
}
