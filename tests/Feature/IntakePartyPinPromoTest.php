<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\CustomerIntake;
use App\Models\CustomerIntakePerson;
use App\Models\GiftVoucher;
use App\Models\IntakeLink;
use App\Models\Promotion;
use App\Models\SchedulePickupPoint;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\MediaDisk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ลิงก์เก็บข้อมูลลูกค้า: กรอกหลายคนและเลือกหลายที่นั่งในครั้งเดียว ปักหมุดจุดรับ
 * และใช้โค้ดส่วนลดก่อนกดจอง
 */
class IntakePartyPinPromoTest extends TestCase
{
    use RefreshDatabase;

    private TripSchedule $schedule;

    private IntakeLink $link;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['customer', 'admin'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        Mail::fake();
        Storage::fake(MediaDisk::slipDisk());

        $trip = Trip::create([
            'title' => 'เขาหลวง สุโขทัย',
            'slug' => 'khao-luang-'.uniqid(),
            'type' => 'trekking',
            'location' => 'สุโขทัย',
            'difficulty' => 'medium',
            'duration_days' => 2,
            'max_participants' => 20,
            'price_per_person' => 3000,
            'status' => 'active',
        ]);
        $this->schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now('Asia/Bangkok')->addMonth()->toDateString(),
            'return_date' => now('Asia/Bangkok')->addMonth()->addDay()->toDateString(),
            'total_seats' => 20,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
        $this->link = new IntakeLink([
            'trip_schedule_id' => $this->schedule->id,
            'booking_type' => IntakeLink::TYPE_NORMAL,
            'label' => 'ไลน์ OA',
            'is_active' => true,
        ]);
        $this->link->token = IntakeLink::mintToken();
        $this->link->save();
    }

    private function point(string $name, float $price, float $lat, float $lng): SchedulePickupPoint
    {
        return SchedulePickupPoint::create([
            'schedule_id' => $this->schedule->id,
            'region' => 'bangkok',
            'region_label' => 'กรุงเทพฯ',
            'pickup_location' => $name,
            'price' => $price,
            'latitude' => $lat,
            'longitude' => $lng,
            'sort_order' => 1,
        ]);
    }

    private function person(array $overrides = []): array
    {
        return array_merge([
            'title' => 'นาย',
            'name' => 'สมชาย ใจดี',
            'nickname' => 'ชาย',
            'phone' => '081-234-5678',
            'email' => 'somchai@example.com',
            'id_card' => '1101700207251',
            'birth_date' => '1994-05-02',
            'blood_group' => '',
            'emergency_contact' => 'สมหญิง ใจดี',
            'emergency_relation' => 'พี่น้อง',
            'emergency_phone' => '089-999-8888',
            'allergies' => 'ไม่มี',
            'health_notes' => 'ไม่มี',
            'halal_food' => '0',
            'seat_id' => 'A1',
        ], $overrides);
    }

    private function friend(array $overrides = []): array
    {
        return $this->person(array_merge([
            'name' => 'มานี รักเรียน',
            'nickname' => 'มานี',
            'phone' => '',
            'email' => '',
            'seat_id' => 'A2',
        ], $overrides));
    }

    /** @param  array<int, array<string, mixed>>  $friends */
    private function party(array $friends, array $lead = []): array
    {
        return $this->person(array_merge([
            'party_size' => count($friends) + 1,
            'consent' => '1',
            'consent_companions' => '1',
            'companions' => $friends,
        ], $lead));
    }

    private function open(array $friends, array $lead = []): CustomerIntake
    {
        $this->post("/r/{$this->link->token}", $this->party($friends, $lead))->assertSessionHasNoErrors();

        return CustomerIntake::firstOrFail();
    }

    private function book(CustomerIntake $intake): Booking
    {
        $this->post("/g/{$intake->token}/book", [
            'accepted_terms' => '1',
            'terms_version' => config('legal.terms_version'),
        ])->assertSessionHasNoErrors()->assertRedirect("/g/{$intake->token}/pay");

        return Booking::with('passengers')->firstOrFail();
    }

