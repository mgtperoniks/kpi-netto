<?php

namespace Tests\Feature;

use App\Exports\OperatorKpiExport;
use App\Models\DailyKpiOperator;
use App\Models\KpiExport;
use App\Models\MdItemMirror;
use App\Models\MdMachineMirror;
use App\Models\MdOperatorMirror;
use App\Models\ProductionLog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class AutoExportDailyKpiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('md_operators_mirror');
        Schema::create('md_operators_mirror', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->string('department_code', 20)->default('403.1.1');
            $table->string('status', 20)->default('active');
            $table->integer('employment_seq')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('md_machines_mirror');
        Schema::create('md_machines_mirror', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('line_code')->nullable();
            $table->string('department_code', 20)->default('403.1.1');
            $table->string('status')->default('active');
            $table->string('runtime_status')->default('ONLINE');
            $table->timestamps();
        });

        Schema::dropIfExists('md_items_mirror');
        Schema::create('md_items_mirror', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->string('department_code', 20)->default('403.1.1');
            $table->integer('cycle_time_sec')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        Schema::dropIfExists('production_logs');
        Schema::create('production_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('production_claim_id')->nullable();
            $table->string('department_code', 20)->nullable();
            $table->date('production_date');
            $table->string('shift')->nullable();
            $table->string('operator_code');
            $table->string('machine_code')->nullable();
            $table->string('item_code');
            $table->string('heat_number', 50)->nullable();
            $table->string('traveler_number', 60)->nullable();
            $table->string('size', 20)->nullable();
            $table->string('customer', 50)->nullable();
            $table->string('line', 20)->nullable();
            $table->time('time_start');
            $table->time('time_end');
            $table->decimal('work_hours', 5, 2)->default(0);
            $table->integer('cycle_time_used_sec')->default(0);
            $table->integer('target_qty')->default(0);
            $table->integer('actual_qty')->default(0);
            $table->decimal('achievement_percent', 5, 2)->default(0);
            $table->string('remark', 100)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('daily_kpi_operator');
        Schema::create('daily_kpi_operator', function (Blueprint $table) {
            $table->id();
            $table->string('department_code')->nullable();
            $table->date('kpi_date');
            $table->string('operator_code');
            $table->decimal('total_work_hours', 6, 2);
            $table->integer('total_target_qty');
            $table->integer('total_actual_qty');
            $table->decimal('kpi_percent', 6, 2);
            $table->timestamps();
        });

        Schema::dropIfExists('daily_kpi_machine');
        Schema::create('daily_kpi_machine', function (Blueprint $table) {
            $table->id();
            $table->string('department_code')->nullable();
            $table->date('kpi_date');
            $table->string('machine_code');
            $table->decimal('total_work_hours', 6, 2);
            $table->integer('total_target_qty');
            $table->integer('total_actual_qty');
            $table->decimal('kpi_percent', 6, 2);
            $table->timestamps();
        });

        Schema::dropIfExists('downtime_logs');
        Schema::create('downtime_logs', function (Blueprint $table) {
            $table->id();
            $table->string('department_code', 20)->nullable();
            $table->date('downtime_date');
            $table->string('machine_code')->nullable();
            $table->string('operator_code')->nullable();
            $table->integer('duration_minutes')->default(0);
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('kpi_exports');
        Schema::create('kpi_exports', function (Blueprint $table) {
            $table->id();
            $table->date('export_date')->unique();
            $table->string('status', 30);
            $table->timestamps();
        });

        Schema::dropIfExists('audit_logs');
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('role')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('action');
            $table->string('model')->nullable();
            $table->json('details')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('process_targets');
        Schema::create('process_targets', function (Blueprint $table) {
            $table->id();
            $table->string('department_code', 50);
            $table->string('process_name');
            $table->integer('month');
            $table->integer('year');
            $table->integer('target_qty')->default(0);
            $table->timestamps();
        });
    }

    public function test_auto_export_daily_kpi_succeeds_without_argument_count_error_and_covers_all_operators(): void
    {
        Storage::fake('local');
        Excel::fake();

        MdOperatorMirror::create(['code' => 'OP-01', 'name' => 'Operator Satu', 'department_code' => '403.1.1', 'status' => 'active']);
        MdOperatorMirror::create(['code' => 'OP-02', 'name' => 'Operator Dua', 'department_code' => '403.1.1', 'status' => 'active']);
        MdMachineMirror::create(['code' => 'MC-01', 'name' => 'Mesin Satu', 'department_code' => '403.1.1', 'status' => 'active']);
        MdItemMirror::create(['code' => 'POTONG FL', 'name' => 'Potong Flange', 'department_code' => '403.1.1', 'status' => 'active']);

        $targetDate = '2026-12-29';
        $otherDate = '2026-12-28';

        ProductionLog::create([
            'department_code' => '403.1.1',
            'production_date' => $targetDate,
            'operator_code' => 'OP-01',
            'machine_code' => 'MC-01',
            'item_code' => 'POTONG FL',
            'time_start' => '07:00',
            'time_end' => '14:00',
            'work_hours' => 7,
            'target_qty' => 400,
            'actual_qty' => 420,
            'achievement_percent' => 105.0,
        ]);

        ProductionLog::create([
            'department_code' => '403.1.1',
            'production_date' => $targetDate,
            'operator_code' => 'OP-02',
            'machine_code' => 'MC-01',
            'item_code' => 'POTONG FL',
            'time_start' => '14:00',
            'time_end' => '21:00',
            'work_hours' => 7,
            'target_qty' => 400,
            'actual_qty' => 380,
            'achievement_percent' => 95.0,
        ]);

        // Log on another date must not leak into targetDate export
        ProductionLog::create([
            'department_code' => '403.1.1',
            'production_date' => $otherDate,
            'operator_code' => 'OP-01',
            'machine_code' => 'MC-01',
            'item_code' => 'POTONG FL',
            'time_start' => '07:00',
            'time_end' => '14:00',
            'work_hours' => 7,
            'target_qty' => 400,
            'actual_qty' => 400,
            'achievement_percent' => 100.0,
        ]);

        DailyKpiOperator::create([
            'department_code' => '403.1.1',
            'kpi_date' => $targetDate,
            'operator_code' => 'OP-01',
            'total_work_hours' => 7,
            'total_target_qty' => 400,
            'total_actual_qty' => 420,
            'kpi_percent' => 105,
        ]);

        $exitCode = Artisan::call('kpi:auto-export');
        $this->assertSame(0, $exitCode);

        Excel::assertStored("exports/{$targetDate}/kpi_operator_{$targetDate}.xlsx", function (OperatorKpiExport $export) use ($targetDate) {
            $rows = $export->collection();
            $operators = $rows->pluck('operator')->all();
            $dates = $rows->pluck('tanggal')->map(fn ($d) => substr((string) $d, 0, 10))->unique()->values()->all();

            return $rows->count() === 2
                && in_array('Operator Satu', $operators, true)
                && in_array('Operator Dua', $operators, true)
                && $dates === [$targetDate];
        });

        Excel::assertStored("exports/{$targetDate}/kpi_machine_{$targetDate}.xlsx");
        Excel::assertStored("exports/{$targetDate}/downtime_{$targetDate}.xlsx");

        $this->assertDatabaseHas('kpi_exports', [
            'export_date' => $targetDate,
            'status' => 'DONE',
        ]);

        // Re-running must skip already-exported date without error or duplicate
        $secondExitCode = Artisan::call('kpi:auto-export');
        $this->assertSame(0, $secondExitCode);
        $this->assertSame(1, \App\Models\KpiExport::where('export_date', $targetDate)->count());
    }
}
