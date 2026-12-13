<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * งบรายได้จากกิจกรรมทั้งระบบต่อเดือน (เวลาไทย) — แถวนี้ถูกล็อกทุกครั้งที่ให้รางวัล
 * ดู App\Services\PartnerRewardService::grant()
 */
class PartnerRewardBudget extends Model
{
    protected $fillable = ['period', 'spent_satang', 'granted_count'];

    protected function casts(): array
    {
        return ['spent_satang' => 'integer', 'granted_count' => 'integer'];
    }
}
