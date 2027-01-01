<?php

namespace Tests\Feature;

use App\Jobs\SendOnlineCheckInRemindersJob;
use App\Models\BookingMember;
use App\Models\BookingPassenger;
use App\Models\PassengerReadiness;
use App\Models\SmartNotification;
use App\Models\User;
use App\Services\LineMessagingService;
use App\Support\MediaDisk;
use App\Support\OnlineCheckIn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FlightTripFixtures;
use Tests\TestCase;

/** เช็กอินออนไลน์: เวลาเปิดปิด การแจ้งเตือน และคำตอบของลูกค้า */
class OnlineCheckInTest extends TestCase
{
    use FlightTripFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFlightTrip();
        $this->fakeCurrencyRates();
        $this->schedule->forceFill(['departure_confirmed_at' => now()])->save();
        $this->giveCode($this->traveller, 'ABC123');
    }

    private function giveCode(BookingPassenger $passenger, ?string $code): void
    {
        $passenger->forceFill(['ticketed_at' => now(), 'ticket_pnr' => $code])->save();
    }

    private function runJob(): void
    {
        app()->call([new SendOnlineCheckInRemindersJob, 'handle']);
    }

    private function sent(?User $user = null)
    {
        return SmartNotification::where('type', SendOnlineCheckInRemindersJob::TYPE)
            ->where('user_id', ($user ?? $this->owner)->id)->orderBy('id')->get();
    }

    private function hub(?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->owner, 'sanctum')->getJson("/api/v1/bookings/{$this->booking->booking_ref}/travel")->assertOk();
    }

    private function admin(string $method, string $path, array $data = []): TestResponse
    {
        return $this->actingAs($this->team('admin'), 'sanctum')->json($method, "/api/v1/admin/{$path}", $data);
    }

    private function setLegs(array $outbound, array $return = []): void
    {
        $legs = $this->schedule->fresh()->flights;
        $this->schedule->update(['flights' => [[...$legs[0], ...$outbound], [...$legs[1], ...$return]]]);
    }

    public function test_the_hub_says_when_check_in_opens_and_closes_at_each_airport(): void
    {
        $rows = $this->hub()->json('data.online_checkin');

        $this->assertSame(['outbound', 'return'], array_column($rows, 'direction'));
        $this->assertSame('online', $rows[0]['mode']);
        $this->assertSame('2027-03-09 08:00:00', $rows[0]['opens_local']);
        $this->assertSame('2027-03-10 06:30:00', $rows[0]['closes_local']);
        $this->assertStringStartsWith('https://www.thaiairways.com', $rows[0]['url']);
        $this->assertSame('ABC123', $rows[0]['passengers'][0]['pnr']);
        // ขากลับออก 17:00 เวลาโตเกียว
        $this->assertSame('2027-03-13 17:00:00', $rows[1]['opens_local']);
        $this->assertTrue(now()->parse($rows[1]['opens_at'])->equalTo('2027-03-13 08:00:00+00:00'));
    }

    public function test_the_owner_is_told_once_when_check_in_opens_then_again_for_the_return(): void
    {
        $this->travelToThai('2027-03-09 07:50');
        $this->runJob();
        $this->assertCount(0, $this->sent());

        $this->travelToThai('2027-03-09 08:00');
        $this->runJob();
        $this->runJob();
        $push = $this->sent()->sole();
        $this->assertStringContainsString('TG676', $push->title);
        $this->assertStringContainsString('06:30', $push->body);
        $this->assertSame('travel', $push->data['route']);
        $this->assertSame('checkin', $push->data['focus']);
        // ขึ้นหน้าจอล็อก จึงไม่พิมพ์รหัสจอง
        $this->assertStringNotContainsString('ABC123', $push->title.$push->body.json_encode($push->data));

        $this->travelToThai('2027-03-13 15:10');
        $this->runJob();
        $this->assertCount(2, $this->sent());
        $this->assertStringContainsString('TG677', $this->sent()->last()->title);
    }

    public function test_it_waits_for_the_booking_code_but_not_forever(): void
    {
        $this->giveCode($this->traveller, null);

        $this->travelToThai('2027-03-09 08:10');
        $this->runJob();
        $this->assertCount(0, $this->sent());

        $this->travelToThai('2027-03-09 12:10');
        $this->runJob();
        $this->assertStringContainsString('ขอรหัสจอง', $this->sent()->sole()->body);
    }

    public function test_nobody_is_woken_at_night(): void
    {
        $this->setLegs(['depart_at' => '2027-03-10 23:30', 'arrive_at' => '2027-03-11 07:30']);

        $this->travelToThai('2027-03-09 23:40');
        $this->runJob();
        $this->assertCount(0, $this->sent());

        $this->travelToThai('2027-03-10 07:00');
        $this->runJob();
        $this->assertCount(1, $this->sent());
    }

    public function test_an_airline_we_have_not_checked_never_claims_to_be_open(): void
    {
        $this->setLegs(['flight_no' => 'QR835', 'airline' => 'Qatar Airways']);
        $row = $this->hub()->json('data.online_checkin.0');
        $this->assertSame('unknown', $row['mode']);
        $this->assertNull($row['opens_at']);

        $this->travelToThai('2027-03-09 08:10');
        $this->runJob();
        $push = $this->sent()->sole();
        $this->assertStringNotContainsString('ได้แล้ว', $push->title);
    }

    public function test_thai_vietjet_abroad_goes_to_the_counter_but_works_at_home(): void
    {
        $this->assertSame('counter', OnlineCheckIn::for('VZ', false)['mode']);
        $this->assertSame('online', OnlineCheckIn::for('VZ', true)['mode']);

        $this->setLegs(['flight_no' => 'VZ820']);
        $this->travelToThai('2027-03-09 08:10');
        $this->runJob();
        $this->assertCount(0, $this->sent());
    }

    public function test_cancelled_flights_team_check_in_and_finished_people_are_left_alone(): void
    {
        $this->travelToThai('2027-03-09 08:10');

        $this->schedule->forceFill(['flight_status' => [$this->legId() => ['state' => 'cancelled']]])->save();
        $this->runJob();
        $this->schedule->forceFill(['flight_status' => null])->save();

        $this->trip->update(['travel_prep' => ['online_checkin' => 'team']]);
        $this->assertSame('team', $this->hub()->json('data.online_checkin.0.mode'));
        $this->runJob();
        $this->trip->update(['travel_prep' => null]);

        $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/bookings/{$this->booking->booking_ref}/travel/readiness", [
            'passenger_id' => $this->traveller->id, 'item' => 'checkin_outbound', 'done' => true,
        ])->assertOk()->assertJsonPath('data.online_checkin.0.passengers.0.done', true);
        $this->runJob();

        $this->assertCount(0, $this->sent());

        PassengerReadiness::query()->delete();
        $this->runJob();
        $this->assertCount(1, $this->sent());
    }

    public function test_checking_in_does_not_change_whether_documents_are_ready_and_can_be_undone(): void
    {
        $before = $this->hub()->json('data.passengers.0.ready');
        $tick = fn (bool $done, ?User $user = null) => $this->actingAs($user ?? $this->owner, 'sanctum')
            ->postJson("/api/v1/bookings/{$this->booking->booking_ref}/travel/readiness", [
                'passenger_id' => $this->traveller->id, 'item' => 'checkin_outbound', 'done' => $done,
            ]);

        $tick(true)->assertOk()->assertJsonPath('data.passengers.0.ready', $before);
        $tick(false)->assertOk()->assertJsonPath('data.online_checkin.0.passengers.0.done', false);
        $tick(true, User::factory()->create())->assertForbidden();
    }

    public function test_a_linked_friend_gets_their_own_reminder(): void
    {
        $friend = User::factory()->create();
        $seat = $this->travellerNamed('สมหญิง ใจดี');
        $this->giveCode($seat, 'XYZ789');
        BookingMember::create(['booking_id' => $this->booking->id, 'user_id' => $friend->id, 'passenger_id' => $seat->id, 'status' => BookingMember::STATUS_ACTIVE]);

        $this->travelToThai('2027-03-09 08:10');
        $this->runJob();

        $this->assertCount(1, $this->sent());
        $this->assertCount(1, $this->sent($friend));

        $text = app(LineMessagingService::class)->composeText($this->sent($friend)->sole());
        $this->assertStringContainsString('XYZ789', $text);
        $this->assertStringNotContainsString('ABC123', $text);
        $this->assertStringContainsString('thaiairways.com', $text);
    }

    public function test_the_reminder_speaks_the_customers_language(): void
    {
        $this->owner->update(['locale' => 'zh']);
        $this->travelToThai('2027-03-09 08:10');
        $this->runJob();

        $push = $this->sent()->sole();
        $this->assertStringContainsString('网上值机', $push->title);
        $this->assertDoesNotMatchRegularExpression('/[ก-๙]/u', $push->title.$push->body);
    }

    public function test_the_team_can_correct_an_airline_and_removing_the_logo_keeps_it(): void
    {
        Storage::fake(MediaDisk::name());
        $this->admin('PUT', 'airlines/QR/check-in', ['mode' => 'online'])->assertUnprocessable();
        $this->admin('PUT', 'airlines/QQ/check-in', ['mode' => 'counter'])->assertUnprocessable();
        $this->admin('PUT', 'airlines/TG/check-in', [
            'mode' => 'online', 'url' => 'https://example.com/checkin', 'opens_hours' => 48, 'closes_minutes' => 120,
        ])->assertOk();
        $this->assertSame('2027-03-08 08:00:00', $this->hub()->json('data.online_checkin.0.opens_local'));

        $this->actingAs($this->team('admin'), 'sanctum')->post('/api/v1/admin/airlines/TG', [
            'logo' => UploadedFile::fake()->image('logo.png', 300, 100),
        ], ['Accept' => 'application/json'])->assertOk();
        $this->admin('DELETE', 'airlines/TG')->assertOk();
        $this->assertNull($this->hub()->json('data.online_checkin.0.airline_logo_url'));
        $this->assertSame('https://example.com/checkin', $this->hub()->json('data.online_checkin.0.url'));

        $this->admin('PUT', 'airlines/TG/check-in', ['mode' => null])->assertOk();
        $this->assertSame('2027-03-09 08:00:00', $this->hub()->json('data.online_checkin.0.opens_local'));
    }

    public function test_the_team_sees_who_still_has_no_booking_code(): void
    {
        $this->travellerNamed('สมหญิง ใจดี');
        $row = $this->admin('GET', "schedules/{$this->schedule->id}/travel-prep")->assertOk()->json('data.online_checkin.0');

        $this->assertSame(2, $row['people']);
        $this->assertSame(1, $row['missing_code']);
    }
}
