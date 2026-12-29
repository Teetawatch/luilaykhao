<?php

namespace App\Services;

use App\Models\User;
use App\Services\Buddy\TravelBuddyMeter;
use App\Services\Maps\MapsUsageMeter;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;

/**
 * ตรวจสุขภาพระบบเบื้องหลังที่ลูกค้าไม่เห็นแต่เสียหายถ้ามันเงียบ
 *
 * ทุกข้อตอบเป็น ok / warn / fail — `ops:doctor` แสดงทั้งหมด ส่วน `ops:alert`
 * ส่งอีเมลเฉพาะ fail จุดสำคัญคือจับ "สิ่งที่ควรเกิดแต่ไม่เกิด" ได้ด้วย (งานที่ไม่ได้
 * วิ่งไม่มี error ให้ Sentry เห็น) ผ่านเวลาที่งานแต่ละตัวทำงานจบครั้งล่าสุด
 */
class OpsHealthService
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    /**
     * ขนาด event ทดสอบที่ส่งเข้า Reverb — ราวการ์ดจุดพักของรอบ 100 คน ถ้า Reverb
     * ที่รันอยู่ยังใช้เพดานเก่า 10 KB การตรวจจะล้มตรงนี้ ไม่ใช่ตอนแชตรอบใหญ่ล้ม
     */
    public const REALTIME_PROBE_BYTES = 30_000;

    /** เวลาที่งานแต่ละตัวทำงานจบล่าสุด — เขียนโดย RecordMonitoredJobRun */
    private const JOB_KEY = 'ops:job_ok:';

    /** เริ่มเฝ้าตั้งแต่เมื่อไหร่ — งานที่ยังไม่เคยเห็นได้ผ่อนผันจนกว่าจะเลยรอบปกติ */
    private const SINCE_KEY = 'ops:monitoring_since';

    private const TICK_KEY = 'ops:scheduler_last_tick';

    private const TICK_COUNT_KEY = 'ops:scheduler_ticks:';

    /** บันทึกนานพอให้งานรายวันที่หยุดไปหลายสัปดาห์ยังรู้ว่าเคยวิ่งล่าสุดเมื่อไหร่ */
    private const KEEP_SECONDS = 60 * 60 * 24 * 60;

    public function __construct(private SmsService $sms) {}

    /**
     * เรียกจาก scheduler ทุกนาที (ตัวแรกสุดใน routes/console.php)
     *
     * นับจำนวนครั้งต่อนาทีด้วย — cron ที่ตั้งซ้ำสองที่ทำให้ทุกงานถูกส่งเข้าคิวสองเท่า
     * และกันซ้ำไม่ทันเมื่อสองรอบวิ่งพร้อมกัน (เคยเกิดบน prod)
     */
    public function recordSchedulerTick(): void
    {
        $now = now();

        Cache::put(self::TICK_KEY, $now->timestamp, self::KEEP_SECONDS);
        Cache::add(self::SINCE_KEY, $now->timestamp, self::KEEP_SECONDS * 6);

        $key = self::TICK_COUNT_KEY.$now->format('YmdHi');
        Cache::add($key, 0, 60 * 15);
        Cache::increment($key);
    }

    public function recordJobRun(string $jobClass): void
    {
        if (! array_key_exists($jobClass, $this->monitoredJobs())) {
            return;
        }

        Cache::put(self::JOB_KEY.$jobClass, now()->timestamp, self::KEEP_SECONDS);
        Cache::add(self::SINCE_KEY, now()->timestamp, self::KEEP_SECONDS * 6);
    }

    /** @return array<class-string, int> คลาสงาน => นาทีที่ยอมให้เงียบได้ */
    public function monitoredJobs(): array
    {
        return config('ops.monitored_jobs', []);
    }

    /** คิวที่ Horizon รับ — ตัวเดียวกับที่ HorizonQueuesTest ตรวจกับโค้ด */
    public function watchedQueues(): array
    {
        return array_values(array_unique((array) config('horizon.defaults.supervisor-1.queue', ['default'])));
    }

    /**
     * ใครได้อีเมลแจ้งเตือน — OPS_ALERT_EMAILS ถ้าตั้งไว้ ไม่งั้นทุกบัญชี admin ที่มีอีเมลจริง
     *
     * @return string[]
     */
    public function alertRecipients(): array
    {
        $configured = collect(explode(',', (string) config('ops.alert_emails')))
            ->map(fn ($email) => strtolower(trim($email)))
            ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL));

        if ($configured->isNotEmpty()) {
            return $configured->unique()->values()->all();
        }

        try {
            return User::role('admin')
                ->get(['id', 'email'])
                ->reject(fn (User $user) => blank($user->email) || $user->hasPlaceholderEmail())
                ->map(fn (User $user) => strtolower(trim($user->email)))
                ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))
                ->unique()
                ->values()
                ->all();
        } catch (\Throwable) {
            // ยังไม่มี role admin ในระบบ
            return [];
        }
    }

    /**
     * @return list<array{key: string, label: string, status: string, detail: string}>
     */
    public function checks(): array
    {
        $checks = [$this->horizonCheck()];

        foreach ($this->watchedQueues() as $queue) {
            $checks[] = $this->queueCheck($queue);
        }

        $checks[] = $this->schedulerCheck();
        $checks[] = $this->duplicateSchedulerCheck();

        foreach ($this->monitoredJobs() as $class => $maxMinutes) {
            $checks[] = $this->jobCheck($class, (int) $maxMinutes);
        }

        $checks[] = $this->failedJobsCheck();
        $checks[] = $this->retryAfterCheck();
        $checks[] = $this->diskCheck();
        $checks[] = $this->logSizeCheck();
        $checks[] = $this->smsCheck();
        $checks[] = $this->pushCheck(PushDeliveryHealth::BATCH, 'Push แบบกลุ่ม (ประกาศ/ข่าวประจำวัน/ทีมงาน)');
        $checks[] = $this->pushCheck(PushDeliveryHealth::SINGLE, 'Push รายคน (จอง/ชำระเงิน/แชท)');
        $checks[] = $this->mapsBudgetCheck();
        $checks[] = $this->chatTranslateBudgetCheck();
        $checks[] = $this->travelBuddyBudgetCheck();
        $checks[] = $this->chatCallBudgetCheck();
        $checks[] = $this->realtimeCheck();
        $checks[] = $this->heartbeatCheck();
        $checks[] = $this->alertingCheck();

        return $checks;
    }

    private function horizonCheck(): array
    {
        $label = 'Horizon (ตัวรับงานจากคิว)';

        try {
            $masters = app(MasterSupervisorRepository::class)->all();
        } catch (\Throwable $e) {
            return $this->result('horizon', $label, self::FAIL, 'อ่านสถานะไม่ได้: '.$e->getMessage());
        }

        if (empty($masters)) {
            return $this->result('horizon', $label, self::FAIL, 'ไม่ได้ทำงาน — ไม่มีใครรับงานจากคิวเลย');
        }

        if (collect($masters)->contains(fn ($master) => $master->status === 'paused')) {
            return $this->result('horizon', $label, self::FAIL, 'ถูกหยุดชั่วคราว (paused) — รัน php artisan horizon:continue');
        }

        return $this->result('horizon', $label, self::OK, 'ทำงานอยู่');
    }

    private function queueCheck(string $queue): array
    {
        $key = 'queue:'.$queue;
        $label = "คิว {$queue}";

        try {
            ['pending' => $pending, 'oldest' => $oldest] = $this->queueStats($queue);
        } catch (\Throwable $e) {
            return $this->result($key, $label, self::FAIL, 'อ่านคิวไม่ได้ (Redis?): '.$e->getMessage());
        }

        $waitMinutes = $oldest ? (int) floor((now()->timestamp - $oldest) / 60) : 0;
        $detail = "ค้าง {$pending} งาน".($oldest ? " · ตัวที่รอนานสุด {$waitMinutes} นาที" : '');

        $status = match (true) {
            $waitMinutes >= (int) config('ops.queue_wait_fail_minutes'),
            $pending >= (int) config('ops.queue_size_fail') => self::FAIL,
            $waitMinutes >= (int) config('ops.queue_wait_warn_minutes') => self::WARN,
            default => self::OK,
        };

        return $this->result($key, $label, $status, $detail);
    }

    /**
     * @return array{pending: int, oldest: ?int} oldest = unix time ที่งานเก่าสุดถูกสร้าง
     */
    protected function queueStats(string $queue): array
    {
        $connection = app('queue')->connection(config('horizon.defaults.supervisor-1.connection', 'redis'));

        return [
            'pending' => (int) $connection->pendingSize($queue),
            'oldest' => $connection->creationTimeOfOldestPendingJob($queue),
        ];
    }

    private function schedulerCheck(): array
    {
        $label = 'Scheduler (cron schedule:run)';
        $last = Cache::get(self::TICK_KEY);

        if (! $last) {
            return $this->result('scheduler', $label, self::FAIL, 'ยังไม่เคยเห็นทำงาน — เช็ค crontab ของ www-data');
        }

        $ago = now()->timestamp - (int) $last;
        $detail = 'ทำงานล่าสุด '.$this->ago($ago);

        return $this->result('scheduler', $label, $ago > 180 ? self::FAIL : self::OK, $detail);
    }

    /**
     * ต้องเจอซ้อนอย่างน้อย 3 ใน 5 นาทีล่าสุด — คนกด schedule:run เองหนึ่งครั้ง
     * ไม่ควรกลายเป็นอีเมลแจ้งเตือน
     */
    private function duplicateSchedulerCheck(): array
    {
        $label = 'Scheduler ไม่ถูกเรียกซ้อน';
        $doubled = 0;
        $max = 0;

        for ($i = 1; $i <= 5; $i++) {
            $count = (int) Cache::get(self::TICK_COUNT_KEY.now()->subMinutes($i)->format('YmdHi'), 0);
            $max = max($max, $count);
            $doubled += $count > 1 ? 1 : 0;
        }

        if ($doubled >= 3) {
            return $this->result('scheduler_duplicate', $label, self::FAIL,
                "schedule:run ถูกเรียก {$max} ครั้งต่อนาที — มี cron ซ้ำมากกว่าหนึ่งที่ งานทุกตัวถูกส่งซ้ำ");
        }

        return $this->result('scheduler_duplicate', $label, self::OK, $max > 1 ? 'เคยซ้อนชั่วคราว' : 'ปกติ');
    }

    private function jobCheck(string $class, int $maxMinutes): array
    {
        $key = 'job:'.class_basename($class);
        $label = 'งาน '.class_basename($class);
        $last = Cache::get(self::JOB_KEY.$class);

        if ($last) {
            $ago = now()->timestamp - (int) $last;

            return $this->result($key, $label, $ago > $maxMinutes * 60 ? self::FAIL : self::OK,
                'ทำงานจบล่าสุด '.$this->ago($ago));
        }

        $since = Cache::get(self::SINCE_KEY);

        if ($since && now()->timestamp - (int) $since > $maxMinutes * 60) {
            return $this->result($key, $label, self::FAIL,
                'ไม่เคยทำงานจบเลยตั้งแต่เริ่มเฝ้า '.$this->ago(now()->timestamp - (int) $since));
        }

        return $this->result($key, $label, self::WARN, 'ยังไม่ถึงรอบแรก — รอดูได้');
    }

    private function failedJobsCheck(): array
    {
        $label = 'งานล้มเหลว 24 ชม.';

        try {
            $count = DB::table(config('queue.failed.table', 'failed_jobs'))
                ->where('failed_at', '>=', now()->subDay())
                ->count();
        } catch (\Throwable) {
            return $this->result('failed_jobs', $label, self::WARN, 'อ่านตาราง failed_jobs ไม่ได้');
        }

        return $this->result('failed_jobs', $label, $count > 0 ? self::WARN : self::OK,
            $count > 0 ? "{$count} งาน — ดูที่ /horizon/failed" : 'ไม่มี');
    }

    /**
     * งานที่วิ่งนานกว่า retry_after ถูก Redis ส่งให้ worker ตัวที่สองทั้งที่ตัวแรกยังทำอยู่
     * แล้วตายเป็น "Attempts: tries+1" ทั้งที่ข้างในไม่ได้พังอะไร (DeleteMediaFilesJob
     * เคยเป็นแบบนี้) JobTimeoutsTest ล็อกค่าใน config ไว้แล้ว ข้อนี้จับค่า
     * REDIS_QUEUE_RETRY_AFTER ใน .env ของ prod ที่ทับค่านั้น
     */
    private function retryAfterCheck(): array
    {
        $label = 'เวลารองานคืนคิว (retry_after)';
        $retryAfter = (int) config('queue.connections.redis.retry_after');
        [$class, $timeout] = $this->longestJobTimeout();

        if ($timeout < $retryAfter) {
            return $this->result('retry_after', $label, self::OK,
                "{$retryAfter} วิ · งานนานสุด ".class_basename($class)." {$timeout} วิ");
        }

        return $this->result('retry_after', $label, self::FAIL,
            "{$retryAfter} วิ แต่ ".class_basename($class)." วิ่งได้ {$timeout} วิ — งานจะถูกส่งซ้ำระหว่างทำแล้วล้ม ลบ/เพิ่ม REDIS_QUEUE_RETRY_AFTER ใน .env แล้ว horizon:terminate");
    }

    /** @return array{0: string, 1: int} คลาสงาน + $timeout ที่ยาวที่สุดใน app/Jobs (รวม timeout ของ Horizon) */
    private function longestJobTimeout(): array
    {
        $longest = ['Horizon supervisor', (int) config('horizon.defaults.supervisor-1.timeout')];

        foreach (glob(app_path('Jobs/*.php')) ?: [] as $path) {
            $class = 'App\\Jobs\\'.basename($path, '.php');
            if (! class_exists($class) || ! property_exists($class, 'timeout')) {
                continue;
            }

            $timeout = (new \ReflectionClass($class))->getProperty('timeout')->getDefaultValue();
            if (is_int($timeout) && $timeout > $longest[1]) {
                $longest = [$class, $timeout];
            }
        }

        return $longest;
    }

    private function diskCheck(): array
    {
        $label = 'พื้นที่ดิสก์';
        $total = @disk_total_space(base_path());
        $free = @disk_free_space(base_path());

        if (! $total || $free === false) {
            return $this->result('disk', $label, self::WARN, 'อ่านขนาดดิสก์ไม่ได้');
        }

        $used = (int) round(100 - ($free / $total * 100));
        $detail = "ใช้ไป {$used}% · เหลือ ".$this->bytes($free);

        $status = match (true) {
            $used >= (int) config('ops.disk_fail_percent') => self::FAIL,
            $used >= (int) config('ops.disk_warn_percent') => self::WARN,
            default => self::OK,
        };

        return $this->result('disk', $label, $status, $detail);
    }

    private function logSizeCheck(): array
    {
        $label = 'ขนาด laravel.log';
        $path = storage_path('logs/laravel.log');
        $size = is_file($path) ? (int) @filesize($path) : 0;

        return $this->result('log_size', $label,
            $size > (int) config('ops.log_warn_mb') * 1024 * 1024 ? self::WARN : self::OK,
            $this->bytes($size).($size > (int) config('ops.log_warn_mb') * 1024 * 1024 ? ' — ตั้ง logrotate (deploy/logrotate)' : ''));
    }

    private function smsCheck(): array
    {
        return $this->sms->isConfigured()
            ? $this->result('sms', 'ผู้ให้บริการ SMS', self::OK, 'ThaiBulkSMS พร้อมส่ง')
            : $this->result('sms', 'ผู้ให้บริการ SMS', self::WARN, 'ยังไม่ได้ตั้งค่า ThaiBulkSMS — SMS จะค้างสถานะรอส่ง');
    }

    /**
     * FCM รับ push ที่เราส่งไหม — ล้มยกชุดเคยเงียบอยู่หลายวันเพราะมีแค่ warning ใน log
     * สองทางใช้โค้ดคนละชุด ทางหนึ่งปกติไม่ได้แปลว่าอีกทางปกติ
     */
    private function pushCheck(string $path, string $label): array
    {
        $key = 'push:'.$path;

        if (blank(config('services.fcm.project_id'))) {
            return $this->result($key, $label, app()->environment('production') ? self::FAIL : self::WARN,
                'FCM_PROJECT_ID ว่าง — ไม่มี push ออกเลย');
        }

        ['accepted' => $accepted, 'failed' => $failed, 'percent' => $percent, 'reason' => $reason]
            = app(PushDeliveryHealth::class)->recent($path);
        $total = $accepted + $failed;

        if ($total === 0) {
            return $this->result($key, $label, self::OK, 'ยังไม่มีการส่งช่วงนี้');
        }

        $detail = 'ล่าสุด FCM รับ '.number_format($accepted).'/'.number_format($total).' เครื่อง'
            .($failed > 0 ? " · ล้ม {$percent}%".($reason ? " ({$reason})" : '') : '');

        $status = match (true) {
            // ส่งไม่กี่เครื่องแล้วเน็ตสะดุดไม่ควรกลายเป็นอีเมล
            $total >= (int) config('ops.push_min_devices') && $percent >= (int) config('ops.push_fail_percent') => self::FAIL,
            $percent >= (int) config('ops.push_warn_percent') => self::WARN,
            default => self::OK,
        };

        return $this->result($key, $label, $status,
            $detail.($status === self::FAIL ? ' — ดู grep "FCM" storage/logs/laravel.log' : ''));
    }

    /**
     * Google Maps (Routes API) ใกล้ชนเพดานรายเดือน — ชนแล้ว ETA ถอยไปใช้เส้นตรง
     * เพดานเริ่มต้น = โควตาฟรี จึงเตือนก่อนถึงตามเปอร์เซ็นต์ใน config/maps.php
     */
    private function mapsBudgetCheck(): array
    {
        $label = 'Google Maps (Routes API)';

        if ((string) config('services.google_maps.api_key', '') === '') {
            return $this->result('maps_budget', $label, self::OK, 'ไม่ได้ตั้งคีย์ — ใช้ค่าประมาณจากเส้นตรง ไม่มีค่าใช้จ่าย');
        }

        $worst = app(MapsUsageMeter::class)->highestMonthlyPercent();
        $detail = $worst['sku']
            ? sprintf('%s ใช้ไป %s/%s (%s%%) ของเพดานเดือนนี้', $worst['sku'], number_format($worst['used']), number_format($worst['cap']), $worst['percent'])
            : 'ยังไม่มีการใช้เดือนนี้';

        // ops:alert ส่งอีเมลเฉพาะ fail — ถึงเกณฑ์เตือนจึงต้องเป็น fail ไม่งั้นไม่มีใครรู้
        if ($worst['percent'] >= 100) {
            return $this->result('maps_budget', $label, self::FAIL, $detail.' — ชนเพดานแล้ว ETA กำลังใช้ค่าประมาณแทน');
        }
        if ($worst['percent'] >= (int) config('maps.alert_percent', 80)) {
            return $this->result('maps_budget', $label, self::FAIL, $detail.' — ใกล้ชนเพดาน ตรวจหน้าแอดมิน "ติดตามรถ GPS"');
        }
        if ($worst['percent'] >= 50) {
            return $this->result('maps_budget', $label, self::WARN, $detail);
        }

        return $this->result('maps_budget', $label, self::OK, $detail);
    }

    /**
     * งบค่าแปลแชทเดือนนี้ (config/chat_translation.php) — ถึง auto_stop_percent
     * แปลอัตโนมัติหยุดเอง ครบเพดานปุ่มกดแปลก็หยุด เตือนก่อนถึงตาม alert_percent
     */
    private function chatTranslateBudgetCheck(): array
    {
        $label = 'งบค่าแปลแชท (Claude)';

        if (blank(config('services.anthropic.key'))) {
            return $this->result('chat_translate_budget', $label, self::OK, 'ไม่ได้ตั้งคีย์ — ไม่มีการแปล ไม่มีค่าใช้จ่าย');
        }

        $meter = app(ChatTranslationMeter::class);
        $percent = $meter->percentOfCap();
        $detail = sprintf('ใช้ไป %s/%s บาท (%s%%) ของเดือนนี้', number_format($meter->monthSpendThb(), 2), number_format($meter->capThb()), $percent);

        if ($percent >= 100) {
            return $this->result('chat_translate_budget', $label, self::FAIL, $detail.' — ครบเพดานแล้ว แปลอัตโนมัติและปุ่มกดแปลหยุดจนขึ้นเดือนใหม่');
        }
        if ($meter->autoPaused()) {
            return $this->result('chat_translate_budget', $label, self::FAIL, $detail.' — พักแปลอัตโนมัติแล้ว (ปุ่มกดแปลยังใช้ได้) เพิ่มเพดานได้ที่ CHAT_TRANSLATE_MONTHLY_CAP_THB');
        }
        if ($percent >= (int) config('chat_translation.alert_percent', 80)) {
            return $this->result('chat_translate_budget', $label, self::FAIL, $detail.' — ใกล้ถึงเกณฑ์พักแปลอัตโนมัติ ตรวจหน้าแอดมิน "แชทช่วยเหลือ"');
        }
        if ($percent >= 50) {
            return $this->result('chat_translate_budget', $label, self::WARN, $detail);
        }

        return $this->result('chat_translate_budget', $label, self::OK, $detail);
    }

    /** งบน้องนำทาง (ผู้ช่วย AI, config/travel_buddy.php) — ครบเพดานน้องนำทางพักแล้วส่งต่อทีมงานจนขึ้นเดือนใหม่ */
    private function travelBuddyBudgetCheck(): array
    {
        $label = 'งบน้องนำทาง (ผู้ช่วย AI)';

        if (blank(config('services.anthropic.key')) || ! config('travel_buddy.enabled', true)) {
            return $this->result('travel_buddy_budget', $label, self::OK, 'ปิดอยู่หรือไม่ได้ตั้งคีย์ — ไม่มีค่าใช้จ่าย');
        }

        $meter = app(TravelBuddyMeter::class);
        $percent = $meter->percentOfCap();
        $detail = sprintf('ใช้ไป %s/%s บาท (%s%%) ของเดือนนี้', number_format($meter->monthSpendThb(), 2), number_format($meter->capThb()), $percent);

        if ($percent >= 100) {
            return $this->result('travel_buddy_budget', $label, self::FAIL, $detail.' — ครบเพดานแล้ว น้องนำทางพักและส่งลูกค้าไปคุยกับทีมงานจนขึ้นเดือนใหม่ เพิ่มเพดานได้ที่ TRAVEL_BUDDY_MONTHLY_CAP_THB');
        }
        if ($percent >= (int) config('travel_buddy.alert_percent', 80)) {
            return $this->result('travel_buddy_budget', $label, self::FAIL, $detail.' — ใกล้ครบเพดาน ตรวจการ์ดบนหน้าแอดมิน "แชทช่วยเหลือ"');
        }
        if ($percent >= 50) {
            return $this->result('travel_buddy_budget', $label, self::WARN, $detail);
        }

        return $this->result('travel_buddy_budget', $label, self::OK, $detail);
    }

    /** งบค่าโทรในแอป (Agora, config/chat_calls.php) — ครบเพดานปุ่มโทรในแอปพักจนขึ้นเดือนใหม่ */
    private function chatCallBudgetCheck(): array
    {
        $label = 'งบค่าโทรในแอป (Agora)';

        if (! ChatCallService::configured()) {
            return $this->result('chat_call_budget', $label, self::OK, 'ไม่ได้ตั้งคีย์ Agora — ไม่มีการโทรในแอป ไม่มีค่าใช้จ่าย');
        }

        $calls = app(ChatCallService::class);
        $percent = $calls->percentOfCap();
        $detail = sprintf('ใช้ไป %s/%s บาท (%s%%, %s นาที) ของเดือนนี้', number_format($calls->monthSpendThb(), 2), number_format($calls->capThb()), $percent, number_format($calls->monthMinutes()));

        if ($percent >= 100) {
            return $this->result('chat_call_budget', $label, self::FAIL, $detail.' — ครบเพดานแล้ว ปุ่มโทรในแอปพักจนขึ้นเดือนใหม่ เพิ่มเพดานได้ที่ CHAT_CALL_MONTHLY_CAP_THB');
        }
        if ($percent >= (int) config('chat_calls.alert_percent', 80)) {
            return $this->result('chat_call_budget', $label, self::FAIL, $detail.' — ใกล้ครบเพดาน');
        }
        if ($percent >= 50) {
            return $this->result('chat_call_budget', $label, self::WARN, $detail);
        }

        return $this->result('chat_call_budget', $label, self::OK, $detail);
    }

    private function realtimeCheck(): array
    {
        $probe = $this->probeRealtime();

        return $this->result('realtime', 'อัปเดตสด (Reverb)', $probe['status'],
            $probe['hint'] ? $probe['detail'].' — '.$probe['hint'] : $probe['detail']);
    }

    /**
     * ส่ง event ทดสอบเข้า Reverb จริง ๆ ทางเดียวกับที่ event แชต/ที่นั่ง/ชำระเงินใช้
     *
     * ถ้าส่งไม่ได้ ทุก event ที่ broadcast ล้มเหลวในคิวทั้งหมด (เคยเกิด 2026-10-12)
     * แอปยังใช้ได้ปกติ แค่ข้อความแชตไม่เด้ง ผังที่นั่งไม่อัปเดตจนกว่าจะรีเฟรช
     * ใช้ทั้ง ops:doctor และ reverb:check
     *
     * @return array{status: string, detail: string, hint: ?string, target: ?string}
     */
    public function probeRealtime(): array
    {
        $name = (string) config('broadcasting.default');
        $config = (array) config("broadcasting.connections.{$name}", []);
        $driver = $config['driver'] ?? $name;

        if (! in_array($driver, ['reverb', 'pusher'], true)) {
            return [
                'status' => self::WARN,
                'detail' => "ปิดอยู่ (BROADCAST_CONNECTION = {$name})",
                'hint' => app()->environment('production') ? 'แชตและผังที่นั่งจะไม่อัปเดตสด' : null,
                'target' => null,
            ];
        }

        $options = (array) ($config['options'] ?? []);
        $target = $driver === 'reverb'
            ? sprintf('%s://%s:%s', $options['scheme'] ?? 'https', $options['host'] ?? '—', $options['port'] ?? '—')
            : 'Pusher';

        // timeout สั้น — ops:alert รันทุก 10 นาทีแบบ synchronous ห้ามค้างนาน
        $config['options'] = ['timeout' => 5] + $options;
        $config['client_options'] = ['connect_timeout' => 3] + (array) ($config['client_options'] ?? []);

        try {
            app(BroadcastManager::class)->pusher($config)
                ->trigger('ops-health', 'probe', [
                    'at' => now()->timestamp,
                    'pad' => str_repeat('x', self::REALTIME_PROBE_BYTES),
                ]);
        } catch (\Throwable $e) {
            return [
                'status' => self::FAIL,
                'detail' => "ส่งไป {$target} ไม่ได้: ".mb_strimwidth(trim(strip_tags($e->getMessage())), 0, 160, '…'),
                'hint' => $this->realtimeHint((int) $e->getCode(), $e->getMessage()),
                'target' => $target,
            ];
        }

        return ['status' => self::OK, 'detail' => "ส่งถึง {$target}", 'hint' => null, 'target' => $target];
    }

    /** แปลง error ของการ publish เป็นสิ่งที่ต้องไปแก้ */
    private function realtimeHint(int $status, string $message): string
    {
        return match (true) {
            $status === 401, $status === 403 => 'Reverb ปฏิเสธลายเซ็น: REVERB_APP_ID/KEY/SECRET ใน .env ไม่ตรงกับที่ Reverb ตัวที่รันอยู่ใช้ (แก้ .env แล้วต้อง sudo supervisorctl restart \'reverb:*\' ด้วย)',
            $status === 404, $status === 405 => 'มีเซิร์ฟเวอร์ตอบแต่ไม่ใช่ Reverb (มักเป็น nginx ที่ไม่ได้ส่ง /apps/ ต่อให้) — ฝั่ง Laravel ควรชี้ตรงไป REVERB_HOST=127.0.0.1 REVERB_PORT=8080 REVERB_SCHEME=http',
            $status === 400 && str_contains($message, 'HTTPS port') => 'ส่ง http ไปพอร์ต https: REVERB_SCHEME ไม่ตรงกับ REVERB_PORT — ฝั่ง Laravel ควรชี้ตรงไป REVERB_HOST=127.0.0.1 REVERB_PORT=8080 REVERB_SCHEME=http',
            $status === 413 => 'Reverb ที่รันอยู่ยังรับ event ได้ไม่ถึง '.number_format(self::REALTIME_PROBE_BYTES).' ไบต์ (แชตรอบคนเยอะจะไม่เด้ง) — เพดานอยู่ที่ max_request_size ใน config/reverb.php ซึ่ง Reverb อ่านตอนเริ่มเท่านั้น: sudo supervisorctl restart \'reverb:*\'',
            $status >= 500 => 'Reverb ตอบ error — ดู log ของ supervisor reverb',
            str_contains($message, 'SSL') || str_contains($message, 'certificate') => 'TLS ไม่ผ่าน — ถ้า Reverb อยู่เครื่องเดียวกัน ให้ชี้ตรงไป REVERB_HOST=127.0.0.1 REVERB_PORT=8080 REVERB_SCHEME=http',
            default => 'ต่อไม่ติด: Reverb ไม่ได้รัน (sudo supervisorctl status \'reverb:*\') หรือ REVERB_HOST/PORT ใน .env ชี้ผิดที่ — ฝั่ง Laravel ควรชี้ตรงไป 127.0.0.1:8080 http',
        };
    }

    private function heartbeatCheck(): array
    {
        return filled(config('ops.heartbeat_url'))
            ? $this->result('heartbeat', 'เฝ้าจากภายนอก (heartbeat)', self::OK, 'ตั้งค่าแล้ว')
            : $this->result('heartbeat', 'เฝ้าจากภายนอก (heartbeat)', self::WARN, 'ยังไม่ได้ตั้ง HEARTBEAT_URL — ถ้าเครื่องล่มทั้งเครื่องจะไม่มีใครเตือน');
    }

    /** การแจ้งเตือนเองต้องไม่เงียบ — ไม่มีผู้รับ หรือไม่ได้อยู่บน production = ไม่มีใครรู้ */
    private function alertingCheck(): array
    {
        $label = 'อีเมลแจ้งเตือนทีมงาน (ops:alert)';

        if (! app()->environment('production')) {
            return $this->result('alerting', $label, self::WARN,
                'APP_ENV = '.app()->environment().' — ops:alert ทำงานเฉพาะ production');
        }

        $to = $this->alertRecipients();

        return $to === []
            ? $this->result('alerting', $label, self::WARN, 'ไม่มีผู้รับ — ตั้ง OPS_ALERT_EMAILS ใน .env')
            : $this->result('alerting', $label, self::OK, 'ส่งถึง '.implode(', ', $to));
    }

    private function result(string $key, string $label, string $status, string $detail): array
    {
        return compact('key', 'label', 'status', 'detail');
    }

    private function ago(int $seconds): string
    {
        return Carbon::now()->subSeconds(max(0, $seconds))->locale('th')->diffForHumans();
    }

    private function bytes(float|int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 1).' '.$units[$i];
    }
}
