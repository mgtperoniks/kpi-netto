<?php

namespace Tests\Feature;

use App\Models\MdHeatNumberMirror;
use App\Models\MdOperatorMirror;
use App\Models\ProcessTarget;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkSessionUiTest extends TestCase
{
    private User $spvFitting;

    private User $guestUser;

    private User $managerUser;

    private ProcessTarget $procGerinda;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.master' => config('database.connections.sqlite')]);
        $this->today = now()->format('Y-m-d');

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
            'department_code' => '403.2.1',
        ]);

        $this->managerUser = User::create([
            'name' => 'Manager',
            'email' => 'manager@test.local',
            'password' => bcrypt('password'),
            'role' => 'manager',
            'department_code' => '403.2.1',
        ]);

        MdOperatorMirror::create([
            'code' => 'heru',
            'name' => 'HERU',
            'department_code' => '403.2.1',
            'status' => 'active',
            'employment_seq' => 1,
        ]);

        $this->procGerinda = ProcessTarget::create([
            'department_code' => '403.2.1',
            'process_name' => 'Gerinda',
            'month' => (int) date('n'),
            'year' => (int) date('Y'),
            'target_qty' => 546,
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

    public function test_work_session_page_renders_for_authorized_spv_and_blocks_readonly_and_manager(): void
    {
        $this->actingAs($this->guestUser);
        $this->get('/production/work-session')->assertStatus(403);

        $this->actingAs($this->managerUser);
        $this->get('/production/work-session')->assertStatus(403);

        $this->actingAs($this->spvFitting);
        $this->get('/production/work-session')
            ->assertStatus(200)
            ->assertSee('Work Session Produksi')
            ->assertSee('Daftar Draft Saya')
            ->assertSee('Session Header')
            ->assertSee('Work Interval')
            ->assertSee('Scan Kitir')
            ->assertSee('Aktifkan Kamera')
            ->assertSee('Tambah Manual')
            ->assertSee('Tutup Kamera')
            ->assertSee('ws-scanner-video')
            ->assertSee('addKitirByCode')
            ->assertSee('startScanner')
            ->assertSee('stopScanner')
            ->assertSee('Kamera Gagal Diaktifkan')
            ->assertSee('Submit Session');

        // Legacy workflow remains accessible
        $this->get('/production/create')->assertStatus(200);
    }

    public function test_end_to_end_work_session_ui_backend_flow(): void
    {
        $this->actingAs($this->spvFitting);

        $this->getJson("/production/work-sessions/lookups?production_date={$this->today}")
            ->assertStatus(200)
            ->assertJsonPath('is_date_locked', false)
            ->assertJsonCount(1, 'operators')
            ->assertJsonCount(1, 'processes');

        $sessionId = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procGerinda->id,
        ])->assertStatus(201)->json('session.id');

        $iv = $this->postJson("/production/work-sessions/{$sessionId}/intervals", [
            'time_start' => '07:00',
            'time_end' => '11:00',
        ])->assertStatus(201)->json('interval');

        $this->putJson("/production/work-sessions/{$sessionId}/intervals/{$iv['id']}", [
            'time_start' => '07:00',
            'time_end' => '10:00',
        ])->assertStatus(200);

        $item1 = $this->postJson("/production/work-sessions/{$sessionId}/items", [
            'traveler_number' => 'PFKTR-001',
        ])->assertStatus(201)->json('item');

        // Duplicate scan returns 200 without adding item
        $this->postJson("/production/work-sessions/{$sessionId}/items", [
            'traveler_number' => 'PFKTR-001',
        ])->assertStatus(200)->assertJson(['duplicate' => true]);

        $item2 = $this->postJson("/production/work-sessions/{$sessionId}/items", [
            'traveler_number' => 'PFKTR-002',
        ])->assertStatus(201)->json('item');

        $this->patchJson("/production/work-sessions/{$sessionId}/items/{$item2['id']}", [
            'actual_ok_qty' => 120,
            'reject_qty' => 5,
            'reject_reason' => 'Porosity',
        ])->assertStatus(200);

        $this->deleteJson("/production/work-sessions/{$sessionId}/items/{$item1['id']}")
            ->assertStatus(200);

        // Draft list & resume
        $this->getJson('/production/work-sessions?status=DRAFT')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1);

        $this->getJson("/production/work-sessions/{$sessionId}")
            ->assertStatus(200)
            ->assertJsonPath('session.items_count', 1)
            ->assertJsonPath('session.total_ok_qty', 120);

        // Submit & verify read-only
        $this->postJson("/production/work-sessions/{$sessionId}/submit", [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(201)->assertJsonPath('session.status', 'SUBMITTED');

        $this->postJson("/production/work-sessions/{$sessionId}/items", [
            'traveler_number' => 'PFKTR-001',
        ])->assertStatus(422);
    }

    public function test_urls_preserve_index_php_prefix_and_ui_contains_safe_error_handling(): void
    {
        $this->actingAs($this->spvFitting);

        // 1. Verify route returns 200 and contains safe error handling strings
        $res = $this->get('/production/work-session');
        $res->assertStatus(200);
        $res->assertSee('Terjadi kesalahan pada server. Silakan hubungi administrator.', false);
        $res->assertSee('Gagal memuat daftar draft. Silakan coba lagi.', false);
        $res->assertSee('Sesi login berakhir atau token keamanan kedaluwarsa.', false);

        // 2. Simulate production subdirectory + index.php root URL and render Blade view
        \Illuminate\Support\Facades\URL::forceRootUrl('http://10.88.8.97/kpi-netto/public/index.php');

        try {
            $html = view('production.work_session', [
                'activeDepartment' => '403.2.1',
                'defaultDate' => $this->today,
            ])->render();

            $this->assertStringContainsString('http://10.88.8.97/kpi-netto/public/index.php/production/work-sessions/lookups', str_replace('\/', '/', $html));
            $this->assertStringContainsString('http://10.88.8.97/kpi-netto/public/index.php/production/work-sessions', str_replace('\/', '/', $html));
            $this->assertStringNotContainsString('http://10.88.8.97/kpi-netto/public/production/work-sessions', str_replace('\/', '/', $html));
        } finally {
            \Illuminate\Support\Facades\URL::forceRootUrl(null);
        }
    }

    public function test_http_422_validation_and_http_500_recovery_with_manual_retry_no_duplicate(): void
    {
        $this->actingAs($this->spvFitting);

        // HTTP 422 validation error when process_id is invalid
        $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => 999999,
        ])->assertStatus(422)->assertJsonValidationErrors(['process_id']);

        // Simulate missing table (HTTP 500) using migration down()
        $migration = require base_path('database/migrations/2026_12_31_000001_create_operator_work_sessions_tables.php');
        $migration->down();

        $this->getJson('/production/work-sessions?status=DRAFT')->assertStatus(500);
        $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procGerinda->id,
        ])->assertStatus(500);

        // Re-run migration and perform manual retry twice -> creates once, resumes on 2nd (no duplicate)
        $migration->up();

        $first = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procGerinda->id,
        ])->assertStatus(201)->assertJson(['resumed' => false]);

        $second = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procGerinda->id,
        ])->assertStatus(200)->assertJson(['resumed' => true]);

        $this->assertSame($first->json('session.id'), $second->json('session.id'));
    }

    public function test_save_to_draft_ui_sync_and_camera_confirmation_controls_are_present(): void
    {
        $this->actingAs($this->spvFitting);

        $this->get('/production/work-session')
            ->assertStatus(200)
            ->assertSee('Simpan ke Draft')
            ->assertSee('saveToDraft()')
            ->assertSee('Draft berhasil disimpan.')
            ->assertSee('draftLoadSeq')
            ->assertSee('retryFailedSaves()')
            ->assertSee('showScanConfirmModal')
            ->assertSee('ditemukan. Tambahkan ke keranjang?')
            ->assertSee('Ya, Tambahkan')
            ->assertSee('Tidak')
            ->assertSee('confirmScannedKitir()')
            ->assertSee('cancelScannedKitir()');
    }

    public function test_save_to_draft_persists_without_creating_claims_and_reopen_loads_all_data(): void
    {
        $this->actingAs($this->spvFitting);

        $sessionId = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procGerinda->id,
        ])->assertStatus(201)->json('session.id');

        $this->postJson("/production/work-sessions/{$sessionId}/intervals", [
            'time_start' => '07:00',
            'time_end' => '10:00',
        ])->assertStatus(201);

        $item = $this->postJson("/production/work-sessions/{$sessionId}/items", [
            'traveler_number' => 'PFKTR-001',
        ])->assertStatus(201)->json('item');

        // Validation failure (missing override_reason when exceeding ref) -> does not succeed, allows retry
        $this->patchJson("/production/work-sessions/{$sessionId}/items/{$item['id']}", [
            'actual_ok_qty' => 150,
            'reject_qty' => 0,
        ])->assertStatus(422);

        // Manual retry with valid qty succeeds
        $this->patchJson("/production/work-sessions/{$sessionId}/items/{$item['id']}", [
            'actual_ok_qty' => 85,
            'reject_qty' => 5,
            'reject_reason' => 'Scratch',
        ])->assertStatus(200);

        // Draft list has exactly 1 draft with accurate totals and metadata
        $draftList = $this->getJson('/production/work-sessions?status=DRAFT')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1);

        $this->assertCount(1, $draftList->json('data'));
        $this->assertSame($sessionId, $draftList->json('data.0.id'));
        $this->assertSame('HERU', $draftList->json('data.0.operator_code'));
        $this->assertSame($this->procGerinda->process_name, $draftList->json('data.0.process_name'));
        $this->assertSame($this->today, $draftList->json('data.0.production_date'));
        $this->assertSame(1, $draftList->json('data.0.intervals_count'));
        $this->assertSame(1, $draftList->json('data.0.items_count'));
        $this->assertSame(85, $draftList->json('data.0.total_ok_qty'));

        // Reopen draft loads saved intervals and kitirs; no ProductionClaim or ProductionLog created yet
        $this->getJson("/production/work-sessions/{$sessionId}")
            ->assertStatus(200)
            ->assertJsonPath('session.status', 'DRAFT')
            ->assertJsonPath('session.intervals_count', 1)
            ->assertJsonPath('session.items_count', 1)
            ->assertJsonPath('session.items.0.actual_ok_qty', 85);

        $this->assertDatabaseCount('production_claims', 0);
        $this->assertDatabaseCount('production_logs', 0);
    }

    public function test_operator_switching_isolates_drafts_and_reopen_preserves_each_operators_data(): void
    {
        $this->actingAs($this->spvFitting);

        MdOperatorMirror::create([
            'code' => 'budi',
            'name' => 'BUDI',
            'department_code' => '403.2.1',
            'status' => 'active',
            'employment_seq' => 2,
        ]);

        // 1. Operator A (heru) creates draft, adds interval and kitir
        $sessionA = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procGerinda->id,
        ])->assertStatus(201)->json('session.id');

        $this->postJson("/production/work-sessions/{$sessionA}/intervals", [
            'time_start' => '07:00',
            'time_end' => '10:00',
        ])->assertStatus(201);

        $itemA = $this->postJson("/production/work-sessions/{$sessionA}/items", [
            'traveler_number' => 'PFKTR-001',
        ])->assertStatus(201)->json('item');

        $this->patchJson("/production/work-sessions/{$sessionA}/items/{$itemA['id']}", [
            'actual_ok_qty' => 70,
            'reject_qty' => 2,
        ])->assertStatus(200);

        // 2. Operator B (budi) creates new draft, adds different interval and kitir
        $sessionB = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'budi',
            'process_id' => $this->procGerinda->id,
        ])->assertStatus(201)->json('session.id');

        $this->assertNotSame($sessionA, $sessionB);

        $this->postJson("/production/work-sessions/{$sessionB}/intervals", [
            'time_start' => '08:00',
            'time_end' => '11:00',
        ])->assertStatus(201);

        $itemB = $this->postJson("/production/work-sessions/{$sessionB}/items", [
            'traveler_number' => 'PFKTR-002',
        ])->assertStatus(201)->json('item');

        $this->patchJson("/production/work-sessions/{$sessionB}/items/{$itemB['id']}", [
            'actual_ok_qty' => 110,
            'reject_qty' => 0,
        ])->assertStatus(200);

        // 3. Draft list has 2 isolated drafts
        $this->getJson('/production/work-sessions?status=DRAFT')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 2);

        // 4. Rapid repeat switch back to Operator A resumes the exact same draft and preserves A's data
        $resumedA = $this->postJson('/production/work-sessions', [
            'production_date' => $this->today,
            'operator_code' => 'heru',
            'process_id' => $this->procGerinda->id,
        ])->assertStatus(200)->assertJson(['resumed' => true]);

        $this->assertSame($sessionA, $resumedA->json('session.id'));

        $this->getJson("/production/work-sessions/{$sessionA}")
            ->assertStatus(200)
            ->assertJsonPath('session.operator_code', 'HERU')
            ->assertJsonPath('session.intervals_count', 1)
            ->assertJsonPath('session.intervals.0.time_start', '07:00')
            ->assertJsonPath('session.intervals.0.time_end', '10:00')
            ->assertJsonPath('session.items_count', 1)
            ->assertJsonPath('session.items.0.traveler_number', 'PFKTR-001')
            ->assertJsonPath('session.items.0.actual_ok_qty', 70);

        $this->getJson("/production/work-sessions/{$sessionB}")
            ->assertStatus(200)
            ->assertJsonPath('session.operator_code', 'BUDI')
            ->assertJsonPath('session.intervals_count', 1)
            ->assertJsonPath('session.intervals.0.time_start', '08:00')
            ->assertJsonPath('session.items_count', 1)
            ->assertJsonPath('session.items.0.traveler_number', 'PFKTR-002')
            ->assertJsonPath('session.items.0.actual_ok_qty', 110);
    }

    public function test_async_race_guard_and_session_mutation_tracking_are_present_in_ui(): void
    {
        $this->actingAs($this->spvFitting);

        $this->get('/production/work-session')
            ->assertStatus(200)
            ->assertSee('sessionSwitchSeq')
            ->assertSee('sessionMutations')
            ->assertSee('trackSessionMutation')
            ->assertSee('flushPendingTimersForSession')
            ->assertSee('${targetSessionId}:${item.id}', false);
    }
}
