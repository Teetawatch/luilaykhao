<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * รับที่โรงแรม (ทัวร์ครึ่งวัน)
 *
 * - pickup_mode: points (จุดรับที่ตั้งไว้ตามเดิม) | hotel (ลูกค้าปักหมุด/ค้นโรงแรมเอง ต้องมีหมุด)
 * - pickup_zone: โซนรับฟรีที่แอดมินวาดบนแผนที่ — รายการ [lat, lng] เป็นรูปหลายเหลี่ยม
 *   null = รับฟรีทุกที่
 * - pickup_outside_fee: ค่ารับนอกโซนต่อการจอง — null = ไม่รับนอกโซน
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->string('pickup_mode', 16)->default('points')->after('departure_point');
            $table->json('pickup_zone')->nullable()->after('pickup_mode');
            $table->decimal('pickup_outside_fee', 10, 2)->nullable()->after('pickup_zone');
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['pickup_mode', 'pickup_zone', 'pickup_outside_fee']);
        });
    }
};
