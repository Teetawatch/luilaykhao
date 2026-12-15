<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\CustomerIntake;
use App\Models\IntakeLink;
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
 * ลิงก์กรอกข้อมูล (/r/ /g/ /p/) รับชาวต่างชาติได้ — ไม่มีเลขบัตรประชาชนไทย ใช้พาสปอร์ตแทน
 *
 * ที่มา (2026-12-15): ฟอร์มบังคับเลขบัตรประชาชน 13 หลัก + ชื่อไทยกับทุกคน ลูกค้า
 * ต่างชาติที่ทักมาทางแชทจึงกรอกไม่ผ่าน กติกาตรงกับหน้าจองปกติ
 * (CreateBookingRequest::validateForeignerInsuranceDocuments): ทริปในประเทศใช้ชื่อ
 * อังกฤษ + เลขพาสปอร์ตทำประกัน ทริปต่างประเทศใช้กฎพาสปอร์ตของทริปตามเดิม และ
 * Border Pass เป็นของคนไทยเท่านั้น
 */
class IntakeForeignTravellerTest extends TestCase
{
    use RefreshDatabase;

    private const VALID_ID = '1101700207251';

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('customer', 'web');
        Mail::fake();
        Storage::fake(MediaDisk::slipDisk());
    }

    private function makeSchedule(array $tripOverrides = []): TripSchedule
    {
        $trip = Trip::create(array_merge([
            'title' => 'เขาหลวง สุโขทัย',
            'slug' => 'khao-luang-'.uniqid(),
            'type' => 'trekking',
            'location' => 'สุโขทัย',
            'difficulty' => 'medium',
            'duration_days' => 2,
            'max_participants' => 20,
            'price_per_person' => 3500,
            'status' => 'active',
        ], $tripOverrides));

        return TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now('Asia/Bangkok')->addMonth()->toDateString(),
            'return_date' => now('Asia/Bangkok')->addMonth()->addDay()->toDateString(),
            'total_seats' => 20,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
    }

    private function makeLink(TripSchedule $schedule): IntakeLink
    {
        $link = new IntakeLink([
            'trip_schedule_id' => $schedule->id,
            'booking_type' => IntakeLink::TYPE_NORMAL,
            'label' => 'ไลน์ OA',
            'is_active' => true,
        ]);
        $link->token = IntakeLink::mintToken();
        $link->save();

        return $link;
    }

    private function thai(array $overrides = []): array
    {
        return array_merge([
            'title' => 'นาย',
            'name' => 'สมชาย ใจดี',
            'nickname' => 'ชาย',
            'phone' => '081-234-5678',
            'email' => 'somchai@example.com',
            'id_card' => self::VALID_ID,
            'birth_date' => '1994-05-02',
            'blood_group' => '',
            'emergency_contact' => 'สมหญิง ใจดี',
            'emergency_relation' => 'พี่น้อง',
            'emergency_phone' => '089-999-8888',
            'allergies' => 'ไม่มี',
            'health_notes' => 'ไม่มี',
            'halal_food' => '0',
            'seat_id' => 'A1',
            'consent' => '1',
        ], $overrides);
    }

    private function foreigner(array $overrides = []): array
    {
        $payload = array_merge($this->thai([
            'citizenship' => 'foreign',
            'nationality' => 'JP',
            'name' => 'Yuki Tanaka',
            'nickname' => 'Yuki',
            'phone' => '+81 90 1234 5678',
            'email' => 'yuki@example.com',
            'emergency_contact' => 'Hana Tanaka',
            'emergency_phone' => '+81 90 8765 4321',
            'name_en' => 'yuki tanaka',
            'passport_no' => 'tz1234567',
        ]), $overrides);
        unset($payload['id_card']);

        return $payload;
    }

    public function test_a_foreigner_fills_the_link_with_a_passport_instead_of_a_thai_id(): void
    {
        $link = $this->makeLink($this->makeSchedule());

        $this->post("/r/{$link->token}", $this->foreigner(['party_size' => 1]))
            ->assertSessionHasNoErrors();

        $person = CustomerIntake::firstOrFail()->people()->firstOrFail();
        $this->assertSame('JP', $person->nationality);
        $this->assertSame('Yuki Tanaka', $person->name);
        $this->assertSame('YUKI TANAKA', $person->name_en);
        $this->assertSame('TZ1234567', $person->passport_no);
        $this->assertNull($person->id_card);
    }

    public function test_a_foreigner_on_a_domestic_trip_must_still_give_a_passport_for_insurance(): void
    {
        $link = $this->makeLink($this->makeSchedule());

        $this->post("/r/{$link->token}", $this->foreigner(['name_en' => '', 'passport_no' => '']))
            ->assertSessionHasErrors(['name_en', 'passport_no'])
            ->assertSessionDoesntHaveErrors(['id_card', 'name']);

        $this->assertSame(0, CustomerIntake::count());
    }

    public function test_a_foreigner_must_say_which_country(): void
    {
        $link = $this->makeLink($this->makeSchedule());

        $this->post("/r/{$link->token}", $this->foreigner(['nationality' => '']))
            ->assertSessionHasErrors('nationality');
        $this->post("/r/{$link->token}", $this->foreigner(['nationality' => 'QQ']))
            ->assertSessionHasErrors('nationality');
    }

    public function test_an_id_number_left_over_in_the_browser_is_not_kept_for_a_foreigner(): void
    {
        $link = $this->makeLink($this->makeSchedule());

        $this->post("/r/{$link->token}", $this->foreigner(['id_card' => '123']))
            ->assertSessionHasNoErrors();

        $this->assertNull(CustomerIntake::firstOrFail()->people()->firstOrFail()->id_card);
    }

    public function test_thai_travellers_still_need_a_thai_name_and_a_valid_id(): void
    {
        $link = $this->makeLink($this->makeSchedule());

        // ฟอร์มที่เปิดค้างไว้ก่อนมีปุ่มสัญชาติไม่ส่ง citizenship = คนไทยเหมือนเดิม
        $this->post("/r/{$link->token}", $this->thai(['name' => 'Somchai Jaidee', 'id_card' => '']))
            ->assertSessionHasErrors(['name', 'id_card']);

        $this->post("/r/{$link->token}", $this->thai(['citizenship' => 'th']))
            ->assertSessionHasNoErrors();
        $this->assertSame('TH', CustomerIntake::firstOrFail()->people()->firstOrFail()->nationality);
    }

    public function test_friends_of_a_group_can_mix_thai_and_foreign(): void
    {
        $link = $this->makeLink($this->makeSchedule());
        $this->post("/r/{$link->token}", $this->thai(['party_size' => 2]))->assertSessionHasNoErrors();
        $intake = CustomerIntake::firstOrFail();

        $this->post("/g/{$intake->token}", $this->foreigner(['seat_id' => 'A2']))
            ->assertSessionHasNoErrors();

        $people = $intake->people()->get()->keyBy('nationality');
        $this->assertSame(self::VALID_ID, $people['TH']->id_card);
        $this->assertSame('TZ1234567', $people['JP']->passport_no);
    }

    public function test_the_form_offers_the_nationality_choice_and_a_passport_box(): void
    {
        $link = $this->makeLink($this->makeSchedule());

        $this->get("/r/{$link->token}")
            ->assertOk()
            ->assertSee('name="citizenship"', false)
            ->assertSee('data-nationality-wrap', false)
            ->assertSee('value="JP"', false)
            ->assertSee('name="passport_no"', false)
            ->assertSee('ชาวต่างชาติ<small>ใช้พาสปอร์ต</small>', false);
    }

    public function test_english_pages_start_on_foreigner_and_the_group_link_follows_the_language(): void
    {
        $link = $this->makeLink($this->makeSchedule());

        $this->get("/r/{$link->token}?lang=en")
            ->assertOk()
            ->assertSee('Foreigner<small>Passport</small>', false)
            ->assertSee('value="foreign" data-citizenship required checked', false);

        $this->post("/r/{$link->token}", $this->foreigner())->assertSessionHasNoErrors();
        $intake = CustomerIntake::firstOrFail();

        // ลิงก์กลุ่มเคยเป็นไทยล้วน ปุ่มสลับภาษาไม่มีผล — เพื่อนต่างชาติอ่านไม่ออก
        $this->get("/g/{$intake->token}?lang=en")
            ->assertOk()
            ->assertSee('Nationality');
    }

    public function test_a_foreigner_on_a_border_pass_trip_always_uses_a_passport(): void
    {
        $link = $this->makeLink($this->makeSchedule([
            'destination_type' => 'international',
            'country_code' => 'LA',
            'travel_document_mode' => Trip::DOCS_PASSPORT_OR_BORDER_PASS,
        ]));

        // Border Pass ออกจากบัตรประชาชนไทย — คำตอบนี้ของชาวต่างชาติไม่นับ ต้องมีพาสปอร์ต
        $this->post("/r/{$link->token}", $this->foreigner([
            'travel_document' => 'border_pass',
            'passport_no' => '',
        ]))->assertSessionHasErrors(['passport_no', 'passport_expires_at'])
            ->assertSessionDoesntHaveErrors(['travel_document', 'border_pass_front']);

        $this->post("/r/{$link->token}", $this->foreigner([
            'travel_document' => 'border_pass',
            'passport_expires_at' => now()->addYears(3)->toDateString(),
        ]))->assertSessionHasNoErrors();

        $person = CustomerIntake::firstOrFail()->people()->firstOrFail();
        $this->assertSame('passport', $person->travel_document);
        $this->assertSame('TZ1234567', $person->passport_no);
    }

    public function test_a_foreign_group_member_books_itself_with_a_passport(): void
    {
        $link = $this->makeLink($this->makeSchedule());
        $this->post("/r/{$link->token}", $this->thai(['party_size' => 2]))->assertSessionHasNoErrors();
        $intake = CustomerIntake::firstOrFail();
        $this->post("/g/{$intake->token}", $this->foreigner(['seat_id' => 'A2']))->assertSessionHasNoErrors();

        $this->post("/g/{$intake->token}/book", [
            'accepted_terms' => '1',
            'terms_version' => config('legal.terms_version'),
        ])->assertRedirect("/g/{$intake->token}/pay");

        $yuki = Booking::firstOrFail()->passengers->firstWhere('nickname', 'Yuki');
        $this->assertSame('JP', $yuki->nationality);
        $this->assertSame('TZ1234567', $yuki->passport_no);
        $this->assertSame('YUKI TANAKA', $yuki->name_en);
        $this->assertNull($yuki->id_card);
    }

    public function test_admin_sees_the_foreigner_and_can_pull_them_into_a_booking(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $schedule = $this->makeSchedule();
        $link = $this->makeLink($schedule);
        $this->post("/r/{$link->token}", $this->foreigner(['party_size' => 1]))->assertSessionHasNoErrors();
        $intake = CustomerIntake::firstOrFail();

        $detail = $this->actingAs($admin)->getJson("/api/v1/admin/intakes/{$intake->id}")->assertOk();
        $this->assertStringContainsString('ญี่ปุ่น', (string) $detail->json('data.people.0.nationality_label'));
        $detail->assertJsonPath('data.passengers.0.nationality', 'JP');

        $this->actingAs($admin)->postJson('/api/v1/admin/bookings/manual', [
            'schedule_id' => $schedule->id,
            'customer_name' => $intake->contact_name,
            'email' => 'yuki@example.com',
            'phone' => $intake->contact_phone,
            'status' => 'pending',
            'hold_until' => now()->addDays(3)->format('Y-m-d H:i'),
            'passengers' => $detail->json('data.passengers'),
            'intake_id' => $intake->id,
            'send_email' => false,
        ])->assertCreated();

        $passenger = BookingPassenger::firstOrFail();
        $this->assertSame('JP', $passenger->nationality);
        $this->assertSame('TZ1234567', $passenger->passport_no);
    }

    // ── /p/ ลิงก์กรอกข้อมูลรายคน ──────────────────────────────────────────

    private function selfFillPassenger(array $overrides = []): BookingPassenger
    {
        $schedule = $this->makeSchedule();
        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => User::factory()->create()->id,
            'schedule_id' => $schedule->id,
            'status' => 'confirmed',
            'total_amount' => 7000,
            'paid_amount' => 7000,
        ]);

        $passenger = BookingPassenger::create(array_merge([
            'booking_id' => $booking->id,
            'name' => 'ผู้ร่วมทริปคนที่ 2',
        ], $overrides));
        $passenger->forceFill([
            'self_fill_token' => 'friend-token',
            'self_fill_expires_at' => now()->addDays(14),
        ])->save();

        return $passenger;
    }

    private function selfFillForm(array $overrides = []): array
    {
        return array_merge([
            'citizenship' => 'foreign',
            'nationality' => 'DE',
            'name' => 'Anna Schmidt',
            'phone' => '+49 151 2345 6789',
            'name_en' => 'Anna Schmidt',
            'passport_no' => 'C01X00T47',
            'birth_date' => '1995-03-14',
        ], $overrides);
    }

    public function test_a_foreign_friend_switches_nationality_and_gives_a_passport_on_the_personal_link(): void
    {
        // คนจองตั้งเป็นไทย (ค่าตั้งต้น) และกรอกเลขบัตรผิดช่องไว้
        $passenger = $this->selfFillPassenger(['nationality' => 'TH', 'id_card' => '1234567890123']);

        $this->get('/p/friend-token')
            ->assertOk()
            ->assertSee('name="citizenship"', false)
            ->assertSee('name="passport_no"', false);

        $this->post('/p/friend-token', $this->selfFillForm(['passport_no' => '']))
            ->assertSessionHasErrors('passport_no')
            ->assertSessionDoesntHaveErrors('name');

        $this->post('/p/friend-token', $this->selfFillForm())
            ->assertRedirect(route('public.passenger-fill.done'));

        $passenger->refresh();
        $this->assertSame('DE', $passenger->nationality);
        $this->assertSame('ANNA SCHMIDT', $passenger->name_en);
        $this->assertSame('C01X00T47', $passenger->passport_no);
        $this->assertNull($passenger->id_card);
    }

    public function test_a_thai_friend_on_the_personal_link_is_unchanged(): void
    {
        $passenger = $this->selfFillPassenger();

        $this->post('/p/friend-token', [
            'citizenship' => 'th',
            'name' => 'Somying Jaidee',
            'phone' => '0812345678',
        ])->assertSessionHasErrors('name');

        $this->post('/p/friend-token', [
            'citizenship' => 'th',
            'name' => 'สมหญิง ใจดี',
            'phone' => '0812345678',
            'id_card' => self::VALID_ID,
        ])->assertRedirect(route('public.passenger-fill.done'));

        $passenger->refresh();
        $this->assertSame('TH', $passenger->nationality);
        $this->assertSame(self::VALID_ID, $passenger->id_card);
    }
}
