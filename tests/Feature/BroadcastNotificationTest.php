<?php

namespace Tests\Feature;

use App\Jobs\SendBroadcastNotificationChunkJob;
use App\Jobs\SendBroadcastNotificationJob;
use App\Models\BroadcastDispatch;
use App\Models\FcmToken;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\BroadcastNotificationService;
use App\Services\FcmService;
use App\Services\MarketingPushCap;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class BroadcastNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function makeTrip(string $status = 'active'): Trip
    {
        return Trip::create([
            'title' => 'Pha Daeng Sunrise',
            'slug' => 'pha-daeng-'.uniqid(),
            'type' => 'trekking',
            'location' => 'Chiang Mai',
            'difficulty' => 'medium',
            'duration_days' => 2,
            'max_participants' => 12,
            'price_per_person' => 1990,
            'status' => $status,
        ]);
    }

    private function makeSchedule(Trip $trip, int $total, int $booked): TripSchedule
    {
        return TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now()->addMonth()->toDateString(),
            'return_date' => now()->addMonth()->addDay()->toDateString(),
            'total_seats' => $total,
            'booked_seats' => $booked,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
    }

    private function userWithToken(bool $marketing = true): User
    {
        $user = User::factory()->create(['marketing_push_enabled' => $marketing]);
        FcmToken::create([
            'user_id' => $user->id,
            'token' => 'tok-'.uniqid(),
            'platform' => 'android',
            'is_active' => true,
        ]);

        return $user;
    }

    public function test_publishing_a_trip_broadcasts_once(): void
    {
        Queue::fake();

        $trip = $this->makeTrip(status: 'inactive'); // not announced yet
        Queue::assertNotPushed(SendBroadcastNotificationJob::class);

        $trip->update(['status' => 'active']); // published → announce
        Queue::assertPushed(SendBroadcastNotificationJob::class, 1);
        $this->assertDatabaseHas('broadcast_dispatches', [
            'event_type' => 'new_trip',
            'dedupe_key' => "new_trip:{$trip->id}",
        ]);

        // Toggling status off and on again must not re-announce.
        $trip->update(['status' => 'inactive']);
        $trip->update(['status' => 'active']);
        Queue::assertPushed(SendBroadcastNotificationJob::class, 1);
    }

    public function test_trip_created_without_explicit_status_still_announces(): void
    {
        Queue::fake();

        // Caller omits `status` entirely — the DB default is 'active', and the
        // observer must see that on the fresh instance (the bug this guards).
        $trip = Trip::create([
            'title' => 'No Status Trip',
            'slug' => 'no-status-'.uniqid(),
            'type' => 'trekking',
            'location' => 'Pai',
            'difficulty' => 'easy',
            'duration_days' => 1,
            'max_participants' => 8,
            'price_per_person' => 1200,
        ]);

        $this->assertSame('active', $trip->status);
        $this->assertDatabaseHas('broadcast_dispatches', [
            'event_type' => 'new_trip',
            'dedupe_key' => "new_trip:{$trip->id}",
        ]);
        Queue::assertPushed(SendBroadcastNotificationJob::class, 1);
    }

    public function test_new_round_on_published_trip_broadcasts_but_first_round_does_not(): void
    {
        Queue::fake();

        $trip = $this->makeTrip(); // active → already announced via new_trip

        // First round rides on the new-trip blast, so it must not re-announce.
        $this->makeSchedule($trip, total: 10, booked: 0);
        $this->assertSame(0, BroadcastDispatch::where('event_type', 'new_schedule')->count());

        // A genuinely additional round → broadcast to everyone.
        $second = $this->makeSchedule($trip, total: 10, booked: 0);
        $this->assertDatabaseHas('broadcast_dispatches', [
            'event_type' => 'new_schedule',
            'dedupe_key' => "new_schedule:{$second->id}",
        ]);
        Queue::assertPushed(
            SendBroadcastNotificationJob::class,
            fn (SendBroadcastNotificationJob $job) => $job->type === 'new_schedule'
                && $job->data['schedule_id'] === $second->id,
        );
    }

    public function test_new_round_is_not_announced_for_unpublished_trip(): void
    {
        Queue::fake();

        $trip = $this->makeTrip(status: 'inactive'); // hidden, not announced
        $this->makeSchedule($trip, total: 10, booked: 0);
        $this->makeSchedule($trip, total: 10, booked: 0);

        $this->assertSame(0, BroadcastDispatch::where('event_type', 'new_schedule')->count());
    }

    public function test_fanout_reaches_only_opted_in_users_with_tokens(): void
    {
        $reachable = $this->userWithToken(marketing: true);
        $optedOut = $this->userWithToken(marketing: false);
        $noToken = User::factory()->create(['marketing_push_enabled' => true]);

        (new SendBroadcastNotificationJob('new_trip', 'ทริปใหม่', 'มาแล้ว', []))->handle();

        $this->assertDatabaseHas('smart_notifications', [
            'user_id' => $reachable->id,
            'type' => 'new_trip',
        ]);
        $this->assertSame(0, SmartNotification::where('user_id', $optedOut->id)->count());
        $this->assertSame(0, SmartNotification::where('user_id', $noToken->id)->count());
    }

    /**
     * One job sending FCM to the whole base ran into Horizon's 60 s timeout and
     * was killed halfway (2026-10-12). The sending now happens in small slices.
     */
    public function test_fanout_sends_in_slices_small_enough_to_finish_inside_the_timeout(): void
    {
        $users = collect(range(1, SendBroadcastNotificationJob::CHUNK_SIZE + 1))
            ->map(fn () => $this->userWithToken());
        $dispatch = BroadcastDispatch::create([
            'event_type' => 'new_trip', 'dedupe_key' => 'slices', 'title' => 't', 'body' => 'b',
        ]);

        Queue::fake([SendBroadcastNotificationChunkJob::class]);
        (new SendBroadcastNotificationJob('new_trip', 'ทริปใหม่', 'มาแล้ว', [], $dispatch->id))->handle();

        Queue::assertPushed(SendBroadcastNotificationChunkJob::class, 2);
        Queue::assertPushed(SendBroadcastNotificationChunkJob::class,
            fn ($job) => count($job->userIds) === SendBroadcastNotificationJob::CHUNK_SIZE && $job->dispatchId === $dispatch->id);
        $this->assertSame(0, SmartNotification::count(), 'the parent job only fans out');
        $this->assertSame($users->count(), $dispatch->fresh()->recipients_count);

        // each slice sends to exactly its own users
        $first = Queue::pushed(SendBroadcastNotificationChunkJob::class)->first();
        $first->handle();
        $this->assertSame(count($first->userIds), SmartNotification::whereIn('user_id', $first->userIds)->count());
        $this->assertSame(count($first->userIds), SmartNotification::count());
    }

    /**
     * Sent one FCM call after another, a slice of 50 still ran past the 60 s
     * timeout (2026-10-13). A slice now pushes in parallel, a pool at a time.
     */
    public function test_slice_pushes_every_device_in_parallel_and_retires_dead_tokens(): void
    {
        config(['services.fcm.project_id' => 'demo-project']);
        Cache::put('fcm_access_token', 'test-token', 60);
        Http::fake(fn ($request) => str_contains($request->body(), '"tok-dead"')
            ? Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
            : Http::response(['name' => 'ok']));

        $users = collect(range(1, FcmService::POOL_SIZE + 5))->map(fn () => $this->userWithToken());
        $twoDevices = $users->first();
        FcmToken::create(['user_id' => $twoDevices->id, 'token' => 'tok-dead', 'platform' => 'ios', 'is_active' => true]);

        (new SendBroadcastNotificationChunkJob($users->pluck('id')->all(), 'new_trip', 'ทริปใหม่', 'มาแล้ว', ['trip_id' => 7]))->handle();

        Http::assertSentCount($users->count() + 1);
        $this->assertSame($users->count(), SmartNotification::where('type', 'new_trip')->count());
        $this->assertFalse(FcmToken::where('token', 'tok-dead')->value('is_active'));
        $this->assertSame($users->count(), FcmToken::whereNotNull('last_used_at')->count());

        $message = Http::recorded()->first()[0]->data()['message'];
        $this->assertSame('new_trip', $message['data']['type']);
        $this->assertSame('7', $message['data']['trip_id']);
        $this->assertSame('ทริปใหม่', $message['notification']['title']);
    }

    /**
     * Fake FCM: answers per device token from [$plan] — a list of outcomes
     * ('ok', 'ssl-timeout', 'read-timeout', 503, 404-dead) consumed one per
     * attempt. Returns a counter of attempts per token.
     *
     * @param  array<string, list<string|int>>  $plan
     */
    private function fakeFcm(array $plan): \ArrayObject
    {
        config(['services.fcm.project_id' => 'demo-project']);
        Cache::put('fcm_access_token', 'test-token', 60);
        $attempts = new \ArrayObject;

        Http::fake(function ($request) use ($plan, $attempts) {
            $token = $request->data()['message']['token'] ?? '';
            $n = $attempts[$token] = ($attempts[$token] ?? 0) + 1;
            $outcome = $plan[$token][$n - 1] ?? 'ok';

            return match ($outcome) {
                'ssl-timeout' => Http::failedConnection('cURL error 28: SSL connection timeout (see https://curl.haxx.se/libcurl/c/libcurl-errors.html) for https://fcm.googleapis.com/v1/x')($request),
                'read-timeout' => Http::failedConnection('cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received (see https://curl.haxx.se/libcurl/c/libcurl-errors.html)')($request),
                '404-dead' => Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404),
                503 => Http::response(['error' => ['status' => 'UNAVAILABLE']], 503),
                403 => Http::response(['error' => ['status' => 'PERMISSION_DENIED']], 403),
                default => Http::response(['name' => 'ok']),
            };
        });

        return $attempts;
    }

    private function tokenOf(User $user): string
    {
        return FcmToken::where('user_id', $user->id)->value('token');
    }

    public function test_devices_whose_connection_failed_or_fcm_was_unavailable_are_retried(): void
    {
        Sleep::fake();
        Log::spy();
        [$a, $b, $c] = [$this->userWithToken(), $this->userWithToken(), $this->userWithToken()];
        $attempts = $this->fakeFcm([
            $this->tokenOf($a) => ['ssl-timeout', 'ok'],
            $this->tokenOf($b) => [503, 'ssl-timeout', 'ok'],
        ]);

        SmartNotification::sendMany([$a->id, $b->id, $c->id], 'new_trip', 'ทริปใหม่', 'มาแล้ว');

        $this->assertSame(2, $attempts[$this->tokenOf($a)]);
        $this->assertSame(3, $attempts[$this->tokenOf($b)]);
        $this->assertSame(1, $attempts[$this->tokenOf($c)]);
        // ส่งถึงครบทุกเครื่อง จึงไม่มี log ความล้มเหลว
        $this->assertSame(3, FcmToken::whereNotNull('last_used_at')->count());
        Log::shouldNotHaveReceived('warning');
        Sleep::assertSleptTimes(2);
    }

    public function test_a_read_timeout_is_not_retried_and_failures_are_logged_once_as_a_summary(): void
    {
        Sleep::fake();
        Log::spy();
        [$a, $b, $c, $d] = [$this->userWithToken(), $this->userWithToken(), $this->userWithToken(), $this->userWithToken()];
        $attempts = $this->fakeFcm([
            // คำขออาจถึง FCM แล้ว — ส่งซ้ำอาจเด้งสองครั้ง
            $this->tokenOf($a) => ['read-timeout'],
            $this->tokenOf($b) => ['ssl-timeout', 'ssl-timeout', 'ssl-timeout'],
            $this->tokenOf($c) => ['404-dead'],
            $this->tokenOf($d) => [403],
        ]);

        SmartNotification::sendMany([$a->id, $b->id, $c->id, $d->id], 'new_trip', 'ทริปใหม่', 'มาแล้ว');

        $this->assertSame(1, $attempts[$this->tokenOf($a)]);
        $this->assertSame(FcmService::MAX_ATTEMPTS, $attempts[$this->tokenOf($b)]);
        $this->assertSame(1, $attempts[$this->tokenOf($c)]);
        $this->assertSame(1, $attempts[$this->tokenOf($d)]);
        $this->assertFalse((bool) FcmToken::where('token', $this->tokenOf($c))->value('is_active'));
        $this->assertSame(0, FcmToken::whereNotNull('last_used_at')->count());

        Log::shouldHaveReceived('warning')->once()->with('FCM batch send had failures', \Mockery::on(
            fn (array $context) => $context['devices'] === 4
                && $context['delivered'] === 0
                && $context['failed'] === 3
                && $context['retired_tokens'] === 1
                && $context['retried'] === 2
                && $context['reasons']['cURL error 28: SSL connection timeout'] === 1
                && $context['reasons']['HTTP 403 PERMISSION_DENIED'] === 1
                && collect($context['reasons'])->keys()->contains(
                    fn ($reason) => str_starts_with($reason, 'cURL error 28: Operation timed out'),
                ),
        ));
    }

    /**
     * Http::fake() ไม่ผ่าน cURL handler ของ Guzzle — ตอนอัป Guzzle 8 มันปฏิเสธ
     * CURLOPT_PIPEWAIT ที่เราส่งเอง push แบบกลุ่มล้มทุกเครื่องแต่เทสต์ยังเขียว (2026-12)
     * เทสต์นี้ยิงพอร์ตที่ปิดอยู่จริง: ต้องไปถึงขั้น "ต่อไม่ติด" ไม่ใช่โดนปฏิเสธตัวเลือก
     */
    public function test_real_curl_handler_accepts_the_batch_transport_options(): void
    {
        $options = (new \ReflectionMethod(FcmService::class, 'transportOptions'))->invoke(app(FcmService::class));

        $results = Http::pool(fn ($pool) => [
            $pool->withOptions($options)->connectTimeout(2)->timeout(2)->post('http://127.0.0.1:1/send', ['a' => 1]),
            $pool->withOptions($options)->connectTimeout(2)->timeout(2)->post('http://127.0.0.1:1/send', ['a' => 2]),
        ], FcmService::POOL_SIZE);

        $this->assertCount(2, $results);
        foreach ($results as $result) {
            $this->assertInstanceOf(ConnectionException::class, $result, $result instanceof \Throwable ? $result->getMessage() : '');
        }
    }

    public function test_low_seats_sweep_blasts_once_per_round(): void
    {
        Queue::fake();

        $trip = $this->makeTrip();
        $low = $this->makeSchedule($trip, total: 10, booked: 8);  // 2 left → blast
        $this->makeSchedule($trip, total: 10, booked: 4);          // 6 left → quiet

        app(BroadcastNotificationService::class)->sweepLowSeats();

        Queue::assertPushed(
            SendBroadcastNotificationJob::class,
            fn (SendBroadcastNotificationJob $job) => $job->type === 'low_seats'
                && $job->data['schedule_id'] === $low->id,
        );
        $this->assertSame(
            1,
            BroadcastDispatch::where('event_type', 'low_seats')->count(),
        );

        // Running the sweep again must not double-blast.
        app(BroadcastNotificationService::class)->sweepLowSeats();
        $this->assertSame(
            1,
            BroadcastDispatch::where('event_type', 'low_seats')->count(),
        );
    }

    public function test_low_seats_blasts_once_per_round_not_at_every_seat_level(): void
    {
        Queue::fake();

        $trip = $this->makeTrip();
        $schedule = $this->makeSchedule($trip, total: 10, booked: 7); // 3 left
        $service = app(BroadcastNotificationService::class);

        $service->broadcastLowSeats($schedule);
        $this->assertDatabaseHas('broadcast_dispatches', [
            'event_type' => 'low_seats',
            'dedupe_key' => "low_seats:{$schedule->id}",
        ]);

        // 2 left, then 1 left — no more blasts for the same round (2026-12-10:
        // three pushes to everyone for one round was the noisiest thing we sent).
        $schedule->update(['booked_seats' => 8]);
        $service->broadcastLowSeats($schedule->fresh());
        $schedule->update(['booked_seats' => 9]);
        $service->broadcastLowSeats($schedule->fresh());

        $this->assertSame(1, BroadcastDispatch::where('event_type', 'low_seats')->count());
        Queue::assertPushed(fn (SendBroadcastNotificationJob $job) => $job->type === 'low_seats', 1);

        // Sold out (0 left) does not blast a low-seat push.
        $schedule->update(['booked_seats' => 10]);
        $service->broadcastLowSeats($schedule->fresh());
        $this->assertSame(1, BroadcastDispatch::where('event_type', 'low_seats')->count());
    }

    public function test_round_already_announced_under_the_old_per_level_key_is_not_announced_again(): void
    {
        Queue::fake();

        $trip = $this->makeTrip();
        $schedule = $this->makeSchedule($trip, total: 10, booked: 8); // 2 left
        BroadcastDispatch::create([
            'event_type' => 'low_seats',
            'dedupe_key' => "low_seats:{$schedule->id}:3",
            'title' => 'x', 'body' => 'y', 'audience' => BroadcastDispatch::AUDIENCE_ALL,
        ]);

        app(BroadcastNotificationService::class)->broadcastLowSeats($schedule);

        $this->assertSame(1, BroadcastDispatch::where('event_type', 'low_seats')->count());
        Queue::assertNotPushed(SendBroadcastNotificationJob::class, fn ($job) => $job->type === 'low_seats');
    }

    public function test_sold_out_blasts_once_when_the_round_fills(): void
    {
        Queue::fake();

        $trip = $this->makeTrip();
        $full = $this->makeSchedule($trip, total: 10, booked: 10); // 0 left
        $service = app(BroadcastNotificationService::class);

        $service->broadcastSoldOut($full);
        $this->assertDatabaseHas('broadcast_dispatches', [
            'event_type' => 'sold_out',
            'dedupe_key' => "sold_out:{$full->id}",
        ]);
        Queue::assertPushed(
            fn (SendBroadcastNotificationJob $job) => $job->type === 'sold_out'
                && $job->data['schedule_id'] === $full->id,
        );

        // Re-running does not double-blast.
        $service->broadcastSoldOut($full->fresh());
        $this->assertSame(1, BroadcastDispatch::where('event_type', 'sold_out')->count());

        // A round with seats left never gets a sold-out blast.
        $open = $this->makeSchedule($trip, total: 10, booked: 8);
        $service->broadcastSoldOut($open);
        $this->assertSame(1, BroadcastDispatch::where('event_type', 'sold_out')->count());
    }

    public function test_quiet_hours_defer_sends_to_next_morning(): void
    {
        $service = app(BroadcastNotificationService::class);
        $tz = BroadcastNotificationService::TIMEZONE;

        // Daytime → send immediately.
        $this->assertNull(
            $service->quietHoursDelay(CarbonImmutable::parse('2026-06-09 12:00', $tz)),
        );

        // Late evening → defer to 08:00 the next day.
        $evening = $service->quietHoursDelay(CarbonImmutable::parse('2026-06-09 22:30', $tz));
        $this->assertNotNull($evening);
        $this->assertSame('2026-06-10 08:00', $evening->format('Y-m-d H:i'));

        // After midnight → defer to 08:00 the same day.
        $earlyMorning = $service->quietHoursDelay(CarbonImmutable::parse('2026-06-09 03:00', $tz));
        $this->assertSame('2026-06-09 08:00', $earlyMorning->format('Y-m-d H:i'));
    }

    public function test_quiet_hours_can_be_disabled_to_send_immediately(): void
    {
        config(['services.broadcast_notifications.quiet_hours' => false]);
        $service = app(BroadcastNotificationService::class);
        $tz = BroadcastNotificationService::TIMEZONE;

        // Even at 3am, no delay when quiet hours are switched off.
        $this->assertNull(
            $service->quietHoursDelay(CarbonImmutable::parse('2026-06-09 03:00', $tz)),
        );
    }

    public function test_broadcasts_wait_out_quiet_hours_except_low_seats(): void
    {
        Queue::fake();
        // 23:30 Bangkok — deep inside quiet hours.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-09 23:30', BroadcastNotificationService::TIMEZONE));

        $service = app(BroadcastNotificationService::class);
        $service->broadcast('low_seats', 'low_seats:99', 'x', 'y');
        $service->broadcast('flash_sale', 'flash_sale:99:open:1', 'x', 'y');
        $service->broadcast('new_trip', 'new_trip:99', 'x', 'y');

        // 2026-12-10: urgency pushes no longer wake customers at night either…
        foreach (['flash_sale', 'new_trip'] as $type) {
            Queue::assertPushed(
                SendBroadcastNotificationJob::class,
                fn ($job) => $job->type === $type && $job->delay !== null,
            );
        }

        // …except "ใกล้เต็ม" (2026-12-21): held till 08:00 the round is often gone.
        Queue::assertPushed(
            SendBroadcastNotificationJob::class,
            fn ($job) => $job->type === 'low_seats' && $job->delay === null,
        );

        CarbonImmutable::setTestNow();
    }

    public function test_a_held_low_seat_push_is_dropped_when_the_round_filled_overnight(): void
    {
        $user = $this->userWithToken();
        $trip = $this->makeTrip();
        $schedule = $this->makeSchedule($trip, total: 10, booked: 10); // filled while held

        $dispatch = BroadcastDispatch::create([
            'event_type' => 'low_seats', 'dedupe_key' => "low_seats:{$schedule->id}",
            'title' => 'ใกล้เต็ม', 'body' => 'เหลือ 2', 'audience' => BroadcastDispatch::AUDIENCE_ALL,
        ]);
        (new SendBroadcastNotificationJob('low_seats', 'ใกล้เต็ม', 'เหลือ 2', [
            'trip_slug' => $trip->slug, 'trip_id' => $trip->id, 'schedule_id' => $schedule->id,
        ], $dispatch->id))->handle();

        $this->assertSame(0, SmartNotification::where('user_id', $user->id)->where('type', 'low_seats')->count());
        $this->assertSame(0, $dispatch->fresh()->recipients_count);
    }

    public function test_marketing_broadcasts_stop_at_the_daily_cap_per_customer(): void
    {
        Queue::fake();
        $full = $this->userWithToken();
        $fresh = $this->userWithToken();
        foreach ([1, 2] as $i) {
            SmartNotification::create(['user_id' => $full->id, 'type' => 'new_trip', 'title' => 't', 'body' => 'b', 'data' => []]);
        }
        // the cap counts marketing only — a booking push doesn't use it up
        SmartNotification::create(['user_id' => $fresh->id, 'type' => 'booking_confirmed', 'title' => 't', 'body' => 'b', 'data' => []]);

        (new SendBroadcastNotificationJob('new_trip', 'ทริปใหม่', 'มาแล้ว', []))->handle();

        Queue::assertPushed(SendBroadcastNotificationChunkJob::class, fn ($job) => $job->userIds === [$fresh->id] && $job->capped);

        // An admin-written message is never capped.
        (new SendBroadcastNotificationJob('promo', 'ประกาศ', 'จากแอดมิน', []))->handle();
        Queue::assertPushed(SendBroadcastNotificationChunkJob::class, fn ($job) => $job->type === 'promo'
            && in_array($full->id, $job->userIds, true) && ! $job->capped);
    }

    public function test_daily_picks_do_not_use_up_the_low_seat_push(): void
    {
        Queue::fake();
        $picked = $this->userWithToken();
        foreach ([1, 2] as $i) {
            SmartNotification::create(['user_id' => $picked->id, 'type' => 'daily_pick', 'title' => 't', 'body' => 'b', 'data' => []]);
        }

        (new SendBroadcastNotificationJob('low_seats', 'ใกล้เต็ม', 'เหลือ 3', []))->handle();
        Queue::assertPushed(SendBroadcastNotificationChunkJob::class, fn ($job) => $job->type === 'low_seats'
            && $job->userIds === [$picked->id] && $job->capped);

        // the chunk re-checks the cap at send time with the same lane
        $this->assertSame([$picked->id], app(MarketingPushCap::class)->allowed([$picked->id], type: 'low_seats'));
        // other marketing types still stop at the shared cap
        $this->assertSame([], app(MarketingPushCap::class)->allowed([$picked->id], type: 'new_trip'));
    }

    public function test_low_seat_pushes_still_stop_at_their_own_daily_cap(): void
    {
        Queue::fake();
        $full = $this->userWithToken();
        $fresh = $this->userWithToken();
        foreach ([1, 2] as $i) {
            SmartNotification::create(['user_id' => $full->id, 'type' => 'low_seats', 'title' => 't', 'body' => 'b', 'data' => []]);
        }

        (new SendBroadcastNotificationJob('low_seats', 'ใกล้เต็ม', 'เหลือ 3', []))->handle();

        Queue::assertPushed(SendBroadcastNotificationChunkJob::class, fn ($job) => $job->userIds === [$fresh->id]);
    }

    public function test_a_broadcast_nobody_could_receive_releases_its_dedupe_key(): void
    {
        Queue::fake();
        $user = $this->userWithToken();
        foreach ([1, 2] as $i) {
            SmartNotification::create(['user_id' => $user->id, 'type' => 'low_seats', 'title' => 't', 'body' => 'b', 'data' => []]);
        }
        $dispatch = BroadcastDispatch::create([
            'event_type' => 'low_seats', 'dedupe_key' => 'low_seats:77',
            'title' => 'ใกล้เต็ม', 'body' => 'เหลือ 3', 'audience' => BroadcastDispatch::AUDIENCE_ALL,
        ]);

        (new SendBroadcastNotificationJob('low_seats', 'ใกล้เต็ม', 'เหลือ 3', [], $dispatch->id))->handle();

        Queue::assertNotPushed(SendBroadcastNotificationChunkJob::class);
        $this->assertNull($dispatch->fresh());

        // the key is free again, so the round can still be announced later
        $this->assertTrue(app(BroadcastNotificationService::class)->broadcast('low_seats', 'low_seats:77', 'x', 'y'));
    }

    public function test_a_broadcast_with_no_audience_at_all_keeps_its_dedupe_key(): void
    {
        Queue::fake();
        $this->userWithToken(marketing: false);
        $dispatch = BroadcastDispatch::create([
            'event_type' => 'low_seats', 'dedupe_key' => 'low_seats:78',
            'title' => 'ใกล้เต็ม', 'body' => 'เหลือ 3', 'audience' => BroadcastDispatch::AUDIENCE_ALL,
        ]);

        (new SendBroadcastNotificationJob('low_seats', 'ใกล้เต็ม', 'เหลือ 3', [], $dispatch->id))->handle();

        $this->assertSame(0, $dispatch->fresh()->recipients_count);
    }
}
