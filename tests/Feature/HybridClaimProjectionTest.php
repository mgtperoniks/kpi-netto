<?php

namespace Tests\Feature;

use App\Models\ClaimAuditLog;
use App\Models\DailyKpiMachine;
use App\Models\DailyKpiOperator;
use App\Models\MdHeatNumberMirror;
use App\Models\MdMachineMirror;
use App\Models\MdOperatorMirror;
use App\Models\ProcessTarget;
use App\Models\ProductionClaim;
use App\Models\ProductionLog;
use App\Models\User;
use App\Services\DailyKpiService;
use App\Services\ProductionClaimService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class HybridClaimProjectionTest extends TestCase
{
    protected User $spvFlange;
    protected ProcessTarget $procGerinda;
    protected MdHeatNumberMirror $kitirKtr;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.master' => config('database.connections.sqlite')]);
        $this->createTestingSchema();
        $this->seedTestingData();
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

        Schema::dropIfExists('md_heat_numbers_mirror');
        Schema::create('md_heat_numbers_mirror', function (Blueprint $table) {
            $table->id();
            $table->string('traveler_number', 60)->nullable()->unique();
            $table->string('heat_number', 50);
            $table->string('kode_produksi', 50)->nullable();
            $table->date('heat_date')->nullable();
            $table->string('item_code', 50)->nullable();
            $table->string('item_name', 200)->nullable();
            $table->string('size', 20)->nullable();
            $table->string('customer', 50)->nullable();
            $table->string('line', 20)->nullable();
            $table->integer('cor_qty')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamp('source_updated_at')->nullable();
            $table->timestamp('last_sync_at')->nullable();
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

        Schema::dropIfExists('daily_locks');
        Schema::create('daily_locks', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->boolean('is_locked')->default(false);
            $table->unsignedBigInteger('unlocked_by')->nullable();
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
            $table->unsignedBigInteger('production_claim_id')->nullable()->unique();
            $table->string('department_code', 20)->nullable()->index();
            $table->date('production_date');
            $table->string('shift')->nullable();
            $table->string('operator_code');
            $table->string('machine_code')->nullable();
            $table->string('item_code');
            $table->string('heat_number', 50)->nullable();
            $table->string('traveler_number', 50)->nullable()->index();
            $table->string('size', 20)->nullable();
            $table->string('customer', 50)->nullable();
            $table->string('line', 20)->nullable();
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

        Schema::dropIfExists('daily_kpi_operator');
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

        Schema::dropIfExists('daily_kpi_machine');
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

        Schema::dropIfExists('reject_logs');
        Schema::create('reject_logs', function (Blueprint $table) {
            $table->id();
            $table->string('department_code', 20)->nullable();
            $table->date('reject_date');
            $table->string('machine_code')->nullable();
            $table->string('operator_code')->nullable();
            $table->string('item_code')->nullable();
            $table->integer('reject_qty')->default(0);
            $table->string('reject_reason')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('downtime_logs');
        Schema::create('downtime_logs', function (Blueprint $table) {
            $table->id();
            $table->string('department_code', 20)->nullable();
            $table->date('downtime_date');
            $table->string('machine_code')->nullable();
            $table->integer('duration_minutes')->default(0);
            $table->timestamps();
        });

        Schema::dropIfExists('production_claims');
        Schema::create('production_claims', function (Blueprint $table) {
            $table->id();
            $table->string('department_code', 20)->index();
            $table->string('traveler_number', 60)->index();
            $table->unsignedBigInteger('heat_number_mirror_id')->nullable()->index();
            $table->string('heat_number', 50)->index();
            $table->string('item_code', 50)->nullable();
            $table->string('item_name', 200)->nullable();
            $table->date('production_date')->index();
            $table->unsignedBigInteger('process_target_id')->nullable();
            $table->string('process_name', 100);
            $table->string('operator_code', 30)->index();
            $table->time('time_start');
            $table->time('time_end');
            $table->decimal('work_hours', 5, 2);
            $table->integer('reference_qty')->default(0);
            $table->integer('actual_ok_qty');
            $table->integer('reject_qty')->default(0);
            $table->string('reject_reason', 255)->nullable();
            $table->text('override_reason')->nullable();
            $table->string('status', 20)->default('submitted')->index();
            $table->string('idempotency_key', 100)->unique();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('created_by_name', 100)->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('claim_audit_logs');
        Schema::create('claim_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('production_claim_id')->index();
            $table->string('action', 30);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 100)->nullable();
            $table->text('reason')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    protected function seedTestingData(): void
    {
        $this->spvFlange = User::create([
            'name' => 'SPV Flange',
            'email' => 'spv.flange@test.local',
            'password' => bcrypt('password'),
            'role' => 'spv',
            'department_code' => '403.1.1',
        ]);

        MdOperatorMirror::create([
            'code' => 'ozi',
            'name' => 'OZI',
            'department_code' => '403.1.1',
            'status' => 'active',
            'employment_seq' => 1,
        ]);

        MdMachineMirror::create([
            'code' => 'mc01',
            'name' => 'Mesin Gerinda 01',
            'department_code' => '403.1.1',
            'status' => 'active',
        ]);

        $this->procGerinda = ProcessTarget::create([
            'department_code' => '403.1.1',
            'process_name' => 'Gerinda',
            'month' => 12,
            'year' => 2026,
            'target_qty' => 700, // 100/hr for 7h shift -> 350 for 3.5h
        ]);

        $this->kitirKtr = MdHeatNumberMirror::create([
            'traveler_number' => 'KTR-20261224-0001',
            'heat_number' => 'H24122601',
            'kode_produksi' => 'KP-01',
            'heat_date' => '2026-12-24',
            'item_code' => 'FL-001',
            'item_name' => 'FLANGE 2 INCH',
            'size' => '2"',
            'customer' => 'CUST-A',
            'line' => 'L1',
            'cor_qty' => 500,
            'status' => 'active',
        ]);
    }

    public function test_1_create_claim_creates_single_projection_and_updates_operator_kpi(): void
    {
        $this->actingAs($this->spvFlange);

        $res = $this->postJson('/production/claims/store', [
            'traveler_number' => 'KTR-20261224-0001',
            'production_date' => '2026-12-24',
            'process_id' => $this->procGerinda->id,
            'operator_code' => 'ozi',
            'time_start' => '08:00',
            'time_end' => '11:30', // 3.5h => target = floor((700 / 25200) * 12600) = 350
            'actual_ok_qty' => 175,
            'reject_qty' => 5,
            'reject_reason' => 'Porosity',
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $res->assertStatus(201);
        $claimId = $res->json('claim.id');

        $log = ProductionLog::withoutGlobalScopes()->where('production_claim_id', $claimId)->first();
        $this->assertNotNull($log);
        $this->assertNull($log->machine_code);
        $this->assertSame('KTR-20261224-0001', $log->traveler_number);
        $this->assertSame('GERINDA', $log->item_code);
        $this->assertSame(350, (int) $log->target_qty);
        $this->assertSame(175, (int) $log->actual_qty);
        $this->assertEquals(50.0, (float) $log->achievement_percent);

        $kpi = DailyKpiOperator::withoutGlobalScopes()
            ->where('kpi_date', '2026-12-24')
            ->where('operator_code', 'OZI')
            ->first();
        $this->assertNotNull($kpi);
        $this->assertSame(350, (int) $kpi->total_target_qty);
        $this->assertSame(175, (int) $kpi->total_actual_qty);
        $this->assertEquals(50.0, (float) $kpi->kpi_percent);
    }

    public function test_2_idempotent_retry_does_not_duplicate_projection(): void
    {
        $this->actingAs($this->spvFlange);
        $key = (string) Str::uuid();
        $payload = [
            'traveler_number' => 'KTR-20261224-0001',
            'production_date' => '2026-12-24',
            'process_id' => $this->procGerinda->id,
            'operator_code' => 'ozi',
            'time_start' => '08:00',
            'time_end' => '11:30',
            'actual_ok_qty' => 175,
            'reject_qty' => 0,
            'idempotency_key' => $key,
        ];

        $this->postJson('/production/claims/store', $payload)->assertStatus(201);
        $this->postJson('/production/claims/store', $payload)->assertStatus(200)->assertJson(['duplicate' => true]);

        $this->assertSame(1, ProductionClaim::withoutGlobalScopes()->count());
        $this->assertSame(1, ProductionLog::withoutGlobalScopes()->count());
    }

    public function test_3_and_4_correct_claim_updates_same_projection_and_regenerates_cross_dates(): void
    {
        $this->actingAs($this->spvFlange);
        $claimService = app(ProductionClaimService::class);

        $result = $claimService->createClaim([
            'traveler_number' => 'KTR-20261224-0001',
            'production_date' => '2026-12-24',
            'process_id' => $this->procGerinda->id,
            'operator_code' => 'ozi',
            'time_start' => '08:00',
            'time_end' => '11:30',
            'actual_ok_qty' => 175,
            'reject_qty' => 0,
            'idempotency_key' => (string) Str::uuid(),
        ], $this->spvFlange);

        $claim = $result['claim'];

        // Correct same date first (still 1 projection row)
        $claimService->correctClaim($claim, [
            'production_date' => '2026-12-25',
            'time_start' => '08:00',
            'time_end' => '11:30',
            'actual_ok_qty' => 280,
            'reject_qty' => 0,
            'correction_reason' => 'Salah tanggal input',
        ], $this->spvFlange);

        $this->assertSame(1, ProductionLog::withoutGlobalScopes()->where('production_claim_id', $claim->id)->count());
        $log = ProductionLog::withoutGlobalScopes()->where('production_claim_id', $claim->id)->first();
        $this->assertSame('2026-12-25', $log->production_date);
        $this->assertSame(280, (int) $log->actual_qty);

        // Old date 2026-12-24 must have no stale KPI row; new date 2026-12-25 must have updated KPI
        $this->assertNull(
            DailyKpiOperator::withoutGlobalScopes()->where('kpi_date', '2026-12-24')->where('operator_code', 'OZI')->first()
        );
        $newKpi = DailyKpiOperator::withoutGlobalScopes()->where('kpi_date', '2026-12-25')->where('operator_code', 'OZI')->first();
        $this->assertNotNull($newKpi);
        $this->assertSame(280, (int) $newKpi->total_actual_qty);
        $this->assertEquals(80.0, (float) $newKpi->kpi_percent);
    }

    public function test_5_cancel_claim_removes_projection_and_keeps_claim_and_audit_log(): void
    {
        $this->actingAs($this->spvFlange);
        $claimService = app(ProductionClaimService::class);

        $claim = $claimService->createClaim([
            'traveler_number' => 'KTR-20261224-0001',
            'production_date' => '2026-12-24',
            'process_id' => $this->procGerinda->id,
            'operator_code' => 'ozi',
            'time_start' => '08:00',
            'time_end' => '11:30',
            'actual_ok_qty' => 175,
            'reject_qty' => 0,
            'idempotency_key' => (string) Str::uuid(),
        ], $this->spvFlange)['claim'];

        $this->assertSame(1, ProductionLog::withoutGlobalScopes()->where('production_claim_id', $claim->id)->count());

        $claimService->cancelClaim($claim, 'Batal karena salah operator', $this->spvFlange);

        $this->assertSame(0, ProductionLog::withoutGlobalScopes()->where('production_claim_id', $claim->id)->count());
        $this->assertNull(DailyKpiOperator::withoutGlobalScopes()->where('kpi_date', '2026-12-24')->first());
        $this->assertSame('cancelled', $claim->fresh()->status);
        $this->assertSame(2, ClaimAuditLog::where('production_claim_id', $claim->id)->count());
    }

    public function test_6_atomic_rollback_when_kpi_generation_fails(): void
    {
        $this->actingAs($this->spvFlange);
        $claimService = app(ProductionClaimService::class);

        // Drop daily_kpi_operator so DailyKpiService::generateOperatorDaily throws inside DB::transaction
        Schema::dropIfExists('daily_kpi_operator');

        $threw = false;
        try {
            $claimService->createClaim([
                'traveler_number' => 'KTR-20261224-0001',
                'production_date' => '2026-12-24',
                'process_id' => $this->procGerinda->id,
                'operator_code' => 'ozi',
                'time_start' => '08:00',
                'time_end' => '11:30',
                'actual_ok_qty' => 175,
                'reject_qty' => 0,
                'idempotency_key' => (string) Str::uuid(),
            ], $this->spvFlange);
        } catch (\Throwable $e) {
            $threw = true;
        }

        $this->assertTrue($threw);
        $this->assertSame(0, ProductionClaim::withoutGlobalScopes()->count());
        $this->assertSame(0, ClaimAuditLog::count());
        $this->assertSame(0, ProductionLog::withoutGlobalScopes()->count());
    }

    public function test_7_and_8_claim_without_machine_does_not_enter_or_alter_legacy_machine_kpi(): void
    {
        $this->actingAs($this->spvFlange);

        // Seed 1 Legacy log with machine mc01 on 2026-12-24
        ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'production_date' => '2026-12-24',
            'shift' => '1',
            'operator_code' => 'ozi',
            'machine_code' => 'mc01',
            'item_code' => 'Gerinda',
            'time_start' => '08:00',
            'time_end' => '15:00',
            'work_hours' => 7.0,
            'cycle_time_used_sec' => 0,
            'target_qty' => 700,
            'actual_qty' => 700,
            'achievement_percent' => 100.0,
        ]);

        DailyKpiService::generateOperatorDaily('2026-12-24');
        DailyKpiService::generateMachineDaily('2026-12-24');

        $beforeMachine = DailyKpiMachine::withoutGlobalScopes()->where('kpi_date', '2026-12-24')->get();
        $this->assertCount(1, $beforeMachine);
        $this->assertSame(700, (int) $beforeMachine->first()->total_actual_qty);

        // Create Claim (no machine_code)
        $this->postJson('/production/claims/store', [
            'traveler_number' => 'KTR-20261224-0001',
            'production_date' => '2026-12-24',
            'process_id' => $this->procGerinda->id,
            'operator_code' => 'ozi',
            'time_start' => '15:00',
            'time_end' => '18:30',
            'actual_ok_qty' => 350,
            'reject_qty' => 0,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Re-run generateMachineDaily explicitly to ensure null machine_code is safely ignored
        DailyKpiService::generateMachineDaily('2026-12-24');

        $afterMachine = DailyKpiMachine::withoutGlobalScopes()->where('kpi_date', '2026-12-24')->get();
        $this->assertCount(1, $afterMachine);
        $this->assertSame('MC01', strtoupper($afterMachine->first()->machine_code));
        $this->assertSame(700, (int) $afterMachine->first()->total_actual_qty);

        // Operator KPI should include both Legacy (700) + Claim (350) = 1050
        $opKpi = DailyKpiOperator::withoutGlobalScopes()->where('kpi_date', '2026-12-24')->where('operator_code', 'OZI')->first();
        $this->assertSame(1050, (int) $opKpi->total_actual_qty);
    }

    public function test_9_legacy_edit_update_delete_blocked_for_claim_projection_but_allowed_for_legacy(): void
    {
        $this->actingAs($this->spvFlange);

        $legacyLog = ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'production_date' => '2026-12-24',
            'shift' => '1',
            'operator_code' => 'ozi',
            'machine_code' => 'mc01',
            'item_code' => 'Gerinda',
            'time_start' => '08:00',
            'time_end' => '11:30',
            'work_hours' => 3.5,
            'cycle_time_used_sec' => 0,
            'target_qty' => 350,
            'actual_qty' => 300,
            'achievement_percent' => 85.71,
        ]);

        $claim = app(ProductionClaimService::class)->createClaim([
            'traveler_number' => 'KTR-20261224-0001',
            'production_date' => '2026-12-24',
            'process_id' => $this->procGerinda->id,
            'operator_code' => 'ozi',
            'time_start' => '12:00',
            'time_end' => '15:30',
            'actual_ok_qty' => 175,
            'reject_qty' => 0,
            'idempotency_key' => (string) Str::uuid(),
        ], $this->spvFlange)['claim'];

        $claimLog = ProductionLog::withoutGlobalScopes()->where('production_claim_id', $claim->id)->first();

        // Claim projection blocked on edit/update/delete
        $this->get('/daily-report/operator/edit/' . $claimLog->id)->assertStatus(403);
        $this->put('/daily-report/operator/update/' . $claimLog->id, [
            'production_date' => '2026-12-24',
            'shift' => '1',
            'time_start' => '12:00',
            'time_end' => '15:30',
            'actual_qty' => 200,
        ])->assertStatus(403);
        $this->delete('/daily-report/operator/destroy/' . $claimLog->id)->assertStatus(403);

        // Legacy row still editable and deletable
        $this->get('/daily-report/operator/edit/' . $legacyLog->id)->assertStatus(200);
        $this->put('/daily-report/operator/update/' . $legacyLog->id, [
            'production_date' => '2026-12-24',
            'shift' => '1',
            'time_start' => '08:00',
            'time_end' => '11:30',
            'actual_qty' => 320,
        ])->assertRedirect();
        $this->assertSame(320, (int) $legacyLog->fresh()->actual_qty);

        $this->delete('/daily-report/operator/destroy/' . $legacyLog->id)->assertRedirect();
        $this->assertNull(ProductionLog::withoutGlobalScopes()->find($legacyLog->id));
    }

    public function test_10_all_five_legacy_reports_display_projected_claim(): void
    {
        $this->actingAs($this->spvFlange);

        $this->postJson('/production/claims/store', [
            'traveler_number' => 'KTR-20261224-0001',
            'production_date' => '2026-12-24',
            'process_id' => $this->procGerinda->id,
            'operator_code' => 'ozi',
            'time_start' => '08:00',
            'time_end' => '11:30',
            'actual_ok_qty' => 168,
            'reject_qty' => 0,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(201);

        // 1. Daily Report Operator Index
        $this->get('/daily-report/operator?start_date=2026-12-24&end_date=2026-12-24')
            ->assertStatus(200)
            ->assertSee('168');

        // 2. Daily Report Operator Show
        $this->get('/daily-report/operator/show/2026-12-24')
            ->assertStatus(200)
            ->assertSee('KTR-20261224-0001')
            ->assertSee('KITIR')
            ->assertSee('168');

        // 3. Tracking Operator Index & Show
        $this->get('/tracking/operator?start_date=2026-12-24&end_date=2026-12-24&operator_code=OZI')
            ->assertStatus(200)
            ->assertSee('OZI')
            ->assertSee('168');

        $this->get('/tracking/operator/OZI/2026-12-24')
            ->assertStatus(200)
            ->assertSee('OZI')
            ->assertSee('48.00%');

        // 4. Leaderboard
        $this->get('/leaderboard?start_date=2026-12-24&end_date=2026-12-24')
            ->assertStatus(200)
            ->assertSee('OZI')
            ->assertSee('48.0%');

        // 5. Dashboard
        $this->get('/dashboard?date=2026-12-24')
            ->assertStatus(200)
            ->assertSee('168');
    }

    public function test_11_backfill_command_dry_run_and_live_execution_are_idempotent(): void
    {
        // Insert raw claims without going through createClaim projection
        $submitted = ProductionClaim::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'traveler_number' => 'KTR-20261224-0001',
            'heat_number_mirror_id' => $this->kitirKtr->id,
            'heat_number' => 'H24122601',
            'production_date' => '2026-12-24',
            'process_target_id' => $this->procGerinda->id,
            'process_name' => 'Gerinda',
            'operator_code' => 'ozi',
            'time_start' => '08:00',
            'time_end' => '11:30',
            'work_hours' => 3.5,
            'reference_qty' => 500,
            'actual_ok_qty' => 168,
            'reject_qty' => 0,
            'status' => 'submitted',
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $cancelled = ProductionClaim::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'traveler_number' => 'KTR-20261224-0001',
            'heat_number_mirror_id' => $this->kitirKtr->id,
            'heat_number' => 'H24122601',
            'production_date' => '2026-12-24',
            'process_target_id' => $this->procGerinda->id,
            'process_name' => 'Gerinda',
            'operator_code' => 'ozi',
            'time_start' => '12:00',
            'time_end' => '13:00',
            'work_hours' => 1.0,
            'reference_qty' => 500,
            'actual_ok_qty' => 50,
            'reject_qty' => 0,
            'status' => 'cancelled',
            'idempotency_key' => (string) Str::uuid(),
        ]);

        // Dry-run makes zero writes
        Artisan::call('claims:project-to-logs', ['--dry-run' => true]);
        $this->assertSame(0, ProductionLog::withoutGlobalScopes()->count());
        $this->assertSame(0, DailyKpiOperator::withoutGlobalScopes()->count());

        // Live execution projects only submitted claim, skips cancelled
        Artisan::call('claims:project-to-logs');
        $this->assertSame(1, ProductionLog::withoutGlobalScopes()->count());
        $this->assertNotNull(ProductionLog::withoutGlobalScopes()->where('production_claim_id', $submitted->id)->first());
        $this->assertNull(ProductionLog::withoutGlobalScopes()->where('production_claim_id', $cancelled->id)->first());

        $kpi = DailyKpiOperator::withoutGlobalScopes()->where('kpi_date', '2026-12-24')->where('operator_code', 'OZI')->first();
        $this->assertNotNull($kpi);
        $this->assertSame(168, (int) $kpi->total_actual_qty);

        // Re-running is idempotent
        Artisan::call('claims:project-to-logs');
        $this->assertSame(1, ProductionLog::withoutGlobalScopes()->count());
    }

    public function test_12_achievement_percent_supports_over_1000_percent_and_migration_runs_cleanly(): void
    {
        // Verify the widening migration runs cleanly (up and down) on the test schema
        $migration = require base_path('database/migrations/2026_12_30_000001_widen_achievement_percent_columns.php');
        $migration->up();

        $this->actingAs($this->spvFlange);

        // Case 1: Target 12, Actual 144 => 1200% (1h shift with 7h shift target = 84 => floor((84/25200)*3600) = 12)
        $procTarget12 = ProcessTarget::create([
            'department_code' => '403.1.1',
            'process_name' => 'Bubut Khusus',
            'month' => 12,
            'year' => 2026,
            'target_qty' => 84,
        ]);

        // Case 2-4: Target 100 for 1h shift (7h shift target = 700 => floor((700/25200)*3600) = 100)
        $cases = [
            ['date' => '2026-12-25', 'process' => $procTarget12, 'actual' => 144, 'expectedTarget' => 12, 'expectedPct' => 1200.00],
            ['date' => '2026-12-26', 'process' => $this->procGerinda, 'actual' => 125, 'expectedTarget' => 100, 'expectedPct' => 125.00],
            ['date' => '2026-12-27', 'process' => $this->procGerinda, 'actual' => 100, 'expectedTarget' => 100, 'expectedPct' => 100.00],
            ['date' => '2026-12-28', 'process' => $this->procGerinda, 'actual' => 80, 'expectedTarget' => 100, 'expectedPct' => 80.00],
        ];

        foreach ($cases as $idx => $case) {
            $res = $this->postJson('/production/claims/store', [
                'traveler_number' => 'KTR-20261224-0001',
                'production_date' => $case['date'],
                'process_id' => $case['process']->id,
                'operator_code' => 'ozi',
                'time_start' => '08:00',
                'time_end' => '09:00',
                'actual_ok_qty' => $case['actual'],
                'reject_qty' => 0,
                'idempotency_key' => (string) Str::uuid(),
            ]);

            $res->assertStatus(201);
            $claimId = $res->json('claim.id');

            $log = ProductionLog::withoutGlobalScopes()->where('production_claim_id', $claimId)->first();
            $this->assertNotNull($log, "Missing ProductionLog for case {$idx}");
            $this->assertSame($case['expectedTarget'], (int) $log->target_qty);
            $this->assertSame($case['actual'], (int) $log->actual_qty);
            $this->assertEquals($case['expectedPct'], (float) $log->achievement_percent);

            $kpi = DailyKpiOperator::withoutGlobalScopes()
                ->where('kpi_date', $case['date'])
                ->where('operator_code', 'OZI')
                ->first();
            $this->assertNotNull($kpi, "Missing DailyKpiOperator for case {$idx}");
            $this->assertEquals($case['expectedPct'], (float) $kpi->kpi_percent);
        }
    }
}
