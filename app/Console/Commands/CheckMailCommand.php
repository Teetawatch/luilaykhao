<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;

/**
 * ตรวจว่าอีเมลของระบบออกได้จริง และถ้าไม่ออก ติดที่ขั้นไหน
 *
 * อีเมลทุกฉบับ (App\Mail\QueuedMail) ไปทางคิว: MailService แค่ "ฝากงาน" แล้วจบ
 * ความผิดพลาดตอนส่งจริงจึงไม่เข้า try/catch ของ MailService และไม่เข้า log ปกติ
 * — ไปจบเป็น failed job เงียบ ๆ ส่วนลูกค้าและแอดมินแค่ไม่ได้เมล คำสั่งนี้ไล่ทีละขั้น:
 *
 *   1. ตั้งค่า mailer (log/array = ไม่ได้ส่งจริง, รหัส Brevo ยังเป็นค่าตัวอย่าง)
 *   2. คิว: มีคนรับงานไหม งานเมลค้างกี่ฉบับ
 *   3. failed jobs ของเมลย้อนหลัง พร้อมข้อความ error ตัวจริงจาก SMTP
 *   4. ผู้รับฝั่งแอดมิน (เมล "การจองใหม่" ส่งถึงบัญชี role admin ที่มีอีเมล)
 *   5. ต่อ SMTP + login จริง (ไม่ส่งเมล)
 *
 * `--to=<email>` ส่งเมลทดสอบจริงแบบไม่ผ่านคิว · `--retry` ส่งเมลที่ล้มเหลวซ้ำ
 * (เฉพาะงานเมล ไม่แตะ failed job อื่น)
 */
class CheckMailCommand extends Command
{
    protected $signature = 'mail:check
        {--to= : ส่งเมลทดสอบจริงถึงที่อยู่นี้ (ไม่ผ่านคิว)}
        {--days=7 : ย้อนดู failed jobs ของเมลกี่วัน}
        {--retry : ส่งเมลที่ล้มเหลวในช่วง --days ซ้ำ (หลังแก้ต้นเหตุแล้ว)}';

    protected $description = 'Find out why emails are not going out: mailer config, queue, failed mail jobs, admin recipients, SMTP login.';

    /** ตอนนี้ยังส่งเมลไม่ได้ (ตั้งค่า/คิว/SMTP/ผู้รับ) */
    private bool $broken = false;

    /** มีเมลเก่าที่ล้มค้างอยู่ — ส่งซ้ำได้เมื่อขั้นอื่นผ่านแล้ว */
    private bool $pendingMail = false;

    public function handle(): int
    {
        $this->line('');
        $this->checkConfig();
        $this->checkQueue();
        $failed = $this->checkFailedMail();
        $this->checkAdminRecipients();
        $this->checkSmtpLogin();

        if ($to = $this->option('to')) {
            $this->sendTest((string) $to);
        }

        if ($this->option('retry')) {
            $this->retryFailed($failed);
        }

        $this->line('');

        if ($this->broken) {
            $this->error('พบปัญหา — แก้ตามบรรทัด ✗ ด้านบน แล้วรัน php artisan mail:check --retry เพื่อส่งเมลที่ตกค้าง');

            return self::FAILURE;
        }

        if ($this->pendingMail) {
            $this->warn('ส่งเมลได้แล้ว แต่ยังมีเมลเก่าที่ล้มค้างอยู่ — รัน php artisan mail:check --retry เพื่อส่งซ้ำ');

            return self::FAILURE;
        }

        $this->info('ทุกขั้นผ่าน');

        return self::SUCCESS;
    }

