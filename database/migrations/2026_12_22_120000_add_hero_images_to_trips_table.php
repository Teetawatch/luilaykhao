<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * รูปปกหลายขนาด (GenerateTripHeroImagesJob) สำหรับ hero หน้าทริปและสไลด์หน้าแรก —
 * เดิมโหลดรูปปกขนาดเต็มที่แอดมินอัปโหลด (หลาย MB) แม้บนมือถือจอเล็ก
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            // {"828": url, "1280": url, "1920": url} — ด้านกว้างเป็นพิกเซล
            $table->json('hero_images')->nullable();
            // รูปปกที่ hero_images ย่อมาจาก — ไม่ตรงกับรูปปกปัจจุบัน = ยังไม่ได้ย่อรูปใหม่
            $table->string('hero_image_source', 1024)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['hero_images', 'hero_image_source']);
        });
    }
};
