<?php

namespace Tests\Feature;

use App\Jobs\SendBroadcastNotificationJob;
use App\Models\Category;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * หน้า /admin/trips/create: สวิตช์ "แจ้งเตือนลูกค้าว่ามีทริปใหม่" (notify_customers)
 * และปุ่ม "แจ้งลูกค้าตอนนี้" สำหรับทริปที่บันทึกแบบเงียบไว้
 */
class AdminTripNewTripNoticeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Category::create(['name' => 'เดินป่า', 'slug' => 'trekking', 'order' => 0]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::findOrCreate('admin'));
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'ดอยหลวงเชียงดาว',
            'type' => 'trekking',
            'location' => 'เชียงใหม่',
            'region' => 'north',
            'difficulty' => 'medium',
            'duration_days' => 2,
            'max_participants' => 12,
            'price_per_person' => 2990,
            'status' => 'active',
        ], $overrides);
    }

    public function test_creating_an_active_trip_announces_it_by_default(): void
    {
        Queue::fake();

        $res = $this->actingAs($this->admin)->postJson('/api/v1/admin/trips', $this->payload())
            ->assertCreated();

        Queue::assertPushed(SendBroadcastNotificationJob::class, 1);
        $this->assertTrue($res->json('meta.new_trip_announcement.announced'));
    }

    public function test_creating_with_notify_off_stays_silent_and_can_announce_later(): void
    {
        Queue::fake();

        $id = $this->actingAs($this->admin)
            ->postJson('/api/v1/admin/trips', $this->payload(['notify_customers' => false]))
            ->assertCreated()
            ->assertJsonPath('meta.new_trip_announcement.announced', false)
            ->json('data.id');

        Queue::assertNotPushed(SendBroadcastNotificationJob::class);
        $this->getJson("/api/v1/admin/trips/{$id}")
            ->assertOk()
            ->assertJsonPath('meta.new_trip_announcement.announced', false);

        // ประกาศทีหลัง — ครั้งเดียว
        $this->postJson("/api/v1/admin/trips/{$id}/announce")
            ->assertOk()
            ->assertJsonPath('data.new_trip_announcement.announced', true);
        Queue::assertPushed(SendBroadcastNotificationJob::class, 1);

        $this->postJson("/api/v1/admin/trips/{$id}/announce")->assertStatus(422);
        Queue::assertPushed(SendBroadcastNotificationJob::class, 1);
    }

    public function test_publishing_a_closed_trip_respects_the_switch(): void
    {
        Queue::fake();

        $trip = Trip::create($this->payload(['status' => 'inactive', 'slug' => 'doi-luang-x1']));

        $this->actingAs($this->admin)
            ->putJson("/api/v1/admin/trips/{$trip->id}", $this->payload(['notify_customers' => false]))
            ->assertOk();
        $this->assertSame('active', $trip->fresh()->status);
        Queue::assertNotPushed(SendBroadcastNotificationJob::class);

        // ปิดแล้วเปิดใหม่โดยไม่ส่งสวิตช์ = ประกาศตามปกติ
        $this->putJson("/api/v1/admin/trips/{$trip->id}", $this->payload(['status' => 'inactive']))->assertOk();
        $this->putJson("/api/v1/admin/trips/{$trip->id}", $this->payload())->assertOk();
        Queue::assertPushed(SendBroadcastNotificationJob::class, 1);
    }

    public function test_a_closed_trip_cannot_be_announced(): void
    {
        Queue::fake();
        $trip = Trip::create($this->payload(['status' => 'inactive', 'slug' => 'doi-luang-x2']));

        $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/trips/{$trip->id}/announce")
            ->assertStatus(422);
        Queue::assertNotPushed(SendBroadcastNotificationJob::class);
    }
}
