<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('production_logs', 'production_claim_id')) {
                $table->unsignedBigInteger('production_claim_id')->nullable()->unique()->after('id');
            }
            if (! Schema::hasColumn('production_logs', 'traveler_number')) {
                $table->string('traveler_number', 50)->nullable()->index()->after('heat_number');
            }
            $table->string('machine_code', 255)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('production_logs', function (Blueprint $table) {
            if (Schema::hasColumn('production_logs', 'production_claim_id')) {
                $table->dropUnique(['production_claim_id']);
                $table->dropColumn('production_claim_id');
            }
            if (Schema::hasColumn('production_logs', 'traveler_number')) {
                $table->dropIndex(['traveler_number']);
                $table->dropColumn('traveler_number');
            }
            $table->string('machine_code', 255)->nullable(false)->change();
        });
    }
};
