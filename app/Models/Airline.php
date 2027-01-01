<?php

namespace App\Models;

use App\Support\Airlines;
use Illuminate\Database\Eloquent\Model;

/** โลโก้และเวลาเช็กอินออนไลน์ของสายการบินหนึ่งสาย คีย์ด้วยรหัส IATA สองตัว ({@see Airlines}) */
class Airline extends Model
{
    protected $fillable = [
        'code', 'name', 'logo_path', 'updated_by',
        'checkin_mode', 'checkin_url', 'checkin_opens_hours', 'checkin_closes_minutes', 'checkin_checked_on',
    ];

    protected function casts(): array
    {
        return [
            'checkin_opens_hours' => 'integer',
            'checkin_closes_minutes' => 'integer',
            'checkin_checked_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Airlines::forget());
        static::deleted(fn () => Airlines::forget());
    }

    /** @return array{mode: string, url: ?string, opens_hours: ?int, closes_minutes: ?int, checked_at: ?string}|null */
    public function checkIn(): ?array
    {
        return $this->checkin_mode === null ? null : [
            'mode' => $this->checkin_mode,
            'url' => $this->checkin_url,
            'opens_hours' => $this->checkin_opens_hours,
            'closes_minutes' => $this->checkin_closes_minutes,
            'checked_at' => $this->checkin_checked_on?->toDateString(),
        ];
    }
}
