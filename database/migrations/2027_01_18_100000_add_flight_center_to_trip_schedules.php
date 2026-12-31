<?php

use App\Support\FlightPlan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ศูนย์เที่ยวบินของรอบที่บินไป
 *
 * - `trip_schedules.flight_status` — สถานะล่าสุดต่อขา (คีย์ = id ของขาใน `flights`)
 *   แยกจาก `flights` เพราะฟอร์มรอบบันทึก `flights` ทับทั้งก้อน
 * - `trip_schedules.travel_info` — โรงแรมและกรมธรรม์ของรอบ (เข้ารหัส) เห็นเฉพาะคนในรอบ
 * - `flight_updates` — ประวัติว่าใครแจ้งอะไรเมื่อไหร่ ส่งถึงกี่คน
 *
 * แล้วเติม id ให้ขาบินที่กรอกไว้ก่อนหน้านี้
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_schedules', function (Blueprint $table) {
            if (! Schema::hasColumn('trip_schedules', 'flight_status')) {
                $table->json('flight_status')->nullable();
            }
            if (! Schema::hasColumn('trip_schedules', 'travel_info')) {
                $table->text('travel_info')->nullable();
            }
        });

        if (! Schema::hasTable('flight_updates')) {
            Schema::create('flight_updates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('schedule_id')->constrained('trip_schedules')->cascadeOnDelete();
                $table->string('leg_id', 40);
                $table->string('flight_label', 150)->nullable();
                $table->json('changes');
                $table->string('message', 500)->nullable();
                $table->boolean('notified')->default(false);
                $table->unsignedInteger('recipients')->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['schedule_id', 'id'], 'flight_updates_schedule_idx');
            });
        }

        DB::table('trip_schedules')->whereNotNull('flights')->orderBy('id')
            ->select(['id', 'flights'])
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $legs = json_decode((string) $row->flights, true);
                    if (! is_array($legs) || $legs === []) {
                        continue;
                    }

                    DB::table('trip_schedules')->where('id', $row->id)->update([
                        'flights' => json_encode(FlightPlan::normalize($legs), JSON_UNESCAPED_UNICODE),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('flight_updates');
        Schema::table('trip_schedules', function (Blueprint $table) {
            $table->dropColumn(['flight_status', 'travel_info']);
        });
    }
};
