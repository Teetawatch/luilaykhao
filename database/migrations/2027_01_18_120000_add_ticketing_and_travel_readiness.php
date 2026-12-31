<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * สถานะออกตั๋ว และเช็กความพร้อมก่อนบินรายคน
 *
 * - `booking_passengers.ticketed_at` — ออกตั๋วแล้ว: ชื่อถูกล็อก และเงื่อนไขคืนเงินเปลี่ยน
 *   PNR/เลขตั๋วเข้ารหัส (มี PNR กับนามสกุลก็เข้าไปแก้ตั๋วที่เว็บสายการบินได้)
 * - `trips.travel_prep` — ทริปนี้ต้องใช้วีซ่า/ประกัน/บัตรขาเข้าไหม ใครเป็นคนทำ
 * - `passenger_readiness` — ทำแล้วหรือยัง ต่อคนต่อเรื่อง
 * - `country_contacts` — สถานทูตไทยในประเทศนั้น ทีมงานกรอกและลงวันที่ตรวจเอง
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_passengers', function (Blueprint $table) {
            if (! Schema::hasColumn('booking_passengers', 'ticketed_at')) {
                $table->timestamp('ticketed_at')->nullable();
                $table->text('ticket_pnr')->nullable();
                $table->text('ticket_no')->nullable();
                $table->foreignId('ticketed_by')->nullable()->constrained('users')->nullOnDelete();
            }
        });

        if (! Schema::hasColumn('trips', 'travel_prep')) {
            Schema::table('trips', function (Blueprint $table) {
                $table->json('travel_prep')->nullable();
            });
        }

        if (! Schema::hasTable('passenger_readiness')) {
            Schema::create('passenger_readiness', function (Blueprint $table) {
                $table->id();
                $table->foreignId('booking_passenger_id')->constrained()->cascadeOnDelete();
                $table->foreignId('schedule_id')->constrained('trip_schedules')->cascadeOnDelete();
                $table->string('item', 20);
                $table->string('status', 20);
                $table->string('note', 300)->nullable();
                $table->boolean('by_team')->default(false);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['booking_passenger_id', 'schedule_id', 'item'], 'passenger_readiness_unique');
            });
        }

        if (! Schema::hasTable('country_contacts')) {
            Schema::create('country_contacts', function (Blueprint $table) {
                $table->id();
                $table->char('country_code', 2)->unique();
                $table->string('embassy_name', 200)->nullable();
                $table->string('phone', 60)->nullable();
                $table->string('emergency_phone', 60)->nullable();
                $table->string('address', 500)->nullable();
                $table->string('address_local', 500)->nullable();
                $table->string('map_url', 500)->nullable();
                $table->string('website', 300)->nullable();
                $table->date('checked_on')->nullable();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('country_contacts');
        Schema::dropIfExists('passenger_readiness');
        Schema::table('trips', fn (Blueprint $table) => $table->dropColumn('travel_prep'));
        Schema::table('booking_passengers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ticketed_by');
            $table->dropColumn(['ticketed_at', 'ticket_pnr', 'ticket_no']);
        });
    }
};
