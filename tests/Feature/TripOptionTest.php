<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassengerOption;
use App\Models\ScheduleOptionOverride;
use App\Models\Trip;
use App\Models\TripOptionGroup;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\BookingService;
use App\Services\GroupPlanService;
use App\Services\ReceiptService;
use App\Services\TripOptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** กลุ่มตัวเลือกที่แอดมินตั้งเองต่อทริป (ตั๋วเครื่องบิน / เอทีวี) — TripOptionService */
class TripOptionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        foreach (['admin', 'customer', 'staff'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    private function makeSchedule(?Trip $trip = null, int $inDays = 40): TripSchedule
    {
        $trip ??= Trip::create([
            'title' => 'Option Trip', 'slug' => 'option-trip-'.uniqid(), 'type' => 'trekking',
            'location' => 'Vietnam', 'difficulty' => 'easy', 'duration_days' => 1,
            'max_participants' => 10, 'price_per_person' => 1000, 'status' => 'active',
        ]);

        return TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now()->addDays($inDays)->toDateString(),
            'return_date' => now()->addDays($inDays)->toDateString(),
            'total_seats' => 10, 'booked_seats' => 0,
            'transport_type' => 'van', 'status' => 'open',
        ]);
    }

    /** @return array<string, int> ชื่อตัวเลือก => id */
    private function addAtv(Trip $trip, ?int $soloCapacity = null): array
    {
        app(TripOptionService::class)->save($trip, [[
            'name' => 'เอทีวี',
            'choices' => [
                ['name' => 'ไม่ขับ', 'price' => 0],
                ['name' => 'ขับกับเพื่อน', 'price' => 500],
                ['name' => 'ขับคนเดียว', 'price' => 900, 'capacity' => $soloCapacity],
            ],
        ]]);

        return TripOptionGroup::where('trip_id', $trip->id)->firstOrFail()->choices->pluck('id', 'name')->all();
    }

    /**
     * @param  list<int|null|false>  $choices  false = ไม่ส่งช่องนี้มาเลย (แอปรุ่นเก่า)
     * @return list<array<string, mixed>>
     */
    private function passengers(array $choices): array
    {
        return collect($choices)->values()->map(fn ($choice, $i) => [
            'title' => 'นาย',
            'name' => 'ผู้เดินทาง คนที่'.['หนึ่ง', 'สอง', 'สาม', 'สี่'][$i],
            'nickname' => 'คน'.$i,
            'id_card' => '123456789012'.$i,
            'phone' => '0812345678',
            'emergency_contact' => 'แม่',
            'emergency_phone' => '0898765432',
            'halal_food' => false,
            ...($choice === false ? [] : ['option_choice_ids' => array_filter([$choice])]),
        ])->all();
    }

    private function book(TripSchedule $schedule, array $choices, ?User $user = null): Booking
    {
        return app(BookingService::class)->createBooking(
            userId: ($user ?? User::factory()->create())->id,
            scheduleId: $schedule->id,
            passengers: $this->passengers($choices),
        );
    }

    public function test_each_traveller_picks_their_own_choice_and_pays_for_it(): void
    {
        $schedule = $this->makeSchedule();
        $atv = $this->addAtv($schedule->trip);

        $booking = $this->book($schedule, [$atv['ขับกับเพื่อน'], $atv['ขับกับเพื่อน'], $atv['ไม่ขับ']]);

        $this->assertEquals(1000, (float) $booking->options_total);
        $this->assertEquals(4000, (float) $booking->total_amount);
        $this->assertSame(
            ['ขับกับเพื่อน', 'ขับกับเพื่อน', 'ไม่ขับ'],
            $booking->passengers()->with('options')->orderBy('id')->get()->map(fn ($p) => $p->options->first()->choice_name)->all(),
        );
    }

    public function test_booking_through_the_api_and_reading_it_back(): void
    {
        $schedule = $this->makeSchedule();
        $atv = $this->addAtv($schedule->trip);
        $user = User::factory()->create();

        $ref = $this->actingAs($user, 'sanctum')->postJson('/api/v1/bookings', [
            'schedule_id' => $schedule->id,
            'passengers' => array_map(fn ($p) => [...$p, 'nationality' => 'TH', 'blood_group' => 'O', 'birth_date' => '1990-01-01', 'emergency_relation' => 'แม่'], $this->passengers([$atv['ขับคนเดียว']])),
            'accept_terms' => true,
        ])->assertCreated()->json('data.booking_ref');

        $this->getJson("/api/v1/bookings/{$ref}")->assertOk()
            ->assertJsonPath('data.options_total', 900)
            ->assertJsonPath('data.passengers.0.options.0.group_name', 'เอทีวี')
            ->assertJsonPath('data.passengers.0.options.0.choice_name', 'ขับคนเดียว')
            ->assertJsonPath('data.passengers.0.options.0.price', 900);
    }

    public function test_choosing_is_optional_and_a_skipped_group_costs_nothing(): void
    {
        $schedule = $this->makeSchedule();
        $atv = $this->addAtv($schedule->trip);

        $booking = $this->book($schedule, [$atv['ขับคนเดียว'], null]);
        $this->assertEquals(900, (float) $booking->options_total);
        $this->assertEquals(2900, (float) $booking->total_amount);
        $this->assertSame([1, 0], $booking->passengers()->withCount('options')->orderBy('id')->pluck('options_count')->all());

        // ไม่มีใครเลือกเลยก็จองได้
        $none = $this->book($schedule, [null, null]);
        $this->assertEquals(2000, (float) $none->total_amount);

        $group = app(TripOptionService::class)->roundSummary($schedule, ['pending'])[0];
        $this->assertCount(3, $group['unanswered']);
    }

    public function test_the_api_accepts_a_booking_with_nothing_chosen(): void
    {
        $schedule = $this->makeSchedule();
        $this->addAtv($schedule->trip);

        $this->actingAs(User::factory()->create(), 'sanctum')->postJson('/api/v1/bookings', [
            'schedule_id' => $schedule->id,
            'passengers' => array_map(fn ($p) => [...$p, 'nationality' => 'TH', 'blood_group' => 'O', 'birth_date' => '1990-01-01', 'emergency_relation' => 'แม่'], $this->passengers([null])),
            'accept_terms' => true,
        ])->assertCreated()->assertJsonPath('data.options_total', 0);
    }

    public function test_an_old_app_is_told_to_update(): void
    {
        $schedule = $this->makeSchedule();
        $this->addAtv($schedule->trip);

        $this->expectExceptionMessage('กรุณาอัปเดตแอป');
        $this->book($schedule, [false]);
    }

    public function test_trips_without_groups_book_as_before(): void
    {
        $booking = $this->book($this->makeSchedule(), [false, false]);

        $this->assertEquals(2000, (float) $booking->total_amount);
        $this->assertEquals(0, (float) $booking->options_total);
        $this->assertSame(0, BookingPassengerOption::count());
    }

    public function test_limited_choices_sell_out_per_round_and_come_back_on_cancel(): void
    {
        $schedule = $this->makeSchedule();
        $atv = $this->addAtv($schedule->trip, soloCapacity: 1);
        $first = $this->book($schedule, [$atv['ขับคนเดียว']]);

        try {
            $this->book($schedule, [$atv['ขับคนเดียว']]);
            $this->fail('ขายเกินจำนวน');
        } catch (\Exception $e) {
            $this->assertStringContainsString('เต็มแล้วในรอบนี้', $e->getMessage());
        }

        // รอบอื่นของทริปเดียวกันมีโควตาของตัวเอง
        $this->book($this->makeSchedule($schedule->trip, 50), [$atv['ขับคนเดียว']]);

        app(BookingService::class)->cancelBooking($first);
        $this->assertEquals(900, (float) $this->book($schedule, [$atv['ขับคนเดียว']])->options_total);
    }

    public function test_a_round_can_change_price_and_close_a_choice(): void
    {
        $schedule = $this->makeSchedule();
        $atv = $this->addAtv($schedule->trip);

        $this->actingAs($this->admin, 'sanctum')->putJson("/api/v1/admin/schedules/{$schedule->id}/options", [
            'choices' => [
                ['choice_id' => $atv['ขับกับเพื่อน'], 'price' => 700, 'capacity' => null, 'is_available' => true],
                ['choice_id' => $atv['ขับคนเดียว'], 'price' => null, 'capacity' => null, 'is_available' => false],
                ['choice_id' => $atv['ไม่ขับ'], 'price' => null, 'capacity' => null, 'is_available' => true],
            ],
        ])->assertOk();
        // แถวที่ไม่ได้ปรับอะไรไม่ถูกเก็บ
        $this->assertSame(2, ScheduleOptionOverride::count());

        $groups = $this->getJson("/api/v1/trips/{$schedule->trip->slug}/schedules")->assertOk()->json('data.0.option_groups');
        $this->assertSame([[0, 'ไม่ขับ'], [700, 'ขับกับเพื่อน']], array_map(fn ($c) => [(int) $c['price'], $c['name']], $groups[0]['choices']));
        $this->assertSame($groups, $this->getJson("/api/v1/trips/{$schedule->trip->slug}")->json('data.schedules.0.option_groups'));

        $this->assertEquals(700, (float) $this->book($schedule, [$atv['ขับกับเพื่อน']])->options_total);
        $this->expectExceptionMessage('ไม่เปิดให้เลือกในรอบนี้แล้ว');
        $this->book($schedule, [$atv['ขับคนเดียว']]);
    }

    public function test_admin_edits_groups_and_old_bookings_keep_their_snapshot(): void
    {
        $schedule = $this->makeSchedule();
        $atv = $this->addAtv($schedule->trip);
        $booking = $this->book($schedule, [$atv['ขับกับเพื่อน']]);
        $booking->update(['status' => 'confirmed']);
        $url = "/api/v1/admin/trips/{$schedule->trip_id}/option-groups";

        $groups = $this->actingAs($this->admin, 'sanctum')->getJson($url)->assertOk()->json('data');
        // ลบ "ขับกับเพื่อน" ขึ้นราคา "ขับคนเดียว" และเพิ่มกลุ่มใหม่
        $groups[0]['choices'] = [$groups[0]['choices'][0], [...$groups[0]['choices'][2], 'price' => 1200]];
        $groups[] = ['name' => 'ตั๋วเครื่องบิน', 'choices' => [['name' => 'ไม่รวม', 'price' => 0], ['name' => 'รวม', 'price' => 4500]]];
        $saved = $this->putJson($url, ['groups' => $groups])->assertOk()->json('data');

        $this->assertSame(['เอทีวี', 'ตั๋วเครื่องบิน'], array_column($saved, 'name'));
        $this->assertSame($atv['ขับคนเดียว'], $saved[0]['choices'][1]['id']);
        $this->assertEquals(500, (float) $booking->fresh()->options_total);

        // คนที่เลือกข้อที่ลบไปแล้วยังอยู่ในสรุปของรอบ และยังไม่ได้ตอบกลุ่มใหม่
        $summary = $this->getJson("/api/v1/admin/schedules/{$schedule->id}/options")->assertOk()->json('data.summary');
        $this->assertSame(1, collect($summary[0]['choices'])->firstWhere('name', 'ขับกับเพื่อน')['count']);
        $this->assertCount(1, $summary[1]['unanswered']);

        $this->putJson($url, ['groups' => [['name' => 'ว่าง', 'choices' => []]]])->assertUnprocessable();
    }

    public function test_admin_changes_a_choice_after_booking_and_the_total_follows(): void
    {
        $schedule = $this->makeSchedule();
        $atv = $this->addAtv($schedule->trip, soloCapacity: 1);
        $booking = $this->book($schedule, [$atv['ขับกับเพื่อน'], $atv['ไม่ขับ']]);
        [$a, $b] = $booking->passengers()->orderBy('id')->get()->all();
        $row = fn ($p, $ids) => ['id' => $p->id, 'title' => 'นาย', 'name' => $p->name, 'option_choice_ids' => $ids];
        $url = "/api/v1/admin/bookings/{$booking->booking_ref}";

        $this->actingAs($this->admin, 'sanctum')->postJson($url, [
            'passengers' => [$row($a, [$atv['ขับคนเดียว']]), $row($b, [$atv['ไม่ขับ']])],
        ])->assertOk()->assertJsonPath('data.options_total', 900);
        $this->assertEquals(2900, (float) $booking->fresh()->total_amount);

        // เกินโควตา = ไม่บันทึกอะไรเลย
        $this->postJson($url, [
            'passengers' => [$row($a, [$atv['ขับคนเดียว']]), $row($b, [$atv['ขับคนเดียว']])],
        ])->assertUnprocessable();
        $this->assertEquals(2900, (float) $booking->fresh()->total_amount);

        // ส่งยอดรวมมาเอง = ใช้ยอดนั้น
        $this->postJson($url, [
            'total_amount' => 2000,
            'passengers' => [$row($a, null), $row($b, [$atv['ไม่ขับ']])],
        ])->assertOk()->assertJsonPath('data.options_total', 0);
        $this->assertEquals(2000, (float) $booking->fresh()->total_amount);
    }

    public function test_manual_booking_may_leave_a_choice_open(): void
    {
        $schedule = $this->makeSchedule();
        $atv = $this->addAtv($schedule->trip);

        $id = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/admin/bookings/manual', [
            'schedule_id' => $schedule->id,
            'customer_name' => 'สมชาย ใจดี', 'phone' => '0810000000', 'email' => 'opt@example.test',
            'passengers' => $this->passengers([$atv['ขับคนเดียว'], null]),
            'status' => 'pending', 'payment_type' => 'full', 'send_email' => false,
        ])->assertCreated()->assertJsonPath('data.passengers.0.options.0.choice_name', 'ขับคนเดียว')->json('data.id');

        $booking = Booking::findOrFail($id);
        $this->assertEquals(900, (float) $booking->options_total);
        $this->assertEquals(2900, (float) $booking->total_amount);
    }

    public function test_moving_one_traveller_takes_their_own_option_price(): void
    {
        $schedule = $this->makeSchedule();
        $atv = $this->addAtv($schedule->trip);
        $target = $this->makeSchedule($schedule->trip, 50);
        $booking = $this->book($schedule, [$atv['ขับคนเดียว'], $atv['ไม่ขับ']]);

        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/admin/schedules/move-bookings', [
            'source_schedule_id' => $schedule->id,
            'target_schedule_id' => $target->id,
            'passenger_ids' => [$booking->passengers()->orderBy('id')->first()->id],
        ])->assertOk();

        $moved = Booking::where('schedule_id', $target->id)->firstOrFail();
        $this->assertEquals([1900, 900], [(float) $moved->total_amount, (float) $moved->options_total]);
        $this->assertEquals([1000, 0], [(float) $booking->fresh()->total_amount, (float) $booking->fresh()->options_total]);
    }

    public function test_customer_cannot_reschedule_to_a_round_without_their_choice(): void
    {
        $schedule = $this->makeSchedule();
        $atv = $this->addAtv($schedule->trip);
        $target = $this->makeSchedule($schedule->trip, 50);
        ScheduleOptionOverride::create(['schedule_id' => $target->id, 'choice_id' => $atv['ขับคนเดียว'], 'is_available' => false]);
        $booking = $this->book($schedule, [$atv['ขับคนเดียว']]);
        $booking->update(['status' => 'confirmed']);

        $this->expectExceptionMessage('รอบที่เลือกไม่มีตัวเลือก "ขับคนเดียว"');
        app(BookingService::class)->rescheduleBooking($booking->fresh(), $target->id);
    }

    public function test_receipt_lists_paid_options_and_still_adds_up(): void
    {
        $schedule = $this->makeSchedule();
        $atv = $this->addAtv($schedule->trip);
        $booking = $this->book($schedule, [$atv['ขับกับเพื่อน'], $atv['ขับกับเพื่อน'], $atv['ไม่ขับ']]);
        $booking->update(['status' => 'confirmed', 'paid_amount' => $booking->total_amount]);

        $items = collect(app(ReceiptService::class)->issueForBooking($booking->fresh())->snapshot['items']);

        $this->assertSame(['เอทีวี: ขับกับเพื่อน'], $items->pluck('label')->filter(fn ($l) => str_starts_with($l, 'เอทีวี'))->values()->all());
        $this->assertEqualsWithDelta(4000, $items->sum('amount'), 0.01);
    }

    public function test_group_room_is_refused_for_trips_with_options(): void
    {
        $schedule = $this->makeSchedule();
        $this->addAtv($schedule->trip);

        $this->expectExceptionMessage('ยังเปิดห้องจองกลุ่มไม่ได้');
        app(GroupPlanService::class)->create(User::factory()->create(), $schedule, 2, null);
    }

    public function test_staff_manifest_shows_who_chose_what(): void
    {
        $schedule = $this->makeSchedule();
        $atv = $this->addAtv($schedule->trip);
        $booking = $this->book($schedule, [$atv['ขับกับเพื่อน'], $atv['ขับกับเพื่อน']]);
        $booking->update(['status' => 'confirmed']);

        $data = $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/driver/schedules/{$schedule->id}/manifest")->assertOk()->json('data');

        $this->assertSame(2, collect($data['option_groups'][0]['choices'])->firstWhere('name', 'ขับกับเพื่อน')['count']);
        $this->assertSame('ขับกับเพื่อน', $data['pickup_groups'][0]['passengers'][0]['options'][0]['choice_name']);
    }
}