    public function test_one_person_fills_in_everyone_and_picks_every_seat_at_once(): void
    {
        $intake = $this->open([
            $this->friend(),
            $this->friend(['name' => 'ปิติ มีสุข', 'nickname' => 'ปิติ', 'seat_id' => 'A3']),
        ]);

        $people = $intake->people()->orderBy('id')->get();
        $this->assertSame(['A1', 'A2', 'A3'], $people->pluck('seat_id')->all());
        $this->assertSame([true, false, false], $people->pluck('is_lead')->map(fn ($lead) => (bool) $lead)->all());
        $this->assertSame(3, $intake->party_size);

        $booking = $this->book($intake);
        $this->assertCount(3, $booking->passengers);
        $this->assertSame(
            ['A1' => 'สมชาย ใจดี', 'A2' => 'มานี รักเรียน', 'A3' => 'ปิติ มีสุข'],
            BookingSeat::where('booking_id', $booking->id)->orderBy('seat_id')->pluck('passenger_name', 'seat_id')->all(),
        );
    }

    public function test_a_friend_on_the_group_link_can_bring_companions_too(): void
    {
        $intake = $this->open([], ['party_size' => 3]);

        $this->post("/g/{$intake->token}", $this->friend([
            'phone' => '0899999999',
            'email' => 'manee@example.com',
            'consent' => '1',
            'consent_companions' => '1',
            'companions' => [4 => $this->friend(['name' => 'ปิติ มีสุข', 'nickname' => 'ปิติ', 'seat_id' => 'A3'])],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['A1', 'A2', 'A3'], $intake->people()->orderBy('id')->pluck('seat_id')->all());
    }

    public function test_the_same_seat_or_the_same_name_twice_is_refused(): void
    {
        $this->post("/r/{$this->link->token}", $this->party([$this->friend(['seat_id' => 'A1'])]))
            ->assertSessionHasErrors('companions.0.seat_id');
        $this->post("/r/{$this->link->token}", $this->party([$this->friend(['name' => 'สมชาย  ใจดี'])]))
            ->assertSessionHasErrors('companions.0.name');

        $this->assertSame(0, CustomerIntakePerson::count());
    }

    public function test_every_mistake_of_every_person_comes_back_at_once(): void
    {
        $this->post("/r/{$this->link->token}", $this->party(
            [$this->friend(['id_card' => '123'])],
            ['emergency_phone' => ''],
        ))->assertSessionHasErrors(['emergency_phone', 'companions.0.id_card']);

        $this->assertSame(0, CustomerIntake::count());
    }

    public function test_companions_need_their_own_consent_tick(): void
    {
        $this->post("/r/{$this->link->token}", $this->party([$this->friend()], ['consent_companions' => null]))
            ->assertSessionHasErrors('consent_companions');
    }

    public function test_a_friend_can_share_the_pickup_and_the_emergency_contact(): void
    {
        $point = $this->point('หมอชิต', 3200, 13.80, 100.55);
        $intake = $this->open([$this->friend([
            'same_pickup' => '1',
            'same_emergency' => '1',
            'emergency_contact' => '',
            'emergency_relation' => '',
            'emergency_phone' => '',
        ])], ['pickup_point_id' => $point->id]);

        $friend = $intake->people()->where('is_lead', false)->firstOrFail();
        $this->assertSame($point->id, $friend->pickup_point_id);
        $this->assertSame('สมหญิง ใจดี', $friend->emergency_contact);
    }

    public function test_pinned_and_fixed_pickups_are_priced_person_by_person(): void
    {
        $near = $this->point('หมอชิต', 3200, 13.80, 100.55);
        $far = $this->point('รังสิต', 3500, 13.98, 100.61);
        $intake = $this->open([$this->friend(['pickup_point_id' => $near->id])], [
            'pickup_point_id' => 'pin',
            'custom_pickup_label' => 'หน้าเซเว่นคลองหลวง',
            'custom_pickup_lat' => '13.985',
            'custom_pickup_lng' => '100.615',
            'custom_pickup_note' => 'ซอยแคบ',
        ]);

        // หน้ากลุ่มเปิดได้ทุกคนที่มีลิงก์ จึงไม่บอกว่าใครให้ไปรับที่ไหน
        $this->get("/g/{$intake->token}")->assertOk()
            ->assertSee('6,700')
            ->assertDontSee('หน้าเซเว่นคลองหลวง')
            ->assertDontSee('13.985');

        $booking = $this->book($intake);
        $this->assertSame(6700.0, (float) $booking->total_amount);

        $pinned = $booking->passengers->firstWhere('name', 'สมชาย ใจดี');
        $this->assertSame('หน้าเซเว่นคลองหลวง', $pinned->custom_pickup_label);
        $this->assertNull($pinned->pickup_point_id);
        $this->assertSame($near->id, $booking->passengers->firstWhere('name', 'มานี รักเรียน')->pickup_point_id);
        $this->assertNotSame($far->id, $pinned->pickup_point_id);
    }

    public function test_choosing_a_pin_without_a_position_is_refused(): void
    {
        $this->point('หมอชิต', 3200, 13.80, 100.55);

        $this->post("/r/{$this->link->token}", $this->party([], ['pickup_point_id' => 'pin', 'custom_pickup_label' => 'บ้าน']))
            ->assertSessionHasErrors('custom_pickup_lat');
    }

    public function test_a_hotel_trip_needs_a_pin_inside_its_zone_and_charges_the_outside_fee(): void
    {
        $this->schedule->trip->update([
            'pickup_mode' => 'hotel',
            'pickup_zone' => [[13.70, 100.50], [13.70, 100.60], [13.80, 100.60], [13.80, 100.50]],
            'pickup_outside_fee' => null,
        ]);
        $outside = [
            'pickup_point_id' => 'pin',
            'custom_pickup_label' => 'โรงแรมนอกเขต',
            'custom_pickup_lat' => '14.50',
            'custom_pickup_lng' => '101.00',
        ];

        $this->post("/r/{$this->link->token}", $this->party([], $outside))
            ->assertSessionHasErrors('custom_pickup_lat');

        $this->schedule->trip->update(['pickup_outside_fee' => 500]);
        $intake = $this->open([$this->friend(['same_pickup' => '1'])], $outside);

        // ค่ารับนอกเขตคิดต่อการจอง ไม่ใช่ต่อคน
        $this->assertSame(6500.0, (float) $this->book($intake)->total_amount);
    }

    public function test_a_discount_code_is_applied_shown_and_used_in_the_booking(): void
    {
        $promotion = Promotion::create(['code' => 'SAVE300', 'name' => 'ลด 300', 'type' => 'fixed', 'value' => 300, 'is_active' => true]);
        $intake = $this->open([$this->friend()]);

        $this->post("/g/{$intake->token}/promo", ['promotion_code' => 'NOPE'])
            ->assertSessionHasErrorsIn('book', 'promotion_code');
        $this->post("/g/{$intake->token}/promo", ['promotion_code' => 'save300'])->assertSessionHasNoErrors();
        $this->get("/g/{$intake->token}")->assertSee('SAVE300')->assertSee('5,700');

        $booking = $this->book($intake);
        $this->assertSame(5700.0, (float) $booking->total_amount);
        $this->assertSame('SAVE300', $booking->promotion_code);
        $this->assertSame(1, (int) $promotion->fresh()->used_count);
    }

    public function test_a_code_can_be_taken_off_again(): void
    {
        Promotion::create(['code' => 'SAVE300', 'name' => 'ลด 300', 'type' => 'fixed', 'value' => 300, 'is_active' => true]);
        $intake = $this->open([]);
        $this->post("/g/{$intake->token}/promo", ['promotion_code' => 'SAVE300'])->assertSessionHasNoErrors();
        $this->post("/g/{$intake->token}/promo", ['remove_promo' => '1'])->assertSessionHasNoErrors();

        $this->assertNull($intake->fresh()->promotion_code);
        $this->assertSame(3000.0, (float) $this->book($intake)->total_amount);
    }

    public function test_a_gift_card_code_is_never_printed_on_the_group_page(): void
    {
        $voucher = GiftVoucher::create([
            'code' => GiftVoucher::generateCode(),
            'purchaser_user_id' => User::factory()->create()->id,
            'amount' => 1000,
            'balance' => 1000,
            'status' => GiftVoucher::STATUS_ACTIVE,
            'paid_at' => now(),
            'expires_at' => now()->addYear(),
        ]);
        $intake = $this->open([]);
        $this->post("/g/{$intake->token}/promo", ['promotion_code' => $voucher->code])->assertSessionHasNoErrors();

        $this->get("/g/{$intake->token}")->assertSee('2,000')->assertDontSee($voucher->code);
    }

    public function test_the_admin_sees_the_pin_and_the_code(): void
    {
        Promotion::create(['code' => 'SAVE300', 'name' => 'ลด 300', 'type' => 'fixed', 'value' => 300, 'is_active' => true]);
        $this->point('หมอชิต', 3200, 13.80, 100.55);
        $intake = $this->open([], [
            'pickup_point_id' => 'pin',
            'custom_pickup_label' => 'หน้าบ้าน',
            'custom_pickup_lat' => '13.81',
            'custom_pickup_lng' => '100.56',
        ]);
        $this->post("/g/{$intake->token}/promo", ['promotion_code' => 'SAVE300']);

        $this->actingAs($this->admin(), 'sanctum')->getJson("/api/v1/admin/intakes/{$intake->id}")
            ->assertOk()
            ->assertJsonPath('data.people.0.pickup_pin.label', 'หน้าบ้าน')
            ->assertJsonPath('data.people.0.pickup_pin.lat', 13.81)
            ->assertJsonPath('data.promo.code', 'SAVE300')
            ->assertJsonPath('data.promo.amount', 300)
            ->assertJsonPath('data.passengers.0.custom_pickup_label', 'หน้าบ้าน');
    }

    public function test_a_booking_made_by_the_team_keeps_the_pin_and_its_price(): void
    {
        $this->point('หมอชิต', 3200, 13.80, 100.55);
        $this->point('รังสิต', 3500, 13.98, 100.61);

        $this->actingAs($this->admin(), 'sanctum')->postJson('/api/v1/admin/bookings/manual', [
            'schedule_id' => $this->schedule->id,
            'customer_name' => 'สมชาย ใจดี',
            'phone' => '0812345678',
            'status' => 'pending',
            'payment_type' => 'full',
            'send_email' => false,
            'passengers' => [
                [
                    'name' => 'สมชาย ใจดี',
                    'custom_pickup_label' => 'หน้าเซเว่นคลองหลวง',
                    'custom_pickup_lat' => 13.985,
                    'custom_pickup_lng' => 100.615,
                    'custom_pickup_note' => 'ซอยแคบ',
                ],
                ['name' => 'มานี รักเรียน'],
            ],
        ])->assertSuccessful();

        $booking = Booking::with('passengers')->firstOrFail();
        $this->assertSame(6500.0, (float) $booking->total_amount);
        $pinned = $booking->passengers->firstWhere('name', 'สมชาย ใจดี');
        $this->assertSame('หน้าเซเว่นคลองหลวง', $pinned->custom_pickup_label);
        $this->assertSame(13.985, (float) $pinned->custom_pickup_lat);
        $this->assertNull($booking->passengers->firstWhere('name', 'มานี รักเรียน')->custom_pickup_lat);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }
}
