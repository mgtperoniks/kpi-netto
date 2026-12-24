<?php

namespace Tests\Feature;

use App\Models\DailyKpiOperator;
use App\Models\MdHeatNumberMirror;
use App\Models\MdMachineMirror;
use App\Models\MdOperatorMirror;
use App\Models\ProcessTarget;
use App\Models\ProductionLog;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MasterHeatNumberSyncTest extends TestCase
{
    protected User $nettoUser;

    protected function setUp(): void
    {
        parent::setUp();

        // Point 'master' connection to a separate in-memory SQLite database or shared sqlite
        // Using the same sqlite connection with distinct table name 'md_heat_numbers' vs 'md_heat_numbers_mirror'
        config(['database.connections.master' => config('database.connections.sqlite')]);

        $this->createTestingSchema();
        $this->seedNettoBaselineData();
    }

    protected function createTestingSchema(): void
    {
        // Source table on 'master' connection
        Schema::connection('master')->dropIfExists('md_heat_numbers');
        Schema::connection('master')->create('md_heat_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('traveler_number', 60)->nullable()->unique();
            $table->string('kode_produksi', 50)->nullable();
            $table->date('heat_date')->nullable();
            $table->string('item_code', 50)->nullable();
            $table->string('item_name', 200)->nullable();
            $table->string('heat_number', 50);
            $table->integer('cor_qty')->default(0);
            $table->string('size', 20)->nullable();
            $table->string('customer', 50)->nullable();
            $table->string('line', 20)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        // Pre-upgrade md_heat_numbers_mirror schema (to test non-destructive migration)
        Schema::dropIfExists('md_heat_numbers_mirror');
        Schema::create('md_heat_numbers_mirror', function (Blueprint $table) {
            $table->id();
            $table->string('heat_number', 50);
            $table->string('kode_produksi', 50)->nullable();
            $table->string('item_code', 50);
            $table->string('item_name', 200)->nullable();
            $table->string('size', 20)->nullable();
            $table->string('customer', 50)->nullable();
            $table->string('line', 20)->nullable();
            $table->integer('cor_qty')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamp('source_updated_at')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->index('heat_number');
            $table->index('item_code');
            $table->unique(['heat_number', 'item_code'], 'unique_heat_item');
        });

        // Insert a legacy row BEFORE running the upgrade migration
        DB::table('md_heat_numbers_mirror')->insert([
            'heat_number' => 'HN-LEGACY-001',
            'kode_produksi' => 'KP-OLD',
            'item_code' => 'FL-OLD-01',
            'item_name' => 'Flange Legacy',
            'size' => '2"',
            'customer' => 'CUST-A',
            'line' => '1',
            'cor_qty' => 50,
            'status' => 'active',
            'source_updated_at' => '2026-01-15 08:00:00',
            'last_sync_at' => '2026-01-15 08:05:00',
        ]);

        // Run the actual Phase 1 upgrade migration
        $migration = require database_path('migrations/2026_12_23_000001_upgrade_md_heat_numbers_mirror_for_kitir.php');
        $migration->up();

        // Supporting tables for Netto regression tests (User uses 'master' connection for SSO)
        Schema::connection('master')->dropIfExists('users');
        Schema::connection('master')->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('admin');
            $table->string('department_code')->nullable();
            $table->string('tim')->nullable();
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
            $table->text('note')->nullable();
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
    }

    protected function seedNettoBaselineData(): void
    {
        $this->nettoUser = User::create([
            'name' => 'SPV Netto',
            'email' => 'spvnetto@peroniks.com',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'department_code' => '403.1.1',
        ]);

        MdMachineMirror::create([
            'code' => 'NTM-01',
            'name' => 'Netto Machine 01',
            'department_code' => '403.1.1',
            'status' => 'active',
            'runtime_status' => 'ONLINE',
        ]);

        MdOperatorMirror::create([
            'code' => 'OP-NT-01',
            'name' => 'Budi Netto',
            'department_code' => '403.1.1',
            'status' => 'active',
            'employment_seq' => 1,
        ]);

        ProcessTarget::create([
            'department_code' => '403.1.1',
            'process_name' => 'Distribusi FL',
            'month' => (int) date('n'),
            'year' => (int) date('Y'),
            'target_qty' => 700, // 100 pcs/hour for 7 hours (25200s)
        ]);
    }

    public function test_migration_preserves_legacy_records_and_updates_schema(): void
    {
        $this->assertTrue(Schema::hasColumn('md_heat_numbers_mirror', 'traveler_number'));
        $this->assertTrue(Schema::hasColumn('md_heat_numbers_mirror', 'heat_date'));
        $this->assertTrue(Schema::hasColumn('md_heat_numbers_mirror', 'created_at'));
        $this->assertTrue(Schema::hasColumn('md_heat_numbers_mirror', 'updated_at'));

        $legacy = DB::table('md_heat_numbers_mirror')->where('heat_number', 'HN-LEGACY-001')->first();
        $this->assertNotNull($legacy);
        $this->assertNull($legacy->traveler_number);
        $this->assertSame('FL-OLD-01', $legacy->item_code);
        $this->assertSame(50, (int) $legacy->cor_qty);
    }

    public function test_sync_pulls_traveler_number_and_all_kitir_fields(): void
    {
        DB::connection('master')->table('md_heat_numbers')->insert([
            'traveler_number' => 'KTR-20261223-0001',
            'kode_produksi' => 'KP-2026-01',
            'heat_date' => '2026-12-23',
            'heat_number' => 'HN-1001',
            'item_code' => 'FL-100',
            'item_name' => 'Flange 4 Inch',
            'cor_qty' => 120,
            'size' => '4"',
            'customer' => 'PT Maju',
            'line' => 'LINE 1',
            'status' => 'active',
            'created_at' => '2026-12-23 08:00:00',
            'updated_at' => '2026-12-23 08:00:00',
        ]);

        $exitCode = Artisan::call('pull:master-heat-numbers');
        $this->assertSame(0, $exitCode);

        $mirror = MdHeatNumberMirror::where('traveler_number', 'KTR-20261223-0001')->first();
        $this->assertNotNull($mirror);
        $this->assertSame('HN-1001', $mirror->heat_number);
        $this->assertSame('KP-2026-01', $mirror->kode_produksi);
        $this->assertSame('2026-12-23', $mirror->heat_date->format('Y-m-d'));
        $this->assertSame('FL-100', $mirror->item_code);
        $this->assertSame('Flange 4 Inch', $mirror->item_name);
        $this->assertSame(120, $mirror->cor_qty);
        $this->assertSame('4"', $mirror->size);
        $this->assertSame('PT Maju', $mirror->customer);
        $this->assertSame('LINE 1', $mirror->line);
        $this->assertSame('active', $mirror->status);
    }

    public function test_sync_supports_pfktr_with_null_item_code(): void
    {
        DB::connection('master')->table('md_heat_numbers')->insert([
            'traveler_number' => 'PFKTR-20261223-0001',
            'kode_produksi' => 'KP-FIT-01',
            'heat_date' => '2026-12-23',
            'heat_number' => 'HN-FIT-01',
            'item_code' => null,
            'item_name' => 'Elbow 90 Deg 3 Inch',
            'cor_qty' => 85,
            'size' => '3"',
            'customer' => null,
            'line' => '2',
            'status' => 'active',
            'created_at' => '2026-12-23 09:00:00',
            'updated_at' => '2026-12-23 09:00:00',
        ]);

        $exitCode = Artisan::call('pull:master-heat-numbers');
        $this->assertSame(0, $exitCode);

        $mirror = MdHeatNumberMirror::where('traveler_number', 'PFKTR-20261223-0001')->first();
        $this->assertNotNull($mirror);
        $this->assertNull($mirror->item_code);
        $this->assertSame('Elbow 90 Deg 3 Inch', $mirror->item_name);
        $this->assertSame(85, $mirror->cor_qty);
    }

    public function test_sync_allows_multiple_kitirs_with_same_heat_number_and_different_traveler_numbers(): void
    {
        DB::connection('master')->table('md_heat_numbers')->insert([
            [
                'traveler_number' => 'KTR-20261223-0010',
                'heat_number' => 'HN-SHARED-99',
                'item_code' => 'FL-SHARED',
                'item_name' => 'Flange Shared',
                'cor_qty' => 40,
                'status' => 'active',
                'created_at' => '2026-12-23 09:00:00',
                'updated_at' => '2026-12-23 09:00:00',
            ],
            [
                'traveler_number' => 'KTR-20261223-0011',
                'heat_number' => 'HN-SHARED-99',
                'item_code' => 'FL-SHARED',
                'item_name' => 'Flange Shared',
                'cor_qty' => 60,
                'status' => 'active',
                'created_at' => '2026-12-23 09:05:00',
                'updated_at' => '2026-12-23 09:05:00',
            ],
        ]);

        Artisan::call('pull:master-heat-numbers');

        $records = MdHeatNumberMirror::where('heat_number', 'HN-SHARED-99')->orderBy('traveler_number')->get();
        $this->assertCount(2, $records);
        $this->assertSame('KTR-20261223-0010', $records[0]->traveler_number);
        $this->assertSame(40, $records[0]->cor_qty);
        $this->assertSame('KTR-20261223-0011', $records[1]->traveler_number);
        $this->assertSame(60, $records[1]->cor_qty);
    }

    public function test_repeated_sync_is_idempotent_and_reports_summary_counts(): void
    {
        DB::connection('master')->table('md_heat_numbers')->insert([
            'traveler_number' => 'KTR-20261223-0020',
            'heat_number' => 'HN-IDEMP-01',
            'item_code' => 'FL-200',
            'item_name' => 'Flange Idempotent',
            'cor_qty' => 30,
            'status' => 'active',
            'created_at' => '2026-12-23 10:00:00',
            'updated_at' => '2026-12-23 10:00:00',
        ]);

        Artisan::call('pull:master-heat-numbers');
        $firstOutput = Artisan::output();
        $this->assertStringContainsString('Created: 1', $firstOutput);

        // Second run with no changes
        Artisan::call('pull:master-heat-numbers');
        $secondOutput = Artisan::output();
        $this->assertStringContainsString('Created: 0, Updated: 0, Deactivated: 0, Unchanged: 1', $secondOutput);
        $this->assertSame(1, MdHeatNumberMirror::where('traveler_number', 'KTR-20261223-0020')->count());
    }

    public function test_source_updates_and_inactive_status_are_synced_without_deleting(): void
    {
        DB::connection('master')->table('md_heat_numbers')->insert([
            'traveler_number' => 'KTR-20261223-0030',
            'heat_number' => 'HN-UPD-01',
            'item_code' => 'FL-300',
            'item_name' => 'Flange Initial',
            'cor_qty' => 50,
            'status' => 'active',
            'created_at' => '2026-12-23 10:00:00',
            'updated_at' => '2026-12-23 10:00:00',
        ]);

        Artisan::call('pull:master-heat-numbers');

        // Update item_name & cor_qty
        DB::connection('master')->table('md_heat_numbers')
            ->where('traveler_number', 'KTR-20261223-0030')
            ->update([
                'item_name' => 'Flange Revised',
                'cor_qty' => 75,
                'updated_at' => '2026-12-23 11:00:00',
            ]);

        Artisan::call('pull:master-heat-numbers');
        $this->assertStringContainsString('Updated: 1', Artisan::output());

        $mirror = MdHeatNumberMirror::where('traveler_number', 'KTR-20261223-0030')->first();
        $this->assertSame('Flange Revised', $mirror->item_name);
        $this->assertSame(75, $mirror->cor_qty);
        $this->assertSame('active', $mirror->status);

        // Deactivate in MasterDataKPI
        DB::connection('master')->table('md_heat_numbers')
            ->where('traveler_number', 'KTR-20261223-0030')
            ->update([
                'status' => 'inactive',
                'updated_at' => '2026-12-23 12:00:00',
            ]);

        Artisan::call('pull:master-heat-numbers');
        $this->assertStringContainsString('Deactivated: 1', Artisan::output());

        $mirror->refresh();
        $this->assertSame('inactive', $mirror->status);
    }

    public function test_local_mirror_data_is_preserved_when_master_connection_fails(): void
    {
        // Confirm legacy active record exists
        $before = MdHeatNumberMirror::where('heat_number', 'HN-LEGACY-001')->first();
        $this->assertNotNull($before);
        $this->assertSame('active', $before->status);

        // Break master connection
        config(['database.connections.master' => [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => '33999',
            'database' => 'nonexistent_db',
            'username' => 'invalid',
            'password' => 'invalid',
        ]]);
        DB::purge('master');

        $exitCode = Artisan::call('pull:master-heat-numbers');
        $this->assertSame(1, $exitCode);

        $after = MdHeatNumberMirror::where('heat_number', 'HN-LEGACY-001')->first();
        $this->assertNotNull($after);
        $this->assertSame('active', $after->status);
    }

    public function test_legacy_records_without_traveler_number_are_preserved_and_null_item_codes_do_not_collide(): void
    {
        // Two distinct legacy records in master with traveler_number = NULL and item_code = NULL
        DB::connection('master')->table('md_heat_numbers')->insert([
            [
                'traveler_number' => null,
                'kode_produksi' => 'KP-LEG-A',
                'heat_number' => 'HN-LEG-NULL',
                'item_code' => null,
                'item_name' => 'Legacy Fitting A',
                'cor_qty' => 20,
                'status' => 'active',
                'created_at' => '2026-01-10 08:00:00',
                'updated_at' => '2026-01-10 08:00:00',
            ],
            [
                'traveler_number' => null,
                'kode_produksi' => 'KP-LEG-B',
                'heat_number' => 'HN-LEG-NULL',
                'item_code' => null,
                'item_name' => 'Legacy Fitting B',
                'cor_qty' => 35,
                'status' => 'active',
                'created_at' => '2026-01-10 08:05:00',
                'updated_at' => '2026-01-10 08:05:00',
            ],
        ]);

        Artisan::call('pull:master-heat-numbers');

        // Pre-existing HN-LEGACY-001 must remain untouched without fake traveler_number
        $preExisting = MdHeatNumberMirror::where('heat_number', 'HN-LEGACY-001')->first();
        $this->assertNotNull($preExisting);
        $this->assertNull($preExisting->traveler_number);

        // Both NULL item_code legacy records must coexist without overwriting each other
        $nullItemLegacies = MdHeatNumberMirror::where('heat_number', 'HN-LEG-NULL')->orderBy('item_name')->get();
        $this->assertCount(2, $nullItemLegacies);
        $this->assertSame('Legacy Fitting A', $nullItemLegacies[0]->item_name);
        $this->assertSame(20, $nullItemLegacies[0]->cor_qty);
        $this->assertSame('Legacy Fitting B', $nullItemLegacies[1]->item_name);
        $this->assertSame(35, $nullItemLegacies[1]->cor_qty);
    }

    public function test_existing_netto_production_logging_dashboard_and_daily_report_have_no_regression(): void
    {
        $processTarget = ProcessTarget::first();

        $response = $this->actingAs($this->nettoUser)->post(route('production.store'), [
            'production_date' => date('Y-m-d'),
            'shift' => '1',
            'operator_code' => 'OP-NT-01',
            'machine_code' => 'NTM-01',
            'process_id' => $processTarget->id,
            'process_name' => $processTarget->process_name,
            'time_start' => '07:00',
            'time_end' => '14:00', // 7 hours = 25200 seconds -> target_qty = 700
            'actual_qty' => 630,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $log = ProductionLog::first();
        $this->assertNotNull($log);
        // Critical backward-compatibility check: item_code stores normalized process_name
        $this->assertSame('DISTRIBUSI FL', $log->item_code);
        $this->assertSame(700, (int) $log->target_qty);
        $this->assertSame(630, (int) $log->actual_qty);
        $this->assertEquals(90.0, (float) $log->achievement_percent);

        $dailyKpi = DailyKpiOperator::where('operator_code', 'OP-NT-01')->first();
        $this->assertNotNull($dailyKpi);
        $this->assertEquals(90.0, (float) $dailyKpi->kpi_percent);

        // Regression check: Dashboard & Daily Report
        $dashboardRes = $this->actingAs($this->nettoUser)->get(route('dashboard'));
        $dashboardRes->assertStatus(200);

        $dailyIndexRes = $this->actingAs($this->nettoUser)->get(route('daily_report.operator.index'));
        $dailyIndexRes->assertStatus(200);

        $dailyShowRes = $this->actingAs($this->nettoUser)->get(route('daily_report.operator.show', date('Y-m-d')));
        $dailyShowRes->assertStatus(200);
    }
}
