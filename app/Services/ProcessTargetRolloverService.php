<?php

namespace App\Services;

use App\Models\ProcessTarget;
use Illuminate\Support\Facades\DB;

class ProcessTargetRolloverService
{
    /**
     * Get all distinct department codes present in process_targets.
     */
    public function getKnownDepartments(): array
    {
        return ProcessTarget::withoutGlobalScopes()
            ->select('department_code')
            ->distinct()
            ->orderBy('department_code')
            ->pluck('department_code')
            ->filter(fn ($code) => $code !== null && trim((string) $code) !== '')
            ->values()
            ->all();
    }

    /**
     * Find the latest (year, month) strictly before the target period that has at least one record
     * for the given department.
     */
    public function findLatestBaselinePeriod(string $departmentCode, int $targetYear, int $targetMonth): ?array
    {
        $row = ProcessTarget::withoutGlobalScopes()
            ->where('department_code', $departmentCode)
            ->where(function ($query) use ($targetYear, $targetMonth) {
                $query->where('year', '<', $targetYear)
                    ->orWhere(function ($q) use ($targetYear, $targetMonth) {
                        $q->where('year', $targetYear)
                            ->where('month', '<', $targetMonth);
                    });
            })
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->first(['year', 'month']);

        if (! $row) {
            return null;
        }

        return [
            'year' => (int) $row->year,
            'month' => (int) $row->month,
        ];
    }

    /**
     * Rollover process targets for a single department into (targetYear, targetMonth).
     * Idempotent: existing records in the target period are never overwritten or deleted.
     */
    public function rolloverDepartment(string $departmentCode, int $targetYear, int $targetMonth, bool $dryRun = false): array
    {
        $baseline = $this->findLatestBaselinePeriod($departmentCode, $targetYear, $targetMonth);

        if ($baseline === null) {
            return [
                'department_code' => $departmentCode,
                'target_period' => sprintf('%04d-%02d', $targetYear, $targetMonth),
                'baseline_period' => null,
                'source_count' => 0,
                'created_count' => 0,
                'skipped_count' => 0,
                'status' => 'no_baseline',
                'message' => "Tidak ditemukan baseline valid sebelum {$targetYear}-" . str_pad((string) $targetMonth, 2, '0', STR_PAD_LEFT) . " untuk departemen {$departmentCode}.",
            ];
        }

        $sourceRows = ProcessTarget::withoutGlobalScopes()
            ->where('department_code', $departmentCode)
            ->where('year', $baseline['year'])
            ->where('month', $baseline['month'])
            ->orderBy('process_name')
            ->get(['process_name', 'target_qty']);

        $existingProcessNames = ProcessTarget::withoutGlobalScopes()
            ->where('department_code', $departmentCode)
            ->where('year', $targetYear)
            ->where('month', $targetMonth)
            ->pluck('process_name')
            ->map(fn ($name) => strtolower(trim((string) $name)))
            ->flip()
            ->all();

        $toInsert = [];
        $skippedCount = 0;

        foreach ($sourceRows as $row) {
            $normName = strtolower(trim((string) $row->process_name));
            if (isset($existingProcessNames[$normName])) {
                $skippedCount++;
                continue;
            }

            $toInsert[] = [
                'department_code' => $departmentCode,
                'process_name' => $row->process_name,
                'month' => $targetMonth,
                'year' => $targetYear,
                'target_qty' => (int) $row->target_qty,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        $createdCount = count($toInsert);

        if (! $dryRun && $createdCount > 0) {
            $actualInserted = 0;
            DB::transaction(function () use ($toInsert, &$actualInserted) {
                foreach ($toInsert as $record) {
                    $actualInserted += DB::table('process_targets')->insertOrIgnore($record);
                }
            });
            $skippedCount += ($createdCount - $actualInserted);
            $createdCount = $actualInserted;
        }

        return [
            'department_code' => $departmentCode,
            'target_period' => sprintf('%04d-%02d', $targetYear, $targetMonth),
            'baseline_period' => sprintf('%04d-%02d', $baseline['year'], $baseline['month']),
            'source_count' => $sourceRows->count(),
            'created_count' => $createdCount,
            'skipped_count' => $skippedCount,
            'status' => $dryRun ? 'dry_run' : 'completed',
            'message' => null,
        ];
    }

    /**
     * Rollover process targets for all known departments.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rolloverAllDepartments(int $targetYear, int $targetMonth, bool $dryRun = false): array
    {
        $departments = $this->getKnownDepartments();
        $results = [];

        foreach ($departments as $dept) {
            $results[] = $this->rolloverDepartment($dept, $targetYear, $targetMonth, $dryRun);
        }

        return $results;
    }
}
