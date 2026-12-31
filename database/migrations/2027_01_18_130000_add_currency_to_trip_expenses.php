<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * รายจ่ายสกุลเงินต่างประเทศ — หารค่าใช้จ่ายของลูกทริป และบัญชีหน้างานของสตาฟ
 *
 * `amount` ยังเป็นบาทและเป็นตัวจริงของทุกยอดเหมือนเดิม สามช่องนี้จำว่าจ่ายไปจริง
 * เท่าไหร่ในสกุลไหน และใช้เรทไหนตอนนั้น (null = จ่ายเป็นบาท)
 */
return new class extends Migration
{
    private const TABLES = ['trip_shared_expenses', 'schedule_expenses'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasColumn($name, 'original_amount')) {
                continue;
            }

            Schema::table($name, function (Blueprint $table) {
                $table->char('currency', 3)->nullable()->after('amount');
                $table->decimal('original_amount', 14, 2)->nullable()->after('currency');
                $table->decimal('exchange_rate', 16, 8)->nullable()->after('original_amount');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['currency', 'original_amount', 'exchange_rate']));
        }
    }
};
