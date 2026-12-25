<?php

namespace Tests\Feature;

use App\Models\BookingMember;
use App\Models\User;
use App\Services\PickupArrivalService;
use App\Services\TripActivityCard;
use App\Services\TripActivityViewer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TripActivityFixtures;
use Tests\TestCase;

/** ชิ้นส่วนของการ์ดวันเดินทางแบบใหม่ — เวลา ขั้น ที่นั่ง จุดรับ และปุ่ม QR */
class TripActivityCardTest extends TestCase
{
    use RefreshDatabase;
    use TripActivityFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTripActivity();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_clock_follows_the_language(): void
    {
        $time = Carbon::parse('2026-09-05 20:00:00');

        $this->assertSame('20:00 น.', $this->subject()->clock($time));
        app()->setLocale('en');
        $this->assertSame('20:00', $this->subject()->clock($time));
        app()->setLocale('zh');
        $this->assertSame('20:00', $this->subject()->clock($time));
    }

    public function test_pickup_steps_have_four_names(): void
    {
        $this->assertSame([
            'step_labels' => ['เตรียมตัว', 'รถกำลังมา', 'รถถึง', 'ขึ้นรถ'],
            'step_total' => 4,
            'step_index' => 1,
        ], $this->subject()->steps('pickup', 1));
    }

    public function test_more_than_ten_segments_has_no_steps(): void
    {
        $this->assertSame(10, $this->subject()->segments(10, 3)['step_total']);
        $this->assertSame(3, $this->subject()->segments(10, 3)['step_index']);
        $this->assertNull($this->subject()->segments(11, 3)['step_total']);
        $this->assertNull($this->subject()->segments(0, 0)['step_total']);
    }

    public function test_owner_sees_only_seats_no_member_holds(): void
    {
        $this->assertSame('ที่นั่ง A1', $this->seatLabel($this->owner->id));
        $this->assertSame('ที่นั่ง A2', $this->seatLabel($this->friend->id));
    }

    public function test_nameless_seats_match_by_order(): void
    {
        $this->booking->seats()->update(['passenger_name' => null]);

        $this->assertSame('ที่นั่ง A2', $this->seatLabel($this->friend->id));
    }

    public function test_seats_with_other_names_are_not_guessed(): void
    {
        $this->booking->seats()->update(['passenger_name' => 'คนอื่น']);

        $this->assertNull($this->seatLabel($this->owner->id));
        $this->assertNull($this->seatLabel($this->friend->id));
    }

    public function test_one_renamed_traveller_keeps_the_only_seat_left(): void
    {
        // จองให้เพื่อนด้วยชื่อเล่น แล้วเพื่อนกรอกชื่อจริงเองทีหลังผ่านลิงก์
        $this->friendSeat->update(['name' => 'สมหญิง ชื่อจริง']);

        $this->assertSame('ที่นั่ง A2', $this->seatLabel($this->friend->id));
        $this->assertSame('ที่นั่ง A1', $this->seatLabel($this->owner->id));
    }

    public function test_a_partly_known_group_shows_no_seats(): void
    {
        foreach (['A3' => 'หนึ่ง', 'A4' => 'สอง'] as $seat => $name) {
            $this->passenger($name)->update(['name' => $name.' ชื่อจริง']);
            $this->seat($seat, $name);
        }

        $this->assertNull($this->seatLabel($this->owner->id));
    }

    public function test_a_member_who_has_not_picked_a_name_sees_no_seats(): void
    {
        $this->booking->members()->where('user_id', $this->friend->id)->update(['passenger_id' => null]);

        $this->assertNull($this->seatLabel($this->friend->id));
    }

    public function test_an_owner_who_gave_away_every_seat_sees_no_seats(): void
    {
        BookingMember::create([
            'booking_id' => $this->booking->id, 'user_id' => User::factory()->create()->id,
            'passenger_id' => $this->ownerSeat->id, 'status' => BookingMember::STATUS_ACTIVE,
        ]);

        $this->assertNull($this->seatLabel($this->owner->id));
    }

