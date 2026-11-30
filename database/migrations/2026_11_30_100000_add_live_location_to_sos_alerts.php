<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ตำแหน่งสดของเคส SOS ที่ยังเปิดอยู่
     *
     * เดิมเคสหนึ่งมีพิกัดเดียว คือตอนกด — คนหลงทางมักเดินต่อ ทีมค้นหาจึงเห็น
     * จุดที่เขา "เคยอยู่" ไม่ใช่ที่ที่เขาอยู่ตอนนี้ แอปของคนกดส่งตำแหน่งตามมา
     * ตลอดที่เคสยังเปิด และเก็บไว้ที่ last_* (latitude/longitude เดิมคงเป็นจุดที่กด)
     *
     * accuracy คือรัศมีความคลาดเคลื่อน (เมตร) ที่ GPS รายงาน — บอกทีมค้นหาว่า
     * ต้องค้นกว้างแค่ไหน พิกัดในหุบเขาที่คลาด 800 เมตรกับ 8 เมตรคนละเรื่องกัน
     */
    public function up(): void
    {
        Schema::table('sos_alerts', function (Blueprint $table) {
            $table->float('accuracy')->nullable()->after('longitude');
            $table->decimal('last_latitude', 10, 7)->nullable()->after('accuracy');
            $table->decimal('last_longitude', 10, 7)->nullable()->after('last_latitude');
            $table->float('last_accuracy')->nullable()->after('last_longitude');
            $table->timestamp('last_located_at')->nullable()->after('last_accuracy');
        });
    }

    public function down(): void
    {
        Schema::table('sos_alerts', function (Blueprint $table) {
            $table->dropColumn(['accuracy', 'last_latitude', 'last_longitude', 'last_accuracy', 'last_located_at']);
        });
    }
};
