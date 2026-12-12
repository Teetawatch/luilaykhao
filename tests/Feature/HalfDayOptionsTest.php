<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Category;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * หน้าตัวเลือกทัวร์ครึ่งวันแบบ Klook — แพ็กเกจ (ทริปในกลุ่มเดียวกัน),
 * ป้ายยกเลิกฟรีจากนโยบายจริง, ภาษาไกด์ที่เลือกถูกเก็บในใบจอง
 */
class HalfDayOptionsTest extends TestCase
{
    use RefreshDatabase;

    private function trip(array $overrides = []): Trip
    {
        return Trip::create(array_merge([
            'title' => 'ทัวร์ชมต้นจามจุรียักษ์',
            'slug' => 'raintree-'.uniqid(),
            'type' => 'day-tour',
            'location' => 'เชียงใหม่',
            'difficulty' => 'easy',
            'duration_days' => 1,
            'duration_hours_min' => 6,
            'duration_hours_max' => 8,
            'guide_languages' => ['th', 'en'],
            'max_participants' => 10,
            'price_per_person' => 1600,
            'status' => 'active',
        ], $overrides));
    }

    private function round(Trip $trip, array $overrides = []): TripSchedule
    {
        $date = now()->addDays(20)->toDateString();

        return TripSchedule::create(array_merge([
            'trip_id' => $trip->id,
            'departure_date' => $date,
            'return_date' => $date,
            'total_seats' => 10,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ], $overrides));
    }

    private function passenger(): array
    {
        return [
            'title' => 'นาย',
            'name' => 'ผู้เดินทาง ทดสอบ',
            'nickname' => 'ทด',
            'id_card' => '1234567890123',
            'phone' => '0812345678',
            'blood_group' => 'O',
            'halal_food' => false,
            'emergency_contact' => 'แม่',
            'emergency_phone' => '0898765432',
        ];
    }

    public function test_trip_page_lists_packages_of_the_same_group_with_their_from_price(): void
    {
        $a = $this->trip(['package_group' => 'cm-raintree', 'package_label' => 'ชมต้นจามจุรี', 'package_sort' => 1]);
        $b = $this->trip([
            'title' => 'ทัวร์ชมต้นจามจุรียักษ์และน้ำตก',
            'package_group' => 'cm-raintree',
            'package_sort' => 2,
            'price_per_person' => 2100,
        ]);
        $this->round($b, ['price_override' => 1900]);
        // ทริปที่ปิดขายไม่ขึ้นเป็นแพ็กเกจ
        $this->trip(['package_group' => 'cm-raintree', 'status' => 'inactive', 'package_sort' => 0]);

        $res = $this->getJson('/api/v1/trips/'.$a->slug)->assertOk();

        $res->assertJsonPath('data.is_half_day', true)
            ->assertJsonCount(2, 'data.packages')
            ->assertJsonPath('data.packages.0.slug', $a->slug)
            ->assertJsonPath('data.packages.0.label', 'ชมต้นจามจุรี')
            ->assertJsonPath('data.packages.0.is_current', true)
            ->assertJsonPath('data.packages.0.from_price', 1600)
            ->assertJsonPath('data.packages.1.slug', $b->slug)
            // ชื่อบนปุ่มว่าง = ชื่อทริป, ราคาเริ่มต้นจากรอบที่เปิดขาย
            ->assertJsonPath('data.packages.1.label', 'ทัวร์ชมต้นจามจุรียักษ์และน้ำตก')
            ->assertJsonPath('data.packages.1.from_price', 1900)
            ->assertJsonPath('data.packages.1.is_current', false);
    }

    public function test_a_trip_alone_in_its_group_has_no_packages(): void
    {
        $solo = $this->trip(['package_group' => 'lonely']);
        $plain = $this->trip(['duration_hours_min' => null, 'duration_hours_max' => null]);

        $this->getJson('/api/v1/trips/'.$solo->slug)->assertOk()->assertJsonCount(0, 'data.packages');
        $this->getJson('/api/v1/trips/'.$plain->slug)->assertOk()
            ->assertJsonPath('data.is_half_day', false)
            ->assertJsonCount(0, 'data.packages');
    }

    public function test_cancellation_summary_comes_from_the_published_policy(): void
    {
        config(['payment.cancellation_policy.free_change_days' => 45]);
        $trip = $this->trip();

        $this->getJson('/api/v1/trips/'.$trip->slug)->assertOk()
            ->assertJsonPath('data.cancellation_policy.summary', 'ยกเลิกฟรี (ล่วงหน้า 45 วัน)');

        $this->withHeader('X-App-Language', 'en')
            ->getJson('/api/v1/trips/'.$trip->slug)->assertOk()
            ->assertJsonPath('data.cancellation_policy.summary', 'Free cancellation (45 days in advance)');
    }

    public function test_booking_keeps_the_chosen_guide_language_only_when_the_trip_offers_it(): void
    {
        Mail::fake();
        Role::findOrCreate('admin', 'web');
        $trip = $this->trip();
        $round = $this->round($trip);
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/bookings', [
            'schedule_id' => $round->id,
            'passengers' => [$this->passenger()],
            'guide_language' => 'en',
        ])->assertCreated()->assertJsonPath('data.guide_language', 'en');

        // ภาษาที่ทริปไม่มี — จองได้ แต่ไม่เก็บ
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/bookings', [
            'schedule_id' => $round->id,
            'passengers' => [$this->passenger()],
            'guide_language' => 'zh',
        ])->assertCreated();
        $this->assertNull(Booking::latest('id')->first()->guide_language);

        // รหัสที่ระบบไม่รู้จัก — ไม่ผ่าน validation
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/bookings', [
            'schedule_id' => $round->id,
            'passengers' => [$this->passenger()],
            'guide_language' => 'xx',
        ])->assertStatus(422)->assertJsonValidationErrors('guide_language');
    }

    public function test_admin_saves_package_fields(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        Category::firstOrCreate(['slug' => 'day-tour'], ['name' => 'ทัวร์ครึ่งวัน', 'is_active' => true]);
        $trip = $this->trip();

        $payload = array_merge($trip->only([
            'title', 'type', 'location', 'difficulty', 'duration_days', 'max_participants', 'price_per_person',
        ]), ['package_group' => 'cm-raintree', 'package_label' => 'ชมต้นไม้', 'package_sort' => null]);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/admin/trips/'.$trip->id, $payload)
            ->assertOk()
            ->assertJsonPath('data.package_group', 'cm-raintree')
            ->assertJsonPath('data.package_label', 'ชมต้นไม้')
            ->assertJsonPath('data.package_sort', 0);
    }
}
