<?php

namespace Tests\Feature;

use App\Models\MdHeatNumberMirror;
use App\Models\MdOperatorMirror;
use App\Models\ProcessTarget;
use App\Models\ProductionClaim;
use App\Models\ProductionLog;
use App\Models\User;
use App\Services\DateLockService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkSessionPhase2ETest extends TestCase
{
    private User $spvFittingA;

    private User $spvFittingB;

    private User $spvFlange;

    private ProcessTarget $procGerinda;

    private ProcessTarget $procBubut;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.master' => config('database.connections.sqlite')]);
        $this->today = now()->format('Y-m-d');

        $this->createTestSchema();

        $this->spvFittingA = User::create([
            'name' => 'SPV Fitting A',
            'email' => 'spv.fit.a@test.local',
            'password' => bcrypt('password'),
            'role' => 'spv',
            'department_code' => '403.2.1',
        ]);

        $this->spvFittingB = User::create([
            'name' => 'SPV Fitting B',
            'email' => 'spv.fit.b@test.local',
            'password' => bcrypt('password'),
            'role' => 'spv',
            'department_code' => '403.2.1',
        ]);

        $this->spvFlange = User::create([
            'name' => 'SPV Flange',
            'email' => 'spv.flange@test.local',
            'password' => bcrypt('password'),
            'role' => 'spv',
            'department_code' => '403.1.1',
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

        $this->procGerinda = ProcessTarget::create([
            'department_code' => '403.2.1',
            'process_name' => 'Gerinda',
            'month' => (int) date('n'),
            'year' => (int) date('Y'),
            'target_qty' => 546, // 78/hr => 4h = 312
        ]);

        $this->procBubut = ProcessTarget::create([
            'department_code' => '403.2.1',
            'process_name' => 'Bubut',
            'month' => (int) date('n'),
            'year' => (int) date('Y'),
            'target_qty' => 700, // 100/hr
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
    }

    private function createTestSchema(): void
    {
        foreach ([
            'audit_logs',
            'claim_audit_logs',
            'daily_kpi_operator',
            'reject_logs',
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
            $table->string('runtime_status')->default('ONLINE');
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

        Schema::create('reject_logs', function (Blueprint $table) {
            $table->id();
            $table->string('department_code', 20)->nullable();
            $table->date('reject_date');
            $table->string('reject_reason')->nullable();
            $table->integer('reject_qty')->default(0);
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

    public function test_1_to_8_dashboard_and_tracking_operator_align_legacy_and_work_session(): void
    {
        $this->actingAs($this->spvFittingA);

        // 1. Legacy log for OZI (2h, target 200, actual 180)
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

        // 2. Work Session for HERU: 2 intervals (4h, target 312), PFKTR-001 (100 OK, 0 Reject), PFKTR-002 (120 OK, 5 Reject)
        $sessionId = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procGerinda->id,
        ])->assertStatus(201)->json('session.id');

        $this->postJson("/production/work-sessions/{$sessionId}/intervals", ['time_start' => '07:00', 'time_end' => '10:00'])->assertStatus(201);
        $this->postJson("/production/work-sessions/{$sessionId}/intervals", ['time_start' => '14:00', 'time_end' => '15:00'])->assertStatus(201);

        $i1 = $this->postJson("/production/work-sessions/{$sessionId}/items", ['traveler_number' => 'PFKTR-001'])->assertStatus(201)->json('item.id');
        $i2 = $this->postJson("/production/work-sessions/{$sessionId}/items", ['traveler_number' => 'PFKTR-002'])->assertStatus(201)->json('item.id');

        $this->patchJson("/production/work-sessions/{$sessionId}/items/{$i2}", [
            'actual_ok_qty' => 120,
            'reject_qty' => 5,
            'reject_reason' => 'Porosity',
        ])->assertStatus(200);

        $this->postJson("/production/work-sessions/{$sessionId}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Cancel PFKTR-001 -> active Work Session actual = 120, Reject = 5; Legacy actual = 180 -> total = 300, target = 512
        $claim1 = ProductionClaim::withoutGlobalScopes()
            ->where('work_session_id', $sessionId)
            ->where('traveler_number', 'PFKTR-001')
            ->firstOrFail();

        $this->postJson("/production/claims/{$claim1->id}/cancel", [
            'cancel_reason' => 'Salah scan',
        ])->assertStatus(200);

        // Verify DashboardController::index()
        $dashRes = $this->get('/dashboard');
        $dashRes->assertStatus(200);
        $dailyStats = $dashRes->viewData('dailyStats');
        $lineChartData = $dashRes->viewData('lineChartData');

        $this->assertSame(512, $dailyStats->total_target);
        $this->assertSame(300, $dailyStats->total_actual);
        $this->assertSame(180, $lineChartData[$this->today]['BUBUT']);
        $this->assertSame(120, $lineChartData[$this->today]['GERINDA']);

        // Verify TrackingOperatorController::show() distinguishes Work Session, shows interval & active claim only
        $trackRes = $this->get("/tracking/operator/HERU/{$this->today}");
        $trackRes->assertStatus(200)
            ->assertSee('Work Session (SUBMITTED)')
            ->assertSee('07:00 -')
            ->assertSee('14:00 -')
            ->assertSee('PFKTR-002')
            ->assertDontSee('PFKTR-001'); // Cancelled claim excluded
    }

    public function test_9_to_15_draft_list_pagination_lookups_and_enriched_api_contract(): void
    {
        $this->actingAs($this->spvFittingA);

        // Create 2 drafts for SPV A (different processes)
        $s1 = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procGerinda->id,
        ])->assertStatus(201)->json('session.id');

        $s2 = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'ozi',
            'process_id' => $this->procBubut->id,
        ])->assertStatus(201)->json('session.id');

        $this->postJson("/production/work-sessions/{$s1}/intervals", ['time_start' => '07:00', 'time_end' => '10:00'])->assertStatus(201);
        $this->postJson("/production/work-sessions/{$s1}/items", ['traveler_number' => 'PFKTR-001'])->assertStatus(201);

        // Create 1 draft for SPV B in same department -> must NOT appear in SPV A's list
        $this->actingAs($this->spvFittingB);
        $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procGerinda->id,
        ])->assertStatus(201);

        // Switch back to SPV A and test pagination (per_page=1 -> total 2, last_page 2)
        $this->actingAs($this->spvFittingA);
        $listPage1 = $this->getJson('/production/work-sessions?per_page=1&page=1')->assertStatus(200);
        $listPage1->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(1, 'data');

        // Verify enriched GET /production/work-sessions/{session} contract
        $showRes = $this->getJson("/production/work-sessions/{$s1}")->assertStatus(200);
        $showRes->assertJsonStructure([
            'success',
            'session' => [
                'id',
                'department_code',
                'production_date',
                'operator_code',
                'operator_name',
                'process_name',
                'created_by',
                'status',
                'created_at',
                'updated_at',
                'submitted_at',
                'intervals',
                'items',
                'total_work_hours',
                'total_reference_qty',
                'total_ok_qty',
                'total_reject_qty',
                'achievement_percent',
            ],
        ]);
        $this->assertSame(100, $showRes->json('session.total_reference_qty'));
        $this->assertNull($showRes->json('session.achievement_percent'));

        // Submit s1 -> achievement_percent computed on backend (100 / 234 * 100 = 42.74%)
        $submitRes = $this->postJson("/production/work-sessions/{$s1}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(201);
        $this->assertEquals(42.74, $submitRes->json('session.achievement_percent'));

        // Verify lookups endpoint respects DepartmentScope & DateLock
        $lookupRes = $this->getJson("/production/work-sessions/lookups?production_date={$this->today}")->assertStatus(200);
        $lookupRes->assertJsonPath('department_code', '403.2.1')
            ->assertJsonPath('is_date_locked', false)
            ->assertJsonCount(2, 'operators')
            ->assertJsonCount(2, 'processes');

        // DateLock remains enforced on older dates (> 7 days)
        $oldDate = now()->subDays(10)->format('Y-m-d');
        $this->assertTrue(DateLockService::isLocked($oldDate));
        $this->getJson("/production/work-sessions/lookups?production_date={$oldDate}")
            ->assertStatus(200)
            ->assertJsonPath('is_date_locked', true);
    }
}
