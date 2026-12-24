<?php

namespace Tests\Feature;

use App\Models\DailyKpiMachine;
use App\Models\MdItemMirror;
use App\Models\MdOperatorMirror;
use App\Models\ProcessTarget;
use App\Models\ProductionClaim;
use App\Models\ProductionLog;
use App\Models\User;
use App\Services\Reporting\UnifiedProductionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UnifiedProductionServiceTest extends TestCase
{
    protected UnifiedProductionService $service;
    protected User $mrUser;
    protected User $adminDeptUser;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.master' => config('database.connections.sqlite')]);

        $this->createTestingSchema();
        $this->seedBaseline();

        $this->service = app(UnifiedProductionService::class);
    }

    protected function createTestingSchema(): void
    {
        Schema::connection('master')->dropIfExists('users');
        Schema::connection('master')->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('admin');
            $table->string('department_code')->nullable();
            $table->string('tim')->nullable();
            $table->text('additional_department_codes')->nullable();
            $table->timestamps();
        });

        Schema::connection('master')->dropIfExists('md_departments');
        Schema::connection('master')->create('md_departments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        DB::connection('master')->table('md_departments')->insert([
            ['code' => '403.1.1', 'name' => 'Netto Flange', 'status' => 'active'],
            ['code' => '403.2.1', 'name' => 'Netto Fitting', 'status' => 'active'],
        ]);

        Schema::dropIfExists('md_operators_mirror');
        Schema::create('md_operators_mirror', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->string('department_code', 20)->default('403.2.1');
            $table->string('status', 20)->default('active');
            $table->integer('employment_seq')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('md_items_mirror');
        Schema::create('md_items_mirror', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->string('department_code', 20)->default('403.2.1');
            $table->integer('cycle_time_sec')->default(0);
            $table->string('status', 20)->default('active');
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

        Schema::dropIfExists('production_logs');
        Schema::create('production_logs', function (Blueprint $table) {
            $table->id();
            $table->string('department_code', 20)->nullable()->index();
            $table->date('production_date');
            $table->string('shift')->nullable();
            $table->string('operator_code');
            $table->string('machine_code');
            $table->string('item_code');
            $table->string('heat_number', 50)->nullable();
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
            $table->string('remark', 50)->nullable();
            $table->text('note')->nullable();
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

        $mClaims = require database_path('migrations/2026_12_23_000002_create_production_claims_table.php');
        $mClaims->down();
        $mClaims->up();
    }

    protected function seedBaseline(): void
    {
        $this->mrUser = User::create([
            'name' => 'MR User',
            'email' => 'mr@peroniks.com',
            'password' => bcrypt('secret'),
            'role' => 'mr',
            'department_code' => null,
        ]);

        $this->adminDeptUser = User::create([
            'name' => 'Admin Dept',
            'email' => 'admindept@peroniks.com',
            'password' => bcrypt('secret'),
            'role' => 'admin_dept',
            'department_code' => '403.2.1',
        ]);

        MdOperatorMirror::create(['code' => 'OP-A', 'name' => 'Operator A', 'department_code' => '403.2.1', 'status' => 'active']);
        MdOperatorMirror::create(['code' => 'OP-B', 'name' => 'Operator B', 'department_code' => '403.2.1', 'status' => 'active']);
        MdOperatorMirror::create(['code' => 'OP-C', 'name' => 'Operator C', 'department_code' => '403.1.1', 'status' => 'active']);
    }

    public function test_final_design_review_manual_calculation_matches_unified_service_exactly(): void
    {
        $ptPotong = ProcessTarget::create([
            'department_code' => '403.2.1',
            'process_name' => 'POTONG PF',
            'month' => 12,
            'year' => 2026,
            'target_qty' => 700,
        ]);

        $ptBlasting = ProcessTarget::create([
            'department_code' => '403.1.1',
            'process_name' => 'BLASTING FL',
            'month' => 12,
            'year' => 2026,
            'target_qty' => 1400,
        ]);

        // 1. Legacy production_logs: 403.2.1, OP-A, POTONG PF, 3.5h -> target 350, actual 315 (90%)
        ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'production_date' => '2026-12-24',
            'shift' => '1',
            'operator_code' => 'op-a',
            'machine_code' => 'ntm-01',
            'item_code' => 'potong pf',
            'time_start' => '07:00',
            'time_end' => '10:30',
            'work_hours' => 3.50,
            'cycle_time_used_sec' => 0,
            'target_qty' => 350,
            'actual_qty' => 315,
            'achievement_percent' => 90.00,
        ]);

        // 2. Claim submitted: 403.2.1, OP-A, POTONG PF, 3.5h -> target 350, actual_ok 385, reject 5 (reject does not reduce actual_qty)
        ProductionClaim::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'traveler_number' => 'PFKTR-20261224-0001',
            'heat_number' => 'HN-1',
            'production_date' => '2026-12-24',
            'process_target_id' => $ptPotong->id,
            'process_name' => 'POTONG PF',
            'operator_code' => 'op-a',
            'time_start' => '11:00',
            'time_end' => '14:30',
            'work_hours' => 3.50,
            'reference_qty' => 400,
            'actual_ok_qty' => 385,
            'reject_qty' => 5,
            'status' => 'submitted',
            'idempotency_key' => 'u-key-1',
        ]);

        // 3. Claim corrected: 403.2.1, OP-B, POTONG PF, 7h -> target 700, actual_ok 630
        ProductionClaim::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'traveler_number' => 'PFKTR-20261224-0002',
            'heat_number' => 'HN-2',
            'production_date' => '2026-12-24',
            'process_target_id' => $ptPotong->id,
            'process_name' => 'POTONG PF',
            'operator_code' => 'op-b',
            'time_start' => '07:00',
            'time_end' => '14:00',
            'work_hours' => 7.00,
            'reference_qty' => 700,
            'actual_ok_qty' => 630,
            'reject_qty' => 0,
            'status' => 'corrected',
            'idempotency_key' => 'u-key-2',
        ]);

        // 4. Claim cancelled: MUST BE EXCLUDED
        ProductionClaim::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'traveler_number' => 'PFKTR-20261224-0003',
            'heat_number' => 'HN-3',
            'production_date' => '2026-12-24',
            'process_target_id' => $ptPotong->id,
            'process_name' => 'POTONG PF',
            'operator_code' => 'op-b',
            'time_start' => '14:00',
            'time_end' => '15:00',
            'work_hours' => 1.00,
            'reference_qty' => 100,
            'actual_ok_qty' => 999,
            'reject_qty' => 50,
            'status' => 'cancelled',
            'idempotency_key' => 'u-key-3',
        ]);

        // 5. Claim submitted (Dept 403.1.1): OP-C, BLASTING FL, 3.5h -> target 700, actual_ok 700
        ProductionClaim::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'traveler_number' => 'KTR-20261224-0001',
            'heat_number' => 'HN-4',
            'production_date' => '2026-12-24',
            'process_target_id' => $ptBlasting->id,
            'process_name' => 'BLASTING FL',
            'operator_code' => 'op-c',
            'time_start' => '07:00',
            'time_end' => '10:30',
            'work_hours' => 3.50,
            'reference_qty' => 700,
            'actual_ok_qty' => 700,
            'reject_qty' => 0,
            'status' => 'submitted',
            'idempotency_key' => 'u-key-4',
        ]);

        // Verify activities count (1 legacy + 3 active claims; cancelled excluded)
        $activities = $this->service->getUnifiedActivities('2026-12-24', '2026-12-24');
        $this->assertCount(4, $activities);

        // Claims must have machine_code === null and DailyKpiMachine untouched
        $claimActivities = $activities->where('source', 'claim');
        $this->assertTrue($claimActivities->every(fn ($r) => $r['machine_code'] === null));
        $this->assertSame(0, DailyKpiMachine::count());

        // Verify Daily Operator KPI matches manual calculation
        $dailyKpi = $this->service->getDailyOperatorKpi('2026-12-24', '2026-12-24');
        $this->assertCount(3, $dailyKpi);

        $opA = $dailyKpi->firstWhere('operator_code', 'OP-A');
        $this->assertSame('403.2.1', $opA['department_code']);
        $this->assertEquals(7.00, $opA['total_work_hours']);
        $this->assertSame(700, $opA['total_target_qty']);
        $this->assertSame(700, $opA['total_actual_qty']);
        $this->assertSame(5, $opA['total_reject_qty']);
        $this->assertEquals(100.00, $opA['kpi_percent']);

        $opB = $dailyKpi->firstWhere('operator_code', 'OP-B');
        $this->assertSame('403.2.1', $opB['department_code']);
        $this->assertEquals(7.00, $opB['total_work_hours']);
        $this->assertSame(700, $opB['total_target_qty']);
        $this->assertSame(630, $opB['total_actual_qty']);
        $this->assertEquals(90.00, $opB['kpi_percent']);

        $opC = $dailyKpi->firstWhere('operator_code', 'OP-C');
        $this->assertSame('403.1.1', $opC['department_code']);
        $this->assertEquals(3.50, $opC['total_work_hours']);
        $this->assertSame(700, $opC['total_target_qty']);
        $this->assertSame(700, $opC['total_actual_qty']);
        $this->assertEquals(100.00, $opC['kpi_percent']);
    }

    public function test_edge_cases_zero_target_missing_target_period_mismatch_cross_day_and_department_isolation(): void
    {
        // Different period targets: Nov = 500, Dec = 700
        $novTarget = ProcessTarget::create([
            'department_code' => '403.2.1',
            'process_name' => 'POTONG PF',
            'month' => 11,
            'year' => 2026,
            'target_qty' => 500,
        ]);
        ProcessTarget::create([
            'department_code' => '403.2.1',
            'process_name' => 'POTONG PF',
            'month' => 12,
            'year' => 2026,
            'target_qty' => 700,
        ]);
        // Zero target
        $zeroTarget = ProcessTarget::create([
            'department_code' => '403.2.1',
            'process_name' => 'GERINDA FLAP PF',
            'month' => 12,
            'year' => 2026,
            'target_qty' => 0,
        ]);
        // Dept 403.1.1 target
        $flangeTarget = ProcessTarget::create([
            'department_code' => '403.1.1',
            'process_name' => 'BLASTING FL',
            'month' => 12,
            'year' => 2026,
            'target_qty' => 700,
        ]);

        // 1. Cross-day shift (23:00 - 07:00 = 8h = 28800s) with mismatched process_target_id (Nov) on Dec date
        // Must fallback to Dec target (700) -> floor(700/25200 * 28800) = 800
        ProductionClaim::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'traveler_number' => 'PFKTR-EDGE-1',
            'heat_number' => 'HN-E1',
            'production_date' => '2026-12-24',
            'process_target_id' => $novTarget->id,
            'process_name' => 'POTONG PF',
            'operator_code' => 'op-shared',
            'time_start' => '23:00',
            'time_end' => '07:00',
            'work_hours' => 8.00,
            'reference_qty' => 800,
            'actual_ok_qty' => 800,
            'reject_qty' => 0,
            'status' => 'submitted',
            'idempotency_key' => 'edge-1',
        ]);

        // 2. Zero target_qty -> achievement = 0
        ProductionClaim::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'traveler_number' => 'PFKTR-EDGE-2',
            'heat_number' => 'HN-E2',
            'production_date' => '2026-12-24',
            'process_target_id' => $zeroTarget->id,
            'process_name' => 'GERINDA FLAP PF',
            'operator_code' => 'op-zero',
            'time_start' => '07:00',
            'time_end' => '10:00',
            'work_hours' => 3.00,
            'reference_qty' => 50,
            'actual_ok_qty' => 40,
            'reject_qty' => 0,
            'status' => 'submitted',
            'idempotency_key' => 'edge-2',
        ]);

        // 3. Missing ProcessTarget -> target = 0, achievement = 0
        ProductionClaim::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'traveler_number' => 'PFKTR-EDGE-3',
            'heat_number' => 'HN-E3',
            'production_date' => '2026-12-24',
            'process_target_id' => 999999,
            'process_name' => 'PROSES TIDAK ADA',
            'operator_code' => 'op-missing',
            'time_start' => '07:00',
            'time_end' => '10:00',
            'work_hours' => 3.00,
            'reference_qty' => 50,
            'actual_ok_qty' => 25,
            'reject_qty' => 0,
            'status' => 'submitted',
            'idempotency_key' => 'edge-3',
        ]);

        // 4. Same operator_code 'op-shared' in DIFFERENT department (403.1.1) -> MUST NOT merge with 403.2.1
        ProductionClaim::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'traveler_number' => 'KTR-EDGE-4',
            'heat_number' => 'HN-E4',
            'production_date' => '2026-12-24',
            'process_target_id' => $flangeTarget->id,
            'process_name' => 'BLASTING FL',
            'operator_code' => 'op-shared',
            'time_start' => '07:00',
            'time_end' => '14:00',
            'work_hours' => 7.00,
            'reference_qty' => 500,
            'actual_ok_qty' => 350,
            'reject_qty' => 0,
            'status' => 'submitted',
            'idempotency_key' => 'edge-4',
        ]);

        $activities = $this->service->getUnifiedActivities('2026-12-24', '2026-12-24');

        $edge1 = $activities->firstWhere('traveler_number', 'PFKTR-EDGE-1');
        $this->assertEquals(8.00, $edge1['work_hours']);
        $this->assertSame(800, $edge1['target_qty']);
        $this->assertEquals(100.00, $edge1['achievement_percent']);

        $edge2 = $activities->firstWhere('traveler_number', 'PFKTR-EDGE-2');
        $this->assertSame(0, $edge2['target_qty']);
        $this->assertEquals(0.0, $edge2['achievement_percent']);

        $edge3 = $activities->firstWhere('traveler_number', 'PFKTR-EDGE-3');
        $this->assertSame(0, $edge3['target_qty']);
        $this->assertEquals(0.0, $edge3['achievement_percent']);

        // Verify OP-SHARED is isolated per department in daily KPI
        $daily = $this->service->getDailyOperatorKpi('2026-12-24', '2026-12-24');
        $sharedFitting = $daily->first(fn ($r) => $r['operator_code'] === 'OP-SHARED' && $r['department_code'] === '403.2.1');
        $sharedFlange = $daily->first(fn ($r) => $r['operator_code'] === 'OP-SHARED' && $r['department_code'] === '403.1.1');

        $this->assertNotNull($sharedFitting);
        $this->assertNotNull($sharedFlange);
        $this->assertSame(800, $sharedFitting['total_actual_qty']);
        $this->assertSame(350, $sharedFlange['total_actual_qty']);
    }

    public function test_comparison_endpoint_requires_authorized_oversight_role_and_returns_deltas(): void
    {
        $pt = ProcessTarget::create([
            'department_code' => '403.2.1',
            'process_name' => 'POTONG PF',
            'month' => 12,
            'year' => 2026,
            'target_qty' => 700,
        ]);

        ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'production_date' => '2026-12-24',
            'shift' => '1',
            'operator_code' => 'op-a',
            'machine_code' => 'ntm-01',
            'item_code' => 'potong pf',
            'time_start' => '07:00',
            'time_end' => '10:30',
            'work_hours' => 3.50,
            'cycle_time_used_sec' => 0,
            'target_qty' => 350,
            'actual_qty' => 315,
            'achievement_percent' => 90.00,
        ]);

        ProductionClaim::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'traveler_number' => 'PFKTR-COMP-1',
            'heat_number' => 'HN-C1',
            'production_date' => '2026-12-24',
            'process_target_id' => $pt->id,
            'process_name' => 'POTONG PF',
            'operator_code' => 'op-a',
            'time_start' => '11:00',
            'time_end' => '14:30',
            'work_hours' => 3.50,
            'reference_qty' => 400,
            'actual_ok_qty' => 385,
            'reject_qty' => 0,
            'status' => 'submitted',
            'idempotency_key' => 'comp-1',
        ]);

        // admin_dept is rejected (403)
        $this->actingAs($this->adminDeptUser)
            ->getJson(route('api.reporting.unified_comparison', ['start_date' => '2026-12-24', 'end_date' => '2026-12-24']))
            ->assertStatus(403);

        // MR is allowed (200) and gets accurate deltas
        $res = $this->actingAs($this->mrUser)
            ->withSession(['selected_department_code' => '403.2.1'])
            ->getJson(route('api.reporting.unified_comparison', ['start_date' => '2026-12-24', 'end_date' => '2026-12-24']));

        $res->assertStatus(200)
            ->assertJsonPath('totals.legacy_actual_qty', 315)
            ->assertJsonPath('totals.claim_actual_qty', 385)
            ->assertJsonPath('totals.unified_actual_qty', 700)
            ->assertJsonPath('operator_daily.0.delta_actual_qty', 385);
    }

    public function test_low_optimizations_single_query_pass_and_process_name_target_validation(): void
    {
        $ptPotong = ProcessTarget::create([
            'department_code' => '403.2.1',
            'process_name' => 'POTONG PF',
            'month' => 12,
            'year' => 2026,
            'target_qty' => 700,
        ]);

        // Another process_target in the SAME dept and period, but DIFFERENT process_name
        $ptWrongName = ProcessTarget::create([
            'department_code' => '403.2.1',
            'process_name' => 'GERINDA HALUS PF',
            'month' => 12,
            'year' => 2026,
            'target_qty' => 1400,
        ]);

        ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'production_date' => '2026-12-24',
            'shift' => '1',
            'operator_code' => 'op-a',
            'machine_code' => 'ntm-01',
            'item_code' => 'potong pf',
            'time_start' => '07:00',
            'time_end' => '10:30',
            'work_hours' => 3.50,
            'cycle_time_used_sec' => 0,
            'target_qty' => 350,
            'actual_qty' => 315,
            'achievement_percent' => 90.00,
        ]);

        // Claim with mismatched process_target_id (points to GERINDA HALUS PF 1400, but claim process_name is POTONG PF 700)
        // Must reject mismatched process_target_id and fallback to POTONG PF (700) -> 3.5h = 350 target!
        ProductionClaim::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'traveler_number' => 'PFKTR-OPT-1',
            'heat_number' => 'HN-OPT-1',
            'production_date' => '2026-12-24',
            'process_target_id' => $ptWrongName->id,
            'process_name' => 'POTONG PF',
            'operator_code' => 'op-a',
            'time_start' => '11:00',
            'time_end' => '14:30',
            'work_hours' => 3.50,
            'reference_qty' => 400,
            'actual_ok_qty' => 350,
            'reject_qty' => 0,
            'status' => 'submitted',
            'idempotency_key' => 'opt-1',
        ]);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $summary = $this->service->getComparisonSummary('2026-12-24', '2026-12-24');

        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        // Single query pass: production_logs queried once, production_claims queried once
        $logQueries = $queries->filter(fn ($q) => str_contains($q, 'from "production_logs"'))->count();
        $claimQueries = $queries->filter(fn ($q) => str_contains($q, 'from "production_claims"'))->count();
        $this->assertSame(1, $logQueries);
        $this->assertSame(1, $claimQueries);

        // Target must use POTONG PF (350), not GERINDA HALUS PF (700)
        $this->assertSame(350, $summary['totals']['claim_target_qty']);
    }

    public function test_reconciliation_endpoint_and_view_support_department_kpi_process_distribution_and_uat_ozi_scenario(): void
    {
        $ptGerinda = ProcessTarget::create([
            'department_code' => '403.2.1',
            'process_name' => 'GERINDA HALUS PF',
            'month' => 12,
            'year' => 2026,
            'target_qty' => 700,
        ]);

        $ptBlasting = ProcessTarget::create([
            'department_code' => '403.1.1',
            'process_name' => 'BLASTING FL',
            'month' => 12,
            'year' => 2026,
            'target_qty' => 700,
        ]);

        MdOperatorMirror::create(['code' => 'OZI', 'name' => 'OZI', 'department_code' => '403.2.1', 'status' => 'active']);

        // Simulate UAT record: 2026-12-24, Operator OZI, OK = 168 PCS, Reject = 0
        ProductionClaim::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'traveler_number' => 'PFKTR-20261224-UAT',
            'heat_number' => 'HN-UAT',
            'production_date' => '2026-12-24',
            'process_target_id' => $ptGerinda->id,
            'process_name' => 'GERINDA HALUS PF',
            'operator_code' => 'ozi',
            'time_start' => '08:00',
            'time_end' => '10:00', // 2h -> target = 200
            'work_hours' => 2.00,
            'reference_qty' => 168,
            'actual_ok_qty' => 168,
            'reject_qty' => 0,
            'status' => 'submitted',
            'idempotency_key' => 'uat-ozi-168',
        ]);

        // Cancelled claim must not appear
        ProductionClaim::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'traveler_number' => 'PFKTR-20261224-CANC',
            'heat_number' => 'HN-CANC',
            'production_date' => '2026-12-24',
            'process_target_id' => $ptGerinda->id,
            'process_name' => 'GERINDA HALUS PF',
            'operator_code' => 'ozi',
            'time_start' => '10:00',
            'time_end' => '11:00',
            'work_hours' => 1.00,
            'reference_qty' => 100,
            'actual_ok_qty' => 500,
            'reject_qty' => 25,
            'status' => 'cancelled',
            'idempotency_key' => 'uat-ozi-canc',
        ]);

        // Another dept claim
        ProductionClaim::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'traveler_number' => 'KTR-20261224-FL',
            'heat_number' => 'HN-FL',
            'production_date' => '2026-12-24',
            'process_target_id' => $ptBlasting->id,
            'process_name' => 'BLASTING FL',
            'operator_code' => 'op-c',
            'time_start' => '07:00',
            'time_end' => '14:00',
            'work_hours' => 7.00,
            'reference_qty' => 700,
            'actual_ok_qty' => 700,
            'reject_qty' => 10,
            'status' => 'submitted',
            'idempotency_key' => 'uat-fl-1',
        ]);

        // Unauthorized role rejected (403) on both JSON and View
        $this->actingAs($this->adminDeptUser)
            ->getJson(route('api.reporting.unified_comparison'))
            ->assertStatus(403);
        $this->actingAs($this->adminDeptUser)
            ->get(route('reporting.unified_reconciliation'))
            ->assertStatus(403);

        // Unauthorized department filter rejected (403)
        $this->actingAs($this->mrUser)
            ->getJson(route('api.reporting.unified_comparison', ['department_code' => '999.9.9']))
            ->assertStatus(403);

        // MR filters 403.2.1 + OZI -> sees exact 168 PCS, 0 reject, 84.00% KPI
        $res = $this->actingAs($this->mrUser)
            ->getJson(route('api.reporting.unified_comparison', [
                'start_date' => '2026-12-24',
                'end_date' => '2026-12-24',
                'department_code' => '403.2.1',
                'operator_code' => 'OZI',
            ]));

        $res->assertStatus(200)
            ->assertJsonPath('totals.claim_actual_qty', 168)
            ->assertJsonPath('totals.claim_target_qty', 200)
            ->assertJsonPath('totals.claim_reject_qty', 0)
            ->assertJsonPath('department_kpi.0.department_code', '403.2.1')
            ->assertJsonPath('department_kpi.0.unified_kpi_percent', 84)
            ->assertJsonPath('process_distribution.0.process_name', 'GERINDA HALUS PF')
            ->assertJsonPath('process_distribution.0.claim_actual_qty', 168)
            ->assertJsonPath('operator_daily.0.operator_code', 'OZI');

        // Reconciliation Blade view renders cleanly for MR
        $viewRes = $this->actingAs($this->mrUser)
            ->get(route('reporting.unified_reconciliation', [
                'start_date' => '2026-12-24',
                'end_date' => '2026-12-24',
                'department_code' => '403.2.1',
            ]));
        $viewRes->assertStatus(200);
        $viewRes->assertSee('GERINDA HALUS PF');
        $viewRes->assertSee('OZI');
        $viewRes->assertSee('168');
    }
}
