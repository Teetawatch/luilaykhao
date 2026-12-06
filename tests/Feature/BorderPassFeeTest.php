<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Setting;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\PartnerService;
use App\Support\MediaDisk;
use App\Support\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ค่าทำ Border Pass (BorderPassFeeService)
 *
 * เคสจริงที่มา: ลูกค้าแนบบัตรมา ทีมงานยื่นทำให้แล้ว ถึงวันบอกว่ามีพาสปอร์ตแล้ว —
 * ยอดจองไม่เคยมีค่าทำ 100 บาท และไม่มีอะไรกันลูกค้าเปลี่ยนเอกสารหลังทีมงานยื่น
 */
class BorderPassFeeTest extends TestCase
{
    use RefreshDatabase;

    private int $refSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(MediaDisk::slipDisk());
    }

    private function makeSchedule(?float $fee = 100, int $daysAhead = 30): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'ลาวใต้ ปากเซ',
            'slug' => 'laos-fee-'.uniqid(),
            'type' => 'trekking',
            'location' => 'Pakse',
            'destination_type' => 'international',
            'country_code' => 'LA',
            'travel_document_mode' => Trip::DOCS_PASSPORT_OR_BORDER_PASS,
            'border_pass_fee' => $fee,
            'difficulty' => 'easy',
            'duration_days' => 3,
            'max_participants' => 12,
            'price_per_person' => 6900,
            'status' => 'active',
        ]);

        return TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now('Asia/Bangkok')->addDays($daysAhead)->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDays($daysAhead + 2)->toDateString(),
            'total_seats' => 12,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
    }

    private function passenger(array $overrides = []): array
    {
        return array_merge([
            'title' => 'นาย',
            'name' => 'สมชาย ใจดี',
            'nickname' => 'ชาย',
            'id_card' => '1234567890123',
            'phone' => '0810000000',
            'blood_group' => 'A',
            'halal_food' => false,
            'emergency_contact' => 'สมหญิง',
            'emergency_phone' => '0820000000',
        ], $overrides);
    }

    /** ใบจองที่ยืนยันแล้ว: คนแรกเป็นพาสปอร์ต ไม่มีค่าทำ */
    private function confirmedBooking(TripSchedule $schedule, array $passenger = [], float $total = 6900, float $paid = 6900): Booking
    {
        $booking = Booking::create([
            'booking_ref' => sprintf('LLK-20261206-%04d', ++$this->refSeq),
            'user_id' => User::factory()->create()->id,
            'schedule_id' => $schedule->id,
            'status' => 'confirmed',
            'payment_type' => 'full',
            'total_amount' => $total,
            'paid_amount' => $paid,
        ]);

        BookingPassenger::create([
            'booking_id' => $booking->id,
            'name' => 'สมชาย ใจดี',
            'nationality' => 'TH',
            'id_card' => '1234567890123',
            'travel_document' => Trip::DOC_PASSPORT,
            'name_en' => 'SOMCHAI JAIDEE',
            'passport_no' => 'AA1234567',
            'passport_expires_at' => now()->addYears(3)->toDateString(),
            ...$passenger,
        ]);

        return $booking->fresh(['passengers', 'schedule.trip']);
    }

    private function switchTo(Booking $booking, string $choice, ?User $as = null)
    {
        $passenger = $booking->passengers->first();
        $row = $choice === Trip::DOC_BORDER_PASS
            ? ['id' => $passenger->id, 'travel_document' => 'border_pass']
            : ['id' => $passenger->id, 'travel_document' => 'passport', 'name_en' => 'SOMCHAI JAIDEE',
                'passport_no' => 'AA7654321', 'passport_expires_at' => now()->addYears(3)->toDateString()];

        return $this->actingAs($as ?? $booking->user, 'sanctum')
            ->postJson("/api/v1/bookings/{$booking->booking_ref}/travel-documents", ['passengers' => [$row]]);
    }

    private function admin(): User
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    /* ── ตอนจอง ───────────────────────────────────────────────── */

    public function test_booking_with_a_border_pass_adds_the_fee_per_person(): void
    {
        $schedule = $this->makeSchedule(100);

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/v1/bookings', [
                'schedule_id' => $schedule->id,
                'passengers' => [
                    $this->passenger(['travel_document' => 'border_pass']),
                    $this->passenger([
                        'name' => 'สมหญิง ใจงาม', 'id_card' => '1101700207251',
                        'travel_document' => 'passport', 'name_en' => 'SOMYING JAINGAM',
                        'passport_no' => 'AA1234567', 'passport_expires_at' => now()->addYears(3)->toDateString(),
                    ]),
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.border_pass_total', 100);

        $booking = $schedule->bookings()->with('passengers')->first();
        $this->assertEquals(6900 * 2 + 100, (float) $booking->total_amount);
        $this->assertEquals(100, (float) $booking->border_pass_total);
        $this->assertEquals(100, (float) $booking->passengers->firstWhere('travel_document', 'border_pass')->border_pass_fee);
        $this->assertNull($booking->passengers->firstWhere('travel_document', 'passport')->border_pass_fee);
    }

    public function test_a_trip_without_a_fee_charges_nothing(): void
    {
        $schedule = $this->makeSchedule(null);

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/v1/bookings', [
                'schedule_id' => $schedule->id,
                'passengers' => [$this->passenger(['travel_document' => 'border_pass'])],
            ])
            ->assertCreated();

        $this->assertEquals(6900, (float) $schedule->bookings()->first()->total_amount);
    }

    public function test_manual_booking_adds_the_fee_too(): void
    {
        $schedule = $this->makeSchedule(100);

        $response = $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/bookings/manual', [
                'schedule_id' => $schedule->id,
                'customer_name' => 'สมชาย ใจดี',
                'phone' => '0810000000',
                'email' => 'manual-fee@example.test',
                'passengers' => [$this->passenger(['travel_document' => 'border_pass'])],
                'status' => 'pending',
                'payment_type' => 'full',
                'send_email' => false,
            ])->assertCreated();

        $booking = Booking::with('passengers')->findOrFail($response->json('data.id'));
        $this->assertEquals(7000, (float) $booking->total_amount);
        $this->assertEquals(100, (float) $booking->border_pass_total);
        // ไม่บวกซ้ำจากตัวคิดเงินตอนบันทึกผู้เดินทาง
        $this->assertEquals(100, (float) $booking->passengers->first()->border_pass_fee);
    }

    /* ── เปลี่ยนเอกสารทีหลัง ─────────────────────────────────────── */

    public function test_switching_to_border_pass_later_becomes_an_extra_payment(): void
    {
        $booking = $this->confirmedBooking($this->makeSchedule(100));

        $this->switchTo($booking, Trip::DOC_BORDER_PASS)
            ->assertOk()
            ->assertJsonPath('data.passengers.0.border_pass_fee', 100)
            ->assertJsonPath('data.passport.border_pass_fee', 100);

        $booking->refresh();
        $this->assertEquals(7000, (float) $booking->total_amount);
        $this->assertEquals(100, $booking->extraDueAmount());
    }

    public function test_switching_back_before_paying_removes_the_fee(): void
    {
        $booking = $this->confirmedBooking($this->makeSchedule(100));
        $this->switchTo($booking, Trip::DOC_BORDER_PASS)->assertOk();

        $this->switchTo($booking->fresh(['passengers']), Trip::DOC_PASSPORT)->assertOk();

        $booking->refresh();
        $this->assertEquals(6900, (float) $booking->total_amount);
        $this->assertEquals(0, (float) $booking->border_pass_total);
        $this->assertNull($booking->passengers()->first()->border_pass_fee);
    }

    public function test_a_paid_fee_is_not_refunded_when_switching_to_passport(): void
    {
        $booking = $this->confirmedBooking($this->makeSchedule(100), [
            'travel_document' => Trip::DOC_BORDER_PASS, 'name_en' => null, 'passport_no' => null, 'passport_expires_at' => null,
        ]);
        // ผู้เดินทางที่เป็น Border Pass ถูกคิดค่าทำตอนสร้าง (6900 + 100) — ลูกค้าจ่ายครบแล้ว
        $booking->update(['paid_amount' => (float) $booking->fresh()->total_amount]);

        $this->switchTo($booking->fresh(['passengers']), Trip::DOC_PASSPORT)->assertOk();

        $booking->refresh();
        $this->assertSame('passport', $booking->passengers()->first()->travel_document);
        $this->assertEquals(100, (float) $booking->passengers()->first()->border_pass_fee);
        $this->assertEquals(0, $booking->extraDueAmount());
    }

    public function test_an_unpaid_deposit_balance_shrinks_when_the_fee_is_removed(): void
    {
        $booking = $this->confirmedBooking($this->makeSchedule(100), [], 6900, 2000);
        $booking->update(['payment_type' => 'deposit', 'deposit_amount' => 2000, 'balance_amount' => 4900]);

        $this->switchTo($booking, Trip::DOC_BORDER_PASS)->assertOk();
        // ค่าทำลอยอยู่เป็นยอดเพิ่มเติม — จ่ายรวมกับยอดคงเหลือ
        $booking->refresh();
        $booking->update(['balance_amount' => 5000]);

        $this->switchTo($booking->fresh(['passengers']), Trip::DOC_PASSPORT)->assertOk();

        $booking->refresh();
        $this->assertEquals(6900, (float) $booking->total_amount);
        $this->assertEquals(4900, (float) $booking->balance_amount);
    }

    /* ── ล็อก ───────────────────────────────────────────────────── */

    public function test_once_submitted_the_customer_cannot_switch_to_passport(): void
    {
        $schedule = $this->makeSchedule(100);
        $booking = $this->confirmedBooking($schedule);
        $this->switchTo($booking, Trip::DOC_BORDER_PASS)->assertOk();
        $passenger = $booking->passengers->first();

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/calendar/schedules/{$schedule->id}/border-pass/submitted", [
                'passenger_ids' => [$passenger->id],
                'submitted' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.changed', 1);

        $this->actingAs($booking->user, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}/travel-documents")
            ->assertJsonPath('data.passengers.0.border_pass_submitted', true)
            ->assertJsonPath('data.passengers.0.document_locked', true);

        $this->switchTo($booking->fresh(['passengers']), Trip::DOC_PASSPORT)->assertStatus(422);
        $this->assertSame('border_pass', $passenger->fresh()->travel_document);

        // ลิงก์ตามเก็บในอีเมลก็ถูกล็อกเหมือนกัน
        $token = $booking->fresh()->ensurePassportToken();
        $this->post("/booking-passport/{$token}", [
            'travel_document' => [$passenger->id => 'passport'],
            'name_en' => [$passenger->id => 'SOMCHAI JAIDEE'],
            'passport_no' => [$passenger->id => 'AA7654321'],
            'passport_expires_at' => [$passenger->id => now()->addYears(3)->toDateString()],
        ])->assertSessionHasErrors('passengers');
        $this->assertSame('border_pass', $passenger->fresh()->travel_document);

        // ทีมงานยังแก้ให้ได้ — แต่ยื่นไปแล้ว ค่าทำไม่คืน
        $this->switchTo($booking->fresh(['passengers']), Trip::DOC_PASSPORT, $this->admin())->assertOk();
        $this->assertSame('passport', $passenger->fresh()->travel_document);
        $this->assertEquals(7000, (float) $booking->fresh()->total_amount);
    }

    public function test_close_to_departure_the_customer_cannot_switch_either_way(): void
    {
        Setting::put(SiteSettings::KEY, [...SiteSettings::DEFAULTS, 'border_pass_lock_days' => 3]);
        $booking = $this->confirmedBooking($this->makeSchedule(100, 2));

        $this->switchTo($booking, Trip::DOC_BORDER_PASS)->assertStatus(422);
        $this->assertEquals(6900, (float) $booking->fresh()->total_amount);
    }

    public function test_the_friend_link_respects_the_lock(): void
    {
        $schedule = $this->makeSchedule(100);
        $booking = $this->confirmedBooking($schedule, [
            'travel_document' => Trip::DOC_BORDER_PASS, 'name_en' => null, 'passport_no' => null, 'passport_expires_at' => null,
            'self_fill_token' => 'locked-friend', 'self_fill_expires_at' => now()->addDay(),
        ]);
        $booking->passengers->first()->forceFill(['border_pass_submitted_at' => now()])->saveQuietly();

        $this->post('/p/locked-friend', [
            'name' => 'สมชาย ใจดี',
            'phone' => '0812345678',
            'travel_document' => 'passport',
            'name_en' => 'SOMCHAI JAIDEE',
            'passport_no' => 'AA7654321',
            'passport_expires_at' => now()->addYears(3)->toDateString(),
        ])->assertSessionHasErrors('travel_document');

        $this->assertSame('border_pass', $booking->passengers->first()->fresh()->travel_document);
    }

    /* ── หน้าลิงก์ให้ลูกค้ากรอกเอง: เห็น "ค่าเอกสาร +100 บาท" ข้างตัวเลือกเลย ── */

    public function test_the_friend_fill_link_shows_the_document_fee_beside_the_choice(): void
    {
        $this->confirmedBooking($this->makeSchedule(100), [
            'travel_document' => null, 'name_en' => null, 'passport_no' => null, 'passport_expires_at' => null,
            'self_fill_token' => 'fee-friend', 'self_fill_expires_at' => now()->addDay(),
        ]);

        $this->get('/p/fee-friend')->assertOk()->assertSee('ค่าเอกสาร +100 บาท');
    }

    public function test_the_passport_follow_up_link_shows_the_document_fee_beside_the_choice(): void
    {
        $booking = $this->confirmedBooking($this->makeSchedule(100), [
            'travel_document' => null, 'name_en' => null, 'passport_no' => null, 'passport_expires_at' => null,
        ]);

        $this->get('/booking-passport/'.$booking->ensurePassportToken())->assertOk()->assertSee('ค่าเอกสาร +100 บาท');
    }

    public function test_no_fee_means_no_document_fee_badge(): void
    {
        $booking = $this->confirmedBooking($this->makeSchedule(null), [
            'travel_document' => null, 'name_en' => null, 'passport_no' => null, 'passport_expires_at' => null,
            'self_fill_token' => 'free-friend', 'self_fill_expires_at' => now()->addDay(),
        ]);

        $this->get('/p/free-friend')->assertOk()->assertDontSee('ค่าเอกสาร');
        $this->get('/booking-passport/'.$booking->ensurePassportToken())->assertOk()->assertDontSee('ค่าเอกสาร');
    }

    /* ── แอดมินเรียกเก็บย้อนหลัง (เคสลูกค้าบอกวันเดินทางว่ามีพาสปอร์ตแล้ว) ── */

    public function test_admin_can_charge_the_fee_after_the_fact_even_for_a_passport_holder(): void
    {
        // ทริปที่ยังไม่เคยตั้งค่าทำ — ใบจองไม่มีค่าทำ ลูกค้าเปลี่ยนเป็นพาสปอร์ตไปแล้ว
        $schedule = $this->makeSchedule(null);
        $booking = $this->confirmedBooking($schedule);
        $passenger = $booking->passengers->first();
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/bookings/{$booking->booking_ref}/border-pass-fee", ['passenger_ids' => [$passenger->id]])
            ->assertStatus(422);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/bookings/{$booking->booking_ref}/border-pass-fee", [
                'passenger_ids' => [$passenger->id],
                'amount' => 100,
            ])
            ->assertOk()
            ->assertJsonPath('data.charged', 1)
            ->assertJsonPath('data.extra_due', 100);

        $booking->refresh();
        $this->assertEquals(7000, (float) $booking->total_amount);
        $this->assertEquals(100, (float) $booking->border_pass_total);
        $this->assertNotNull($passenger->fresh()->border_pass_submitted_at);
        $this->assertTrue(SmartNotification::where('user_id', $booking->user_id)->where('type', 'border_pass_fee_added')->exists());

        // กดซ้ำไม่คิดซ้ำ
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/bookings/{$booking->booking_ref}/border-pass-fee", [
                'passenger_ids' => [$passenger->id],
                'amount' => 100,
            ])
            ->assertStatus(422);
        $this->assertEquals(7000, (float) $booking->fresh()->total_amount);
    }

    public function test_the_round_list_keeps_people_who_switched_after_submission(): void
    {
        $schedule = $this->makeSchedule(100);
        $booking = $this->confirmedBooking($schedule);
        $this->switchTo($booking, Trip::DOC_BORDER_PASS)->assertOk();
        $booking->passengers->first()->forceFill(['border_pass_submitted_at' => now()])->saveQuietly();
        $admin = $this->admin();
        $this->switchTo($booking->fresh(['passengers']), Trip::DOC_PASSPORT, $admin)->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/admin/calendar/schedules/{$schedule->id}/border-pass")
            ->assertOk()
            ->assertJsonPath('data.fee', 100)
            ->assertJsonPath('data.passengers.0.switched_to_passport', true)
            ->assertJsonPath('data.passengers.0.fee', 100)
            ->assertJsonPath('data.passengers.0.booking_extra_due', 100);
    }

    public function test_partner_commission_base_excludes_the_fee(): void
    {
        $booking = $this->confirmedBooking($this->makeSchedule(100));
        $this->switchTo($booking, Trip::DOC_BORDER_PASS)->assertOk();

        $this->assertEquals(6900, app(PartnerService::class)->baseAmount($booking->fresh()));
    }
}
