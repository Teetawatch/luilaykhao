<?php

namespace Tests\Feature;

use App\Jobs\SummarizeTripReviewsJob;
use App\Models\Booking;
use App\Models\Review;
use App\Models\Trip;
use App\Models\TripReviewSummary;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\Reviews\ReviewSummaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * สรุปรีวิวด้วย AI บนหน้าทริป — ย่อหน้าเดียวเล่าว่าลูกค้าชมอะไร ไม่มีคำติ
 */
class TripReviewSummaryTest extends TestCase
{
    use RefreshDatabase;

    private int $calls = 0;

    private ?string $sentPrompt = null;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.anthropic.key' => 'test-key',
            'services.anthropic.content_translate_model' => 'claude-haiku-4-5',
            'review_summary.enabled' => true,
        ]);
    }

    private function fakeModel(?array $answer = null): void
    {
        $answer ??= [
            'text' => [
                'th' => 'ลูกค้าส่วนใหญ่ประทับใจไกด์ที่ใจดีและคอยดูแลทุกคน ระหว่างทางได้ชมวิวสวยจนลืมเหนื่อย',
                'en' => 'Most travellers loved the kind, caring guides and the beautiful views along the way.',
                'zh' => '大多数游客喜欢亲切贴心的向导，沿途风景优美。',
            ],
            'praise' => [
                ['th' => 'ไกด์ดูแลดี', 'en' => 'Caring guides', 'zh' => '向导很贴心', 'mentions' => 5],
                ['th' => 'วิวสวย', 'en' => 'Beautiful views', 'zh' => '风景优美', 'mentions' => 4],
                // พูดถึงรีวิวเดียว — ห้ามขึ้นหน้าทริป
                ['th' => 'ห้องน้ำสะอาด', 'en' => 'Clean toilets', 'zh' => '厕所干净', 'mentions' => 1],
            ],
            // โมเดลส่งคำติมาเองก็ไม่เก็บ ไม่โชว์
            'critique' => [
                ['th' => 'ทางชัน', 'en' => 'Steep trail', 'zh' => '山路陡峭', 'mentions' => 3],
            ],
        ];

        Http::fake(function (HttpRequest $request) use ($answer) {
            $this->calls++;
            $this->sentPrompt = (string) ($request->data()['messages'][0]['content'] ?? '');

            return Http::response([
                'model' => 'claude-haiku-4-5',
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 1200, 'output_tokens' => 150],
                'content' => [['type' => 'text', 'text' => json_encode($answer, JSON_UNESCAPED_UNICODE)]],
            ]);
        });
    }

    private function makeTrip(): Trip
    {
        return Trip::create([
            'title' => 'ภูกระดึง 3 วัน 2 คืน',
            'slug' => 'phu-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เลย',
            'difficulty' => 'medium',
            'duration_days' => 3,
            'max_participants' => 20,
            'price_per_person' => 3900,
            'status' => 'active',
        ]);
    }

    private function addReviews(Trip $trip, int $count, array $overrides = []): array
    {
        $schedule = TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => now()->subMonth()->toDateString(),
            'return_date' => now()->subMonth()->addDays(2)->toDateString(),
            'total_seats' => 20,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'completed',
        ]);

        $reviews = [];
        for ($i = 0; $i < $count; $i++) {
            $user = User::factory()->create();
            $booking = Booking::create([
                'booking_ref' => Booking::generateRef(), 'user_id' => $user->id,
                'schedule_id' => $schedule->id, 'qr_code' => Booking::generateQrCode(),
                'status' => 'completed', 'total_amount' => 3900,
            ]);
            $reviews[] = Review::create($overrides + [
                'user_id' => $user->id, 'trip_id' => $trip->id, 'booking_id' => $booking->id,
                'rating' => 5, 'comment' => "ไกด์ดูแลดีมาก วิวสวย ทางชันหน่อย รีวิวที่ {$i}",
                'is_approved' => true,
            ]);
        }

        return $reviews;
    }

    public function test_generates_once_and_trip_page_gets_only_themes_mentioned_twice(): void
    {
        $trip = $this->makeTrip();
        $this->addReviews($trip, 6);
        $this->fakeModel();

        $this->artisan('reviews:summarize')->assertSuccessful();

        $this->assertSame(1, $this->calls);
        $this->assertStringContainsString('[5★] ไกด์ดูแลดีมาก', $this->sentPrompt);
        $this->assertDatabaseHas('trip_review_summaries', ['trip_id' => $trip->id, 'review_count' => 6]);

        $this->getJson("/api/v1/reviews/stats?trip_id={$trip->id}")
            ->assertOk()
            ->assertJsonPath('data.summary.text', 'ลูกค้าส่วนใหญ่ประทับใจไกด์ที่ใจดีและคอยดูแลทุกคน ระหว่างทางได้ชมวิวสวยจนลืมเหนื่อย')
            ->assertJsonPath('data.summary.praise.0.label', 'ไกด์ดูแลดี')
            ->assertJsonPath('data.summary.praise.1.label', 'วิวสวย')
            ->assertJsonCount(2, 'data.summary.praise')
            ->assertJsonPath('data.summary.critique', [])
            ->assertJsonPath('data.summary.review_count', 6);

        $this->assertArrayNotHasKey('critique', TripReviewSummary::where('trip_id', $trip->id)->value('content'));

        // รีวิวไม่เปลี่ยน = ไม่เรียกโมเดลซ้ำ แม้พ้นช่วงพักแล้ว
        TripReviewSummary::where('trip_id', $trip->id)->update(['generated_at' => now()->subDays(3)]);
        $this->artisan('reviews:summarize')->assertSuccessful();
        $this->assertSame(1, $this->calls);
    }

    public function test_english_and_chinese_readers_get_their_language(): void
    {
        $trip = $this->makeTrip();
        $this->addReviews($trip, 5);
        $this->fakeModel();
        app(ReviewSummaryService::class)->generate($trip);

        $this->getJson("/api/v1/reviews/stats?trip_id={$trip->id}", ['X-App-Language' => 'en'])
            ->assertJsonPath('data.summary.text', 'Most travellers loved the kind, caring guides and the beautiful views along the way.')
            ->assertJsonPath('data.summary.praise.0.label', 'Caring guides');

        $this->getJson("/api/v1/reviews/stats?trip_id={$trip->id}", ['X-App-Language' => 'en', 'X-Content-Language' => 'zh'])
            ->assertJsonPath('data.summary.text', '大多数游客喜欢亲切贴心的向导，沿途风景优美。')
            ->assertJsonPath('data.summary.praise.0.label', '向导很贴心');
    }

    public function test_old_format_summary_with_critique_is_hidden_and_regenerated(): void
    {
        $trip = $this->makeTrip();
        $reviews = $this->addReviews($trip, 5);
        $this->fakeModel();
        $service = app(ReviewSummaryService::class);

        TripReviewSummary::create([
            'trip_id' => $trip->id,
            'content' => [
                'headline' => ['th' => 'เก่า', 'en' => '', 'zh' => ''],
                'praise' => [['th' => 'วิวสวย', 'en' => '', 'zh' => '', 'mentions' => 3]],
                'critique' => [['th' => 'ทางชัน', 'en' => '', 'zh' => '', 'mentions' => 3]],
            ],
            'review_count' => 5,
            'source_signature' => $service->signatureFor($service->reviewsFor($trip->id)),
            'generated_at' => now(),
        ]);

        // รูปแบบเก่าไม่ขึ้นหน้าทริป (คำติเดิมไม่หลุดออกไป)
        $this->getJson("/api/v1/reviews/stats?trip_id={$trip->id}")->assertJsonPath('data.summary', null);

        // ลายเซ็นเดิมและเพิ่งสรุป ก็ยังสรุปใหม่
        $this->artisan('reviews:summarize')->assertSuccessful();
        $this->assertSame(1, $this->calls);
        $this->getJson("/api/v1/reviews/stats?trip_id={$trip->id}")
            ->assertJsonPath('data.summary.praise.0.label', 'ไกด์ดูแลดี');
    }

    public function test_too_few_reviews_never_calls_the_model(): void
    {
        $trip = $this->makeTrip();
        $this->addReviews($trip, 4);
        // ข้อความสั้นแบบ "ดีครับ" ไม่นับ
        $this->addReviews($trip, 3, ['comment' => 'ดีครับ']);
        $this->fakeModel();

        $this->artisan('reviews:summarize')->assertSuccessful();

        $this->assertSame(0, $this->calls);
        $this->getJson("/api/v1/reviews/stats?trip_id={$trip->id}")->assertJsonPath('data.summary', null);
    }

    public function test_new_reviews_wait_for_the_refresh_gap_then_regenerate(): void
    {
        Bus::fake([SummarizeTripReviewsJob::class]);
        $trip = $this->makeTrip();
        $this->addReviews($trip, 5);
        $this->fakeModel();
        app(ReviewSummaryService::class)->generate($trip);

        $this->addReviews($trip, 1);
        app(ReviewSummaryService::class)->sweep();
        Bus::assertNotDispatched(SummarizeTripReviewsJob::class);

        TripReviewSummary::where('trip_id', $trip->id)->update(['generated_at' => now()->subHours(25)]);
        app(ReviewSummaryService::class)->sweep();
        Bus::assertDispatched(SummarizeTripReviewsJob::class, fn ($job) => $job->tripId === $trip->id);
    }

    public function test_summary_is_removed_when_reviews_drop_below_minimum(): void
    {
        $trip = $this->makeTrip();
        $reviews = $this->addReviews($trip, 5);
        $this->fakeModel();
        app(ReviewSummaryService::class)->generate($trip);

        $reviews[0]->update(['is_approved' => false]);
        app(ReviewSummaryService::class)->sweep();

        $this->assertDatabaseMissing('trip_review_summaries', ['trip_id' => $trip->id]);
    }

    public function test_review_text_is_trimmed_and_unsafe_shapes_are_cleaned(): void
    {
        $clean = app(ReviewSummaryService::class)->sanitize([
            'text' => ['th' => str_repeat('ก', 900), 'en' => '', 'zh' => ''],
            'praise' => [
                ['th' => '', 'en' => 'no thai', 'zh' => '', 'mentions' => 9],
                ['th' => "ไกด์\n  ดูแลดี", 'en' => 'x', 'zh' => 'y', 'mentions' => -4],
                'not an object',
            ],
            'critique' => [['th' => 'ทางชัน', 'en' => '', 'zh' => '', 'mentions' => 3]],
        ]);

        $this->assertLessThanOrEqual(481, mb_strlen($clean['text']['th']));
        $this->assertSame(ReviewSummaryService::CONTENT_VERSION, $clean['version']);
        $this->assertArrayNotHasKey('critique', $clean);
        $this->assertCount(1, $clean['praise']);
        $this->assertSame('ไกด์ ดูแลดี', $clean['praise'][0]['th']);
        $this->assertSame(0, $clean['praise'][0]['mentions']);
    }

    public function test_admin_can_regenerate_and_hide(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $trip = $this->makeTrip();
        $this->addReviews($trip, 5);
        $this->fakeModel();

        $this->actingAs($admin)->postJson("/api/v1/admin/trips/{$trip->id}/review-summary/regenerate")
            ->assertOk()
            ->assertJsonPath('data.summary.view.praise.0.label', 'ไกด์ดูแลดี')
            ->assertJsonPath('data.eligible_reviews', 5);

        $this->actingAs($admin)->putJson("/api/v1/admin/trips/{$trip->id}/review-summary", ['hidden' => true])
            ->assertOk()
            ->assertJsonPath('data.summary.is_hidden', true);

        $this->getJson("/api/v1/reviews/stats?trip_id={$trip->id}")->assertJsonPath('data.summary', null);

        // สร้างใหม่ก็ยังซ่อนอยู่
        $this->actingAs($admin)->postJson("/api/v1/admin/trips/{$trip->id}/review-summary/regenerate")->assertOk();
        $this->assertTrue(TripReviewSummary::where('trip_id', $trip->id)->value('is_hidden'));
    }

    public function test_customers_cannot_use_the_admin_endpoints(): void
    {
        $trip = $this->makeTrip();
        $this->actingAs(User::factory()->create())
            ->postJson("/api/v1/admin/trips/{$trip->id}/review-summary/regenerate")
            ->assertForbidden();
    }
}
