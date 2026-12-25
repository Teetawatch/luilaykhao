<?php

namespace Tests\Feature;

use App\Models\FcmToken;
use App\Models\ScheduleAnnouncement;
use App\Services\FcmService;
use App\Services\TripActivityCard;
use App\Services\TripActivityService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\TripActivityFixtures;
use Tests\TestCase;

/** ช่องใหม่ของการ์ดไปถึงเครื่องครบ ทันเวลา และไม่เกินขนาดที่ APNs/FCM รับ */
class TripActivityCardPushTest extends TestCase
{
    use RefreshDatabase;
    use TripActivityFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTripActivity('Mo Chit');

        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($key, $exported);
        config([
            'services.apns.key_id' => 'KEY123', 'services.apns.team_id' => 'TEAM456',
            'services.apns.bundle_id' => 'com.luilaykhao.app',
            'services.apns.key_content' => $exported, 'services.apns.production' => true,
        ]);
        Http::fake(['api.push.apple.com/*' => Http::response('', 200)]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_update_and_end_carry_the_same_keys(): void
    {
        $this->card($this->owner);
        $this->sync();
        app(TripActivityService::class)->end($this->freshBooking());

        [$update, $end] = $this->contentStates()->all();

        $this->assertSame(array_keys($update), array_keys($end));
        $this->assertCount(31, $update);
        $this->assertSame('รถมารับ', $update['caption']);
        $this->assertSame('20:00 น.', $update['title']);
        $this->assertSame('2026-09-05T13:00:00+00:00', $update['countdownTo']);
        $this->assertSame(['เตรียมตัว', 'รถกำลังมา', 'รถถึง', 'ขึ้นรถ'], $update['stepLabels']);
        $this->assertSame([4, 0], [$update['stepTotal'], $update['stepIndex']]);
        $this->assertSame(['ที่นั่ง A1', 'QR ขึ้นรถ', 'นาที'], [$update['seatLabel'], $update['passLabel'], $update['minuteUnit']]);
        $this->assertSame(['Mo Chit', '20:00'], [$update['place'], $update['shortText']]);

        // การ์ดที่ปิดแล้วไม่เหลือปุ่ม นาฬิกา หรือขั้นค้างอยู่
        foreach (['caption', 'title', 'note', 'place', 'countdownTo', 'stepLabels', 'stepTotal', 'stepIndex', 'seatLabel', 'passLabel', 'minuteUnit', 'shortText'] as $key) {
            $this->assertNull($end[$key], $key);
        }
    }

    public function test_a_new_field_is_pushed_at_once(): void
    {
        $this->card($this->owner);
        $this->sync();
        $this->point->update(['meeting_spot' => 'Gate 3']);
        $this->sync();

        $this->assertCount(2, $this->contentStates());
        $this->assertStringContainsString('Gate 3', $this->contentStates()->last()['note']);
    }

    public function test_nothing_changed_is_not_pushed(): void
    {
        $this->card($this->owner);
        $this->sync();
        $this->travelToThai('2026-09-05 18:01');
        $this->sync();

        $this->assertCount(1, $this->contentStates());
    }

    public function test_the_card_goes_stale_when_its_countdown_runs_out(): void
    {
        // iOS วาดการ์ดใหม่เองตอนถึง stale-date — ไม่งั้นนาฬิกาค้าง 0:00 จนกว่า push ถัดไปจะมา
        $this->card($this->owner);
        FcmToken::create([
            'user_id' => $this->friend->id, 'token' => 'ios-friend', 'platform' => 'ios', 'is_active' => true,
            'live_activity_start_token' => str_repeat('ab', 80),
        ]);
        $stale = fn () => Http::recorded()->map(fn ($pair) => $pair[0]['aps']['stale-date'])->all();

        $this->sync();
        $this->assertSame([now()->addMinutes(30)->timestamp], $stale());

        $this->travelToThai('2026-09-05 19:45');
        $this->point->update(['meeting_spot' => 'Gate 3']);
        app(TripActivityService::class)->pushToStart($this->freshBooking());
        $this->sync();

        $pickup = Carbon::parse('2026-09-05 20:00', 'Asia/Bangkok')->timestamp;
        $this->assertSame([$pickup, $pickup], array_slice($stale(), 1));
    }

    public function test_the_longest_card_fits_in_4kb(): void
    {
        $long = fn (int $length) => mb_substr(str_repeat('ผาหมอกดอยหลวงเชียงดาว', 20), 0, $length);
        $photo = fn (string $name) => 'https://media.example.com/'.str_pad($name, 170, 'x').'.jpg';

        // ยาวเท่าที่คอลัมน์ในฐานข้อมูลรับได้ — แอดมินและสตาฟพิมพ์ได้ถึงตรงนี้จริง
        $this->trip->update(['title' => $long(255)]);
        $this->point->update([
            'pickup_location' => $long(255), 'meeting_spot' => $long(255), 'arrival_note' => $long(255),
        ]);
        $this->vehicle([
            'license_plate' => '9กข 4835 กรุงเทพมหานคร', 'color' => 'บรอนซ์เงิน', 'model' => 'Toyota Commuter VIP',
            'cutout_image' => $photo('van'),
        ]);
        $this->card($this->owner);
        // เครื่องของเพื่อนยังไม่มีการ์ด — push ที่เปิดการ์ดให้เองแบกชื่อทริปไปด้วยอีกก้อน
        FcmToken::create([
            'user_id' => $this->friend->id, 'token' => 'ios-friend', 'platform' => 'ios', 'is_active' => true,
            'live_activity_start_token' => str_repeat('ab', 80),
        ]);

        app(TripActivityService::class)->pushToStart($this->freshBooking());

        // เตรียมตัว → รถถึงแล้ว (มีป้ายทะเบียน นาฬิกา และแจ้งเตือน) → ประกาศยาว
        $this->sync();
        $this->point->update(['arrived_at' => now()]);
        $this->sync();
        $this->point->update(['arrived_at' => null]);
        ScheduleAnnouncement::create([
            'schedule_id' => $this->schedule->id, 'user_id' => $this->owner->id,
            'title' => $long(200), 'body' => $long(400),
        ]);
        $this->sync();

        $this->assertEqualsCanonicalizing(
            ['preparing', 'preparing', 'arrived', 'announcement'],
            $this->contentStates()->pluck('stage')->all(),
        );
        $this->assertCount(1, Http::recorded(fn ($request) => $request['aps']['event'] === 'start'));
        Http::recorded()->each(fn ($pair) => $this->assertLessThan(4096, strlen($pair[0]->body())));
    }

    public function test_only_the_push_is_shortened(): void
    {
        $note = mb_substr(str_repeat('จอดหลังปั๊มฝั่งขาออก', 20), 0, 255);
        $this->point->update(['arrived_at' => now(), 'arrival_note' => $note]);
        $this->card($this->owner);
        $this->sync();

        $pushed = $this->contentStates()->last()['detail'];
        $inApp = app(TripActivityService::class)->stateFor($this->freshBooking(), $this->owner->id)['detail'];

        $this->assertStringEndsWith('...', $pushed);
        $this->assertStringContainsString($note, $inApp);
    }

    public function test_android_payload_leaves_the_new_fields_out(): void
    {
        FcmToken::create([
            'user_id' => $this->owner->id, 'token' => 'android-token', 'platform' => 'android', 'is_active' => true,
        ]);
        $sent = [];
        $this->mock(FcmService::class, function ($mock) use (&$sent) {
            $mock->shouldReceive('sendDataToUser')->andReturnUsing(function ($userId, $data) use (&$sent) {
                $sent[] = json_decode($data['state'], true);
            });
        });

        $this->sync();

        $this->assertCount(1, $sent);
        $this->assertSame('รถมารับเวลา 20:00 น.', $sent[0]['headline']);
        $this->assertSame([], array_intersect(array_keys(TripActivityCard::EMPTY), array_keys($sent[0])));
    }

    public function test_the_longest_android_payload_fits_in_4kb(): void
    {
        $long = mb_substr(str_repeat('ผาหมอกดอยหลวงเชียงดาว', 20), 0, 255);
        $this->trip->update(['title' => $long]);
        $this->point->update([
            'pickup_location' => $long, 'meeting_spot' => $long, 'arrival_note' => $long, 'arrived_at' => now(),
        ]);
        $this->vehicle([
            'license_plate' => '9กข 4835 กรุงเทพมหานคร', 'color' => 'บรอนซ์เงิน', 'model' => 'Toyota Commuter VIP',
            'cutout_image' => 'https://media.example.com/'.str_repeat('x', 170).'.jpg',
        ]);
        FcmToken::create([
            'user_id' => $this->owner->id, 'token' => 'android-token', 'platform' => 'android', 'is_active' => true,
        ]);
        $sizes = [];
        $this->mock(FcmService::class, function ($mock) use (&$sizes) {
            $mock->shouldReceive('sendDataToUser')->andReturnUsing(function ($userId, $data) use (&$sizes) {
                $sizes[] = strlen(implode('', array_keys($data)).implode('', $data));
            });
        });

        $this->sync();

        $this->assertCount(1, $sizes);
        $this->assertLessThan(4096, $sizes[0]);
    }

    public function test_a_round_loads_every_viewer_language_at_once(): void
    {
        foreach ([$this->owner, $this->friend] as $user) {
            $this->card($user, "card-{$user->id}");
        }

        DB::enableQueryLog();
        app(TripActivityService::class)->syncSchedule($this->schedule->fresh());

        $this->assertCount(1, array_filter(
            DB::getQueryLog(),
            fn (array $query) => str_contains($query['query'], '"locale"'),
        ));
        $this->assertCount(2, $this->contentStates());
    }

    private function sync(): void
    {
        app(TripActivityService::class)->syncSchedule($this->schedule->fresh());
    }

    /** @return Collection<int, array<string, mixed>> */
    private function contentStates(): Collection
    {
        return Http::recorded()->map(fn ($pair) => $pair[0]['aps']['content-state'])->values();
    }
}
