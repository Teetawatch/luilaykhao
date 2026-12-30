<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserBlock;
use App\Support\MediaDisk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\TripChatFixtures;
use Tests\TestCase;

class ProfileCoverTest extends TestCase
{
    use RefreshDatabase;
    use TripChatFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeTripChatPushes();
        Storage::fake(MediaDisk::name());
    }

    private function upload(User $user, ?UploadedFile $photo = null)
    {
        return $this->actingAs($user, 'sanctum')->post(
            '/api/v1/me/cover-photo',
            ['photo' => $photo ?? UploadedFile::fake()->image('cover.jpg', 1080, 1920)],
            ['Accept' => 'application/json'],
        );
    }

    public function test_trip_mates_see_the_cover_and_a_new_one_replaces_the_old_file(): void
    {
        $schedule = $this->tripSchedule();
        [$viewer] = $this->party($schedule, ['เอ']);
        [$other] = $this->party($schedule, ['บี']);

        $this->actingAs($viewer, 'sanctum')
            ->getJson($this->chatUrl($schedule, "members/{$other->id}"))
            ->assertOk()
            ->assertJsonPath('data.cover_url', null)
            ->assertJsonPath('data.member_since', now()->year);

        $this->upload($other)->assertOk();
        $first = $other->fresh()->cover_photo;
        $url = $this->upload($other)->assertOk()->json('data.cover_url');
        $second = $other->fresh()->cover_photo;

        $this->assertNotSame($first, $second);
        Storage::disk(MediaDisk::name())->assertMissing($first);
        Storage::disk(MediaDisk::name())->assertExists($second);

        $this->actingAs($viewer, 'sanctum')
            ->getJson($this->chatUrl($schedule, "members/{$other->id}"))
            ->assertJsonPath('data.cover_url', $url);
        // ไม่หลุดไปกับ toArray() ของที่อื่น
        $this->assertArrayNotHasKey('cover_photo', $other->fresh()->toArray());
    }

    public function test_a_blocked_pair_does_not_see_the_cover(): void
    {
        $schedule = $this->tripSchedule();
        [$viewer] = $this->party($schedule, ['เอ']);
        [$other] = $this->party($schedule, ['บี']);
        $this->upload($other)->assertOk();
        UserBlock::create(['blocker_id' => $other->id, 'blocked_id' => $viewer->id]);

        $data = $this->actingAs($viewer, 'sanctum')
            ->getJson($this->chatUrl($schedule, "members/{$other->id}"))
            ->assertOk()
            ->json('data');

        $this->assertArrayNotHasKey('cover_url', $data);
    }

    public function test_the_stored_photo_carries_no_metadata_and_is_resized(): void
    {
        $user = User::factory()->create();

        // ใส่ EXIF (APP1) เข้าไปในไฟล์ แทนรูปจากมือถือที่มีพิกัดติดมา
        $img = imagecreatetruecolor(1200, 2400);
        ob_start();
        imagejpeg($img);
        $jpeg = ob_get_clean();
        $exif = "Exif\0\0GPS-SECRET";
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

        $this->upload($user, UploadedFile::fake()->createWithContent('phone.jpg', $jpeg))->assertOk();

        $stored = Storage::disk(MediaDisk::name())->get($user->fresh()->cover_photo);
        $this->assertStringNotContainsString('GPS-SECRET', $stored);
        $size = getimagesizefromstring($stored);
        $this->assertSame([960, 1920], [$size[0], $size[1]]);
    }

    public function test_removing_the_cover_and_deleting_the_account_delete_the_file(): void
    {
        $user = User::factory()->create();
        $this->upload($user)->assertOk();
        $path = $user->fresh()->cover_photo;

        $this->actingAs($user->fresh(), 'sanctum')->deleteJson('/api/v1/me/cover-photo')
            ->assertOk()
            ->assertJsonPath('data.cover_url', null);
        $this->assertNull($user->fresh()->cover_photo);
        Storage::disk(MediaDisk::name())->assertMissing($path);

        $this->upload($user->fresh())->assertOk();
        $path = $user->fresh()->cover_photo;
        $this->actingAs($user->fresh(), 'sanctum')
            ->deleteJson('/api/v1/auth/account', ['password' => 'password'])
            ->assertOk();
        Storage::disk(MediaDisk::name())->assertMissing($path);
    }

    public function test_bad_uploads_are_refused(): void
    {
        $this->postJson('/api/v1/me/cover-photo')->assertUnauthorized();

        $user = User::factory()->create();
        $this->upload($user, UploadedFile::fake()->create('cover.pdf', 20, 'application/pdf'))->assertUnprocessable();
        $this->upload($user, UploadedFile::fake()->image('huge.jpg', 5000, 100))->assertUnprocessable();
        $this->assertNull($user->fresh()->cover_photo);
    }
}
