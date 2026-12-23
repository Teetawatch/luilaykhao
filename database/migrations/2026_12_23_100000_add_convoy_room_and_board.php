<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ขบวนรถเฟส 2-5 — ดู ConvoyRoomService / ConvoyBoardService
 *
 * - convoy_messages: ห้องสตาฟของขบวน (ข้ามคัน) ผูกกับ "คันของคนส่ง" ห้องของขบวน
 *   = ข้อความของทุกคันในขบวนรวมกัน คันเข้า/ออกจากขบวนก็ไม่ต้องย้ายข้อมูล
 * - convoy_room_reads: อ่านถึงข้อความไหนแล้ว (ต่อคน ต่อทริป+วัน)
 * - convoy_stop_arrivals: คันไหนถึงจุดรวมขบวนแล้ว (GPS หรือสตาฟกดเอง) คันละแถวต่อจุด
 * - trip_schedules.convoy_covered: คนทั้งขบวนรวมกันถึงขั้นต่ำของคันนี้แล้ว —
 *   คันท้ายที่คนน้อยจะไม่ถูกนับเป็น "รอบคนไม่ครบ" (ConvoyService::syncCoverage)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('trip_schedules', 'convoy_covered')) {
            Schema::table('trip_schedules', function (Blueprint $table) {
                $table->boolean('convoy_covered')->default(false);
            });
        }

        if (! Schema::hasTable('convoy_messages')) {
            Schema::create('convoy_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('schedule_id')->constrained('trip_schedules')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('kind', 20);
                $table->string('status_code', 30)->nullable();
                $table->text('body')->nullable();
                $table->string('audio_path')->nullable();
                $table->unsignedInteger('audio_duration_ms')->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->string('system_key', 80)->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->index(['schedule_id', 'id'], 'convoy_messages_schedule_id_index');
                $table->index('system_key', 'convoy_messages_system_key_index');
            });
        }

        if (! Schema::hasTable('convoy_room_reads')) {
            Schema::create('convoy_room_reads', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
                $table->date('departure_date');
                $table->unsignedBigInteger('last_read_id')->default(0);
                $table->timestamps();

                $table->unique(['user_id', 'trip_id', 'departure_date'], 'convoy_room_reads_unique');
            });
        }

        if (! Schema::hasTable('convoy_stop_arrivals')) {
            Schema::create('convoy_stop_arrivals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('convoy_stop_id')->constrained('convoy_stops')->cascadeOnDelete();
                $table->foreignId('schedule_id')->constrained('trip_schedules')->cascadeOnDelete();
                $table->timestamp('arrived_at');
                $table->string('source', 10);
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['convoy_stop_id', 'schedule_id'], 'convoy_stop_arrivals_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('convoy_stop_arrivals');
        Schema::dropIfExists('convoy_room_reads');
        Schema::dropIfExists('convoy_messages');

        if (Schema::hasColumn('trip_schedules', 'convoy_covered')) {
            Schema::table('trip_schedules', function (Blueprint $table) {
                $table->dropColumn('convoy_covered');
            });
        }
    }
};
