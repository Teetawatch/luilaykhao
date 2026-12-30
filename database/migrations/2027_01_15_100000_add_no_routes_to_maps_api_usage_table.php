<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * แยก "Google ตอบแล้วแต่ไม่มีเส้นทางขับรถ" (หมุดบนเกาะ ฯลฯ) ออกจากความผิดพลาดของระบบ
     * เป็นส่วนหนึ่งของ failures — แถวเก่าไม่รู้ประเภท จึงเป็น 0
     */
    public function up(): void
    {
        Schema::table('maps_api_usage', function (Blueprint $table) {
            $table->unsignedInteger('no_routes')->default(0)->after('failures');
        });
    }

    public function down(): void
    {
        Schema::table('maps_api_usage', function (Blueprint $table) {
            $table->dropColumn('no_routes');
        });
    }
};
