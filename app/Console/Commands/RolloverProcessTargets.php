<?php

namespace App\Console\Commands;

use App\Services\ProcessTargetRolloverService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class RolloverProcessTargets extends Command
{
    protected $signature = 'targets:rollover
                            {--month= : Target month (1-12)}
                            {--year= : Target year (e.g. 2026)}
                            {--dry-run : Preview planned changes without inserting records}';

    protected $description = 'Rollover monthly process_targets from the latest valid baseline per department';

    public function handle(ProcessTargetRolloverService $rolloverService): int
    {
        $now = Carbon::now('Asia/Jakarta');

        $month = $this->option('month') !== null ? (int) $this->option('month') : (int) $now->month;
        $year = $this->option('year') !== null ? (int) $this->option('year') : (int) $now->year;
        $dryRun = (bool) $this->option('dry-run');

        if ($month < 1 || $month > 12 || $year < 2020 || $year > 2100) {
            $this->error("Periode tidak valid: month={$month}, year={$year}.");

            return self::INVALID;
        }

        $periodLabel = sprintf('%04d-%02d', $year, $month);
        $modeLabel = $dryRun ? '[DRY-RUN]' : '[EXECUTE]';
        $this->info("{$modeLabel} Monthly Process Target Rollover untuk periode {$periodLabel}");

        $results = $rolloverService->rolloverAllDepartments($year, $month, $dryRun);

        if (empty($results)) {
            $this->warn('Tidak ada departemen pada process_targets. Tidak ada data yang dibuat.');

            return self::SUCCESS;
        }

        $totalCreated = 0;
        $totalSkipped = 0;

        $tableRows = [];
        foreach ($results as $res) {
            $totalCreated += $res['created_count'];
            $totalSkipped += $res['skipped_count'];

            $tableRows[] = [
                'Periode Target' => $res['target_period'],
                'Departemen' => $res['department_code'],
                'Baseline' => $res['baseline_period'] ?? 'TIDAK ADA',
                'Sumber' => $res['source_count'],
                $dryRun ? 'Akan Dibuat' : 'Baru Dibuat' => $res['created_count'],
                'Dilewati' => $res['skipped_count'],
            ];

            if (! empty($res['message'])) {
                $this->warn($res['message']);
            }
        }

        $this->table(
            ['Periode Target', 'Departemen', 'Baseline', 'Sumber', $dryRun ? 'Akan Dibuat' : 'Baru Dibuat', 'Dilewati'],
            $tableRows
        );

        $actionWord = $dryRun ? 'akan dibuat' : 'dibuat';
        $this->info("Ringkasan {$periodLabel}: {$totalCreated} record {$actionWord}, {$totalSkipped} record dilewati.");

        return self::SUCCESS;
    }
}
