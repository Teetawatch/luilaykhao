<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ค้นชื่อสถานที่ (โรงแรม/ที่พัก) สำหรับแผนที่ปักหมุดจุดรับในแอป — ผ่าน Nominatim
 * (OpenStreetMap) ฟรี ไม่ใช่ Google Places ที่คิดเงินทุกคำค้น
 *
 * แอปไม่ยิง Nominatim ตรง: กติกาของ OSM ให้ระบุตัวตนผู้เรียกและไม่เกินราว 1 ครั้ง/วินาที
 * ผ่านเซิร์ฟเวอร์จึงแคชคำค้นซ้ำ (โรงแรมยอดนิยมถูกค้นซ้ำบ่อย) และคุมความถี่ได้ที่เดียว
 * ล้มเหลวเมื่อไหร่คืนรายการว่าง — ลูกค้ายังเลื่อนแผนที่ปักหมุดเองได้เสมอ
 */
class PlaceSearchController extends Controller
{
    use ApiResponse;

    private const CACHE_DAYS = 7;

    /** กรอบค้นรอบจุดอ้างอิง (องศา ≈ 55 กม.) — ให้ "Hotel" ในเชียงใหม่ขึ้นก่อนที่อื่น */
    private const BIAS_DEGREES = 0.5;

    public function search(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:120'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $query = trim(preg_replace('/\s+/u', ' ', $data['q']) ?? '');
        $lat = isset($data['lat']) ? round((float) $data['lat'], 1) : null;
        $lng = isset($data['lng']) ? round((float) $data['lng'], 1) : null;
        $language = app()->getLocale() === 'th' ? 'th' : 'en';

        $key = 'place-search:'.md5(mb_strtolower($query).'|'.$lat.'|'.$lng.'|'.$language);

        $results = Cache::get($key);
        if ($results === null) {
            $results = $this->fetch($query, $lat, $lng, $language);
            if ($results !== null) {
                Cache::put($key, $results, now()->addDays(self::CACHE_DAYS));
            }
        }

        return $this->success(['results' => $results ?? []]);
    }

    /** @return array<int, array{name: string, label: string, lat: float, lng: float}>|null */
    private function fetch(string $query, ?float $lat, ?float $lng, string $language): ?array
    {
        $params = [
            'format' => 'jsonv2',
            'limit' => 8,
            'q' => $query,
            'accept-language' => $language,
        ];
        if ($lat !== null && $lng !== null) {
            $params['viewbox'] = implode(',', [
                $lng - self::BIAS_DEGREES, $lat + self::BIAS_DEGREES,
                $lng + self::BIAS_DEGREES, $lat - self::BIAS_DEGREES,
            ]);
        }

        try {
            $response = Http::timeout(6)
                ->withHeaders(['User-Agent' => 'LuilaykhaoServer/1.0 (+'.config('app.url').')'])
                ->get('https://nominatim.openstreetmap.org/search', $params);
        } catch (\Throwable $e) {
            Log::warning('Place search failed: '.$e->getMessage());

            return null;
        }

        if (! $response->ok() || ! is_array($response->json())) {
            return null;
        }

        return collect($response->json())
            ->filter(fn ($row) => is_numeric($row['lat'] ?? null) && is_numeric($row['lon'] ?? null))
            ->map(function (array $row) {
                $label = (string) ($row['display_name'] ?? '');

                return [
                    'name' => (string) ($row['name'] ?? '') ?: trim(explode(',', $label)[0]),
                    'label' => $label,
                    'lat' => (float) $row['lat'],
                    'lng' => (float) $row['lon'],
                ];
            })
            ->values()
            ->all();
    }
}
