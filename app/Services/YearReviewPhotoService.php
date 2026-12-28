<?php

namespace App\Services;

use App\Models\PassportPin;
use App\Models\Review;
use App\Models\TripMedal;
use App\Models\TripPost;
use App\Models\User;
use App\Support\MediaDisk;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * รูปพื้นหลังของสรุปทั้งปี — รูปที่เจ้าของลงเองในปีนั้นมาก่อน (โพสต์ รีวิว
 * หมุดความทรงจำ) ไม่พอค่อยเติมด้วยรูปปกของทริปที่ไป
 *
 * หมุดความทรงจำเห็นได้เฉพาะเจ้าของ ({@see PassportPin}) จึงขึ้นได้แค่บนสไลด์ใน
 * แอป ไม่ใช้บนการ์ดที่ถูกแชร์ออกไป — นั่นคือเหตุผลที่ `share` แยกจาก `slides`
 */
class YearReviewPhotoService
{
    /** พอให้ทุกสไลด์ได้คนละรูป — มากกว่านี้แอปไม่มีที่ใช้ */
    public const MAX_PHOTOS = 10;

    /**
     * @param  Collection<int, array<string, mixed>>  $rows  แถวของปีนั้นจาก {@see MedalStatsService::forUser}
     * @return array{slides: list<string>, share: string|null, by_medal: array<int, string|null>}
     */
    public function forRows(User $user, Collection $rows, int $year, string $timezone): array
    {
        if ($rows->isEmpty()) {
            return ['slides' => [], 'share' => null, 'by_medal' => []];
        }

        $medals = $rows->pluck('medal');
        $shared = $this->sharedPhotos($user, $medals, $year, $timezone);
        $private = $this->pinPhotos($user, $medals, $year);

        $own = $medals->mapWithKeys(fn (TripMedal $m) => [
            $m->schedule_id => [...($shared[$m->schedule_id] ?? []), ...($private[$m->schedule_id] ?? [])],
        ])->put('other', $private['other'] ?? []);

        $covers = $medals->mapWithKeys(fn (TripMedal $m) => [$m->id => $this->cover($m)]);
        $slides = $this->spread($own)
            ->concat($covers->filter()->values())
            ->unique()
            ->take(self::MAX_PHOTOS)
            ->values();

        return [
            'slides' => $slides->all(),
            'share' => $this->spread(collect($shared))->first() ?? $covers->filter()->first(),
            'by_medal' => $medals
                ->mapWithKeys(fn (TripMedal $m) => [$m->id => $own[$m->schedule_id][0] ?? $covers[$m->id]])
                ->all(),
        ];
    }

    /**
     * รูปที่เจ้าของเผยแพร่เอง แยกตามรอบ — โพสต์มาก่อนรีวิว
     *
     * @param  Collection<int, TripMedal>  $medals
     * @return array<int, list<string>>
     */
    private function sharedPhotos(User $user, Collection $medals, int $year, string $timezone): array
    {
        $photos = [];
        $scheduleIds = $medals->pluck('schedule_id');
        $scheduleOfTrip = $medals->pluck('schedule_id', 'trip_id');
        $yearStart = CarbonImmutable::create($year, 1, 1, 0, 0, 0, $timezone);

        TripPost::query()
            ->published()
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q
                ->whereIn('schedule_id', $scheduleIds)
                // โพสต์ที่ไม่ได้ผูกรอบ — นับเป็นของปีที่โพสต์
                ->orWhere(fn ($q) => $q
                    ->whereNull('schedule_id')
                    ->whereIn('trip_id', $medals->pluck('trip_id'))
                    ->where('created_at', '>=', $yearStart->utc())
                    ->where('created_at', '<', $yearStart->addYear()->utc())))
            ->orderBy('id')
            ->get()
            ->each(function (TripPost $post) use (&$photos, $scheduleOfTrip) {
                $key = $post->schedule_id ?? $scheduleOfTrip[$post->trip_id];
                $urls = collect([$post->coverPhoto(), ...($post->photos ?? [])])
                    ->map(fn ($photo) => is_array($photo) ? ($photo['url'] ?? null) : null)
                    ->all();
                $photos[$key] = [...($photos[$key] ?? []), ...$this->urls($urls)];
            });

        // รีวิวที่ทีมงานส่งแทนลูกค้า (reviewer_name) ไม่ใช่รูปของเจ้าของบัญชี
        // และรีวิวที่ถูกซ่อนไม่ควรกลับมาโผล่บนการ์ดแชร์
        Review::query()
            ->with('booking:id,schedule_id')
            ->where('user_id', $user->id)
            ->whereNull('reviewer_name')
            ->whereJsonLength('images', '>', 0)
            ->where(fn ($q) => $q->where('is_approved', true)->orWhere('awaiting_approval', true))
            ->whereHas('booking', fn ($q) => $q->whereIn('schedule_id', $scheduleIds))
            ->orderBy('id')
            ->get()
            ->each(function (Review $review) use (&$photos) {
                $key = $review->booking->schedule_id;
                $photos[$key] = [...($photos[$key] ?? []), ...$this->urls($review->images ?? [])];
            });

        return $photos;
    }

    /**
     * รูปจากหมุดความทรงจำที่ปักวันไว้ในปีนั้น — หมุดที่ไม่ตรงทริปไหนอยู่ใต้ 'other'
     *
     * @param  Collection<int, TripMedal>  $medals
     * @return array<int|string, list<string>>
     */
    private function pinPhotos(User $user, Collection $medals, int $year): array
    {
        $photos = [];
        $scheduleOfTrip = $medals->pluck('schedule_id', 'trip_id');

        PassportPin::query()
            ->with('photos')
            ->where('user_id', $user->id)
            ->whereYear('visited_on', $year)
            ->orderBy('visited_on')
            ->orderBy('id')
            ->get()
            ->each(function (PassportPin $pin) use (&$photos, $scheduleOfTrip) {
                $key = $scheduleOfTrip[$pin->trip_id] ?? 'other';
                $photos[$key] = [
                    ...($photos[$key] ?? []),
                    ...$this->urls($pin->photos->map(fn ($photo) => $photo->public_url)->all()),
                ];
            });

        return $photos;
    }

    /**
     * หยิบทีละรูปวนทุกทริป — ทริปที่ลงรูปเยอะไม่กินพื้นหลังทั้งปี
     *
     * @param  Collection<int|string, list<string>>  $groups
     * @return Collection<int, string>
     */
    private function spread(Collection $groups): Collection
    {
        $longest = $groups->map(fn (array $urls) => count($urls))->max() ?? 0;
        $picked = collect();

        for ($i = 0; $i < $longest && $picked->count() < self::MAX_PHOTOS; $i++) {
            $picked = $picked->concat($groups->map(fn (array $urls) => $urls[$i] ?? null)->filter()->values());
        }

        return $picked;
    }

    private function cover(TripMedal $medal): ?string
    {
        return MediaDisk::url($medal->trip->cover_image ?: $medal->trip->thumbnail_image);
    }

    /** @return list<string> */
    private function urls(array $values): array
    {
        return collect($values)
            ->filter(fn ($value) => is_string($value) && $value !== '')
            ->map(fn (string $value) => MediaDisk::url($value))
            ->unique()
            ->values()
            ->all();
    }
}
