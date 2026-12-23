<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\BookingPassenger;
use App\Models\SchedulePickupPoint;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\Wallet\AppleWalletPassBuilder;
use App\Services\Wallet\GoogleWalletPassBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;
use ZipArchive;

/**
 * บัตรขึ้นรถใน Apple Wallet / Google Wallet — ปิดจนกว่าจะตั้งค่า, ใครได้บัตรใบไหน
 * ตาม CheckInPassService, .pkpass ลงนามถูกรูปแบบ, ลิงก์ Google เป็น JWT ที่ตรวจลายเซ็นได้
 */
class WalletPassTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private string $googlePublicKey = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/llk-wallet-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);

        parent::tearDown();
    }

    public function test_wallet_is_off_until_configured(): void
    {
        [$owner, $booking] = $this->bookingWith(['เอ']);

        $this->actingAs($owner, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}")
            ->assertOk()
            ->assertJsonPath('data.wallet_passes', ['apple' => false, 'google' => false]);

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v1/bookings/{$booking->booking_ref}/wallet-pass", ['platform' => 'apple'])
            ->assertStatus(503);
    }

    public function test_owner_downloads_a_signed_pkpass_for_the_group(): void
    {
        $this->configureApple();
        [$owner, $booking] = $this->bookingWith(['เอ', 'บี'], withPoint: true);

        $this->actingAs($owner, 'sanctum')
            ->getJson("/api/v1/bookings/{$booking->booking_ref}")
            ->assertJsonPath('data.wallet_passes.apple', true)
            ->assertJsonPath('data.wallet_passes.google', false);

        $url = $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v1/bookings/{$booking->booking_ref}/wallet-pass", ['platform' => 'apple'])
            ->assertOk()
            ->json('data.url');

        $this->assertStringContainsString('/wallet/apple/', $url);
        $this->assertStringContainsString('signature=', $url);

        $response = $this->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.apple.pkpass');

        $files = $this->unzip($response->getContent());

        foreach (['pass.json', 'manifest.json', 'signature', 'icon.png', 'logo.png'] as $name) {
            $this->assertArrayHasKey($name, $files, $name);
        }

        // manifest = SHA-1 ของทุกไฟล์ ยกเว้นตัวมันเองและลายเซ็น
        $manifest = json_decode($files['manifest.json'], true);
        $this->assertEqualsCanonicalizing(array_diff(array_keys($files), ['manifest.json', 'signature']), array_keys($manifest));
        foreach ($manifest as $name => $sha1) {
            $this->assertSame(sha1($files[$name]), $sha1, $name);
        }

        // ลายเซ็น PKCS#7 แนบทั้งใบรับรองของเราและ WWDR
        $pem = "-----BEGIN PKCS7-----\n".chunk_split(base64_encode($files['signature']), 64, "\n")."-----END PKCS7-----\n";
        $certs = [];
        $this->assertTrue(openssl_pkcs7_read($pem, $certs));
        $this->assertCount(2, $certs);

        $pass = json_decode($files['pass.json'], true);
        $this->assertSame('pass.com.luilaykhao.test', $pass['passTypeIdentifier']);
        $this->assertSame('TEAM123456', $pass['teamIdentifier']);
        $this->assertSame($booking->qr_code, $pass['barcodes'][0]['message']);
        $this->assertSame($booking->booking_ref, $pass['barcodes'][0]['altText']);
        $this->assertSame('ทั้งกลุ่ม 2 คน', $pass['eventTicket']['secondaryFields'][0]['value']);
        $this->assertSame('05:30 น.', $pass['eventTicket']['secondaryFields'][1]['value']);
        $this->assertSame('สยามพารากอน', $pass['eventTicket']['auxiliaryFields'][0]['value']);
        // เวลาไทยจริง ไม่ใช่ตัวเลขเดียวกันในกรอบ UTC
        $this->assertSame(now()->addDay()->format('Y-m-d').'T05:30:00+07:00', $pass['relevantDate']);
        $this->assertEqualsWithDelta(13.746, $pass['locations'][0]['latitude'], 0.0001);
        $this->assertTrue($pass['sharingProhibited']);
    }

    public function test_a_linked_friend_only_gets_their_own_pass(): void
    {
        $this->configureApple();
        [, $booking, $passengers] = $this->bookingWith(['เอ', 'บี']);
        $friend = User::factory()->create();
        $this->member($booking, $friend, $passengers[1]);

        $ask = fn (array $body) => $this->actingAs($friend, 'sanctum')
            ->postJson("/api/v1/bookings/{$booking->booking_ref}/wallet-pass", ['platform' => 'apple', ...$body]);

        $url = $ask(['passenger_id' => $passengers[1]->id])->assertOk()->json('data.url');
        $ask(['passenger_id' => $passengers[0]->id])->assertNotFound();
        $ask([])->assertNotFound();

        $pass = json_decode($this->unzip($this->get($url)->assertOk()->getContent())['pass.json'], true);
        $this->assertSame($passengers[1]->getAttribute('qr_code'), $pass['barcodes'][0]['message']);
        $this->assertSame('บี', $pass['eventTicket']['secondaryFields'][0]['value']);

        // คนนอกใบจองไม่ได้อะไรเลย
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson("/api/v1/bookings/{$booking->booking_ref}/wallet-pass", ['platform' => 'apple'])
            ->assertNotFound();
    }

    public function test_the_download_link_is_signed_and_rechecks_access(): void
    {
        $this->configureApple();
        [, $booking, $passengers] = $this->bookingWith(['เอ', 'บี']);
        $friend = User::factory()->create();
        $member = $this->member($booking, $friend, $passengers[1]);

        $url = $this->actingAs($friend, 'sanctum')
            ->postJson("/api/v1/bookings/{$booking->booking_ref}/wallet-pass", ['platform' => 'apple', 'passenger_id' => $passengers[1]->id])
            ->json('data.url');

        // เปลี่ยนเลขผู้เดินทางในลิงก์ = ลายเซ็นไม่ตรง
        $this->get(str_replace("/{$passengers[1]->id}/", "/{$passengers[0]->id}/", $url))->assertForbidden();

        // ออกจากใบจองไปแล้ว ลิงก์เดิมก็ใช้ไม่ได้
        $member->update(['status' => BookingMember::STATUS_REVOKED]);
        $this->get($url)->assertNotFound();

        $this->travel(11)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_cancelled_bookings_have_no_wallet_pass(): void
    {
        $this->configureApple();
        [$owner, $booking] = $this->bookingWith(['เอ']);
        $booking->update(['status' => 'cancelled']);

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v1/bookings/{$booking->booking_ref}/wallet-pass", ['platform' => 'apple'])
            ->assertNotFound();
    }

    public function test_google_link_is_a_signed_save_jwt_in_the_viewers_language(): void
    {
        $this->configureGoogle();
        [$owner, $booking, $passengers] = $this->bookingWith(['เอ', 'บี'], withPoint: true);

        $url = $this->actingAs($owner, 'sanctum')
            ->withHeader('X-App-Language', 'en')
            ->postJson("/api/v1/bookings/{$booking->booking_ref}/wallet-pass", ['platform' => 'google', 'passenger_id' => $passengers[0]->id])
            ->assertOk()
            ->json('data.url');

        $this->assertStringStartsWith(GoogleWalletPassBuilder::SAVE_URL, $url);
        [$header, $claims, $signature] = explode('.', substr($url, strlen(GoogleWalletPassBuilder::SAVE_URL)));

        $decode = fn (string $part) => base64_decode(strtr($part, '-_', '+/'));
        $this->assertSame(1, openssl_verify("{$header}.{$claims}", $decode($signature), $this->googlePublicKey, OPENSSL_ALGO_SHA256));

        $claims = json_decode($decode($claims), true);
        $this->assertSame('wallet@test.iam.gserviceaccount.com', $claims['iss']);
        $this->assertSame('savetowallet', $claims['typ']);
        $this->assertSame('3388000000001.boarding_pass', $claims['payload']['genericClasses'][0]['id']);

        $object = $claims['payload']['genericObjects'][0];
        $this->assertStringStartsWith('3388000000001.llk-'.$booking->id.'-p'.$passengers[0]->id.'-', $object['id']);
        $this->assertSame($passengers[0]->getAttribute('qr_code'), $object['barcode']['value']);
        $this->assertSame('เอ', $object['header']['defaultValue']['value']);
        $this->assertSame('en', $object['header']['defaultValue']['language']);
        $this->assertSame('Traveller', $object['subheader']['defaultValue']['value']);
        $this->assertContains('05:30', array_column($object['textModulesData'], 'body'));
    }

    public function test_dos_line_endings_from_openssl_still_yield_the_signature(): void
    {
        $der = random_bytes(40);
        $smime = "MIME-Version: 1.0\r\nContent-Type: multipart/signed; boundary=\"----X\"\r\n\r\n------X\r\n"
            ."Content-Type: application/x-pkcs7-signature; name=\"smime.p7s\"\r\nContent-Disposition: attachment; filename=\"smime.p7s\"\r\n\r\n"
            .chunk_split(base64_encode($der), 64, "\r\n")."\r\n------X--\r\n";

        $this->assertSame($der, AppleWalletPassBuilder::derFromSmime($smime));
    }

    private function configureApple(): void
    {
        [$cert, $key] = $this->selfSigned('Pass Type ID: pass.com.luilaykhao.test');
        [$wwdr] = $this->selfSigned('Apple Worldwide Developer Relations');

        openssl_pkcs12_export_to_file($cert, $this->dir.'/pass.p12', $key, 'secret');
        openssl_x509_export($wwdr, $wwdrPem);
        // Apple แจก WWDR เป็น .cer (DER) — ต้องอ่านได้โดยไม่ต้องแปลงเอง
        $wwdrDer = base64_decode(preg_replace('/-----[A-Z ]+-----|\s/', '', $wwdrPem));
        file_put_contents($this->dir.'/wwdr.cer', $wwdrDer);

        config([
            'wallet.apple.pass_type_id' => 'pass.com.luilaykhao.test',
            'wallet.apple.team_id' => 'TEAM123456',
            'wallet.apple.certificate' => $this->dir.'/pass.p12',
            'wallet.apple.certificate_password' => 'secret',
            'wallet.apple.wwdr' => $this->dir.'/wwdr.cer',
        ]);
    }

    private function configureGoogle(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        $this->googlePublicKey = openssl_pkey_get_details($key)['key'];

        file_put_contents($this->dir.'/google.json', json_encode([
            'type' => 'service_account',
            'client_email' => 'wallet@test.iam.gserviceaccount.com',
            'private_key' => $private,
        ]));

        config([
            'wallet.google.issuer_id' => '3388000000001',
            'wallet.google.service_account' => $this->dir.'/google.json',
        ]);
    }

    /** @return array{0: \OpenSSLCertificate, 1: \OpenSSLAsymmetricKey} */
    private function selfSigned(string $name): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => $name], $key);

        return [openssl_csr_sign($csr, null, $key, 30), $key];
    }

    /** @return array<string, string> */
    private function unzip(string $bytes): array
    {
        $path = $this->dir.'/pass.pkpass';
        file_put_contents($path, $bytes);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);

        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            $files[$name] = $zip->getFromIndex($i);
        }
        $zip->close();

        return $files;
    }

    /** @return array{0: User, 1: Booking, 2: Collection<int, BookingPassenger>} */
    private function bookingWith(array $names, bool $withPoint = false): array
    {
        $owner = User::factory()->create();

        $trip = Trip::create([
            'title' => 'ภูกระดึง',
            'slug' => 'wallet-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เลย',
            'difficulty' => 'easy',
            'duration_days' => 2,
            'max_participants' => 20,
            'price_per_person' => 1500,
            'status' => 'active',
        ]);

        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now()->addDay()->toDateString(),
            'departs_at' => now()->addDay()->format('Y-m-d').' 06:00:00',
            'return_date' => now()->addDays(2)->toDateString(),
            'total_seats' => 20,
            'booked_seats' => count($names),
            'transport_type' => 'van',
            'status' => 'open',
        ]);

        $point = $withPoint ? SchedulePickupPoint::create([
            'schedule_id' => $schedule->id,
            'region' => 'bangkok',
            'region_label' => 'กรุงเทพ',
            'pickup_location' => 'สยามพารากอน',
            'pickup_time' => '05:30',
            'latitude' => 13.746,
            'longitude' => 100.535,
            'price' => 0,
            'sort_order' => 1,
        ]) : null;

        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $owner->id,
            'schedule_id' => $schedule->id,
            'status' => 'confirmed',
            'qr_code' => Booking::generateQrCode(),
            'pickup_point_id' => $point?->id,
            'total_amount' => 1500 * count($names),
            'paid_amount' => 1500 * count($names),
        ]);

        $passengers = collect($names)->map(fn ($name) => BookingPassenger::create([
            'booking_id' => $booking->id,
            'name' => $name,
            'nickname' => $name,
        ]));

        return [$owner, $booking->fresh(), $passengers->map->fresh()->values()];
    }

    private function member(Booking $booking, User $user, ?BookingPassenger $passenger): BookingMember
    {
        return BookingMember::create([
            'booking_id' => $booking->id,
            'user_id' => $user->id,
            'passenger_id' => $passenger?->id,
            'role' => BookingMember::ROLE_COMPANION,
            'status' => BookingMember::STATUS_ACTIVE,
            'invited_by' => $booking->user_id,
            'accepted_at' => now(),
        ]);
    }
}
