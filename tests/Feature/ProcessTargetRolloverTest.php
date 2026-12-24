<?php

namespace Tests\Feature;

use App\Models\ProcessTarget;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProcessTargetRolloverTest extends TestCase
{
    protected User $user4031;
    protected User $user4032;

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

        Schema::dropIfExists('process_targets');
        Schema::create('process_targets', function (Blueprint $table) {
            $table->id();
            $table->string('department_code', 50);
            $table->string('process_name');
            $table->integer('month');
            $table->integer('year');
            $table->integer('target_qty')->default(0);
            $table->timestamps();

            $table->unique(['department_code', 'process_name', 'month', 'year'], 'proc_tgt_dept_proc_mo_yr_unique');
        });

        $this->user4031 = User::create([
            'name' => 'Admin 403.1.1',
            'email' => 'admin4031@peroniks.com',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'department_code' => '403.1.1',
        ]);

        $this->user4032 = User::create([
            'name' => 'Admin 403.2.1',
            'email' => 'admin4032@peroniks.com',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'department_code' => '403.2.1',
        ]);
    }

    protected function seedSeptemberBaseline(): void
    {
        ProcessTarget::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'process_name' => 'BLASTING FL',
            'month' => 9,
            'year' => 2026,
            'target_qty' => 800,
        ]);
        ProcessTarget::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'process_name' => 'Distribusi FL',
            'month' => 9,
            'year' => 2026,
            'target_qty' => 1100,
        ]);
        ProcessTarget::withoutGlobalScopes()->create([
            'department_code' => '403.2.1',
            'process_name' => 'POTONG PF',
            'month' => 9,
            'year' => 2026,
            'target_qty' => 550,
        ]);
    }

    public function test_rollover_next_month_from_valid_baseline(): void
    {
        $this->seedSeptemberBaseline();

        $exit = Artisan::call('targets:rollover', ['--month' => 10, '--year' => 2026]);
        $this->assertSame(0, $exit);

        $this->assertSame(2, ProcessTarget::withoutGlobalScopes()->where('year', 2026)->where('month', 10)->where('department_code', '403.1.1')->count());
        $this->assertSame(1, ProcessTarget::withoutGlobalScopes()->where('year', 2026)->where('month', 10)->where('department_code', '403.2.1')->count());
        $this->assertSame(800, ProcessTarget::withoutGlobalScopes()->where('year', 2026)->where('month', 10)->where('process_name', 'BLASTING FL')->value('target_qty'));
    }

    public function test_rollover_succeeds_when_previous_months_are_empty(): void
    {
        $this->seedSeptemberBaseline();

        // October and November 2026 are empty; December 2026 must still find September 2026 as baseline
        $exit = Artisan::call('targets:rollover', ['--month' => 12, '--year' => 2026]);
        $this->assertSame(0, $exit);

        $output = Artisan::output();
        $this->assertStringContainsString('2026-09', $output);
        $this->assertSame(3, ProcessTarget::withoutGlobalScopes()->where('year', 2026)->where('month', 12)->count());
    }

    public function test_rollover_across_year_boundary_december_2026_to_january_2027(): void
    {
        $this->seedSeptemberBaseline();

        Artisan::call('targets:rollover', ['--month' => 12, '--year' => 2026]);
        $exit = Artisan::call('targets:rollover', ['--month' => 1, '--year' => 2027]);
        $this->assertSame(0, $exit);

        $this->assertSame(3, ProcessTarget::withoutGlobalScopes()->where('year', 2027)->where('month', 1)->count());
        $this->assertSame(1100, ProcessTarget::withoutGlobalScopes()->where('year', 2027)->where('month', 1)->where('process_name', 'Distribusi FL')->value('target_qty'));
    }

    public function test_rollover_is_idempotent_when_run_twice(): void
    {
        $this->seedSeptemberBaseline();

        Artisan::call('targets:rollover', ['--month' => 10, '--year' => 2026]);
        $firstOutput = Artisan::output();
        $this->assertStringContainsString('3 record dibuat, 0 record dilewati', $firstOutput);

        Artisan::call('targets:rollover', ['--month' => 10, '--year' => 2026]);
        $secondOutput = Artisan::output();
        $this->assertStringContainsString('0 record dibuat, 3 record dilewati', $secondOutput);

        $this->assertSame(3, ProcessTarget::withoutGlobalScopes()->where('year', 2026)->where('month', 10)->count());
    }

    public function test_existing_targets_are_never_overwritten(): void
    {
        $this->seedSeptemberBaseline();

        // Pre-populate BLASTING FL for Oct 2026 with a custom target
        ProcessTarget::withoutGlobalScopes()->create([
            'department_code' => '403.1.1',
            'process_name' => 'BLASTING FL',
            'month' => 10,
            'year' => 2026,
            'target_qty' => 999,
        ]);

        Artisan::call('targets:rollover', ['--month' => 10, '--year' => 2026]);

        // Custom value 999 must be preserved, while missing processes are inserted
        $this->assertSame(999, ProcessTarget::withoutGlobalScopes()->where('year', 2026)->where('month', 10)->where('process_name', 'BLASTING FL')->value('target_qty'));
        $this->assertSame(1100, ProcessTarget::withoutGlobalScopes()->where('year', 2026)->where('month', 10)->where('process_name', 'Distribusi FL')->value('target_qty'));
    }

    public function test_department_scopes_never_mix(): void
    {
        $this->seedSeptemberBaseline();

        Artisan::call('targets:rollover', ['--month' => 10, '--year' => 2026]);

        $dept1Processes = ProcessTarget::withoutGlobalScopes()->where('year', 2026)->where('month', 10)->where('department_code', '403.1.1')->pluck('process_name')->all();
        $dept2Processes = ProcessTarget::withoutGlobalScopes()->where('year', 2026)->where('month', 10)->where('department_code', '403.2.1')->pluck('process_name')->all();

        $this->assertNotContains('POTONG PF', $dept1Processes);
        $this->assertNotContains('BLASTING FL', $dept2Processes);
    }

    public function test_dry_run_does_not_insert_any_records(): void
    {
        $this->seedSeptemberBaseline();

        $exit = Artisan::call('targets:rollover', ['--month' => 10, '--year' => 2026, '--dry-run' => true]);
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('3 record akan dibuat', Artisan::output());

        $this->assertSame(0, ProcessTarget::withoutGlobalScopes()->where('year', 2026)->where('month', 10)->count());
    }

    public function test_settings_page_does_not_create_data_for_locked_past_period(): void
    {
        $this->seedSeptemberBaseline();

        // October 2026 is in the past (current is Dec 2026) -> locked
        $res = $this->actingAs($this->user4031)->get(route('settings.index', ['month' => 10, 'year' => 2026]));
        $res->assertStatus(200);

        $this->assertSame(0, ProcessTarget::withoutGlobalScopes()->where('year', 2026)->where('month', 10)->count());
    }

    public function test_settings_page_self_heals_unlocked_period_from_latest_baseline(): void
    {
        $this->seedSeptemberBaseline();

        // Current month/year is unlocked; October & November are empty; Settings self-heals 403.1.1 only
        $currentMonth = (int) date('n');
        $currentYear = (int) date('Y');

        $res = $this->actingAs($this->user4031)->get(route('settings.index', ['month' => $currentMonth, 'year' => $currentYear]));
        $res->assertStatus(200);
        $res->assertSee('BLASTING FL');

        $this->assertSame(2, ProcessTarget::withoutGlobalScopes()->where('year', $currentYear)->where('month', $currentMonth)->where('department_code', '403.1.1')->count());
        $this->assertSame(0, ProcessTarget::withoutGlobalScopes()->where('year', $currentYear)->where('month', $currentMonth)->where('department_code', '403.2.1')->count());
    }

    public function test_empty_baseline_produces_clear_message_and_no_fake_data(): void
    {
        // No records in process_targets at all
        $exit = Artisan::call('targets:rollover', ['--month' => 12, '--year' => 2026]);
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Tidak ada departemen pada process_targets', Artisan::output());
        $this->assertSame(0, ProcessTarget::withoutGlobalScopes()->count());
    }
}
