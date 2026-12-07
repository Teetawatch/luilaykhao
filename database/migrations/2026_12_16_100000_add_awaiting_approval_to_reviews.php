<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * รีวิวที่รอแอดมินอนุมัติก่อนแสดง (SiteSettings `review_requires_approval`)
 *
 * is_approved บอกแค่ว่า "แสดงอยู่ไหม" — ซ่อนโดยแอดมินกับยังไม่ได้ตรวจจึงแยกกันไม่ออก
 * ช่องนี้บอกว่ายังรอการตัดสินใจอยู่ (คิวงานและป้ายบนเมนูนับจากช่องนี้)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->boolean('awaiting_approval')->default(false)->after('is_approved');
            $table->index('awaiting_approval');
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropIndex(['awaiting_approval']);
            $table->dropColumn('awaiting_approval');
        });
    }
};
