<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * เหมารถตู้รายวัน: ค่าค้างคืนคนขับ + ช่วงราคา
 *
 * - แพ็กเกจ: ค่าค้างคืนคนขับต่อคืน (ตั้งต้น 500 แอดมินแก้ได้ ว่าง = ไม่คิด)
 *   ช่วงราคาของขนาดรถเก็บใน vehicle_tiers.*.price_max (JSON) ไม่ต้องมีคอลัมน์
 * - ใบเหมา: จำนวนคืนที่คนขับค้าง + ค่าต่อคืนตอนขอ และราคาสูงสุดต่อวันของช่วงราคา
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('van_hire_packages', function (Blueprint $table) {
            $table->decimal('driver_overnight_fee', 10, 2)->nullable()->default(500)->after('overtime_per_hour');
        });

        Schema::table('van_hires', function (Blueprint $table) {
            $table->decimal('price_per_day_max', 10, 2)->nullable()->after('price_per_day');
            $table->unsignedSmallInteger('overnight_nights')->default(0)->after('price_per_day_max');
            $table->decimal('overnight_fee', 10, 2)->nullable()->after('overnight_nights');
        });
    }

    public function down(): void
    {
        Schema::table('van_hires', function (Blueprint $table) {
            $table->dropColumn(['price_per_day_max', 'overnight_nights', 'overnight_fee']);
        });

        Schema::table('van_hire_packages', function (Blueprint $table) {
            $table->dropColumn('driver_overnight_fee');
        });
    }
};
