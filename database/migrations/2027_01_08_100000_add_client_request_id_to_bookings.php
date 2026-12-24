<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * รหัสคำขอจองจากเครื่องลูกค้า — ส่งซ้ำหลังเน็ตหลุดแล้วได้ใบจองใบเดิม ไม่ใช่ใบที่สอง
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('client_request_id', 64)->nullable()->after('booking_ref');
            // รหัสขึ้นก่อน user_id โดยตั้งใจ — ถ้าสลับกัน MySQL จะยกดัชนีนี้ไปใช้กับ
            // foreign key ของ user_id แล้ว down() ลบดัชนีไม่ได้
            $table->unique(['client_request_id', 'user_id'], 'bookings_client_request_user_unique');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique('bookings_client_request_user_unique');
            $table->dropColumn('client_request_id');
        });
    }
};
