<?php

namespace App\Services\Reporting;

use App\Models\MdOperatorMirror;
use App\Models\ProcessTarget;
use App\Models\ProductionClaim;
use App\Models\ProductionLog;
use App\Services\WorkDurationCalculator;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class UnifiedProductionService
{
    public const FULL_SHIFT_SECONDS = 25200; // 7 hours

    /**
     * Fetch and normalize production activities from both Legacy (production_logs)
     * and active Claim Kitir (production_claims: submitted, corrected).
     */
    public function getUnifiedActivities(
        string $startDate,
        string $endDate,
        ?string $departmentCode = null,
        ?string $operatorCode = null
    ): Collection {
        $cleanDept = $departmentCode !== null && trim($departmentCode) !== '' && strtolower(trim($departmentCode)) !== 'all'
            ? trim($departmentCode)
            : null;
        $cleanOp = $operatorCode !== null && trim($operatorCode) !== '' && strtolower(trim($operatorCode)) !== 'all'
            ? strtolower(trim($operatorCode))
            : null;

        // 1. Load Strictly Legacy Production Logs (exclude Claim 1:1 projections & Work Session interval projections)
        $legacyQuery = ProductionLog::withoutGlobalScopes()
            ->with(['operator', 'item'])
            ->whereBetween('production_date', [$startDate, $endDate.' 23:59:59']);

        if (Schema::hasColumn('production_logs', 'production_claim_id')) {
            $legacyQuery->whereNull('production_claim_id');
        }
        if (Schema::hasColumn('production_logs', 'work_session_id')) {
            $legacyQuery->whereNull('work_session_id');
        }

        if ($cleanDept !== null) {
            $legacyQuery->where('department_code', $cleanDept);
        }
        if ($cleanOp !== null) {
            $legacyQuery->whereRaw('LOWER(TRIM(operator_code)) = ?', [$cleanOp]);
        }

        $legacyRows = $legacyQuery->get();

        // 2. Load Active Production Claims (submitted, corrected only; cancelled excluded)
        $hasWorkSessionOnClaims = Schema::hasColumn('production_claims', 'work_session_id');
        $claimWith = $hasWorkSessionOnClaims
            ? ['operator', 'processTarget', 'workSession.intervals']
            : ['operator', 'processTarget'];

        $claimQuery = ProductionClaim::withoutGlobalScopes()
            ->with($claimWith)
            ->whereBetween('production_date', [$startDate, $endDate.' 23:59:59'])
            ->whereIn('status', ['submitted', 'corrected']);

        if ($cleanDept !== null) {
            $claimQuery->where('department_code', $cleanDept);
        }
        if ($cleanOp !== null) {
            $claimQuery->whereRaw('LOWER(TRIM(operator_code)) = ?', [$cleanOp]);
        }

        $claimRows = $claimQuery->get();

        // Preload ProcessTargets for fallback lookup by (department_code, process_name, year, month)
        $processTargetIndex = $this->buildProcessTargetIndex($claimRows);

        // Preload operator names for fallback
        $operatorNames = MdOperatorMirror::withoutGlobalScopes()
            ->pluck('name', 'code')
            ->mapWithKeys(fn ($name, $code) => [strtoupper(trim((string) $code)) => $name]);

        $unified = collect();

        foreach ($legacyRows as $log) {
            $opCode = strtoupper(trim((string) $log->operator_code));
            $targetQty = (int) $log->target_qty;
            $actualQty = (int) $log->actual_qty;
            $achievement = (float) $log->achievement_percent;

            $unified->push([
                'source' => 'legacy',
                'source_id' => (int) $log->id,
                'department_code' => $log->department_code,
                'production_date' => $log->production_date instanceof Carbon
                    ? $log->production_date->format('Y-m-d')
                    : (string) $log->production_date,
                'operator_code' => $opCode,
                'operator_name' => $log->operator?->name ?? ($operatorNames[$opCode] ?? $opCode),
                'machine_code' => $log->machine_code ? strtoupper(trim((string) $log->machine_code)) : null,
                'process_name' => $log->item?->name ?? (string) $log->getRawOriginal('item_code'),
                'traveler_number' => null,
                'heat_number' => $log->heat_number,
                'time_start' => substr((string) $log->time_start, 0, 5),
                'time_end' => substr((string) $log->time_end, 0, 5),
                'work_hours' => (float) $log->work_hours,
                'target_qty' => $targetQty,
                'actual_qty' => $actualQty,
                'reject_qty' => 0,
                'achievement_percent' => $achievement,
                'remark' => $log->remark,
                'note' => $log->note,
                'status' => 'legacy',
            ]);
        }

        foreach ($claimRows as $claim) {
            $opCode = strtoupper(trim((string) $claim->operator_code));
            $prodDate = $claim->production_date instanceof Carbon
                ? $claim->production_date->format('Y-m-d')
                : (string) $claim->production_date;

            if ($claim->work_session_id !== null) {
                $workHours = 0.0;
                $targetQty = 0;
                $timeStart = null;
                $timeEnd = null;
            } else {
                $workSeconds = $this->calculateWorkSeconds((string) $claim->time_start, (string) $claim->time_end);
                $workHours = round($workSeconds / 3600, 2);
                $shiftTarget = $this->resolveShiftTargetQty($claim, $prodDate, $processTargetIndex);
                $targetQty = $this->calculateProportionalTarget($shiftTarget, $workSeconds);
                $timeStart = substr((string) $claim->time_start, 0, 5);
                $timeEnd = substr((string) $claim->time_end, 0, 5);
            }

            $actualQty = (int) $claim->actual_ok_qty;
            $achievement = $targetQty > 0
                ? round(($actualQty / $targetQty) * 100, 2)
                : 0.0;

            $unified->push([
                'source' => 'claim',
                'source_id' => (int) $claim->id,
                'work_session_id' => $claim->work_session_id,
                'department_code' => $claim->department_code,
                'production_date' => $prodDate,
                'operator_code' => $opCode,
                'operator_name' => $claim->operator?->name ?? ($operatorNames[$opCode] ?? $opCode),
                'machine_code' => null, // Claims never fabricate a fake machine_code
                'process_name' => (string) $claim->process_name,
                'traveler_number' => $claim->traveler_number,
                'heat_number' => $claim->heat_number,
                'time_start' => $timeStart,
                'time_end' => $timeEnd,
                'work_hours' => $workHours,
                'target_qty' => $targetQty,
                'actual_qty' => $actualQty,
                'reject_qty' => (int) $claim->reject_qty,
                'achievement_percent' => $achievement,
                'remark' => $claim->override_reason,
                'note' => $claim->reject_reason,
                'status' => (string) $claim->status,
            ]);
        }

        // 3. Load Work Session Interval Projections (for time_start, time_end, work_hours, target_qty; actual_qty = 0)
        if (Schema::hasColumn('production_logs', 'work_session_id')) {
            $sessionIntervalQuery = ProductionLog::withoutGlobalScopes()
                ->with(['operator', 'workSession'])
                ->whereNotNull('work_session_id')
                ->whereBetween('production_date', [$startDate, $endDate.' 23:59:59']);

            if ($cleanDept !== null) {
                $sessionIntervalQuery->where('department_code', $cleanDept);
            }
            if ($cleanOp !== null) {
                $sessionIntervalQuery->whereRaw('LOWER(TRIM(operator_code)) = ?', [$cleanOp]);
            }

            foreach ($sessionIntervalQuery->get() as $intervalLog) {
                $opCode = strtoupper(trim((string) $intervalLog->operator_code));
                $prodDate = $intervalLog->production_date instanceof Carbon
                    ? $intervalLog->production_date->format('Y-m-d')
                    : (string) $intervalLog->production_date;

                $unified->push([
                    'source' => 'session_interval',
                    'source_id' => (int) $intervalLog->id,
                    'work_session_id' => $intervalLog->work_session_id,
                    'work_session_interval_id' => $intervalLog->work_session_interval_id,
                    'department_code' => $intervalLog->department_code,
                    'production_date' => $prodDate,
                    'operator_code' => $opCode,
                    'operator_name' => $intervalLog->operator?->name ?? ($operatorNames[$opCode] ?? $opCode),
                    'machine_code' => null,
                    'process_name' => (string) $intervalLog->getRawOriginal('item_code'),
                    'traveler_number' => null,
                    'heat_number' => null,
                    'time_start' => substr((string) $intervalLog->time_start, 0, 5),
                    'time_end' => substr((string) $intervalLog->time_end, 0, 5),
                    'work_hours' => (float) $intervalLog->work_hours,
                    'target_qty' => (int) $intervalLog->target_qty,
                    'actual_qty' => 0,
                    'reject_qty' => 0,
                    'achievement_percent' => 0.0,
                    'remark' => $intervalLog->remark,
                    'note' => $intervalLog->note,
                    'status' => $intervalLog->workSession?->status ?? 'SUBMITTED',
                ]);
            }
        }

        return $unified->sortBy([
            ['production_date', 'asc'],
            ['department_code', 'asc'],
            ['operator_code', 'asc'],
            ['time_start', 'asc'],
        ])->values();
    }

    /**
     * Aggregate daily operator KPI strictly isolated by (department_code, operator_code, production_date).
     * Uses exact DailyKpiService formula: round((total_actual_qty / total_target_qty) * 100, 2).
     */
    public function getDailyOperatorKpi(
        string $startDate,
        string $endDate,
        ?string $departmentCode = null,
        ?string $operatorCode = null,
        ?string $sourceFilter = null
    ): Collection {
        $activities = $this->getUnifiedActivities($startDate, $endDate, $departmentCode, $operatorCode);

        return $this->aggregateDailyOperatorKpi($activities, $sourceFilter);
    }

    /**
     * Aggregate already-loaded unified activities by (department_code, operator_code, production_date).
     */
    protected function aggregateDailyOperatorKpi(Collection $activities, ?string $sourceFilter = null): Collection
    {
        if ($sourceFilter !== null) {
            if ($sourceFilter === 'claim') {
                $activities = $activities->whereIn('source', ['claim', 'session_interval'])->values();
            } else {
                $activities = $activities->where('source', $sourceFilter)->values();
            }
        }

        $calculator = app(WorkDurationCalculator::class);

        return $activities
            ->groupBy(fn (array $row) => ($row['department_code'] ?? '').'|'.$row['operator_code'].'|'.$row['production_date'])
            ->map(function (Collection $rows) use ($calculator) {
                $first = $rows->first();
                $prodDate = $first['production_date'];

                // Merge intervals per process using WorkDurationCalculator to prevent overlap double counting
                $totalMergedSeconds = 0;
                $groupedByProcess = $rows->groupBy(fn (array $r) => strtolower(trim((string) $r['process_name'])));

                foreach ($groupedByProcess as $procRows) {
                    $ranges = [];
                    foreach ($procRows as $r) {
                        if (! empty($r['time_start']) && ! empty($r['time_end'])) {
                            try {
                                $ranges[] = $calculator->buildAbsoluteRange($prodDate, (string) $r['time_start'], (string) $r['time_end']);
                            } catch (\InvalidArgumentException $e) {
                                // Ignore zero-length or invalid time entries
                            }
                        }
                    }
                    if (! empty($ranges)) {
                        $totalMergedSeconds += $calculator->calculateMergedWorkSeconds($ranges);
                    }
                }

                $totalWorkHours = $calculator->secondsToHours($totalMergedSeconds);
                $totalTargetQty = (int) $rows->sum('target_qty');
                $totalActualQty = (int) $rows->sum('actual_qty');
                $totalRejectQty = (int) $rows->sum('reject_qty');

                $kpiPercent = $totalTargetQty > 0
                    ? round(($totalActualQty / $totalTargetQty) * 100, 2)
                    : 0.0;

                return [
                    'kpi_date' => $prodDate,
                    'department_code' => $first['department_code'],
                    'operator_code' => $first['operator_code'],
                    'operator_name' => $first['operator_name'],
                    'total_work_hours' => $totalWorkHours,
                    'total_target_qty' => $totalTargetQty,
                    'total_actual_qty' => $totalActualQty,
                    'total_reject_qty' => $totalRejectQty,
                    'kpi_percent' => $kpiPercent,
                    'legacy_count' => $rows->where('source', 'legacy')->count(),
                    'claim_count' => $rows->where('source', 'claim')->count(),
                ];
            })
            ->sortBy([
                ['kpi_date', 'desc'],
                ['department_code', 'asc'],
                ['operator_code', 'asc'],
            ])
            ->values();
    }

    /**
     * Build internal read-only reconciliation summary between Legacy and Unified (single query pass).
     */
    public function getComparisonSummary(
        string $startDate,
        string $endDate,
        ?string $departmentCode = null,
        ?string $operatorCode = null
    ): array {
        $activities = $this->getUnifiedActivities($startDate, $endDate, $departmentCode, $operatorCode);

        $legacyRows = $activities->where('source', 'legacy');
        $claimRows = $activities->where('source', 'claim');

        $legacyOperatorKpi = $this->aggregateDailyOperatorKpi($activities, 'legacy')
            ->keyBy(fn (array $r) => ($r['department_code'] ?? '').'|'.$r['operator_code'].'|'.$r['kpi_date']);

        $unifiedOperatorKpi = $this->aggregateDailyOperatorKpi($activities)
            ->map(function (array $row) use ($legacyOperatorKpi) {
                $key = ($row['department_code'] ?? '').'|'.$row['operator_code'].'|'.$row['kpi_date'];
                $leg = $legacyOperatorKpi->get($key);

                $legActual = $leg['total_actual_qty'] ?? 0;
                $legTarget = $leg['total_target_qty'] ?? 0;
                $legKpi = $leg['kpi_percent'] ?? 0.0;

                return array_merge($row, [
                    'legacy_actual_qty' => $legActual,
                    'legacy_target_qty' => $legTarget,
                    'legacy_kpi_percent' => $legKpi,
                    'delta_actual_qty' => $row['total_actual_qty'] - $legActual,
                    'delta_target_qty' => $row['total_target_qty'] - $legTarget,
                    'delta_kpi_percent' => round($row['kpi_percent'] - $legKpi, 2),
                ]);
            })
            ->values();

        // Department KPI aggregation
        $departmentKpi = $activities
            ->groupBy(fn (array $r) => (string) ($r['department_code'] ?? ''))
            ->map(function (Collection $deptRows, string $dept) {
                $leg = $deptRows->where('source', 'legacy');
                $clm = $deptRows->where('source', 'claim');

                $legTarget = (int) $leg->sum('target_qty');
                $legActual = (int) $leg->sum('actual_qty');
                $legKpi = $legTarget > 0 ? round(($legActual / $legTarget) * 100, 2) : 0.0;

                $uniTarget = (int) $deptRows->sum('target_qty');
                $uniActual = (int) $deptRows->sum('actual_qty');
                $uniKpi = $uniTarget > 0 ? round(($uniActual / $uniTarget) * 100, 2) : 0.0;

                return [
                    'department_code' => $dept,
                    'legacy_count' => $leg->count(),
                    'legacy_target_qty' => $legTarget,
                    'legacy_actual_qty' => $legActual,
                    'legacy_kpi_percent' => $legKpi,
                    'claim_count' => $clm->count(),
                    'claim_target_qty' => (int) $clm->sum('target_qty'),
                    'claim_actual_qty' => (int) $clm->sum('actual_qty'),
                    'claim_reject_qty' => (int) $clm->sum('reject_qty'),
                    'unified_count' => $deptRows->count(),
                    'unified_target_qty' => $uniTarget,
                    'unified_actual_qty' => $uniActual,
                    'unified_kpi_percent' => $uniKpi,
                    'delta_actual_qty' => $uniActual - $legActual,
                    'delta_kpi_percent' => round($uniKpi - $legKpi, 2),
                ];
            })
            ->sortBy('department_code')
            ->values();

        // Process distribution
        $processDistribution = $activities
            ->groupBy(fn (array $r) => ($r['department_code'] ?? '').'|'.strtolower(trim((string) $r['process_name'])))
            ->map(function (Collection $procRows) {
                $first = $procRows->first();
                $leg = $procRows->where('source', 'legacy');
                $clm = $procRows->where('source', 'claim');

                return [
                    'department_code' => $first['department_code'],
                    'process_name' => $first['process_name'],
                    'activity_count' => $procRows->count(),
                    'legacy_actual_qty' => (int) $leg->sum('actual_qty'),
                    'claim_actual_qty' => (int) $clm->sum('actual_qty'),
                    'claim_reject_qty' => (int) $clm->sum('reject_qty'),
                    'unified_target_qty' => (int) $procRows->sum('target_qty'),
                    'unified_actual_qty' => (int) $procRows->sum('actual_qty'),
                ];
            })
            ->sortBy([
                ['department_code', 'asc'],
                ['process_name', 'asc'],
            ])
            ->values();

        return [
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'department_code' => $departmentCode ?? 'all',
            ],
            'totals' => [
                'legacy_records' => $legacyRows->count(),
                'legacy_target_qty' => (int) $legacyRows->sum('target_qty'),
                'legacy_actual_qty' => (int) $legacyRows->sum('actual_qty'),
                'claim_records' => $claimRows->count(),
                'claim_target_qty' => (int) $claimRows->sum('target_qty'),
                'claim_actual_qty' => (int) $claimRows->sum('actual_qty'),
                'claim_reject_qty' => (int) $claimRows->sum('reject_qty'),
                'unified_records' => $activities->count(),
                'unified_target_qty' => (int) $activities->sum('target_qty'),
                'unified_actual_qty' => (int) $activities->sum('actual_qty'),
            ],
            'department_kpi' => $departmentKpi->all(),
            'process_distribution' => $processDistribution->all(),
            'operator_daily' => $unifiedOperatorKpi->all(),
        ];
    }

    public function calculateWorkSeconds(string $timeStart, string $timeEnd): int
    {
        $startSeconds = strtotime($timeStart);
        $endSeconds = strtotime($timeEnd);

        if ($startSeconds === false || $endSeconds === false) {
            return 0;
        }

        if ($endSeconds < $startSeconds) {
            $endSeconds += 86400; // Cross-day shift support
        }

        return max(0, $endSeconds - $startSeconds);
    }

    public function calculateProportionalTarget(int $shiftTargetQty, int $workSeconds): int
    {
        if ($shiftTargetQty <= 0 || $workSeconds <= 0) {
            return 0;
        }

        return (int) floor(($shiftTargetQty / self::FULL_SHIFT_SECONDS) * $workSeconds);
    }

    protected function resolveShiftTargetQty(ProductionClaim $claim, string $prodDate, array $processTargetIndex): int
    {
        $date = Carbon::parse($prodDate);
        $dept = (string) ($claim->department_code ?? '');
        $procKey = strtolower(trim((string) $claim->process_name));

        // 1. Use process_target_id if valid and matches claim's period, department, and normalized process_name
        if ($claim->processTarget) {
            $pt = $claim->processTarget;
            if (
                (int) $pt->month === (int) $date->month
                && (int) $pt->year === (int) $date->year
                && (string) $pt->department_code === $dept
                && strtolower(trim((string) $pt->process_name)) === $procKey
            ) {
                return (int) $pt->target_qty;
            }
        }

        // 2. Fallback lookup by (department_code, process_name, year, month of production_date)
        $indexKey = $dept.'|'.$procKey.'|'.$date->year.'|'.$date->month;

        return $processTargetIndex[$indexKey] ?? 0;
    }

    protected function buildProcessTargetIndex(Collection $claimRows): array
    {
        if ($claimRows->isEmpty()) {
            return [];
        }

        $years = $claimRows->map(fn ($c) => Carbon::parse($c->production_date)->year)->unique()->values()->all();
        $months = $claimRows->map(fn ($c) => Carbon::parse($c->production_date)->month)->unique()->values()->all();

        $targets = ProcessTarget::withoutGlobalScopes()
            ->whereIn('year', $years)
            ->whereIn('month', $months)
            ->get(['department_code', 'process_name', 'year', 'month', 'target_qty']);

        $index = [];
        foreach ($targets as $t) {
            $key = $t->department_code.'|'.strtolower(trim((string) $t->process_name)).'|'.$t->year.'|'.$t->month;
            $index[$key] = (int) $t->target_qty;
        }

        return $index;
    }
}
