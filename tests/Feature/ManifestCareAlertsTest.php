<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ManifestCareAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_travellers_with_real_notes_are_counted(): void
    {
        Role::create(['name' => 'staff']);
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $trip = Trip::create([
            'title' => 'Test Trip',
            'slug' => 'test-trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'Khao Yai',
            'difficulty' => 'easy',
            'duration_days' => 2,
            'max_participants' => 20,
            'price_per_person' => 1500,
            'status' => 'active',
        ]);
        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now()->addDay()->toDateString(),
            'return_date' => now()->addDays(2)->toDateString(),
            'total_seats' => 20,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        $booking = Booking::create([
            'booking_ref' => 'TEST-CARE-0001',
            'user_id' => User::factory()->create()->id,
            'schedule_id' => $schedule->id,
            'status' => 'confirmed',
            'qr_code' => Booking::generateQrCode(),
            'total_amount' => 6000,
            'paid_amount' => 6000,
        ]);
        foreach ([
            ['allergies' => 'กุ้ง'],
            ['allergies' => 'ไม่มี', 'health_notes' => '-'],
            ['halal_food' => true],
            ['allergies' => 'ถั่ว'],
        ] as $i => $extra) {
            $last = BookingPassenger::create(['booking_id' => $booking->id, 'name' => "Passenger {$i}", ...$extra]);
        }
        $last->forceFill(['not_going_at' => now()])->save();

        $this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/driver/schedules/{$schedule->id}/manifest")
            ->assertOk()
            ->assertJsonPath('data.summary.care_alerts', 2);
    }
}
