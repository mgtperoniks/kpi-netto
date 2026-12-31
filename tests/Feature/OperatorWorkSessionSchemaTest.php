<?php

namespace Tests\Feature;

use App\Models\OperatorWorkInterval;
use App\Models\OperatorWorkSession;
use App\Models\OperatorWorkSessionItem;
use App\Models\ProductionClaim;
use App\Models\ProductionLog;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class OperatorWorkSessionSchemaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('production_logs');
        Schema::dropIfExists('production_claims');
        Schema::dropIfExists('operator_work_session_items');
        Schema::dropIfExists('operator_work_intervals');
        Schema::dropIfExists('operator_work_sessions');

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

        // Minimal baseline matching production_claims and production_logs before Phase 2A migration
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

        $migration = require base_path('database/migrations/2026_12_31_000001_create_operator_work_sessions_tables.php');
        $migration->up();
    }

    public function test_phase_2a_migration_creates_tables_columns_and_relations(): void
    {
        $this->assertTrue(Schema::hasTable('operator_work_sessions'));
        $this->assertTrue(Schema::hasTable('operator_work_intervals'));
        $this->assertTrue(Schema::hasTable('operator_work_session_items'));

        $this->assertTrue(Schema::hasColumns('production_claims', ['work_session_id', 'work_session_item_id', 'time_start', 'time_end']));
        $this->assertTrue(Schema::hasColumns('production_logs', ['work_session_id', 'work_session_interval_id']));

        $session = OperatorWorkSession::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'production_date' => '2026-12-31',
            'operator_code' => 'heru',
            'process_name' => 'Potong Resibon',
            'status' => OperatorWorkSession::STATUS_DRAFT,
            'created_by' => 10,
            'created_by_name' => 'SPV Flange',
        ]);

        $interval = OperatorWorkInterval::create([
            'work_session_id' => $session->id,
            'start_at' => '2026-12-31 07:00:00',
            'end_at' => '2026-12-31 10:00:00',
            'work_seconds' => 10800,
        ]);

        $item = OperatorWorkSessionItem::create([
            'work_session_id' => $session->id,
            'traveler_number' => 'KTR-20261231-0001',
            'heat_number' => 'H31122601',
            'item_code' => 'FL-01',
            'item_name' => 'FLANGE 2 INCH',
            'reference_qty' => 100,
            'actual_ok_qty' => 100,
            'reject_qty' => 0,
        ]);

        // Nullable time_start / time_end on session-linked ProductionClaim
        $claim = ProductionClaim::withoutGlobalScopes()->create([
            'work_session_id' => $session->id,
            'work_session_item_id' => $item->id,
            'department_code' => '403.1.1',
            'traveler_number' => $item->traveler_number,
            'heat_number' => $item->heat_number,
            'production_date' => '2026-12-31',
            'process_name' => 'Potong Resibon',
            'operator_code' => 'heru',
            'time_start' => null,
            'time_end' => null,
            'work_hours' => 0,
            'reference_qty' => 100,
            'actual_ok_qty' => 100,
            'reject_qty' => 0,
            'status' => 'submitted',
            'idempotency_key' => (string) Str::uuid(),
            'created_by' => 10,
        ]);

        $log = ProductionLog::withoutGlobalScopes()->create([
            'work_session_id' => $session->id,
            'work_session_interval_id' => $interval->id,
            'department_code' => '403.1.1',
            'production_date' => '2026-12-31',
            'operator_code' => 'heru',
            'item_code' => 'POTONG RESIBON',
            'time_start' => '07:00',
            'time_end' => '10:00',
            'work_hours' => 3.00,
            'target_qty' => 300,
            'actual_qty' => 0,
            'achievement_percent' => 0,
        ]);

        $this->assertSame(3.0, $interval->work_hours);
        $this->assertTrue($session->intervals->contains($interval));
        $this->assertTrue($session->items->contains($item));
        $this->assertTrue($session->claims->contains($claim));
        $this->assertTrue($session->productionLogs->contains($log));
        $this->assertSame($session->id, $claim->workSession->id);
        $this->assertSame($item->id, $claim->workSessionItem->id);
        $this->assertSame($claim->id, $item->claim->id);
        $this->assertSame($log->id, $interval->productionLog->id);
    }

    public function test_unique_traveler_per_session_allows_same_traveler_in_other_session(): void
    {
        $session1 = OperatorWorkSession::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'production_date' => '2026-12-31',
            'operator_code' => 'heru',
            'process_name' => 'Potong Resibon',
            'status' => OperatorWorkSession::STATUS_DRAFT,
            'created_by' => 10,
        ]);

        $session2 = OperatorWorkSession::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'production_date' => '2026-12-31',
            'operator_code' => 'ozi',
            'process_name' => 'Gerinda',
            'status' => OperatorWorkSession::STATUS_DRAFT,
            'created_by' => 10,
        ]);

        OperatorWorkSessionItem::create([
            'work_session_id' => $session1->id,
            'traveler_number' => 'KTR-20261231-0001',
            'heat_number' => 'H31122601',
            'reference_qty' => 100,
            'actual_ok_qty' => 100,
            'reject_qty' => 0,
        ]);

        // Same traveler in a different session succeeds
        $otherItem = OperatorWorkSessionItem::create([
            'work_session_id' => $session2->id,
            'traveler_number' => 'KTR-20261231-0001',
            'heat_number' => 'H31122601',
            'reference_qty' => 100,
            'actual_ok_qty' => 100,
            'reject_qty' => 0,
        ]);
        $this->assertNotNull($otherItem->id);

        // Duplicate traveler in same session must fail
        $this->expectException(QueryException::class);
        OperatorWorkSessionItem::create([
            'work_session_id' => $session1->id,
            'traveler_number' => 'KTR-20261231-0001',
            'heat_number' => 'H31122601',
            'reference_qty' => 100,
            'actual_ok_qty' => 100,
            'reject_qty' => 0,
        ]);
    }

    public function test_submitted_session_cannot_be_deleted_directly(): void
    {
        $session = OperatorWorkSession::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'production_date' => '2026-12-31',
            'operator_code' => 'heru',
            'process_name' => 'Potong Resibon',
            'status' => OperatorWorkSession::STATUS_SUBMITTED,
            'created_by' => 10,
        ]);

        $this->expectException(RuntimeException::class);
        $session->delete();
    }

    public function test_migration_down_reverts_cleanly(): void
    {
        $migration = require base_path('database/migrations/2026_12_31_000001_create_operator_work_sessions_tables.php');
        $migration->down();

        $this->assertFalse(Schema::hasTable('operator_work_session_items'));
        $this->assertFalse(Schema::hasTable('operator_work_intervals'));
        $this->assertFalse(Schema::hasTable('operator_work_sessions'));
        $this->assertFalse(Schema::hasColumn('production_claims', 'work_session_id'));
        $this->assertFalse(Schema::hasColumn('production_logs', 'work_session_id'));
    }
}
