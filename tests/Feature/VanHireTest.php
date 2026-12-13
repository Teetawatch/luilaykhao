<?php

namespace Tests\Feature;

use App\Jobs\SweepVanHiresJob;
use App\Models\Driver;
use App\Models\Payment;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\VanHire;
use App\Models\VanHirePackage;
use App\Models\Vehicle;
use App\Services\VanHireService;
use App\Support\MediaDisk;
use App\Support\SlipStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * เหมารถตู้พร้อมคนขับรายวัน — ขอ → ทีมงานยืนยันรถว่าง+ราคา → จ่าย (สลิป/Beam) → จัดรถที่มีใบอนุญาต
 */
class VanHireTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'c2VjcmV0X2tleV9mb3JfdGVzdHM=';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-21 10:00', 'Asia/Bangkok'));
        Storage::fake(MediaDisk::slipDisk());
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('operator', 'web');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function package(array $overrides = []): VanHirePackage
    {
        return VanHirePackage::create($overrides + [
            'title' => 'เหมารถตู้เที่ยวเชียงใหม่',
            'area' => 'เชียงใหม่',
            'service_zone' => [[18.60, 98.80], [18.60, 99.20], [19.00, 99.20], [19.00, 98.80]],
            'hours_per_day' => 10,
            'vehicle_tiers' => [
                ['key' => 'van', 'label' => 'รถตู้ 10 ที่นั่ง', 'max_passengers' => 10, 'max_luggage' => 8, 'price' => 2500],
            ],
            'overtime_per_hour' => 300,
            'includes' => ['น้ำมัน', 'คนขับ'],
            'excludes' => ['ค่าเข้าสถานที่'],
            'min_days' => 1,
            'max_days' => 5,
            'min_days_ahead' => 2,
        ]);
    }

    private function customer(): User
    {
        return User::factory()->create(['phone' => '0811111111']);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function ask(User $user, VanHirePackage $package, array $overrides = []): TestResponse
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/v1/van-hires', $overrides + [
            'van_hire_package_id' => $package->id,
            'start_date' => '2026-10-30',
            'days' => 2,
            'start_time' => '08:00',
            'pickup_name' => 'โรงแรมริมปิง',
            'pickup_lat' => 18.79,
            'pickup_lng' => 98.99,
            'itinerary' => 'วันแรกดอยสุเทพ วันที่สองแม่กำปอง',
            'passengers' => 6,
            'luggage' => 4,
            'vehicle_key' => 'van',
            'contact_name' => 'สมชาย',
            'contact_phone' => '0811111111',
        ]);
    }

    private function licensedVehicle(array $overrides = []): Vehicle
    {
        $driver = Driver::create([
            'name' => 'ลุงแดง', 'phone' => '0899999999', 'is_active' => true,
            'license_number' => 'ท.2-12345', 'license_expires_at' => '2027-12-31',
        ]);

        return Vehicle::create($overrides + [
            'name' => 'รถตู้ 1', 'type' => 'van', 'capacity' => 10, 'license_plate' => '30-1234',
            'color' => 'ขาว', 'model' => 'Commuter', 'driver_id' => $driver->id,
            'transport_license_no' => 'ขนส่งไม่ประจำทาง 50/2566',
            'transport_license_expires_at' => '2027-06-30',
            'insurance_expires_at' => '2027-03-31',
        ]);
    }

    /** ขอแล้วทีมงานยืนยัน — ใบรอจ่าย */
    private function awaiting(User $user, ?VanHirePackage $package = null): VanHire
    {
        $ref = $this->ask($user, $package ?? $this->package())->assertCreated()->json('data.ref');
        $hire = VanHire::where('ref', $ref)->firstOrFail();

        return app(VanHireService::class)->accept($hire);
    }

    public function test_packages_are_public_and_priced_per_day(): void
    {
        $this->package();
        $this->package(['title' => 'ปิดแล้ว', 'is_active' => false]);

        $this->getJson('/api/v1/van-hire/packages')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.from_price', 2500)
            ->assertJsonPath('data.0.hours_per_day', 10)
            ->assertJsonPath('data.0.includes.0', 'น้ำมัน')
            ->assertJsonPath('data.0.earliest_date', '2026-10-23');
    }

    public function test_a_request_is_priced_by_days_and_tells_the_team(): void
    {
        $admin = $this->admin();
        $user = $this->customer();

        $this->ask($user, $this->package())
            ->assertCreated()
            ->assertJsonPath('data.status', 'requested')
            ->assertJsonPath('data.total_amount', 5000)
            ->assertJsonPath('data.end_date', '2026-10-31')
            ->assertJsonPath('data.can_pay', false);

        $this->assertTrue(SmartNotification::where('user_id', $admin->id)->where('type', 'van_hire_requested')->exists());
    }

    public function test_price_range_and_driver_overnight_fee_shape_the_estimate(): void
    {
        $package = $this->package(['vehicle_tiers' => [
            ['key' => 'van', 'label' => 'รถตู้ 10 ที่นั่ง', 'max_passengers' => 10, 'max_luggage' => 8, 'price' => 2000, 'price_max' => 2500],
        ]]);

        // ค่าค้างคืนตั้งต้น 500 (ค่าตั้งต้นของคอลัมน์) + ช่วงราคาของรถคันถูกสุด
        $this->getJson('/api/v1/van-hire/packages')
            ->assertOk()
            ->assertJsonPath('data.0.from_price', 2000)
            ->assertJsonPath('data.0.from_price_max', 2500)
            ->assertJsonPath('data.0.vehicle_tiers.0.price_max', 2500)
            ->assertJsonPath('data.0.driver_overnight_fee', 500);

        // 3 วัน คนขับค้าง 2 คืน: 2,000×3 + 500×2 = 7,000 ถึง 2,500×3 + 1,000 = 8,500
        $ref = $this->ask($this->customer(), $package, ['days' => 3, 'driver_overnight' => true])
            ->assertCreated()
            ->assertJsonPath('data.overnight_nights', 2)
            ->assertJsonPath('data.overnight_fee', 500)
            ->assertJsonPath('data.total_amount', 7000)
            ->assertJsonPath('data.total_amount_max', 8500)
            ->json('data.ref');

        // ไม่ค้างคืน = ไม่คิด / เหมาวันเดียว = ไม่มีคืนให้ค้าง
        $this->ask($this->customer(), $package, ['days' => 3])
            ->assertJsonPath('data.overnight_nights', 0)
            ->assertJsonPath('data.total_amount', 6000);
        $this->ask($this->customer(), $package, ['days' => 1, 'driver_overnight' => true])
            ->assertJsonPath('data.overnight_nights', 0)
            ->assertJsonPath('data.total_amount', 2000);

        // ทีมงานยืนยันราคาแล้ว = เหลือยอดเดียว
        $admin = $this->admin();
        $id = VanHire::where('ref', $ref)->value('id');
        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/van-hires/{$id}/accept", ['total_amount' => 8000])->assertOk();
        $this->actingAs(VanHire::where('ref', $ref)->first()->user, 'sanctum')->getJson("/api/v1/van-hires/{$ref}")
            ->assertJsonPath('data.total_amount', 8000)
            ->assertJsonPath('data.total_amount_max', null);

        // แพ็กเกจที่ไม่คิดค่าค้างคืน
        $free = $this->package(['title' => 'ไม่คิดค่าค้าง', 'driver_overnight_fee' => null]);
        $this->ask($this->customer(), $free, ['days' => 2, 'driver_overnight' => true])
            ->assertJsonPath('data.overnight_nights', 0)
            ->assertJsonPath('data.total_amount', 5000);
    }

    public function test_request_rules_lead_time_days_zone_and_vehicle_size(): void
    {
        $user = $this->customer();
        $package = $this->package();

        $this->ask($user, $package, ['start_date' => '2026-10-22'])->assertStatus(422);
        $this->ask($user, $package, ['days' => 6])->assertStatus(422);
        $this->ask($user, $package, ['pickup_lat' => 13.75, 'pickup_lng' => 100.50])->assertStatus(422);
        $this->ask($user, $package, ['passengers' => 11])->assertStatus(422);
        $this->ask($user, $package, ['vehicle_key' => 'bus'])->assertStatus(422);
        $this->ask($user, $package, ['start_time' => '25:00'])->assertStatus(422);

        $this->assertSame(0, VanHire::count());
    }

    public function test_the_team_accepts_with_an_adjusted_price_and_the_customer_has_a_day_to_pay(): void
    {
        $admin = $this->admin();
        $user = $this->customer();
        $ref = $this->ask($user, $this->package())->json('data.ref');
        $id = VanHire::where('ref', $ref)->value('id');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/van-hires/{$id}/accept", ['total_amount' => 5600, 'quote_note' => 'รวมค่าทางด่วนแล้ว'])
            ->assertOk()
            ->assertJsonPath('data.status', 'awaiting_payment')
            ->assertJsonPath('data.total_amount', 5600);

        $hire = VanHire::find($id);
        $this->assertTrue($hire->payment_due_at->equalTo(now()->addHours(24)));
        $this->assertTrue(SmartNotification::where('user_id', $user->id)->where('type', 'van_hire_quoted')->exists());

        $this->actingAs($user, 'sanctum')->getJson("/api/v1/van-hires/{$ref}")
            ->assertOk()
            ->assertJsonPath('data.can_pay', true)
            ->assertJsonPath('data.payment.amount', 5600)
            ->assertJsonPath('data.quote_note', 'รวมค่าทางด่วนแล้ว');
    }

    public function test_slip_waits_for_the_team_then_confirms(): void
    {
        $admin = $this->admin();
        $user = $this->customer();
        $hire = $this->awaiting($user);

        $this->actingAs($user, 'sanctum')
            ->post("/api/v1/van-hires/{$hire->ref}/slip", ['slip_image' => UploadedFile::fake()->image('slip.jpg')], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.status', 'payment_review');
        $this->assertTrue(SmartNotification::where('user_id', $admin->id)->where('type', 'van_hire_slip_review')->exists());

        // สลิปไม่ผ่าน — กลับไปรอจ่าย แนบใหม่ได้
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/van-hires/{$hire->id}/reject-slip", ['reason' => 'ยอดไม่ตรง'])
            ->assertOk()
            ->assertJsonPath('data.status', 'awaiting_payment');
        $this->actingAs($user, 'sanctum')->getJson("/api/v1/van-hires/{$hire->ref}")
            ->assertJsonPath('data.slip_reject_reason', 'ยอดไม่ตรง');

        $this->actingAs($user, 'sanctum')
            ->post("/api/v1/van-hires/{$hire->ref}/slip", ['slip_image' => UploadedFile::fake()->image('slip2.jpg')], ['Accept' => 'application/json'])
            ->assertOk();
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/van-hires/{$hire->id}/approve-slip")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed');

        $fresh = $hire->fresh();
        $this->assertSame(SlipStatus::APPROVED, $fresh->slip_status);
        $this->assertEquals(5000, (float) $fresh->paid_amount);
        $this->assertTrue(SmartNotification::where('user_id', $user->id)->where('type', 'van_hire_confirmed')->exists());
    }

    public function test_only_licensed_vehicles_are_assigned_and_never_on_a_clashing_day(): void
    {
        $admin = $this->admin();
        $hire = $this->awaiting($this->customer());
        app(VanHireService::class)->confirmPayment($hire);

        $bare = Vehicle::create(['name' => 'ไม่มีป้ายเหลือง', 'type' => 'van', 'capacity' => 10, 'license_plate' => 'กข 1']);
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/van-hires/{$hire->id}/assign", ['vehicle_id' => $bare->id])
            ->assertStatus(422);

        // รถคันนี้วิ่งทริปวันที่ 31
        $vehicle = $this->licensedVehicle();
        $trip = Trip::create([
            'title' => 'ดอยอินทนนท์', 'slug' => 'van-hire-trip-'.uniqid(), 'type' => 'trekking',
            'location' => 'เชียงใหม่', 'difficulty' => 'easy', 'duration_days' => 2,
            'max_participants' => 10, 'price_per_person' => 3000, 'status' => 'active',
        ]);
        $round = TripSchedule::create([
            'trip_id' => $trip->id, 'departure_date' => '2026-10-31', 'return_date' => '2026-11-01',
            'total_seats' => 10, 'booked_seats' => 0, 'transport_type' => 'van', 'status' => 'open',
            'vehicle_id' => $vehicle->id,
        ]);
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/van-hires/{$hire->id}/assign", ['vehicle_id' => $vehicle->id])
            ->assertStatus(422)
            ->assertJsonPath('message', 'รถคันนี้วิ่งทริป ดอยอินทนนท์ วันที่ 31/10/2026');

        $round->update(['status' => 'cancelled']);
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/van-hires/{$hire->id}/assign", ['vehicle_id' => $vehicle->id])
            ->assertOk()
            ->assertJsonPath('data.vehicle_plate', '30-1234')
            ->assertJsonPath('data.driver_name', 'ลุงแดง');

        $this->assertTrue(SmartNotification::where('user_id', $hire->user_id)->where('type', 'van_hire_assigned')->exists());

        // ใบเหมาอีกใบช่วงเดียวกันใช้รถคันเดิมไม่ได้
        $other = $this->awaiting($this->customer());
        app(VanHireService::class)->confirmPayment($other);
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/van-hires/{$other->id}/assign", ['vehicle_id' => $vehicle->id])
            ->assertStatus(422)
            ->assertJsonPath('message', "รถคันนี้ติดงานเหมา {$hire->ref} ในช่วงวันเดียวกัน");
    }

    public function test_customer_cancel_refunds_by_policy_and_staff_cancel_refunds_in_full(): void
    {
        $user = $this->customer();
        $service = app(VanHireService::class);

        // จ่ายแล้ว ยกเลิกล่วงหน้า 9 วัน — คืนเต็ม
        $hire = $service->confirmPayment($this->awaiting($user));
        $this->actingAs($user, 'sanctum')->getJson("/api/v1/van-hires/{$hire->ref}")
            ->assertJsonPath('data.cancellation.refund_percent', 100);

        // ล่วงหน้า 5 วัน — คืนครึ่ง
        Carbon::setTestNow(Carbon::parse('2026-10-25 09:00', 'Asia/Bangkok'));
        $this->actingAs($user, 'sanctum')->postJson("/api/v1/van-hires/{$hire->ref}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.refund_amount', 2500)
            ->assertJsonPath('data.refund_status', 'pending');

        // ทีมงานยกเลิก — คืนเต็ม แล้วบันทึกว่าโอนคืนแล้ว
        Carbon::setTestNow(Carbon::parse('2026-10-21 10:00', 'Asia/Bangkok'));
        $admin = $this->admin();
        $second = $service->confirmPayment($this->awaiting($this->customer()));
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/van-hires/{$second->id}/cancel", ['reason' => 'รถเสีย'])
            ->assertOk()
            ->assertJsonPath('data.refund_amount', 5000);
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/van-hires/{$second->id}/refunded", ['note' => 'โอนแล้ว'])
            ->assertOk()
            ->assertJsonPath('data.refund_status', 'refunded');
        $this->assertTrue(SmartNotification::where('user_id', $second->user_id)->where('type', 'van_hire_refunded')->exists());

        // ยังไม่จ่าย — ยกเลิกเฉย ๆ ไม่มีคืนเงิน
        $unpaid = $this->awaiting($user);
        $this->actingAs($user, 'sanctum')->postJson("/api/v1/van-hires/{$unpaid->ref}/cancel")
            ->assertOk()
            ->assertJsonPath('data.refund_amount', null);
    }

    public function test_admin_deletes_finished_requests_only(): void
    {
        $admin = $this->admin();
        $operator = User::factory()->create();
        $operator->assignRole('operator');
        $service = app(VanHireService::class);

        // ใบที่ยังไม่จบ — ลบไม่ได้ ต้องปฏิเสธ/ยกเลิกก่อน
        $open = $this->awaiting($this->customer());
        $this->actingAs($admin, 'sanctum')->getJson("/api/v1/admin/van-hires/{$open->id}")
            ->assertJsonPath('data.deletion_problem', fn ($v) => is_string($v));
        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/van-hires/{$open->id}")->assertStatus(422);

        // ปฏิเสธแล้ว — แอดมินลบได้ ผู้ช่วย (operator) ลบไม่ได้; สลิปเก่าหายตามไปด้วย
        Storage::disk(MediaDisk::slipDisk())->put('slips/van-hires/old.jpg', 'x');
        $open->update(['slip_path' => 'slips/van-hires/old.jpg']);
        $declined = $service->decline($open, 'รถไม่ว่าง');
        $this->actingAs($admin, 'sanctum')->getJson("/api/v1/admin/van-hires/{$declined->id}")
            ->assertJsonPath('data.deletion_problem', null);
        $this->actingAs($operator, 'sanctum')->deleteJson("/api/v1/admin/van-hires/{$declined->id}")->assertForbidden();
        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/van-hires/{$declined->id}")->assertOk();
        $this->assertNull(VanHire::find($declined->id));
        Storage::disk(MediaDisk::slipDisk())->assertMissing('slips/van-hires/old.jpg');

        // ยกเลิกแต่ยังค้างโอนคืน — ลบไม่ได้จนบันทึกโอนคืน
        $paid = $service->confirmPayment($this->awaiting($this->customer()));
        $cancelled = $service->cancelByStaff($paid, 'รถเสีย');
        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/van-hires/{$cancelled->id}")->assertStatus(422);
        $service->markRefunded($cancelled);
        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/van-hires/{$cancelled->id}")->assertOk();

        // เงิน Beam ที่ต้องคืนลูกค้า (เข้ามาหลังใบปิด) — ลบไม่ได้ ร่องรอยต้องอยู่จนคืนเงิน
        $expired = $this->awaiting($this->customer());
        $expired->update(['status' => VanHire::STATUS_EXPIRED]);
        $payment = Payment::create([
            'van_hire_id' => $expired->id, 'purpose' => Payment::PURPOSE_VAN_HIRE, 'provider' => 'beam',
            'reference_id' => $expired->ref.'-1', 'amount' => 5000, 'currency' => 'THB',
            'status' => Payment::STATUS_PENDING, 'user_id' => $expired->user_id, 'failure_code' => 'van_hire_not_payable',
        ]);
        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/van-hires/{$expired->id}")->assertStatus(422);
        $payment->update(['failure_code' => null]);
        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/van-hires/{$expired->id}")->assertOk();
        $this->assertNull(Payment::find($payment->id));
    }

    public function test_sweep_expires_unpaid_and_unanswered_and_closes_finished_jobs(): void
    {
        $user = $this->customer();
        $package = $this->package();
        $unpaid = $this->awaiting($user, $package);
        $unanswered = VanHire::where('ref', $this->ask($user, $package, ['start_date' => '2026-10-24'])->json('data.ref'))->first();
        $done = app(VanHireService::class)->confirmPayment($this->awaiting($this->customer(), $package));

        Carbon::setTestNow(Carbon::parse('2026-10-24 08:00', 'Asia/Bangkok'));
        (new SweepVanHiresJob)->handle(app(VanHireService::class));

        $this->assertSame('expired', $unpaid->fresh()->status);
        $this->assertSame('expired', $unanswered->fresh()->status);
        $this->assertSame('confirmed', $done->fresh()->status);
        $this->assertTrue(SmartNotification::where('user_id', $user->id)->where('type', 'van_hire_expired')->exists());

        Carbon::setTestNow(Carbon::parse('2026-11-02 08:00', 'Asia/Bangkok'));
        (new SweepVanHiresJob)->handle(app(VanHireService::class));
        $this->assertSame('completed', $done->fresh()->status);
    }

    public function test_others_cannot_see_a_hire_and_customers_never_see_cost(): void
    {
        $admin = $this->admin();
        $hire = $this->awaiting($this->customer());
        $hire->update(['cost' => 3500, 'admin_note' => 'ใช้รถพาร์ทเนอร์']);

        $this->actingAs($this->customer(), 'sanctum')->getJson("/api/v1/van-hires/{$hire->ref}")->assertNotFound();

        $json = $this->actingAs($hire->user, 'sanctum')->getJson("/api/v1/van-hires/{$hire->ref}")->assertOk()->json('data');
        $this->assertArrayNotHasKey('cost', $json);
        $this->assertArrayNotHasKey('admin_note', $json);

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/van-hires?status=all')
            ->assertOk()
            ->assertJsonPath('data.items.0.cost', 3500);
        $this->actingAs($hire->user, 'sanctum')->getJson('/api/v1/admin/van-hires')->assertForbidden();
    }

    public function test_admin_manages_packages(): void
    {
        $admin = $this->admin();

        $id = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/van-hire-packages', [
            'title' => 'เหมารถตู้กรุงเทพ',
            'hours_per_day' => 12,
            'vehicle_tiers' => [['label' => 'รถตู้ VIP', 'max_passengers' => 9, 'price' => 3500]],
            'includes' => ['น้ำมัน', ' ', 'คนขับ'],
            'min_days' => 1,
            'max_days' => 3,
            'min_days_ahead' => 1,
        ])->assertCreated()->json('data.id');

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/van-hire-packages')
            ->assertOk()
            ->assertJsonPath('data.0.driver_overnight_fee', 500)
            ->assertJsonPath('data.0.vehicle_tiers.0.price_max', null)
            ->assertJsonPath('data.0.vehicle_tiers.0.key', 'v1')
            ->assertJsonPath('data.0.includes', ['น้ำมัน', 'คนขับ']);

        // แก้ช่วงราคาและค่าค้างคืน — ราคาสูงสุดไม่มากกว่าราคาต่ำสุด = ราคาเดียว
        $this->actingAs($admin, 'sanctum')->putJson("/api/v1/admin/van-hire-packages/{$id}", [
            'title' => 'เหมารถตู้กรุงเทพ', 'hours_per_day' => 12, 'min_days' => 1, 'max_days' => 3, 'min_days_ahead' => 1,
            'vehicle_tiers' => [
                ['key' => 'v1', 'label' => 'รถตู้ VIP', 'max_passengers' => 9, 'price' => 3500, 'price_max' => 4000],
                ['key' => 'v2', 'label' => 'รถตู้ใหญ่', 'max_passengers' => 13, 'price' => 4500, 'price_max' => 4500],
            ],
            'driver_overnight_fee' => 700,
        ])->assertOk();
        $saved = VanHirePackage::find($id);
        $this->assertSame(700.0, $saved->overnightFee());
        $this->assertSame(4000.0, $saved->vehicleTiers()[0]['price_max']);
        $this->assertNull($saved->vehicleTiers()[1]['price_max']);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/van-hire-packages', [
            'title' => 'ผิด', 'hours_per_day' => 10, 'vehicle_tiers' => [['label' => 'x', 'max_passengers' => 9, 'price' => 1]],
            'min_days' => 3, 'max_days' => 1, 'min_days_ahead' => 1,
        ])->assertStatus(422);

        // มีคำขอแล้ว — ลบ = ปิดขาย
        $this->ask($this->customer(), VanHirePackage::find($id), ['start_date' => '2026-10-25', 'days' => 1, 'pickup_lat' => 13.75, 'pickup_lng' => 100.5, 'passengers' => 4, 'vehicle_key' => 'v1'])->assertCreated();
        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/van-hire-packages/{$id}")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
    }

    public function test_packages_show_van_photos_and_drivers_first_names_only(): void
    {
        $admin = $this->admin();
        $somchai = Driver::create(['name' => 'นายสมชาย ใจดี', 'phone' => '0811112222', 'photo' => 'https://cdn.test/media/somchai.jpg', 'is_active' => true]);
        $noPhoto = Driver::create(['name' => 'ลุงไม่มีรูป', 'phone' => '0811113333', 'is_active' => true]);
        $retired = Driver::create(['name' => 'ลุงเกษียณ', 'phone' => '0811114444', 'photo' => 'https://cdn.test/media/old.jpg', 'is_active' => false]);

        $id = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/van-hire-packages', [
            'title' => 'เหมารถตู้กรุงเทพ',
            'hours_per_day' => 12,
            'vehicle_tiers' => [['label' => 'รถตู้ VIP', 'max_passengers' => 9, 'price' => 3500]],
            'vehicle_photos' => ['https://cdn.test/media/van-front.jpg', ' ', 'https://cdn.test/media/van-seats.jpg'],
            'driver_ids' => [$somchai->id, $noPhoto->id, $retired->id],
            'min_days' => 1, 'max_days' => 3, 'min_days_ahead' => 1,
        ])->assertCreated()->json('data.id');

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/van-hire-packages')
            ->assertJsonPath('data.0.vehicle_photos', ['https://cdn.test/media/van-front.jpg', 'https://cdn.test/media/van-seats.jpg'])
            ->assertJsonPath('data.0.driver_ids', [$somchai->id, $noPhoto->id, $retired->id]);

        $this->getJson("/api/v1/van-hire/packages/{$id}")
            ->assertOk()
            ->assertJsonPath('data.vehicle_photos.1', 'https://cdn.test/media/van-seats.jpg')
            ->assertJsonPath('data.drivers', [['name' => 'สมชาย', 'photo' => 'https://cdn.test/media/somchai.jpg']])
            ->assertJsonMissingPath('data.drivers.0.phone');

        // คนขับที่ไม่มีในทะเบียนเลือกไม่ได้
        $this->actingAs($admin, 'sanctum')->putJson("/api/v1/admin/van-hire-packages/{$id}", [
            'title' => 'เหมารถตู้กรุงเทพ', 'hours_per_day' => 12,
            'vehicle_tiers' => [['label' => 'รถตู้ VIP', 'max_passengers' => 9, 'price' => 3500]],
            'driver_ids' => [999999], 'min_days' => 1, 'max_days' => 3, 'min_days_ahead' => 1,
        ])->assertStatus(422);
    }

    public function test_assigned_hire_shows_the_real_van_and_driver_photos_only_after_assignment(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $hire = $this->awaiting($customer);
        app(VanHireService::class)->confirmPayment($hire);

        $vehicle = $this->licensedVehicle(['images' => ['https://cdn.test/media/van-1.jpg']]);
        $vehicle->driver->update(['photo' => 'https://cdn.test/media/lung-daeng.jpg']);

        $this->actingAs($customer, 'sanctum')->getJson("/api/v1/van-hires/{$hire->ref}")
            ->assertJsonPath('data.vehicle_photos', [])
            ->assertJsonPath('data.driver_photo', null);

        // จากทะเบียน: รูปรถในทะเบียน + รูปคนขับในทะเบียน
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/van-hires/{$hire->id}/assign", ['vehicle_id' => $vehicle->id])->assertOk();
        $this->actingAs($customer, 'sanctum')->getJson("/api/v1/van-hires/{$hire->ref}")
            ->assertJsonPath('data.vehicle_photos', ['https://cdn.test/media/van-1.jpg'])
            ->assertJsonPath('data.driver_photo', 'https://cdn.test/media/lung-daeng.jpg');

        // รถพาร์ทเนอร์: ใช้รูปที่แนบตอนจัดรถ
        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/van-hires/{$hire->id}/assign", [
            'provider_name' => 'หจก. รถตู้เชียงใหม่', 'provider_license_no' => 'ขนส่ง 12/2566',
            'vehicle_plate' => '40-5678', 'driver_name' => 'พี่ต้น', 'driver_phone' => '0822222222',
            'vehicle_photo' => 'https://cdn.test/media/partner-van.jpg',
            'driver_photo' => 'https://cdn.test/media/ton.jpg',
        ])->assertOk()->assertJsonPath('data.assigned_driver_photo', 'https://cdn.test/media/ton.jpg');
        $this->actingAs($customer, 'sanctum')->getJson("/api/v1/van-hires/{$hire->ref}")
            ->assertJsonPath('data.vehicle_photos', ['https://cdn.test/media/partner-van.jpg'])
            ->assertJsonPath('data.driver_photo', 'https://cdn.test/media/ton.jpg');
    }

    public function test_beam_payment_confirms_the_hire_and_late_money_is_flagged(): void
    {
        config([
            'payment.provider' => 'beam',
            'payment.beam.merchant_id' => 'merchant_test',
            'payment.beam.api_key' => 'key_test',
            'payment.beam.webhook_secret' => self::SECRET,
            'payment.beam.base_url' => 'https://playground.api.beamcheckout.com',
            'payment.beam.qr_ttl_minutes' => 15,
        ]);
        Http::fake([
            '*/api/v1/charges' => Http::response([
                'chargeId' => 'ch_van_1',
                'actionRequired' => 'ENCODED_IMAGE',
                'paymentMethodType' => 'QR_PROMPT_PAY',
                'encodedImage' => ['imageBase64Encoded' => 'iVBORw0KGgo=', 'rawData' => '000201'],
            ], 200),
        ]);

        $user = $this->customer();
        $hire = $this->awaiting($user);

        $this->actingAs($user, 'sanctum')->postJson("/api/v1/van-hires/{$hire->ref}/beam")
            ->assertCreated()
            ->assertJsonPath('data.purpose', 'van_hire')
            ->assertJsonPath('data.amount', 5000);
        $payment = Payment::sole();
        $this->assertSame($hire->id, $payment->van_hire_id);

        // คนอื่นดูสถานะใบชำระนี้ไม่ได้
        $this->actingAs($this->customer(), 'sanctum')->getJson("/api/v1/payments/beam/{$payment->id}")->assertForbidden();

        $this->postWebhook(['referenceId' => $payment->reference_id, 'chargeId' => 'ch_van_1', 'status' => 'SUCCEEDED'])->assertOk();

        $fresh = $hire->fresh();
        $this->assertSame('confirmed', $fresh->status);
        $this->assertSame('beam_qr_prompt_pay', $fresh->payment_method);

        $this->get('/payment/return?payment='.$payment->id)
            ->assertOk()
            ->assertSee('/van-hire/bookings/'.$hire->ref, false);

        // ใบที่หมดเวลาไปแล้ว — เงินที่เข้ามาทีหลังต้องมีคนโอนคืน
        $admin = $this->admin();
        $late = $this->awaiting($this->customer());
        Http::fake(['*/api/v1/charges' => Http::response(['chargeId' => 'ch_van_2', 'actionRequired' => 'ENCODED_IMAGE'], 200)]);
        $this->actingAs($late->user, 'sanctum')->postJson("/api/v1/van-hires/{$late->ref}/beam")->assertCreated();
        $latePayment = Payment::where('van_hire_id', $late->id)->sole();
        $late->update(['status' => VanHire::STATUS_EXPIRED]);

        $this->postWebhook(['referenceId' => $latePayment->reference_id, 'status' => 'SUCCEEDED'])->assertOk();
        $this->assertSame('expired', $late->fresh()->status);
        $this->assertSame('van_hire_not_payable', $latePayment->fresh()->failure_code);
        $this->assertTrue(SmartNotification::where('user_id', $admin->id)->where('type', 'payment_needs_refund')->exists());
    }

    private function postWebhook(array $payload, string $event = 'charge.succeeded'): TestResponse
    {
        $body = json_encode($payload);
        $signature = base64_encode(hash_hmac('sha256', $body, base64_decode(self::SECRET), true));

        return $this->call('POST', '/api/v1/payments/beam/webhook', [], [], [], [
            'HTTP_X-Beam-Signature' => $signature,
            'HTTP_X-Beam-Event' => $event,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], $body);
    }
}
