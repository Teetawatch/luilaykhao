<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // น้ำดื่มที่แจก (กี่ขวด ขวดละกี่ ml แจกตอนไหน) — รูปร่างอยู่ที่ App\Support\TripWaterPlan
        // ที่ทริป = ค่าเริ่มต้นของทุกรอบ, ที่รอบ = แก้ทับเฉพาะรอบนั้น (null = ใช้ของทริป)
        Schema::table('trips', function (Blueprint $table) {
            $table->json('water_plan')->nullable()->after('meal_plan');
        });

        Schema::table('trip_schedules', function (Blueprint $table) {
            $table->json('water_plan')->nullable()->after('return_time');
        });
    }

    public function down(): void
    {
        Schema::table('trip_schedules', function (Blueprint $table) {
            $table->dropColumn('water_plan');
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn('water_plan');
        });
    }
};
