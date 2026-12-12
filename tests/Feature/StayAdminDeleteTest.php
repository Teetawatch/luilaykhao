<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Stay;
use App\Models\StayBooking;
use App\Models\StayRoomType;
use App\Models\User;
use App\Support\MediaDisk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** แอดมินลบประวัติใบจองที่พัก / ลบที่พัก / ลบห้อง ได้จริง — ใบที่ยังไม่จบต้องยกเลิกก่อน */
class StayAdminDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(MediaDisk::slipDisk());
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('operator', 'web');
    }

    private function user(?string $role = null): User
    {
        $user = User::factory()->create();
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    private function stay(): Stay
    {
        return Stay::create([
            'name' => 'บ้านดินริมดอย',
            'slug' => 'baan-din-'.uniqid(),
            'type' => 'homestay',
            'province' => 'เชียงใหม่',
            'address' => '99 หมู่ 5',
            'host_name' => 'ลุงคำ',
            'host_phone' => '0811111111',
            'booking_mode' => Stay::MODE_INSTANT,
            'cancellation_policy' => 'moderate',
            'commission_percent' => 10,
            'status' => Stay::STATUS_ACTIVE,
            'host_token' => Stay::newHostToken(),
        ]);
    }

    private function room(Stay $stay): StayRoomType
    {
        return $stay->roomTypes()->create([
            'name' => 'ห้องคู่วิวนา',
            'units' => 2,
            'base_guests' => 2,
            'max_guests' => 3,
            'price_per_night' => 1000,
        ]);
    }

    /** จองทันทีแล้วแนบสลิป → ใบอยู่ที่ "กำลังตรวจสลิป" พร้อมไฟล์สลิป */
    private function bookWithSlip(Stay $stay, StayRoomType $room): StayBooking
    {
        $customer = $this->user();
        $in = now('Asia/Bangkok')->startOfDay()->addWeeks(4)->startOfWeek(Carbon::MONDAY);

        $ref = $this->actingAs($customer, 'sanctum')->postJson("/api/v1/stays/{$stay->slug}/bookings", [
            'room_type_id' => $room->id,
            'check_in' => $in->toDateString(),
            'check_out' => $in->copy()->addDays(2)->toDateString(),
            'units' => 1,
            'guests' => 2,
            'guest_name' => 'สมหญิง ใจดี',
            'guest_phone' => '0899999999',
        ])->assertCreated()->json('data.ref');

        $this->actingAs($customer, 'sanctum')->post("/api/v1/stay-bookings/{$ref}/slip", [
            'slip_image' => UploadedFile::fake()->image('slip.jpg'),
        ], ['Accept' => 'application/json'])->assertOk();

        return StayBooking::where('ref', $ref)->firstOrFail();
    }

    private function cancel(User $admin, StayBooking $booking, ?float $refund = 0): void
    {
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/stay-bookings/{$booking->ref}/cancel", array_filter([
                'reason' => 'ทดสอบ',
                'refund_amount' => $refund,
            ], fn ($v) => $v !== null))
            ->assertOk();
    }

    public function test_admin_deletes_a_closed_booking_with_its_slip_and_payments(): void
    {
        $stay = $this->stay();
        $booking = $this->bookWithSlip($stay, $this->room($stay));
        $admin = $this->user('admin');
        Storage::disk(MediaDisk::slipDisk())->assertExists($booking->slip_path);
        Payment::create([
            'stay_booking_id' => $booking->id,
            'purpose' => Payment::PURPOSE_STAY,
            'provider' => 'beam',
            'reference_id' => $booking->ref.'-1',
            'amount' => 2000,
            'status' => Payment::STATUS_FAILED,
            'payment_method_type' => 'QR_PROMPT_PAY',
        ]);

        // ยังไม่จบ — ลบไม่ได้
        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/stay-bookings/{$booking->ref}")
            ->assertStatus(422);

        $this->cancel($admin, $booking);

        // operator ไม่มีสิทธิ์ลบ
        $this->actingAs($this->user('operator'), 'sanctum')->deleteJson("/api/v1/admin/stay-bookings/{$booking->ref}")
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/stay-bookings/{$booking->ref}")
            ->assertOk();

        $this->assertDatabaseMissing('stay_bookings', ['id' => $booking->id]);
        $this->assertDatabaseMissing('payments', ['stay_booking_id' => $booking->id]);
        Storage::disk(MediaDisk::slipDisk())->assertMissing($booking->slip_path);
    }

    public function test_pending_refund_blocks_deletion_until_marked_refunded(): void
    {
        $stay = $this->stay();
        $booking = $this->bookWithSlip($stay, $this->room($stay));
        $admin = $this->user('admin');

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/stay-bookings/{$booking->ref}/confirm-payment")->assertOk();
        $this->cancel($admin, $booking, null); // คืนเต็มจำนวน → รอโอนคืน

        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/stay-bookings/{$booking->ref}")
            ->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'เงินคืน'));

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/stay-bookings/{$booking->ref}/refunded")->assertOk();

        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/stay-bookings/{$booking->ref}")
            ->assertOk();
        $this->assertDatabaseMissing('stay_bookings', ['id' => $booking->id]);
    }

    public function test_admin_deletes_a_stay_with_its_booking_history(): void
    {
        $stay = $this->stay();
        $room = $this->room($stay);
        $booking = $this->bookWithSlip($stay, $room);
        $admin = $this->user('admin');

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/stays')
            ->assertOk()->assertJsonPath('data.stays.0.bookings_count', 1);

        // ใบจองยังไม่จบ — ไม่ยอมลบ และไม่พักการขายเงียบ ๆ
        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/stays/{$stay->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, $booking->ref));
        $this->assertSame(Stay::STATUS_ACTIVE, $stay->fresh()->status);

        $this->cancel($admin, $booking);

        // มีประวัติการจอง — operator ลบไม่ได้
        $this->actingAs($this->user('operator'), 'sanctum')->deleteJson("/api/v1/admin/stays/{$stay->id}")
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/stays/{$stay->id}")
            ->assertOk();

        $this->assertDatabaseMissing('stays', ['id' => $stay->id]);
        $this->assertDatabaseMissing('stay_room_types', ['id' => $room->id]);
        $this->assertDatabaseMissing('stay_bookings', ['id' => $booking->id]);
        Storage::disk(MediaDisk::slipDisk())->assertMissing($booking->slip_path);
    }

    public function test_operator_can_still_delete_a_stay_without_bookings(): void
    {
        $stay = $this->stay();
        $this->room($stay);

        $this->actingAs($this->user('operator'), 'sanctum')->deleteJson("/api/v1/admin/stays/{$stay->id}")
            ->assertOk();
        $this->assertDatabaseMissing('stays', ['id' => $stay->id]);
    }

    public function test_room_is_deleted_for_real_and_old_bookings_keep_its_name(): void
    {
        $stay = $this->stay();
        $room = $this->room($stay);
        $booking = $this->bookWithSlip($stay, $room);
        $admin = $this->user('admin');

        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/stay-rooms/{$room->id}")
            ->assertStatus(422);

        $this->cancel($admin, $booking);

        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/stay-rooms/{$room->id}")
            ->assertOk();

        $this->assertDatabaseMissing('stay_room_types', ['id' => $room->id]);
        $booking->refresh();
        $this->assertNull($booking->room_type_id);
        $this->assertSame('ห้องคู่วิวนา', $booking->room_name);

        $this->actingAs($admin, 'sanctum')->getJson("/api/v1/admin/stay-bookings/{$booking->ref}")->assertOk();
    }
}
