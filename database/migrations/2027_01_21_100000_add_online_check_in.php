<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('airlines', function (Blueprint $table) {
            // ทีมงานทับค่าตั้งต้นของ App\Support\OnlineCheckIn (null = ใช้ค่าตั้งต้น)
            $table->string('checkin_mode', 10)->nullable()->after('logo_path');
            $table->string('checkin_url', 500)->nullable()->after('checkin_mode');
            $table->unsignedSmallInteger('checkin_opens_hours')->nullable()->after('checkin_url');
            $table->unsignedSmallInteger('checkin_closes_minutes')->nullable()->after('checkin_opens_hours');
            $table->date('checkin_checked_on')->nullable()->after('checkin_closes_minutes');
        });

        // ใครได้รับแจ้งว่าเช็กอินออนไลน์เปิดแล้ว — ครั้งเดียวต่อคนต่อขา
        Schema::create('online_checkin_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('schedule_id')->constrained('trip_schedules')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 10);
            $table->timestamp('created_at')->nullable();
            $table->unique(['booking_id', 'schedule_id', 'user_id', 'direction'], 'online_checkin_notices_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_checkin_notices');
        Schema::table('airlines', function (Blueprint $table) {
            $table->dropColumn(['checkin_mode', 'checkin_url', 'checkin_opens_hours', 'checkin_closes_minutes', 'checkin_checked_on']);
        });
    }
};
