<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reimbursement_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('reimbursement_settings', 'manfee_rounding_mode')) {
                $table->string('manfee_rounding_mode', 20)->default('nearest')->after('travel_manfee_percent');
            }
        });
    }

    public function down(): void
    {
        Schema::table('reimbursement_settings', function (Blueprint $table): void {
            if (Schema::hasColumn('reimbursement_settings', 'manfee_rounding_mode')) {
                $table->dropColumn('manfee_rounding_mode');
            }
        });
    }
};
