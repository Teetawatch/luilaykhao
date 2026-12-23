<?php

use App\Models\GroupPlan;
use App\Models\SupportConversation;
use App\Models\TripSchedule;
use App\Services\ChatPrivateService;
use App\Services\ChatService;
use App\Services\ConvoyService;
use App\Services\SosParticipantService;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('schedule.{scheduleId}', function ($user, $scheduleId) {
    return $user !== null;
});

Broadcast::channel('user.{userId}', function ($user, $userId) {
    return (int) $user->id === (int) $userId;
});

Broadcast::channel('chat.schedule.{scheduleId}', function ($user, $scheduleId) {
    $schedule = TripSchedule::find($scheduleId);

    return $schedule
        && app(ChatService::class)->canAccess($user, $schedule);
});

// ถามทีมงานแบบส่วนตัว — เจ้าของเธรดฟังได้เฉพาะเธรดของตัวเอง ทีมงานของรอบฟังได้ทุกเธรด
Broadcast::channel('chat.private.{scheduleId}.{userId}', function ($user, $scheduleId, $userId) {
    $schedule = TripSchedule::find($scheduleId);
    if (! $schedule) {
        return false;
    }

    $private = app(ChatPrivateService::class);

    return ((int) $user->id === (int) $userId && $private->canAsk($user, $schedule))
        || $private->canAnswer($user, $schedule);
});

// กล่องข้อความรวมของทีมงานรอบนั้น — ทุกเธรดส่วนตัวมาทางช่องเดียว
Broadcast::channel('chat.private-staff.{scheduleId}', function ($user, $scheduleId) {
    $schedule = TripSchedule::find($scheduleId);

    return $schedule && app(ChatPrivateService::class)->canAnswer($user, $schedule);
});

// ประกาศจากผู้จัด — สมาชิกรอบเดียวกัน (เกณฑ์เดียวกับห้องแชท) เท่านั้นที่ฟังได้
Broadcast::channel('announcements.schedule.{scheduleId}', function ($user, $scheduleId) {
    $schedule = TripSchedule::find($scheduleId);

    return $schedule
        && app(ChatService::class)->canAccess($user, $schedule);
});

// ห้องช่วยเหลือ — เจ้าของห้อง (ลูกค้า) หรือทีมงานเท่านั้นที่ฟังได้
Broadcast::channel('support.conversation.{conversationId}', function ($user, $conversationId) {
    if ($user->hasAnyRole(['admin', 'operator'])) {
        return true;
    }

    return SupportConversation::where('id', $conversationId)
        ->where('user_id', $user->id)
        ->exists();
});

// กล่องข้อความรวมของทีมงาน — เฉพาะแอดมิน/ผู้ดูแล
Broadcast::channel('support.admins', function ($user) {
    return $user->hasAnyRole(['admin', 'operator']);
});

// ตำแหน่งสดของเพื่อนร่วมทริป — เกณฑ์เดียวกับ SOS (ผู้เดินทาง + สตาฟ + คนขับของรอบ)
// ต่างจากช่องตำแหน่งรถที่เป็น public โดยตั้งใจ: ตำแหน่งรถเป็นของบริษัท ตำแหน่งคน
// เป็นของคนคนนั้น
Broadcast::channel('trip-members.{scheduleId}', function ($user, $scheduleId) {
    $schedule = TripSchedule::find($scheduleId);

    return $schedule
        && app(SosParticipantService::class)->includes($schedule, (int) $user->id);
});

// ห้องสตาฟของขบวน — ทีมงานของคันไหนก็ได้ในขบวน + ออฟฟิศ (เกณฑ์เดียวกับการ์ดขบวน)
Broadcast::channel('convoy.{scheduleId}', function ($user, $scheduleId) {
    $schedule = TripSchedule::find($scheduleId);

    return $schedule && app(ConvoyService::class)->canView($schedule, $user);
});

Broadcast::channel('group.{code}', function ($user, $code) {
    $plan = GroupPlan::where('invite_code', strtoupper($code))->first();
    if (! $plan) {
        return false;
    }

    return (int) $plan->host_user_id === (int) $user->id
        || $plan->members()
            ->where('user_id', $user->id)
            ->where('status', '!=', 'left')
            ->exists();
});
