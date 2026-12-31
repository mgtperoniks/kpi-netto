<?php

namespace App\Http\Controllers;

use App\Models\DailyKpiOperator;
use App\Models\MdOperatorMirror;
// MASTER MIRROR (READ ONLY - SSOT)
use App\Models\ProductionLog;
use Barryvdh\DomPDF\Facade\Pdf;

class TrackingOperatorController extends Controller
{
    /**
     * ===============================
     * LIST KPI HARIAN OPERATOR
     * ===============================
     */
    /**
     * ===============================
     * LIST KPI HARIAN OPERATOR (REPORT GENERATOR)
     * ===============================
     */
    public function index()
    {
        $startDate = request('start_date') ?? date('Y-m-d');
        $endDate = request('end_date') ?? date('Y-m-d');
        $operatorCode = request('operator_code');

        // Validation 1: Max 45 Hari
        $start = \Carbon\Carbon::parse($startDate);
        $end = \Carbon\Carbon::parse($endDate);
        $diff = $start->diffInDays($end);

        if ($diff > 45) {
            return redirect()->route('tracking.operator.index', [
                'start_date' => $startDate,
                'end_date' => $start->copy()->addDays(45)->format('Y-m-d'),
                'operator_code' => $operatorCode,
            ])->with('error', 'Maksimal rentang tanggal adalah 45 hari. Tanggal akhir telah disesuaikan.');
        }

        // Validation 2: If > 1 day, Must select ONE operator
        if ($diff > 0 && (! $operatorCode || $operatorCode === 'all')) {
            // Fallback: If user tries to select all for range, force single day or show error
            // Here we'll just show error but technically UI should prevent it.
            // For safety, let's limit query to start date only if violation occurs, or show flash message.
            session()->flash('error', 'Untuk rentang lebih dari 1 hari, WAJIB pilih satu operator spesifik.');
            // Reset to single day to prevent crash/load
            $endDate = $startDate;
        }

        /**
         * Query Builder
         */
        $query = DailyKpiOperator::query();

        $query->whereBetween('kpi_date', [$startDate, $endDate]);

        if ($operatorCode && $operatorCode !== 'all') {
            $query->where('operator_code', $operatorCode);
        }

        // Get Data
        $rows = $query->orderBy('kpi_date', 'desc')
            ->orderBy('operator_code', 'asc')
            ->get();

        /**
         * Mapping kode operator -> nama operator
         */
        $operatorNames = MdOperatorMirror::orderBy('name')->pluck('name', 'code');

        return view('tracking.operator.index', [
            'rows' => $rows,
            'operatorNames' => $operatorNames,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'selectedOperator' => $operatorCode,
        ]);
    }

    /**
     * ===============================
     * DETAIL KPI OPERATOR PER TANGGAL
     * ===============================
     */
    public function show(string $operatorCode, string $date)
    {
        /**
         * Summary KPI (IMMUTABLE FACT)
         */
        $cleanOp = strtolower(trim($operatorCode));

        $summary = DailyKpiOperator::with('operator')
            ->whereRaw('LOWER(TRIM(operator_code)) = ?', [$cleanOp])
            ->where('kpi_date', $date)
            ->firstOrFail();

        /**
         * Detail aktivitas produksi (FACT LOG + Work Session active claims)
         */
        $activities = ProductionLog::with(['machine', 'item', 'productionClaim', 'workSession.claims', 'workSessionInterval'])
            ->whereRaw('LOWER(TRIM(operator_code)) = ?', [$cleanOp])
            ->where('production_date', $date)
            ->orderBy('time_start')
            ->get();

        $sessionSummaries = $this->buildSessionSummaries($activities);

        return view('tracking.operator.show', [
            'summary' => $summary,
            'activities' => $activities,
            'sessionSummaries' => $sessionSummaries,
        ]);
    }

