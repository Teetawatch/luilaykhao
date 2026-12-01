<?php

namespace Tests\Feature;

use App\Jobs\PurgePermitSignaturesJob;
use App\Jobs\RemindPermitSignaturesJob;
use App\Mail\PaymentConfirmedMail;
use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\BookingPassenger;
use App\Models\ChatMessage;
use App\Models\PermitForm;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\PermitFormService;
use App\Services\PermitSignatureService;
use App\Support\PermitFormFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * เซ็นแบบฟอร์มอุทยานก่อนลงทะเบียนออนไลน์ — แอป/เว็บ (API) และลิงก์ของเพื่อน
 */
class PermitSignatureTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'web']);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->owner = User::factory()->create(['phone' => '0899999999']);
        $this->owner->assignRole('customer');
    }

    private function form(?int $dueDays = 7, bool $withSignature = true): PermitForm
    {
        $image = UploadedFile::fake()->image('page.jpg', 420, 594);

        $form = app(PermitFormService::class)->create('เขาช้างเผือก', [$image], [['width_mm' => 210, 'height_mm' => 297]]);
        $form->update([
            'sign_due_days' => $dueDays,
            'fields' => array_values(array_filter([
                ['id' => 'a', 'page' => 0, 'source' => 'first_name', 'x' => 0.4, 'y' => 0.2, 'w' => 0.2, 'h' => 0.02, 'size' => 11, 'align' => 'left'],
                ['id' => 'b', 'page' => 0, 'source' => 'id_card', 'x' => 0.6, 'y' => 0.25, 'w' => 0.3, 'h' => 0.02, 'size' => 11, 'align' => 'left'],
                $withSignature
                    ? ['id' => 's', 'page' => 0, 'source' => 'signature', 'x' => 0.55, 'y' => 0.7, 'w' => 0.3, 'h' => 0.05, 'size' => 11, 'align' => 'center']
                    : null,
            ])),
        ]);

        return $form->fresh();
    }

    /**
     * @param  string  $status  'pending' = ยังไม่ยืนยัน (ไว้ทดสอบการแจ้งครั้งแรกตอนยืนยัน)
     * @param  bool  $requested  แจ้งครั้งแรกไปแล้วเมื่อวาน — เทสต์อื่นไม่ต้องสนใจข้อความนั้น
     */
    private function booking(
        PermitForm $form,
        int $daysAhead = 20,
        array $names = ['สมชาย ใจดี', 'สมหญิง ใจดี'],
        string $status = 'confirmed',
        bool $requested = true,
        bool $departureConfirmed = true,
    ): Booking {
        $trip = Trip::create([
            'title' => 'เขาช้างเผือก', 'slug' => 'kcp-'.uniqid(), 'type' => 'trekking',
            'location' => 'กาญจนบุรี', 'difficulty' => 'hard', 'duration_days' => 3,
            'max_participants' => 12, 'price_per_person' => 3900, 'status' => 'active',
            'permit_form_id' => $form->id,
        ]);

        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now('Asia/Bangkok')->addDays($daysAhead)->toDateString(),
            'return_date' => now('Asia/Bangkok')->addDays($daysAhead + 2)->toDateString(),
            'total_seats' => 12, 'booked_seats' => 0, 'status' => 'open',
            'transport_type' => 'van',
        ]);
        if ($departureConfirmed) {
            $schedule->forceFill(['departure_confirmed_at' => now()])->save();
        }

        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $this->owner->id,
            'schedule_id' => $schedule->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => $status,
            'total_amount' => 3900,
            'paid_amount' => 3900,
            'payment_type' => 'full',
        ]);

        foreach ($names as $name) {
            BookingPassenger::create(['booking_id' => $booking->id, 'title' => 'นาย', 'name' => $name, 'id_card' => '1103700123456']);
        }

        if ($requested) {
            $booking->forceFill([
                'permit_requested_at' => now()->subDay(),
                'permit_reminded_at' => now()->subDay(),
            ])->saveQuietly();
        }

        return $booking->fresh('passengers');
    }

    private function signature(bool $blank = false): string
    {
        $img = imagecreatetruecolor(400, 160);
        imagesavealpha($img, true);
        imagealphablending($img, false);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagealphablending($img, true);
        if (! $blank) {
            imagesetthickness($img, 3);
            imageline($img, 60, 120, 300, 40, imagecolorallocate($img, 0, 0, 0));
        }
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    private function signUrl(Booking $booking, BookingPassenger $p): string
    {
        return "/api/v1/bookings/{$booking->booking_ref}/permit-form/passengers/{$p->id}/sign";
    }

    public function test_owner_sees_status_and_signs_for_each_traveller(): void
    {
        $form = $this->form();
        $booking = $this->booking($form);
        [$a, $b] = $booking->passengers->sortBy('id')->values();

        $this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/bookings/{$booking->booking_ref}/permit-form")
            ->assertOk()
            ->assertJsonPath('data.signed_count', 0)
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.deadline', now('Asia/Bangkok')->addDays(13)->toDateString())
            ->assertJsonPath('data.viewer_role', 'owner');

        $this->actingAs($this->owner, 'sanctum')
            ->postJson($this->signUrl($booking, $a), ['signature' => $this->signature(), 'accept' => true])
            ->assertOk()
            ->assertJsonPath('data.signed_count', 1);

        $a->refresh();
        $this->assertTrue($a->hasSignedPermitForm($form->id));
        $this->assertSame('app', $a->permit_sign_meta['channel']);
        Storage::disk('local')->assertExists($a->permit_signature_path);
        $this->assertArrayNotHasKey('permit_signature_path', $a->toArray(), 'path never serialized');

        // ตัดขอบโปร่งใส: เส้นยาว 240×80 + ขอบ 6 — ไม่ใช่แผ่น 400×160 เต็ม
        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($a->permit_signature_path));
        $this->assertLessThan(300, $w);
        $this->assertLessThan(120, $h);

        $this->assertFalse($b->fresh()->hasSignedPermitForm($form->id));
    }

    public function test_signature_is_stored_in_blue_pen_ink_whatever_colour_was_drawn(): void
    {
        $form = $this->form();
        $booking = $this->booking($form);
        $a = $booking->passengers->sortBy('id')->first();

        // ช่องเซ็นของแอปเวอร์ชันเก่าส่งเส้นสีดำมา
        $this->actingAs($this->owner, 'sanctum')
            ->postJson($this->signUrl($booking, $a), ['signature' => $this->signature(), 'accept' => true])
            ->assertOk();

        $image = imagecreatefromstring(Storage::disk('local')->get($a->fresh()->permit_signature_path));
        $ink = $corner = null;
        for ($x = 0; $x < imagesx($image) && $ink === null; $x++) {
            for ($y = 0; $y < imagesy($image); $y++) {
                $c = imagecolorat($image, $x, $y);
                if ((($c >> 24) & 127) === 0) {
                    $ink = [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
                    break;
                }
            }
        }
        $corner = (imagecolorat($image, 0, 0) >> 24) & 127;

        $this->assertSame(PermitSignatureService::INK_RGB, $ink);
        $this->assertSame(127, $corner, 'background stays transparent');
    }

    public function test_signing_needs_a_drawn_signature_and_consent(): void
    {
        $form = $this->form();
        $booking = $this->booking($form);
        $p = $booking->passengers->first();

        $this->actingAs($this->owner, 'sanctum')
            ->postJson($this->signUrl($booking, $p), ['signature' => $this->signature()])
            ->assertStatus(422);
        $this->actingAs($this->owner, 'sanctum')
            ->postJson($this->signUrl($booking, $p), ['signature' => $this->signature(blank: true), 'accept' => true])
            ->assertStatus(422)
            ->assertJsonPath('message', 'ยังไม่ได้เซ็น วาดลายเซ็นในกรอบก่อนกดยืนยัน');
        $this->actingAs($this->owner, 'sanctum')
            ->postJson($this->signUrl($booking, $p), ['signature' => 'data:image/png;base64,'.base64_encode('<svg/>'), 'accept' => true])
            ->assertStatus(422);

        $this->assertNull($p->fresh()->permit_signed_at);
    }

    public function test_a_linked_friend_signs_only_their_own_form(): void
    {
        $form = $this->form();
        $booking = $this->booking($form);
        [$a, $b] = $booking->passengers->sortBy('id')->values();
        $friend = User::factory()->create();
        BookingMember::create(['booking_id' => $booking->id, 'user_id' => $friend->id, 'passenger_id' => $b->id, 'status' => BookingMember::STATUS_ACTIVE]);

        $this->actingAs($friend, 'sanctum')->getJson("/api/v1/bookings/{$booking->booking_ref}/permit-form")
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.passengers.0.id', $b->id)
            ->assertJsonPath('data.passengers.0.sign_url', null);

        $this->actingAs($friend, 'sanctum')
            ->postJson($this->signUrl($booking, $a), ['signature' => $this->signature(), 'accept' => true])
            ->assertNotFound();
        $this->actingAs($friend, 'sanctum')
            ->postJson($this->signUrl($booking, $b), ['signature' => $this->signature(), 'accept' => true])
            ->assertOk();

        $stranger = User::factory()->create();
        $this->actingAs($stranger, 'sanctum')->getJson("/api/v1/bookings/{$booking->booking_ref}/permit-form")->assertNotFound();
    }

    public function test_booking_lists_flag_trips_that_need_signing(): void
    {
        $signing = $this->booking($this->form());

        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/bookings')
            ->assertOk()
            ->assertJsonPath('data.0.booking_ref', $signing->booking_ref)
            ->assertJsonPath('data.0.permit_sign_required', true);

        $this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/bookings/{$signing->booking_ref}")
            ->assertJsonPath('data.permit_sign_required', true);
    }

    public function test_trip_without_a_signature_field_has_nothing_to_sign(): void
    {
        $booking = $this->booking($this->form(withSignature: false));

        $this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/bookings/{$booking->booking_ref}/permit-form")
            ->assertOk()
            ->assertJsonPath('data', null);
    }

    public function test_preview_carries_filled_values_and_signed_page_urls(): void
    {
        $form = $this->form();
        $booking = $this->booking($form);
        $p = $booking->passengers->sortBy('id')->first();

        $res = $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}/permit-form/passengers/{$p->id}")
            ->assertOk()
            ->assertJsonPath('data.signed', false);

        $values = collect($res->json('data.fields'))->pluck('value', 'type')->all();
        $this->assertContains('สมชาย', collect($res->json('data.fields'))->pluck('value'));
        $this->assertContains('1103700123456', collect($res->json('data.fields'))->pluck('value'), 'owner sees full data in the app');
        $this->assertArrayHasKey('signature', $values);

        $this->get($res->json('data.pages.0.url'))->assertOk();
        $this->get("/permit-forms/{$form->id}/pages/1")->assertForbidden();

        $this->actingAs($this->owner, 'sanctum')
            ->get("/api/v1/bookings/{$booking->booking_ref}/permit-form/passengers/{$p->id}/pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_friend_link_masks_personal_data_and_signs(): void
    {
        $form = $this->form();
        $booking = $this->booking($form);
        $p = $booking->passengers->sortBy('id')->first();
        $token = $p->ensurePassToken();

        $this->get("/f/{$token}")->assertOk()->assertSee('อ่านและเซ็นแบบฟอร์ม');

        $this->get("/f/{$token}/permit")
            ->assertOk()
            ->assertSee('สมชาย')
            ->assertSee('3456')
            ->assertDontSee('1103700123456');

        $this->post("/f/{$token}/permit", ['signature' => $this->signature(), 'accept' => '1'])
            ->assertRedirect("/f/{$token}/permit");

        $p->refresh();
        $this->assertTrue($p->hasSignedPermitForm($form->id));
        $this->assertSame('friend_link', $p->permit_sign_meta['channel']);
        $this->get("/f/{$token}/permit")->assertSee('เซ็นแล้ว');
    }

    public function test_signature_lands_in_every_pdf_and_zip_marks_who_has_not_signed(): void
    {
        $form = $this->form();
        $booking = $this->booking($form);
        [$a] = $booking->passengers->sortBy('id')->values();

        $before = $this->actingAs($this->admin)->get("/api/v1/admin/bookings/{$booking->booking_ref}/permit-form")->getContent();
        $this->actingAs($this->owner, 'sanctum')->postJson($this->signUrl($booking, $a), ['signature' => $this->signature(), 'accept' => true]);
        $after = $this->actingAs($this->admin)->get("/api/v1/admin/bookings/{$booking->booking_ref}/permit-form")->getContent();

        // ภาพพื้นหลังภาพเดียว → เพิ่มลายเซ็น (PNG โปร่งใสมาพร้อม SMask อีกหนึ่งภาพ)
        $this->assertSame(1, preg_match_all('#/Subtype\s*/Image#', $before));
        $this->assertSame(3, preg_match_all('#/Subtype\s*/Image#', $after));

        $res = $this->actingAs($this->admin)->get("/api/v1/admin/schedules/{$booking->schedule_id}/permit-forms?format=zip");
        $res->assertOk();
        $zipPath = $res->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $zip->open($zipPath);
        $names = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->all();
        $zip->close();

        $this->assertSame(['01-สมชาย ใจดี.pdf', '02-สมหญิง ใจดี (ยังไม่เซ็น).pdf'], $names);

        $this->actingAs($this->admin)->getJson("/api/v1/admin/schedules/{$booking->schedule_id}/manifest")
            ->assertJsonPath('data.permit_form.requires_signature', true);
    }

    public function test_changing_the_form_or_admin_clearing_drops_the_signature(): void
    {
        $form = $this->form();
        $booking = $this->booking($form);
        $p = $booking->passengers->first();
        $this->actingAs($this->owner, 'sanctum')->postJson($this->signUrl($booking, $p), ['signature' => $this->signature(), 'accept' => true]);
        $path = $p->fresh()->permit_signature_path;

        $newForm = $this->form();
        $booking->schedule->trip->update(['permit_form_id' => $newForm->id]);
        $this->assertFalse($p->fresh()->hasSignedPermitForm($newForm->id), 'consent was given on the old form');

        $this->actingAs($this->admin)
            ->deleteJson("/api/v1/admin/bookings/{$booking->booking_ref}/passengers/{$p->id}/permit-signature")
            ->assertOk();
        $this->assertNull($p->fresh()->permit_signed_at);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_reminders_go_out_inside_the_window_once_a_day(): void
    {
        $form = $this->form(dueDays: 7);
        // กำหนดเซ็น = D-7 → ทริปอีก 8 วัน = เหลืออีก 1 วันถึงกำหนด (อยู่ในหน้าต่างเตือน)
        $inWindow = $this->booking($form, daysAhead: 8);
        $tooEarly = $this->booking($form, daysAhead: 20);
        $allSigned = $this->booking($form, daysAhead: 8, names: ['คนเดียว เซ็นแล้ว']);
        $this->actingAs($this->owner, 'sanctum')->postJson(
            $this->signUrl($allSigned, $allSigned->passengers->first()),
            ['signature' => $this->signature(), 'accept' => true],
        )->assertOk();

        app()->call([new RemindPermitSignaturesJob, 'handle']);
        app()->call([new RemindPermitSignaturesJob, 'handle']);

        $sent = SmartNotification::where('type', 'permit_sign_reminder')->get();
        $this->assertCount(1, $sent);
        $this->assertSame($inWindow->booking_ref, $sent[0]->data['booking_ref']);
        $this->assertSame('เซ็นแบบฟอร์มอุทยานแล้ว 0/2 คน', $sent[0]->title);
        $this->assertStringEndsWith('#permit', $sent[0]->data['web_url']);
        $this->assertSame(1, $inWindow->fresh()->permit_reminder_count);
        $this->assertSame(0, $tooEarly->fresh()->permit_reminder_count);

        // ลิงก์ในข้อความพามาที่ใบเดินทางซึ่งมีลิงก์เซ็นของแต่ละคน
        $this->get($sent[0]->data['web_url'])->assertOk()->assertSee('เซ็นแบบฟอร์มอุทยาน')->assertSee('กดเพื่ออ่านและเซ็น');
    }

    public function test_confirming_a_booking_asks_the_booker_to_sign_once(): void
    {
        $booking = $this->booking($this->form(), status: 'pending', requested: false);
        $this->assertSame(0, SmartNotification::where('type', 'permit_sign_reminder')->count());

        $booking->update(['status' => 'confirmed']);
        $booking->update(['status' => 'confirmed', 'paid_amount' => 3900]);
        app()->call([new RemindPermitSignaturesJob, 'handle']);

        $sent = SmartNotification::where('type', 'permit_sign_reminder')->get();
        $this->assertCount(1, $sent);
        $this->assertSame('ทริปนี้ต้องเซ็นแบบฟอร์มอุทยาน', $sent[0]->title);
        $this->assertStringContainsString('กรุณาเซ็นทันที', $sent[0]->body);
        $this->assertSame($this->owner->id, $sent[0]->user_id);
        $this->assertNotNull($booking->fresh()->permit_requested_at);
    }

    public function test_underfilled_rounds_wait_until_the_trip_is_confirmed_to_go(): void
    {
        $booking = $this->booking($this->form(), status: 'pending', requested: false, departureConfirmed: false);
        $booking->update(['status' => 'confirmed']);
        app()->call([new RemindPermitSignaturesJob, 'handle']);

        $this->assertSame(0, SmartNotification::where('type', 'permit_sign_reminder')->count());

        // ทีมงานยืนยันออกเดินทาง → รอบเตือนถัดไปแจ้งครั้งแรกให้
        $booking->schedule->forceFill(['departure_confirmed_at' => now()])->save();
        app()->call([new RemindPermitSignaturesJob, 'handle']);

        $this->assertSame(1, SmartNotification::where('type', 'permit_sign_reminder')->count());
    }

    public function test_confirmation_email_links_to_signing(): void
    {
        $booking = $this->booking($this->form())->load('schedule.trip', 'user', 'passengers');

        $html = (new PaymentConfirmedMail($booking))->render();

        $this->assertStringContainsString('อ่านและลงนามแบบฟอร์มอุทยาน', $html);
        $this->assertStringContainsString($booking->fresh()->briefUrl().'#permit', $html);

        $plain = $this->booking($this->form(withSignature: false))->load('schedule.trip', 'user', 'passengers');
        $this->assertStringNotContainsString('อ่านและลงนามแบบฟอร์มอุทยาน', (new PaymentConfirmedMail($plain))->render());
    }

    public function test_admin_gets_ready_to_send_links_for_people_who_have_not_signed(): void
    {
        $form = $this->form();
        $booking = $this->booking($form);
        [$a, $b] = $booking->passengers->sortBy('id')->values();
        $this->actingAs($this->owner, 'sanctum')->postJson($this->signUrl($booking, $a), ['signature' => $this->signature(), 'accept' => true]);

        $res = $this->actingAs($this->admin)->getJson("/api/v1/admin/bookings/{$booking->booking_ref}/permit-signatures")
            ->assertOk()
            ->assertJsonPath('data.signed_count', 1)
            ->assertJsonPath('data.passengers.0.signed', true)
            ->assertJsonPath('data.passengers.0.url', null)
            ->assertJsonPath('data.passengers.0.channel', 'app');

        $link = $res->json('data.passengers.1.url');
        $this->assertSame(url('/f/'.$b->fresh()->pass_token.'/permit'), $link);
        $this->assertStringContainsString('คุณสมหญิง ใจดี กรุณาอ่านและเซ็นแบบฟอร์มอุทยาน', $res->json('data.passengers.1.share_text'));
        $this->assertStringEndsWith($link, $res->json('data.passengers.1.share_text'));
        $this->get($link)->assertOk();

        $manifest = $this->actingAs($this->admin)->getJson("/api/v1/admin/schedules/{$booking->schedule_id}/manifest");
        $this->assertSame([(string) $b->id], array_map('strval', array_keys($manifest->json('data.permit_links'))));

        $customer = User::factory()->create();
        $customer->assignRole('customer');
        $this->actingAs($customer)->getJson("/api/v1/admin/bookings/{$booking->booking_ref}/permit-signatures")->assertForbidden();
    }

    public function test_admin_can_nudge_a_booking_once_a_day_without_using_up_auto_reminders(): void
    {
        $booking = $this->booking($this->form());
        $booking->forceFill(['permit_reminded_at' => now()->subDays(2)])->saveQuietly();

        $this->actingAs($this->admin)->postJson("/api/v1/admin/bookings/{$booking->booking_ref}/permit-reminder")
            ->assertOk()
            ->assertJsonPath('data.reminded_today', true);
        $this->actingAs($this->admin)->postJson("/api/v1/admin/bookings/{$booking->booking_ref}/permit-reminder")
            ->assertStatus(422);

        $this->assertSame(1, SmartNotification::where('type', 'permit_sign_reminder')->count());
        $this->assertSame(0, $booking->fresh()->permit_reminder_count);
    }

    /** แบบฟอร์มที่ขอภูมิลำเนา + โทรศัพท์บ้าน (อุทยานบังคับ) */
    private function addressForm(): PermitForm
    {
        $form = $this->form();
        $fields = $form->fields;
        foreach (['addr_house_no', 'addr_moo', 'addr_soi', 'addr_road', 'addr_sub_district', 'addr_district', 'addr_province', 'home_phone'] as $i => $source) {
            $fields[] = ['id' => 'x'.$i, 'page' => 0, 'source' => $source, 'x' => 0.1, 'y' => 0.3 + $i * 0.02, 'w' => 0.2, 'h' => 0.02, 'size' => 11, 'align' => 'left'];
        }
        $form->update(['fields' => $fields]);

        return $form->fresh();
    }

    private function address(array $overrides = []): array
    {
        return [
            'house_no' => '99/1', 'moo' => '-', 'soi' => '-', 'road' => 'สุขุมวิท',
            'sub_district' => 'คลองเตย', 'district' => 'คลองเตย', 'province' => 'กรุงเทพมหานคร',
            'home_phone' => '-', ...$overrides,
        ];
    }

    public function test_forms_asking_for_an_address_need_every_field_before_signing(): void
    {
        $form = $this->addressForm();
        $booking = $this->booking($form);
        $p = $booking->passengers->sortBy('id')->first();
        $sign = fn (array $extra) => $this->actingAs($this->owner, 'sanctum')
            ->postJson($this->signUrl($booking, $p), ['signature' => $this->signature(), 'accept' => true, 'extra' => $extra]);

        $sign($this->address(['house_no' => '']))->assertStatus(422)->assertJsonPath('message', 'กรุณากรอกบ้านเลขที่');
        $sign($this->address(['road' => '']))->assertStatus(422);
        $sign($this->address(['district' => 'บางรัก']))->assertStatus(422)
            ->assertJsonPath('message', 'ไม่พบแขวง/ตำบล เขต/อำเภอ และจังหวัดชุดนี้ กรุณาเลือกจากรายการ');
        $this->assertNull($p->fresh()->permit_signed_at, 'nothing half-saved');

        $sign($this->address())->assertOk()->assertJsonPath('data.signed_count', 1);

        $p->refresh();
        $this->assertTrue($p->hasCompletedPermitForm($form));
        $this->assertSame('10110', $p->permit_extra['zip']);
        $raw = DB::table('booking_passengers')->where('id', $p->id)->value('permit_extra');
        $this->assertStringNotContainsString('สุขุมวิท', (string) $raw, 'stored encrypted');
        $this->assertArrayNotHasKey('permit_extra', $p->toArray());

        $values = PermitFormFields::values($p, $booking->schedule, 2);
        $this->assertSame('99/1 ถนนสุขุมวิท แขวงคลองเตย เขตคลองเตย กรุงเทพมหานคร 10110', $values['addr_full']);
        $this->assertSame('-', $values['addr_moo']);
    }

    public function test_people_who_signed_before_the_address_fields_were_added_must_finish(): void
    {
        $plain = $this->form();
        $booking = $this->booking($plain);
        $p = $booking->passengers->sortBy('id')->first();
        $this->actingAs($this->owner, 'sanctum')->postJson($this->signUrl($booking, $p), ['signature' => $this->signature(), 'accept' => true])->assertOk();

        $plain->update(['fields' => $this->addressForm()->fields]);

        $this->assertFalse($p->fresh()->hasCompletedPermitForm($plain->fresh()));
        $this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/bookings/{$booking->booking_ref}/permit-form")
            ->assertJsonPath('data.signed_count', 0);
    }

    public function test_preview_tells_clients_what_to_ask_and_offers_a_family_address(): void
    {
        $form = $this->addressForm();
        $booking = $this->booking($form);
        [$a, $b] = $booking->passengers->sortBy('id')->values();
        $this->actingAs($this->owner, 'sanctum')->postJson($this->signUrl($booking, $a), ['signature' => $this->signature(), 'accept' => true, 'extra' => $this->address()]);

        $res = $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}/permit-form/passengers/{$b->id}")
            ->assertOk();

        $this->assertSame(
            ['house_no', 'moo', 'soi', 'road', 'sub_district', 'district', 'province', 'home_phone'],
            collect($res->json('data.ask'))->pluck('key')->all(),
        );
        $this->assertTrue(collect($res->json('data.ask'))->firstWhere('key', 'moo')['allow_none']);
        $this->assertFalse(collect($res->json('data.ask'))->firstWhere('key', 'house_no')['allow_none']);
        $this->assertSame('สมชาย ใจดี', $res->json('data.address_suggestions.0.name'));
        $this->assertSame('99/1', $res->json('data.address_suggestions.0.extra.house_no'));
        $this->assertContains('house_no', collect($res->json('data.fields'))->pluck('input')->filter()->all());
    }

    public function test_friend_link_collects_the_address_and_never_shows_it_back(): void
    {
        $form = $this->addressForm();
        $booking = $this->booking($form);
        $p = $booking->passengers->sortBy('id')->first();
        $token = $p->ensurePassToken();

        $this->get("/f/{$token}/permit")->assertOk()->assertSee('บ้านเลขที่')->assertSee('ไม่มี');

        $this->post("/f/{$token}/permit", ['signature' => $this->signature(), 'accept' => '1', 'extra' => $this->address(['house_no' => ''])])
            ->assertRedirect()->assertSessionHas('error');
        $this->post("/f/{$token}/permit", ['signature' => $this->signature(), 'accept' => '1', 'extra' => $this->address()])
            ->assertRedirect("/f/{$token}/permit");

        $this->assertTrue($p->fresh()->hasCompletedPermitForm($form));
        $this->get("/f/{$token}/permit")->assertDontSee('99/1')->assertDontSee('สุขุมวิท');
    }

    public function test_address_list_is_served_with_caching(): void
    {
        $res = $this->get('/api/v1/thai-address')->assertOk();
        $data = json_decode(file_get_contents($res->baseResponse->getFile()->getPathname()), true);
        $this->assertGreaterThan(7000, count($data['rows']));
        $this->assertStringContainsString('MIT', $data['source']);

        $this->get('/api/v1/thai-address', ['If-None-Match' => $res->headers->get('ETag')])->assertStatus(304);
    }

    public function test_purge_also_drops_the_address(): void
    {
        $form = $this->addressForm();
        $booking = $this->booking($form);
        $p = $booking->passengers->first();
        $this->actingAs($this->owner, 'sanctum')->postJson($this->signUrl($booking, $p), ['signature' => $this->signature(), 'accept' => true, 'extra' => $this->address()]);

        $booking->update(['status' => 'cancelled']);
        app()->call([new PurgePermitSignaturesJob, 'handle']);

        $this->assertNull($p->fresh()->permit_extra);
    }

    public function test_every_form_is_due_at_least_seven_days_before_departure(): void
    {
        // ไม่ได้ตั้งจำนวนวัน = 7 วัน → รอบที่ออกอีก 8 วันอยู่ในช่วงเตือน
        $this->booking($this->form(dueDays: null), daysAhead: 8);
        // อุทยานตั้งไว้ 3 วัน = ยังเป็น 7 วัน → รอบที่ออกอีก 4 วันพ้นช่วงเตือนไปแล้ว
        $this->booking($this->form(dueDays: 3), daysAhead: 4);

        app()->call([new RemindPermitSignaturesJob, 'handle']);

        $this->assertSame(1, SmartNotification::where('type', 'permit_sign_reminder')->count());
    }

    public function test_signatures_are_purged_after_the_trip(): void
    {
        $form = $this->form();
        $booking = $this->booking($form);
        $p = $booking->passengers->first();
        $this->actingAs($this->owner, 'sanctum')->postJson($this->signUrl($booking, $p), ['signature' => $this->signature(), 'accept' => true]);
        $path = $p->fresh()->permit_signature_path;

        app()->call([new PurgePermitSignaturesJob, 'handle']);
        Storage::disk('local')->assertExists($path);

        $booking->schedule->update([
            'departure_date' => now('Asia/Bangkok')->subDays(20)->toDateString(),
            'return_date' => now('Asia/Bangkok')->subDays(18)->toDateString(),
        ]);
        app()->call([new PurgePermitSignaturesJob, 'handle']);

        Storage::disk('local')->assertMissing($path);
        $this->assertNull($p->fresh()->permit_signed_at);
    }

    public function test_signature_image_needs_a_signed_url(): void
    {
        $form = $this->form();
        $booking = $this->booking($form);
        $p = $booking->passengers->first();
        $this->actingAs($this->owner, 'sanctum')->postJson($this->signUrl($booking, $p), ['signature' => $this->signature(), 'accept' => true]);

        $this->get("/permit-signatures/{$p->id}")->assertForbidden();
        $this->get(URL::temporarySignedRoute('public.permit-signature', now()->addMinute(), ['passenger' => $p->id]))->assertOk();
    }

    public function test_booking_page_is_told_in_advance_about_the_form_and_the_address_it_asks(): void
    {
        $slug = fn (PermitForm $form) => $this->booking($form)->schedule->trip->slug;

        $notice = $this->getJson('/api/v1/trips/'.$slug($this->addressForm()))
            ->assertOk()
            ->json('data.permit_notice');
        $this->assertSame('ทริปนี้มีแบบฟอร์มอุทยาน', $notice['title']);
        $this->assertStringContainsString('บ้านเลขที่ หมู่ที่ ซอย ถนน แขวง/ตำบล เขต/อำเภอ จังหวัด รหัสไปรษณีย์ โทรศัพท์ (บ้าน)', $notice['body']);
        $this->assertStringContainsString('ไม่ต้องกรอกตอนจอง', $notice['body']);

        // ฟอร์มที่มีแค่ลายเซ็น — แจ้งเรื่องเซ็น ไม่พูดถึงที่อยู่
        $plain = $this->getJson('/api/v1/trips/'.$slug($this->form()))->json('data.permit_notice.body');
        $this->assertStringNotContainsString('ที่อยู่', $plain);

        // ไม่มีช่องลายเซ็น = ทีมงานกรอกยื่นเอง ลูกค้าไม่ต้องทำอะไร
        $this->getJson('/api/v1/trips/'.$slug($this->form(withSignature: false)))
            ->assertJsonPath('data.permit_notice', null);
    }

    public function test_editor_catalog_marks_fields_the_customer_fills_at_signing(): void
    {
        $catalog = collect($this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/admin/permit-forms')->assertOk()->json('data.catalog'))->keyBy('key');

        $this->assertTrue($catalog['addr_house_no']['asks_customer']);
        $this->assertTrue($catalog['home_phone']['asks_customer']);
        $this->assertFalse($catalog['first_name']['asks_customer']);
    }

    /** แบบฟอร์มที่แอดมินตั้งคำถามเอง — ที่ทำงาน (วางสองจุด) + ที่ตั้งของที่ทำงาน */
    private function workForm(PermitForm $form): PermitForm
    {
        $ask = fn (string $id, string $question, float $y, array $extra = []) => [
            'id' => $id, 'page' => 0, 'source' => 'ask', 'question' => $question,
            'x' => 0.1, 'y' => $y, 'w' => 0.5, 'h' => 0.02, 'size' => 11, 'align' => 'left', ...$extra,
        ];
        $form->update(['fields' => [
            ...$form->fields,
            $ask('w1', 'ชื่อสถานที่ทำงาน', 0.5, ['allow_none' => true, 'hint' => 'บริษัท ตัวอย่าง จำกัด']),
            $ask('w2', 'ที่ตั้งของที่ทำงาน', 0.53),
            $ask('w3', 'ชื่อสถานที่ทำงาน', 0.9),
            $ask('w4', '   ', 0.95),
        ]]);

        return $form->fresh();
    }

    private function workKey(PermitForm $form, string $question): string
    {
        return collect(PermitFormFields::askSpec($form->fields))->firstWhere('label', $question)['key'];
    }

    public function test_forms_ask_the_questions_the_admin_wrote_before_signing(): void
    {
        $form = $this->workForm($this->form());
        $booking = $this->booking($form);
        $p = $booking->passengers->sortBy('id')->first();
        $work = $this->workKey($form, 'ชื่อสถานที่ทำงาน');
        $place = $this->workKey($form, 'ที่ตั้งของที่ทำงาน');

        $res = $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}/permit-form/passengers/{$p->id}")
            ->assertOk();
        // คำถามเดียวกันสองจุดถามครั้งเดียว คำถามว่างไม่ถาม
        $this->assertSame([
            ['key' => $work, 'label' => 'ชื่อสถานที่ทำงาน', 'allow_none' => true, 'max_length' => 200, 'custom' => true, 'hint' => 'บริษัท ตัวอย่าง จำกัด'],
            ['key' => $place, 'label' => 'ที่ตั้งของที่ทำงาน', 'allow_none' => false, 'max_length' => 200, 'custom' => true, 'hint' => ''],
        ], $res->json('data.ask'));
        $this->assertSame(2, collect($res->json('data.fields'))->where('input', $work)->count());

        $sign = fn (array $extra) => $this->actingAs($this->owner, 'sanctum')
            ->postJson($this->signUrl($booking, $p), ['signature' => $this->signature(), 'accept' => true, 'extra' => $extra]);
        $longAddress = str_repeat('อาคารสาทรซิตี้ทาวเวอร์ ', 6);

        $sign([$work => '-'])->assertStatus(422)->assertJsonPath('message', 'กรุณาตอบ "ที่ตั้งของที่ทำงาน"');
        $sign([$work => '', $place => 'สาทร'])->assertStatus(422)
            ->assertJsonPath('message', 'กรุณาตอบ "ชื่อสถานที่ทำงาน" (ถ้าไม่มี ติ๊ก "ไม่มี")');
        $sign([$work => 'บริษัท ก', $place => '-'])->assertStatus(422);
        $this->assertNull($p->fresh()->permit_signed_at, 'nothing half-saved');

        $sign([$work => 'บริษัท ลุยเลเขา จำกัด', $place => $longAddress])->assertOk()->assertJsonPath('data.signed_count', 1);

        $p->refresh();
        $this->assertTrue($p->hasCompletedPermitForm($form));
        $raw = DB::table('booking_passengers')->where('id', $p->id)->value('permit_extra');
        $this->assertStringNotContainsString('ลุยเลเขา', (string) $raw, 'stored encrypted');
        $values = PermitFormFields::values($p, $booking->schedule, 2);
        $this->assertSame('บริษัท ลุยเลเขา จำกัด', $values[$work]);
        $this->assertSame(trim($longAddress), $values[$place]);

        $filled = collect(app(PermitFormService::class)->preview($form, $p)['fields'])->where('input', $work)->pluck('value')->all();
        $this->assertSame(['บริษัท ลุยเลเขา จำกัด', 'บริษัท ลุยเลเขา จำกัด'], $filled);
        $masked = collect(app(PermitFormService::class)->preview($form, $p, mask: true)['fields'])->firstWhere('input', $work)['value'];
        $this->assertStringNotContainsString('ลุยเลเขา', $masked, 'forwardable link never shows the answer');

        // แก้คำถาม = คำถามใหม่ คนที่ตอบไว้ต้องกลับมาตอบ
        $fields = collect($form->fields)->map(fn ($f) => ($f['id'] ?? '') === 'w2' ? [...$f, 'question' => 'จังหวัดที่ทำงาน'] : $f)->all();
        $form->update(['fields' => $fields]);
        $this->assertFalse($p->fresh()->hasCompletedPermitForm($form->fresh()));
    }

    public function test_family_address_suggestion_leaves_other_answers_behind(): void
    {
        $form = $this->workForm($this->addressForm());
        $booking = $this->booking($form);
        [$a, $b] = $booking->passengers->sortBy('id')->values();
        $work = $this->workKey($form, 'ชื่อสถานที่ทำงาน');
        $place = $this->workKey($form, 'ที่ตั้งของที่ทำงาน');

        $this->actingAs($this->owner, 'sanctum')->postJson($this->signUrl($booking, $a), [
            'signature' => $this->signature(), 'accept' => true,
            'extra' => [...$this->address(), $work => 'บริษัท ก', $place => 'สาทร'],
        ])->assertOk();

        $suggestion = $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}/permit-form/passengers/{$b->id}")
            ->assertOk()
            ->json('data.address_suggestions.0.extra');

        $this->assertSame('99/1', $suggestion['house_no']);
        $this->assertSame('10110', $suggestion['zip']);
        $this->assertArrayNotHasKey($work, $suggestion);
        $this->assertArrayNotHasKey($place, $suggestion);
    }

    public function test_friend_link_asks_the_custom_questions(): void
    {
        $form = $this->workForm($this->form());
        $booking = $this->booking($form);
        $p = $booking->passengers->sortBy('id')->first();
        $token = $p->ensurePassToken();
        $work = $this->workKey($form, 'ชื่อสถานที่ทำงาน');
        $place = $this->workKey($form, 'ที่ตั้งของที่ทำงาน');

        $this->get("/f/{$token}/permit")->assertOk()
            ->assertSee('ชื่อสถานที่ทำงาน')->assertSee('ที่ตั้งของที่ทำงาน')
            ->assertSee('placeholder="บริษัท ตัวอย่าง จำกัด"', false)
            ->assertSee('maxlength="200"', false);

        $this->post("/f/{$token}/permit", ['signature' => $this->signature(), 'accept' => '1', 'extra' => [$work => 'บริษัท ก', $place => 'สาทร']])
            ->assertRedirect("/f/{$token}/permit");

        $this->assertTrue($p->fresh()->hasCompletedPermitForm($form));
        $this->get("/f/{$token}/permit")->assertDontSee('บริษัท ก')->assertDontSee('สาทร');
    }

    public function test_booking_notice_lists_the_custom_questions(): void
    {
        $slug = $this->booking($this->workForm($this->form()))->schedule->trip->slug;

        $body = $this->getJson('/api/v1/trips/'.$slug)->assertOk()->json('data.permit_notice.body');

        $this->assertStringContainsString('ข้อมูลเพิ่มเติม (ชื่อสถานที่ทำงาน, ที่ตั้งของที่ทำงาน)', $body);
        $this->assertStringNotContainsString('ทะเบียนบ้าน', $body);
        $this->assertStringContainsString('ไปกรอกข้อมูลและเซ็น', $body);
    }

    public function test_editor_saves_question_settings_and_previews_them(): void
    {
        $form = $this->form();
        $base = ['page' => 0, 'source' => 'ask', 'x' => 0.1, 'y' => 0.5, 'w' => 0.4, 'h' => 0.02, 'size' => 11, 'align' => 'left'];

        $this->actingAs($this->admin, 'sanctum')->putJson("/api/v1/admin/permit-forms/{$form->id}", ['fields' => [
            [...$base, 'id' => 'q1', 'question' => "  ชื่อ\nที่ทำงาน ", 'allow_none' => '1', 'hint' => 'บริษัท ก', 'text' => 'ไม่ใช่ช่องข้อความ'],
            [...$base, 'id' => 'q2', 'question' => ''],
            [...$base, 'id' => 'f1', 'source' => 'first_name', 'question' => 'ไม่เกี่ยว'],
        ]])->assertOk();

        $fields = collect($form->fresh()->fields)->keyBy('id');
        $this->assertSame('ชื่อ ที่ทำงาน', $fields['q1']['question']);
        $this->assertTrue($fields['q1']['allow_none']);
        $this->assertSame('บริษัท ก', $fields['q1']['hint']);
        $this->assertArrayNotHasKey('text', $fields['q1']);
        $this->assertArrayHasKey('q2', $fields->all(), 'a question not written yet is kept, not dropped');
        $this->assertArrayNotHasKey('question', $fields['f1']);
        $this->assertSame(['ชื่อ ที่ทำงาน'], array_column(PermitFormFields::askSpec($form->fresh()->fields), 'label'));

        $catalog = collect($this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/admin/permit-forms')->json('data.catalog'))->keyBy('key');
        $this->assertTrue($catalog['ask']['asks_customer']);

        $pdf = app(PermitFormService::class)->renderSample($form->fresh());
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame('บริษัท ก', PermitFormFields::sampleValues($form->fresh()->fields)[PermitFormFields::askKey($fields['q1'])]);
    }

    /** ใบจองที่สองในรอบเดียวกัน (คนจองอีกคน) */
    private function secondBooking(Booking $first, array $passengers): Booking
    {
        $owner = User::factory()->create();
        $owner->assignRole('customer');
        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $owner->id,
            'schedule_id' => $first->schedule_id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'confirmed',
            'total_amount' => 3900,
            'paid_amount' => 3900,
            'payment_type' => 'full',
        ]);
        foreach ($passengers as $p) {
            BookingPassenger::create(['booking_id' => $booking->id, 'title' => 'นาย', 'id_card' => '1103700123456', ...$p]);
        }
        // เหมือน booking(): แจ้งครั้งแรกไปแล้วเมื่อวาน — เทสต์สนใจแค่การเตือนของวันนี้
        $booking->forceFill(['permit_requested_at' => now()->subDay(), 'permit_reminded_at' => now()->subDay()])->saveQuietly();
        SmartNotification::where('user_id', $owner->id)->delete();

        return $booking->fresh('passengers');
    }

    private function permitChat(Booking $booking)
    {
        return ChatMessage::where('schedule_id', $booking->schedule_id)
            ->where('system_key', 'like', 'permit_%')
            ->orderBy('id')
            ->get();
    }

    public function test_reminder_day_tells_the_trip_chat_who_has_not_signed(): void
    {
        $form = $this->form(dueDays: 7);
        $mine = $this->booking($form, daysAhead: 8, names: ['สมชาย ใจดี', 'สมหญิง ใจดี']);
        $theirs = $this->secondBooking($mine, [['name' => 'วิภา รักป่า', 'nickname' => 'แพร'], ['name' => 'ก้อง ภูเขา']]);
        $this->actingAs($this->owner, 'sanctum')
            ->postJson($this->signUrl($mine, $mine->passengers->sortBy('id')->first()), ['signature' => $this->signature(), 'accept' => true])
            ->assertOk();

        app()->call([new RemindPermitSignaturesJob, 'handle']);
        app()->call([new RemindPermitSignaturesJob, 'handle']);

        $chat = $this->permitChat($mine);
        $this->assertCount(1, $chat, 'once a day');
        $this->assertNull($chat[0]->user_id);
        $this->assertStringContainsString('เซ็นแล้ว 1/4 คน', $chat[0]->body);
        // ชื่อเล่นก่อน ไม่มีก็ชื่อต้น — ไม่มีนามสกุลในห้องกลุ่ม
        $this->assertStringContainsString('ยังไม่ได้เซ็น: คุณสมหญิง, คุณแพร, คุณก้อง', $chat[0]->body);
        $this->assertStringNotContainsString('ใจดี', $chat[0]->body);
        $this->assertStringNotContainsString('คุณสมชาย', $chat[0]->body);
        $this->assertStringContainsString('กรุณาเซ็นทันทีครับ', $chat[0]->body);

        // push ถึงคนจองแต่ละใบ บอกชื่อคนที่ยังค้างในใบของตัวเอง
        $pushes = SmartNotification::where('type', 'permit_sign_reminder')->get()->keyBy('user_id');
        $this->assertSame('เซ็นแบบฟอร์มอุทยานแล้ว 1/2 คน', $pushes[$this->owner->id]->title);
        $this->assertStringStartsWith('ยังไม่ได้เซ็น: สมหญิง ใจดี —', $pushes[$this->owner->id]->body);
        $this->assertStringStartsWith('ยังไม่ได้เซ็น: แพร, ก้อง ภูเขา —', $pushes[$theirs->user_id]->body);
    }

    public function test_the_last_signature_closes_the_matter_in_chat(): void
    {
        $form = $this->form(dueDays: 7);
        $booking = $this->booking($form, daysAhead: 8);
        [$a, $b] = $booking->passengers->sortBy('id')->values();
        $sign = fn ($p) => $this->actingAs($this->owner, 'sanctum')
            ->postJson($this->signUrl($booking, $p), ['signature' => $this->signature(), 'accept' => true])->assertOk();

        app()->call([new RemindPermitSignaturesJob, 'handle']);
        $sign($a);
        $this->assertCount(1, $this->permitChat($booking));

        $sign($b);
        $sign($b);
        $chat = $this->permitChat($booking);
        $this->assertCount(2, $chat);
        $this->assertStringContainsString('ทุกคนเซ็นแบบฟอร์มอุทยานครบแล้ว', $chat[1]->body);
    }

    public function test_rooms_never_reminded_hear_nothing_when_everyone_signs(): void
    {
        $booking = $this->booking($this->form(), names: ['คนเดียว ไปเอง']);
        $this->actingAs($this->owner, 'sanctum')
            ->postJson($this->signUrl($booking, $booking->passengers->first()), ['signature' => $this->signature(), 'accept' => true])
            ->assertOk();

        $this->assertCount(0, $this->permitChat($booking));
    }

    public function test_admin_reminds_the_whole_round_once_a_day(): void
    {
        $form = $this->form(dueDays: 7);
        // นอกช่วงเตือนอัตโนมัติ — ทีมงานกดเองได้ทุกเมื่อ
        $mine = $this->booking($form, daysAhead: 30);
        $theirs = $this->secondBooking($mine, [['name' => 'วิภา รักป่า']]);
        $url = "/api/v1/admin/schedules/{$mine->schedule_id}/permit-reminder";

        $this->actingAs($this->admin, 'sanctum')->postJson($url)->assertOk()
            ->assertJsonPath('data.chat_posted', true)
            ->assertJsonPath('data.bookings_reminded', 2)
            ->assertJsonPath('data.unsigned_count', 3);
        $this->assertStringContainsString('คุณสมชาย, คุณสมหญิง, คุณวิภา', $this->permitChat($mine)[0]->body);
        $this->assertSame(2, SmartNotification::where('type', 'permit_sign_reminder')->count());
        $this->assertSame(0, $mine->fresh()->permit_reminder_count, 'manual does not use up auto reminders');

        // กดซ้ำวันเดียวกัน — ไม่โพสต์ซ้ำ ไม่ปลุกซ้ำ
        $this->actingAs($this->admin, 'sanctum')->postJson($url)->assertOk()
            ->assertJsonPath('data.chat_posted', false)
            ->assertJsonPath('data.bookings_reminded', 0)
            ->assertJsonPath('data.already_today', 2);
        $this->assertCount(1, $this->permitChat($mine));
        $this->assertSame(2, SmartNotification::where('type', 'permit_sign_reminder')->count());
        $this->assertNotNull($theirs);
    }

    public function test_admin_round_reminder_waits_for_rounds_that_may_not_go(): void
    {
        $booking = $this->booking($this->form(), departureConfirmed: false);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/admin/schedules/{$booking->schedule_id}/permit-reminder")
            ->assertStatus(422);
        $this->assertCount(0, $this->permitChat($booking));
        $this->assertSame(0, SmartNotification::where('type', 'permit_sign_reminder')->count());

        $this->actingAs($this->owner, 'sanctum')
            ->postJson("/api/v1/admin/schedules/{$booking->schedule_id}/permit-reminder")
            ->assertForbidden();
    }

    public function test_every_reminder_just_asks_to_sign_right_away(): void
    {
        // ฟอร์มมีกำหนด D-7 — ข้อความไม่บอกวันที่ บอกแค่ "กรุณาเซ็นทันที"
        $booking = $this->booking($this->form(dueDays: 7), daysAhead: 8);
        $p = $booking->passengers->sortBy('id')->first();
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/admin/schedules/{$booking->schedule_id}/permit-reminder")->assertOk();

        $texts = [
            SmartNotification::where('type', 'permit_sign_reminder')->latest('id')->value('body'),
            $this->permitChat($booking)->first()->body,
            app(PermitSignatureService::class)->shareText($p, $booking, $booking->schedule->trip->permitForm),
        ];

        foreach ($texts as $text) {
            $this->assertStringContainsString('ทันที', $text);
            $this->assertStringNotContainsString('ภายใน', $text);
            $this->assertStringNotContainsString('ไม่เกิน', $text);
            $this->assertStringNotContainsString('ก่อนวันเดินทาง', $text);
            $this->assertStringNotContainsString('2569', $text);
        }
        $this->assertStringContainsString('กรุณาเซ็นทันที ให้แต่ละคนเซ็นเอง', $texts[0]);
    }
}
