<?php

namespace Tests\Feature;

use App\Mail\WelcomeRegistrationMail;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\ChatPushTranslator;
use App\Support\AppLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ภาษาจีนตัวย่อฝั่งเซิร์ฟเวอร์ (lang/zh.json) — ข้อความ API, push/แจ้งเตือน/LINE, อีเมล,
 * SMS และหน้าลิงก์ ถึงลูกค้าที่ users.locale = zh (เลือกจากหน้าเว็บ /zh)
 */
class ChineseServerLocaleTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, int> จำนวนครั้งที่เรียก Claude ต่อภาษา */
    private array $calls = ['en' => 0, 'zh' => 0];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => 'test-key']);

        Http::fake(['api.anthropic.com/*' => function (HttpRequest $request) {
            $zh = str_contains((string) json_encode($request->data()['system'] ?? '', JSON_UNESCAPED_UNICODE), '简体中文');
            $this->calls[$zh ? 'zh' : 'en']++;
            $content = $request->data()['messages'][0]['content'];
            $payload = json_decode(substr($content, strpos($content, '{"segments"')), true);
            $words = $zh
                ? [['ทริปดอยหลวง', 'ออกเดินทาง', 'พรุ่งนี้'], ['銮山行程', '出发', '明天']]
                : [['ทริปดอยหลวง', 'ออกเดินทาง', 'พรุ่งนี้'], ['Doi Luang trip', 'departs', 'tomorrow']];
            $translations = array_map(fn (array $segment) => [
                'id' => $segment['id'],
                'text' => str_replace($words[0], $words[1], $segment['text']),
            ], $payload['segments']);

            return Http::response([
                'content' => [['type' => 'text', 'text' => json_encode(['translations' => $translations])]],
                'stop_reason' => 'end_turn',
            ]);
        }, '*' => Http::response([], 200)]);
    }

    public function test_the_chinese_header_is_accepted_and_remembered(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/auth/me', [AppLocale::HEADER => 'zh-CN'])
            ->assertOk();

        $this->assertSame('zh', $user->fresh()->locale);
        $this->assertSame('zh', AppLocale::forUser($user->fresh()));
    }

    public function test_chinese_customers_get_notifications_in_chinese(): void
    {
        $user = User::factory()->create(['locale' => 'zh']);

        SmartNotification::send($user->id, 'trip_reminder', 'ทริปดอยหลวง', 'ออกเดินทาง พรุ่งนี้ 06:30');

        $row = SmartNotification::where('user_id', $user->id)->sole();
        $this->assertSame('銮山行程', $row->title);
        $this->assertSame('出发 明天 06:30', $row->body);
        $this->assertSame(['en' => 0, 'zh' => 1], $this->calls);
    }

    public function test_static_texts_use_zh_json_without_calling_the_model(): void
    {
        $user = User::factory()->create(['locale' => 'zh']);

        SmartNotification::send($user->id, 'booking_status', 'คืนเงินแล้ว', 'รอดำเนินการ');

        $row = SmartNotification::where('user_id', $user->id)->sole();
        $this->assertSame(__('คืนเงินแล้ว', [], 'zh'), $row->title);
        $this->assertSame(__('รอดำเนินการ', [], 'zh'), $row->body);
        $this->assertNotSame('คืนเงินแล้ว', $row->title);
        $this->assertSame(['en' => 0, 'zh' => 0], $this->calls);
    }

    public function test_a_broadcast_is_translated_once_per_language(): void
    {
        $thai = User::factory()->create();
        $english = User::factory()->count(2)->create(['locale' => 'en']);
        $chinese = User::factory()->count(2)->create(['locale' => 'zh']);

        SmartNotification::sendMany(
            [$thai->id, ...$english->modelKeys(), ...$chinese->modelKeys()],
            'broadcast',
            'ทริปดอยหลวง',
            'ออกเดินทาง พรุ่งนี้',
        );

        $this->assertSame(['en' => 1, 'zh' => 1], $this->calls);
        $this->assertSame('ทริปดอยหลวง', SmartNotification::where('user_id', $thai->id)->value('title'));
        $this->assertSame(['Doi Luang trip'], SmartNotification::whereIn('user_id', $english->modelKeys())->pluck('title')->unique()->values()->all());
        $this->assertSame(['銮山行程'], SmartNotification::whereIn('user_id', $chinese->modelKeys())->pluck('title')->unique()->values()->all());
    }

    public function test_dates_are_written_the_chinese_way(): void
    {
        App::setLocale('zh');

        $this->assertSame('2026年7月25日', AppLocale::fullDate(Carbon::parse('2026-07-25')));
        $this->assertSame('2026年7月25日 14:30', AppLocale::shortDateTime(Carbon::parse('2026-07-25 14:30')));
        $this->assertSame('2026年7月12日 – 14日', AppLocale::dateRange(Carbon::parse('2026-07-12'), Carbon::parse('2026-07-14')));
        $this->assertSame('2026年7月30日 – 8月2日', AppLocale::dateRange(Carbon::parse('2026-07-30'), Carbon::parse('2026-08-02')));
        $this->assertSame('2026年12月30日 – 2027年1月2日', AppLocale::dateRange(Carbon::parse('2026-12-30'), Carbon::parse('2027-01-02')));
        $this->assertTrue(AppLocale::isForeign());
        $this->assertSame('zh-Hans', AppLocale::htmlLang());

        $schedule = new TripSchedule([
            'departure_date' => '2026-06-12',
            'departs_at' => '2026-06-11 23:30:00',
        ]);
        $this->assertSame('2026年6月11日 23:30', $schedule->departureLabel());
    }

    public function test_server_messages_come_from_zh_json(): void
    {
        App::setLocale('zh');

        $this->assertSame(__('อีก :days วัน', ['days' => 3], 'zh'), __('อีก :days วัน', ['days' => 3]));
        $this->assertStringContainsString('3', __('อีก :days วัน', ['days' => 3]));
        $this->assertDoesNotMatchRegularExpression('/[ก-๛]/u', __('อีก :days วัน', ['days' => 3]));
    }

    public function test_emails_to_chinese_customers_are_in_chinese(): void
    {
        $user = User::factory()->create(['locale' => 'zh']);

        $html = (new WelcomeRegistrationMail($user, 'https://example.com/verify'))->locale('zh')->render();

        $this->assertStringContainsString(e(__('ยินดีต้อนรับสู่ลุยเลเขา', [], 'zh')), $html);
        $this->assertStringNotContainsString('ยินดีต้อนรับสู่ลุยเลเขา', $html);
        // ท้ายอีเมลใช้ชื่อแบรนด์ภาษาอังกฤษ ไม่ใช่ชื่อบริษัทภาษาไทย
        $this->assertStringContainsString('Luilaykhao', $html);
    }

    public function test_chat_push_wording_uses_chinese(): void
    {
        $text = app(ChatPushTranslator::class)->inLanguage('zh', fn () => __('พรุ่งนี้'));

        $this->assertSame(__('พรุ่งนี้', [], 'zh'), $text);
        $this->assertSame('th', App::getLocale());
    }

    public function test_link_pages_open_in_the_owners_chinese(): void
    {
        $user = User::factory()->create(['locale' => 'zh']);
        $trip = Trip::create([
            'title' => 'Deposit Trip', 'slug' => 'deposit-trip-'.uniqid(), 'type' => 'trekking',
            'location' => 'Khao Yai', 'difficulty' => 'easy', 'duration_days' => 2,
            'max_participants' => 10, 'price_per_person' => 3000, 'status' => 'active',
        ]);
        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now()->addMonths(2)->toDateString(),
            'return_date' => now()->addMonths(2)->addDay()->toDateString(),
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
        ]);
        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(), 'user_id' => $user->id, 'schedule_id' => $schedule->id,
            'qr_code' => Booking::generateQrCode(), 'status' => 'confirmed', 'total_amount' => 3000,
            'paid_amount' => 1000, 'payment_type' => 'deposit', 'deposit_amount' => 1000,
            'balance_amount' => 2000, 'balance_due_at' => now()->addMonth()->toDateString(),
        ]);
        BookingPassenger::create(['booking_id' => $booking->id, 'name' => 'Passenger', 'phone' => '0812345678']);

        $this->get('/pay/'.$booking->ensurePaymentToken())
            ->assertOk()
            ->assertSee('<html lang="zh-Hans"', false)
            ->assertSee(__('ยืนยันการชำระยอดส่วนที่เหลือ', [], 'zh'))
            ->assertDontSee('ยืนยันการชำระยอดส่วนที่เหลือ')
            // ปุ่มภาษาพาไปอีกสองภาษา
            ->assertSee('ภาษาไทย')
            ->assertSee('English');
    }
}
