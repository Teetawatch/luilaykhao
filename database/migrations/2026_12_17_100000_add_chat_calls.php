<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * โทรในแอป (เสียง) ลูกทริป ↔ ทีมงานของรอบ — ดู ChatCallService
 *
 * - chat_calls: หนึ่งแถวต่อหนึ่งสาย ใช้ทั้งสถานะสายและนับนาทีที่จ่าย Agora
 *   (แถวอยู่ต่อหลังห้องแชทถูกลบ — ตัวนับค่าใช้จ่ายรายเดือนอ่านจากที่นี่)
 * - fcm_tokens.voip_token: PushKit token ของ iOS (ปลุกหน้าจอสายเรียกเข้าแม้ปิดแอป)
 * - fcm_tokens.supports_calls: แอปรุ่นที่รับสายได้แล้ว — รุ่นเก่าโทรหาไม่ได้
 * - chat_private_messages.call_id: บันทึกสายในแชทส่วนตัว ("โทรด้วยเสียง 3:12")
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_calls', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('channel', 64);
            $table->foreignId('schedule_id')->constrained('trip_schedules')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('caller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('callee_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 16)->default('ringing');
            $table->string('end_reason', 24)->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['caller_id', 'status']);
            $table->index(['callee_id', 'status']);
        });

        Schema::table('fcm_tokens', function (Blueprint $table) {
            $table->string('voip_token', 200)->nullable()->after('live_activity_start_token');
            $table->boolean('supports_calls')->default(false)->after('voip_token');
        });

        Schema::table('chat_private_messages', function (Blueprint $table) {
            $table->foreignId('call_id')->nullable()->after('audio_duration_ms')
                ->constrained('chat_calls')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('chat_private_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('call_id');
        });

        Schema::table('fcm_tokens', function (Blueprint $table) {
            $table->dropColumn(['voip_token', 'supports_calls']);
        });

        Schema::dropIfExists('chat_calls');
    }
};
