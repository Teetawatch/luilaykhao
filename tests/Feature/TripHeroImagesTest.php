<?php

namespace Tests\Feature;

use App\Jobs\GenerateTripCardImageJob;
use App\Jobs\GenerateTripHeroImagesJob;
use App\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * รูปปกหลายขนาดสำหรับ hero หน้าทริปและสไลด์หน้าแรก — เดิมโหลดรูปปกขนาดเต็มแม้บนมือถือ
 */
class TripHeroImagesTest extends TestCase
{
    use RefreshDatabase;

    private function jpeg(string $path, int $w = 2400, int $h = 1600): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 30, 120, 200));
        ob_start();
        imagejpeg($img, null, 90);
        $data = ob_get_clean();
        imagedestroy($img);
        Storage::disk('public')->put($path, $data);

        return Storage::disk('public')->url($path);
    }

    private function trip(array $attrs = []): Trip
    {
        return Trip::create([
            'title' => 'Hero Trip',
            'slug' => 'hero-trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'Khao Yai',
            'difficulty' => 'easy',
            'duration_days' => 1,
            'max_participants' => 10,
            'price_per_person' => 1500,
            'status' => 'active',
            ...$attrs,
        ]);
    }

    private function widthOf(string $url): int
    {
        $path = GenerateTripCardImageJob::diskPathFor($url, Storage::disk('public')->url(''));

        return getimagesizefromstring(Storage::disk('public')->get($path))[0];
    }

    public function test_saving_a_trip_builds_every_hero_width(): void
    {
        Storage::fake('public');
        $cover = $this->jpeg('media/cover.jpg');

        $trip = $this->trip(['cover_image' => $cover])->fresh();

        $set = $trip->heroImageSet();
        $this->assertSame(GenerateTripHeroImagesJob::WIDTHS, array_column($set, 'w'));
        foreach ($set as $image) {
            $this->assertSame($image['w'], $this->widthOf($image['url']));
        }
        $this->assertStringContainsString(' 828w, ', $trip->heroSrcset());

        $this->getJson('/api/v1/trips/'.$trip->slug)
            ->assertOk()
            ->assertJsonPath('data.hero_images.0.w', 828)
            ->assertJsonPath('data.hero_images.2.url', $set[2]['url']);
    }

    /** รูปเล็กกว่าขนาดใหญ่สุด — ไม่ขยายรูปให้ใหญ่ขึ้น แต่ยังได้ขนาดเล็กสุดไว้ใช้บนมือถือ */
    public function test_a_small_cover_is_never_upscaled(): void
    {
        Storage::fake('public');
        $trip = $this->trip(['cover_image' => $this->jpeg('media/small.jpg', 1000, 700)])->fresh();

        $this->assertSame([828], array_column($trip->heroImageSet(), 'w'));
    }

    public function test_a_new_cover_replaces_the_set_and_the_old_set_is_never_served(): void
    {
        Storage::fake('public');
        $trip = $this->trip(['cover_image' => $this->jpeg('media/a.jpg')])->fresh();
        $first = $trip->heroImageSet()[0]['url'];

        $trip->update(['cover_image' => $this->jpeg('media/b.jpg')]);
        $this->assertNotSame($first, $trip->fresh()->heroImageSet()[0]['url']);

        // รูปปกเปลี่ยนแต่ยังย่อไม่เสร็จ = ไม่ส่งชุดเก่า (เป็นรูปของปกเดิม)
        $trip->forceFill(['cover_image' => 'https://elsewhere.example/c.jpg'])->saveQuietly();
        $this->assertSame([], $trip->fresh()->heroImageSet());
        $this->assertNull($trip->fresh()->heroSrcset());
    }

    public function test_external_covers_are_left_alone(): void
    {
        Storage::fake('public');
        $trip = $this->trip(['cover_image' => 'https://images.example.com/a.jpg'])->fresh();

        $this->assertNull($trip->hero_images);
        $this->assertSame([], $trip->heroImageSet());
    }

    public function test_backfill_command_covers_existing_trips(): void
    {
        Storage::fake('public');
        $cover = $this->jpeg('media/cover.jpg');
        $trip = $this->trip();
        Trip::whereKey($trip->id)->update(['cover_image' => $cover]); // ไม่ผ่าน observer = ทริปเก่า

        $this->artisan('trips:card-images', ['--sync' => true])->assertSuccessful();

        $this->assertSame($cover, $trip->fresh()->hero_image_source);
        $this->assertCount(3, $trip->fresh()->heroImageSet());
    }

    /** หน้าทริปที่ server render ให้บอต/เน็ตช้า ใช้ srcset ชุดเดียวกับ SPA ไม่ต้องโหลดรูปซ้ำ */
    public function test_the_trip_shell_offers_the_srcset(): void
    {
        Storage::fake('public');
        $trip = $this->trip(['cover_image' => $this->jpeg('media/cover.jpg')])->fresh();

        $html = $this->get('/trips/'.$trip->slug)->assertOk()->getContent();

        $this->assertStringContainsString('srcset="'.e($trip->heroSrcset()).'"', $html);
    }
}
