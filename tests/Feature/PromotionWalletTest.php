<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Promotion;
use App\Models\SavedPromotion;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\BookingService;
use App\Services\PromotionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * หน้า "คูปองของฉัน" ในแอป — ทุกใบที่เก็บไว้ พร้อมสถานะ ใช้ได้ / ใช้แล้ว / หมดอายุ
 * และเหตุผลจริง (ต่างจาก promotions/saved ที่ส่งเฉพาะใบที่ยังใช้ได้)
 */
class PromotionWalletTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    private function trip(array $extra = []): Trip
    {
        return Trip::create(array_merge([
            'title' => 'ทริป '.uniqid(), 'slug' => 'trip-'.uniqid(), 'type' => 'trekking',
            'location' => 'เลย', 'difficulty' => 'easy', 'duration_days' => 1,
            'max_participants' => 20, 'price_per_person' => 1000, 'status' => 'active',
        ], $extra));
    }

    private function promo(string $code, array $extra = []): Promotion
    {
        return Promotion::create(array_merge([
            'code' => $code, 'name' => 'Promo '.$code, 'type' => 'fixed', 'value' => 100,
            'is_active' => true,
        ], $extra));
    }

    private function saved(string $code, array $extra = []): Promotion
    {
        $promotion = $this->promo($code, $extra);
        app(PromotionService::class)->claim($promotion, $this->user->id);

        return $promotion;
    }

    private function book(string $code): Booking
    {
        $schedule = TripSchedule::create([
            'trip_id' => $this->trip()->id,
            'departure_date' => now('Asia/Bangkok')->addDays(30)->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDays(30)->toDateString(),
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
        ]);

        return app(BookingService::class)->createBooking(
            userId: $this->user->id,
            scheduleId: $schedule->id,
            passengers: [['name' => 'ผู้เดินทาง', 'phone' => '0812345678']],
            promotionCode: $code,
            verifySeatLocks: false,
        );
    }

    /** [code => แถว] */
    private function wallet(): array
    {
        return collect(
            $this->actingAs($this->user, 'sanctum')->getJson('/api/v1/promotions/wallet')->assertOk()->json('data')
        )->keyBy('code')->all();
    }

    private function thaiDay(int $offset): string
    {
        return now('Asia/Bangkok')->addDays($offset)->toDateString();
    }

    public function test_wallet_needs_a_login_and_shows_only_my_coupons(): void
    {
        $this->getJson('/api/v1/promotions/wallet')->assertUnauthorized();

        $this->saved('MINE');
        $other = User::factory()->create();
        app(PromotionService::class)->claim($this->promo('THEIRS'), $other->id);

        $this->assertSame(['MINE'], array_keys($this->wallet()));
    }

    public function test_each_coupon_carries_its_status_and_the_real_reason(): void
    {
        $this->saved('OK', ['end_date' => $this->thaiDay(5)]);
        $this->saved('PAST')->update(['end_date' => $this->thaiDay(-1)]);
        $this->saved('LAPSED')->update(['is_flash_sale' => true, 'ends_at' => now()->subMinute()]);
        $this->saved('FULL')->update(['max_uses' => 5, 'used_count' => 5]);
        $this->saved('OFF')->update(['is_active' => false]);

        $states = collect($this->wallet())->map(fn ($r) => [$r['wallet_status'], $r['wallet_reason']]);

        $this->assertSame(['usable', null], $states['OK']);
        $this->assertSame(['expired', 'expired'], $states['PAST']);
        $this->assertSame(['expired', 'expired'], $states['LAPSED']);
        $this->assertSame(['expired', 'used_up'], $states['FULL']);
        $this->assertSame(['expired', 'closed'], $states['OFF']);
    }

    public function test_a_coupon_is_still_usable_on_its_last_thai_day(): void
    {
        // 01:00 น. ไทยของวันสุดท้าย — UTC ยังเป็นเมื่อวาน
        $this->travelTo(now('Asia/Bangkok')->addDay()->setTime(1, 0));
        $this->saved('LAST', ['end_date' => $this->thaiDay(0)]);
        $this->assertSame('usable', $this->wallet()['LAST']['wallet_status']);

        $this->travelTo(now('Asia/Bangkok')->addDay()->setTime(0, 5));
        $this->assertSame('expired', $this->wallet()['LAST']['wallet_status']);
    }

    public function test_used_up_my_own_limit_is_used_and_comes_back_after_cancelling(): void
    {
        $this->saved('ONCE', ['per_user_limit' => 1]);
        $booking = $this->book('ONCE');

        $row = $this->wallet()['ONCE'];
        $this->assertSame('used', $row['wallet_status']);
        $this->assertNull($row['wallet_reason']);
        $this->assertNotNull($row['used_at']);

        $booking->update(['status' => 'cancelled']);
        $row = $this->wallet()['ONCE'];
        $this->assertSame('usable', $row['wallet_status']);
        $this->assertNull($row['used_at']);
    }

    public function test_a_code_i_used_that_later_expires_is_used_not_expired(): void
    {
        $promo = $this->saved('MANY');
        $this->book('MANY');
        // ไม่จำกัดครั้งต่อคน — ยังใช้ซ้ำได้
        $this->assertSame('usable', $this->wallet()['MANY']['wallet_status']);

        $promo->refresh()->update(['end_date' => $this->thaiDay(-1)]);
        $this->assertSame('used', $this->wallet()['MANY']['wallet_status']);
    }

    public function test_a_limited_coupon_i_hold_stays_usable_when_all_are_claimed(): void
    {
        $this->saved('HELD', ['claim_limit' => 1]);
        // เก็บไว้ก่อนแอดมินตั้งโควตา = ไม่ได้ถือใบ และใบหมดแล้ว
        $late = $this->saved('MISSED');
        $late->claimed_count = 1;
        $late->claim_limit = 1;
        $late->save();

        $wallet = $this->wallet();
        $this->assertSame('usable', $wallet['HELD']['wallet_status']);
        $this->assertTrue($wallet['HELD']['is_claimed']);
        $this->assertSame(['expired', 'used_up'], [$wallet['MISSED']['wallet_status'], $wallet['MISSED']['wallet_reason']]);
    }

    public function test_expired_coupons_leave_after_ninety_days_but_used_ones_stay(): void
    {
        $this->saved('RECENT')->update(['end_date' => $this->thaiDay(-89)]);
        $this->saved('ANCIENT')->update(['end_date' => $this->thaiDay(-92)]);
        $this->saved('USED', ['per_user_limit' => 1]);
        $this->book('USED');
        Promotion::where('code', 'USED')->update(['end_date' => $this->thaiDay(-200)]);

        $this->assertEqualsCanonicalizing(['RECENT', 'USED'], array_keys($this->wallet()));
    }

    public function test_a_coupon_for_one_trip_names_the_trip_while_it_is_on_sale(): void
    {
        $trip = $this->trip(['title' => 'ภูกระดึง']);
        $hidden = $this->trip(['status' => 'inactive']);
        $this->saved('SINGLE', ['trip_ids' => [$trip->id]]);
        $this->saved('HIDDEN', ['trip_ids' => [$hidden->id]]);
        $this->saved('TWO', ['trip_ids' => [$trip->id, $hidden->id]]);
        $this->saved('ANY');

        $wallet = $this->wallet();
        $this->assertSame(['slug' => $trip->slug, 'title' => 'ภูกระดึง'], $wallet['SINGLE']['trip']);
        $this->assertNull($wallet['HIDDEN']['trip']);
        $this->assertNull($wallet['TWO']['trip']);
        $this->assertNull($wallet['ANY']['trip']);
    }

    public function test_the_wallet_agrees_with_the_saved_list_old_apps_read(): void
    {
        $this->saved('A1');
        $this->saved('A2', ['claim_limit' => 1]);
        $this->saved('GONE')->update(['is_active' => false]);
        $this->saved('LATER')->update(['start_date' => $this->thaiDay(3)]);

        $saved = collect($this->actingAs($this->user, 'sanctum')->getJson('/api/v1/promotions/saved')->json('data'));
        $usable = collect($this->wallet())->where('wallet_status', 'usable');

        $this->assertEqualsCanonicalizing($saved->pluck('code')->all(), $usable->pluck('code')->all());
        $this->assertArrayNotHasKey('wallet_status', $saved->first());
        // แอดมินเลื่อนวันเริ่มออกไป — ยังไม่ใช่ทั้งใช้ได้และหมดอายุ รอวันเริ่มแล้วกลับมาเอง
        $this->assertArrayNotHasKey('LATER', $this->wallet());
        $this->assertSame(4, SavedPromotion::count());
    }
}
