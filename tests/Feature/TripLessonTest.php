<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\TripLesson;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** สมุดบทเรียนของทริป — แอดมินใส่ไว้ ทีมสตาฟทุกรอบเห็นในบรีฟ */
class TripLessonTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->userWithRole('admin');
        $this->trip = Trip::create([
            'title' => 'ดอยหลวงเชียงดาว', 'slug' => 'lesson-trip', 'type' => 'trekking',
            'location' => 'เชียงใหม่', 'difficulty' => 'medium', 'duration_days' => 2,
            'max_participants' => 15, 'price_per_person' => 3000, 'status' => 'active',
        ]);
    }

    private function userWithRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function lesson(array $attributes = []): TripLesson
    {
        return TripLesson::create(array_merge([
            'trip_id' => $this->trip->id, 'category' => 'route',
            'body' => 'ห้องน้ำจุดพัก 2 ปิด', 'last_confirmed_at' => now(),
        ], $attributes));
    }

    private function add(array $data)
    {
        return $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/trips/{$this->trip->id}/lessons", $data);
    }

    public function test_brief_lessons_put_pinned_first_then_latest_confirmed_and_stop_at_five(): void
    {
        $old = $this->lesson(['is_pinned' => true, 'last_confirmed_at' => now()->subYear()]);
        $hidden = $this->lesson(['is_hidden' => true]);
        $rest = collect(range(1, 6))->map(fn ($d) => $this->lesson(['last_confirmed_at' => now()->subDays($d)]));

        $ids = TripLesson::forBrief($this->trip->id)->pluck('id')->all();

        $this->assertSame([$old->id, ...$rest->take(4)->pluck('id')], $ids);
        $this->assertNotContains($hidden->id, $ids);
    }

    public function test_brief_lessons_never_come_from_another_trip(): void
    {
        $other = $this->trip->replicate()->fill(['slug' => 'other-trip']);
        $other->save();
        $this->lesson(['trip_id' => $other->id]);

        $this->assertCount(0, TripLesson::forBrief($this->trip->id));
    }

    public function test_admin_adds_a_lesson(): void
    {
        // 27 ธ.ค. 20:00 UTC = 28 ธ.ค. 03:00 เวลาไทย
        $this->travelTo('2026-12-27 20:00:00');

        $this->add(['category' => 'stay', 'body' => 'ที่พักเก็บมัดจำกุญแจ 200 บาท'])
            ->assertCreated()
            ->assertJsonPath('data.category', 'stay')
            ->assertJsonPath('data.is_pinned', false)
            ->assertJsonPath('data.is_hidden', false)
            ->assertJsonPath('data.confirmed_on', '2026-12-28')
            ->assertJsonPath('data.created_by_name', $this->admin->name);

        $this->assertTrue(TripLesson::sole()->last_confirmed_at->equalTo(now()));
    }

    public function test_admin_list_includes_hidden_lessons(): void
    {
        $this->lesson(['is_hidden' => true]);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/admin/trips/{$this->trip->id}/lessons")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_hidden', true);
    }

    public function test_body_over_200_characters_is_refused(): void
    {
        $this->add(['category' => 'route', 'body' => str_repeat('ก', 201)])->assertUnprocessable();
        $this->add(['category' => 'route', 'body' => str_repeat('ก', 200)])->assertCreated();
    }

    public function test_unknown_category_is_refused(): void
    {
        $this->add(['category' => 'weather', 'body' => 'ฝนตก'])->assertUnprocessable();
    }

    public function test_pinning_keeps_the_confirmed_date_but_editing_the_text_renews_it(): void
    {
        $this->travelTo('2026-12-27 05:00:00');
        $confirmed = now()->subMonth();
        $lesson = $this->lesson(['last_confirmed_at' => $confirmed]);
        $url = "/api/v1/admin/trip-lessons/{$lesson->id}";

        $this->actingAs($this->admin)->putJson($url, ['is_pinned' => true])->assertOk();
        // หน้าแอดมินส่งข้อความเดิมกลับมาด้วยได้ ไม่นับว่ายืนยันใหม่
        $this->actingAs($this->admin)->putJson($url, ['body' => $lesson->body, 'is_hidden' => true])->assertOk();
        $this->assertTrue($lesson->refresh()->is_pinned);
        $this->assertTrue($lesson->is_hidden);
        $this->assertTrue($lesson->last_confirmed_at->equalTo($confirmed));

        $this->actingAs($this->admin)->putJson($url, ['body' => 'ห้องน้ำจุดพัก 2 เปิดแล้ว'])->assertOk();
        $this->assertTrue($lesson->refresh()->last_confirmed_at->equalTo(now()));
    }

    public function test_staff_and_customers_cannot_open_admin_lessons(): void
    {
        foreach ([$this->userWithRole('staff'), User::factory()->create()] as $user) {
            $this->actingAs($user)
                ->getJson("/api/v1/admin/trips/{$this->trip->id}/lessons")
                ->assertForbidden();
        }
    }
}
