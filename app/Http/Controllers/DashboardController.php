<?php

namespace App\Http\Controllers;

use App\Models\MdMachineMirror;

class DashboardController extends Controller
{
    public function index()
    {
        /*
        |--------------------------------------------------------------------------
        | DATE & SCOPE
        |--------------------------------------------------------------------------
        */
        // Use latest Production Log date or yesterday as fallback
        $date = \App\Models\ProductionLog::max('production_date')
            ?? \Carbon\Carbon::yesterday()->format('Y-m-d');

        $prevDate = \Carbon\Carbon::parse($date)->subDay()->format('Y-m-d');

        /*
        |--------------------------------------------------------------------------
        | 1. CARD STATS (Daily Aggregate - Phase 1 DailyKpiService)
        |--------------------------------------------------------------------------
        */
        $dailyOperatorSummaries = \App\Services\DailyKpiService::getOperatorDailySummaryForDate($date);

        $dailyStats = (object) [
            'total_target' => (int) $dailyOperatorSummaries->sum('total_target_qty'),
            'total_actual' => (int) $dailyOperatorSummaries->sum('total_actual_qty'),
        ];

        // Calculate Efficiency safely
        $efficiency = $dailyStats->total_target > 0
            ? ($dailyStats->total_actual / $dailyStats->total_target) * 100
            : 0;

        // Overall KPI (Average of all operators' Phase 1 daily KPI)
        $overallKpi = $dailyOperatorSummaries->avg('kpi_percent') ?? 0;

        /*
        |--------------------------------------------------------------------------
        | 2. CHARTS DATA
        |--------------------------------------------------------------------------
        */

        // A. Last 7 Active Production Days (Skip empty dates)
        $activeDates = \App\Models\ProductionLog::select('production_date')
            ->distinct()
            ->orderByDesc('production_date')
            ->limit(7)
            ->pluck('production_date')
            ->sort()
            ->values()
            ->toArray();

        $weeklyProduction = collect($activeDates)->map(function (string $d) {
            $summaries = \App\Services\DailyKpiService::getOperatorDailySummaryForDate($d);

            return (object) [
                'kpi_date' => $d,
                'total_actual' => (int) $summaries->sum('total_actual_qty'),
                'total_target' => (int) $summaries->sum('total_target_qty'),
            ];
        });

        // B. Production by Process (Last 7 Active Days)
        $activeDepartment = session('selected_department_code', auth()->user()->department_code);

        $hasWorkSessionCol = \Illuminate\Support\Facades\Schema::hasColumn('production_logs', 'work_session_id');

        $legacyLineQuery = \App\Models\ProductionLog::selectRaw('production_date, item_code as process_name, SUM(actual_qty) as total_qty')
            ->whereIn('production_date', $activeDates)
            ->where('department_code', $activeDepartment);

        if ($hasWorkSessionCol) {
            $legacyLineQuery->whereNull('work_session_id');
        }

        $productionByLine = $legacyLineQuery
            ->groupBy('production_date', 'item_code')
            ->orderBy('production_date')
            ->get();

        // Transform for Chart.js: [ '2023-01-01' => ['Process 1' => 100, 'Process 2' => 50] ]
        $lineChartData = [];
        $allLines = [];

        foreach ($productionByLine as $record) {
            $d = $record->production_date;
            $l = strtoupper($record->process_name); // Process names are stored in lowercase
            $q = (int) $record->total_qty;

            if (! isset($lineChartData[$d])) {
                $lineChartData[$d] = [];
            }
            $lineChartData[$d][$l] = ($lineChartData[$d][$l] ?? 0) + $q;

            if (! in_array($l, $allLines)) {
                $allLines[] = $l;
            }
        }

        // Merge Work Session active ProductionClaim actual_ok_qty per (production_date, process_name)
        if (! empty($activeDates)
            && \Illuminate\Support\Facades\Schema::hasTable('production_claims')
            && \Illuminate\Support\Facades\Schema::hasColumn('production_claims', 'work_session_id')) {
            $minActiveDate = min($activeDates);
            $maxActiveDate = max($activeDates);

            $sessionByLine = \App\Models\ProductionClaim::withoutGlobalScopes()
                ->selectRaw('production_date, process_name, SUM(actual_ok_qty) as total_qty')
                ->whereNotNull('work_session_id')
                ->whereIn('status', ['submitted', 'corrected'])
                ->whereBetween('production_date', [$minActiveDate, $maxActiveDate.' 23:59:59'])
                ->where('department_code', $activeDepartment)
                ->groupBy('production_date', 'process_name')
                ->get();

            foreach ($sessionByLine as $record) {
                $d = $record->production_date instanceof \Carbon\Carbon
                    ? $record->production_date->format('Y-m-d')
                    : substr((string) $record->production_date, 0, 10);
                if (! in_array($d, $activeDates, true)) {
                    continue;
                }
                $l = strtoupper(trim((string) $record->process_name));
                $q = (int) $record->total_qty;

                if (! isset($lineChartData[$d])) {
                    $lineChartData[$d] = [];
                }
                $lineChartData[$d][$l] = ($lineChartData[$d][$l] ?? 0) + $q;

                if (! in_array($l, $allLines)) {
                    $allLines[] = $l;
                }
            }
        }

        sort($allLines); // Ensure consistent order (Process 1, Process 2...)

        // C. Top 3 Reject Reasons (Current Month)
        // Note: RejectLog uses 'reject_date'
        $monthStart = \Carbon\Carbon::parse($date)->startOfMonth()->format('Y-m-d');
        $monthEnd = \Carbon\Carbon::parse($date)->endOfMonth()->format('Y-m-d');

        // Label for View: "1 - 27 Januari 2026"
        $monthLabel = \Carbon\Carbon::parse($monthStart)->format('j').' - '.
            \Carbon\Carbon::parse($date)->translatedFormat('j F Y');

        $rejectAnalysis = \App\Models\RejectLog::selectRaw('reject_reason, SUM(reject_qty) as total_qty')
            ->whereBetween('reject_date', [$monthStart, $monthEnd])
            ->groupBy('reject_reason')
            ->orderByDesc('total_qty')
            ->limit(5)
            ->get();

        // D & E. Top 3 & Low Performing Operators (Monthly Phase 1 Aggregate)
        $hasMonthlyKpi = \App\Models\DailyKpiOperator::whereBetween('kpi_date', [$monthStart, $monthEnd])->exists();

        if ($hasMonthlyKpi) {
            $topOperators = \App\Models\DailyKpiOperator::selectRaw('operator_code, (SUM(total_actual_qty) / NULLIF(SUM(total_target_qty), 0)) * 100 as kpi_percent')
                ->whereBetween('kpi_date', [$monthStart, $monthEnd])
                ->groupBy('operator_code')
                ->orderByDesc('kpi_percent')
                ->limit(3)
                ->get();

            $lowOperators = \App\Models\DailyKpiOperator::selectRaw('operator_code, (SUM(total_actual_qty) / NULLIF(SUM(total_target_qty), 0)) * 100 as kpi_percent')
                ->whereBetween('kpi_date', [$monthStart, $monthEnd])
                ->groupBy('operator_code')
                ->having('kpi_percent', '<', 90)
                ->orderBy('kpi_percent')
                ->limit(3)
                ->get();
        } else {
            $monthDates = \App\Models\ProductionLog::whereBetween('production_date', [$monthStart, $monthEnd])
                ->distinct()
                ->pluck('production_date');

            $monthlyOpTotals = [];
            foreach ($monthDates as $md) {
                foreach (\App\Services\DailyKpiService::getOperatorDailySummaryForDate($md) as $row) {
                    $op = $row['operator_code'];
                    if (! isset($monthlyOpTotals[$op])) {
                        $monthlyOpTotals[$op] = ['actual' => 0, 'target' => 0];
                    }
                    $monthlyOpTotals[$op]['actual'] += $row['total_actual_qty'];
                    $monthlyOpTotals[$op]['target'] += $row['total_target_qty'];
                }
            }

            $monthlyOpRows = collect($monthlyOpTotals)->map(function ($totals, $op) {
                $pct = $totals['target'] > 0 ? round(($totals['actual'] / $totals['target']) * 100, 2) : 0;

                return (object) ['operator_code' => $op, 'kpi_percent' => $pct];
            })->values();

            $topOperators = $monthlyOpRows->sortByDesc('kpi_percent')->take(3)->values();
            $lowOperators = $monthlyOpRows->filter(fn ($r) => $r->kpi_percent < 90)->sortBy('kpi_percent')->take(3)->values();
        }

        $operatorCodes = $topOperators->pluck('operator_code');

        // Combine codes to fetch names in one go
        $allOpCodes = $operatorCodes->merge($lowOperators->pluck('operator_code'))->unique();

        $operatorNames = \App\Models\MdOperatorMirror::whereIn('code', $allOpCodes)
            ->pluck('name', 'code');

        /*
        |--------------------------------------------------------------------------
        | MACHINE STATUS (ACTIVE ONLY)
        |--------------------------------------------------------------------------
        */
        // Existing Logic Preserved
        $machines = MdMachineMirror::where('status', 'active')
            ->orderBy('department_code')
            ->orderBy('code')
            ->get();

        $machineSummary = [
            'ONLINE' => MdMachineMirror::where('status', 'active')->where('runtime_status', 'ONLINE')->count(),
            'STALE' => MdMachineMirror::where('status', 'active')->where('runtime_status', 'STALE')->count(),
            'OFFLINE' => MdMachineMirror::where('status', 'active')->where('runtime_status', 'OFFLINE')->count(),
        ];

        return view('dashboard.index', compact(
            'date',
            'dailyStats',
            'efficiency',
            'overallKpi',
            'weeklyProduction',
            'lineChartData', // New passed variable
            'allLines',      // New passed variable
            'monthLabel',    // New: Date Range Context
            'rejectAnalysis',
            'topOperators',
            'lowOperators',
            'operatorNames',
            'machines',
            'machineSummary'
        ));
    }

