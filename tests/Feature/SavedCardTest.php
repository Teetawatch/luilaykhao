<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Payment;
use App\Models\SavedCard;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\PaymentGateway;
use App\Support\SentryScrubber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * บันทึกบัตร + จ่ายด้วยบัตรในแอป (Beam CARD_TOKEN)
 *
 * เลขบัตรไม่เคยถึงเซิร์ฟเวอร์ — แอปแลก token กับ Beam เอง เซิร์ฟเวอร์เก็บ token
 * แบบเข้ารหัส และ CVV ผ่านแค่ใน request ที่ตัดเงินเท่านั้น
 */
class SavedCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payment.provider' => 'beam',
            'payment.beam.merchant_id' => 'merchant_test',
            'payment.beam.api_key' => 'key_test',
            'payment.beam.publishable_key' => 'pk_test',
            'payment.beam.base_url' => 'https://playground.api.beamcheckout.com',
        ]);
    }

    private function pendingBooking(): Booking
    {
        $user = User::factory()->create();

        $trip = Trip::create([
            'title' => 'Card Trip', 'slug' => 'card-trip-'.uniqid(), 'type' => 'trekking',
            'location' => 'Chiang Mai', 'difficulty' => 'easy', 'duration_days' => 2,
            'max_participants' => 10, 'price_per_person' => 4000, 'status' => 'active',
        ]);

        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now()->addMonths(3)->toDateString(),
            'return_date' => now()->addMonths(3)->addDay()->toDateString(),
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
        ]);

        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $user->id,
            'schedule_id' => $schedule->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'pending',
            'total_amount' => 4000,
            'paid_amount' => 0,
            'payment_type' => 'full',
        ]);

        BookingPassenger::create(['booking_id' => $booking->id, 'name' => 'ผู้เดินทาง', 'phone' => '0800000001']);

        return $booking->fresh();
    }

    private function saveCard(User $user, array $overrides = []): SavedCard
    {
        $token = $overrides['card_token'] ?? 'tok_'.uniqid();

        return SavedCard::create(array_merge([
            'user_id' => $user->id,
            'card_token' => $token,
            'card_token_hash' => SavedCard::hashToken($token),
            'brand' => 'visa',
            'last4' => '4242',
            'expiry_month' => 12,
            'expiry_year' => (int) now()->year + 3,
        ], $overrides));
    }

    private function fakeCardCharge(): void
    {
        Http::fake([
            '*/api/v1/charges' => Http::response([
                'chargeId' => 'ch_card_1',
                'actionRequired' => 'REDIRECT',
                'paymentMethodType' => 'CARD_TOKEN',
                'redirect' => ['redirectUrl' => 'https://3ds.example/challenge'],
            ], 200),
        ]);
    }

    public function test_public_config_exposes_the_tokenize_endpoint_only_with_a_publishable_key(): void
    {
        $config = PaymentGateway::publicConfig()['card_token'];
        $this->assertSame('https://playground.api.beamcheckout.com/client/v1/card-tokens', $config['tokenize_url']);
        $this->assertSame('merchant_test', $config['merchant_id']);
        $this->assertSame('pk_test', $config['publishable_key']);
        $this->assertArrayNotHasKey('api_key', $config);

        config(['payment.beam.publishable_key' => null]);
        $this->assertNull(PaymentGateway::publicConfig()['card_token']);
        $this->assertFalse(PaymentGateway::cardTokens());

        config(['payment.beam.publishable_key' => 'pk_test', 'payment.provider' => 'manual']);
        $this->assertNull(PaymentGateway::publicConfig()['card_token']);
    }

    public function test_a_card_is_saved_encrypted_and_the_token_never_goes_back_to_the_client(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/v1/me/saved-cards', [
            'card_token_id' => 'tok_secret_123',
            'brand' => 'visa',
            'last4' => '4242',
            'expiry_month' => 12,
            'expiry_year' => (int) now()->year + 2,
            'holder_name' => 'SOMCHAI JAIDEE',
        ])->assertStatus(201);

        $response->assertJsonPath('data.last4', '4242')
            ->assertJsonPath('data.brand', 'visa')
            ->assertJsonPath('data.expired', false);
        $this->assertStringNotContainsString('tok_secret_123', $response->getContent());

        $raw = DB::table('saved_cards')->where('user_id', $user->id)->value('card_token');
        $this->assertNotSame('tok_secret_123', $raw);
        $this->assertSame('tok_secret_123', SavedCard::first()->card_token);

        $list = $this->actingAs($user)->getJson('/api/v1/me/saved-cards')->assertOk();
        $list->assertJsonPath('data.enabled', true)->assertJsonCount(1, 'data.cards');
        $this->assertStringNotContainsString('tok_secret_123', $list->getContent());
    }

    public function test_saving_the_same_token_twice_keeps_one_row_and_the_cap_is_enforced(): void
    {
        $user = User::factory()->create();
        $payload = [
            'card_token_id' => 'tok_same',
            'brand' => 'mastercard',
            'last4' => '5100',
            'expiry_month' => 1,
            'expiry_year' => (int) now()->year + 1,
        ];

        $this->actingAs($user)->postJson('/api/v1/me/saved-cards', $payload)->assertStatus(201);
        $this->actingAs($user)->postJson('/api/v1/me/saved-cards', $payload)->assertOk();
        $this->assertSame(1, SavedCard::where('user_id', $user->id)->count());

        for ($i = 1; $i < SavedCard::MAX_PER_USER; $i++) {
            $this->saveCard($user);
        }

        $this->actingAs($user)->postJson('/api/v1/me/saved-cards', ['card_token_id' => 'tok_one_more'] + $payload)
            ->assertStatus(422);
    }

    public function test_saving_is_refused_when_card_tokens_are_off(): void
    {
        config(['payment.beam.publishable_key' => null]);

        $this->actingAs(User::factory()->create())->postJson('/api/v1/me/saved-cards', [
            'card_token_id' => 'tok', 'brand' => 'visa', 'last4' => '4242',
            'expiry_month' => 12, 'expiry_year' => (int) now()->year + 1,
        ])->assertStatus(503);
    }

    public function test_only_the_owner_can_delete_a_card(): void
    {
        $owner = User::factory()->create();
        $card = $this->saveCard($owner);

        $this->actingAs(User::factory()->create())->deleteJson("/api/v1/me/saved-cards/{$card->id}")->assertNotFound();
        $this->assertModelExists($card);

        $this->actingAs($owner)->deleteJson("/api/v1/me/saved-cards/{$card->id}")->assertOk();
        $this->assertModelMissing($card);
    }

    public function test_paying_with_a_saved_card_sends_the_token_and_cvv_to_beam_and_stores_no_cvv(): void
    {
        $this->fakeCardCharge();
        $booking = $this->pendingBooking();
        $card = $this->saveCard($booking->user, ['card_token' => 'tok_saved_9']);

        $response = $this->actingAs($booking->user)->postJson('/api/v1/payments/beam/charge', [
            'booking_ref' => $booking->booking_ref,
            'purpose' => 'full',
            'payment_method_type' => 'CARD_TOKEN',
            'saved_card_id' => $card->id,
            'security_code' => '123',
        ])->assertStatus(201);

        $response->assertJsonPath('data.action_required', 'REDIRECT')
            ->assertJsonPath('data.redirect_url', 'https://3ds.example/challenge');

        Http::assertSent(function (HttpRequest $request) {
            return str_ends_with($request->url(), '/api/v1/charges')
                && $request['paymentMethod']['paymentMethodType'] === 'CARD_TOKEN'
                && $request['paymentMethod']['cardToken'] === ['cardTokenId' => 'tok_saved_9', 'securityCode' => '123']
                && $request['amount'] === 400000
                && ! isset($request['deviceType']);
        });

        $payment = Payment::firstOrFail();
        $this->assertSame('CARD_TOKEN', $payment->payment_method_type);
        $this->assertStringNotContainsString('123"', json_encode($payment->raw_response));
        $this->assertNotNull($card->fresh()->last_used_at);
        $this->assertSame('pending', $booking->fresh()->status);
    }

    public function test_a_one_time_token_can_pay_without_saving(): void
    {
        $this->fakeCardCharge();
        $booking = $this->pendingBooking();

        $this->actingAs($booking->user)->postJson('/api/v1/payments/beam/charge', [
            'booking_ref' => $booking->booking_ref,
            'purpose' => 'full',
            'payment_method_type' => 'CARD_TOKEN',
            'card_token_id' => 'tok_once',
            'security_code' => '4321',
        ])->assertStatus(201);

        Http::assertSent(fn (HttpRequest $r) => ($r['paymentMethod']['cardToken']['cardTokenId'] ?? null) === 'tok_once');
        $this->assertSame(0, SavedCard::count());
    }

    public function test_card_charges_are_refused_without_cvv_for_someone_elses_card_or_for_an_expired_card(): void
    {
        Http::fake();
        $booking = $this->pendingBooking();
        $base = [
            'booking_ref' => $booking->booking_ref,
            'purpose' => 'full',
            'payment_method_type' => 'CARD_TOKEN',
        ];

        $mine = $this->saveCard($booking->user);
        $this->actingAs($booking->user)->postJson('/api/v1/payments/beam/charge', $base + ['saved_card_id' => $mine->id])
            ->assertStatus(422);

        $this->actingAs($booking->user)->postJson('/api/v1/payments/beam/charge', $base + ['saved_card_id' => $mine->id, 'security_code' => '12'])
            ->assertStatus(422);

        $theirs = $this->saveCard(User::factory()->create());
        $this->actingAs($booking->user)->postJson('/api/v1/payments/beam/charge', $base + ['saved_card_id' => $theirs->id, 'security_code' => '123'])
            ->assertStatus(422);

        $expired = $this->saveCard($booking->user, ['expiry_month' => 1, 'expiry_year' => (int) now()->year - 1]);
        $this->actingAs($booking->user)->postJson('/api/v1/payments/beam/charge', $base + ['saved_card_id' => $expired->id, 'security_code' => '123'])
            ->assertStatus(422);

        Http::assertNothingSent();
        $this->assertSame(0, Payment::count());
    }

    public function test_card_charges_are_refused_when_card_tokens_are_off(): void
    {
        Http::fake();
        config(['payment.beam.publishable_key' => null]);
        $booking = $this->pendingBooking();

        $this->actingAs($booking->user)->postJson('/api/v1/payments/beam/charge', [
            'booking_ref' => $booking->booking_ref,
            'purpose' => 'full',
            'payment_method_type' => 'CARD_TOKEN',
            'card_token_id' => 'tok',
            'security_code' => '123',
        ])->assertStatus(422);

        Http::assertNothingSent();
    }

    private function payByCard(Booking $booking, string $token = 'tok_once'): TestResponse
    {
        return $this->actingAs($booking->user)->postJson('/api/v1/payments/beam/charge', [
            'booking_ref' => $booking->booking_ref,
            'purpose' => 'full',
            'payment_method_type' => 'CARD_TOKEN',
            'card_token_id' => $token,
            'security_code' => '123',
        ]);
    }

    private function chargesSent(): int
    {
        return Http::recorded(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/v1/charges'))->count();
    }

    public function test_pressing_pay_again_while_the_bank_is_still_processing_does_not_charge_twice(): void
    {
        Http::fake([
            '*/api/v1/charges' => Http::response(['chargeId' => 'ch_slow', 'actionRequired' => 'NONE'], 200),
            '*/api/v1/charges/ch_slow' => Http::response(['chargeId' => 'ch_slow', 'status' => 'PENDING'], 200),
        ]);
        $booking = $this->pendingBooking();

        $first = $this->payByCard($booking)->assertStatus(201)->json('data.payment_id');
        $second = $this->payByCard($booking, 'tok_other')->assertStatus(201)->json('data.payment_id');

        $this->assertSame($first, $second);
        $this->assertSame(1, $this->chargesSent());
    }

    public function test_pressing_pay_again_after_the_card_went_through_returns_the_paid_charge(): void
    {
        Http::fake([
            '*/api/v1/charges' => Http::response(['chargeId' => 'ch_ok', 'actionRequired' => 'REDIRECT', 'redirect' => ['redirectUrl' => 'https://3ds.example/x']], 200),
            '*/api/v1/charges/ch_ok' => Http::response(['chargeId' => 'ch_ok', 'status' => 'SUCCEEDED'], 200),
        ]);
        $booking = $this->pendingBooking();
        $this->payByCard($booking)->assertStatus(201);

        // จ่ายสำเร็จแล้ว ต้องไม่พาไปหน้าธนาคารอีกรอบ
        $this->payByCard($booking)->assertStatus(201)
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.redirect_url', null);

        $this->assertSame(1, $this->chargesSent());
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_an_abandoned_3ds_page_can_be_tried_again(): void
    {
        Http::fake([
            '*/api/v1/charges' => Http::sequence()
                ->push(['chargeId' => 'ch_a', 'actionRequired' => 'REDIRECT', 'redirect' => ['redirectUrl' => 'https://3ds.example/a']])
                ->push(['chargeId' => 'ch_b', 'actionRequired' => 'REDIRECT', 'redirect' => ['redirectUrl' => 'https://3ds.example/b']]),
            '*/api/v1/charges/*' => Http::response(['status' => 'PENDING'], 200),
        ]);
        $booking = $this->pendingBooking();

        $this->payByCard($booking)->assertStatus(201);
        $this->payByCard($booking)->assertStatus(201)->assertJsonPath('data.redirect_url', 'https://3ds.example/b');
    }

    public function test_a_card_charge_with_an_unknown_outcome_blocks_another_try_for_a_few_minutes(): void
    {
        Http::fake(['*/api/v1/charges' => function () {
            throw new ConnectionException('cURL error 28: Operation timed out');
        }]);
        $booking = $this->pendingBooking();

        // ห้ามชวนโอนแทน — บัตรอาจถูกตัดไปแล้ว
        $message = $this->payByCard($booking)->assertStatus(502)->json('message');
        $this->assertStringContainsString('อย่าเพิ่งจ่ายซ้ำ', $message);
        $this->assertSame('create_unknown', Payment::firstOrFail()->failure_code);

        $this->payByCard($booking)->assertStatus(422);
        $this->assertSame(1, Payment::count());

        $this->travel(4)->minutes();
        $this->payByCard($booking)->assertStatus(502);
        $this->assertSame(2, Payment::count());
    }

    public function test_a_card_charge_that_never_reached_beam_can_be_retried_at_once(): void
    {
        Http::fake(['*/api/v1/charges' => function () {
            throw new ConnectionException('cURL error 7: Failed to connect');
        }]);
        $booking = $this->pendingBooking();

        $this->payByCard($booking)->assertStatus(502);
        $this->payByCard($booking)->assertStatus(502);
        $this->assertSame(2, Payment::count());
    }

    public function test_sentry_scrubber_removes_card_fields_from_request_bodies(): void
    {
        $scrubbed = SentryScrubber::scrub([
            'booking_ref' => 'LLK-1',
            'security_code' => '123',
            'nested' => ['pan' => '4242424242424242', 'ok' => 'yes'],
        ]);

        $this->assertSame('LLK-1', $scrubbed['booking_ref']);
        $this->assertSame('[Filtered]', $scrubbed['security_code']);
        $this->assertSame('[Filtered]', $scrubbed['nested']['pan']);
        $this->assertSame('yes', $scrubbed['nested']['ok']);
    }
}
