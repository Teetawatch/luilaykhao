<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\NationalPark;
use App\Models\ParkStamp;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\MediaDisk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ParkStampTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['services.anthropic.key' => null]);
        $this->user = User::factory()->create();
    }

    private function park(string $code): NationalPark
    {
        return NationalPark::where('code', $code)->firstOrFail();
    }

    private function save(string $code, array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->post('/api/v1/me/park-stamps', $extra + [
            'national_park_id' => $this->park($code)->id,
            'page' => UploadedFile::fake()->image('page.jpg', 60, 80),
            'stamp' => UploadedFile::fake()->image('stamp.png', 40, 40),
        ], ['Accept' => 'application/json']);
    }

    private function fakeAnswer(array $answer): void
    {
        config(['services.anthropic.key' => 'test-key']);
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'text', 'text' => json_encode($answer)]],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
        ])]);
    }

    private function recognize()
    {
        return $this->actingAs($this->user)->post('/api/v1/me/park-stamps/recognize', [
            'page' => UploadedFile::fake()->image('page.jpg', 60, 80),
        ], ['Accept' => 'application/json']);
    }

    private function completedTrip(): Trip
    {
        $trip = Trip::create([
            'title' => 'ภูกระดึง', 'slug' => 'pkd-'.uniqid(), 'type' => 'trekking', 'location' => 'เลย',
            'region' => 'northeast', 'difficulty' => 'medium', 'duration_days' => 2, 'max_participants' => 10,
            'price_per_person' => 2500, 'status' => 'active',
        ]);
        $date = now('Asia/Bangkok')->subDays(20)->toDateString();
        $schedule = TripSchedule::create([
            'trip_id' => $trip->id, 'departure_date' => $date, 'return_date' => $date, 'total_seats' => 10,
            'booked_seats' => 1, 'transport_type' => 'van', 'status' => 'open',
        ]);
        Booking::create([
            'booking_ref' => 'LLK-20200101-0001', 'user_id' => $this->user->id, 'schedule_id' => $schedule->id,
            'status' => 'completed', 'total_amount' => 2500, 'paid_amount' => 2500,
        ]);

        return $trip;
    }

    public function test_every_park_is_seeded_with_known_provinces(): void
    {
        $this->assertSame(133, NationalPark::where('kind', 'national')->count());
        $this->assertSame(23, NationalPark::where('kind', 'preparing')->count());
        $this->assertSame(91, NationalPark::where('kind', 'forest')->count());
        // ชื่อซ้ำกันได้ รหัสแยกให้
        $this->assertSame(2, NationalPark::where('name', 'เขาหลวง')->count());

        $book = $this->actingAs($this->user)->getJson('/api/v1/me/park-stamps')->assertOk()->json('data');
        $this->assertSame(
            ['collected' => 0, 'total' => 156, 'forest_collected' => 0, 'forest_total' => 91],
            $book['summary'],
        );
        foreach ($book['parks'] as $park) {
            $this->assertNotEmpty($park['provinces']);
            $this->assertNotContains(null, $park['provinces'], $park['name']);
        }
    }

    public function test_saving_counts_main_and_forest_parks_separately(): void
    {
        $this->save('1001', ['stamped_on' => '2026-01-05', 'note' => '  หนาวมาก '])
            ->assertCreated()
            ->assertJsonPath('data.summary.collected', 1)
            ->assertJsonPath('data.stamp.note', 'หนาวมาก');
        $this->save('4047')->assertCreated()
            ->assertJsonPath('data.summary.collected', 1)
            ->assertJsonPath('data.summary.forest_collected', 1);

        $this->actingAs($this->user)->getJson('/api/v1/me/passport')->assertOk()
            ->assertJsonPath('data.park_stamps.collected', 1);
    }

    public function test_images_live_on_the_private_disk_behind_signed_links(): void
    {
        $stamp = $this->save('1001')->json('data.stamp');
        $row = ParkStamp::firstOrFail();

        $this->assertStringStartsWith('park-stamps/'.$this->user->id.'/', $row->page_path);
        Storage::disk('local')->assertExists([$row->page_path, $row->stamp_path]);
        // ดิสก์จำลองของเทสต์ทำลิงก์หมดอายุแบบของมันเอง
        $this->assertStringContainsString('expiration=', $stamp['page_url']);
        $this->assertTrue(MediaDisk::isPrivatePath($row->stamp_path));
    }

    public function test_saving_the_same_park_again_replaces_the_picture_and_removes_the_old_files(): void
    {
        $first = $this->save('1001')->json('data.stamp');
        $old = ParkStamp::firstOrFail();
        $second = $this->save('1001', ['stamped_on' => '2026-02-01'])->assertCreated()->json('data.stamp');

        $this->assertSame(1, ParkStamp::count());
        $this->assertSame($first['id'], $second['id']);
        $this->assertNotSame($first['image_key'], $second['image_key']);
        Storage::disk('local')->assertMissing([$old->page_path, $old->stamp_path]);
    }

    public function test_only_the_owner_can_read_change_or_delete(): void
    {
        $id = $this->save('1001')->json('data.stamp.id');
        $other = User::factory()->create();

        $this->actingAs($other)->getJson('/api/v1/me/park-stamps')->assertOk()->assertJsonCount(0, 'data.stamps');
        $this->actingAs($other)->putJson("/api/v1/me/park-stamps/{$id}", ['note' => 'x'])->assertNotFound();
        $this->actingAs($other)->deleteJson("/api/v1/me/park-stamps/{$id}")->assertNotFound();
        $this->assertSame(1, ParkStamp::count());
    }

    public function test_the_park_can_be_corrected_but_not_onto_one_already_collected(): void
    {
        $id = $this->save('1009')->json('data.stamp.id');
        $this->save('1001');

        $this->actingAs($this->user)
            ->putJson("/api/v1/me/park-stamps/{$id}", ['national_park_id' => $this->park('1001')->id])
            ->assertStatus(422);
        $this->actingAs($this->user)
            ->putJson("/api/v1/me/park-stamps/{$id}", ['national_park_id' => $this->park('4047')->id])
            ->assertOk()
            ->assertJsonPath('data.summary.forest_collected', 1);
    }

    public function test_only_finished_trips_can_be_linked_and_future_dates_are_refused(): void
    {
        $trip = $this->completedTrip();
        $other = Trip::create([...$trip->only(['title', 'type', 'location', 'region', 'difficulty', 'duration_days', 'max_participants', 'price_per_person', 'status']), 'slug' => 'other']);

        $this->save('1002', ['trip_id' => $trip->id])->assertCreated()->assertJsonPath('data.stamp.trip.id', $trip->id);
        $this->save('1001', ['trip_id' => $other->id])->assertStatus(422);
        $this->save('1001', ['stamped_on' => now('Asia/Bangkok')->addDay()->toDateString()])->assertStatus(422);
        // ถูกปฏิเสธแล้วต้องไม่มีไฟล์ค้าง
        $this->assertCount(2, Storage::disk('local')->allFiles('park-stamps'));
    }

    public function test_deleting_a_stamp_or_the_account_removes_the_files(): void
    {
        $id = $this->save('1001')->json('data.stamp.id');
        $this->save('1002');
        $this->actingAs($this->user)->deleteJson("/api/v1/me/park-stamps/{$id}")->assertOk()
            ->assertJsonPath('data.summary.collected', 1);
        $this->assertCount(2, Storage::disk('local')->allFiles('park-stamps'));

        $this->user->forceFill(['password' => null])->save();
        $this->actingAs($this->user)->deleteJson('/api/v1/auth/account')->assertOk();
        $this->assertCount(0, Storage::disk('local')->allFiles('park-stamps'));
    }

    public function test_recognition_only_returns_known_parks_and_real_past_dates(): void
    {
        $this->fakeAnswer(['codes' => ['1009', '4047', 'ไม่มีจริง', '1009'], 'stamped_on' => '2026-02-31']);

        $this->recognize()->assertOk()
            ->assertJsonPath('data.candidates', [$this->park('1009')->id, $this->park('4047')->id])
            ->assertJsonPath('data.stamped_on', null);

        Http::assertSent(fn (HttpRequest $r) => $r['messages'][0]['content'][0]['type'] === 'image'
            && str_contains($r['system'][0]['text'], '1009 | อุทยานแห่งชาติ | เขาหลวง'));
        $this->assertSame(0, ParkStamp::count());
        $this->assertCount(0, Storage::disk('local')->allFiles('park-stamps'));
    }

    public function test_recognition_never_blocks_the_customer(): void
    {
        // ไม่มีคีย์
        Http::fake();
        $this->recognize()->assertOk()->assertJsonPath('data.candidates', []);
        Http::assertNothingSent();

        // ครบโควตาเดือน
        config(['services.anthropic.key' => 'test-key', 'park_stamps.recognize_monthly_calls' => 0]);
        $this->recognize()->assertOk()->assertJsonPath('data.candidates', []);
        Http::assertNothingSent();
    }

    public function test_recognition_survives_an_api_error(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        Http::fake(['api.anthropic.com/*' => Http::response('nope', 400)]);
        $this->recognize()->assertOk()->assertJsonPath('data.candidates', []);
    }

    public function test_admin_manages_the_list_but_cannot_delete_a_collected_park(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $payload = ['code' => '1200', 'name' => 'ทดสอบ', 'kind' => 'national', 'provinces' => ['loei'], 'aliases' => ['เทส'], 'is_active' => true];

        $this->actingAs($this->user)->postJson('/api/v1/admin/national-parks', $payload)->assertForbidden();
        $id = $this->actingAs($admin)->postJson('/api/v1/admin/national-parks', $payload)->assertCreated()->json('data.id');
        $this->assertSame('northeast', NationalPark::find($id)->region);
        $this->actingAs($admin)->postJson('/api/v1/admin/national-parks', $payload)->assertStatus(422);

        $this->save('1200')->assertCreated();
        $this->actingAs($admin)->deleteJson("/api/v1/admin/national-parks/{$id}")->assertStatus(422);

        // ปิดแล้วคนที่เก็บไว้ยังเห็นตรา คนอื่นไม่เห็นในสมุด
        $this->actingAs($admin)->putJson("/api/v1/admin/national-parks/{$id}", ['is_active' => false] + $payload)->assertOk();
        $this->actingAs($this->user)->getJson('/api/v1/me/park-stamps')
            ->assertJsonPath('data.summary.total', 157)->assertJsonPath('data.summary.collected', 1);
        $this->actingAs(User::factory()->create())->getJson('/api/v1/me/park-stamps')
            ->assertJsonPath('data.summary.total', 156);
    }
}
