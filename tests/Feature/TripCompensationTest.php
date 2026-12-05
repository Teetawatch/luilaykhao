<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\GiftVoucher;
use App\Models\Promotion;
use App\Models\SavedPromotion;
use App\Models\ScheduleCompensation;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\AccountClaimService;
use App\Services\PromotionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TripCompensationTest extends TestCase
{
    use RefreshDatabase;

    private TripSchedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        foreach (['admin', 'operator'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        $trip = Trip::create([
            'title' => 'ภูกระดึง',
            'slug' => 'comp-trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เลย',
            'difficulty' => 'easy',
            'duration_days' => 2,
            'max_participants' => 20,
            'price_per_person' => 2500,
            'status' => 'active',
        ]);

        $this->schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now('Asia/Bangkok')->subDay()->toDateString(),
            'return_date' => now('Asia/Bangkok')->toDateString(),
            'total_seats' => 20,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
    }

    private function admin(string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /** @param  list<bool>  $notGoing  หนึ่งค่าต่อผู้โดยสาร (true = แจ้งไม่ไป) */
    private function booking(User $owner, array $notGoing = [false], string $status = 'confirmed', ?TripSchedule $schedule = null): Booking
    {
        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $owner->id,
            'schedule_id' => ($schedule ?? $this->schedule)->id,
            'status' => $status,
            'qr_code' => Booking::generateQrCode(),
            'total_amount' => 2500 * count($notGoing),
            'paid_amount' => $status === 'confirmed' ? 2500 * count($notGoing) : 0,
        ]);

        foreach ($notGoing as $i => $out) {
            $p = BookingPassenger::create(['booking_id' => $booking->id, 'name' => "ผู้เดินทาง {$i}", 'phone' => '0800000000']);
            if ($out) {
                $p->forceFill(['not_going_at' => now()])->save();
            }
        }

        return $booking;
    }

    private function issue(User $admin, array $payload)
    {
        return $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/schedules/{$this->schedule->id}/compensations", array_merge([
            'reason' => 'ขออภัยที่รถเสียระหว่างทาง ทำให้ทริปล่าช้า',
            'expires_on' => now('Asia/Bangkok')->addDays(180)->toDateString(),
        ], $payload));
    }

    public function test_voucher_per_traveller_lands_in_each_owners_wallet_and_skips_unpaid_and_not_going(): void
    {
        $admin = $this->admin();
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $pending = User::factory()->create();
        $cancelled = User::factory()->create();

        $aliceBooking = $this->booking($alice, [false, false, true]); // 3 คน แจ้งไม่ไป 1
        $this->booking($bob, [false]);
        $this->booking($pending, [false], 'pending');
        $this->booking($cancelled, [false], 'cancelled');

        $this->issue($admin, ['kind' => 'voucher', 'basis' => 'per_traveller', 'value' => 300])
            ->assertCreated()
            ->assertJsonPath('data.recipients_count', 2)
            ->assertJsonPath('data.total_value', 900);

        $aliceVoucher = GiftVoucher::where('owner_user_id', $alice->id)->sole();
        $this->assertSame(600.0, (float) $aliceVoucher->balance);
        $this->assertTrue($aliceVoucher->is_complimentary);
        $this->assertSame(GiftVoucher::STATUS_ACTIVE, $aliceVoucher->status);
        $this->assertSame(now('Asia/Bangkok')->addDays(180)->toDateString(), $aliceVoucher->expires_at->timezone('Asia/Bangkok')->toDateString());
        $this->assertSame(300.0, (float) GiftVoucher::where('owner_user_id', $bob->id)->sole()->balance);
        $this->assertSame(0, GiftVoucher::whereIn('owner_user_id', [$pending->id, $cancelled->id])->count());

        // อยู่ในกระเป๋าบัตรของลูกค้าเลย ไม่ต้องกรอกรหัส
        $this->actingAs($alice, 'sanctum')->getJson('/api/v1/gift-vouchers')
            ->assertOk()
            ->assertJsonCount(1, 'data.wallet');

        $note = SmartNotification::where('user_id', $alice->id)->where('type', 'trip_compensation')->sole();
        $this->assertStringContainsString('฿600', $note->body);
        $this->assertStringContainsString('รถเสียระหว่างทาง', $note->body);
        $this->assertSame($aliceVoucher->id, $note->data['voucher_id']);

        $this->assertDatabaseHas('schedule_compensation_recipients', [
            'booking_id' => $aliceBooking->id,
            'travellers' => 2,
            'gift_voucher_id' => $aliceVoucher->id,
        ]);
    }

    public function test_voucher_per_booking_gives_the_same_amount_to_every_booking(): void
    {
        $admin = $this->admin();
        $alice = User::factory()->create();
        $this->booking($alice, [false, false, false]);

        $this->issue($admin, ['kind' => 'voucher', 'basis' => 'per_booking', 'value' => 500])->assertCreated();

        $this->assertSame(500.0, (float) GiftVoucher::where('owner_user_id', $alice->id)->sole()->balance);
    }

    public function test_discount_code_is_saved_to_every_owner_and_outsiders_cannot_use_it(): void
    {
        $admin = $this->admin();
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $outsider = User::factory()->create();
        $this->booking($alice);
        $this->booking($alice); // จองสองใบ ได้คูปองใบเดียว
        $this->booking($bob);

        $response = $this->issue($admin, ['kind' => 'discount', 'discount_type' => 'percent', 'value' => 15])
            ->assertCreated()
            ->assertJsonPath('data.recipients_count', 3);

        $promotion = Promotion::where('code', $response->json('data.promotion_code'))->sole();
        $this->assertStringStartsWith('SORRY', $promotion->code);
        $this->assertSame(2, $promotion->claim_limit);
        $this->assertSame(2, $promotion->claimed_count);
        $this->assertSame(1, $promotion->per_user_limit);
        $this->assertSame(2, SavedPromotion::where('promotion_id', $promotion->id)->whereNotNull('claimed_at')->count());

        $rules = app(PromotionService::class);
        $this->assertNull($rules->problemFor($promotion, $alice->id, $this->schedule->trip_id));
        $this->assertSame('คูปองนี้ถูกเก็บครบจำนวนแล้ว', $rules->problemFor($promotion, $outsider->id, $this->schedule->trip_id));

        $this->actingAs($bob, 'sanctum')->getJson('/api/v1/promotions/saved')
            ->assertOk()
            ->assertJsonPath('data.0.code', $promotion->code);

        $this->assertSame(1, SmartNotification::where('user_id', $alice->id)->where('type', 'trip_compensation')->count());
    }

    public function test_second_round_of_compensation_skips_bookings_already_compensated_unless_picked(): void
    {
        $admin = $this->admin();
        $alice = User::factory()->create();
        $booking = $this->booking($alice);

        $this->issue($admin, ['kind' => 'voucher', 'value' => 200])->assertCreated();

        $this->issue($admin, ['kind' => 'voucher', 'value' => 200])
            ->assertStatus(422)
            ->assertJsonPath('message', 'ไม่มีการจองที่จะได้รับการชดเชย (ต้องเป็นการจองที่ยืนยันแล้วของรอบนี้)');

        $this->issue($admin, ['kind' => 'discount', 'discount_type' => 'fixed', 'value' => 300, 'booking_ids' => [$booking->id]])
            ->assertCreated();

        $overview = $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/admin/schedules/{$this->schedule->id}/compensations")
            ->assertOk();

        $overview->assertJsonPath('data.bookings.0.booking_ref', $booking->booking_ref)
            ->assertJsonPath('data.bookings.0.compensated', ['voucher', 'discount'])
            ->assertJsonCount(2, 'data.history');
    }

    public function test_booking_ids_from_another_round_are_ignored(): void
    {
        $admin = $this->admin();
        $other = TripSchedule::create([
            'trip_id' => $this->schedule->trip_id,
            'departure_date' => now('Asia/Bangkok')->addDays(10)->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDays(10)->toDateString(),
            'total_seats' => 10,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
        $elsewhere = $this->booking(User::factory()->create(), [false], 'confirmed', $other);

        $this->issue($admin, ['kind' => 'voucher', 'value' => 200, 'booking_ids' => [$elsewhere->id]])->assertStatus(422);
        $this->assertSame(0, GiftVoucher::count());
    }

    public function test_operator_can_view_but_only_admin_can_issue(): void
    {
        $this->booking(User::factory()->create());
        $operator = $this->admin('operator');

        $this->actingAs($operator, 'sanctum')
            ->getJson("/api/v1/admin/schedules/{$this->schedule->id}/compensations")
            ->assertOk()
            ->assertJsonCount(1, 'data.bookings');

        $this->issue($operator, ['kind' => 'voucher', 'value' => 200])->assertForbidden();
        $this->issue($this->admin(), ['kind' => 'voucher', 'value' => 200])->assertCreated();
    }

    public function test_rejects_bad_values(): void
    {
        $admin = $this->admin();
        $this->booking(User::factory()->create());

        $this->issue($admin, ['kind' => 'voucher', 'value' => 200, 'expires_on' => now('Asia/Bangkok')->addDay()->toDateString()])
            ->assertStatus(422);
        $this->issue($admin, ['kind' => 'discount', 'discount_type' => 'percent', 'value' => 150])->assertStatus(422);
        $this->issue($admin, ['kind' => 'voucher', 'value' => 50000])->assertStatus(422);
        $this->issue($admin, ['kind' => 'discount', 'value' => 10])->assertStatus(422)->assertJsonValidationErrors('discount_type');

        $this->assertSame(0, ScheduleCompensation::count());
        $this->assertSame(0, GiftVoucher::count());
    }

    public function test_vouchers_follow_a_shadow_account_merged_into_a_real_one(): void
    {
        $admin = $this->admin();
        $shadow = User::factory()->create();
        $shadow->forceFill(['is_shadow' => true])->save();
        $this->booking($shadow);

        $this->issue($admin, ['kind' => 'voucher', 'value' => 400])->assertCreated();

        $real = User::factory()->create();
        app(AccountClaimService::class)->mergeInto($real, $shadow);

        $this->assertSame($real->id, GiftVoucher::sole()->owner_user_id);
    }
}
