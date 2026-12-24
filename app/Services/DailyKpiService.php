<?php

namespace App\Services;

use App\Models\ProductionLog;
use App\Models\ProcessTarget;
use App\Models\DailyKpiOperator;
use App\Models\DailyKpiMachine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DailyKpiService
{
    /**
     * Compute Phase 1 operator KPI summaries (read-only) from a collection of ProductionLog rows for a single date.
     * Groups by (department_code, operator_code, process_name), merges overlapping intervals per process,
     * and calculates proportional target = (ProcessTarget / 7) * (merged_seconds / 3600).
     */
    public static function computeOperatorSummaries(Collection $logs, string $date): Collection
    {
        if ($logs->isEmpty()) {
            return collect();
        }

        $month = (int) date('n', strtotime($date));
        $year = (int) date('Y', strtotime($date));

        $processTargets = ProcessTarget::withoutGlobalScopes()
            ->where('month', $month)
            ->where('year', $year)
            ->get()
            ->keyBy(fn ($pt) => trim((string) $pt->department_code) . '|' . strtolower(trim((string) $pt->process_name)));

        $groupedByOperator = $logs->groupBy(function (ProductionLog $log) {
            return trim((string) $log->department_code) . '|' . strtoupper(trim((string) $log->operator_code));
        });

        $summaries = collect();

        foreach ($groupedByOperator as $operatorLogs) {
            $firstLog = $operatorLogs->first();
            $deptCode = $firstLog->department_code;
            $opCode = strtoupper(trim((string) $firstLog->operator_code));

            $totalWorkSeconds = 0;
            $totalActualQty = 0;
            $totalTargetFloat = 0.0;

            $groupedByProcess = $operatorLogs->groupBy(
                fn (ProductionLog $log) => strtolower(trim((string) $log->item_code))
            );

            foreach ($groupedByProcess as $procKey => $processLogs) {
                $processActual = (int) $processLogs->sum('actual_qty');
                $processWorkSeconds = self::calculateMergedWorkSeconds($processLogs);

                $ptKey = trim((string) $deptCode) . '|' . $procKey;
                $processTarget = $processTargets->get($ptKey);

                if ($processTarget && (int) $processTarget->target_qty > 0) {
                    $dailyTarget = (int) $processTarget->target_qty;
                    $processTargetFloat = ($dailyTarget / 7) * ($processWorkSeconds / 3600);
                } else {
                    // Safe fallback for non-ProcessTarget (e.g., legacy Bubut items or zero/missing target)
                    $processTargetFloat = (float) $processLogs->sum('target_qty');
                }

                $totalWorkSeconds += $processWorkSeconds;
                $totalActualQty += $processActual;
                $totalTargetFloat += $processTargetFloat;
            }

            $totalWorkHours = round($totalWorkSeconds / 3600, 2);
            $totalTargetQtyInt = (int) round($totalTargetFloat);
            $kpiPercent = $totalTargetFloat > 0
                ? round(($totalActualQty / $totalTargetFloat) * 100, 2)
                : 0;

            $summaries->push([
                'kpi_date' => $date,
                'department_code' => $deptCode,
                'operator_code' => $opCode,
                'total_work_hours' => $totalWorkHours,
                'total_target_qty' => $totalTargetQtyInt,
                'total_actual_qty' => $totalActualQty,
                'kpi_percent' => $kpiPercent,
            ]);
        }

        return $summaries;
    }

    /**
     * Read-only Phase 1 summary for a date (prefers persisted DailyKpiOperator under active DepartmentScope,
     * falling back to computeOperatorSummaries if DailyKpiOperator has not been generated yet).
     */
    public static function getOperatorDailySummaryForDate(string $date): Collection
    {
        $persisted = DailyKpiOperator::where('kpi_date', $date)->get();
        if ($persisted->isNotEmpty()) {
            return $persisted->map(fn ($row) => [
                'kpi_date' => $row->kpi_date,
                'department_code' => $row->department_code,
                'operator_code' => strtoupper(trim((string) $row->operator_code)),
                'total_work_hours' => (float) $row->total_work_hours,
                'total_target_qty' => (int) $row->total_target_qty,
                'total_actual_qty' => (int) $row->total_actual_qty,
                'kpi_percent' => (float) $row->kpi_percent,
            ]);
        }

        $logs = ProductionLog::where('production_date', $date)->get();
        return self::computeOperatorSummaries($logs, $date);
    }

    /**
     * Read-only Phase 1 summary for a specific process on a given date (e.g., distribusi fl/pf/ff).
     */
    public static function getProcessSummaryForDate(string $date, string $processName): array
    {
        $procKey = strtolower(trim($processName));
        $logs = ProductionLog::where('production_date', $date)->get()
            ->filter(fn (ProductionLog $log) => strtolower(trim((string) $log->item_code)) === $procKey);

        if ($logs->isEmpty()) {
            return ['actual' => 0, 'target' => 0];
        }

        $summaries = self::computeOperatorSummaries($logs, $date);

        return [
            'actual' => (int) $summaries->sum('total_actual_qty'),
            'target' => (int) $summaries->sum('total_target_qty'),
        ];
    }

    /**
     * Generate KPI harian per Operator (Phase 1: grouped by department, operator, process
     * with non-overlapping work interval merging and daily ProcessTarget / 7 * work_hours).
     */
    public static function generateOperatorDaily(string $date): void
    {
        $logs = ProductionLog::withoutGlobalScopes()
            ->where('production_date', $date)
            ->get();

        if ($logs->isEmpty()) {
            DailyKpiOperator::withoutGlobalScopes()
                ->where('kpi_date', $date)
                ->delete();
            return;
        }

        $summaries = self::computeOperatorSummaries($logs, $date);
        $activeKeys = [];

        foreach ($summaries as $summary) {
            $activeKeys[] = trim((string) $summary['department_code']) . '|' . $summary['operator_code'];

            DailyKpiOperator::withoutGlobalScopes()->updateOrCreate(
                [
                    'kpi_date' => $date,
                    'department_code' => $summary['department_code'],
                    'operator_code' => $summary['operator_code'],
                ],
                [
                    'total_work_hours' => $summary['total_work_hours'],
                    'total_target_qty' => $summary['total_target_qty'],
                    'total_actual_qty' => $summary['total_actual_qty'],
                    'kpi_percent' => $summary['kpi_percent'],
                ]
            );
        }

        // Remove stale records (department + operator pairs that no longer have logs for this date)
        $existingRecords = DailyKpiOperator::withoutGlobalScopes()
            ->where('kpi_date', $date)
            ->get();

        foreach ($existingRecords as $existing) {
            $key = trim((string) $existing->department_code) . '|' . strtoupper(trim((string) $existing->operator_code));
            if (! in_array($key, $activeKeys, true)) {
                $existing->delete();
            }
        }
    }

    /**
     * Merge overlapping or touching time intervals within a single process group
     * so overlapping kitirs do not double-count operator work hours.
     */
    protected static function calculateMergedWorkSeconds(Collection $logs): int
    {
        $intervals = [];
        $fallbackSeconds = 0;

        foreach ($logs as $log) {
            $startSec = self::parseTimeToSeconds($log->time_start);
            $endSec = self::parseTimeToSeconds($log->time_end);

            if ($startSec !== null && $endSec !== null) {
                if ($endSec < $startSec) {
                    $endSec += 86400; // Cross-day shift support
                }
                if ($endSec > $startSec) {
                    $intervals[] = [$startSec, $endSec];
                }
            } else {
                $workHours = (float) ($log->work_hours ?? 0);
                if ($workHours > 0) {
                    $fallbackSeconds += (int) round($workHours * 3600);
                }
            }
        }

        if (empty($intervals)) {
            return $fallbackSeconds;
        }

        usort($intervals, fn (array $a, array $b) => $a[0] <=> $b[0]);

        $merged = [$intervals[0]];
        $count = count($intervals);

        for ($i = 1; $i < $count; $i++) {
            $lastIndex = count($merged) - 1;
            if ($intervals[$i][0] <= $merged[$lastIndex][1]) {
                $merged[$lastIndex][1] = max($merged[$lastIndex][1], $intervals[$i][1]);
            } else {
                $merged[] = $intervals[$i];
            }
        }

        $totalSeconds = $fallbackSeconds;
        foreach ($merged as [$start, $end]) {
            $totalSeconds += ($end - $start);
        }

        return $totalSeconds;
    }

    protected static function parseTimeToSeconds(?string $time): ?int
    {
        if ($time === null) {
            return null;
        }

        $trimmed = trim($time);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $trimmed, $m)) {
            $h = (int) $m[1];
            $i = (int) $m[2];
            $s = isset($m[3]) ? (int) $m[3] : 0;
            if ($h >= 0 && $h <= 23 && $i >= 0 && $i <= 59 && $s >= 0 && $s <= 59) {
                return ($h * 3600) + ($i * 60) + $s;
            }
        }

        return null;
    }

    /**
     * Generate KPI harian per Mesin
     */
    public static function generateMachineDaily(string $date): void
    {
        $rows = ProductionLog::withoutGlobalScopes()
            ->where('production_date', $date)
            ->whereNotNull('machine_code')
            ->where('machine_code', '!=', '')
            ->select(
                'department_code',
                'machine_code',
                DB::raw('SUM(work_hours) as total_work_hours'),
                DB::raw('SUM(target_qty) as total_target_qty'),
                DB::raw('SUM(actual_qty) as total_actual_qty')
            )
            ->groupBy('department_code', 'machine_code')
            ->get();

        // 1. Update active machines
        $activeMachines = [];
        foreach ($rows as $row) {
            $activeMachines[] = $row->machine_code;

            $kpiPercent = $row->total_target_qty > 0
                ? round(($row->total_actual_qty / $row->total_target_qty) * 100, 2)
                : 0;

            DailyKpiMachine::withoutGlobalScopes()->updateOrCreate(
                [
                    'kpi_date' => $date,
                    'department_code' => $row->department_code,
                    'machine_code' => $row->machine_code,
                ],
                [
                    'total_work_hours' => $row->total_work_hours,
                    'total_target_qty' => $row->total_target_qty,
                    'total_actual_qty' => $row->total_actual_qty,
                    'kpi_percent' => $kpiPercent,
                ]
            );
        }

        // 2. Remove Stale Records
        DailyKpiMachine::withoutGlobalScopes()
            ->where('kpi_date', $date)
            ->whereNotIn('machine_code', $activeMachines)
            ->delete();
    }
}

