<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('overtime_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('overtime_settings', 'monthly_divisor_hours')) {
                $table->decimal('monthly_divisor_hours', 6, 2)->default(173.00)->after('compliance_notes');
            }
            if (! Schema::hasColumn('overtime_settings', 'tariff_base_percentage')) {
                $table->decimal('tariff_base_percentage', 5, 2)->default(75.00)->after('monthly_divisor_hours');
            }
            if (! Schema::hasColumn('overtime_settings', 'weekday_first_hour_multiplier')) {
                $table->decimal('weekday_first_hour_multiplier', 5, 2)->default(1.50)->after('tariff_base_percentage');
            }
            if (! Schema::hasColumn('overtime_settings', 'weekday_next_hour_multiplier')) {
                $table->decimal('weekday_next_hour_multiplier', 5, 2)->default(2.00)->after('weekday_first_hour_multiplier');
            }
            if (! Schema::hasColumn('overtime_settings', 'holiday_tier1_max_hours')) {
                $table->decimal('holiday_tier1_max_hours', 5, 2)->default(8.00)->after('weekday_next_hour_multiplier');
            }
            if (! Schema::hasColumn('overtime_settings', 'holiday_tier1_multiplier')) {
                $table->decimal('holiday_tier1_multiplier', 5, 2)->default(2.00)->after('holiday_tier1_max_hours');
            }
            if (! Schema::hasColumn('overtime_settings', 'holiday_tier2_multiplier')) {
                $table->decimal('holiday_tier2_multiplier', 5, 2)->default(3.00)->after('holiday_tier1_multiplier');
            }
            if (! Schema::hasColumn('overtime_settings', 'holiday_tier3_multiplier')) {
                $table->decimal('holiday_tier3_multiplier', 5, 2)->default(4.00)->after('holiday_tier2_multiplier');
            }
            if (! Schema::hasColumn('overtime_settings', 'rounding_mode')) {
                $table->string('rounding_mode', 20)->default('nearest')->after('holiday_tier3_multiplier');
            }
        });
    }

    public function down(): void
    {
        Schema::table('overtime_settings', function (Blueprint $table): void {
            $cols = [
                'monthly_divisor_hours',
                'tariff_base_percentage',
                'weekday_first_hour_multiplier',
                'weekday_next_hour_multiplier',
                'holiday_tier1_max_hours',
                'holiday_tier1_multiplier',
                'holiday_tier2_multiplier',
                'holiday_tier3_multiplier',
                'rounding_mode',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('overtime_settings', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