    public function test_two_people_with_one_name_get_one_seat_each(): void
    {
        $this->friendSeat->update(['name' => 'สมชาย ใจดี']);
        $this->booking->seats()->update(['passenger_name' => 'สมชาย ใจดี']);

        $this->assertSame('ที่นั่ง A1', $this->seatLabel($this->owner->id));
        $this->assertSame('ที่นั่ง A2', $this->seatLabel($this->friend->id));
    }

    public function test_four_seats_become_a_count(): void
    {
        foreach (['A3' => 'หนึ่ง', 'A4' => 'สอง'] as $seat => $name) {
            $this->passenger($name);
            $this->seat($seat, $name);
        }
        $this->assertSame('ที่นั่ง A1, A3, A4', $this->seatLabel($this->owner->id));

        $this->passenger('สาม');
        $this->seat('A5', 'สาม');
        $this->assertSame('4 ที่นั่ง', $this->seatLabel($this->owner->id));
    }

    public function test_two_seats_read_as_plural_in_english(): void
    {
        $this->passenger('หนึ่ง');
        $this->seat('A3', 'หนึ่ง');

        app()->setLocale('en');
        $this->assertSame('Seats A1, A3', $this->seatLabel($this->owner->id));
        $this->assertSame('Seat A2', $this->seatLabel($this->friend->id));

        app()->setLocale('zh');
        $this->assertSame('座位 A1, A3', $this->seatLabel($this->owner->id));
    }

    public function test_someone_not_going_is_left_out(): void
    {
        $this->passenger('หนึ่ง')->forceFill(['not_going_at' => now()])->save();
        $this->seat('A3', 'หนึ่ง');

        $this->assertSame('ที่นั่ง A1', $this->seatLabel($this->owner->id));
    }

    public function test_join_trip_has_no_seat_label(): void
    {
        $this->booking->seats()->delete();

        $this->assertNull($this->seatLabel($this->owner->id));
    }

    public function test_landmark_wins_over_station(): void
    {
        $this->point->forceFill(['transit' => [
            ['line' => 'bts_sukhumvit', 'station' => 'หมอชิต', 'exit' => '1'],
        ]])->save();
        $this->assertSame('BTS หมอชิต ทางออก 1 · VIP Van', $this->subject()->placeNote($this->point->fresh(), 'VIP Van'));

        $this->point->forceFill(['meeting_spot' => 'หน้าร้านกาแฟ'])->save();
        $this->assertSame('หน้าร้านกาแฟ · VIP Van', $this->subject()->placeNote($this->point->fresh(), 'VIP Van'));
        $this->assertSame('หน้าร้านกาแฟ', $this->subject()->placeNote($this->point->fresh(), null));
        $this->assertNull($this->subject()->placeNote(null, null));
    }

    public function test_countdown_is_a_real_instant(): void
    {
        // เวลาไทยในคอลัมน์ UTC — 20:00 ไทยคือ 13:00Z
        $this->assertSame('2026-09-05T13:00:00+00:00', $this->subject()->countdownTo(Carbon::parse('2026-09-05 20:00:00')));
        $this->assertNull($this->subject()->countdownTo(Carbon::parse('2026-09-05 17:59:00')));
        $this->assertNull($this->subject()->countdownTo(null));
    }

    public function test_pass_button_needs_a_confirmed_waiting_traveller(): void
    {
        $this->assertSame('QR ขึ้นรถ', $this->passLabel());
        $this->assertSame('QR เช็คอิน', $this->passLabel(flight: true));

        $this->booking->update(['status' => 'pending']);
        $this->assertNull($this->passLabel());

        $this->booking->update(['status' => 'confirmed']);
        $this->ownerSeat->forceFill(['missed_pickup_at' => now()])->save();
        $this->assertNull($this->passLabel());

        $this->checkIn('2026-09-05 17:50');
        $this->assertNull($this->passLabel());
    }

    private function subject(): TripActivityCard
    {
        return app(TripActivityCard::class);
    }

    private function seatLabel(int $userId): ?string
    {
        return $this->subject()->seatLabel($this->booking->fresh(), $userId);
    }

    private function passLabel(bool $flight = false): ?string
    {
        $booking = $this->freshBooking();
        $viewer = TripActivityViewer::resolve($booking, $this->owner->id, app(PickupArrivalService::class));

        return $this->subject()->passLabel($booking, $viewer, $flight);
    }
}
