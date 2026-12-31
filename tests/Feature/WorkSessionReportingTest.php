<?php

namespace Tests\Feature;

use App\Exports\OperatorKpiExport;
use App\Exports\Sheets\OperatorKpiKitirDetailsSheet;
use App\Exports\Sheets\OperatorKpiSessionSummarySheet;
use App\Models\ClaimAuditLog;
use App\Models\DailyKpiOperator;
use App\Models\MdHeatNumberMirror;
use App\Models\MdOperatorMirror;
use App\Models\OperatorWorkInterval;
use App\Models\ProcessTarget;
use App\Models\ProductionClaim;
use App\Models\ProductionLog;
use App\Models\User;
use App\Services\DailyKpiService;
use App\Services\Reporting\UnifiedProductionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class WorkSessionReportingTest extends TestCase
{
    private User $spvFitting;

    private User $adminFitting;

    private ProcessTarget $procGerinda;

    private ProcessTarget $procBubut;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.master' => config('database.connections.sqlite')]);
        $this->today = now()->format('Y-m-d');

        $this->createTestSchema();

        $this->spvFitting = User::create([
            'name' => 'SPV Fitting',
            'email' => 'spv.fitting@test.local',
            'password' => bcrypt('password'),
            'role' => 'spv',
            'department_code' => '403.2.1',
        ]);

        $this->adminFitting = User::create([
            'name' => 'Admin Fitting',
            'email' => 'admin.fitting@test.local',
            'password' => bcrypt('password'),
            'role' => 'admin_dept',
            'department_code' => '403.2.1',
        ]);

        MdOperatorMirror::create([
            'code' => 'heru',
            'name' => 'HERU',
            'department_code' => '403.2.1',
            'status' => 'active',
            'employment_seq' => 1,
        ]);

        MdOperatorMirror::create([
            'code' => 'ozi',
            'name' => 'OZI',
            'department_code' => '403.2.1',
            'status' => 'active',
            'employment_seq' => 2,
        ]);

        // 546 pcs / 7h = 78 pcs/h -> 4h = 312 pcs target
        $this->procGerinda = ProcessTarget::create([
            'department_code' => '403.2.1',
            'process_name' => 'Gerinda',
            'month' => (int) date('n'),
            'year' => (int) date('Y'),
            'target_qty' => 546,
        ]);

        $this->procBubut = ProcessTarget::create([
            'department_code' => '403.2.1',
            'process_name' => 'Bubut',
            'month' => (int) date('n'),
            'year' => (int) date('Y'),
            'target_qty' => 700, // 100 pcs/h
        ]);

        MdHeatNumberMirror::create([
            'traveler_number' => 'PFKTR-001',
            'heat_number' => 'H001',
            'item_code' => 'PF-01',
            'item_name' => 'FITTING A',
            'cor_qty' => 100,
            'status' => 'active',
        ]);

        MdHeatNumberMirror::create([
            'traveler_number' => 'PFKTR-002',
            'heat_number' => 'H002',
            'item_code' => 'PF-02',
            'item_name' => 'FITTING B',
            'cor_qty' => 150,
            'status' => 'active',
        ]);

        MdHeatNumberMirror::create([
            'traveler_number' => 'PFKTR-003',
            'heat_number' => 'H003',
            'item_code' => 'PF-03',
            'item_name' => 'FITTING C',
            'cor_qty' => 80,
            'status' => 'active',
        ]);

        MdHeatNumberMirror::create([
            'traveler_number' => 'PFKTR-004',
            'heat_number' => 'H004',
            'item_code' => 'PF-04',
            'item_name' => 'FITTING D',
            'cor_qty' => 100,
            'status' => 'active',
        ]);
    }

    private function createTestSchema(): void
    {
        foreach ([
            'audit_logs',
            'claim_audit_logs',
            'daily_kpi_operator',
            'daily_kpi_machine',
            'downtime_logs',
            'production_logs',
            'production_claims',
            'operator_work_session_items',
            'operator_work_intervals',
            'operator_work_sessions',
            'daily_locks',
            'process_targets',
            'md_heat_numbers_mirror',
            'md_items_mirror',
            'md_machines_mirror',
            'md_operators_mirror',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::connection('master')->dropIfExists('users');
        Schema::connection('master')->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('spv');
            $table->string('department_code', 20)->nullable();
            $table->json('allowed_apps')->nullable();
            $table->json('additional_department_codes')->nullable();
            $table->timestamps();
        });

        Schema::create('md_operators_mirror', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('department_code')->nullable();
            $table->string('status')->default('active');
            $table->integer('employment_seq')->default(0);
            $table->timestamps();
        });

        Schema::create('md_machines_mirror', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('department_code')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('md_items_mirror', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('department_code')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('md_heat_numbers_mirror', function (Blueprint $table) {
            $table->id();
            $table->string('traveler_number')->unique();
            $table->string('heat_number');
            $table->string('kode_produksi')->nullable();
            $table->date('heat_date')->nullable();
            $table->string('item_code')->nullable();
            $table->string('item_name')->nullable();
            $table->string('size')->nullable();
            $table->string('customer')->nullable();
            $table->string('line')->nullable();
            $table->integer('cor_qty')->default(0);
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('process_targets', function (Blueprint $table) {
            $table->id();
            $table->string('department_code', 20);
            $table->string('process_name');
            $table->integer('month');
            $table->integer('year');
            $table->integer('target_qty')->default(0);
            $table->timestamps();
        });

        Schema::create('daily_locks', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->boolean('is_locked')->default(false);
            $table->unsignedBigInteger('unlocked_by')->nullable();
            $table->timestamps();
        });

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
        });

        Schema::create('claim_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('production_claim_id');
            $table->string('action', 30);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 100)->nullable();
            $table->string('reason', 255)->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('production_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('production_claim_id')->nullable()->unique();
            $table->string('department_code', 20)->nullable();
            $table->date('production_date');
            $table->string('shift')->nullable();
            $table->string('operator_code');
            $table->string('machine_code')->nullable();
            $table->string('item_code');
            $table->string('heat_number')->nullable();
            $table->string('traveler_number', 50)->nullable()->index();
            $table->string('size')->nullable();
            $table->string('customer')->nullable();
            $table->string('line')->nullable();
            $table->time('time_start');
            $table->time('time_end');
            $table->decimal('work_hours', 5, 2)->default(0);
            $table->integer('cycle_time_used_sec')->default(0);
            $table->integer('target_qty')->default(0);
            $table->integer('actual_qty')->default(0);
            $table->decimal('achievement_percent', 8, 2)->default(0);
            $table->string('remark', 50)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('daily_kpi_operator', function (Blueprint $table) {
            $table->id();
            $table->string('department_code')->nullable();
            $table->date('kpi_date');
            $table->string('operator_code');
            $table->decimal('total_work_hours', 6, 2);
            $table->integer('total_target_qty');
            $table->integer('total_actual_qty');
            $table->decimal('kpi_percent', 8, 2);
            $table->timestamps();
        });

        Schema::create('daily_kpi_machine', function (Blueprint $table) {
            $table->id();
            $table->string('department_code')->nullable();
            $table->date('kpi_date');
            $table->string('machine_code');
            $table->decimal('total_work_hours', 6, 2);
            $table->integer('total_target_qty');
            $table->integer('total_actual_qty');
            $table->decimal('kpi_percent', 8, 2);
            $table->timestamps();
        });

        Schema::create('downtime_logs', function (Blueprint $table) {
            $table->id();
            $table->string('department_code')->nullable();
            $table->date('downtime_date');
            $table->string('machine_code');
            $table->string('operator_code')->nullable();
            $table->time('time_start');
            $table->time('time_end');
            $table->integer('duration_minutes');
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('role')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('action');
            $table->string('model');
            $table->json('details')->nullable();
            $table->timestamps();
        });

        $migration = require base_path('database/migrations/2026_12_31_000001_create_operator_work_sessions_tables.php');
        $migration->up();
    }

    private function submitSession(string $operatorCode, ProcessTarget $process, array $intervals, array $items): int
    {
        $sessionId = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => $operatorCode,
            'process_id' => $process->id,
        ])->assertStatus(201)->json('session.id');

        foreach ($intervals as [$start, $end]) {
            $this->postJson("/production/work-sessions/{$sessionId}/intervals", [
                'time_start' => $start,
                'time_end' => $end,
            ])->assertStatus(201);
        }

        foreach ($items as $itemData) {
            $addRes = $this->postJson("/production/work-sessions/{$sessionId}/items", [
                'traveler_number' => $itemData['traveler_number'],
            ])->assertStatus(201);

            $itemId = $addRes->json('item.id');

            $this->patchJson("/production/work-sessions/{$sessionId}/items/{$itemId}", [
                'actual_ok_qty' => $itemData['actual_ok_qty'],
                'reject_qty' => $itemData['reject_qty'] ?? 0,
                'reject_reason' => ($itemData['reject_qty'] ?? 0) > 0 ? 'Defect' : null,
            ])->assertStatus(200);
        }

        $this->postJson("/production/work-sessions/{$sessionId}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(201);

        return $sessionId;
    }

    public function test_1_to_10_kpi_aggregation_legacy_plus_work_session_without_double_counting(): void
    {
        $this->actingAs($this->spvFitting);

        // Exact scenario from Phase 2D spec:
        // PFKTR-001: Ref 100, OK 100, Reject 0
        // PFKTR-002: Ref 150, OK 120, Reject 5
        // PFKTR-003: Ref 80, OK 80, Reject 0
        // Total OK = 300, Reject = 5; 2 intervals (07:00-10:00 + 14:00-15:00 = 4h) => Target 312 => 96.15%
        $sessionId = $this->submitSession('heru', $this->procGerinda, [
            ['07:00', '10:00'],
            ['14:00', '15:00'],
        ], [
            ['traveler_number' => 'PFKTR-001', 'actual_ok_qty' => 100, 'reject_qty' => 0],
            ['traveler_number' => 'PFKTR-002', 'actual_ok_qty' => 120, 'reject_qty' => 5],
            ['traveler_number' => 'PFKTR-003', 'actual_ok_qty' => 80, 'reject_qty' => 0],
        ]);

        // Verify DailyKpiOperator
        $heruKpi = DailyKpiOperator::withoutGlobalScopes()
            ->where('kpi_date', $this->today)
            ->where('operator_code', 'HERU')
            ->first();

        $this->assertNotNull($heruKpi);
        $this->assertEquals(4.0, (float) $heruKpi->total_work_hours);
        $this->assertSame(312, (int) $heruKpi->total_target_qty);
        $this->assertSame(300, (int) $heruKpi->total_actual_qty);
        $this->assertEquals(96.15, (float) $heruKpi->kpi_percent);

        // Verify UnifiedProductionService agrees 100% (no double counting of ProductionLog projection)
        $unified = app(UnifiedProductionService::class);
        $summary = $unified->getComparisonSummary($this->today, $this->today, '403.2.1', 'heru');
        $opRow = collect($summary['operator_daily'])->firstWhere('operator_code', 'HERU');
        $this->assertNotNull($opRow);
        $this->assertEquals(4.0, $opRow['total_work_hours']);
        $this->assertSame(312, $opRow['total_target_qty']);
        $this->assertSame(300, $opRow['total_actual_qty']);
        $this->assertSame(5, $opRow['total_reject_qty']);
        $this->assertEquals(96.15, $opRow['kpi_percent']);

        // Legacy log for another operator OZI (10:00-12:00 = 2h, target 200, actual 180) remains isolated
        ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'production_date' => $this->today,
            'operator_code' => 'ozi',
            'machine_code' => 'MC-01',
            'item_code' => 'Bubut',
            'time_start' => '10:00',
            'time_end' => '12:00',
            'work_hours' => 2.0,
            'target_qty' => 200,
            'actual_qty' => 180,
            'achievement_percent' => 90.0,
        ]);

        // Also second session for OZI on different process (Gerinda 13:00-14:00 = 1h, target 78, OK 78)
        $this->submitSession('ozi', $this->procGerinda, [['13:00', '14:00']], [
            ['traveler_number' => 'PFKTR-004', 'actual_ok_qty' => 78, 'reject_qty' => 0],
        ]);

        DailyKpiService::generateOperatorDaily($this->today);
        $oziKpi = DailyKpiOperator::withoutGlobalScopes()
            ->where('kpi_date', $this->today)
            ->where('operator_code', 'OZI')
            ->first();

        $this->assertEquals(3.0, (float) $oziKpi->total_work_hours);
        $this->assertSame(278, (int) $oziKpi->total_target_qty);
        $this->assertSame(258, (int) $oziKpi->total_actual_qty);
        $this->assertEquals(92.81, (float) $oziKpi->kpi_percent);
    }

    public function test_11_to_17_correction_cancellation_and_administrative_cancel_session(): void
    {
        $this->actingAs($this->spvFitting);

        $sessionId = $this->submitSession('heru', $this->procGerinda, [
            ['07:00', '10:00'],
            ['14:00', '15:00'],
        ], [
            ['traveler_number' => 'PFKTR-001', 'actual_ok_qty' => 100, 'reject_qty' => 0],
            ['traveler_number' => 'PFKTR-002', 'actual_ok_qty' => 120, 'reject_qty' => 5],
            ['traveler_number' => 'PFKTR-003', 'actual_ok_qty' => 80, 'reject_qty' => 0],
        ]);

        $claims = ProductionClaim::withoutGlobalScopes()->where('work_session_id', $sessionId)->orderBy('id')->get();

        // 11 & 12: Correct PFKTR-002 from OK=120,Reject=5 to OK=130,Reject=2 -> total OK=310, Reject=2
        $this->putJson("/production/claims/{$claims[1]->id}/correct", [
            'actual_ok_qty' => 130,
            'reject_qty' => 2,
            'reject_reason' => 'Recount',
            'correction_reason' => 'Koreksi hasil hitung',
        ])->assertStatus(200);

        $kpi = DailyKpiOperator::withoutGlobalScopes()->where('kpi_date', $this->today)->where('operator_code', 'HERU')->first();
        $this->assertSame(310, (int) $kpi->total_actual_qty);
        $this->assertEquals(99.36, (float) $kpi->kpi_percent);

        $unified = app(UnifiedProductionService::class);
        $summary = $unified->getComparisonSummary($this->today, $this->today, '403.2.1', 'heru');
        $this->assertSame(2, $summary['operator_daily'][0]['total_reject_qty']);

        // 13 & 14: Cancel PFKTR-001 (submitted) -> total OK=210 (130+80), Reject=2; intervals remain 4.0h & target 312
        $this->postJson("/production/claims/{$claims[0]->id}/cancel", [
            'cancel_reason' => 'Salah input',
        ])->assertStatus(200);

        $kpiAfterCancel1 = DailyKpiOperator::withoutGlobalScopes()->where('kpi_date', $this->today)->where('operator_code', 'HERU')->first();
        $this->assertSame(210, (int) $kpiAfterCancel1->total_actual_qty);
        $this->assertSame(312, (int) $kpiAfterCancel1->total_target_qty);
        $this->assertSame(2, OperatorWorkInterval::where('work_session_id', $sessionId)->count());

        // 15: Cancel remaining submitted claim PFKTR-003 -> only PFKTR-002 (130) remains, intervals still preserved
        $this->postJson("/production/claims/{$claims[2]->id}/cancel", ['cancel_reason' => 'Batal 3'])->assertStatus(200);

        $kpiAfterCancel2 = DailyKpiOperator::withoutGlobalScopes()->where('kpi_date', $this->today)->where('operator_code', 'HERU')->first();
        $this->assertSame(130, (int) $kpiAfterCancel2->total_actual_qty);
        $this->assertSame(312, (int) $kpiAfterCancel2->total_target_qty);
        $this->assertSame(2, OperatorWorkInterval::where('work_session_id', $sessionId)->count());

        // 16 & 17: Administrative cancelSession on a new SUBMITTED session
        $session2Id = $this->submitSession('ozi', $this->procBubut, [['07:00', '10:00']], [
            ['traveler_number' => 'PFKTR-001', 'actual_ok_qty' => 100, 'reject_qty' => 0],
        ]);

        // SPV non-admin cannot admin-cancel
        $this->postJson("/production/work-sessions/{$session2Id}/admin-cancel", [
            'cancel_reason' => 'Batal admin',
        ])->assertStatus(403);

        // Admin dept CAN admin-cancel
        $this->actingAs($this->adminFitting);
        $this->postJson("/production/work-sessions/{$session2Id}/admin-cancel", [
            'cancel_reason' => 'Kesalahan input jadwal shift',
        ])->assertStatus(200)
            ->assertJson(['session' => ['status' => 'CANCELLED']]);

        // Intervals & claims & audit logs preserved; ProductionLog projections removed; KPI recomputed
        $this->assertSame(1, OperatorWorkInterval::where('work_session_id', $session2Id)->count());
        $this->assertSame('cancelled', ProductionClaim::withoutGlobalScopes()->where('work_session_id', $session2Id)->first()->status);
        $this->assertGreaterThanOrEqual(2, ClaimAuditLog::count());
        $this->assertSame(0, ProductionLog::withoutGlobalScopes()->where('work_session_id', $session2Id)->count());
        $this->assertNull(DailyKpiOperator::withoutGlobalScopes()->where('kpi_date', $this->today)->where('operator_code', 'OZI')->first());
    }

    public function test_18_to_21_daily_report_pdf_and_two_sheet_excel_export(): void
    {
        $this->actingAs($this->spvFitting);

        $sessionId = $this->submitSession('heru', $this->procGerinda, [
            ['07:00', '10:00'],
            ['14:00', '15:00'],
        ], [
            ['traveler_number' => 'PFKTR-001', 'actual_ok_qty' => 100, 'reject_qty' => 0],
            ['traveler_number' => 'PFKTR-002', 'actual_ok_qty' => 120, 'reject_qty' => 5],
            ['traveler_number' => 'PFKTR-003', 'actual_ok_qty' => 80, 'reject_qty' => 0],
        ]);

        // 18: Daily Report Show renders nullable-time session claims cleanly
        $this->get("/daily-report/operator/show/{$this->today}")
            ->assertStatus(200)
            ->assertSee('PFKTR-001')
            ->assertSee('300')
            ->assertSee('96.15%');

        // 19: PDF Report renders without error
        $pdfRes = $this->get("/daily-report/operator/pdf/{$this->today}");
        $pdfRes->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('content-type'));

        // 20 & 21: Export produces 2 sheets (Session Summary & Kitir Details) + real XLSX inspection
        $export = new OperatorKpiExport($this->today, $this->today, 'heru');
        $sheets = $export->sheets();
        $this->assertCount(2, $sheets);
        $this->assertInstanceOf(OperatorKpiSessionSummarySheet::class, $sheets[0]);
        $this->assertInstanceOf(OperatorKpiKitirDetailsSheet::class, $sheets[1]);

        $binary = Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);
        $tmpPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kpi_phase2d_test_'.Str::random(6).'.xlsx';
        file_put_contents($tmpPath, $binary);

        $spreadsheet = IOFactory::load($tmpPath);
        $this->assertSame(['Session Summary', 'Kitir Details'], $spreadsheet->getSheetNames());

        $summarySheet = $spreadsheet->getSheetByName('Session Summary');
        $this->assertSame('HERU', $summarySheet->getCell('C2')->getValue());
        $this->assertEquals(4.0, (float) $summarySheet->getCell('G2')->getValue());
        $this->assertSame(312, (int) $summarySheet->getCell('H2')->getValue());
        $this->assertSame(300, (int) $summarySheet->getCell('I2')->getValue());
        $this->assertSame(5, (int) $summarySheet->getCell('J2')->getValue());
        $this->assertSame('96.15%', $summarySheet->getCell('K2')->getValue());

        $detailsSheet = $spreadsheet->getSheetByName('Kitir Details');
        $this->assertSame('PFKTR-001', $detailsSheet->getCell('E2')->getValue());
        $this->assertSame('PFKTR-002', $detailsSheet->getCell('E3')->getValue());
        $this->assertSame('PFKTR-003', $detailsSheet->getCell('E4')->getValue());
        $this->assertSame(120, (int) $detailsSheet->getCell('J3')->getValue());
        $this->assertSame(5, (int) $detailsSheet->getCell('K3')->getValue());
        $this->assertSame($sessionId, (int) $detailsSheet->getCell('O2')->getValue());

        @unlink($tmpPath);
    }
}
