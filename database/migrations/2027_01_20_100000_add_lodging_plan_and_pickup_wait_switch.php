<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            // ที่พักรายคืน — รูปร่างอยู่ที่ App\Support\TripLodgingPlan (null = ยังไม่ระบุ)
            $table->json('lodging_plan')->nullable()->after('water_plan');
            // กติกา "รถรอที่จุดรับได้ไม่เกิน N นาที" — แอดมินเลือกเป็นรายทริป
            // ค่าตั้งต้นเปิด: ลูกค้าที่จองไปแล้วรับกติกานี้มา ต้องไม่เปลี่ยนเองตอน deploy
            $table->boolean('pickup_wait_enabled')->default(true)->after('lodging_plan');
        });

        Schema::table('trip_schedules', function (Blueprint $table) {
            // รอบนี้พักคนละที่กับทริป (null = ใช้ของทริป)
            $table->json('lodging_plan')->nullable()->after('water_plan');
        });
    }

    public function down(): void
    {
        Schema::table('trip_schedules', function (Blueprint $table) {
            $table->dropColumn('lodging_plan');
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['lodging_plan', 'pickup_wait_enabled']);
        });
    }
};
