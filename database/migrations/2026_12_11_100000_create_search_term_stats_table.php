<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * คำค้นหาบนเว็บ (ดู SearchInsightService) — ใช้ทำ "สิ่งที่คนอื่น ๆ ค้นหา"
 *
 * เก็บเป็นยอดรายวันต่อคำ ไม่ใช่แถวละการค้นหา: ตารางจึงโตตามจำนวนคำที่ต่างกัน
 * ไม่ใช่ตามจำนวนครั้ง และไม่มีอะไรผูกกับตัวคนค้นเลย. `searches` = จำนวนคน
 * (เครื่อง/บัญชี) ที่ค้นคำนี้ในวันนั้น — คนเดิมค้นซ้ำในวันเดียวกันไม่นับเพิ่ม
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_term_stats', function (Blueprint $table) {
            $table->id();
            $table->string('term', 80);
            $table->date('day');
            $table->unsignedInteger('searches')->default(0);

            $table->unique(['term', 'day']);
            $table->index('day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_term_stats');
    }
};
