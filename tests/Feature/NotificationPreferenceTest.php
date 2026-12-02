<?php

namespace Tests\Feature;

use App\Models\FcmToken;
use App\Models\SmartNotification;
use App\Models\User;
use App\Services\FcmService;
use App\Services\NotificationPreferenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * บัญชี → การแจ้งเตือน: ปิดหมวดแล้วเซิร์ฟเวอร์ต้องงด push จริง (เดิมแอปเก็บค่าไว้แค่ในเครื่อง
 * เซิร์ฟเวอร์ไม่รู้ ลูกค้าปิดแล้วยังโดนแจ้งเตือนอยู่)
 */
class NotificationPreferenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.fcm.project_id' => 'demo-project']);
        Cache::put('fcm_access_token', 'test-token', 60);
        Http::fake(['*' => Http::response(['name' => 'projects/demo/messages/1'])]);
    }

    private function userWithToken(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        FcmToken::create([
            'user_id' => $user->id,
            'token' => 'tok-'.$user->id,
            'platform' => 'android',
            'is_active' => true,
        ]);

        return $user;
    }

    private function pushesTo(User $user): int
    {
        return Http::recorded(fn (Request $request) => str_contains($request->body(), '"tok-'.$user->id.'"'))->count();
    }

    public function test_preferences_default_to_everything_on(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/v1/me/notification-preferences')
            ->assertOk()
            ->assertJsonPath('data.customized', false)
            ->assertJsonPath('data.preferences', [
                'booking' => true,
                'payment' => true,
                'promotion' => true,
                'reminder' => true,
                'tracking' => true,
            ]);
    }

    public function test_updating_saves_categories_and_promotion_drives_the_marketing_opt_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/v1/me/notification-preferences', [
            'reminder' => false,
            'promotion' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.customized', true)
            ->assertJsonPath('data.preferences.reminder', false)
            ->assertJsonPath('data.preferences.promotion', false)
            ->assertJsonPath('data.preferences.booking', true);

        $user->refresh();
        $this->assertFalse($user->marketing_push_enabled);
        $this->assertSame(['reminder' => false], $user->notification_preferences);

        // เปิดกลับได้ และหมวดที่ไม่ส่งมาไม่ถูกแตะ
        $this->actingAs($user)->putJson('/api/v1/me/notification-preferences', ['promotion' => true])
            ->assertOk()
            ->assertJsonPath('data.preferences.promotion', true)
            ->assertJsonPath('data.preferences.reminder', false);
    }

    public function test_rejects_non_boolean_values(): void
    {
        $this->actingAs(User::factory()->create())
            ->putJson('/api/v1/me/notification-preferences', ['booking' => 'nope'])
            ->assertUnprocessable();
    }

    public function test_muted_category_keeps_the_inbox_row_but_sends_no_push(): void
    {
        $muted = $this->userWithToken(['notification_preferences' => ['reminder' => false]]);
        $other = $this->userWithToken();

        SmartNotification::send($muted->id, 'trip_reminder', 'พรุ่งนี้เดินทาง', 'เตรียมตัวให้พร้อม');
        SmartNotification::send($other->id, 'trip_reminder', 'พรุ่งนี้เดินทาง', 'เตรียมตัวให้พร้อม');

        $this->assertDatabaseHas('smart_notifications', ['user_id' => $muted->id, 'type' => 'trip_reminder']);
        $this->assertSame(0, $this->pushesTo($muted));
        $this->assertSame(1, $this->pushesTo($other));
    }

    public function test_muting_one_category_does_not_mute_another(): void
    {
        $user = $this->userWithToken(['notification_preferences' => ['reminder' => false]]);

        SmartNotification::send($user->id, 'payment_confirmed', 'ชำระเงินสำเร็จ', 'ขอบคุณครับ');

        $this->assertSame(1, $this->pushesTo($user));
    }

    public function test_critical_types_are_always_sent_even_with_every_category_off(): void
    {
        $user = $this->userWithToken([
            'notification_preferences' => ['booking' => false, 'payment' => false, 'reminder' => false, 'tracking' => false],
            'marketing_push_enabled' => false,
        ]);

        foreach (['schedule_cancelled', 'booking_refunded', 'installment_overdue', 'slip_rejected', 'waitlist_offered', 'pickup_arrived', 'sos_alert'] as $type) {
            $this->assertNull(NotificationPreferenceService::categoryOf($type), $type);
            SmartNotification::send($user->id, $type, 'แจ้งเตือน', 'ข้อความ');
        }

        $this->assertSame(7, $this->pushesTo($user));
    }

    public function test_batch_send_skips_only_the_users_who_muted_the_category(): void
    {
        $muted = $this->userWithToken(['marketing_push_enabled' => false]);
        $open = $this->userWithToken();

        SmartNotification::sendMany([$muted->id, $open->id], 'flash_sale', 'ลดราคา', 'รีบจองเลย');

        $this->assertSame(2, SmartNotification::where('type', 'flash_sale')->count());
        $this->assertSame(0, $this->pushesTo($muted));
        $this->assertSame(1, $this->pushesTo($open));
    }

    public function test_direct_pushes_honour_the_category_of_their_type(): void
    {
        $user = $this->userWithToken(['notification_preferences' => ['reminder' => false]]);
        $fcm = app(FcmService::class);

        $fcm->sendToUser($user->id, 'เตรียมของ', 'เช็กของ', ['type' => 'trip_checklist']);
        $this->assertSame(0, $this->pushesTo($user));

        // แชทไม่อยู่ในหมวดใด — ใช้ระดับการแจ้งเตือนของห้องเอง
        $fcm->sendToUser($user->id, 'ข้อความใหม่', 'สวัสดี', ['type' => 'chat_message']);
        $this->assertSame(1, $this->pushesTo($user));
    }
}
