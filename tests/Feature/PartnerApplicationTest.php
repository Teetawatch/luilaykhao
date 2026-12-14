<?php

namespace Tests\Feature;

use App\Models\Partner;
use App\Models\PartnerApplication;
use App\Models\SmartNotification;
use App\Models\User;
use App\Support\MediaDisk;
use App\Support\PartnerTerms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * สมัครพาร์ทเนอร์ช่วยขายเอง → ทีมงานอนุมัติ (ตั้งคอม) → ได้บัญชีพาร์ทเนอร์
 */
class PartnerApplicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake(MediaDisk::slipDisk());
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('operator', 'web');
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    private function form(array $overrides = []): array
    {
        return array_merge([
            'display_name' => 'เพจเที่ยวป่าสายลุย',
            'phone' => '081-234-5678',
            'desired_code' => 'pa-lui',
            'channels' => [
                ['type' => 'facebook', 'url' => 'https://facebook.com/palui', 'followers' => 12000],
                ['type' => 'tiktok', 'url' => '@palui', 'followers' => null],
            ],
            'plan' => 'โพสต์รีวิวทริปเดินป่าในเพจ และแชร์ลิงก์ในกลุ่มเดินป่าทุกสัปดาห์',
            'payout_account' => ['bank' => 'กสิกรไทย', 'number' => '123-4-56789-0', 'name' => 'สมชาย ใจดี'],
            'accept_terms' => true,
            'id_card_image' => UploadedFile::fake()->image('id.jpg', 800, 500),
            'bank_book_image' => UploadedFile::fake()->image('book.jpg', 800, 1000),
        ], $overrides);
    }

    /** ใส่ค่า null ใน overrides = ไม่ส่งช่องนั้นเลย (เช่น แก้ใบโดยไม่แนบรูปใหม่) */
    private function apply(User $user, array $overrides = [])
    {
        $payload = array_filter($this->form($overrides), fn ($v) => $v !== null);

        return $this->actingAs($user, 'sanctum')->post('/api/v1/me/partner-application', $payload, ['Accept' => 'application/json']);
    }

    private function disk()
    {
        return Storage::disk(MediaDisk::slipDisk());
    }

    public function test_the_program_page_is_readable_signed_out(): void
    {
        $this->getJson('/api/v1/partner-program')
            ->assertOk()
            ->assertJsonPath('data.signed_in', false)
            ->assertJsonPath('data.can_apply', false)
            ->assertJsonCount(count(PartnerApplication::CHANNEL_TYPES), 'data.options.channel_types');
    }

    public function test_a_customer_applies_and_the_team_is_told(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['phone' => null]);

        $this->getJson('/api/v1/partner-program')->assertOk();
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/partner-program')
            ->assertJsonPath('data.can_apply', true);

        $this->apply($user)->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.desired_code', 'PALUI')
            ->assertJsonPath('data.payout_account.number_masked', 'xxx-7890')
            ->assertJsonMissingPath('data.payout_account.number');

        $this->assertDatabaseHas('smart_notifications', ['user_id' => $admin->id, 'type' => 'partner_application_new']);

        // ใบเดียวต่อครั้ง
        $this->apply($user)->assertStatus(422);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/partner-program')
            ->assertJsonPath('data.can_apply', false)
            ->assertJsonPath('data.block_reason', 'open');
    }

    public function test_the_form_needs_a_channel_a_plan_and_the_terms(): void
    {
        $user = User::factory()->create();

        $this->apply($user, ['channels' => [], 'plan' => '', 'accept_terms' => false])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['channels', 'plan', 'accept_terms']);
        $this->apply($user, ['channels' => [['type' => 'myspace']]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['channels.0.type']);
    }

    public function test_approval_opens_a_partner_account_with_the_rate_the_team_sets(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['phone' => null]);
        $this->apply($user)->assertCreated();
        $application = PartnerApplication::firstOrFail();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/partner-applications/{$application->id}/approve", [
                'commission_type' => 'percent',
                'commission_rate' => 8,
                'message' => 'ยินดีต้อนรับครับ',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $partner = Partner::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('PALUI', $partner->code);
        $this->assertSame('เพจเที่ยวป่าสายลุย', $partner->display_name);
        $this->assertSame(Partner::KIND_PARTNER, $partner->kind);
        $this->assertSame('8%', $partner->rateLabel());
        $this->assertSame('123-4-56789-0', $partner->payout_account['number']);
        $this->assertNotNull($partner->terms_accepted_at);
        $this->assertSame('0812345678', preg_replace('/\D/', '', (string) $user->fresh()->phone));
        $this->assertNull($application->fresh()->payout_account, 'the account now lives on the partner row only');

        $this->assertTrue(SmartNotification::where('user_id', $user->id)->where('type', 'partner_application_approved')->exists());

        // เป็นพาร์ทเนอร์แล้ว หน้าพาร์ทเนอร์ใช้ได้ และสมัครซ้ำไม่ได้
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/partner')->assertJsonPath('data.code', 'PALUI');
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/partner-program')
            ->assertJsonPath('data.block_reason', 'already_partner');
    }

    public function test_a_taken_code_blocks_approval_until_the_team_picks_another(): void
    {
        Partner::create([
            'user_id' => User::factory()->create()->id,
            'code' => 'PALUI',
            'display_name' => 'คนอื่น',
            'commission_type' => 'percent',
            'commission_rate' => 5,
            'status' => 'active',
        ]);
        $admin = $this->admin();
        $user = User::factory()->create();
        $this->apply($user)->assertCreated();
        $id = PartnerApplication::firstOrFail()->id;

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/partner-applications/{$id}/approve", ['commission_type' => 'percent', 'commission_rate' => 8])
            ->assertStatus(422);
        $this->assertSame('pending', PartnerApplication::find($id)->status);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/partner-applications/{$id}/approve", ['commission_type' => 'per_seat', 'commission_rate' => 150, 'code' => 'PALUI2'])
            ->assertOk();
        $this->assertSame('PALUI2', Partner::where('user_id', $user->id)->value('code'));
    }

    public function test_request_info_then_the_applicant_edits_the_same_application(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $this->apply($user)->assertCreated();
        $id = PartnerApplication::firstOrFail()->id;

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/partner-applications/{$id}/request-info", ['message' => 'ขอลิงก์เพจจริง'])
            ->assertOk();
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/partner-program')
            ->assertJsonPath('data.can_apply', true)
            ->assertJsonPath('data.application.review_message', 'ขอลิงก์เพจจริง');

        $this->apply($user, ['plan' => 'แก้แล้ว: เพจ https://facebook.com/palui มีคนติดตามหมื่นกว่าคน'])->assertCreated();

        $this->assertSame(1, PartnerApplication::count());
        $this->assertSame('pending', PartnerApplication::find($id)->status);
    }

    public function test_rejection_waits_before_reapplying_and_drops_the_bank_account(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $this->apply($user)->assertCreated();
        $id = PartnerApplication::firstOrFail()->id;

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/partner-applications/{$id}/reject", ['reason' => 'ยังไม่มีช่องทางขายที่ชัดเจน'])
            ->assertOk();

        $this->assertNull(PartnerApplication::find($id)->payout_account);
        $this->apply($user)->assertStatus(422);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/partner-program')
            ->assertJsonPath('data.block_reason', 'wait');

        $this->travel(PartnerApplication::REAPPLY_AFTER_DAYS + 1)->days();
        $this->apply($user)->assertCreated();
    }

    public function test_withdraw_and_creators_are_sent_to_the_team(): void
    {
        $user = User::factory()->create();
        $this->apply($user)->assertCreated();
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/partner-application/withdraw')
            ->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->apply($user)->assertCreated();

        $creator = User::factory()->create();
        Partner::create([
            'user_id' => $creator->id,
            'kind' => Partner::KIND_CREATOR,
            'code' => 'STORY1',
            'display_name' => 'นักเล่าเรื่อง',
            'commission_type' => 'percent',
            'commission_rate' => 0,
            'status' => 'active',
        ]);
        $this->apply($creator)->assertStatus(422);
    }

    public function test_only_the_team_reviews_applications(): void
    {
        $user = User::factory()->create();
        $this->apply($user)->assertCreated();
        $id = PartnerApplication::firstOrFail()->id;

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/admin/partner-applications')->assertForbidden();
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/admin/partner-applications/{$id}/approve", ['commission_type' => 'percent', 'commission_rate' => 50])
            ->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/partner-applications/summary')
            ->assertJsonPath('data.pending', 1);
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/partner-applications')
            ->assertOk()
            ->assertJsonPath('data.applications.0.channel_summary', 'เพจ/กลุ่ม Facebook 12,000 · TikTok');
        $this->actingAs($admin, 'sanctum')->getJson("/api/v1/admin/partner-applications/{$id}")
            ->assertJsonPath('data.payout_account.number', '123-4-56789-0');
    }

    // ── เอกสาร + กติกา (เจ้าของสั่ง 2026-12-14) ─────────────────────

    public function test_the_form_needs_an_id_card_a_bank_book_page_and_an_account(): void
    {
        $user = User::factory()->create();

        $this->apply($user, ['id_card_image' => null, 'bank_book_image' => null, 'payout_account' => null])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['id_card_image', 'bank_book_image', 'payout_account']);
        $this->apply($user, ['bank_book_image' => UploadedFile::fake()->create('book.pdf', 100, 'application/pdf')])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['bank_book_image']);

        $this->assertSame(0, PartnerApplication::count());
        $this->assertSame([], $this->disk()->allFiles());
    }

    public function test_the_terms_spell_out_the_minimum_payout_and_the_accepted_copy_is_kept(): void
    {
        $this->getJson('/api/v1/partner-program')
            ->assertOk()
            ->assertJsonPath('data.options.terms_version', PartnerTerms::version())
            ->assertJsonPath('data.options.minimum_payout', 300);
        $this->assertTrue(collect(PartnerTerms::items())->contains(fn ($t) => str_contains($t, '฿300')));

        $user = User::factory()->create();
        $this->apply($user, ['terms_version' => 'p-old'])->assertStatus(422);
        $this->assertSame([], $this->disk()->allFiles(), 'files of a refused form must not linger');

        $this->apply($user, ['terms_version' => PartnerTerms::version()])->assertCreated()
            ->assertJsonPath('data.has_id_card_image', true)
            ->assertJsonPath('data.has_bank_book_image', true)
            ->assertJsonMissingPath('data.id_card_image');

        $application = PartnerApplication::firstOrFail();
        $this->assertSame(PartnerTerms::version(), $application->terms_version);
        $this->assertSame(PartnerTerms::items(), $application->terms_snapshot['items']);
        $this->assertNotNull($application->terms_ip);
        $this->assertStringStartsWith('partner-documents/', $application->id_card_image);
        $this->disk()->assertExists([$application->id_card_image, $application->bank_book_image]);

        // ขั้นต่ำเปลี่ยน = ข้อความเปลี่ยน = ฉบับใหม่
        $before = PartnerTerms::version();
        \App\Models\Setting::put(\App\Support\SiteSettings::KEY, ['creator_min_payout' => 500]);
        $this->assertNotSame($before, PartnerTerms::version());
    }

    public function test_the_team_sees_the_documents_and_approval_moves_them_to_the_partner(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $this->apply($user)->assertCreated();
        $application = PartnerApplication::firstOrFail();
        [$idCard, $bankBook] = [$application->id_card_image, $application->bank_book_image];

        $this->actingAs($admin, 'sanctum')->getJson("/api/v1/admin/partner-applications/{$application->id}")
            ->assertOk()
            ->assertJsonPath('data.terms_version', PartnerTerms::version())
            ->assertJsonPath('data.has_documents', true);
        $detail = $this->actingAs($admin, 'sanctum')->getJson("/api/v1/admin/partner-applications/{$application->id}")->json('data');
        $this->assertNotEmpty($detail['documents']['id_card_image_url']);
        $this->assertNotEmpty($detail['documents']['bank_book_image_url']);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/partner-applications/{$application->id}/approve", ['commission_type' => 'percent', 'commission_rate' => 5])
            ->assertOk();

        $partner = Partner::where('user_id', $user->id)->firstOrFail();
        $this->assertSame($idCard, $partner->id_card_image);
        $this->assertSame($bankBook, $partner->bank_book_image);
        $this->assertSame(PartnerTerms::version(), $partner->terms_version);
        $this->assertNull($application->fresh()->id_card_image);
        $this->disk()->assertExists([$idCard, $bankBook]);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/partner')
            ->assertJsonPath('data.documents.complete', true)
            ->assertJsonPath('data.documents.terms_current', true)
            ->assertJsonMissingPath('data.id_card_image');
        $this->actingAs($admin, 'sanctum')->getJson("/api/v1/admin/partners/{$partner->id}")
            ->assertJsonPath('data.documents.complete', true);
        $this->assertNotEmpty(
            $this->actingAs($admin, 'sanctum')->getJson("/api/v1/admin/partners/{$partner->id}")->json('data.document_images.id_card_image_url'),
        );
        // ใบสมัครที่อนุมัติแล้วยังเปิดดูรูปได้ (จากบัญชีพาร์ทเนอร์)
        $this->assertNotEmpty(
            $this->actingAs($admin, 'sanctum')->getJson("/api/v1/admin/partner-applications/{$application->id}")->json('data.documents.id_card_image_url'),
        );
    }

    public function test_rejected_and_withdrawn_applications_delete_the_documents(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $this->apply($user)->assertCreated();
        $id = PartnerApplication::firstOrFail()->id;

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/partner-applications/{$id}/reject", ['reason' => 'ยังไม่มีช่องทางขาย'])
            ->assertOk();
        $this->assertNull(PartnerApplication::find($id)->id_card_image);
        $this->assertSame([], $this->disk()->allFiles());

        $other = User::factory()->create();
        $this->apply($other)->assertCreated();
        $this->actingAs($other, 'sanctum')->postJson('/api/v1/me/partner-application/withdraw')->assertOk();
        $this->assertSame([], $this->disk()->allFiles());
    }

    public function test_an_edit_keeps_the_documents_but_a_new_account_needs_a_new_bank_book_page(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $this->apply($user)->assertCreated();
        $application = PartnerApplication::firstOrFail();
        $oldBook = $application->bank_book_image;

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/partner-applications/{$application->id}/request-info", ['message' => 'ขอลิงก์เพจจริง'])
            ->assertOk();

        // แก้แค่แผน ไม่แนบรูป ไม่กรอกบัญชี = ใช้ของเดิม
        $this->apply($user, ['id_card_image' => null, 'bank_book_image' => null, 'payout_account' => null, 'plan' => 'แก้แล้ว: เพจ https://facebook.com/palui'])
            ->assertCreated();
        $this->assertSame($oldBook, $application->fresh()->bank_book_image);
        $this->assertSame('123-4-56789-0', $application->fresh()->payout_account['number']);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/partner-applications/{$application->id}/request-info", ['message' => 'ขอบัญชีอื่น'])
            ->assertOk();
        $newAccount = ['bank' => 'กรุงเทพ', 'number' => '999-9-99999-9', 'name' => 'สมชาย ใจดี'];
        $this->apply($user, ['id_card_image' => null, 'bank_book_image' => null, 'payout_account' => $newAccount])
            ->assertStatus(422);
        $this->apply($user, ['id_card_image' => null, 'payout_account' => $newAccount])->assertCreated();

        $fresh = $application->fresh();
        $this->assertNotSame($oldBook, $fresh->bank_book_image);
        $this->disk()->assertMissing($oldBook);
        $this->assertCount(2, $this->disk()->allFiles());
    }

    public function test_an_older_partner_sends_documents_before_withdrawing(): void
    {
        $partner = Partner::create([
            'user_id' => User::factory()->create()->id,
            'code' => 'OLDIE',
            'display_name' => 'พาร์ทเนอร์รุ่นแรก',
            'commission_type' => 'percent',
            'commission_rate' => 10,
            'status' => 'active',
            'payout_account' => ['bank' => 'กสิกรไทย', 'number' => '1234567890', 'name' => 'สมชาย'],
        ]);
        \App\Models\PartnerCommission::create([
            'partner_id' => $partner->id, 'type' => 'commission', 'status' => 'approved',
            'seats' => 2, 'base_amount' => 0, 'rate_type' => 'percent', 'rate' => 10, 'amount' => 400, 'approved_at' => now(),
        ]);
        $user = $partner->user;

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/partner')
            ->assertJsonPath('data.documents.complete', false)
            ->assertJsonPath('data.withdrawal.block_code', 'no_documents');
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/partner/withdrawals')->assertStatus(422);

        $account = ['bank' => 'กสิกรไทย', 'number' => '1234567890', 'name' => 'สมชาย', 'accept_terms' => '1'];
        // ยังไม่มีรูปเลย = ต้องแนบทั้งคู่
        $this->actingAs($user, 'sanctum')->post('/api/v1/partner/documents', $account, ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->actingAs($user, 'sanctum')->post('/api/v1/partner/documents', $account + [
            'id_card_image' => UploadedFile::fake()->image('id.jpg'),
            'bank_book_image' => UploadedFile::fake()->image('book.jpg'),
            'terms_version' => PartnerTerms::version(),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.documents.complete', true)
            ->assertJsonPath('data.withdrawal.can_request', true);

        $partner->refresh();
        $this->assertSame(PartnerTerms::version(), $partner->terms_version);
        $this->assertNotNull($partner->documents_submitted_at);
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/partner/withdrawals')->assertOk();

        // เปลี่ยนบัญชีโดยไม่แนบหน้าสมุดบัญชีใหม่ไม่ได้ ทั้งทางฟอร์มเอกสารและทางแก้บัญชีเดิม
        $other = ['bank' => 'กรุงเทพ', 'number' => '5555555555', 'name' => 'สมชาย', 'accept_terms' => '1'];
        $this->actingAs($user, 'sanctum')->post('/api/v1/partner/documents', $other, ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->actingAs($user, 'sanctum')->putJson('/api/v1/partner/payout-account', $other)->assertStatus(422);
        $this->assertSame('1234567890', $partner->fresh()->payout_account['number']);

        $oldBook = $partner->bank_book_image;
        $this->actingAs($user, 'sanctum')->post('/api/v1/partner/documents', $other + [
            'bank_book_image' => UploadedFile::fake()->image('book2.jpg'),
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('5555555555', $partner->fresh()->payout_account['number']);
        $this->disk()->assertMissing($oldBook);
    }

    public function test_creators_withdraw_without_documents(): void
    {
        $creator = Partner::create([
            'user_id' => User::factory()->create()->id,
            'kind' => Partner::KIND_CREATOR,
            'code' => 'STORY2',
            'display_name' => 'นักเล่าเรื่อง',
            'commission_type' => 'percent',
            'commission_rate' => 0,
            'status' => 'active',
            'payout_account' => ['bank' => 'กสิกรไทย', 'number' => '1234567890', 'name' => 'สมชาย'],
        ]);

        $this->actingAs($creator->user, 'sanctum')->getJson('/api/v1/partner')
            ->assertJsonPath('data.documents.required', false)
            ->assertJsonPath('data.withdrawal.documents_ready', true)
            ->assertJsonPath('data.withdrawal.block_code', 'nothing');
    }
}
