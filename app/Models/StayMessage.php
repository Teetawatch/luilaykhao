<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ข้อความหนึ่งข้อความในแชทลูกค้า ↔ ที่พัก
 */
class StayMessage extends Model
{
    public const ROLE_CUSTOMER = 'customer';

    public const ROLE_HOST = 'host';

    public const ROLE_STAFF = 'staff';

    protected $fillable = ['stay_thread_id', 'sender_role', 'sender_user_id', 'body'];

    public function thread(): BelongsTo
    {
        return $this->belongsTo(StayThread::class, 'stay_thread_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }
}
