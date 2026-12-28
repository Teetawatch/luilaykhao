<?php

namespace App\Models;

use App\Jobs\DeleteMediaFilesJob;
use App\Services\ParkStampService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ตราอุทยานหนึ่งดวงของลูกค้าหนึ่งคน (คนละหนึ่งดวงต่ออุทยาน) — เห็นได้เฉพาะเจ้าของ
 * {@see ParkStampService} เป็นทางเดียวที่เขียน รูปอยู่บนดิสก์ส่วนตัวเพราะหน้าสมุด
 * มีลายเซ็นเจ้าหน้าที่
 */
class ParkStamp extends Model
{
    public const STAMP_KINDS = ['ink', 'page'];

    protected $fillable = [
        'user_id', 'national_park_id', 'trip_id', 'stamped_on', 'note',
        'disk', 'page_path', 'stamp_path', 'stamp_kind',
    ];

    protected function casts(): array
    {
        return ['stamped_on' => 'date'];
    }

    protected static function booted(): void
    {
        static::deleted(function (ParkStamp $stamp) {
            DeleteMediaFilesJob::dispatch($stamp->disk, [$stamp->page_path, $stamp->stamp_path])->afterCommit();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function park(): BelongsTo
    {
        return $this->belongsTo(NationalPark::class, 'national_park_id');
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
}
