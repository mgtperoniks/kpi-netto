<?php

namespace Tests\Feature;

use App\Models\ClaimAuditLog;
use App\Models\MdHeatNumberMirror;
use App\Models\MdOperatorMirror;
use App\Models\OperatorWorkInterval;
use App\Models\OperatorWorkSession;
use App\Models\OperatorWorkSessionItem;
use App\Models\ProcessTarget;
use App\Models\ProductionClaim;
use App\Models\ProductionLog;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class WorkSessionFinalizationTest extends TestCase
{
    private User $spvA;

    private User $spvB;

    private ProcessTarget $procPotong;

    private MdHeatNumberMirror $kitir1;

    private MdHeatNumberMirror $kitir2;

    private MdHeatNumberMirror $kitir3;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.master' => config('database.connections.sqlite')]);
        $this->today = now()->format('Y-m-d');

        $this->createTestSchema();

        $this->spvA = User::create([
            'name' => 'SPV A',
            'email' => 'spv.a@test.local',
            'password' => bcrypt('password'),
            'role' => 'spv',
            'department_code' => '403.1.1',
        ]);

        $this->spvB = User::create([
            'name' => 'SPV B',
            'email' => 'spv.b@test.local',
            'password' => bcrypt('password'),
            'role' => 'spv',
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
            'target_qty' => 700, // 100 pcs/jam for 7h shift
        ]);

        $this->kitir1 = MdHeatNumberMirror::create([
            'traveler_number' => 'KTR-20261231-0001',
            'heat_number' => 'H31122601',
            'item_code' => 'FL-001',
            'item_name' => 'FLANGE 2 INCH',
            'cor_qty' => 100,
            'status' => 'active',
        ]);

        $this->kitir2 = MdHeatNumberMirror::create([
            'traveler_number' => 'KTR-20261231-0002',
            'heat_number' => 'H31122602',
            'item_code' => 'FL-002',
            'item_name' => 'FLANGE 3 INCH',
            'cor_qty' => 200,
            'status' => 'active',
        ]);

        $this->kitir3 = MdHeatNumberMirror::create([
            'traveler_number' => 'KTR-20261231-0003',
            'heat_number' => 'H31122603',
            'item_code' => 'FL-003',
            'item_name' => 'FLANGE 4 INCH',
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

    private function createDraftSessionWith(array $intervals, array $items): int
    {
        $sessionId = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procPotong->id,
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

            if (isset($itemData['actual_ok_qty']) || isset($itemData['reject_qty']) || isset($itemData['override_reason'])) {
                $this->patchJson("/production/work-sessions/{$sessionId}/items/{$itemId}", [
                    'actual_ok_qty' => $itemData['actual_ok_qty'] ?? $addRes->json('item.reference_qty'),
                    'reject_qty' => $itemData['reject_qty'] ?? 0,
                    'reject_reason' => $itemData['reject_reason'] ?? null,
                    'override_reason' => $itemData['override_reason'] ?? null,
                ])->assertStatus(200);
            }
        }

        return $sessionId;
    }

    public function test_1_3_4_5_6_7_submit_single_kitir_single_interval_and_idempotent_retry(): void
    {
        $this->actingAs($this->spvA);

        $sessionId = $this->createDraftSessionWith(
            [['07:00', '10:00']],
            [['traveler_number' => 'KTR-20261231-0001', 'actual_ok_qty' => 95, 'reject_qty' => 5, 'reject_reason' => 'Crack']]
        );

        $submitKey = (string) Str::uuid();
        $res = $this->postJson("/production/work-sessions/{$sessionId}/submit", [
            'idempotency_key' => $submitKey,
        ]);

        $res->assertStatus(201)
            ->assertJson([
                'success' => true,
                'duplicate' => false,
                'session' => [
                    'id' => $sessionId,
                    'status' => 'SUBMITTED',
                    'submitted_by' => $this->spvA->id,
                    'items_count' => 1,
                    'intervals_count' => 1,
                    'total_ok_qty' => 95,
                    'total_reject_qty' => 5,
                    'total_work_hours' => 3.0,
                ],
            ]);

        $this->assertNotNull($res->json('session.submitted_at'));

        // Verify ProductionClaim mapping & nullable times
        $claim = ProductionClaim::withoutGlobalScopes()->where('work_session_id', $sessionId)->first();
        $this->assertNotNull($claim);
        $this->assertSame('KTR-20261231-0001', $claim->traveler_number);
        $this->assertSame('H31122601', $claim->heat_number);
        $this->assertSame('heru', $claim->operator_code);
        $this->assertSame('Potong Resibon', $claim->process_name);
        $this->assertSame($this->today, $claim->production_date->format('Y-m-d'));
        $this->assertSame(95, $claim->actual_ok_qty);
        $this->assertSame(5, $claim->reject_qty);
        $this->assertSame('Crack', $claim->reject_reason);
        $this->assertNull($claim->time_start);
        $this->assertNull($claim->time_end);

        // Verify ClaimAuditLog
        $this->assertDatabaseHas('claim_audit_logs', [
            'production_claim_id' => $claim->id,
            'action' => 'created',
            'actor_id' => $this->spvA->id,
        ]);

        // Verify ProductionLog interval projection (actual_qty = 0)
        $log = ProductionLog::withoutGlobalScopes()->where('work_session_id', $sessionId)->first();
        $this->assertNotNull($log);
        $this->assertNull($log->production_claim_id);
        $this->assertNotNull($log->work_session_interval_id);
        $this->assertSame(0, (int) $log->actual_qty);
        $this->assertEquals(3.0, (float) $log->work_hours);
        $this->assertSame(300, (int) $log->target_qty);

        // 7: Retry submit with same idempotency_key -> 200 duplicate without extra claims/logs
        $this->postJson("/production/work-sessions/{$sessionId}/submit", [
            'idempotency_key' => $submitKey,
        ])->assertStatus(200)->assertJson(['duplicate' => true]);

        $this->assertSame(1, ProductionClaim::withoutGlobalScopes()->count());
        $this->assertSame(1, ProductionLog::withoutGlobalScopes()->count());
    }

    public function test_2_submit_multiple_kitirs_and_multiple_intervals(): void
    {
        $this->actingAs($this->spvA);

        $sessionId = $this->createDraftSessionWith(
            [['07:00', '10:00'], ['14:00', '15:00']],
            [
                ['traveler_number' => 'KTR-20261231-0001', 'actual_ok_qty' => 100],
                ['traveler_number' => 'KTR-20261231-0002', 'actual_ok_qty' => 200],
                ['traveler_number' => 'KTR-20261231-0003', 'actual_ok_qty' => 150],
            ]
        );

        $res = $this->postJson("/production/work-sessions/{$sessionId}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $res->assertStatus(201)
            ->assertJson([
                'session' => [
                    'status' => 'SUBMITTED',
                    'items_count' => 3,
                    'intervals_count' => 2,
                    'total_ok_qty' => 450,
                    'total_work_hours' => 4.0,
                ],
            ]);

        $this->assertSame(3, ProductionClaim::withoutGlobalScopes()->where('work_session_id', $sessionId)->count());

        $logs = ProductionLog::withoutGlobalScopes()->where('work_session_id', $sessionId)->orderBy('time_start')->get();
        $this->assertCount(2, $logs);
        $this->assertSame(0, (int) $logs->sum('actual_qty'));
        $this->assertEquals(4.0, (float) $logs->sum('work_hours'));
        $this->assertSame(400, (int) $logs->sum('target_qty'));
    }

    public function test_8_9_10_11_12_13_submit_guards_and_validation_rejections(): void
    {
        $this->actingAs($this->spvA);

        // 11: Session without intervals rejected
        $noIntervalId = $this->createDraftSessionWith([], [['traveler_number' => 'KTR-20261231-0001']]);
        $this->postJson("/production/work-sessions/{$noIntervalId}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(422);

        // 8: Non-creator SPV B cannot submit SPV A's draft
        $this->actingAs($this->spvB);
        $this->postJson("/production/work-sessions/{$noIntervalId}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(403);

        // 12: Session without items rejected
        $this->actingAs($this->spvA);
        $this->postJson("/production/work-sessions/{$noIntervalId}/cancel")->assertStatus(200);
        $noItemsId = $this->createDraftSessionWith([['07:00', '10:00']], []);
        $this->postJson("/production/work-sessions/{$noItemsId}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(422);

        // 9: Cancelled (non-DRAFT) session cannot be submitted
        $this->postJson("/production/work-sessions/{$noItemsId}/cancel")->assertStatus(200);
        $this->postJson("/production/work-sessions/{$noItemsId}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(422);

        // 10: Locked date rejected
        $validId = $this->createDraftSessionWith(
            [['10:00', '12:00']],
            [['traveler_number' => 'KTR-20261231-0001']]
        );
        \Illuminate\Support\Facades\DB::table('daily_locks')->insert(['date' => $this->today, 'is_locked' => true]);
        $this->postJson("/production/work-sessions/{$validId}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(422);
        \Illuminate\Support\Facades\DB::table('daily_locks')->where('date', $this->today)->delete();

        // 13: Overlapping intervals injected directly in DB are rejected at submit
        OperatorWorkInterval::create([
            'work_session_id' => $validId,
            'start_at' => "{$this->today} 11:00:00",
            'end_at' => "{$this->today} 13:00:00",
            'work_seconds' => 7200,
        ]);
        $this->postJson("/production/work-sessions/{$validId}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(422);
    }

    public function test_14_cumulative_override_enforced_at_submit(): void
    {
        $this->actingAs($this->spvA);

        // Submit 80 first
        $s1 = $this->createDraftSessionWith(
            [['07:00', '09:00']],
            [['traveler_number' => 'KTR-20261231-0001', 'actual_ok_qty' => 80]]
        );
        $this->postJson("/production/work-sessions/{$s1}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Create second session for same traveler with 30 (cumulative 110 > 100) without override_reason
        $s2 = $this->createDraftSessionWith(
            [['09:00', '10:00']],
            [['traveler_number' => 'KTR-20261231-0001']]
        );
        $item = OperatorWorkSessionItem::where('work_session_id', $s2)->first();
        $item->update(['actual_ok_qty' => 30, 'override_reason' => null]);

        $this->postJson("/production/work-sessions/{$s2}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(422);

        // Providing override_reason allows submit
        $item->update(['override_reason' => 'Extra cor from rework']);
        $this->postJson("/production/work-sessions/{$s2}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(201);
    }

    public function test_15_exception_during_projection_rolls_back_entire_transaction(): void
    {
        $this->actingAs($this->spvA);

        $sessionId = $this->createDraftSessionWith(
            [['07:00', '10:00']],
            [['traveler_number' => 'KTR-20261231-0001', 'actual_ok_qty' => 100]]
        );

        ProductionLog::creating(function () {
            throw new RuntimeException('Simulated projection failure');
        });

        $this->postJson("/production/work-sessions/{$sessionId}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(500);

        $this->assertSame('DRAFT', OperatorWorkSession::withoutGlobalScopes()->find($sessionId)->status);
        $this->assertSame(0, ProductionClaim::withoutGlobalScopes()->count());
        $this->assertSame(0, ClaimAuditLog::count());
        $this->assertSame(0, ProductionLog::withoutGlobalScopes()->count());
    }

    public function test_16_17_submitted_session_claim_can_be_corrected_and_cancelled_without_deleting_intervals(): void
    {
        $this->actingAs($this->spvA);

        $sessionId = $this->createDraftSessionWith(
            [['07:00', '10:00'], ['14:00', '15:00']],
            [
                ['traveler_number' => 'KTR-20261231-0001', 'actual_ok_qty' => 100],
                ['traveler_number' => 'KTR-20261231-0002', 'actual_ok_qty' => 200],
            ]
        );

        $this->postJson("/production/work-sessions/{$sessionId}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(201);

        $claims = ProductionClaim::withoutGlobalScopes()->where('work_session_id', $sessionId)->orderBy('id')->get();
        $claim1 = $claims[0];
        $claim2 = $claims[1];

        // 16: Correct claim1 via existing PUT /production/claims/{claim}/correct
        $this->putJson("/production/claims/{$claim1->id}/correct", [
            'actual_ok_qty' => 90,
            'reject_qty' => 10,
            'reject_reason' => 'Burrs',
            'correction_reason' => 'Koreksi hasil sortir QC',
        ])->assertStatus(200);

        $this->assertSame('corrected', $claim1->fresh()->status);
        $this->assertSame(90, $claim1->fresh()->actual_ok_qty);
        $this->assertNull($claim1->fresh()->time_start);

        // 17: Cancel claim2 via existing POST /production/claims/{claim}/cancel -> intervals remain intact
        $this->postJson("/production/claims/{$claim2->id}/cancel", [
            'cancel_reason' => 'Salah scan kitir',
        ])->assertStatus(200);

        $this->assertSame('cancelled', $claim2->fresh()->status);
        $this->assertSame(2, OperatorWorkInterval::where('work_session_id', $sessionId)->count());
        $this->assertSame(2, ProductionLog::withoutGlobalScopes()->where('work_session_id', $sessionId)->count());
    }

    public function test_18_legacy_production_claim_store_still_works(): void
    {
        $this->actingAs($this->spvA);

        $res = $this->postJson('/production/claims/store', [
            'traveler_number' => 'KTR-20261231-0001',
            'production_date' => $this->today,
            'process_id' => $this->procPotong->id,
            'operator_code' => 'heru',
            'time_start' => '07:00',
            'time_end' => '10:00',
            'actual_ok_qty' => 100,
            'reject_qty' => 0,
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $res->assertStatus(201);
        $claimId = $res->json('claim.id');
        $this->assertNull(ProductionClaim::withoutGlobalScopes()->find($claimId)->work_session_id);
        $this->assertDatabaseHas('production_logs', ['production_claim_id' => $claimId]);
    }
}
