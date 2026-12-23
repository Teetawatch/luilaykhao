<?php

namespace App\Jobs;

use App\Models\Trip;
use App\Services\Reviews\ReviewSummaryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * สรุปรีวิวของหนึ่งทริปด้วย AI (ReviewSummaryService) — ส่งจาก `reviews:summarize`
 * ไม่ซ้ำกันต่อทริปจนกว่างานจะเริ่ม
 */
class SummarizeTripReviewsJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public int $uniqueFor = 3600;

    public function __construct(public int $tripId, public bool $force = false) {}

    public function uniqueId(): string
    {
        return (string) $this->tripId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [300];
    }

    public function handle(ReviewSummaryService $summaries): void
    {
        if (! $summaries->enabled()) {
            return;
        }

        $trip = Trip::find($this->tripId);
        if (! $trip) {
            return;
        }

        $summaries->generate($trip, $this->force);
    }
}
