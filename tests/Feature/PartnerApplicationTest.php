<?php

namespace Tests\Feature;

use App\Models\Partner;
use App\Models\PartnerApplication;
use App\Models\SmartNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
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
        ], $overrides);
    }

    private function apply(User $user, array $overrides = [])
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/partner-application', $this->form($overrides));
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
}