    private function checkConfig(): void
    {
        $mailer = (string) config('mail.default');
        $config = (array) config("mail.mailers.{$mailer}", []);
        $transport = (string) ($config['transport'] ?? $mailer);

        $this->line('  Mailer          '.$mailer.($transport !== $mailer ? " ({$transport})" : ''));
        $this->line('  ผู้ส่ง (From)      '.(config('mail.from.address') ?: '—').' / '.(config('mail.from.name') ?: '—'));

        if ($transport === 'log') {
            $this->fail_("MAIL_MAILER={$mailer} — เมลถูกเขียนลง log ไม่ได้ส่งออกจริง ตั้ง MAIL_MAILER=smtp ใน .env");

            return;
        }

        if ($transport === 'array') {
            // ใช้ในเทสต์เท่านั้น — ไม่มีใครตั้งค่านี้บนเซิร์ฟเวอร์จริง
            $this->warn('  ! MAIL_MAILER=array — เมลเก็บไว้ในหน่วยความจำ ไม่ได้ส่งออกจริง');

            return;
        }

        if (blank(config('mail.from.address'))) {
            $this->fail_('MAIL_FROM_ADDRESS ว่าง — SMTP จะปฏิเสธเมลที่ไม่มีผู้ส่ง');
        }

        if ($transport !== 'smtp') {
            return;
        }

        $this->line('  SMTP            '.($config['host'] ?? '—').':'.($config['port'] ?? '—'));

        $username = (string) ($config['username'] ?? '');
        $password = (string) ($config['password'] ?? '');

        if ($username === '' || $password === '') {
            $this->fail_('MAIL_USERNAME / MAIL_PASSWORD ว่าง — Brevo ต้อง login ก่อนส่ง');
        } elseif (Str::contains($username.$password, ['your-brevo', 'your-smtp', 'example'])) {
            $this->fail_('MAIL_USERNAME / MAIL_PASSWORD ยังเป็นค่าตัวอย่างจาก .env.example — ใส่ SMTP login/key จริงจาก Brevo');
        } else {
            $this->line('  Login           '.$username.' (รหัสตั้งไว้แล้ว)');
        }
    }

    private function checkQueue(): void
    {
        $connection = (string) config('queue.default');
        $this->line('  คิว              '.$connection);

        if ($connection === 'sync') {
            $this->warn('  ! QUEUE_CONNECTION=sync — เมลส่งระหว่างคำขอ ไม่ผ่าน Horizon (ข้ามขั้นคิว)');

            return;
        }

        try {
            $queue = app('queue')->connection($connection);
            $pending = (int) $queue->size('default');
        } catch (\Throwable $e) {
            $this->fail_('อ่านคิวไม่ได้ (Redis?): '.$e->getMessage().' — MailService ฝากงานเมลไม่ได้ ดู log "Failed to send"');

            return;
        }

        $horizonUp = $this->horizonRunning();

        if ($horizonUp === false) {
            $this->fail_("Horizon ไม่ได้ทำงาน — เมลทุกฉบับค้างในคิว default ({$pending} งาน) ไม่มีใครหยิบไปส่ง: sudo supervisorctl start luilaykhao-horizon");

            return;
        }

        $this->ok_("คิว default ค้าง {$pending} งาน".($horizonUp ? ' · Horizon ทำงานอยู่' : ''));
    }

    /** null = อ่านสถานะไม่ได้ (ไม่ได้ติดตั้ง/ไม่ใช่ redis) */
    private function horizonRunning(): ?bool
    {
        if (! class_exists(MasterSupervisorRepository::class)) {
            return null;
        }

        try {
            $masters = app(MasterSupervisorRepository::class)->all();
        } catch (\Throwable) {
            return null;
        }

        return ! empty($masters)
            && ! collect($masters)->contains(fn ($master) => $master->status === 'paused');
    }

    /**
     * @return list<string> uuid ของ failed job ที่เป็นเมล
     */
    private function checkFailedMail(): array
    {
        $days = max(1, (int) $this->option('days'));

        try {
            $rows = DB::table(config('queue.failed.table', 'failed_jobs'))
                ->where('failed_at', '>=', now()->subDays($days))
                ->where('payload', 'like', '%SendQueuedMailable%')
                ->orderByDesc('failed_at')
                ->get(['uuid', 'payload', 'exception', 'failed_at']);
        } catch (\Throwable $e) {
            $this->warn('  ! อ่านตาราง failed_jobs ไม่ได้: '.$e->getMessage());

            return [];
        }

        if ($rows->isEmpty()) {
            $this->ok_("ไม่มีเมลที่ส่งล้มเหลวใน {$days} วัน");

            return [];
        }

        // เมลของแถวที่ถูกลบไปแล้ว (เช่นใบจองที่แอดมินลบก่อนคิวหยิบไปส่ง) ไม่มีอะไร
        // ให้ส่งแล้ว — ส่งซ้ำก็ล้มซ้ำ จึงไม่นับเป็นปัญหาและไม่ส่งซ้ำ
        [$gone, $retryable] = $rows->partition(
            fn ($row) => str_contains((string) $row->exception, 'ModelNotFoundException')
                // ล้มด้วยเหตุอื่น (เช่น SMTP) แต่ใบจองถูกลบไปทีหลัง — ส่งซ้ำไม่ได้แล้วเหมือนกัน
                || $this->modelIsGone((string) $row->payload),
        );

        $summary = "เมลส่งล้มเหลว {$rows->count()} ฉบับใน {$days} วัน (ล่าสุด {$rows->first()->failed_at})";
        if ($retryable->isEmpty()) {
            $this->warn('  ! '.$summary);
        } else {
            // ของเก่าที่ล้มไปแล้ว ไม่ได้แปลว่าตอนนี้ยังส่งไม่ได้ — ขั้น SMTP ด้านล่างเป็นคนตัดสิน
            $this->pendingMail = true;
            $this->error('  ✗ '.$summary);
        }

        // ฉบับไหนพังบ้าง และพังด้วยอะไร — สาเหตุเดียวกันมักซ้ำทุกฉบับ จึงรวมกลุ่ม
        $rows->groupBy(fn ($row) => $this->firstLine((string) $row->exception))
            ->sortByDesc(fn ($group) => $group->count())
            ->take(5)
            ->each(function ($group, $error) {
                $kinds = $group->map(fn ($row) => class_basename((string) (json_decode($row->payload, true)['displayName'] ?? '?')))
                    ->countBy()
                    ->map(fn ($n, $name) => "{$name}×{$n}")
                    ->implode(', ');

                $this->line("      {$group->count()} ฉบับ · {$kinds}");
                $this->line('      → '.$error);
            });

        if ($gone->isNotEmpty()) {
            $this->line("      ({$gone->count()} ฉบับเป็นของข้อมูลที่ถูกลบไปแล้ว — ไม่ต้องทำอะไร และ --retry จะข้าม)");
        }

        return $retryable->pluck('uuid')->filter()->values()->all();
    }

