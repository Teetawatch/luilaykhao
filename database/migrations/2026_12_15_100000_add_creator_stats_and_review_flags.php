<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ครีเอเตอร์เฟส 3:
 * - trip_posts.views_count / trip_clicks_count — สถิติรายโพสต์ (คนเปิดอ่าน / กด "ดูทริปนี้")
 * - partner_commissions.review_flag — คอมจากใบจองที่ดูเหมือนครีเอเตอร์จองเอง/คนในบ้าน
 *   (เบอร์/บัตร/นามสกุลตรงกัน) ไม่อนุมัติเองจนกว่าทีมงานจะตรวจ
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_posts', function (Blueprint $table) {
            $table->unsignedInteger('views_count')->default(0)->after('reports_count');
            $table->unsignedInteger('trip_clicks_count')->default(0)->after('views_count');
        });

        Schema::table('partner_commissions', function (Blueprint $table) {
            $table->string('review_flag', 500)->nullable()->after('void_reason');
        });
    }

    public function down(): void
    {
        Schema::table('partner_commissions', function (Blueprint $table) {
            $table->dropColumn('review_flag');
        });

        Schema::table('trip_posts', function (Blueprint $table) {
            $table->dropColumn(['views_count', 'trip_clicks_count']);
        });
    }
};
