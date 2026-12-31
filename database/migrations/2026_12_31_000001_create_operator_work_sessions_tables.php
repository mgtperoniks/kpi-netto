<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operator_work_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('department_code', 20)->index();
            $table->date('production_date')->index();
            $table->string('operator_code', 30)->index();
            $table->unsignedBigInteger('process_target_id')->nullable();
            $table->string('process_name', 100)->index();
            $table->string('status', 20)->default('DRAFT')->index();

            $table->unsignedBigInteger('created_by')->index();
            $table->string('created_by_name', 100)->nullable();
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->string('submitted_by_name', 100)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->timestamps();

            $table->index(['department_code', 'operator_code', 'production_date', 'status'], 'idx_ows_lookup');
        });

        Schema::create('operator_work_intervals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_session_id')
                ->constrained('operator_work_sessions')
                ->restrictOnDelete();
            $table->dateTime('start_at')->index();
            $table->dateTime('end_at')->index();
            $table->unsignedInteger('work_seconds');
            $table->timestamps();
        });

        Schema::create('operator_work_session_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_session_id')
                ->constrained('operator_work_sessions')
                ->restrictOnDelete();
            $table->string('traveler_number', 60)->index();
            $table->unsignedBigInteger('heat_number_mirror_id')->nullable();
            $table->string('heat_number', 50);
            $table->string('item_code', 50)->nullable();
            $table->string('item_name', 200)->nullable();
            $table->integer('reference_qty')->default(0);
            $table->integer('actual_ok_qty')->default(0);
            $table->integer('reject_qty')->default(0);
            $table->string('reject_reason', 255)->nullable();
            $table->string('override_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['work_session_id', 'traveler_number'], 'uq_owsi_session_traveler');
        });

        Schema::table('production_claims', function (Blueprint $table) {
            $table->unsignedBigInteger('work_session_id')->nullable()->index()->after('id');
            $table->unsignedBigInteger('work_session_item_id')->nullable()->unique()->after('work_session_id');
            $table->time('time_start')->nullable()->change();
            $table->time('time_end')->nullable()->change();

            $table->foreign('work_session_id')
                ->references('id')
                ->on('operator_work_sessions')
                ->restrictOnDelete();
        });

        Schema::table('production_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('work_session_id')->nullable()->index()->after('production_claim_id');
            $table->unsignedBigInteger('work_session_interval_id')->nullable()->unique()->after('work_session_id');

            $table->foreign('work_session_id')
                ->references('id')
                ->on('operator_work_sessions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('production_logs', function (Blueprint $table) {
            $table->dropForeign(['work_session_id']);
            $table->dropUnique(['work_session_interval_id']);
            $table->dropIndex(['work_session_id']);
            $table->dropColumn(['work_session_id', 'work_session_interval_id']);
        });

        Schema::table('production_claims', function (Blueprint $table) {
            $table->dropForeign(['work_session_id']);
            $table->dropUnique(['work_session_item_id']);
            $table->dropIndex(['work_session_id']);
            $table->dropColumn(['work_session_id', 'work_session_item_id']);
            $table->time('time_start')->nullable(false)->change();
            $table->time('time_end')->nullable(false)->change();
        });

        Schema::dropIfExists('operator_work_session_items');
        Schema::dropIfExists('operator_work_intervals');
        Schema::dropIfExists('operator_work_sessions');
    }
};
