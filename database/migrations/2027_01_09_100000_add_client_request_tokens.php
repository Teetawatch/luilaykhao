<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * รหัสคำขอจากเครื่องผู้ใช้ — ส่งซ้ำหลังเน็ตหลุดแล้วได้ของชิ้นเดิม ไม่ใช่ชิ้นที่สอง
     * (ข้อความแชททุกห้อง ใบจองที่พัก และรายการบัญชีหน้างานของสตาฟ)
     *
     * ตาราง => [คอลัมน์รหัส, คอลัมน์เจ้าของ, ชื่อดัชนี]
     */
    private const TABLES = [
        'chat_messages' => ['client_token', 'user_id', 'chat_messages_client_token_unique'],
        'chat_private_messages' => ['client_token', 'user_id', 'chat_private_client_token_unique'],
        'support_messages' => ['client_token', 'user_id', 'support_messages_client_token_unique'],
        'stay_bookings' => ['client_request_id', 'user_id', 'stay_bookings_client_request_unique'],
        'schedule_expenses' => ['client_request_id', 'created_by', 'schedule_expenses_client_request_unique'],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name => [$column, $owner, $index]) {
            Schema::table($name, function (Blueprint $table) use ($column, $owner, $index) {
                $table->string($column, 64)->nullable()->after($owner);
                // รหัสขึ้นก่อนเจ้าของโดยตั้งใจ — ถ้าสลับกัน MySQL จะยกดัชนีนี้ไปใช้กับ
                // foreign key ของเจ้าของ แล้ว down() ลบดัชนีไม่ได้
                $table->unique([$column, $owner], $index);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name => [$column, , $index]) {
            Schema::table($name, function (Blueprint $table) use ($column, $index) {
                $table->dropUnique($index);
                $table->dropColumn($column);
            });
        }
    }
};
