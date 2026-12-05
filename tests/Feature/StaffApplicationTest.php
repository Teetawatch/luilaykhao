<?php

namespace Tests\Feature;

use App\Mail\StaffApplicationDecisionMail;
use App\Models\SmartNotification;
use App\Models\StaffApplication;
use App\Models\User;
use App\Support\MediaDisk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffApplicationTest extends TestCase
{
    use RefreshDatabase;

    private const ID_CARD = '1103702071811';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake(MediaDisk::slipDisk());
        foreach (['admin', 'operator', 'customer', 'staff'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    private function customer(array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['email' => 'applicant@example.com']);
        $user->assignRole('customer');

        return $user;
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function payload(array $overrides = [], bool $withFiles = true): array
    {
        $payload = array_merge([
            'full_name' => 'สมชาย ใจดี',
            'nickname' => 'ชาย',
            'phone' => '081-234-5678',
            'line_id' => 'somchai.hike',
            'birth_date' => '1995-04-12',
            'province' => 'เชียงใหม่',
            'id_card_number' => '1-1037-02071-81-1',
            'positions' => ['leader', 'photographer'],
            'skills' => ['first_aid', 'english'],
            'regions' => ['north', 'south'],
            'availability' => 'weekends',
            'experience_years' => 3,
            'experience' => 'เป็นไกด์เดินป่าดอยอินทนนท์และภูกระดึงมา 3 ปี เคยดูแลกลุ่ม 20 คน',
            'emergency_contact_name' => 'แม่สมศรี',
            'emergency_contact_phone' => '089-111-2222',
            'consent' => '1',
        ], $overrides);

        if ($withFiles) {
            $payload['id_card_image'] = UploadedFile::fake()->image('id.jpg', 800, 500);
            $payload['photo'] = UploadedFile::fake()->image('me.jpg', 600, 800);
        }

        return $payload;
    }

    private function submit(User $user, array $payload)
    {
        return $this->actingAs($user)->post('/api/v1/me/staff-application', $payload, ['Accept' => 'application/json']);
    }

    public function test_customer_submits_an_application_and_the_team_is_told(): void
    {
        $admin = $this->admin();
        $user = $this->customer();

        $this->submit($user, $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.application.status', 'pending')
            ->assertJsonPath('data.application.id_card_masked', 'x-xxxx-xxxxx-81-1')
            ->assertJsonPath('data.can_submit', false)
            ->assertJsonPath('data.block_reason', 'open')
            ->assertJsonMissingPath('data.application.id_card_number')
            ->assertJsonMissingPath('data.application.admin_note');

        $application = StaffApplication::firstOrFail();
        $this->assertSame(self::ID_CARD, $application->id_card_number);
        $this->assertNotSame(self::ID_CARD, $application->getRawOriginal('id_card_number'), 'เลขบัตรต้องเข้ารหัสในฐานข้อมูล');
        $this->assertStringStartsWith('staff-applications/', $application->id_card_image);
        Storage::disk(MediaDisk::slipDisk())->assertExists([$application->id_card_image, $application->photo]);
        $this->assertNotNull($application->consented_at);

        $this->assertTrue(SmartNotification::where('user_id', $admin->id)->where('type', 'staff_application_new')->exists());
    }

    public function test_first_application_needs_both_pictures(): void
    {
        $user = $this->customer();

        $this->submit($user, $this->payload([], withFiles: false))->assertStatus(422);
        $this->assertSame(0, StaffApplication::count());
    }

    public function test_validation_rejects_minors_bad_id_cards_and_missing_consent(): void
    {
        $user = $this->customer();
        $minor = now('Asia/Bangkok')->subYears(17)->toDateString();

        $this->submit($user, $this->payload(['birth_date' => $minor]))->assertJsonValidationErrors('birth_date');
        $this->submit($user, $this->payload(['id_card_number' => '1103702071812']))->assertJsonValidationErrors('id_card_number');
        $this->submit($user, $this->payload(['consent' => '0']))->assertJsonValidationErrors('consent');
        $this->submit($user, $this->payload(['positions' => ['astronaut']]))->assertJsonValidationErrors('positions.0');

        $this->assertSame(0, StaffApplication::count());
        $this->assertSame([], Storage::disk(MediaDisk::slipDisk())->allFiles());
    }

    public function test_one_open_application_at_a_time(): void
    {
        $user = $this->customer();
        $this->submit($user, $this->payload())->assertCreated();

        $this->submit($user, $this->payload())->assertStatus(422);
        $this->assertSame(1, StaffApplication::count());
        $this->assertCount(2, Storage::disk(MediaDisk::slipDisk())->allFiles(), 'ไฟล์ของคำขอที่ถูกปฏิเสธต้องไม่ค้าง');
    }

    public function test_existing_staff_cannot_apply(): void
    {
        $user = $this->customer();
        $user->assignRole('staff');

        $this->actingAs($user)->getJson('/api/v1/me/staff-application')
            ->assertOk()
            ->assertJsonPath('data.is_staff', true)
            ->assertJsonPath('data.can_submit', false);
        $this->submit($user, $this->payload())->assertStatus(422);
    }

    public function test_status_endpoint_prefills_from_the_account_and_lists_options(): void
    {
        $user = $this->customer(['name' => 'สมชาย ใจดี', 'phone' => '0812345678', 'nickname' => 'ชาย']);

        $this->actingAs($user)->getJson('/api/v1/me/staff-application')
            ->assertOk()
            ->assertJsonPath('data.application', null)
            ->assertJsonPath('data.can_submit', true)
            ->assertJsonPath('data.prefill.phone', '0812345678')
            ->assertJsonPath('data.prefill.nickname', 'ชาย')
            ->assertJsonPath('data.options.positions.0.key', 'leader')
            ->assertJsonPath('data.options.min_age', 18);
    }

    public function test_option_labels_follow_the_request_language(): void
    {
        $user = $this->customer();

        $this->actingAs($user)->getJson('/api/v1/me/staff-application', ['X-App-Language' => 'en'])
            ->assertJsonPath('data.options.positions.0.label', 'Trip leader');
    }

    public function test_admin_approves_and_the_account_becomes_staff(): void
    {
        $admin = $this->admin();
        $user = $this->customer(['phone' => null]);
        $this->submit($user, $this->payload())->assertCreated();
        $application = StaffApplication::firstOrFail();

        $this->actingAs($admin)->getJson("/api/v1/admin/staff-applications/{$application->id}")
            ->assertOk()
            ->assertJsonPath('data.id_card_number', self::ID_CARD)
            ->assertJsonPath('data.customer.is_staff', false);

        $this->actingAs($admin)->postJson("/api/v1/admin/staff-applications/{$application->id}/approve", [
            'message' => 'เจองานแรกปลายเดือนครับ',
            'staff_day_rate' => 1200,
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        $user->refresh();
        $this->assertTrue($user->hasRole('staff'));
        $this->assertTrue($user->hasRole('customer'), 'อนุมัติแล้วต้องยังจองทริปในฐานะลูกค้าได้');
        $this->assertSame('081-234-5678', $user->phone);
        $this->assertSame(self::ID_CARD, $user->id_card);
        $this->assertSame('ชาย', $user->nickname);
        $this->assertSame('แม่สมศรี', $user->emergency_contact);
        $this->assertEquals(1200, (float) $user->staff_day_rate);
        $this->assertContains('ปฐมพยาบาล / CPR', $user->staff_skills);

        $this->assertTrue(SmartNotification::where('user_id', $user->id)->where('type', 'staff_application_approved')->exists());
        Mail::assertQueued(StaffApplicationDecisionMail::class, fn ($m) => $m->hasTo('applicant@example.com'));

        // ใบที่พิจารณาแล้วกดซ้ำไม่ได้
        $this->actingAs($admin)->postJson("/api/v1/admin/staff-applications/{$application->id}/reject", ['reason' => 'x'])
            ->assertStatus(422);
    }

    public function test_approving_never_overwrites_what_the_account_already_has(): void
    {
        $admin = $this->admin();
        $user = $this->customer(['phone' => '0999999999', 'nickname' => 'บอย']);
        $this->submit($user, $this->payload())->assertCreated();

        $this->actingAs($admin)->postJson('/api/v1/admin/staff-applications/'.StaffApplication::firstOrFail()->id.'/approve')
            ->assertOk();

        $user->refresh();
        $this->assertSame('0999999999', $user->phone);
        $this->assertSame('บอย', $user->nickname);
    }

    public function test_request_info_lets_the_applicant_edit_and_resubmit_without_new_pictures(): void
    {
        $admin = $this->admin();
        $user = $this->customer();
        $this->submit($user, $this->payload())->assertCreated();
        $application = StaffApplication::firstOrFail();
        $oldIdCard = $application->id_card_image;
        $oldPhoto = $application->photo;

        $this->actingAs($admin)->postJson("/api/v1/admin/staff-applications/{$application->id}/request-info", [
            'message' => 'ขอรูปถ่ายหน้าตรงที่เห็นหน้าชัดกว่านี้',
        ])->assertOk()->assertJsonPath('data.status', 'needs_info');
        $this->assertTrue(SmartNotification::where('user_id', $user->id)->where('type', 'staff_application_info_needed')->exists());

        $this->actingAs($user)->getJson('/api/v1/me/staff-application')
            ->assertJsonPath('data.can_submit', true)
            ->assertJsonPath('data.application.review_message', 'ขอรูปถ่ายหน้าตรงที่เห็นหน้าชัดกว่านี้');

        $payload = $this->payload(['experience_years' => 4], withFiles: false);
        $payload['photo'] = UploadedFile::fake()->image('new.jpg', 600, 800);
        $this->submit($user, $payload)->assertCreated()->assertJsonPath('data.application.status', 'pending');

        $application->refresh();
        $this->assertSame(1, StaffApplication::count(), 'แก้ใบเดิม ไม่ใช่สร้างใบใหม่');
        $this->assertSame(4, $application->experience_years);
        $this->assertSame($oldIdCard, $application->id_card_image);
        $this->assertNotSame($oldPhoto, $application->photo);
        Storage::disk(MediaDisk::slipDisk())->assertMissing($oldPhoto);
        Storage::disk(MediaDisk::slipDisk())->assertExists([$oldIdCard, $application->photo]);
    }

    public function test_rejection_wipes_identity_data_and_blocks_reapplying_for_30_days(): void
    {
        $admin = $this->admin();
        $user = $this->customer();
        $this->submit($user, $this->payload())->assertCreated();
        $application = StaffApplication::firstOrFail();
        $files = [$application->id_card_image, $application->photo];

        $this->actingAs($admin)->postJson("/api/v1/admin/staff-applications/{$application->id}/reject", [
            'reason' => 'ตอนนี้ทีมภาคเหนือเต็มแล้ว',
        ])->assertOk();

        $application->refresh();
        $this->assertSame('rejected', $application->status);
        $this->assertNull($application->id_card_number);
        $this->assertNull($application->id_card_image);
        Storage::disk(MediaDisk::slipDisk())->assertMissing($files);
        $this->assertFalse($user->fresh()->hasRole('staff'));
        $this->assertTrue(SmartNotification::where('user_id', $user->id)->where('type', 'staff_application_rejected')->exists());

        $this->actingAs($user)->getJson('/api/v1/me/staff-application')
            ->assertJsonPath('data.block_reason', 'wait')
            ->assertJsonPath('data.can_submit', false);
        $this->submit($user, $this->payload())->assertStatus(422);

        $this->travel(StaffApplication::REAPPLY_AFTER_DAYS + 1)->days();
        $this->submit($user, $this->payload())->assertCreated();
        $this->assertSame(2, StaffApplication::count());
    }

    public function test_applicant_can_withdraw_while_waiting(): void
    {
        $user = $this->customer();
        $this->submit($user, $this->payload())->assertCreated();

        $this->actingAs($user)->postJson('/api/v1/me/staff-application/withdraw')
            ->assertOk()
            ->assertJsonPath('data.application.status', 'withdrawn')
            ->assertJsonPath('data.can_submit', true);

        $this->assertSame([], Storage::disk(MediaDisk::slipDisk())->allFiles());
        $this->assertNull(StaffApplication::firstOrFail()->id_card_number);
    }

    public function test_admin_list_puts_pending_first_and_counts_by_status(): void
    {
        $admin = $this->admin();
        $first = $this->customer(['email' => 'a@example.com']);
        $second = $this->customer(['email' => 'b@example.com']);
        $this->submit($first, $this->payload(['full_name' => 'คนแรก']))->assertCreated();
        $this->submit($second, $this->payload(['full_name' => 'คนที่สอง', 'positions' => ['driver']]))->assertCreated();
        $this->actingAs($admin)->postJson('/api/v1/admin/staff-applications/'.StaffApplication::where('full_name', 'คนแรก')->value('id').'/reject', ['reason' => 'ไม่ตรง'])->assertOk();

        $this->actingAs($admin)->getJson('/api/v1/admin/staff-applications')
            ->assertOk()
            ->assertJsonPath('data.0.full_name', 'คนที่สอง')
            ->assertJsonPath('meta.counts.pending', 1)
            ->assertJsonPath('meta.counts.rejected', 1);

        $this->actingAs($admin)->getJson('/api/v1/admin/staff-applications?position=driver')
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)->getJson('/api/v1/admin/staff-applications/summary')
            ->assertJsonPath('data.pending', 1);
    }

    public function test_customers_cannot_reach_the_admin_endpoints(): void
    {
        $user = $this->customer();

        $this->actingAs($user)->getJson('/api/v1/admin/staff-applications')->assertForbidden();
    }

    public function test_decision_mail_renders_in_english_without_thai_scaffolding(): void
    {
        $user = $this->customer();
        $this->submit($user, $this->payload())->assertCreated();
        $application = StaffApplication::firstOrFail();
        $application->update(['status' => 'needs_info', 'review_message' => 'Please send a clearer photo']);

        $html = (new StaffApplicationDecisionMail($application))->locale('en')->render();
        $text = strip_tags(preg_replace('#<style\b.*?</style>#s', '', html_entity_decode($html)));
        $text = str_replace('สมชาย ใจดี', '', $text);

        $this->assertDoesNotMatchRegularExpression('/[\x{0E01}-\x{0E3A}\x{0E40}-\x{0E5B}]/u', $text);
        $this->assertStringContainsString('/en/join-team', $html);
    }
}
