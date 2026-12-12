<?php

namespace App\Models;

use App\Models\Concerns\HasContentTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ห้องจริงหนึ่งห้องบนผังที่พัก — ราคา/จำนวนคนอยู่ที่แบบห้อง (StayRoomType)
 *
 * แบบห้องที่มีห้องจริงอย่างน้อยหนึ่งห้อง = ลูกค้าเลือกห้องเองบนผังได้ และ units ของแบบห้อง
 * เท่ากับจำนวนห้องที่เปิดขายเสมอ (StayRoomMapService::syncUnits)
 */
class StayRoom extends Model
{
    use HasContentTranslations;

    public const SHAPES = ['rect', 'round'];

    /** ตำแหน่งบนผังเป็นหน่วย 0–1000 ของความกว้าง/สูง */
    public const GRID = 1000;

    protected array $translatableContent = ['name', 'note'];

    protected $fillable = [
        'stay_id', 'room_type_id', 'name', 'x', 'y', 'w', 'h', 'rotation', 'shape', 'note',
        'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'x' => 'integer',
            'y' => 'integer',
            'w' => 'integer',
            'h' => 'integer',
            'rotation' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class);
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(StayRoomType::class, 'room_type_id');
    }

    public function closures(): HasMany
    {
        return $this->hasMany(StayRoomClosure::class);
    }
}