    /**
     * ===============================
     * DASHBOARD OPERATOR - KPI TREND LINE CHART
     * ===============================
     */
    public function operatorDashboard()
    {
        // Default: last 31 days
        $endDate = request('end_date', date('Y-m-d'));
        $startDate = request('start_date', \Carbon\Carbon::parse($endDate)->subDays(30)->format('Y-m-d'));
        $operatorCode = request('operator_code');

        // Validation: max 31 days
        $start = \Carbon\Carbon::parse($startDate);
        $end = \Carbon\Carbon::parse($endDate);
        $diff = $start->diffInDays($end);

        if ($diff > 31) {
            return redirect()->route('dashboard.operator', [
                'start_date' => $startDate,
                'end_date' => $start->copy()->addDays(31)->format('Y-m-d'),
                'operator_code' => $operatorCode,
            ])->with('error', 'Maksimal rentang tanggal adalah 31 hari. Tanggal akhir telah disesuaikan.');
        }

        // Query KPI data
        $query = \App\Models\DailyKpiOperator::query()
            ->whereBetween('kpi_date', [$startDate, $endDate]);

        if ($operatorCode && $operatorCode !== 'all') {
            $query->where('operator_code', $operatorCode);
        }

        $kpiData = $query->orderBy('kpi_date')
            ->orderBy('operator_code')
            ->get();

        // Build date labels (all dates in range that have data)
        $dateLabels = $kpiData->pluck('kpi_date')->unique()->sort()->values()->toArray();

        // Build datasets per operator
        $operatorGroups = $kpiData->groupBy('operator_code');
        $chartDatasets = [];

        // Color palette
        $colors = [
            '#2563eb',
            '#db2777',
            '#16a34a',
            '#d97706',
            '#9333ea',
            '#0891b2',
            '#dc2626',
            '#059669',
            '#7c3aed',
            '#ea580c',
            '#0284c7',
            '#c026d3',
            '#65a30d',
            '#e11d48',
            '#4f46e5',
            '#0d9488',
            '#f59e0b',
            '#6366f1',
            '#14b8a6',
            '#f43f5e',
        ];
        $colorIndex = 0;

        foreach ($operatorGroups as $opCode => $records) {
            $dataByDate = $records->keyBy('kpi_date');
            $dataPoints = [];

            foreach ($dateLabels as $date) {
                $dataPoints[] = isset($dataByDate[$date])
                    ? round((float) $dataByDate[$date]->kpi_percent, 1)
                    : null; // null = gap in line
            }

            $color = $colors[$colorIndex % count($colors)];
            $colorIndex++;

            $chartDatasets[] = [
                'label' => $opCode,
                'data' => $dataPoints,
                'borderColor' => $color,
                'backgroundColor' => $color,
                'tension' => 0.3,
                'borderWidth' => 2,
                'pointRadius' => 3,
                'pointHoverRadius' => 6,
                'fill' => false,
                'spanGaps' => true,
            ];
        }

        // Operator names for dropdown
        $operatorNames = \App\Models\MdOperatorMirror::orderBy('name')->pluck('name', 'code');

        // Format date labels for display (dd/mm)
        $formattedLabels = array_map(function ($d) {
            return \Carbon\Carbon::parse($d)->format('d/m');
        }, $dateLabels);

        return view('dashboard.operator', [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'selectedOperator' => $operatorCode,
            'operatorNames' => $operatorNames,
            'chartLabels' => $formattedLabels,
            'chartDatasets' => $chartDatasets,
            'rawDateLabels' => $dateLabels,
        ]);
    }
}
