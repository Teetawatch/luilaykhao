<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

/**
 * สกุลเงินต่างประเทศตอนจดค่าใช้จ่าย (หารกับเพื่อน และบัญชีหน้างานของสตาฟ)
 *
 * เงินบาท (`amount`) เป็นตัวจริงของทุกยอดเสมอ สกุลเดิมกับเรทเก็บไว้ให้อ่านย้อนได้
 * ว่าจ่ายไปเท่าไหร่จริง เรทที่ดึงมาเป็นแค่ค่าแนะนำ คนจดแก้ให้ตรงกับที่แลกมาได้
 *
 * แหล่งเรท open.er-api.com อัปเดตวันละครั้ง ไม่ใช้คีย์ เงื่อนไขของเขาคือให้เก็บ
 * แคชได้ และต้องมีลิงก์ที่มาให้คนเห็นทุกที่ที่แสดงเรท (ATTRIBUTION)
 */
class CurrencyService
{
    public const HOME = 'THB';

    public const ATTRIBUTION = ['label' => 'Rates By Exchange Rate API', 'url' => 'https://www.exchangerate-api.com'];

    private const ENDPOINT = 'https://open.er-api.com/v6/latest/THB';

    private const CACHE_KEY = 'currency:thb-rates';

    private const FRESH_HOURS = 12;

    /** เรทเก่ากว่านี้ไม่แนะนำแล้ว ให้คนจดกรอกเอง */
    private const KEEP_DAYS = 14;

    /** แหล่งเรทล่ม — พักก่อนถามใหม่ ไม่ให้ทุกคนที่เปิดฟอร์มต้องรอหมดเวลา */
    private const RETRY_MINUTES = 30;

    /** ปัดเศษคนละทางระหว่างแอปกับเซิร์ฟเวอร์ต่างกันได้ไม่เกินนี้ (บาท) */
    private const ROUNDING = 0.02;

    public const NAMES = [
        'AUD' => 'ดอลลาร์ออสเตรเลีย', 'BTN' => 'งุลตรัมภูฏาน', 'CHF' => 'ฟรังก์สวิส',
        'CNY' => 'หยวน', 'EUR' => 'ยูโร', 'GBP' => 'ปอนด์', 'GEL' => 'ลารีจอร์เจีย',
        'HKD' => 'ดอลลาร์ฮ่องกง', 'IDR' => 'รูเปียห์', 'INR' => 'รูปีอินเดีย',
        'ISK' => 'โครนาไอซ์แลนด์', 'JPY' => 'เยน', 'KGS' => 'ซอมคีร์กีซ', 'KHR' => 'เรียล',
        'KRW' => 'วอน', 'LAK' => 'กีบ', 'LKR' => 'รูปีศรีลังกา', 'MMK' => 'จ๊าด',
        'MYR' => 'ริงกิต', 'NOK' => 'โครนนอร์เวย์', 'NPR' => 'รูปีเนปาล',
        'NZD' => 'ดอลลาร์นิวซีแลนด์', 'PEN' => 'ซอลเปรู', 'PHP' => 'เปโซฟิลิปปินส์',
        'SGD' => 'ดอลลาร์สิงคโปร์', 'TRY' => 'ลีราตุรกี', 'TWD' => 'ดอลลาร์ไต้หวัน',
        'TZS' => 'ชิลลิงแทนซาเนีย', 'USD' => 'ดอลลาร์สหรัฐ', 'VND' => 'ดอง',
    ];

    private const BY_COUNTRY = [
        'AU' => 'AUD', 'BT' => 'BTN', 'CH' => 'CHF', 'CN' => 'CNY', 'FR' => 'EUR', 'GB' => 'GBP',
        'GE' => 'GEL', 'HK' => 'HKD', 'ID' => 'IDR', 'IN' => 'INR', 'IS' => 'ISK', 'IT' => 'EUR',
        'JP' => 'JPY', 'KG' => 'KGS', 'KH' => 'KHR', 'KR' => 'KRW', 'LA' => 'LAK', 'LK' => 'LKR',
        'MM' => 'MMK', 'MY' => 'MYR', 'NO' => 'NOK', 'NP' => 'NPR', 'NZ' => 'NZD', 'PE' => 'PEN',
        'PH' => 'PHP', 'SG' => 'SGD', 'TR' => 'TRY', 'TW' => 'TWD', 'TZ' => 'TZS', 'US' => 'USD',
        'VN' => 'VND',
    ];

    public static function forCountry(?string $code): ?string
    {
        return self::BY_COUNTRY[strtoupper((string) $code)] ?? null;
    }

    /** กฎตรวจของฟอร์มจดค่าใช้จ่ายทุกฟอร์มที่รับสกุลเงิน */
    public static function rules(): array
    {
        return [
            'currency' => ['nullable', Rule::in([self::HOME, ...array_keys(self::NAMES)])],
            'original_amount' => ['nullable', 'numeric', 'min:0.01', 'max:99999999999'],
            'exchange_rate' => ['nullable', 'numeric', 'min:0.00000001', 'max:99999'],
        ];
    }

