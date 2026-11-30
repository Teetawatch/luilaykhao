<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "ทีมงานรับเรื่องแล้ว" — คนแรกจากทีม (สตาฟ คนขับ หรือออฟฟิศ) ที่กดรับเคส
     *
     * เดิมคนกด SOS เห็นแค่ "ส่งแล้ว" จนกว่าเคสจะถูกปิด ไม่รู้ว่ามีใครเห็นหรือยัง
     * ระหว่างรอคือช่วงที่ตื่นตระหนกที่สุด และเป็นช่วงที่คนมักกดซ้ำหรือวิ่งออกจาก
     * จุดเดิมไปหาความช่วยเหลือเอง การรู้ว่า "พี่เอกำลังไป" เปลี่ยนเรื่องนั้นได้
     */
    public function up(): void
    {
        Schema::table('sos_alerts', function (Blueprint $table) {
            $table->foreignId('acknowledged_by')->nullable()->after('status')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable()->after('acknowledged_by');
            // staff | driver | office — บอกคนกดว่าใครมา ("สตาฟ" กับ "ออฟฟิศ" ให้ความ
            // หมายต่างกัน: คนหนึ่งกำลังเดินมา อีกคนกำลังประสานกู้ภัย)
            $table->string('acknowledged_role', 16)->nullable()->after('acknowledged_at');
        });
    }

    public function down(): void
    {
        Schema::table('sos_alerts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('acknowledged_by');
            $table->dropColumn(['acknowledged_at', 'acknowledged_role']);
        });
    }
};