    private function checkAdminRecipients(): void
    {
        try {
            $admins = User::role('admin')->whereNotNull('email')->where('email', '!=', '')->count();
        } catch (\Throwable $e) {
            $this->warn('  ! นับบัญชีแอดมินไม่ได้: '.$e->getMessage());

            return;
        }

        if ($admins === 0) {
            $this->fail_('ไม่มีบัญชี role admin ที่มีอีเมล — เมล "การจองใหม่" ถึงแอดมินจะไม่ถูกส่งเลย');

            return;
        }

        $this->ok_("เมลแจ้งแอดมินส่งถึง {$admins} บัญชี (role admin)");
    }

    private function checkSmtpLogin(): void
    {
        try {
            $transport = Mail::mailer()->getSymfonyTransport();
        } catch (\Throwable $e) {
            $this->fail_('สร้างตัวส่งเมลไม่ได้: '.$e->getMessage());

            return;
        }

        if (! $transport instanceof SmtpTransport) {
            return;
        }

        try {
            $transport->start();
            $transport->stop();
        } catch (\Throwable $e) {
            $this->fail_('ต่อ/ล็อกอิน SMTP ไม่ผ่าน: '.$this->firstLine($e->getMessage()));
            $this->line('      '.$this->smtpHint($e->getMessage()));

            return;
        }

        $this->ok_('ต่อ SMTP และล็อกอินผ่าน');
    }

    private function sendTest(string $to): void
    {
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->fail_("--to={$to} ไม่ใช่อีเมล");

            return;
        }

        try {
            // ส่งตรงไม่ผ่านคิว — ผลที่เห็นคือผลจาก SMTP จริง ๆ
            Mail::html(
                '<p>ทดสอบการส่งอีเมลจากระบบลุยเลเขา — ถ้าเห็นข้อความนี้ แปลว่าการตั้งค่า SMTP ใช้ได้</p>',
                fn ($message) => $message->to($to)->subject('ทดสอบอีเมล - Luilaykhao'),
            );
        } catch (\Throwable $e) {
            $this->fail_('ส่งเมลทดสอบไม่สำเร็จ: '.$this->firstLine($e->getMessage()));
            $this->line('      '.$this->smtpHint($e->getMessage()));

            return;
        }

