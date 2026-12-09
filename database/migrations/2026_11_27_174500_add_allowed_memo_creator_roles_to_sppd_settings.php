<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sppd_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('sppd_settings', 'allowed_memo_creator_roles')) {
                $table->text('allowed_memo_creator_roles')->nullable()->after('form_filler_role');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sppd_settings', function (Blueprint $table): void {
            if (Schema::hasColumn('sppd_settings', 'allowed_memo_creator_roles')) {
                $table->dropColumn('allowed_memo_creator_roles');
            }
        });
    }
};
