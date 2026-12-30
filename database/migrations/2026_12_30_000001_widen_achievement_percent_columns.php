<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_logs', function (Blueprint $table) {
            $table->decimal('achievement_percent', 8, 2)->change();
        });

        Schema::table('daily_kpi_operator', function (Blueprint $table) {
            $table->decimal('kpi_percent', 8, 2)->change();
        });

        Schema::table('daily_kpi_machine', function (Blueprint $table) {
            $table->decimal('kpi_percent', 8, 2)->change();
        });
    }

    public function down(): void
    {
        Schema::table('production_logs', function (Blueprint $table) {
            $table->decimal('achievement_percent', 5, 2)->change();
        });

        Schema::table('daily_kpi_operator', function (Blueprint $table) {
            $table->decimal('kpi_percent', 6, 2)->change();
        });

        Schema::table('daily_kpi_machine', function (Blueprint $table) {
            $table->decimal('kpi_percent', 6, 2)->change();
        });
    }
};
