<?php

namespace Tests\Feature;

use App\Models\MdHeatNumberMirror;
use App\Models\MdOperatorMirror;
use App\Models\OperatorWorkSession;
use App\Models\ProcessTarget;
use App\Models\ProductionClaim;
use App\Models\ProductionLog;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkSessionControllerTest extends TestCase
{
    private User $spvFlangeA;

    private User $spvFlangeB;

    private User $spvFitting;

    private User $guestUser;

    private ProcessTarget $procPotong;

    private ProcessTarget $procDrilling;

    private MdHeatNumberMirror $kitirKtr1;

    private MdHeatNumberMirror $kitirKtr2;

    private MdHeatNumberMirror $kitirPfktr;

    private MdHeatNumberMirror $kitirInactive;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.master' => config('database.connections.sqlite')]);
        $this->today = now()->format('Y-m-d');

        $this->createTestSchema();

        $this->spvFlangeA = User::create([
            'name' => 'SPV Flange A',
            'email' => 'spv.flange.a@test.local',
            'password' => bcrypt('password'),
            'role' => 'spv',
            'department_code' => '403.1.1',
        ]);

        $this->spvFlangeB = User::create([
            'name' => 'SPV Flange B',
            'email' => 'spv.flange.b@test.local',
            'password' => bcrypt('password'),
            'role' => 'spv',
            'department_code' => '403.1.1',
        ]);

        $this->spvFitting = User::create([
            'name' => 'SPV Fitting',
            'email' => 'spv.fitting@test.local',
            'password' => bcrypt('password'),
            'role' => 'spv',
            'department_code' => '403.2.1',
        ]);

        $this->guestUser = User::create([
            'name' => 'Guest',
            'email' => 'guest@test.local',
            'password' => bcrypt('password'),
            'role' => 'guest',
            'department_code' => '403.1.1',
        ]);

        MdOperatorMirror::create([
            'code' => 'heru',
            'name' => 'HERU',
            'department_code' => '403.1.1',
            'status' => 'active',
            'employment_seq' => 1,
        ]);

        $this->procPotong = ProcessTarget::create([
            'department_code' => '403.1.1',
            'process_name' => 'Potong Resibon',
            'month' => (int) date('n'),
            'year' => (int) date('Y'),
            'target_qty' => 700,
        ]);

        $this->procDrilling = ProcessTarget::create([
            'department_code' => '403.1.1',
            'process_name' => 'Drilling',
            'month' => (int) date('n'),
            'year' => (int) date('Y'),
            'target_qty' => 700,
        ]);

        $this->kitirKtr1 = MdHeatNumberMirror::create([
            'traveler_number' => 'KTR-20261231-0001',
            'heat_number' => 'H31122601',
            'item_code' => 'FL-001',
            'item_name' => 'FLANGE 2 INCH',
            'cor_qty' => 100,
            'status' => 'active',
        ]);

        $this->kitirKtr2 = MdHeatNumberMirror::create([
            'traveler_number' => 'KTR-20261231-0002',
            'heat_number' => 'H31122602',
            'item_code' => 'FL-002',
            'item_name' => 'FLANGE 3 INCH',
            'cor_qty' => 200,
            'status' => 'active',
        ]);

        $this->kitirPfktr = MdHeatNumberMirror::create([
            'traveler_number' => 'PFKTR-20261231-0001',
            'heat_number' => 'PF31122601',
            'item_code' => 'PF-001',
            'item_name' => 'FITTING 1 INCH',
            'cor_qty' => 150,
            'status' => 'active',
        ]);

        $this->kitirInactive = MdHeatNumberMirror::create([
            'traveler_number' => 'KTR-20261231-9999',
            'heat_number' => 'H31122699',
            'item_code' => 'FL-999',
            'item_name' => 'FLANGE VOID',
            'cor_qty' => 50,
            'status' => 'inactive',
        ]);
    }

    private function createTestSchema(): void
    {
        foreach ([
            'audit_logs',
            'production_logs',
            'production_claims',
            'operator_work_session_items',
            'operator_work_intervals',
            'operator_work_sessions',
            'daily_locks',
            'process_targets',
            'md_heat_numbers_mirror',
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

    public function test_1_and_2_create_and_resume_draft_session_without_duplicating(): void
    {
        $this->actingAs($this->spvFlangeA);

        $createRes = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procPotong->id,
        ]);

        $createRes->assertStatus(201)
            ->assertJson(['success' => true, 'resumed' => false]);

        $sessionId = $createRes->json('session.id');

        // Simulate logout and login back in
        auth()->logout();
        $this->actingAs($this->spvFlangeA);

        $resumeRes = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procPotong->id,
        ]);

        $resumeRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'resumed' => true,
                'session' => ['id' => $sessionId, 'status' => 'DRAFT'],
            ]);

        $this->assertSame(1, OperatorWorkSession::withoutGlobalScopes()->count());
    }

    public function test_3_and_16_ownership_isolation_between_spv_accounts(): void
    {
        $this->actingAs($this->spvFlangeA);
        $sessionId = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procPotong->id,
        ])->assertStatus(201)->json('session.id');

        // SPV B creates own separate draft (does NOT take over SPV A's draft)
        $this->actingAs($this->spvFlangeB);
        $resB = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procPotong->id,
        ]);
        $resB->assertStatus(201)->assertJson(['resumed' => false]);
        $this->assertNotSame($sessionId, $resB->json('session.id'));

        // SPV B cannot view, add interval, add item, or cancel SPV A's draft
        $this->getJson("/production/work-sessions/{$sessionId}")->assertStatus(403);
        $this->postJson("/production/work-sessions/{$sessionId}/intervals", [
            'time_start' => '07:00',
            'time_end' => '10:00',
        ])->assertStatus(403);
        $this->postJson("/production/work-sessions/{$sessionId}/items", [
            'traveler_number' => 'KTR-20261231-0001',
        ])->assertStatus(403);
        $this->postJson("/production/work-sessions/{$sessionId}/cancel")->assertStatus(403);
    }

    public function test_4_department_scope_and_readonly_role_enforced(): void
    {
        $this->actingAs($this->guestUser);
        $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procPotong->id,
        ])->assertStatus(403);

        $this->actingAs($this->spvFlangeA);
        $sessionId = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procPotong->id,
        ])->assertStatus(201)->json('session.id');

        // SPV Fitting (403.2.1) cannot access Flange (403.1.1) session
        $this->actingAs($this->spvFitting);
        $this->getJson("/production/work-sessions/{$sessionId}")->assertStatus(403);

        // SPV Fitting cannot scan KTR (403.1.1) into Fitting session, nor use Flange process
        $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procPotong->id,
        ])->assertStatus(422);
    }

    public function test_5_6_7_8_9_interval_crud_overlap_touching_and_cross_midnight(): void
    {
        $this->actingAs($this->spvFlangeA);

        $potongId = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procPotong->id,
        ])->assertStatus(201)->json('session.id');

        $drillingId = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procDrilling->id,
        ])->assertStatus(201)->json('session.id');

        // Add 07:00-10:00 (10800s) to Potong
        $i1Res = $this->postJson("/production/work-sessions/{$potongId}/intervals", [
            'time_start' => '07:00',
            'time_end' => '10:00',
        ])->assertStatus(201);
        $i1Id = $i1Res->json('interval.id');
        $this->assertSame(10800, $i1Res->json('interval.work_seconds'));
        $this->assertEquals(3.0, $i1Res->json('session.total_work_hours'));

        // Touching interval 10:00-14:00 on Drilling (different process, same operator) is ALLOWED
        $this->postJson("/production/work-sessions/{$drillingId}/intervals", [
            'time_start' => '10:00',
            'time_end' => '14:00',
        ])->assertStatus(201);

        // Overlapping 09:00-11:00 on Drilling is REJECTED (overlaps 07:00-10:00 & 10:00-14:00)
        $this->postJson("/production/work-sessions/{$drillingId}/intervals", [
            'time_start' => '09:00',
            'time_end' => '11:00',
        ])->assertStatus(422);

        // Add 14:00-15:00 to Potong -> total 4.0h
        $i2Res = $this->postJson("/production/work-sessions/{$potongId}/intervals", [
            'time_start' => '14:00',
            'time_end' => '15:00',
        ])->assertStatus(201);
        $this->assertEquals(4.0, $i2Res->json('session.total_work_hours'));

        // Update interval 1 from 07:00-10:00 to 08:00-10:00 -> total 3.0h
        $updRes = $this->putJson("/production/work-sessions/{$potongId}/intervals/{$i1Id}", [
            'time_start' => '08:00',
            'time_end' => '10:00',
        ])->assertStatus(200);
        $this->assertEquals(3.0, $updRes->json('session.total_work_hours'));

        // Cross-midnight interval 22:00-02:00 on today blocks 01:00-05:00 on tomorrow
        $this->postJson("/production/work-sessions/{$potongId}/intervals", [
            'time_start' => '22:00',
            'time_end' => '02:00',
        ])->assertStatus(201);

        $tomorrow = now()->addDay()->format('Y-m-d');
        $tomorrowSessionId = $this->postJson('/production/work-sessions', [
            'production_date' => $tomorrow,
            'operator_code' => 'heru',
            'process_id' => $this->procPotong->id,
        ])->assertStatus(201)->json('session.id');

        $this->postJson("/production/work-sessions/{$tomorrowSessionId}/intervals", [
            'time_start' => '01:00',
            'time_end' => '05:00',
        ])->assertStatus(422);

        // Delete interval 1 works cleanly
        $this->deleteJson("/production/work-sessions/{$potongId}/intervals/{$i1Id}")
            ->assertStatus(200);
    }

    public function test_10_11_12_13_14_15_18_19_cart_operations_and_zero_claim_projection(): void
    {
        $this->actingAs($this->spvFlangeA);

        $sessionId = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procPotong->id,
        ])->assertStatus(201)->json('session.id');

        // 10 & 13: Scan valid kitir -> defaults actual_ok_qty = reference_qty (100), reject_qty = 0
        $addRes = $this->postJson("/production/work-sessions/{$sessionId}/items", [
            'traveler_number' => 'KTR-20261231-0001',
        ])->assertStatus(201)
            ->assertJson([
                'success' => true,
                'duplicate' => false,
                'item' => [
                    'traveler_number' => 'KTR-20261231-0001',
                    'reference_qty' => 100,
                    'actual_ok_qty' => 100,
                    'reject_qty' => 0,
                ],
            ]);
        $itemId = $addRes->json('item.id');

        // 11 & 19: Duplicate scan in same session returns idempotent 200 without creating a 2nd row
        $this->postJson("/production/work-sessions/{$sessionId}/items", [
            'traveler_number' => 'ktr-20261231-0001',
        ])->assertStatus(200)
            ->assertJson([
                'success' => true,
                'duplicate' => true,
                'item' => ['id' => $itemId],
            ]);

        // 12: Scan invalid / inactive / wrong-dept kitir is rejected
        $this->postJson("/production/work-sessions/{$sessionId}/items", [
            'traveler_number' => 'KTR-20261231-9999',
        ])->assertStatus(422);
        $this->postJson("/production/work-sessions/{$sessionId}/items", [
            'traveler_number' => 'PFKTR-20261231-0001',
        ])->assertStatus(422);

        // 14: Edit actual & reject (with cumulative override validation when > reference_qty)
        $this->patchJson("/production/work-sessions/{$sessionId}/items/{$itemId}", [
            'actual_ok_qty' => 110,
            'reject_qty' => 2,
            'reject_reason' => 'Porosity',
        ])->assertStatus(422); // missing override_reason

        $this->patchJson("/production/work-sessions/{$sessionId}/items/{$itemId}", [
            'actual_ok_qty' => 80,
            'reject_qty' => 2,
            'reject_reason' => 'Porosity',
        ])->assertStatus(200)
            ->assertJson([
                'item' => ['actual_ok_qty' => 80, 'reject_qty' => 2],
                'session' => ['total_ok_qty' => 80, 'total_reject_qty' => 2],
            ]);

        // Same traveler CAN be scanned into another session (different process)
        $drillingId = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procDrilling->id,
        ])->assertStatus(201)->json('session.id');

        $this->postJson("/production/work-sessions/{$drillingId}/items", [
            'traveler_number' => 'KTR-20261231-0001',
        ])->assertStatus(201);

        // 15: Delete cart item
        $this->deleteJson("/production/work-sessions/{$sessionId}/items/{$itemId}")
            ->assertStatus(200);
        $this->assertDatabaseMissing('operator_work_session_items', ['id' => $itemId]);

        // 18: Zero ProductionClaim and zero ProductionLog created during DRAFT phase
        $this->assertSame(0, ProductionClaim::withoutGlobalScopes()->count());
        $this->assertSame(0, ProductionLog::withoutGlobalScopes()->count());
    }

    public function test_17_submitted_session_rejects_all_mutations(): void
    {
        $this->actingAs($this->spvFlangeA);

        $session = OperatorWorkSession::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_target_id' => $this->procPotong->id,
            'process_name' => 'Potong Resibon',
            'status' => OperatorWorkSession::STATUS_SUBMITTED,
            'created_by' => $this->spvFlangeA->id,
            'created_by_name' => $this->spvFlangeA->name,
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $this->postJson("/production/work-sessions/{$session->id}/intervals", [
            'time_start' => '07:00',
            'time_end' => '10:00',
        ])->assertStatus(422);

        $this->postJson("/production/work-sessions/{$session->id}/items", [
            'traveler_number' => 'KTR-20261231-0001',
        ])->assertStatus(422);

        $this->postJson("/production/work-sessions/{$session->id}/cancel")
            ->assertStatus(422);
    }
}
