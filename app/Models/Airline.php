<?php

namespace App\Models;

use App\Support\Airlines;
use Illuminate\Database\Eloquent\Model;

/** โลโก้ของสายการบินหนึ่งสาย คีย์ด้วยรหัส IATA สองตัว ({@see Airlines}) */
class Airline extends Model
{
    protected $fillable = ['code', 'name', 'logo_path', 'updated_by'];

    protected static function booted(): void
    {
        static::saved(fn () => Airlines::forget());
        static::deleted(fn () => Airlines::forget());
    }
}