    /**
     * ช่องสกุลเงินที่จะบันทึกคู่กับยอดบาท
     *
     * แอปรุ่นเก่าไม่รู้จักช่องพวกนี้: ถ้าแก้แค่ชื่อ (ยอดบาทเท่าเดิม) ของเดิมต้องอยู่
     * ถ้าแก้ยอดบาท สกุลเดิมไม่ตรงแล้ว จึงเหลือเป็นบาทล้วน
     *
     * @param  array<string, mixed>  $input
     * @param  array{amount: float|string, currency: ?string, original_amount: mixed, exchange_rate: mixed}|null  $current
     * @return array{currency: ?string, original_amount: ?float, exchange_rate: ?float}
     *
     * @throws \Exception
     */
    public function fields(array $input, float $amount, ?array $current = null): array
    {
        $none = ['currency' => null, 'original_amount' => null, 'exchange_rate' => null];

        if (! array_key_exists('currency', $input)) {
            return $current && abs((float) $current['amount'] - $amount) < 0.005
                ? array_intersect_key($current, $none)
                : $none;
        }

        $currency = $input['currency'];
        if (blank($currency) || $currency === self::HOME) {
            return $none;
        }

        $original = round((float) ($input['original_amount'] ?? 0), 2);
        $rate = round((float) ($input['exchange_rate'] ?? 0), 8);
        if ($original <= 0 || $rate <= 0) {
            throw new \Exception('กรอกจำนวนเงินและอัตราแลกเปลี่ยนให้ครบ');
        }
        if (abs($original * $rate - $amount) > self::ROUNDING) {
            throw new \Exception('ยอดเงินบาทไม่ตรงกับอัตราแลกเปลี่ยน กรุณาตรวจอีกครั้ง');
        }

        return ['currency' => $currency, 'original_amount' => $original, 'exchange_rate' => $rate];
    }

    /**
     * รายการสกุลเงินพร้อมเรทแนะนำ (บาทต่อหนึ่งหน่วย) — rate null = ไม่มีเรท ให้กรอกเอง
     *
     * @return array<string, mixed>
     */
    public function payload(?string $countryCode = null): array
    {
        $rates = $this->rates();

        return [
            'home' => self::HOME,
            'default' => self::forCountry($countryCode),
            'currencies' => collect(self::NAMES)
                ->map(fn (string $name, string $code) => [
                    'code' => $code,
                    'name' => __($name),
                    'rate' => $rates['rates'][$code] ?? null,
                ])
                ->values()
                ->all(),
            'updated_at' => $rates['updated_at'] ?? null,
            'attribution' => $rates ? self::ATTRIBUTION : null,
        ];
    }

    /**
     * สกุลเงินของประเทศเดียวพร้อมเรท — null = ไม่รู้จักประเทศนี้
     *
     * @return array{code: string, name: string, rate: ?float, updated_at: ?string, attribution: ?array{label: string, url: string}}|null
     */
    public function forTrip(?string $countryCode): ?array
    {
        $code = self::forCountry($countryCode);
        if ($code === null) {
            return null;
        }

        $rates = $this->rates();
        $rate = $rates['rates'][$code] ?? null;

        return [
            'code' => $code,
            'name' => __(self::NAMES[$code]),
            'rate' => $rate,
            'updated_at' => $rate ? $rates['updated_at'] : null,
            'attribution' => $rate ? self::ATTRIBUTION : null,
        ];
    }

    /** @return array{rates: array<string, float>, updated_at: ?string, fetched_at: int}|null */
    private function rates(): ?array
    {
        $cached = Cache::get(self::CACHE_KEY);
        $fresh = $cached && $cached['fetched_at'] > now()->subHours(self::FRESH_HOURS)->timestamp;

        // add() = คนแรกคนเดียวที่ออกไปถาม คนที่เหลือได้เรทเดิมไปก่อน
        if ($fresh || ! Cache::add(self::CACHE_KEY.':asked', true, now()->addMinutes(self::RETRY_MINUTES))) {
            return $cached;
        }

        try {
            $body = Http::timeout(5)->connectTimeout(3)->acceptJson()->get(self::ENDPOINT)->throw()->json();
            if (($body['result'] ?? null) !== 'success' || ! is_array($body['rates'] ?? null)) {
                return $cached;
            }

            $rates = [];
            foreach (array_keys(self::NAMES) as $code) {
                $perBaht = (float) ($body['rates'][$code] ?? 0);
                if ($perBaht > 0) {
                    $rates[$code] = round(1 / $perBaht, 8);
                }
            }

            $cached = [
                'rates' => $rates,
                'updated_at' => isset($body['time_last_update_unix'])
                    ? Carbon::createFromTimestamp((int) $body['time_last_update_unix'])->toIso8601String()
                    : null,
                'fetched_at' => now()->timestamp,
            ];
            Cache::put(self::CACHE_KEY, $cached, now()->addDays(self::KEEP_DAYS));
        } catch (\Throwable $e) {
            report($e);
        }

        return $cached;
    }
}
