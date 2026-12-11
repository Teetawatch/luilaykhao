<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * รูปรถและรูปคนขับของเหมารถตู้รายวัน
 *
 * - แพ็กเกจ: รูปรถหลายรูป (อัปโหลดเอง) + คนขับที่โชว์ (เลือกจากทะเบียนคนขับ ใช้รูปในทะเบียน)
 * - ใบเหมา: รูปรถ/รูปคนขับของงานนั้น — ใช้กับรถพาร์ทเนอร์ที่ไม่อยู่ในทะเบียน หรือแทนรูปในทะเบียน
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('van_hire_packages', function (Blueprint $table) {
            $table->json('vehicle_photos')->nullable()->after('cover_image');
            $table->json('driver_ids')->nullable()->after('vehicle_photos');
        });

        Schema::table('van_hires', function (Blueprint $table) {
            $table->string('vehicle_photo', 500)->nullable()->after('vehicle_desc');
            $table->string('driver_photo', 500)->nullable()->after('driver_phone');
        });
    }

    public function down(): void
    {
        Schema::table('van_hires', function (Blueprint $table) {
            $table->dropColumn(['vehicle_photo', 'driver_photo']);
        });

        Schema::table('van_hire_packages', function (Blueprint $table) {
            $table->dropColumn(['vehicle_photos', 'driver_ids']);
        });
    }
};
