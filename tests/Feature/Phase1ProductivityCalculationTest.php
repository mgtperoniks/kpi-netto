<?php

namespace Tests\Feature;

use App\Models\DailyKpiOperator;
use App\Models\MdHeatNumberMirror;
use App\Models\MdOperatorMirror;
use App\Models\ProcessTarget;
use App\Models\ProductionLog;
use App\Models\User;
use App\Services\DailyKpiService;
use App\Services\ProductionClaimService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase1ProductivityCalculationTest extends TestCase
{
    protected User $adminFitting;

    protected User $adminFlange;

    protected ProcessTarget $procGerindaKasarPf;

    protected ProcessTarget $procFinishingPf;

    protected ProcessTarget $procGerindaFlange;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));
        config(['database.connections.master' => config('database.connections.sqlite')]);
        $this->createTestingSchema();
        $this->seedTestingData();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function createTestingSchema(): void
    {
        Schema::connection('master')->dropIfExists('users');
        Schema::connection('master')->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('admin_dept');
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
            $table->string('department_code', 20)->default('403.2.1');
            $table->string('status')->default('active');
            $table->string('runtime_status')->default('ONLINE');
            $table->timestamps();
        });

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
            $table->decimal('achievement_percent', 5, 2)->default(0);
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
        $this->adminFitting = User::create([
            'name' => 'Netto Fitting',
            'email' => 'adminnettofitting@test.local',
            'password' => bcrypt('password'),
            'role' => 'admin_dept',
            'department_code' => '403.2.1',
        ]);

        $this->adminFlange = User::create([
            'name' => 'Netto Flange',
            'email' => 'adminnettoflange@test.local',
            'password' => bcrypt('password'),
            'role' => 'admin_dept',
            'department_code' => '403.1.1',
        ]);

        MdOperatorMirror::create([
            'code' => 'farel',
            'name' => 'FAREL',
            'department_code' => '403.2.1',
            'status' => 'active',
        ]);

        MdOperatorMirror::create([
            'code' => 'ozi',
            'name' => 'OZI',
            'department_code' => '403.2.1',
            'status' => 'active',
        ]);

        $this->procGerindaKasarPf = ProcessTarget::create([
            'department_code' => '403.2.1',
            'process_name' => 'GERINDA KASAR PF',
            'month' => 12,
            'year' => 2026,
            'target_qty' => 1500,
        ]);

        $this->procFinishingPf = ProcessTarget::create([
            'department_code' => '403.2.1',
            'process_name' => 'FINISHING PF',
            'month' => 12,
            'year' => 2026,
            'target_qty' => 700,
        ]);

        $this->procGerindaFlange = ProcessTarget::create([
            'department_code' => '403.1.1',
            'process_name' => 'GERINDA KASAR FL',
            'month' => 12,
            'year' => 2026,
            'target_qty' => 700,
        ]);
    }

    public function test_1_and_3_farel_5_hours_with_1500_daily_target_uses_total_actual_over_total_target(): void
    {
        $claimService = app(ProductionClaimService::class);

        $k1 = MdHeatNumberMirror::create([
            'traveler_number' => 'PFKTR-20261224-0001',
            'heat_number' => 'A427112609',
            'item_name' => 'SS304 HEX NIPPLE BSP 2"',
            'cor_qty' => 500,
            'status' => 'active',
        ]);
        $k2 = MdHeatNumberMirror::create([
            'traveler_number' => 'PFKTR-20261224-0002',
            'heat_number' => 'A427112609',
            'item_name' => 'SS304 ELBOW 90 SCH40 2"',
            'cor_qty' => 500,
            'status' => 'active',
        ]);

        // 07:00-08:00 (1h) = 5 pcs, 08:00-12:00 (4h) = 256 pcs -> Total 5h, 261 pcs
        // Target = (1500 / 7) * 5 = 1071.43 -> KPI = 261 / 1071.43 * 100 = 24.36% (NOT avg of per-kitir KPIs)
        $claimService->createClaim([
            'traveler_number' => $k1->traveler_number,
            'production_date' => '2026-12-24',
            'process_id' => $this->procGerindaKasarPf->id,
            'operator_code' => 'farel',
            'time_start' => '07:00',
            'time_end' => '08:00',
            'actual_ok_qty' => 5,
            'reject_qty' => 0,
            'idempotency_key' => (string) Str::uuid(),
        ], $this->adminFitting);

        $claimService->createClaim([
            'traveler_number' => $k2->traveler_number,
            'production_date' => '2026-12-24',
            'process_id' => $this->procGerindaKasarPf->id,
            'operator_code' => 'farel',
            'time_start' => '08:00',
            'time_end' => '12:00',
            'actual_ok_qty' => 256,
            'reject_qty' => 0,
            'idempotency_key' => (string) Str::uuid(),
        ], $this->adminFitting);

        $kpi = DailyKpiOperator::withoutGlobalScopes()
            ->where('kpi_date', '2026-12-24')
            ->where('department_code', '403.2.1')
            ->where('operator_code', 'FAREL')
            ->first();

        $this->assertNotNull($kpi);
        $this->assertEquals(5.0, (float) $kpi->total_work_hours);
        $this->assertSame(1071, (int) $kpi->total_target_qty);
        $this->assertSame(261, (int) $kpi->total_actual_qty);
        $this->assertEquals(24.36, (float) $kpi->kpi_percent);
    }

    public function test_2_operator_with_16_kitirs_sums_all_actuals_into_single_kpi_group(): void
    {
        $claimService = app(ProductionClaimService::class);

        // 16 kitirs across 7 hours (07:00 - 14:00, non-overlapping 26.25m slots or sequential 20m slots = 5h 20m, or 14x30m = 7h)
        // Use 16 kitirs covering 07:00-14:00 (some overlapping inside 07:00-14:00 -> merged 7h -> target = 1500)
        for ($i = 1; $i <= 16; $i++) {
            $ktr = MdHeatNumberMirror::create([
                'traveler_number' => sprintf('PFKTR-20261224-%04d', $i + 10),
                'heat_number' => 'H16-'.$i,
                'item_name' => 'FITTING ITEM '.$i,
                'cor_qty' => 500,
                'status' => 'active',
            ]);

            $startHour = 7 + intdiv($i - 1, 3);
            $endHour = min(14, $startHour + 1);
            if ($i === 16) {
                $startHour = 12;
                $endHour = 14;
            }

            $claimService->createClaim([
                'traveler_number' => $ktr->traveler_number,
                'production_date' => '2026-12-24',
                'process_id' => $this->procGerindaKasarPf->id,
                'operator_code' => 'farel',
                'time_start' => sprintf('%02d:00', $startHour),
                'time_end' => sprintf('%02d:00', $endHour),
                'actual_ok_qty' => 100, // 16 * 100 = 1600
                'reject_qty' => 0,
                'idempotency_key' => (string) Str::uuid(),
            ], $this->adminFitting);
        }

        $kpi = DailyKpiOperator::withoutGlobalScopes()
            ->where('kpi_date', '2026-12-24')
            ->where('operator_code', 'FAREL')
            ->first();

        // Target is NOT multiplied by 16; merged 07:00-14:00 = 7h -> target = 1500, actual = 1600 -> 106.67%
        $this->assertEquals(7.0, (float) $kpi->total_work_hours);
        $this->assertSame(1500, (int) $kpi->total_target_qty);
        $this->assertSame(1600, (int) $kpi->total_actual_qty);
        $this->assertEquals(106.67, (float) $kpi->kpi_percent);
    }

    public function test_4_overlapping_intervals_in_same_process_are_not_double_counted(): void
    {
        // Kitir A: 07:00-09:00, Kitir B: 08:00-10:00 -> merged = 3 hours (NOT 4 hours)
        ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'production_date' => '2026-12-24',
            'operator_code' => 'farel',
            'machine_code' => null,
            'item_code' => 'GERINDA KASAR PF',
            'time_start' => '07:00',
            'time_end' => '09:00',
            'work_hours' => 2.0,
            'target_qty' => 428,
            'actual_qty' => 300,
            'achievement_percent' => 70.09,
        ]);

        ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'production_date' => '2026-12-24',
            'operator_code' => 'farel',
            'machine_code' => null,
            'item_code' => 'GERINDA KASAR PF',
            'time_start' => '08:00',
            'time_end' => '10:00',
            'work_hours' => 2.0,
            'target_qty' => 428,
            'actual_qty' => 300,
            'achievement_percent' => 70.09,
        ]);

        DailyKpiService::generateOperatorDaily('2026-12-24');

        $kpi = DailyKpiOperator::withoutGlobalScopes()
            ->where('kpi_date', '2026-12-24')
            ->where('operator_code', 'FAREL')
            ->first();

        // 3 hours -> (1500 / 7) * 3 = 642.857 -> target = 643, actual = 600, KPI = 600 / 642.857 * 100 = 93.33%
        $this->assertEquals(3.0, (float) $kpi->total_work_hours);
        $this->assertSame(643, (int) $kpi->total_target_qty);
        $this->assertSame(600, (int) $kpi->total_actual_qty);
        $this->assertEquals(93.33, (float) $kpi->kpi_percent);
    }

    public function test_5_and_8_different_processes_are_not_merged_together(): void
    {
        // Process 1: GERINDA KASAR PF 07:00-09:00 (2h, target 1500/7*2 = 428.57)
        // Process 2: FINISHING PF 08:00-10:00 (2h, target 700/7*2 = 200) -> NOT merged with Process 1
        ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'production_date' => '2026-12-24',
            'operator_code' => 'farel',
            'item_code' => 'GERINDA KASAR PF',
            'time_start' => '07:00',
            'time_end' => '09:00',
            'work_hours' => 2.0,
            'target_qty' => 428,
            'actual_qty' => 428,
            'achievement_percent' => 100,
        ]);

        ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'production_date' => '2026-12-24',
            'operator_code' => 'farel',
            'item_code' => 'FINISHING PF',
            'time_start' => '08:00',
            'time_end' => '10:00',
            'work_hours' => 2.0,
            'target_qty' => 200,
            'actual_qty' => 200,
            'achievement_percent' => 100,
        ]);

        DailyKpiService::generateOperatorDaily('2026-12-24');

        $kpi = DailyKpiOperator::withoutGlobalScopes()
            ->where('kpi_date', '2026-12-24')
            ->where('operator_code', 'FAREL')
            ->first();

        $this->assertEquals(4.0, (float) $kpi->total_work_hours);
        $this->assertSame(629, (int) $kpi->total_target_qty); // round(428.57 + 200)
        $this->assertSame(628, (int) $kpi->total_actual_qty);
    }

    public function test_6_and_7_different_operators_and_departments_remain_isolated(): void
    {
        ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'production_date' => '2026-12-24',
            'operator_code' => 'farel',
            'item_code' => 'GERINDA KASAR PF',
            'time_start' => '07:00',
            'time_end' => '09:00',
            'work_hours' => 2.0,
            'target_qty' => 428,
            'actual_qty' => 300,
            'achievement_percent' => 70,
        ]);

        ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'production_date' => '2026-12-24',
            'operator_code' => 'ozi',
            'item_code' => 'GERINDA KASAR PF',
            'time_start' => '07:00',
            'time_end' => '09:00',
            'work_hours' => 2.0,
            'target_qty' => 428,
            'actual_qty' => 200,
            'achievement_percent' => 46,
        ]);

        ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'production_date' => '2026-12-24',
            'operator_code' => 'farel',
            'item_code' => 'GERINDA KASAR FL',
            'time_start' => '09:00',
            'time_end' => '11:00',
            'work_hours' => 2.0,
            'target_qty' => 200,
            'actual_qty' => 150,
            'achievement_percent' => 75,
        ]);

        DailyKpiService::generateOperatorDaily('2026-12-24');

        $farelFitting = DailyKpiOperator::withoutGlobalScopes()
            ->where('department_code', '403.2.1')->where('operator_code', 'FAREL')->first();
        $oziFitting = DailyKpiOperator::withoutGlobalScopes()
            ->where('department_code', '403.2.1')->where('operator_code', 'OZI')->first();
        $farelFlange = DailyKpiOperator::withoutGlobalScopes()
            ->where('department_code', '403.1.1')->where('operator_code', 'FAREL')->first();

        $this->assertSame(300, (int) $farelFitting->total_actual_qty);
        $this->assertSame(200, (int) $oziFitting->total_actual_qty);
        $this->assertSame(150, (int) $farelFlange->total_actual_qty);
    }

    public function test_9_and_10_claim_and_legacy_aggregate_cleanly_and_cancelled_claim_is_excluded(): void
    {
        $claimService = app(ProductionClaimService::class);

        $kActive = MdHeatNumberMirror::create([
            'traveler_number' => 'PFKTR-20261224-0080',
            'heat_number' => 'A427112609',
            'item_name' => 'SS304 HEX NIPPLE BSP 2"',
            'cor_qty' => 500,
            'status' => 'active',
        ]);
        $kCancelled = MdHeatNumberMirror::create([
            'traveler_number' => 'PFKTR-20261224-0081',
            'heat_number' => 'A427112609',
            'item_name' => 'SS304 TEE SCH40 2"',
            'cor_qty' => 500,
            'status' => 'active',
        ]);

        // Legacy row: 07:00-09:00 (2h), 100 pcs
        ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'production_date' => '2026-12-24',
            'operator_code' => 'farel',
            'machine_code' => 'MC-01',
            'item_code' => 'GERINDA KASAR PF',
            'time_start' => '07:00',
            'time_end' => '09:00',
            'work_hours' => 2.0,
            'target_qty' => 428,
            'actual_qty' => 100,
            'achievement_percent' => 23.36,
        ]);

        // Active claim: 09:00-12:00 (3h), 161 pcs
        $claimService->createClaim([
            'traveler_number' => $kActive->traveler_number,
            'production_date' => '2026-12-24',
            'process_id' => $this->procGerindaKasarPf->id,
            'operator_code' => 'farel',
            'time_start' => '09:00',
            'time_end' => '12:00',
            'actual_ok_qty' => 161,
            'reject_qty' => 0,
            'idempotency_key' => (string) Str::uuid(),
        ], $this->adminFitting);

        // Cancelled claim: 13:00-15:00, 999 pcs -> must be excluded
        $cancelledClaim = $claimService->createClaim([
            'traveler_number' => $kCancelled->traveler_number,
            'production_date' => '2026-12-24',
            'process_id' => $this->procGerindaKasarPf->id,
            'operator_code' => 'farel',
            'time_start' => '13:00',
            'time_end' => '15:00',
            'actual_ok_qty' => 400,
            'reject_qty' => 0,
            'idempotency_key' => (string) Str::uuid(),
        ], $this->adminFitting)['claim'];

        $claimService->cancelClaim($cancelledClaim, 'Salah input', $this->adminFitting);

        $kpi = DailyKpiOperator::withoutGlobalScopes()
            ->where('kpi_date', '2026-12-24')
            ->where('operator_code', 'FAREL')
            ->first();

        $this->assertEquals(5.0, (float) $kpi->total_work_hours);
        $this->assertSame(1071, (int) $kpi->total_target_qty);
        $this->assertSame(261, (int) $kpi->total_actual_qty);
        $this->assertEquals(24.36, (float) $kpi->kpi_percent);
    }

    public function test_11_and_12_zero_target_zero_hours_and_report_item_name_display(): void
    {
        // Zero target & zero work_hours must not throw division by zero
        ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'production_date' => '2026-12-23',
            'operator_code' => 'ozi',
            'item_code' => 'UNKNOWN PROCESS',
            'time_start' => '08:00',
            'time_end' => '08:00',
            'work_hours' => 0,
            'target_qty' => 0,
            'actual_qty' => 50,
            'achievement_percent' => 0,
        ]);

        DailyKpiService::generateOperatorDaily('2026-12-23');

        $zeroKpi = DailyKpiOperator::withoutGlobalScopes()
            ->where('kpi_date', '2026-12-23')
            ->where('operator_code', 'OZI')
            ->first();
        $this->assertNotNull($zeroKpi);
        $this->assertEquals(0.0, (float) $zeroKpi->kpi_percent);

        // Verify report shows Process Name + Item Name + Heat + Traveler
        $k1 = MdHeatNumberMirror::create([
            'traveler_number' => 'PFKTR-20261130-0030',
            'heat_number' => 'A427112609',
            'item_name' => 'SS304 HEX NIPPLE BSP 2"',
            'cor_qty' => 500,
            'status' => 'active',
        ]);

        app(ProductionClaimService::class)->createClaim([
            'traveler_number' => $k1->traveler_number,
            'production_date' => '2026-12-24',
            'process_id' => $this->procGerindaKasarPf->id,
            'operator_code' => 'farel',
            'time_start' => '08:00',
            'time_end' => '12:00',
            'actual_ok_qty' => 256,
            'reject_qty' => 0,
            'idempotency_key' => (string) Str::uuid(),
        ], $this->adminFitting);

        $this->actingAs($this->adminFitting)
            ->get('/daily-report/operator/show/2026-12-24')
            ->assertStatus(200)
            ->assertSee('GERINDA KASAR PF')
            ->assertSee('SS304 HEX NIPPLE BSP 2&quot;', false)
            ->assertSee('Heat: A427112609')
            ->assertSee('Traveler: PFKTR-20261130-0030');
    }

    public function test_13_all_reports_daily_report_tracking_leaderboard_and_dashboard_are_consistent(): void
    {
        $claimService = app(ProductionClaimService::class);

        $ktr = MdHeatNumberMirror::create([
            'traveler_number' => 'PFKTR-20261224-0099',
            'heat_number' => 'A427112609',
            'item_name' => 'SS304 HEX NIPPLE BSP 2"',
            'cor_qty' => 500,
            'status' => 'active',
        ]);

        // Legacy: 07:00-09:00 (2h), 100 pcs
        ProductionLog::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'production_date' => '2026-12-24',
            'operator_code' => 'farel',
            'machine_code' => 'MC-01',
            'item_code' => 'GERINDA KASAR PF',
            'time_start' => '07:00',
            'time_end' => '09:00',
            'work_hours' => 2.0,
            'target_qty' => 428,
            'actual_qty' => 100,
            'achievement_percent' => 23.36,
        ]);

        // Overlapping Claim: 08:00-12:00 (4h), 161 pcs -> Merged = 5h (07:00-12:00), Actual = 261, Target = 1071, KPI = 24.36%
        $claimService->createClaim([
            'traveler_number' => $ktr->traveler_number,
            'production_date' => '2026-12-24',
            'process_id' => $this->procGerindaKasarPf->id,
            'operator_code' => 'farel',
            'time_start' => '08:00',
            'time_end' => '12:00',
            'actual_ok_qty' => 161,
            'reject_qty' => 0,
            'idempotency_key' => (string) Str::uuid(),
        ], $this->adminFitting);

        // 1. Daily Report Operator Index
        $this->actingAs($this->adminFitting)
            ->get('/daily-report/operator')
            ->assertStatus(200)
            ->assertSee('261 / 1,071')
            ->assertSee('24.36%');

        // 2. Tracking Operator Index
        $this->actingAs($this->adminFitting)
            ->get('/tracking/operator?start_date=2026-12-24&end_date=2026-12-24&operator_code=FAREL')
            ->assertStatus(200)
            ->assertSee('261')
            ->assertSee('1071')
            ->assertSee('24.36%');

        // 3. Leaderboard
        $this->actingAs($this->adminFitting)
            ->get('/leaderboard?start_date=2026-12-24&end_date=2026-12-24')
            ->assertStatus(200)
            ->assertSee('FAREL')
            ->assertSee('24.4%');

        // 4. Dashboard
        $this->actingAs($this->adminFitting)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('261')
            ->assertSee('1,071')
            ->assertSee('24.4%');
    }
}
