<?php

namespace Tests\Feature;

use App\Mail\StayBookingMail;
use App\Models\PublicHoliday;
use App\Models\SavedStay;
use App\Models\Setting;
use App\Models\Stay;
use App\Models\StayBooking;
use App\Models\StayRoomType;
use App\Models\StayThread;
use App\Models\User;
use App\Support\MediaDisk;
use App\Support\SiteSettings;
use App\Support\StayPolicySchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ที่พักชุมชน รอบ 2 — ติดต่อที่พัก (แชท/โทร), ใบยืนยันทางอีเมล, หัวใจเก็บไว้เทียบ,
 * ติดตามเงินคืน + นโยบายยกเลิกเป็นวันที่จริง
 */
class StayContactSavedRefundTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(MediaDisk::slipDisk());
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('operator', 'web');
        Role::findOrCreate('finance', 'web');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function stay(array $overrides = []): Stay
    {
        $stay = Stay::create(array_merge([
            'name' => 'บ้านดินริมดอย',
            'slug' => 'baan-din-'.uniqid(),
            'type' => 'homestay',
            'province' => 'เชียงใหม่',
            'address' => '99 หมู่ 5',
            'host_name' => 'ลุงคำ',
            'host_phone' => '0811111111',
            'host_line_id' => 'lungkham',
            'booking_mode' => Stay::MODE_INSTANT,
            'cancellation_policy' => 'moderate',
            'commission_percent' => 10,
            'status' => Stay::STATUS_ACTIVE,
            'host_token' => Stay::newHostToken(),
            'house_rules' => 'งดเสียงดังหลัง 22:00',
        ], $overrides));

        $stay->roomTypes()->create([
            'name' => 'ห้องคู่วิวนา',
            'units' => 2,
            'base_guests' => 2,
            'max_guests' => 3,
            'price_per_night' => 1000,
            'extra_guest_price' => 300,
            'breakfast_included' => true,
        ]);

        return $stay;
    }

    private function room(Stay $stay): StayRoomType
    {
        return $stay->roomTypes()->first();
    }

    private function monday(int $weeksAhead = 4): Carbon
    {
        return now('Asia/Bangkok')->startOfDay()->addWeeks($weeksAhead)->startOfWeek(Carbon::MONDAY);
    }

    private function bookAndPay(User $user, Stay $stay, ?Carbon $in = null): string
    {
        $in ??= $this->monday();
        $ref = $this->actingAs($user, 'sanctum')->postJson("/api/v1/stays/{$stay->slug}/bookings", [
            'room_type_id' => $this->room($stay)->id,
            'check_in' => $in->toDateString(),
            'check_out' => $in->copy()->addDays(2)->toDateString(),
            'guests' => 2,
            'guest_name' => 'สมหญิง ใจดี',
            'guest_phone' => '0899999999',
            'guest_email' => 'guest@example.com',
        ])->assertCreated()->json('data.ref');

        $this->actingAs($user, 'sanctum')->post("/api/v1/stay-bookings/{$ref}/slip", [
            'slip_image' => UploadedFile::fake()->image('slip.jpg'),
        ], ['Accept' => 'application/json'])->assertOk();
        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/stay-bookings/{$ref}/confirm-payment")
            ->assertOk();

        return $ref;
    }

    // ── 1. ติดต่อที่พัก ────────────────────────────────────────────────

    public function test_detail_shows_the_stays_own_line_and_phone(): void
    {
        Setting::put(SiteSettings::KEY, ['support_phone' => '021234567']);
        $stay = $this->stay();

        $this->getJson("/api/v1/stays/{$stay->slug}")
            ->assertOk()
            ->assertJsonPath('data.contact.phone', '0811111111')
            ->assertJsonPath('data.contact.phone_owner', 'host')
            ->assertJsonPath('data.contact.line_id', 'lungkham')
            ->assertJsonPath('data.contact.line_url', 'https://line.me/ti/p/~lungkham');

        // ไม่มีเบอร์/LINE ของที่พัก — โทรหาทีมงาน และใช้แชทในระบบแทน
        $stay->update(['host_phone' => null, 'host_line_id' => null]);

        $this->getJson("/api/v1/stays/{$stay->slug}")
            ->assertJsonPath('data.contact.chat', true)
            ->assertJsonPath('data.contact.phone', '021234567')
            ->assertJsonPath('data.contact.phone_owner', 'team')
            ->assertJsonPath('data.contact.line_url', null);
    }

    public function test_line_url_accepts_official_ids_personal_ids_and_links(): void
    {
        $stay = $this->stay();
        $cases = [
            '@baandin' => 'https://line.me/R/ti/p/%40baandin',
            ' @baan din ' => 'https://line.me/R/ti/p/%40baandin',
            'lungkham' => 'https://line.me/ti/p/~lungkham',
            'https://lin.ee/AbC123' => 'https://lin.ee/AbC123',
            'lin.ee/AbC123' => 'https://lin.ee/AbC123',
            'line.me/R/ti/p/@baandin' => 'https://line.me/R/ti/p/@baandin',
        ];

        foreach ($cases as $input => $expected) {
            $stay->host_line_id = $input;
            $this->assertSame($expected, $stay->hostLineUrl(), $input);
        }
    }

    public function test_confirmed_booking_always_shows_the_host_phone(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $stay = $this->stay();
        $ref = $this->bookAndPay($user, $stay);

        $this->actingAs($user, 'sanctum')->getJson("/api/v1/stay-bookings/{$ref}")
            ->assertOk()
            ->assertJsonPath('data.contact.phone', '0811111111')
            ->assertJsonPath('data.contact.phone_owner', 'host');
    }

    public function test_customer_chats_with_host_and_host_replies_from_the_secret_link(): void
    {
        $user = User::factory()->create(['name' => 'สมหญิง ใจดี']);
        $stay = $this->stay();
        $other = $this->stay();

        // ยังไม่เคยคุย — เปิดห้องได้ แต่ไม่สร้างห้องเปล่า
        $this->actingAs($user, 'sanctum')->getJson("/api/v1/stays/{$stay->slug}/messages")
            ->assertOk()
            ->assertJsonCount(0, 'data.messages');
        $this->assertSame(0, StayThread::count());

        $this->actingAs($user, 'sanctum')->postJson("/api/v1/stays/{$stay->slug}/messages", ['body' => 'มีที่จอดรถไหมครับ'])
            ->assertCreated()
            ->assertJsonPath('data.mine', true);

        $thread = StayThread::firstOrFail();
        $this->assertSame('customer', $thread->last_sender_role);

        // เจ้าของเห็นห้อง + ยังไม่อ่าน — ชื่อแขกเป็นชื่อต้นเท่านั้น
        $this->getJson("/api/v1/host/stays/{$stay->host_token}")->assertJsonPath('data.messages_unread', 1);
        $this->getJson("/api/v1/host/stays/{$stay->host_token}/threads")
            ->assertOk()
            ->assertJsonPath('data.0.customer_name', 'สมหญิง')
            ->assertJsonPath('data.0.unread', 1)
            ->assertJsonPath('data.0.awaiting_reply', true)
            ->assertJsonPath('data.0.customer_phone', null);

        // ลิงก์ของที่พักอื่นเปิดห้องนี้ไม่ได้
        $this->getJson("/api/v1/host/stays/{$other->host_token}/threads/{$thread->id}")->assertNotFound();

        $this->getJson("/api/v1/host/stays/{$stay->host_token}/threads/{$thread->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.messages');
        $this->getJson("/api/v1/host/stays/{$stay->host_token}")->assertJsonPath('data.messages_unread', 0);

        $this->postJson("/api/v1/host/stays/{$stay->host_token}/threads/{$thread->id}/messages", ['body' => 'มีครับ จอดหน้าบ้านได้เลย'])
            ->assertCreated()
            ->assertJsonPath('data.role', 'host');

        $this->assertDatabaseHas('smart_notifications', ['user_id' => $user->id, 'type' => 'stay_message']);

        $this->actingAs($user, 'sanctum')->getJson("/api/v1/stays/{$stay->slug}/messages")
            ->assertOk()
            ->assertJsonCount(2, 'data.messages')
            ->assertJsonPath('data.messages.1.mine', false)
            ->assertJsonPath('data.messages.1.sender_label', $stay->name);
    }

    public function test_team_sees_unanswered_threads_and_can_reply_for_the_host(): void
    {
        $user = User::factory()->create();
        $admin = $this->admin();
        $stay = $this->stay();

        $this->actingAs($user, 'sanctum')->postJson("/api/v1/stays/{$stay->slug}/messages", ['body' => 'เด็กเล็กพักได้ไหม'])->assertCreated();
        $this->assertDatabaseHas('smart_notifications', ['user_id' => $admin->id, 'type' => 'stay_message_team']);

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/stay-bookings/summary')
            ->assertJsonPath('data.unanswered_messages', 1);
        $threadId = $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/stay-threads?filter=unanswered')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->json('data.0.id');

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/stay-threads/{$threadId}/messages", ['body' => 'ได้ครับ ที่พักมีเตียงเสริมให้'])
            ->assertCreated()
            ->assertJsonPath('data.role', 'staff');

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/stay-threads?filter=unanswered')->assertJsonCount(0, 'data');
        $this->actingAs($user, 'sanctum')->getJson("/api/v1/stays/{$stay->slug}/messages")
            ->assertJsonPath('data.messages.1.sender_label', 'ทีมงานลุยเลเขา');
    }

    public function test_message_to_a_stay_links_the_open_booking_for_context(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $stay = $this->stay();
        $ref = $this->bookAndPay($user, $stay);

        $this->actingAs($user, 'sanctum')->postJson("/api/v1/stays/{$stay->slug}/messages", ['body' => 'ถึงประมาณบ่ายสามครับ'])->assertCreated();

        $this->getJson("/api/v1/host/stays/{$stay->host_token}/threads")
            ->assertJsonPath('data.0.booking.ref', $ref);

        $this->postJson("/api/v1/host/stays/{$stay->host_token}/threads/".StayThread::first()->id.'/messages', ['body' => 'รอต้อนรับครับ']);
        $this->actingAs($user, 'sanctum')->getJson("/api/v1/stay-bookings/{$ref}")->assertJsonPath('data.chat_unread', 1);
    }

    public function test_guests_cannot_chat_and_empty_messages_are_refused(): void
    {
        $stay = $this->stay();
        $this->postJson("/api/v1/stays/{$stay->slug}/messages", ['body' => 'hi'])->assertUnauthorized();

        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum')->postJson("/api/v1/stays/{$stay->slug}/messages", ['body' => '   '])
            ->assertStatus(422);
    }

    // ── 2. ใบยืนยันทางอีเมล ──────────────────────────────────────────

    public function test_confirmed_booking_emails_the_full_voucher_to_guest_and_account(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $stay = $this->stay();
        $ref = $this->bookAndPay($user, $stay);

        Mail::assertQueued(StayBookingMail::class, 2);
        Mail::assertQueued(StayBookingMail::class, fn ($m) => $m->hasTo('guest@example.com') && $m->kind === 'confirmed');
        Mail::assertQueued(StayBookingMail::class, fn ($m) => $m->hasTo('owner@example.com'));

        $html = (new StayBookingMail(StayBooking::where('ref', $ref)->first(), 'confirmed'))->render();
        $this->assertStringContainsString($ref, $html);
        $this->assertStringContainsString('99 หมู่ 5', $html);
        $this->assertStringContainsString('0811111111', $html);
        $this->assertStringContainsString('งดเสียงดังหลัง 22:00', $html);
        $this->assertStringContainsString('คืนเงิน 100%', $html);
        $this->assertStringContainsString('2,000.00', $html);
    }

    public function test_customer_can_resend_the_voucher_only_once_confirmed(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $stay = $this->stay();
        $ref = $this->bookAndPay($user, $stay);

        $this->actingAs($user, 'sanctum')->postJson("/api/v1/stay-bookings/{$ref}/email")
            ->assertOk()
            ->assertJsonPath('data.sent', 2);

        $unpaid = $this->actingAs($user, 'sanctum')->postJson("/api/v1/stays/{$stay->slug}/bookings", [
            'room_type_id' => $this->room($stay)->id,
            'check_in' => $this->monday(6)->toDateString(),
            'check_out' => $this->monday(6)->addDay()->toDateString(),
            'guests' => 2,
            'guest_name' => 'สมหญิง',
            'guest_phone' => '0899999999',
        ])->json('data.ref');

        $this->actingAs($user, 'sanctum')->postJson("/api/v1/stay-bookings/{$unpaid}/email")->assertStatus(422);
    }

    public function test_cancel_and_refund_send_their_own_emails(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $stay = $this->stay();
        $ref = $this->bookAndPay($user, $stay);

        $this->actingAs($user, 'sanctum')->postJson("/api/v1/stay-bookings/{$ref}/cancel", [
            'refund_account' => ['bank' => 'กสิกรไทย', 'number' => '123-4-56789-0', 'name' => 'สมหญิง'],
        ])->assertOk();
        Mail::assertQueued(StayBookingMail::class, fn ($m) => $m->kind === 'cancelled');

        $this->actingAs($this->admin(), 'sanctum')->postJson("/api/v1/admin/stay-bookings/{$ref}/refunded", ['note' => 'โอนแล้ว'])->assertOk();
        Mail::assertQueued(StayBookingMail::class, fn ($m) => $m->kind === 'refunded');

        $html = (new StayBookingMail(StayBooking::where('ref', $ref)->first(), 'refunded'))->render();
        $this->assertStringContainsString('2,000.00', $html);
        $this->assertStringContainsString('••••7890', $html);
        $this->assertStringNotContainsString('123-4-56789-0', $html);
    }

    // ── 3. หัวใจ ───────────────────────────────────────────────────────

    public function test_customer_saves_stays_and_lists_them_with_compare_fields(): void
    {
        $user = User::factory()->create();
        $a = $this->stay(['name' => 'บ้าน A']);
        $b = $this->stay(['name' => 'บ้าน B', 'cancellation_policy' => 'flexible']);

        $this->postJson("/api/v1/stays/{$a->slug}/save")->assertUnauthorized();

        $this->actingAs($user, 'sanctum')->postJson("/api/v1/stays/{$a->slug}/save")->assertOk()->assertJsonPath('data.is_saved', true);
        $this->actingAs($user, 'sanctum')->postJson("/api/v1/stays/{$a->slug}/save")->assertOk();
        $this->actingAs($user, 'sanctum')->postJson("/api/v1/stays/{$b->slug}/save")->assertOk();
        $this->assertSame(2, SavedStay::count());

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/saved-stays')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.slug', $b->slug)
            ->assertJsonPath('data.0.cancellation_policy.key', 'flexible')
            ->assertJsonPath('data.0.breakfast', true)
            ->assertJsonPath('data.0.max_guests', 3)
            ->assertJsonPath('data.0.price_from', 1000);

        $this->actingAs($user, 'sanctum')->getJson("/api/v1/stays/{$a->slug}")->assertJsonPath('data.is_saved', true);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/stays')->assertJsonPath('data.stays.0.is_saved', true);

        $this->actingAs($user, 'sanctum')->deleteJson("/api/v1/stays/{$a->slug}/save")->assertOk()->assertJsonPath('data.is_saved', false);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/saved-stays')->assertJsonCount(1, 'data');
    }

    public function test_public_list_marks_nothing_saved_for_guests(): void
    {
        $this->stay();
        $this->getJson('/api/v1/stays')->assertOk()->assertJsonPath('data.stays.0.is_saved', false);
    }

    // ── 4. นโยบายยกเลิกเป็นวันที่ + ติดตามเงินคืน ─────────────────────

    public function test_policy_schedule_matches_the_refund_the_customer_gets(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-03-01 10:00', 'Asia/Bangkok'));
        $schedule = StayPolicySchedule::for('moderate', '2027-03-20');

        $this->assertSame([
            [100, null, '2027-03-13'],
            [50, '2027-03-14', '2027-03-17'],
            [0, '2027-03-18', '2027-03-19'],
        ], array_map(fn ($w) => [$w['percent'], $w['from'], $w['until']], $schedule['windows']));
        $this->assertSame('2027-03-13', $schedule['free_until']);
        $this->assertSame(100, $schedule['current_percent']);
        $this->assertTrue($schedule['windows'][0]['current']);

        // ยกเลิกในวันสุดท้ายของแต่ละช่วงต้องได้ % ตามช่วงนั้นจริง (สูตรเดียวกับ cancellationPreview)
        Mail::fake();
        $user = User::factory()->create();
        $stay = $this->stay();
        $ref = $this->bookAndPay($user, $stay, Carbon::parse('2027-03-20', 'Asia/Bangkok'));

        foreach (['2027-03-13' => 100, '2027-03-14' => 50, '2027-03-17' => 50, '2027-03-18' => 0] as $day => $percent) {
            Carbon::setTestNow(Carbon::parse($day.' 12:00', 'Asia/Bangkok'));
            $this->actingAs($user, 'sanctum')->getJson("/api/v1/stay-bookings/{$ref}/cancel-preview")
                ->assertJsonPath('data.refund_percent', $percent);
        }
    }

    public function test_availability_and_booking_carry_the_dated_policy(): void
    {
        $stay = $this->stay();
        $in = $this->monday();

        $this->getJson("/api/v1/stays/{$stay->slug}/availability?check_in={$in->toDateString()}&check_out={$in->copy()->addDays(2)->toDateString()}&guests=2")
            ->assertOk()
            ->assertJsonPath('data.policy_schedule.free_until', $in->copy()->subDays(7)->toDateString());

        $this->getJson("/api/v1/stays/{$stay->slug}")
            ->assertOk()
            ->assertJsonPath('data.booking_terms.0', fn ($line) => str_contains($line, 'นาที'));
    }

    public function test_refund_tracker_walks_from_account_needed_to_refunded(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $stay = $this->stay();
        $ref = $this->bookAndPay($user, $stay);

        $this->actingAs($user, 'sanctum')->postJson("/api/v1/stay-bookings/{$ref}/cancel")->assertStatus(422);

        // ยกเลิกเองต้องกรอกบัญชีเมื่อมีเงินคืน — ทีมงานยกเลิกแทนไม่ต้อง
        $this->actingAs($this->admin(), 'sanctum')->postJson("/api/v1/admin/stay-bookings/{$ref}/cancel", ['reason' => 'ที่พักน้ำท่วม'])->assertOk();

        $this->actingAs($user, 'sanctum')->getJson("/api/v1/stay-bookings/{$ref}")
            ->assertJsonPath('data.refund.status', 'pending')
            ->assertJsonPath('data.refund.percent', 100)
            ->assertJsonPath('data.refund.amount', 2000)
            ->assertJsonPath('data.refund.account_set', false)
            ->assertJsonPath('data.refund.expected_by', null)
            ->assertJsonPath('data.refund.steps.1.key', 'account')
            ->assertJsonPath('data.refund.steps.1.current', true);

        $this->actingAs($user, 'sanctum')->putJson("/api/v1/stay-bookings/{$ref}/refund-account", [
            'bank' => 'กสิกรไทย', 'number' => '1234567890', 'name' => 'สมหญิง',
        ])->assertOk()
            ->assertJsonPath('data.refund.account_set', true)
            ->assertJsonPath('data.refund.account_masked', 'กสิกรไทย ••••7890 · สมหญิง')
            ->assertJsonPath('data.refund.steps.2.current', true)
            ->assertJsonPath('data.refund.expected_by', fn ($d) => $d !== null && $d > now('Asia/Bangkok')->toDateString());

        $this->actingAs($this->admin(), 'sanctum')->postJson("/api/v1/admin/stay-bookings/{$ref}/refunded")->assertOk();

        $this->actingAs($user, 'sanctum')->getJson("/api/v1/stay-bookings/{$ref}")
            ->assertJsonPath('data.refund.status', 'refunded')
            ->assertJsonPath('data.refund.can_edit_account', false)
            ->assertJsonPath('data.refund.steps.3.done', true);
    }

    public function test_refund_expected_date_skips_weekends_and_holidays(): void
    {
        // ศุกร์ 5 มี.ค. 2027 + 7 วันทำการ = อังคาร 16 มี.ค. (ข้ามเสาร์อาทิตย์สองรอบ) — วันหยุด 15 มี.ค. เลื่อนไป 17
        $friday = Carbon::parse('2027-03-05 09:00', 'Asia/Bangkok');
        $this->assertSame('2027-03-16', StayPolicySchedule::refundExpectedBy($friday)->toDateString());

        PublicHoliday::create(['date' => '2027-03-15', 'name' => 'ทดสอบ', 'source' => 'manual', 'is_active' => true]);
        $this->assertSame('2027-03-17', StayPolicySchedule::refundExpectedBy($friday)->toDateString());
    }

    public function test_unpaid_cancellation_has_nothing_to_track(): void
    {
        $user = User::factory()->create();
        $stay = $this->stay();
        $ref = $this->actingAs($user, 'sanctum')->postJson("/api/v1/stays/{$stay->slug}/bookings", [
            'room_type_id' => $this->room($stay)->id,
            'check_in' => $this->monday()->toDateString(),
            'check_out' => $this->monday()->addDay()->toDateString(),
            'guests' => 2,
            'guest_name' => 'สมหญิง',
            'guest_phone' => '0899999999',
        ])->json('data.ref');

        $this->actingAs($user, 'sanctum')->postJson("/api/v1/stay-bookings/{$ref}/cancel")->assertOk()
            ->assertJsonPath('data.refund', null);
    }
}
