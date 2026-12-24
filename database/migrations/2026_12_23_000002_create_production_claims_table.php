<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_claims', function (Blueprint $table) {
            $table->id();
            $table->string('department_code', 20)->nullable()->index();
            $table->string('traveler_number', 60)->index();
            $table->unsignedBigInteger('heat_number_mirror_id')->nullable()->index();
            $table->string('heat_number', 50);
            $table->string('item_code', 50)->nullable();
            $table->string('item_name', 200)->nullable();

            $table->date('production_date')->index();
            $table->unsignedBigInteger('process_target_id')->nullable();
            $table->string('process_name', 100)->index();
            $table->string('operator_code', 30)->index();

            $table->time('time_start');
            $table->time('time_end');
            $table->decimal('work_hours', 5, 2)->default(0);

            $table->integer('reference_qty')->default(0);
            $table->integer('actual_ok_qty')->default(0);
            $table->integer('reject_qty')->default(0);
            $table->string('reject_reason', 255)->nullable();
            $table->string('override_reason', 255)->nullable();

            $table->string('status', 20)->default('submitted')->index();
            $table->string('idempotency_key', 64)->unique();

            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('created_by_name', 100)->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();

            $table->timestamps();

            $table->index(['traveler_number', 'process_name'], 'idx_claim_ktr_process');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_claims');
    }
};
