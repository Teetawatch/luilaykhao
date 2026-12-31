<?php

namespace App\Models;

use App\Support\MediaDisk;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * เอกสารเดินทางหนึ่งไฟล์ที่ทีมงานส่งให้ลูกค้า (ตั๋ว ประกัน วีซ่า ใบจองโรงแรม)
 *
 * booking_passenger_id ว่าง = ของทั้งรอบ ทุกคนที่ยืนยันแล้วเห็น
 * ใครเห็นไฟล์ไหนตัดสินที่ TravelWalletService ที่เดียว ห้าม serialize โมเดลนี้ตรง ๆ
 */
class TravelFile extends Model
{
    public const KINDS = [
        'eticket' => 'ตั๋วเครื่องบิน',
        'boarding_pass' => 'บอร์ดดิ้งพาส',
        'insurance' => 'กรมธรรม์ประกันเดินทาง',
        'visa' => 'วีซ่า',
        'hotel' => 'ใบจองที่พัก',
        'arrival_card' => 'บัตรขาเข้า',
        'other' => 'เอกสารอื่น',
    ];

    protected $fillable = [
        'schedule_id', 'booking_id', 'booking_passenger_id', 'kind', 'title',
        'reference', 'note', 'file_path', 'original_name', 'mime', 'size',
        'uploaded_by', 'notified_at',
    ];

    protected $hidden = ['file_path', 'reference'];

    protected function casts(): array
    {
        return [
            'reference' => 'encrypted',
            'size' => 'integer',
            'notified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // ลบแถวแล้วไฟล์ต้องหายจากดิสก์ด้วย — ในไฟล์มีเลขพาสปอร์ตกับชื่อเต็ม
        static::deleted(function (TravelFile $file) {
            try {
                Storage::disk(MediaDisk::slipDisk())->delete($file->file_path);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TripSchedule::class, 'schedule_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function passenger(): BelongsTo
    {
        return $this->belongsTo(BookingPassenger::class, 'booking_passenger_id');
    }

    public function kindLabel(): string
    {
        return __(self::KINDS[$this->kind] ?? self::KINDS['other']);
    }

    /** ลิงก์เปิดไฟล์ อายุสั้น */
    public function url(): ?string
    {
        return MediaDisk::privateUrl($this->file_path);
    }
}
