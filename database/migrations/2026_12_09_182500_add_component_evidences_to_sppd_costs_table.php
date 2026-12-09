<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sppd_costs', function (Blueprint $table): void {
            if (! Schema::hasColumn('sppd_costs', 'component_evidences')) {
                $table->json('component_evidences')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('sppd_costs', function (Blueprint $table): void {
            if (Schema::hasColumn('sppd_costs', 'component_evidences')) {
                $table->dropColumn('component_evidences');
            }
        });
    }
};
