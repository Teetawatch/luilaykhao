<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // แพ็กเกจแบบ Klook: ทริปที่มี package_group เดียวกันขึ้นเป็นปุ่มให้สลับกันใน
        // หน้าตัวเลือก — แต่ละแพ็กเกจเป็นทริปของตัวเอง (ราคา รอบ รายละเอียดแยก)
        // package_label = ชื่อสั้นบนปุ่ม (ว่าง = ใช้ชื่อทริป)
        Schema::table('trips', function (Blueprint $table) {
            $table->string('package_group', 60)->nullable()->after('guide_languages');
            $table->string('package_label', 120)->nullable()->after('package_group');
            $table->unsignedSmallInteger('package_sort')->default(0)->after('package_label');
            $table->index('package_group');
        });

        // ภาษาไกด์ที่ลูกค้าเลือกตอนจอง (รหัสใน Trip::GUIDE_LANGUAGES) — null = ไม่ได้เลือก
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('guide_language', 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('guide_language');
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->dropIndex(['package_group']);
            $table->dropColumn(['package_group', 'package_label', 'package_sort']);
        });
    }
};
