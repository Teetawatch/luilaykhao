<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * หน้ากรอกข้อมูลลูกค้า (/r/ และ /g/): ปักหมุดจุดรับเองรายคน และโค้ดส่วนลดของทั้งกลุ่ม
 *
 * ชื่อคอลัมน์หมุดตรงกับ booking_passengers เพื่อให้ตอนเปิดใบจองคัดลอกค่าไปตรง ๆ
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_intakes', function (Blueprint $table) {
            $table->string('promotion_code', 50)->nullable()->after('note');
        });

        Schema::table('customer_intake_people', function (Blueprint $table) {
            $table->string('custom_pickup_label')->nullable()->after('pickup_point_id');
            $table->decimal('custom_pickup_lat', 10, 7)->nullable()->after('custom_pickup_label');
            $table->decimal('custom_pickup_lng', 10, 7)->nullable()->after('custom_pickup_lat');
            $table->string('custom_pickup_note', 1000)->nullable()->after('custom_pickup_lng');
        });
    }

    public function down(): void
    {
        Schema::table('customer_intakes', fn (Blueprint $table) => $table->dropColumn('promotion_code'));
        Schema::table('customer_intake_people', fn (Blueprint $table) => $table->dropColumn([
            'custom_pickup_label', 'custom_pickup_lat', 'custom_pickup_lng', 'custom_pickup_note',
        ]));
    }
};
