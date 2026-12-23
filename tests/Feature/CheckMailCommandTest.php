<?php

namespace Tests\Feature;

use App\Mail\BookingCreatedMail;
use App\Models\Booking;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * mail:check — ต้องชี้ได้ว่าเมลไม่ออกเพราะขั้นไหน โดยไม่ต้องเข้าไปไล่ Horizon เอง
 */
class CheckMailCommandTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void
    {
        Role::findOrCreate('admin', 'web');
        User::factory()->create(['email' => 'boss@example.com'])->assignRole('admin');
    }

    public function test_a_log_mailer_is_reported_as_not_sending(): void
    {
        config(['mail.default' => 'log']);
        $this->admin();

        $this->artisan('mail:check')
            ->expectsOutputToContain('ไม่ได้ส่งออกจริง')
            ->assertFailed();
    }

    public function test_placeholder_brevo_credentials_are_caught(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 1,
            'mail.mailers.smtp.username' => 'your-brevo-smtp-login@email.com',
            'mail.mailers.smtp.password' => 'your-brevo-smtp-key',
        ]);
        $this->admin();

        $this->artisan('mail:check')
            ->expectsOutputToContain('ค่าตัวอย่าง')
            ->assertFailed();
    }

    public function test_failed_mail_jobs_are_listed_with_their_error(): void
    {
        config(['mail.default' => 'array']);
        $this->admin();

        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => json_encode([
                'displayName' => 'App\\Mail\\BookingCreatedMail',
                'data' => ['commandName' => 'Illuminate\\Mail\\SendQueuedMailable'],
            ]),
            'exception' => "Symfony\\Component\\Mailer\\Exception\\TransportException: Failed to authenticate on SMTP server with username \"x\" using the following authenticators: \"LOGIN\", \"PLAIN\". 535 5.7.8 Authentication failed\n#0 trace",
            'failed_at' => now()->subHour(),
        ]);

        $this->artisan('mail:check')
            ->expectsOutputToContain('เมลส่งล้มเหลว 1 ฉบับ')
            ->expectsOutputToContain('BookingCreatedMail×1')
            ->expectsOutputToContain('535 5.7.8 Authentication failed')
            ->assertFailed();
    }

    public function test_missing_admin_recipients_are_reported(): void
    {
        config(['mail.default' => 'array']);
        Role::findOrCreate('admin', 'web');
        // แอดมินที่ไม่มีอีเมล ไม่นับเป็นผู้รับ
        User::factory()->create(['email' => ''])->assignRole('admin');

        $this->artisan('mail:check')
            ->expectsOutputToContain('ไม่มีบัญชี role admin ที่มีอีเมล')
            ->assertFailed();
    }

    public function test_test_mail_goes_out_when_everything_is_fine(): void
    {
        config(['mail.default' => 'array']);
        $this->admin();

        // array mailer ไม่ใช่ log/smtp จึงผ่านทุกขั้น และรับเมลทดสอบไว้ในหน่วยความจำ
        $this->artisan('mail:check', ['--to' => 'me@example.com'])
            ->expectsOutputToContain('ส่งเมลทดสอบถึง me@example.com แล้ว')
            ->assertSuccessful();
    }

    public function test_mail_for_deleted_rows_is_not_a_problem_and_is_not_retried(): void
    {
        config(['mail.default' => 'array']);
        $this->admin();

        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => json_encode([
                'displayName' => 'App\\Mail\\BookingCreatedMail',
                'data' => ['commandName' => 'Illuminate\\Mail\\SendQueuedMailable'],
            ]),
            'exception' => "Illuminate\\Database\\Eloquent\\ModelNotFoundException: No query results for model [App\\Models\\Booking].\n#0 trace",
            'failed_at' => now()->subHour(),
        ]);

        $this->artisan('mail:check', ['--retry' => true])
            ->expectsOutputToContain('ถูกลบไปแล้ว')
            ->expectsOutputToContain('ไม่มีเมลให้ส่งซ้ำ')
            ->assertSuccessful();

        $this->assertSame(1, DB::table('failed_jobs')->count());
    }

    /**
     * เหตุจริง 2026-12-23: เมลล้มเพราะ DNS แล้วใบจองหนึ่งถูกลบทีหลัง — queue:retry
     * คลี่งานของใบนั้นไม่ออก และเคยทำให้ฉบับที่เหลือทั้งชุดไม่ถูกส่ง
     */
    public function test_retry_skips_mail_whose_booking_was_deleted_and_sends_the_rest(): void
    {
        config(['mail.default' => 'array']);
        $this->admin();

        $kept = $this->booking('keep-trip');
        $deleted = $this->booking('gone-trip');

        $keptId = $this->failedMail($kept);
        $deletedId = $this->failedMail($deleted);
        $deleted->delete();

        $this->artisan('mail:check', ['--retry' => true])
            ->expectsOutputToContain('ส่ง 1 ฉบับกลับเข้าคิวแล้ว')
            ->expectsOutputToContain('ถูกลบไปแล้ว')
            ->assertSuccessful();

        $this->assertFalse(DB::table('failed_jobs')->where('uuid', $keptId)->exists());
        $this->assertTrue(DB::table('failed_jobs')->where('uuid', $deletedId)->exists());
    }

    private function booking(string $slug): Booking
    {
        $trip = Trip::create([
            'title' => $slug, 'slug' => $slug, 'type' => 'trekking', 'location' => 'Khao Yai',
            'difficulty' => 'easy', 'duration_days' => 2, 'max_participants' => 10,
            'price_per_person' => 1500, 'status' => 'active',
        ]);

        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now()->addMonth()->toDateString(),
            'return_date' => now()->addMonth()->addDay()->toDateString(),
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
        ]);

        return Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => User::factory()->create()->id,
            'schedule_id' => $schedule->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'pending',
            'total_amount' => 1500,
        ]);
    }

    /** แถว failed_jobs หน้าตาเดียวกับที่ Horizon เขียนเมื่อ SMTP หา host ไม่เจอ */
    private function failedMail(Booking $booking): string
    {
        $uuid = (string) Str::uuid();
        $job = new SendQueuedMailable(new BookingCreatedMail($booking));

        DB::table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => 'sync',
            'queue' => 'default',
            'payload' => json_encode([
                'uuid' => $uuid,
                'displayName' => BookingCreatedMail::class,
                'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
                'attempts' => 3,
                'data' => ['commandName' => SendQueuedMailable::class, 'command' => serialize($job)],
            ]),
            'exception' => 'Symfony\\Component\\Mailer\\Exception\\TransportException: Connection could not be established with host "smtp-relay.brevo.com:587": getaddrinfo failed',
            'failed_at' => now()->subHour(),
        ]);

        return $uuid;
    }
}
