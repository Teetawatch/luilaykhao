<?php

namespace Tests\Feature;

use App\Models\BookingMember;
use App\Models\CountryContact;
use App\Models\SmartNotification;
use App\Models\TravelFile;
use App\Models\User;
use App\Services\BookingService;
use App\Services\SeatHandoverService;
use App\Support\MediaDisk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FlightTripFixtures;
use Tests\TestCase;

/** กระเป๋าเอกสาร ความพร้อมก่อนบิน สถานะออกตั๋ว และการ์ดช่วยเหลือ */
class TravelHubTest extends TestCase
{
    use FlightTripFixtures;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.slip_disk', 'local'));
        Storage::fake('local');
        $this->setUpFlightTrip();
        $this->fakeCurrencyRates();
        $this->admin = $this->team('admin');
    }

    private function hub(User $user): TestResponse
    {
        return $this->actingAs($user, 'sanctum')->getJson("/api/v1/bookings/{$this->booking->booking_ref}/travel");
    }

    private function admin(string $method, string $path, array $data = []): TestResponse
    {
        return $this->actingAs($this->admin, 'sanctum')->json($method, "/api/v1/admin/schedules/{$this->schedule->id}/{$path}", $data);
    }

    private function upload(array $passengerIds, string $kind = 'eticket'): TestResponse
    {
        return $this->actingAs($this->admin, 'sanctum')->post("/api/v1/admin/schedules/{$this->schedule->id}/travel-files", [
            'files' => array_map(fn ($id) => UploadedFile::fake()->create("doc-{$id}.pdf", 20, 'application/pdf'), $passengerIds),
            'passenger_ids' => $passengerIds,
            'kind' => $kind,
        ], ['Accept' => 'application/json']);
    }

    private function issueTicket(): TestResponse
    {
        return $this->admin('PUT', 'ticketing', ['rows' => [
            ['passenger_id' => $this->traveller->id, 'ticketed' => true, 'pnr' => 'ab c123', 'ticket_no' => '217-1'],
        ]]);
    }

    private function item(TestResponse $hub, string $item, int $person = 0): array
    {
        return collect($hub->json("data.passengers.{$person}.readiness"))->firstWhere('item', $item);
    }

    private function friendHolding(int $passengerId): User
    {
        $friend = User::factory()->create();
        BookingMember::create([
            'booking_id' => $this->booking->id, 'user_id' => $friend->id,
            'passenger_id' => $passengerId, 'status' => BookingMember::STATUS_ACTIVE,
        ]);

        return $friend;
    }

    public function test_a_linked_friend_sees_their_own_documents_and_the_rounds_only(): void
    {
        $second = $this->travellerNamed('สมหญิง ใจงาม', 'SOMYING JAINGAM');
        $this->upload([$this->traveller->id, $second->id])->assertCreated();
        $this->upload([null], 'hotel')->assertCreated();

        $owner = $this->hub($this->owner)->assertOk();
        $this->assertCount(2, $owner->json('data.passengers'));
        $this->assertCount(1, $owner->json('data.round_files'));

        $friend = $this->hub($this->friendHolding($second->id))->assertOk();
        $this->assertSame([$second->id], array_column($friend->json('data.passengers'), 'id'));
        $this->assertCount(1, $friend->json('data.passengers.0.files'));
        $this->assertCount(1, $friend->json('data.round_files'));

        $this->hub(User::factory()->create())->assertForbidden();
    }

    public function test_uploading_is_silent_until_the_team_presses_notify_once(): void
    {
        $this->upload([$this->traveller->id])->assertCreated()->assertJsonPath('data.unsent_files', 1);
        $this->assertSame(0, SmartNotification::where('type', 'travel_docs_ready')->count());

        $this->admin('POST', 'travel-files/notify')->assertOk()->assertJsonPath('data.notified', 1);
        $this->admin('POST', 'travel-files/notify')->assertStatus(422);
        $this->assertSame(1, SmartNotification::where('user_id', $this->owner->id)->where('type', 'travel_docs_ready')->count());
    }

    public function test_a_file_for_someone_outside_the_round_is_refused_before_anything_is_stored(): void
    {
        $this->upload([$this->traveller->id, 999999])->assertStatus(422);

        $this->assertSame(0, TravelFile::count());
    }

    public function test_deleting_a_document_removes_the_file(): void
    {
        $this->upload([$this->traveller->id])->assertCreated();
        $file = TravelFile::sole();
        $disk = Storage::disk(MediaDisk::slipDisk());
        $disk->assertExists($file->file_path);

        $this->actingAs($this->admin, 'sanctum')->deleteJson("/api/v1/admin/travel-files/{$file->id}")->assertOk();

        $disk->assertMissing($file->file_path);
    }

    public function test_readiness_says_what_is_missing(): void
    {
        $hub = $this->hub($this->owner)->assertOk();

        $this->assertSame('todo', $this->item($hub, 'passport')['status']);
        $this->assertSame('waiting', $this->item($hub, 'ticket')['status']);
        $this->assertFalse($hub->json('data.passengers.0.ready'));

        $this->traveller->update(['passport_no' => 'AA1234567', 'passport_expires_at' => '2027-05-01']);
        $this->assertSame('problem', $this->item($this->hub($this->owner), 'passport')['status']);

        $this->traveller->update(['passport_expires_at' => '2030-05-01']);
        $this->assertSame('done', $this->item($this->hub($this->owner), 'passport')['status']);
    }

    public function test_a_traveller_confirms_what_they_must_do_themselves_and_nothing_else(): void
    {
        $this->admin('PUT', 'trip-prep', ['visa' => 'needed', 'insurance' => 'customer', 'arrival_card' => 'none'])->assertOk();
        $url = "/api/v1/bookings/{$this->booking->booking_ref}/travel/readiness";

        $hub = $this->actingAs($this->owner, 'sanctum')
            ->postJson($url, ['passenger_id' => $this->traveller->id, 'item' => 'visa', 'done' => true])->assertOk();
        $this->assertSame('done', $this->item($hub, 'visa')['status']);

        $this->postJson($url, ['passenger_id' => $this->traveller->id, 'item' => 'ticket', 'done' => true])->assertStatus(422);

        $second = $this->travellerNamed('สมหญิง ใจงาม');
        $this->actingAs($this->friendHolding($second->id), 'sanctum')
            ->postJson($url, ['passenger_id' => $this->traveller->id, 'item' => 'visa', 'done' => true])->assertForbidden();
    }

    public function test_the_admin_board_counts_who_is_ready(): void
    {
        $this->issueTicket()->assertOk();

        $round = collect($this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/admin/travel-prep')->assertOk()->json('data'))
            ->firstWhere('schedule_id', $this->schedule->id);

        $this->assertSame([1, 0, 1], [$round['people'], $round['ready'], $round['ticketed']]);
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/admin/travel-prep')->assertForbidden();
    }

    public function test_the_admin_board_lists_only_rounds_that_fly(): void
    {
        $road = $this->schedule->replicate();
        $road->fill(['transport_type' => 'van', 'flights' => null])->save();
        $this->upload([$this->traveller->id])->assertSuccessful();

        $rounds = $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/admin/travel-prep')->assertOk()->json('data');

        $this->assertSame([$this->schedule->id], array_column($rounds, 'schedule_id'));
        $this->assertSame([$this->trip->id, 1], [$rounds[0]['trip_id'], $rounds[0]['unsent_files']]);
    }

    public function test_a_ticket_needs_an_english_name(): void
    {
        $this->traveller->update(['name_en' => null]);

        $this->issueTicket()->assertStatus(422);
    }

    public function test_the_name_is_locked_once_ticketed_but_the_passport_date_is_not(): void
    {
        $this->issueTicket()->assertOk();
        $this->assertSame('ABC123', $this->traveller->fresh()->ticket_pnr);

        $url = "/api/v1/bookings/{$this->booking->booking_ref}/travel-documents";
        $row = fn (string $last) => ['passengers' => [[
            'id' => $this->traveller->id, 'travel_document' => 'passport',
            'first_name_en' => 'SOMCHAI', 'last_name_en' => $last, 'name_en' => "SOMCHAI {$last}",
            'passport_no' => 'AA1234567', 'passport_expires_at' => '2030-05-01',
            'nationality' => 'ไทย', 'gender' => 'male', 'birth_date' => '1990-01-01',
        ]]];

        $this->actingAs($this->owner, 'sanctum')->postJson($url, $row('OTHER'))->assertStatus(422);
        $this->assertSame('SOMCHAI JAIDEE', $this->traveller->fresh()->name_en);

        $this->postJson($url, $row('JAIDEE'))->assertOk();
        $this->assertSame('2030-05-01', $this->traveller->fresh()->passport_expires_at->toDateString());
    }

    public function test_a_ticketed_seat_cannot_be_handed_over(): void
    {
        $handover = app(SeatHandoverService::class);
        $before = $handover->blockedReason($this->booking->fresh());
        $this->issueTicket();

        $this->assertStringContainsString('ออกตั๋ว', $handover->blockedReason($this->booking->fresh()));
        $this->assertStringNotContainsString('ออกตั๋วเครื่องบินของใบจองนี้แล้ว', (string) $before);
    }

    public function test_the_full_refund_tier_ends_when_the_ticket_is_issued(): void
    {
        $this->travelToThai('2026-12-01 09:00');
        $quote = fn () => app(BookingService::class)->calculateRefundAmount($this->booking->fresh());
        $this->assertSame(100, (int) $quote()['refund_percent']);

        $this->issueTicket()->assertOk();
        $this->assertSame(50, (int) $quote()['refund_percent']);
    }

    public function test_moving_the_booking_clears_the_ticket_and_the_documents(): void
    {
        $this->issueTicket();
        $this->upload([$this->traveller->id])->assertCreated();

        $other = $this->schedule->replicate();
        $other->departure_date = '2027-04-10';
        $other->return_date = '2027-04-14';
        $other->save();
        $this->booking->update(['schedule_id' => $other->id]);

        $this->assertNull($this->traveller->fresh()->ticketed_at);
        $this->assertSame(0, TravelFile::count());
    }

    public function test_the_help_card_shows_only_what_the_team_checked(): void
    {
        $this->assertNull($this->hub($this->owner)->json('data.help.embassy'));

        $this->actingAs($this->admin, 'sanctum')->putJson('/api/v1/admin/country-contacts/jp', [
            'embassy_name' => 'สถานเอกอัครราชทูต ณ กรุงโตเกียว', 'phone' => '+81 3 0000 0000',
        ])->assertOk();
        $this->admin('PUT', 'travel-info', [
            'insurance' => ['company' => 'ABC', 'phone' => '021234567'],
            'hotels' => [['name' => 'Fuji Inn', 'address_local' => '静岡県富士宮市']],
        ])->assertOk();

        $help = $this->hub($this->owner)->json('data.help');
        $this->assertSame('2027-02-01', $help['embassy']['checked_on']);
        $this->assertSame('静岡県富士宮市', $help['hotels'][0]['address_local']);
        $this->assertSame('021234567', $help['insurance']['phone']);
        $this->assertNotEmpty($help['emergency']);
        $this->assertSame(1, CountryContact::count());
    }

    public function test_the_booking_says_whether_it_has_a_travel_page(): void
    {
        $url = "/api/v1/bookings/{$this->booking->booking_ref}";
        $this->actingAs($this->owner, 'sanctum')->getJson($url)->assertOk()->assertJsonPath('data.travel_hub', true);

        $this->schedule->update(['transport_type' => 'van']);
        $this->trip->update(['destination_type' => 'domestic', 'country_code' => null, 'region' => 'north']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.travel_hub', false);
        $this->hub($this->owner)->assertStatus(422);
    }

    public function test_everything_reads_in_english_for_a_foreign_traveller(): void
    {
        $hub = $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/v1/bookings/{$this->booking->booking_ref}/travel", ['X-App-Language' => 'en'])->assertOk();

        $text = json_encode([$hub->json('data.passengers.0.readiness'), $hub->json('data.help.emergency'), $hub->json('data.help.country')], JSON_UNESCAPED_UNICODE);
        $this->assertDoesNotMatchRegularExpression('/[ก-๙]/u', $text);
    }
}
