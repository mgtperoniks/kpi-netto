<?php

namespace Tests\Feature;

use App\Models\ClaimAuditLog;
use App\Models\DailyKpiOperator;
use App\Models\DailyLock;
use App\Models\MdHeatNumberMirror;
use App\Models\MdMachineMirror;
use App\Models\MdOperatorMirror;
use App\Models\ProcessTarget;
use App\Models\ProductionClaim;
use App\Models\ProductionLog;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductionClaimTest extends TestCase
{
    protected User $spvUser;
    protected User $mrUser;
    protected User $auditorUser;
    protected ProcessTarget $procBlasting;
    protected ProcessTarget $procGerinda;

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

        Schema::connection('master')->dropIfExists('md_departments');
        Schema::connection('master')->create('md_departments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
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

        // Run actual Phase 3 migrations
        $mClaims = require database_path('migrations/2026_12_23_000002_create_production_claims_table.php');
        $mClaims->down();
        $mClaims->up();

        $mAudit = require database_path('migrations/2026_12_23_000003_create_claim_audit_logs_table.php');
        $mAudit->down();
        $mAudit->up();
    }

    protected function seedTestingData(): void
    {
        $this->spvUser = User::create([
            'name' => 'SPV Netto',
            'email' => 'spvnetto@peroniks.com',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'department_code' => '403.1.1',
        ]);

        $this->mrUser = User::create([
            'name' => 'MR Peroni',
            'email' => 'mr@peroniks.com',
            'password' => bcrypt('secret'),
            'role' => 'mr',
            'department_code' => '403.1.1',
        ]);

        $this->auditorUser = User::create([
            'name' => 'Auditor',
            'email' => 'auditor@peroniks.com',
            'password' => bcrypt('secret'),
            'role' => 'auditor',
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

        MdOperatorMirror::create([
            'code' => 'OP-NT-02',
            'name' => 'Siti Netto',
            'department_code' => '403.1.1',
            'status' => 'active',
            'employment_seq' => 2,
        ]);

        $this->procBlasting = ProcessTarget::create([
            'department_code' => '403.1.1',
            'process_name' => 'BLASTING FL',
            'month' => (int) date('n'),
            'year' => (int) date('Y'),
            'target_qty' => 700,
        ]);

        $this->procGerinda = ProcessTarget::create([
            'department_code' => '403.1.1',
            'process_name' => 'GERINDA KASAR FL',
            'month' => (int) date('n'),
            'year' => (int) date('Y'),
            'target_qty' => 500,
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

        MdHeatNumberMirror::create([
            'traveler_number' => 'KTR-20261223-0099',
            'heat_number' => 'HN-9999',
            'item_code' => 'FL-999',
            'item_name' => 'Flange Inactive',
            'cor_qty' => 50,
            'status' => 'inactive',
        ]);
    }

    public function test_valid_claim_creation_records_audit_trail_and_leaves_production_logs_and_mirror_untouched(): void
    {
        $res = $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-01',
            'time_start' => '23:00',
            'time_end' => '07:00', // Cross-day shift = 8.0 hours
            'actual_ok_qty' => 95,
            'reject_qty' => 5,
            'reject_reason' => 'Keropos',
            'idempotency_key' => 'key-valid-001',
        ]);

        $res->assertStatus(201)->assertJson(['success' => true, 'duplicate' => false]);

        $claim = ProductionClaim::first();
        $this->assertNotNull($claim);
        $this->assertSame('submitted', $claim->status);
        $this->assertSame(100, $claim->reference_qty);
        $this->assertSame(95, $claim->actual_ok_qty);
        $this->assertSame(5, $claim->reject_qty);
        $this->assertEquals(8.0, $claim->work_hours);

        // Audit trail created
        $audit = ClaimAuditLog::where('production_claim_id', $claim->id)->first();
        $this->assertNotNull($audit);
        $this->assertSame('created', $audit->action);
        $this->assertSame($this->spvUser->id, $audit->actor_id);

        // Decision 1: production_logs, daily_kpi_operator, and mirror cor_qty MUST remain untouched
        $this->assertSame(0, ProductionLog::count());
        $this->assertSame(0, DailyKpiOperator::count());
        $this->assertSame(100, MdHeatNumberMirror::where('traveler_number', 'KTR-20261223-0001')->value('cor_qty'));
    }

    public function test_multi_operator_and_multi_process_claims_track_cumulative_per_process(): void
    {
        // Operator 1 claims 60 on BLASTING FL
        $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-01',
            'time_start' => '07:00',
            'time_end' => '10:00',
            'actual_ok_qty' => 60,
            'reject_qty' => 0,
            'idempotency_key' => 'key-multi-1',
        ])->assertStatus(201);

        // Operator 2 claims 40 on BLASTING FL (cumulative = 100 <= 100, no override needed)
        $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-02',
            'time_start' => '10:00',
            'time_end' => '12:00',
            'actual_ok_qty' => 40,
            'reject_qty' => 0,
            'idempotency_key' => 'key-multi-2',
        ])->assertStatus(201);

        // Same kitir claimed on GERINDA KASAR FL for 100 pcs (per-process cumulative = 100 <= 100, allowed without override)
        $resProc2 = $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procGerinda->id,
            'operator_code' => 'OP-NT-01',
            'time_start' => '13:00',
            'time_end' => '16:00',
            'actual_ok_qty' => 100,
            'reject_qty' => 0,
            'idempotency_key' => 'key-multi-3',
        ]);
        $resProc2->assertStatus(201);

        $this->assertSame(3, ProductionClaim::count());
    }

    public function test_override_requires_reason_when_cumulative_ok_exceeds_reference_qty(): void
    {
        // Initial 80 pcs
        $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-01',
            'time_start' => '07:00',
            'time_end' => '11:00',
            'actual_ok_qty' => 80,
            'idempotency_key' => 'key-ovr-1',
        ])->assertStatus(201);

        // Next 30 pcs -> cumulative 110 > 100 without override_reason -> MUST FAIL 422
        $failRes = $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-02',
            'time_start' => '11:00',
            'time_end' => '13:00',
            'actual_ok_qty' => 30,
            'idempotency_key' => 'key-ovr-2',
        ]);
        $failRes->assertStatus(422)->assertJsonValidationErrors(['override_reason']);

        // With override_reason -> SUCCEEDS
        $okRes = $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-02',
            'time_start' => '11:00',
            'time_end' => '13:00',
            'actual_ok_qty' => 30,
            'override_reason' => 'Tambahan sisa batch sebelumnya',
            'idempotency_key' => 'key-ovr-3',
        ]);
        $okRes->assertStatus(201);
    }

    public function test_negative_quantities_inactive_kitir_and_not_found_kitir_are_rejected(): void
    {
        // Negative qty
        $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-01',
            'time_start' => '07:00',
            'time_end' => '09:00',
            'actual_ok_qty' => -5,
            'idempotency_key' => 'key-neg-1',
        ])->assertStatus(422);

        // Inactive kitir
        $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0099',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-01',
            'time_start' => '07:00',
            'time_end' => '09:00',
            'actual_ok_qty' => 10,
            'idempotency_key' => 'key-inact-1',
        ])->assertStatus(422);

        // Unknown traveler_number
        $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-UNKNOWN-999',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-01',
            'time_start' => '07:00',
            'time_end' => '09:00',
            'actual_ok_qty' => 10,
            'idempotency_key' => 'key-unk-1',
        ])->assertStatus(422);
    }

    public function test_idempotency_key_prevents_double_submission(): void
    {
        $payload = [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-01',
            'time_start' => '07:00',
            'time_end' => '09:00',
            'actual_ok_qty' => 50,
            'idempotency_key' => 'same-uuid-12345',
        ];

        $first = $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), $payload);
        $first->assertStatus(201)->assertJson(['duplicate' => false]);

        $second = $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), $payload);
        $second->assertStatus(200)->assertJson(['duplicate' => true]);

        $this->assertSame(1, ProductionClaim::count());
        $this->assertSame(1, ClaimAuditLog::count());
    }

    public function test_correction_and_cancellation_require_reason_record_audit_and_respect_status(): void
    {
        $createRes = $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-01',
            'time_start' => '07:00',
            'time_end' => '09:00',
            'actual_ok_qty' => 50,
            'idempotency_key' => 'key-corr-1',
        ]);
        $claimId = $createRes->json('claim.id');

        // Correct by MR
        $corrRes = $this->actingAs($this->mrUser)->putJson(route('production.claims.correct', $claimId), [
            'actual_ok_qty' => 55,
            'reject_qty' => 2,
            'correction_reason' => 'Revisi hasil hitung ulang',
        ]);
        $corrRes->assertStatus(200)->assertJsonPath('claim.status', 'corrected');

        // Cannot cancel a claim that is no longer 'submitted'
        $this->actingAs($this->mrUser)->postJson(route('production.claims.cancel', $claimId), [
            'cancel_reason' => 'Coba batalkan',
        ])->assertStatus(422);

        // Create second submitted claim and cancel it (soft-cancel, no hard delete)
        $create2 = $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-02',
            'time_start' => '09:00',
            'time_end' => '11:00',
            'actual_ok_qty' => 25,
            'idempotency_key' => 'key-canc-2',
        ]);
        $claim2Id = $create2->json('claim.id');

        $cancelRes = $this->actingAs($this->spvUser)->postJson(route('production.claims.cancel', $claim2Id), [
            'cancel_reason' => 'Salah input operator',
        ]);
        $cancelRes->assertStatus(200)->assertJsonPath('claim.status', 'cancelled');

        // Record still exists (no hard delete), excluded from active per-process sum (55 only, not 55+25)
        $this->assertNotNull(ProductionClaim::find($claim2Id));
        $this->assertSame(55, $cancelRes->json('claim_summary.per_process_totals.BLASTING FL.total_ok_qty'));
        $this->assertSame(2, ClaimAuditLog::where('production_claim_id', $claim2Id)->count());
    }

    public function test_date_lock_and_authorization_are_enforced(): void
    {
        // Unauthenticated
        $this->postJson(route('production.claims.store'), [])->assertStatus(401);

        // Read-only auditor
        $this->actingAs($this->auditorUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-01',
            'time_start' => '07:00',
            'time_end' => '09:00',
            'actual_ok_qty' => 10,
            'idempotency_key' => 'key-aud-1',
        ])->assertStatus(403);

        // Create valid claim today, then lock today's date
        $createRes = $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-01',
            'time_start' => '07:00',
            'time_end' => '09:00',
            'actual_ok_qty' => 10,
            'idempotency_key' => 'key-lock-1',
        ]);
        $claimId = $createRes->json('claim.id');

        \Illuminate\Support\Facades\DB::table('daily_locks')->insert([
            'date' => date('Y-m-d'),
            'is_locked' => true,
            'unlocked_by' => $this->mrUser->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Locked date blocks create, correct, and cancel
        $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-01',
            'time_start' => '09:00',
            'time_end' => '11:00',
            'actual_ok_qty' => 10,
            'idempotency_key' => 'key-lock-2',
        ])->assertStatus(422);

        $this->actingAs($this->mrUser)->putJson(route('production.claims.correct', $claimId), [
            'actual_ok_qty' => 15,
            'correction_reason' => 'Locked test',
        ])->assertStatus(422);

        $this->actingAs($this->mrUser)->postJson(route('production.claims.cancel', $claimId), [
            'cancel_reason' => 'Locked test',
        ])->assertStatus(422);
    }

    public function test_mobile_ui_elements_and_legacy_regression_are_intact(): void
    {
        $page = $this->actingAs($this->spvUser)->get(route('production.create'));
        $page->assertStatus(200);
        $page->assertSee('overflow-x-hidden');
        $page->assertSee('inputmode="numeric"', false);
        $page->assertSee('safe-area-inset-bottom');
        $page->assertSee('Scan QR');
        $page->assertSee('Input Harian (Legacy)');
        $page->assertSee('Simpan Claim Produksi');

        // Legacy production/store + Dashboard + Daily Report + Leaderboard
        $this->actingAs($this->spvUser)->post(route('production.store'), [
            'production_date' => date('Y-m-d'),
            'shift' => '1',
            'operator_code' => 'OP-NT-01',
            'machine_code' => 'NTM-01',
            'process_id' => $this->procBlasting->id,
            'process_name' => $this->procBlasting->process_name,
            'time_start' => '07:00',
            'time_end' => '14:00',
            'actual_qty' => 630,
        ])->assertRedirect();

        $log = ProductionLog::first();
        $this->assertSame('BLASTING FL', $log->item_code);
        $this->actingAs($this->spvUser)->get(route('dashboard'))->assertStatus(200);
        $this->actingAs($this->spvUser)->get(route('daily_report.operator.index'))->assertStatus(200);
        $this->actingAs($this->spvUser)->get(route('leaderboard.index'))->assertStatus(200);
    }

    public function test_correction_exceeding_reference_qty_requires_override_and_updates_aggregation(): void
    {
        // Create two claims: 60 + 30 = 90 (ref = 100)
        $c1 = $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-01',
            'time_start' => '07:00',
            'time_end' => '10:00',
            'actual_ok_qty' => 60,
            'idempotency_key' => 'key-ce-1',
        ])->json('claim.id');

        $c2 = $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-02',
            'time_start' => '10:00',
            'time_end' => '12:00',
            'actual_ok_qty' => 30,
            'idempotency_key' => 'key-ce-2',
        ])->json('claim.id');

        // 1. Correction within reference_qty (30 -> 40, total 60+40=100 <= 100) succeeds without override_reason
        $this->actingAs($this->spvUser)->putJson(route('production.claims.correct', $c2), [
            'actual_ok_qty' => 40,
            'reject_qty' => 0,
            'correction_reason' => 'Sesuai hitungan ulang',
        ])->assertStatus(200)
          ->assertJsonPath('claim_summary.per_process_totals.BLASTING FL.total_ok_qty', 100);

        // 2. Correction exceeding reference_qty (60 -> 75, total 75+40=115 > 100) without override_reason MUST fail 422
        $this->actingAs($this->spvUser)->putJson(route('production.claims.correct', $c1), [
            'actual_ok_qty' => 75,
            'reject_qty' => 0,
            'correction_reason' => 'Kelebihan batch',
        ])->assertStatus(422)->assertJsonValidationErrors(['override_reason']);

        // Verify c1 remains untouched
        $this->assertSame(60, ProductionClaim::find($c1)->actual_ok_qty);
        $this->assertSame('submitted', ProductionClaim::find($c1)->status);

        // 3. Correction exceeding reference_qty WITH override_reason succeeds and updates aggregation
        $this->actingAs($this->spvUser)->putJson(route('production.claims.correct', $c1), [
            'actual_ok_qty' => 75,
            'reject_qty' => 0,
            'override_reason' => 'Tambahan dari sisa batch sebelumnya',
            'correction_reason' => 'Kelebihan batch terverifikasi',
        ])->assertStatus(200)
          ->assertJsonPath('claim.status', 'corrected')
          ->assertJsonPath('claim.override_reason', 'Tambahan dari sisa batch sebelumnya')
          ->assertJsonPath('claim_summary.per_process_totals.BLASTING FL.total_ok_qty', 115);
    }

    public function test_failed_audit_log_write_rolls_back_claim_correction_atomically(): void
    {
        $claimId = $this->actingAs($this->spvUser)->postJson(route('production.claims.store'), [
            'traveler_number' => 'KTR-20261223-0001',
            'production_date' => date('Y-m-d'),
            'process_id' => $this->procBlasting->id,
            'operator_code' => 'OP-NT-01',
            'time_start' => '07:00',
            'time_end' => '09:00',
            'actual_ok_qty' => 50,
            'idempotency_key' => 'key-atom-1',
        ])->json('claim.id');

        ClaimAuditLog::creating(function () {
            throw new \RuntimeException('Simulated audit log failure');
        });

        try {
            $this->actingAs($this->spvUser)->putJson(route('production.claims.correct', $claimId), [
                'actual_ok_qty' => 80,
                'correction_reason' => 'Harus rollback',
            ])->assertStatus(500);
        } finally {
            ClaimAuditLog::flushEventListeners();
        }

        $claim = ProductionClaim::find($claimId);
        $this->assertSame(50, $claim->actual_ok_qty);
        $this->assertSame('submitted', $claim->status);
        $this->assertSame(1, ClaimAuditLog::where('production_claim_id', $claimId)->count());
    }
}
