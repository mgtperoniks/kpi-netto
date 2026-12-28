<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ManualSyncControllerTest extends TestCase
{
    protected User $nettoUser;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.master' => config('database.connections.sqlite')]);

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

        Schema::dropIfExists('production_logs');
        Schema::create('production_logs', function (Blueprint $table) {
            $table->id();
            $table->string('department_code', 20)->nullable();
            $table->date('production_date');
            $table->string('shift')->nullable();
            $table->string('operator_code');
            $table->string('machine_code');
            $table->string('item_code');
            $table->time('time_start');
            $table->time('time_end');
            $table->decimal('work_hours', 5, 2)->default(0);
            $table->integer('cycle_time_used_sec')->default(0);
            $table->integer('target_qty')->default(0);
            $table->integer('actual_qty')->default(0);
            $table->decimal('achievement_percent', 5, 2)->default(0);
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

        $this->nettoUser = User::create([
            'name' => 'SPV Netto',
            'email' => 'spvnetto@peroniks.com',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'department_code' => '403.1.1',
        ]);
    }

    public function test_manual_sync_reports_success_when_all_commands_exit_zero(): void
    {
        Log::shouldReceive('info')->atLeast()->once();
        Log::shouldReceive('channel')->never();

        Artisan::shouldReceive('call')->times(4)->andReturn(0);
        Artisan::shouldReceive('output')->times(4)->andReturn('OK');

        $response = $this->actingAs($this->nettoUser)
            ->from('/tracking/operator')
            ->post('/api/sync', ['date' => '2026-12-28']);

        $response->assertRedirect('/tracking/operator');
        $response->assertSessionHas('success');
        $response->assertSessionMissing('error');
        $this->assertStringContainsString('pull:master-heat-numbers', session('success'));
    }

    public function test_manual_sync_reports_error_and_never_success_when_any_command_fails(): void
    {
        Artisan::shouldReceive('call')->with('pull:master-items')->once()->andReturn(0);
        Artisan::shouldReceive('call')->with('pull:master-operators')->once()->andReturn(0);
        Artisan::shouldReceive('call')->with('pull:master-machines')->once()->andReturn(0);
        Artisan::shouldReceive('call')->with('pull:master-heat-numbers')->once()->andReturn(1);
        Artisan::shouldReceive('output')->times(4)->andReturn('Aborted');

        $response = $this->actingAs($this->nettoUser)
            ->from('/tracking/operator')
            ->post('/api/sync', ['date' => '2026-12-28']);

        $response->assertRedirect('/tracking/operator');
        $response->assertSessionMissing('success');
        $response->assertSessionHas('error');
        $this->assertStringContainsString('Berhasil: [pull:master-items, pull:master-operators, pull:master-machines]', session('error'));
        $this->assertStringContainsString('Gagal: [pull:master-heat-numbers]', session('error'));
    }

    public function test_manual_sync_falls_back_to_stderr_errors_when_primary_logger_fails(): void
    {
        $stderrLogger = \Mockery::mock(\Psr\Log\LoggerInterface::class);
        $stderrLogger->shouldReceive('info')->atLeast()->once();
        $stderrLogger->shouldReceive('error')->atLeast()->once();

        Log::shouldReceive('info')->andThrow(new \UnexpectedValueException('Permission denied'));
        Log::shouldReceive('error')->andThrow(new \UnexpectedValueException('Permission denied'));
        Log::shouldReceive('channel')->with('stderr_errors')->atLeast()->once()->andReturn($stderrLogger);

        Artisan::shouldReceive('call')->with('pull:master-items')->once()->andReturn(0);
        Artisan::shouldReceive('call')->with('pull:master-operators')->once()->andReturn(0);
        Artisan::shouldReceive('call')->with('pull:master-machines')->once()->andReturn(0);
        Artisan::shouldReceive('call')->with('pull:master-heat-numbers')->once()->andReturn(1);
        Artisan::shouldReceive('output')->times(4)->andReturn('Master DB unreachable');

        $response = $this->actingAs($this->nettoUser)
            ->from('/tracking/operator')
            ->post('/api/sync', ['date' => '2026-12-28']);

        $response->assertRedirect('/tracking/operator');
        $response->assertSessionMissing('success');
        $response->assertSessionHas('error');
        $this->assertStringContainsString('Gagal: [pull:master-heat-numbers]', session('error'));
    }

    public function test_manual_sync_survives_when_both_primary_and_stderr_errors_loggers_fail(): void
    {
        $brokenStderrLogger = \Mockery::mock(\Psr\Log\LoggerInterface::class);
        $brokenStderrLogger->shouldReceive('info')->andThrow(new \RuntimeException('stderr unavailable'));
        $brokenStderrLogger->shouldReceive('error')->andThrow(new \RuntimeException('stderr unavailable'));

        Log::shouldReceive('info')->andThrow(new \UnexpectedValueException('Permission denied'));
        Log::shouldReceive('error')->andThrow(new \UnexpectedValueException('Permission denied'));
        Log::shouldReceive('channel')->with('stderr_errors')->atLeast()->once()->andReturn($brokenStderrLogger);

        Artisan::shouldReceive('call')->times(4)->andReturn(0);
        Artisan::shouldReceive('output')->times(4)->andReturn('OK');

        $response = $this->actingAs($this->nettoUser)
            ->from('/tracking/operator')
            ->post('/api/sync', ['date' => '2026-12-28']);

        $response->assertRedirect('/tracking/operator');
        $response->assertSessionHas('success');
        $response->assertSessionMissing('error');
    }

    public function test_pull_master_heat_numbers_falls_back_to_stderr_errors_and_preserves_root_exception(): void
    {
        config([
            'database.connections.master' => [
                'driver' => 'mysql',
                'host' => '127.0.0.1',
                'port' => '65500',
                'database' => 'nonexistent',
                'username' => 'invalid',
                'password' => 'invalid',
            ],
        ]);
        \Illuminate\Support\Facades\DB::purge('master');

        $stderrLogger = \Mockery::mock(\Psr\Log\LoggerInterface::class);
        $stderrLogger->shouldReceive('error')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                return str_contains($message, '[PullMasterHeatNumbers:ERROR]')
                    && isset($context['primary_log_error'])
                    && $context['primary_log_error'] === 'Permission denied';
            });

        Log::shouldReceive('error')->once()->andThrow(new \UnexpectedValueException('Permission denied'));
        Log::shouldReceive('channel')->with('stderr_errors')->once()->andReturn($stderrLogger);

        $exitCode = Artisan::call('pull:master-heat-numbers');

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('Heat Number synchronization aborted:', Artisan::output());
    }

    public function test_pull_master_heat_numbers_survives_when_both_loggers_fail(): void
    {
        config([
            'database.connections.master' => [
                'driver' => 'mysql',
                'host' => '127.0.0.1',
                'port' => '65500',
                'database' => 'nonexistent',
                'username' => 'invalid',
                'password' => 'invalid',
            ],
        ]);
        \Illuminate\Support\Facades\DB::purge('master');

        $brokenStderrLogger = \Mockery::mock(\Psr\Log\LoggerInterface::class);
        $brokenStderrLogger->shouldReceive('error')->once()->andThrow(new \RuntimeException('stderr unavailable'));

        Log::shouldReceive('error')->once()->andThrow(new \UnexpectedValueException('Permission denied'));
        Log::shouldReceive('channel')->with('stderr_errors')->once()->andReturn($brokenStderrLogger);

        $exitCode = Artisan::call('pull:master-heat-numbers');

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('Heat Number synchronization aborted:', Artisan::output());
    }
}
