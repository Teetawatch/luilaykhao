<?php

namespace App\Models;

use App\Support\Countries;
use Illuminate\Database\Eloquent\Model;

/**
 * สถานทูต/สถานกงสุลไทยในประเทศปลายทาง — ทีมงานกรอกและตรวจเอง
 * (เบอร์ที่ผิดตอนพาสปอร์ตหายแย่กว่าไม่มีเบอร์ จึงไม่มีค่าตั้งต้นในโค้ด)
 */
class CountryContact extends Model
{
    protected $fillable = [
        'country_code', 'embassy_name', 'phone', 'emergency_phone', 'address',
        'address_local', 'map_url', 'website', 'checked_on', 'updated_by',
    ];

    protected function casts(): array
    {
        return ['checked_on' => 'date'];
    }

    public static function forCountry(?string $code): ?self
    {
        return Countries::exists($code)
            ? static::where('country_code', strtoupper((string) $code))->first()
            : null;
    }
}