    /**
     * ===============================
     * EXPORT PDF
     * ===============================
     */
    public function exportPdf()
    {
        $startDate = request('start_date') ?? date('Y-m-d');
        $endDate = request('end_date') ?? date('Y-m-d');
        $operatorCode = request('operator_code');

        $start = \Carbon\Carbon::parse($startDate);
        $end = \Carbon\Carbon::parse($endDate);
        $diff = $start->diffInDays($end);

        if ($diff > 45) {
            return redirect()->back()->with('error', 'Rentang tanggal terlalu panjang (Max 45 hari).');
        }
        if ($diff > 0 && (! $operatorCode || $operatorCode === 'all')) {
            return redirect()->back()->with('error', 'Untuk export > 1 hari, WAJIB pilih operator.');
        }

        // ─── Detail baris produksi ───────────────────────────────────────────
        $query = ProductionLog::with(['machine', 'item', 'operator', 'productionClaim', 'workSession.claims', 'workSessionInterval']);
        $query->whereBetween('production_date', [$startDate, $endDate]);

        if ($operatorCode && $operatorCode !== 'all') {
            $query->where('operator_code', $operatorCode);
        }

        $rows = $query->orderBy('production_date')
            ->orderBy('shift')
            ->orderBy('operator_code')
            ->orderBy('time_start')
            ->get();

        $operatorNames = MdOperatorMirror::pluck('name', 'code');

        // ─── KPI harian per tanggal ──────────────────────────────────────────
        $dailyKpiQuery = DailyKpiOperator::whereBetween('kpi_date', [$startDate, $endDate]);
        if ($operatorCode && $operatorCode !== 'all') {
            $dailyKpiQuery->where('operator_code', $operatorCode);
        }
        $dailyKpiMap = $dailyKpiQuery->get()->mapWithKeys(function ($item) {
            return [$item->kpi_date.'_'.$item->operator_code => $item];
        });

        // ─── Ringkasan performa ──────────────────────────────────────────────
        $daysAbove = 0;
        $daysBelow = 0;
        $kpiSum = 0;
        $dayCount = $dailyKpiMap->count();

        foreach ($dailyKpiMap as $d) {
            $kpiSum += $d->kpi_percent;
            if ($d->kpi_percent >= 85) {
                $daysAbove++;
            } else {
                $daysBelow++;
            }
        }

        $overallAvg = $dayCount > 0 ? round($kpiSum / $dayCount, 2) : 0;
        $pctAbove = $dayCount > 0 ? round(($daysAbove / $dayCount) * 100, 1) : 0;
        $pctBelow = $dayCount > 0 ? round(($daysBelow / $dayCount) * 100, 1) : 0;

        $isMultiOperator = (! $operatorCode || $operatorCode === 'all');

        $summaryData = [
            'day_count' => $dayCount,
            'days_above' => $daysAbove,
            'days_below' => $daysBelow,
            'pct_above' => $pctAbove,
            'pct_below' => $pctBelow,
            'overall_avg' => $overallAvg,
            'unit' => $isMultiOperator ? 'operator' : 'hari',
            'label' => $isMultiOperator ? 'Jumlah Operator' : 'Jumlah Hari',
        ];

        $pdf = Pdf::loadView('tracking.operator.pdf', [
            'rows' => $rows,
            'operatorNames' => $operatorNames,
            'date' => ($startDate === $endDate) ? $startDate : "$startDate - $endDate",
            'dailyKpiMap' => $dailyKpiMap,
            'summaryData' => $summaryData,
        ]);

        $pdf->setPaper('A4', 'landscape');

        return $pdf->stream('Laporan-Operator-'.$operatorCode.'-'.$startDate.'-to-'.$endDate.'.pdf');
    }

    protected function buildSessionSummaries(\Illuminate\Support\Collection $activities): array
    {
        $sessionIds = $activities->pluck('work_session_id')->filter()->unique()->values();
        if ($sessionIds->isEmpty()) {
            return [];
        }

        $summaries = [];
        foreach ($sessionIds as $sid) {
            $sessionRows = $activities->where('work_session_id', $sid);
            $firstRow = $sessionRows->first();
            $session = $firstRow?->workSession;
            $activeClaims = $session
                ? $session->claims->whereIn('status', ['submitted', 'corrected'])->values()
                : collect();

            $totalOk = (int) $activeClaims->sum('actual_ok_qty');
            $totalReject = (int) $activeClaims->sum('reject_qty');
            $totalTarget = (int) $sessionRows->sum('target_qty');
            $achievement = $totalTarget > 0 ? round(($totalOk / $totalTarget) * 100, 2) : 0.0;

            $summaries[$sid] = [
                'first_log_id' => $firstRow?->id,
                'total_ok_qty' => $totalOk,
                'total_reject_qty' => $totalReject,
                'total_target_qty' => $totalTarget,
                'achievement_percent' => $achievement,
                'claims' => $activeClaims,
            ];
        }

        return $summaries;
    }
}
