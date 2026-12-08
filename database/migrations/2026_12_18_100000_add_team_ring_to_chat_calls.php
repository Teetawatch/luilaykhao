<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "โทรหาทีมงาน" — สายเดียวดังที่สตาฟทุกคนของรอบพร้อมกัน ใครรับก่อนได้คุย
 *
 * - callee_id ว่างได้: ระหว่างดัง ยังไม่รู้ว่าใครจะรับ (ตั้งตอนมีคนกดรับ)
 * - ring_user_ids: ทุกคนที่สายนี้ไปดัง (null = สายตัวต่อตัวแบบเดิม ใช้ callee_id)
 * - declined_user_ids: คนที่กดปฏิเสธไปแล้ว — ปฏิเสธครบทุกคน = declined
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_calls', function (Blueprint $table) {
            $table->unsignedBigInteger('callee_id')->nullable()->change();
            $table->json('ring_user_ids')->nullable()->after('callee_id');
            $table->json('declined_user_ids')->nullable()->after('ring_user_ids');
        });
    }

    public function down(): void
    {
        Schema::table('chat_calls', function (Blueprint $table) {
            $table->dropColumn(['ring_user_ids', 'declined_user_ids']);
        });
    }
};