        $this->ok_("ส่งเมลทดสอบถึง {$to} แล้ว — ถ้าไม่เห็นในกล่อง ให้ดูถังขยะ และหน้า Transactional logs ของ Brevo");
    }

    /** @param  list<string>  $uuids */
    private function retryFailed(array $uuids): void
    {
        if ($uuids === []) {
            $this->line('  --retry: ไม่มีเมลให้ส่งซ้ำ');

            return;
        }

        if ($this->broken && ! $this->confirm('ยังมีขั้นที่ไม่ผ่าน ส่งซ้ำตอนนี้อาจล้มอีก — ส่งซ้ำ '.count($uuids).' ฉบับเลยไหม', false)) {
            return;
        }

        $sent = 0;
        $gone = 0;
        $errors = [];

        // ทีละฉบับ: queue:retry คลี่ตัวงานออกมาก่อนส่งกลับเข้าคิว ซึ่งโหลดใบจองจาก
        // ฐานข้อมูลด้วย — ฉบับของใบจองที่ถูกลบไปหลังเมลล้ม จะโยน
        // ModelNotFoundException และเคยทำให้ฉบับที่เหลือทั้งชุดไม่ถูกส่ง
        foreach ($uuids as $uuid) {
            $payload = (string) DB::table(config('queue.failed.table', 'failed_jobs'))->where('uuid', $uuid)->value('payload');

            if ($this->modelIsGone($payload)) {
                $gone++;

                continue;
            }

            try {
                Artisan::call('queue:retry', ['id' => [$uuid]]);
                $sent++;
            } catch (\Throwable $e) {
                $errors[] = $this->firstLine($e->getMessage());
            }
        }

        if ($sent > 0) {
            $this->ok_("ส่ง {$sent} ฉบับกลับเข้าคิวแล้ว");
        }

        if ($gone > 0) {
            $this->line("      ข้าม {$gone} ฉบับ — ใบจอง/ข้อมูลของเมลนั้นถูกลบไปแล้ว ไม่มีอะไรให้ส่ง");
        }

        if ($errors !== []) {
            $this->error('  ✗ ส่งซ้ำไม่ได้ '.count($errors).' ฉบับ: '.implode(' · ', array_unique($errors)));

            return;
        }

        $this->pendingMail = false;
    }

    /**
     * ข้อมูลที่เมลฉบับนี้ใช้ ถูกลบไปแล้วหรือยัง — คลี่ตัวงานแบบเดียวกับ queue:retry
     * (SerializesModels โหลดแถวกลับมา) แล้วดูว่าโยน ModelNotFoundException ไหม
     */
    private function modelIsGone(string $payload): bool
    {
        $command = json_decode($payload, true)['data']['command'] ?? null;

        if (! is_string($command)) {
            return false;
        }

        try {
            unserialize(str_starts_with($command, 'O:') ? $command : decrypt($command));
        } catch (ModelNotFoundException) {
            return true;
        } catch (\Throwable) {
            // คลี่ไม่ออกด้วยเหตุอื่น — ให้ queue:retry ลองเองแล้วรายงานผล
        }

        return false;
    }

    private function smtpHint(string $message): string
    {
        $m = Str::lower($message);

        return match (true) {
            Str::contains($m, ['535', 'authentication', 'auth', 'credentials', 'password']) => 'คำใบ้: login/SMTP key ผิดหรือถูกเปลี่ยน — สร้าง SMTP key ใหม่ใน Brevo แล้วใส่ MAIL_PASSWORD จากนั้น php artisan config:cache และ horizon:terminate',
            Str::contains($m, ['sender', 'not valid', 'not verified', 'unauthorized sender']) => 'คำใบ้: ผู้ส่ง MAIL_FROM_ADDRESS ไม่ได้ยืนยันใน Brevo (Senders & Domains)',
            Str::contains($m, ['quota', 'limit', 'credits', 'suspend', 'blocked', 'deactivat']) => 'คำใบ้: บัญชี Brevo ถูกระงับหรือโควตาเมล/วันหมด — ดูหน้า Brevo account',
            // smtp-relay.brevo.com เคยหายจาก DNS ของ Brevo เอง (2026-12) — ชื่อเดิม
            // smtp-relay.sendinblue.com ยังชี้ไปที่ relay เดียวกัน ใช้ login/key เดิมได้
            Str::contains($m, ['getaddrinfo', 'name or service not known', 'no address associated']) => 'คำใบ้: ชื่อ MAIL_HOST หาใน DNS ไม่เจอ — ถ้าเป็น smtp-relay.brevo.com ให้เปลี่ยนเป็น MAIL_HOST=smtp-relay.sendinblue.com (relay เดียวกัน login เดิม) แล้ว config:cache + horizon:terminate',
            Str::contains($m, ['timed out', 'timeout', 'connection refused', 'could not be established', 'getaddrinfo']) => 'คำใบ้: เซิร์ฟเวอร์ต่อ SMTP ไม่ได้ (firewall/พอร์ต 587 ถูกบล็อก หรือ MAIL_HOST ผิด)',
            default => 'คำใบ้: ดูข้อความ error เต็มที่ /horizon/failed',
        };
    }

    private function firstLine(string $text): string
    {
        return Str::limit(trim(strtok($text, "\n") ?: $text), 220);
    }

    private function ok_(string $message): void
    {
        $this->info('  ✓ '.$message);
    }

    private function fail_(string $message): void
    {
        $this->broken = true;
        $this->error('  ✗ '.$message);
    }
}
