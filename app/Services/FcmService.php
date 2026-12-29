<?php

namespace App\Services;

use App\Models\FcmToken;
use App\Models\SmartNotification;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

class FcmService
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const SOS_TYPE = 'sos_alert';

    /** Seconds. Without these a stalled FCM call waits Laravel's default 30 s. */
    private const CONNECT_TIMEOUT = 5;

    private const REQUEST_TIMEOUT = 10;

    /** Requests in flight at once when pushing a batch — see [sendNotifications]. */
    public const POOL_SIZE = 20;

    /** Tries per device in a batch: the first send plus retries of transient failures. */
    public const MAX_ATTEMPTS = 3;

    /** Pause before each retry round (ms) — FCM asks for backoff on 429/5xx. */
    private const RETRY_DELAYS_MS = [1000, 3000];

    /**
     * No new retry round once a batch has run this long — a broadcast slice
     * runs under Horizon's 60 s timeout, and a killed job loses its summary
     * and the delivered/dead-token bookkeeping.
     */
    private const RETRY_BUDGET_SECONDS = 30;

    /**
     * channel ของคำขอจากลูกทริปที่ต้องปลุกทีมงาน (ห้องน้ำ ขอยา ขาดคนตอนออกรถ …)
     * สั่นยาวกว่าแจ้งเตือนปกติ — ต้องตรงกับ `PushNotificationService.staffAlertChannel`
     * ฝั่งแอป ซึ่งเป็นคนกำหนดรูปแบบการสั่นจริง (Android 8+ เอาจาก channel)
     */
    public const STAFF_ALERT_CHANNEL = 'staff_alerts';

    /** ใช้กับ Android รุ่นก่อน 8 ที่ยังไม่มี channel — รูปแบบเดียวกับฝั่งแอป */
    private const STAFF_ALERT_VIBRATION = ['0s', '0.8s', '0.3s', '0.8s', '0.3s', '0.8s'];

    /**
     * channel ของประกาศถึงลูกทริปที่พลาดไม่ได้ (พักรถ / ใกล้ถึงเวลากลับขึ้นรถ)
     * สั่นสองจังหวะ — ต้องตรงกับ `PushNotificationService.tripAlertChannel` ฝั่งแอป
     */
    public const TRIP_ALERT_CHANNEL = 'trip_alerts';

    private const TRIP_ALERT_VIBRATION = ['0s', '0.5s', '0.2s', '0.5s'];

    public function sendNotification(SmartNotification $notification): void
    {
        // ลูกค้าปิดหมวดนี้ไว้ (บัญชี → การแจ้งเตือน) — แถวในหน้าแจ้งเตือนยังอยู่ ไม่เด้ง push
        if (! app(NotificationPreferenceService::class)->allows((int) $notification->user_id, $notification->type)) {
            return;
        }

        $tokens = FcmToken::where('user_id', $notification->user_id)
            ->where('is_active', true)
            ->pluck('token');

        foreach ($tokens as $token) {
            $this->sendToToken(
                $token,
                $notification->title,
                $notification->body,
                $this->notificationData($notification),
                $notification->type,
            );
        }
    }

    /**
     * Push many inbox notifications at once — the broadcast path.
     *
     * One request at a time, each FCM call opens a fresh TLS connection and
     * costs roughly half a second from our server, so a 50-user broadcast slice
     * with a device or two each ran past Horizon's 60 s timeout and was killed
     * partway (2026-10-12/13). Here the requests go out [POOL_SIZE] at a time.
     *
     * All of a slice's requests go through ONE pool — one curl multi handle —
     * over HTTP/2, so they share a single TLS connection. They used to go out in
     * pools of 20 that each opened 20 fresh connections; with 10 Horizon workers
     * on a broadcast that was ~200 handshakes at once, and most of every
     * broadcast died with "cURL error 28: SSL connection timeout" (2026-11-11).
     *
     * A device whose request never reached FCM (connection failed) or that FCM
     * asked us to retry (429/5xx) is tried again up to [MAX_ATTEMPTS] times.
     * Failures are logged once per slice as a summary, not one line per device.
     *
     * @param  iterable<SmartNotification>  $notifications
     */
    public function sendNotifications(iterable $notifications): void
    {
        $projectId = config('services.fcm.project_id');
        if (! $projectId) {
            return;
        }

        $notifications = collect($notifications);
        // ทั้งชุดเป็นประเภทเดียวกันแทบเสมอ แต่คัดตามประเภทของแต่ละแถวเผื่อไว้
        $preferences = app(NotificationPreferenceService::class);
        $notifications = $notifications
            ->groupBy('type')
            ->flatMap(function ($group, $type) use ($preferences) {
                $allowed = array_flip($preferences->allowedUserIds(
                    $group->pluck('user_id')->map(fn ($id) => (int) $id)->all(),
                    (string) $type,
                ));

                return $group->filter(fn (SmartNotification $n) => isset($allowed[(int) $n->user_id]));
            })
            ->values();
        if ($notifications->isEmpty()) {
            return;
        }
        $tokensByUser = FcmToken::whereIn('user_id', $notifications->pluck('user_id')->unique()->all())
            ->where('is_active', true)
            ->get(['user_id', 'token'])
            ->groupBy('user_id');

        $messages = [];
        foreach ($notifications as $notification) {
            foreach ($tokensByUser->get($notification->user_id, []) as $fcmToken) {
                $messages[] = [
                    'token' => $fcmToken->token,
                    'payload' => $this->messagePayload(
                        $fcmToken->token,
                        $notification->title,
                        $notification->body,
                        $this->notificationData($notification),
                        $notification->type,
                    ),
                ];
            }
        }

        if ($messages === []) {
            return;
        }

        try {
            $accessToken = $this->accessToken();
        } catch (\Throwable $e) {
            Log::warning('FCM send exception', ['message' => $e->getMessage()]);
            $this->health()->record(PushDeliveryHealth::BATCH, 0, count($messages), $this->failureReason($e));

            return;
        }

        $delivered = [];
        $dead = [];
        $failures = [];
        $retried = 0;
        $pending = $messages;
        $startedAt = microtime(true);

        for ($attempt = 1; $pending !== []; $attempt++) {
            $results = $this->pushPool($projectId, $accessToken, $pending);
            $retry = [];
            $canRetry = $attempt < self::MAX_ATTEMPTS
                && microtime(true) - $startedAt < self::RETRY_BUDGET_SECONDS;

            foreach ($pending as $i => $message) {
                $result = $results[$i] ?? null;

                if ($result instanceof Response && $result->successful()) {
                    $delivered[] = $message['token'];

                    continue;
                }

                if ($canRetry && $this->isRetryable($result)) {
                    $retry[] = $message;

                    continue;
                }

                if ($result instanceof Response && $this->isDeadToken($result->json())) {
                    $dead[] = $message['token'];

                    continue;
                }

                $reason = $this->failureReason($result);
                $failures[$reason] = ($failures[$reason] ?? 0) + 1;
            }

            if ($retry !== []) {
                $retried += count($retry);
                Sleep::usleep(1000 * self::RETRY_DELAYS_MS[min($attempt, count(self::RETRY_DELAYS_MS)) - 1]);
            }

            $pending = $retry;
        }

        // เขียนผลทีละก้อน แทนแถวละ UPDATE — ประกาศหนึ่งครั้งคือหลายพันเครื่อง
        foreach (array_chunk(array_unique($delivered), 500) as $tokens) {
            FcmToken::whereIn('token', $tokens)->update(['last_used_at' => now()]);
        }
        foreach (array_chunk(array_unique($dead), 500) as $tokens) {
            FcmToken::whereIn('token', $tokens)->update(['is_active' => false]);
        }

        arsort($failures);
        $this->health()->record(PushDeliveryHealth::BATCH, count($delivered), array_sum($failures), array_key_first($failures));

        if ($failures !== []) {
            Log::warning('FCM batch send had failures', [
                'devices' => count($messages),
                'delivered' => count($delivered),
                'failed' => array_sum($failures),
                'retried' => $retried,
                'retired_tokens' => count($dead),
                'reasons' => array_slice($failures, 0, 5, true),
            ]);
        }
    }

    /**
     * Send [$messages] through one pool, [POOL_SIZE] in flight at a time.
     *
     * @param  list<array{token: string, payload: array}>  $messages
     * @return array<int, Response|\Throwable>
     */
    private function pushPool(string $projectId, string $accessToken, array $messages): array
    {
        $messages = array_values($messages);
        $options = $this->transportOptions();

        return Http::pool(function (Pool $pool) use ($messages, $projectId, $accessToken, $options) {
            foreach ($messages as $message) {
                $pool->withToken($accessToken)
                    ->acceptJson()
                    ->withOptions($options)
                    ->connectTimeout(self::CONNECT_TIMEOUT)
                    ->timeout(self::REQUEST_TIMEOUT)
                    ->post($this->sendUrl($projectId), ['message' => $message['payload']]);
            }
        }, self::POOL_SIZE);
    }

    /**
     * HTTP/2 so every request in a pool multiplexes over one TLS connection.
     * Guzzle 8 makes the requests started together wait for that connection by
     * itself (its "multiplex" option defaults to WAIT, i.e. CURLOPT_PIPEWAIT) and
     * throws on every request when the raw cURL option is passed — that silently
     * stopped all batch pushes in 2026-12. Never pass raw CURLOPT_* here.
     *
     * Guzzle refuses HTTP/2 below libcurl 7.65.2; without it the pool still
     * reuses its connections, just HTTP/1.1.
     */
    private function transportOptions(): array
    {
        if (! function_exists('curl_version') || ! defined('CURL_VERSION_HTTP2')) {
            return [];
        }

        $curl = curl_version();
        if (((($curl['features'] ?? 0) & CURL_VERSION_HTTP2) === 0)
            || version_compare($curl['version'] ?? '0', '7.65.2', '<')) {
            return [];
        }

        return ['version' => 2.0];
    }

    /**
     * Worth sending again: the connection never came up (so FCM never saw the
     * request and a retry can't double-deliver), or FCM answered 429/5xx, which
     * its docs say to retry with backoff. A read timeout after the request went
     * out is NOT retried — FCM may already have delivered it.
     */
    private function isRetryable(mixed $result): bool
    {
        if ($result instanceof Response) {
            return in_array($result->status(), [429, 500, 502, 503, 504], true);
        }

        if (! $result instanceof \Throwable) {
            return false;
        }

        return (bool) preg_match(
            '/SSL connection timeout|Connection timed out|Failed to connect|Could not resolve|Couldn\'t resolve|Resolving timed out|Connection refused|SSL connect error/i',
            $result->getMessage(),
        );
    }

    /** Short, groupable reason for the summary log ("cURL error 28: SSL connection timeout", "HTTP 403 PERMISSION_DENIED"). */
    private function failureReason(mixed $result): string
    {
        if ($result instanceof Response) {
            $status = $result->json('error.status');

            return trim('HTTP '.$result->status().' '.(is_string($status) ? $status : ''));
        }

        if ($result instanceof \Throwable) {
            $message = preg_replace('/\s*\(see https?:\S+\).*$/s', '', $result->getMessage()) ?? '';

            return Str::limit(trim($message), 120);
        }

        return 'no response';
    }

    private function notificationData(SmartNotification $notification): array
    {
        return [
            'notification_id' => (string) $notification->id,
            'type' => $notification->type,
            ...$this->stringData($notification->data ?? []),
        ];
    }

    /**
     * $display ปรับวิธีแสดงผล (ไม่ส่ง = แจ้งเตือนปกติแบบเดิม):
     * - tag: ใบที่ tag ตรงกันทับใบเดิมในถาดแทนการซ้อนเพิ่ม (Android tag / iOS apns-collapse-id)
     * - thread: กลุ่มแจ้งเตือนบน iOS (thread-id) — ไม่ส่ง = ใช้ tag
     * - quiet: ขึ้นในถาดเงียบ ๆ ไม่มีเสียง ไม่ปลุกหน้าจอ
     * - android_channel: channel ที่แอปสร้างไว้ (เครื่องที่ยังไม่มี channel นี้ Android
     *   จะใช้ channel เริ่มต้นใน manifest แทน)
     * - staff_alert: ลูกทริปเรียกทีมงาน — สั่นยาวบน channel STAFF_ALERT_CHANNEL และ iOS
     *   ส่งเป็น time-sensitive ให้ทะลุโหมดนอน/โฟกัส (ทับ quiet และ android_channel)
     * - trip_alert: ประกาศถึงลูกทริปที่พลาดไม่ได้ (พักรถ/ใกล้ถึงเวลากลับขึ้นรถ) — สั่นสอง
     *   จังหวะบน channel TRIP_ALERT_CHANNEL และ time-sensitive บน iOS (staff_alert ชนะถ้าส่งทั้งคู่)
     *
     * @param  array{tag?: string, thread?: string, quiet?: bool, android_channel?: string, staff_alert?: bool, trip_alert?: bool}  $display
     */
    public function sendToUser(int $userId, string $title, string $body, array $data = [], array $display = []): void
    {
        if (! app(NotificationPreferenceService::class)->allows($userId, $data['type'] ?? null)) {
            return;
        }

        $tokens = FcmToken::where('user_id', $userId)
            ->where('is_active', true)
            ->pluck('token');

        foreach ($tokens as $token) {
            $this->sendToToken($token, $title, $body, $data, $data['type'] ?? null, $display);
        }
    }

    /**
     * ส่ง data message ล้วน ๆ (ไม่มีแถบแจ้งเตือน) ให้ทุกเครื่องของผู้ใช้
     *
     * ใช้กับข้อมูลที่แอปต้องเอาไป "วาด" เอง ไม่ใช่ข้อความที่ต้องอ่าน — ตอนนี้คือ
     * การ์ดวันเดินทางบนแถบแจ้งเตือนของ Android (ดู [TripActivityService]) ซึ่งถ้า
     * ส่งเป็น notification ปกติ ระบบจะเด้งการ์ดใหม่ทุกนาทีแทนที่จะอัปเดตใบเดิม
     */
    public function sendDataToUser(int $userId, array $data, ?string $platform = null): void
    {
        $tokens = FcmToken::where('user_id', $userId)
            ->where('is_active', true)
            ->when($platform, fn ($query) => $query->where('platform', $platform))
            ->pluck('token');

        foreach ($tokens as $token) {
            $this->sendDataToToken($token, $data);
        }
    }

    /**
     * data message ล้วน ๆ ไปยัง token ที่เลือกเอง — ใช้กับสายโทรในแอป (ChatCallService)
     * ซึ่งต้องไปเฉพาะเครื่องที่รับสายได้ และ [$ttlSeconds] ทำให้สายเรียกเข้าที่มาถึง
     * ช้าเกิน (เครื่องเพิ่งเปิดเน็ต) ถูกทิ้งแทนที่จะดังทั้งที่สายวางไปนานแล้ว
     *
     * @param  iterable<int, string>  $tokens
     */
    public function sendDataToTokens(iterable $tokens, array $data, ?int $ttlSeconds = null): void
    {
        foreach ($tokens as $token) {
            $this->sendDataToToken((string) $token, $data, $ttlSeconds);
        }
    }

    private function sendDataToToken(string $token, array $data, ?int $ttlSeconds = null): void
    {
        $projectId = config('services.fcm.project_id');
        if (! $projectId) {
            return;
        }

        try {
            $response = Http::withToken($this->accessToken())
                ->acceptJson()
                ->connectTimeout(self::CONNECT_TIMEOUT)
                ->timeout(self::REQUEST_TIMEOUT)
                ->post($this->sendUrl($projectId), [
                    'message' => [
                        'token' => $token,
                        'data' => $this->stringData($data),
                        'android' => array_filter([
                            'priority' => 'HIGH',
                            'ttl' => $ttlSeconds !== null ? $ttlSeconds.'s' : null,
                        ]),
                        'apns' => [
                            'headers' => array_filter([
                                'apns-push-type' => 'background',
                                'apns-priority' => '5',
                                'apns-expiration' => $ttlSeconds !== null ? (string) (time() + $ttlSeconds) : null,
                            ]),
                            'payload' => ['aps' => ['content-available' => 1]],
                        ],
                    ],
                ]);

            if (! $response->successful() && $this->isDeadToken($response->json())) {
                FcmToken::where('token', $token)->update(['is_active' => false]);
            }
        } catch (\Throwable $e) {
            Log::warning('FCM data send exception', ['message' => $e->getMessage()]);
        }
    }

    private function sendToToken(
        string $token,
        string $title,
        string $body,
        array $data = [],
        ?string $type = null,
        array $display = [],
    ): void {
        $projectId = config('services.fcm.project_id');
        if (! $projectId) {
            return;
        }

        try {
            $response = Http::withToken($this->accessToken())
                ->acceptJson()
                ->connectTimeout(self::CONNECT_TIMEOUT)
                ->timeout(self::REQUEST_TIMEOUT)
                ->post($this->sendUrl($projectId), [
                    'message' => $this->messagePayload($token, $title, $body, $data, $type, $display),
                ]);

            $this->recordResult($token, $response);
        } catch (\Throwable $e) {
            Log::warning('FCM send exception', ['message' => $e->getMessage()]);
            $this->health()->record(PushDeliveryHealth::SINGLE, 0, 1, $this->failureReason($e));
        }
    }

    private function messagePayload(
        string $token,
        string $title,
        string $body,
        array $data = [],
        ?string $type = null,
        array $display = [],
    ): array {
        $isSos = $type === self::SOS_TYPE;

        if ($isSos) {
            // Android SOS is sent DATA-ONLY (no `notification` block) so the
            // Flutter background handler builds the alert itself with
            // fullScreenIntent + the looping siren. A system-displayed FCM
            // notification cannot set fullScreenIntent/category=alarm, so on the
            // loud alarm-usage channel it posts silently (shows in the tray but
            // no sound/vibration until tapped) — which is exactly the bug this
            // replaces. iOS keeps its apns alert, which already sounds while
            // killed. The `title`/`body` ride along in `data` for the handler.
            return [
                'token' => $token,
                'data' => $this->stringData([
                    ...$data,
                    'title' => $title,
                    'body' => $body,
                ]),
                'android' => [
                    // High priority wakes the device from Doze and delivers
                    // immediately so the background handler can fire the siren.
                    'priority' => 'HIGH',
                ],
                'apns' => [
                    'headers' => [
                        'apns-priority' => '10',
                        'apns-push-type' => 'alert',
                    ],
                    'payload' => [
                        // No `content-available` so iOS treats it purely as a
                        // high-priority alert delivered immediately, instead of a
                        // background push the system may coalesce or delay.
                        'aps' => [
                            'alert' => ['title' => $title, 'body' => $body],
                            'sound' => 'sos_siren.wav',
                            'badge' => 1,
                            'interruption-level' => 'time-sensitive',
                        ],
                    ],
                ],
            ];
        }

        $tag = isset($display['tag']) && $display['tag'] !== '' ? (string) $display['tag'] : null;
        $staffAlert = (bool) ($display['staff_alert'] ?? false);
        $tripAlert = ! $staffAlert && (bool) ($display['trip_alert'] ?? false);
        $quiet = ! $staffAlert && ! $tripAlert && (bool) ($display['quiet'] ?? false);
        if ($staffAlert) {
            // แอปที่เปิดอยู่อ่านค่านี้เพื่อสั่นเอง — ตอนอยู่หน้าจอ ระบบไม่สั่นให้ทุกกรณี
            $data['staff_alert'] = '1';
        }
        if ($tripAlert) {
            $data['trip_alert'] = '1';
        }

        $androidNotification = [
            'channel_id' => match (true) {
                $staffAlert => self::STAFF_ALERT_CHANNEL,
                $tripAlert => self::TRIP_ALERT_CHANNEL,
                default => $display['android_channel'] ?? 'important_updates',
            },
            'notification_priority' => match (true) {
                $staffAlert, $tripAlert => 'PRIORITY_MAX',
                $quiet => 'PRIORITY_LOW',
                default => 'PRIORITY_HIGH',
            },
            'visibility' => 'PUBLIC',
        ];
        if ($staffAlert) {
            $androidNotification['sound'] = 'default';
            $androidNotification['vibrate_timings'] = self::STAFF_ALERT_VIBRATION;
        } elseif ($tripAlert) {
            $androidNotification['sound'] = 'default';
            $androidNotification['vibrate_timings'] = self::TRIP_ALERT_VIBRATION;
        } elseif (! $quiet) {
            // Android 8+ เอาเสียง/การสั่นจาก channel อยู่แล้ว สองค่านี้มีผลแค่
            // เครื่องรุ่นเก่า — ใบเงียบจึงไม่ใส่
            $androidNotification['sound'] = 'default';
            $androidNotification['default_vibrate_timings'] = true;
        }
        if ($tag !== null) {
            $androidNotification['tag'] = $tag;
        }

        $apnsHeaders = [
            'apns-priority' => '10',
            'apns-push-type' => 'alert',
        ];
        $aps = [
            'alert' => ['title' => $title, 'body' => $body],
            'badge' => 1,
            'content-available' => 1,
            // passive = เข้าศูนย์แจ้งเตือนเงียบ ๆ ไม่ปลุกหน้าจอ ไม่มีเสียง
            // time-sensitive = ทะลุโหมดนอน/โฟกัส (entitlement มีอยู่แล้วจาก SOS)
            'interruption-level' => match (true) {
                $staffAlert, $tripAlert => 'time-sensitive',
                $quiet => 'passive',
                default => 'active',
            },
        ];
        if (! $quiet) {
            $aps['sound'] = 'default';
        }
        if ($tag !== null) {
            // ใบใหม่ที่ collapse-id ตรงกันทับใบเดิมในศูนย์แจ้งเตือน (สูงสุด 64 ไบต์)
            $apnsHeaders['apns-collapse-id'] = substr($tag, 0, 64);
            $aps['thread-id'] = $display['thread'] ?? $tag;
        }

        return array_filter([
            'token' => $token,
            'notification' => ['title' => $title, 'body' => $body],
            'data' => $this->stringData($data),
            'android' => [
                'priority' => 'HIGH',
                'notification' => $androidNotification,
            ],
            'apns' => [
                'headers' => $apnsHeaders,
                'payload' => [
                    'aps' => $aps,
                ],
            ],
        ]);
    }

    private function recordResult(string $token, Response $response): void
    {
        if ($response->successful()) {
            $this->health()->record(PushDeliveryHealth::SINGLE, 1, 0);
            FcmToken::where('token', $token)->update(['last_used_at' => now()]);

            return;
        }

        if ($this->isDeadToken($response->json())) {
            FcmToken::where('token', $token)->update(['is_active' => false]);
        } else {
            $this->health()->record(PushDeliveryHealth::SINGLE, 0, 1, $this->failureReason($response));
        }

        Log::warning('FCM send failed', [
            'status' => $response->status(),
            'body' => $response->json() ?: $response->body(),
        ]);
    }

    /** ยอดส่งได้/ล้ม ให้ ops:alert ส่งอีเมลเมื่อ push เงียบ */
    private function health(): PushDeliveryHealth
    {
        return app(PushDeliveryHealth::class);
    }

    private function sendUrl(string $projectId): string
    {
        return "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
    }

    private function accessToken(): string
    {
        return Cache::remember('fcm_access_token', now()->addMinutes(50), function () {
            $serviceAccount = $this->serviceAccount();
            $now = time();

            $header = $this->base64UrlEncode(json_encode([
                'alg' => 'RS256',
                'typ' => 'JWT',
            ], JSON_THROW_ON_ERROR));

            $claims = $this->base64UrlEncode(json_encode([
                'iss' => $serviceAccount['client_email'],
                'scope' => self::SCOPE,
                'aud' => $serviceAccount['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ], JSON_THROW_ON_ERROR));

            $unsignedJwt = "{$header}.{$claims}";
            openssl_sign($unsignedJwt, $signature, $serviceAccount['private_key'], OPENSSL_ALGO_SHA256);
            $assertion = "{$unsignedJwt}.{$this->base64UrlEncode($signature)}";

            $response = Http::asForm()->post($serviceAccount['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]);

            if (! $response->successful()) {
                throw new \RuntimeException('Unable to fetch FCM access token: '.$response->body());
            }

            return (string) $response->json('access_token');
        });
    }

    private function serviceAccount(): array
    {
        $path = config('services.fcm.service_account_path');
        if (! $path) {
            throw new \RuntimeException('FCM service account path is not configured.');
        }

        if (! Str::contains($path, [':\\', ':/']) && ! str_starts_with($path, DIRECTORY_SEPARATOR)) {
            $path = base_path($path);
        }

        if (! is_file($path)) {
            throw new \RuntimeException("FCM service account file not found: {$path}");
        }

        $serviceAccount = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        foreach (['client_email', 'private_key'] as $key) {
            if (empty($serviceAccount[$key])) {
                throw new \RuntimeException("FCM service account is missing {$key}.");
            }
        }

        return $serviceAccount;
    }

    private function stringData(array $data): array
    {
        return collect($data)
            ->mapWithKeys(fn ($value, $key) => [(string) $key => is_scalar($value) ? (string) $value : json_encode($value)])
            ->all();
    }

    private function isDeadToken(mixed $body): bool
    {
        $encoded = json_encode($body);

        return is_string($encoded) && (
            str_contains($encoded, 'UNREGISTERED') ||
            str_contains($encoded, 'BadEnvironmentKeyInToken')
        );
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
