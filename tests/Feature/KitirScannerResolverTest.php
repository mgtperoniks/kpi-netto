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
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class KitirScannerResolverTest extends TestCase
{
    protected User $nettoUser;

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
            $table->timestamps();
        });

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

        $mClaims = require database_path('migrations/2026_12_23_000002_create_production_claims_table.php');
        $mClaims->down();
        $mClaims->up();
    }

    protected function seedTestingData(): void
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
            'target_qty' => 700,
        ]);

        MdHeatNumberMirror::create([
            'traveler_number' => 'KTR-20261223-0001',
            'heat_number' => 'HN-1001',
            'kode_produksi' => 'KP-01',
            'heat_date' => '2026-12-23',
            'item_code' => 'FL-100',
            'item_name' => 'Flange 4 Inch',
            'size' => '4"',
            'customer' => 'PT Maju',
            'line' => '1',
            'cor_qty' => 100,
            'status' => 'active',
        ]);

        // PFKTR Fitting with item_code NULL (and non-Flange name, verifying no isFlangeScope restriction)
        MdHeatNumberMirror::create([
            'traveler_number' => 'PFKTR-20261223-0002',
            'heat_number' => 'HN-2002',
            'kode_produksi' => 'KP-02',
            'heat_date' => '2026-12-23',
            'item_code' => null,
            'item_name' => 'Elbow 90 Deg Fitting',
            'size' => '3"',
            'customer' => 'PT Fitting',
            'line' => '2',
            'cor_qty' => 60,
            'status' => 'active',
        ]);

        // Inactive kitir
        MdHeatNumberMirror::create([
            'traveler_number' => 'KTR-20261223-0099',
            'heat_number' => 'HN-9999',
            'item_code' => 'FL-999',
            'item_name' => 'Flange Inactive',
            'cor_qty' => 45,
            'status' => 'inactive',
        ]);
    }

    public function test_unauthenticated_user_cannot_access_resolve_ktr_endpoint(): void
    {
        $webRes = $this->get('/api/resolve/ktr?code=KTR-20261223-0001');
        $webRes->assertRedirect('/login');

        $jsonRes = $this->getJson('/api/resolve/ktr?code=KTR-20261223-0001');
        $jsonRes->assertStatus(401);
    }

    public function test_valid_ktr_and_pfktr_with_null_item_code_resolve_successfully(): void
    {
        $ktrRes = $this->actingAs($this->nettoUser)
            ->getJson(route('api.resolve.ktr', ['code' => 'KTR-20261223-0001']));

        $ktrRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'traveler_number' => 'KTR-20261223-0001',
                    'heat_number' => 'HN-1001',
                    'item_code' => 'FL-100',
                    'item_name' => 'Flange 4 Inch',
                    'line' => 'LINE 1',
                    'cor_qty' => 100,
                    'status' => 'active',
                ],
            ]);

        $fittingUser = User::create([
            'name' => 'SPV Netto Fitting',
            'email' => 'spvfitting@peroniks.com',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'department_code' => '403.2.1',
        ]);

        $pfktrRes = $this->actingAs($fittingUser)
            ->getJson(route('api.resolve.ktr', ['code' => 'PFKTR-20261223-0002']));

        $pfktrRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'traveler_number' => 'PFKTR-20261223-0002',
                    'heat_number' => 'HN-2002',
                    'item_code' => null,
                    'item_name' => 'Elbow 90 Deg Fitting',
                    'line' => 'LINE 2',
                    'cor_qty' => 60,
                    'status' => 'active',
                ],
            ]);
    }

    public function test_manual_input_normalizes_whitespace_and_case(): void
    {
        $fittingUser = User::create([
            'name' => 'SPV Netto Fitting',
            'email' => 'spvfitting2@peroniks.com',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'department_code' => '403.2.1',
        ]);

        $res = $this->actingAs($fittingUser)
            ->getJson(route('api.resolve.ktr', ['code' => '  pfktr-20261223-0002  ']));

        $res->assertStatus(200)
            ->assertJsonPath('data.traveler_number', 'PFKTR-20261223-0002');
    }

    public function test_empty_or_invalid_qr_returns_error(): void
    {
        $emptyRes = $this->actingAs($this->nettoUser)
            ->getJson(route('api.resolve.ktr', ['code' => '   ']));

        $emptyRes->assertStatus(400)
            ->assertJson([
                'success' => false,
                'error_code' => 'EMPTY_CODE',
            ]);

        $invalidRes = $this->actingAs($this->nettoUser)
            ->getJson(route('api.resolve.ktr', ['code' => 'INVALID-QR-PAYLOAD-###']));

        $invalidRes->assertStatus(404)
            ->assertJson([
                'success' => false,
                'error_code' => 'NOT_FOUND',
            ]);
    }

    public function test_heat_number_alone_does_not_resolve_without_matching_traveler_number(): void
    {
        $res = $this->actingAs($this->nettoUser)
            ->getJson(route('api.resolve.ktr', ['code' => 'HN-1001']));

        $res->assertStatus(404)
            ->assertJson([
                'success' => false,
                'error_code' => 'NOT_FOUND',
            ]);
    }

    public function test_inactive_kitir_returns_422_with_status_and_blocks_claim(): void
    {
        $res = $this->actingAs($this->nettoUser)
            ->getJson(route('api.resolve.ktr', ['code' => 'KTR-20261223-0099']));

        $res->assertStatus(422)
            ->assertJson([
                'success' => false,
                'error_code' => 'INACTIVE',
                'data' => [
                    'traveler_number' => 'KTR-20261223-0099',
                    'status' => 'inactive',
                ],
            ]);
    }

    public function test_production_create_page_renders_scanner_manual_fallback_and_claim_placeholder(): void
    {
        $res = $this->actingAs($this->nettoUser)->get(route('production.create'));

        $res->assertStatus(200);
        $res->assertSee('Scan QR');
        $res->assertSee('manual-traveler-input');
        $res->assertSee('scanner-video');
        $res->assertSee('Simpan Claim Produksi');
        $res->assertSee('BarcodeDetector');
        $res->assertSee('confirmSaveClaim');
    }

    public function test_legacy_production_create_and_store_have_no_regression(): void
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
            'time_end' => '14:00',
            'actual_qty' => 630,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $log = ProductionLog::first();
        $this->assertNotNull($log);
        $this->assertSame('DISTRIBUSI FL', $log->item_code);
        $this->assertSame(700, (int) $log->target_qty);
        $this->assertSame(630, (int) $log->actual_qty);

        $dailyKpi = DailyKpiOperator::where('operator_code', 'OP-NT-01')->first();
        $this->assertNotNull($dailyKpi);
        $this->assertEquals(90.0, (float) $dailyKpi->kpi_percent);
    }
}
