<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "เล่าทริป" เฟส 1 — ฟีดเดิมมีแค่โพสต์รูป + แคปชัน (moment)
 * เพิ่มโพสต์แบบเรื่องเล่า (story): มีหัวข้อ เนื้อหายาวสลับข้อความกับรูป และรูปปก
 * อยู่ในตารางเดียวกัน ฟีดเดียวกัน ไลก์/คอมเมนต์/รายงานชุดเดียวกัน
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_posts', function (Blueprint $table) {
            // moment = รูป + แคปชัน, story = เรื่องเล่ายาว
            $table->string('kind', 16)->default('moment')->after('user_id');
            $table->string('title', 150)->nullable()->after('kind');
            // [{type: text, text}, {type: photo, photo: index ใน photos, caption?}]
            $table->json('blocks')->nullable()->after('caption');
            $table->unsignedTinyInteger('cover_index')->default(0)->after('photos');
            // แท็กสถานที่ที่ผู้โพสต์พิมพ์เอง (จุดชมวิว ร้าน ลานกางเต็นท์ …)
            $table->string('place_name', 120)->nullable()->after('cover_index');

            $table->index(['status', 'kind', 'id'], 'trip_posts_status_kind_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('trip_posts', function (Blueprint $table) {
            $table->dropIndex('trip_posts_status_kind_id_index');
            $table->dropColumn(['kind', 'title', 'blocks', 'cover_index', 'place_name']);
        });
    }
};
