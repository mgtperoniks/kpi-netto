<?php

namespace App\Exports\Sheets;

use App\Models\MdOperatorMirror;
use App\Models\OperatorWorkSession;
use App\Models\ProductionLog;
use App\Services\WorkDurationCalculator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class OperatorKpiSessionSummarySheet implements FromCollection, WithHeadings, WithStyles, WithTitle
{
    public function __construct(
        protected string $startDate,
        protected string $endDate,
        protected ?string $operatorCode = null
    ) {}

    public function title(): string
    {
        return 'Session Summary';
    }

    public function collection(): Collection
    {
        $cleanOp = $this->operatorCode !== null && $this->operatorCode !== '' && strtolower($this->operatorCode) !== 'all'
            ? strtolower(trim($this->operatorCode))
            : null;

        $operatorNames = MdOperatorMirror::withoutGlobalScopes()
            ->pluck('name', 'code')
            ->mapWithKeys(fn ($name, $code) => [strtoupper(trim((string) $code)) => $name]);

        $calculator = app(WorkDurationCalculator::class);
        $rows = collect();

        // 1. Work Sessions (SUBMITTED & CANCELLED)
        if (Schema::hasTable('operator_work_sessions')) {
            $sessionQuery = OperatorWorkSession::with(['intervals', 'claims', 'productionLogs'])
                ->whereBetween('production_date', [$this->startDate, $this->endDate.' 23:59:59'])
                ->whereIn('status', [OperatorWorkSession::STATUS_SUBMITTED, OperatorWorkSession::STATUS_CANCELLED]);

            if ($cleanOp !== null) {
                $sessionQuery->whereRaw('LOWER(TRIM(operator_code)) = ?', [$cleanOp]);
            }

            $sessions = $sessionQuery
                ->orderBy('production_date')
                ->orderBy('operator_code')
                ->orderBy('id')
                ->get();

            foreach ($sessions as $session) {
                $opCode = strtoupper(trim((string) $session->operator_code));
                $opName = $operatorNames->get($opCode, $opCode);

                if ($session->isSubmitted()) {
                    $mergedSeconds = $session->intervals->isNotEmpty()
                        ? $calculator->calculateMergedWorkSeconds($session->intervals)
                        : 0;
                    $totalWorkHours = $calculator->secondsToHours($mergedSeconds);
                    $totalTarget = (int) $session->productionLogs->sum('target_qty');
                    $activeClaims = $session->claims->whereIn('status', ['submitted', 'corrected']);
                    $totalOk = (int) $activeClaims->sum('actual_ok_qty');
                    $totalReject = (int) $activeClaims->sum('reject_qty');
                    $achievement = $totalTarget > 0 ? round(($totalOk / $totalTarget) * 100, 2) : 0.0;
                } else {
                    $totalWorkHours = 0.0;
                    $totalTarget = 0;
                    $totalOk = 0;
                    $totalReject = 0;
                    $achievement = 0.0;
                }

                $rows->push([
                    'production_date' => $session->production_date?->format('Y-m-d'),
                    'department' => $session->department_code,
                    'operator_code' => $opCode,
                    'operator_name' => $opName,
                    'process' => $session->process_name,
                    'session_status' => $session->status,
                    'total_active_work_hours' => $totalWorkHours,
                    'total_target' => $totalTarget,
                    'total_actual_ok' => $totalOk,
                    'total_reject' => $totalReject,
                    'achievement_percentage' => $achievement.'%',
                    'created_by' => $session->created_by_name ?? (string) $session->created_by,
                    'submitted_by' => $session->submitted_by_name ?? ($session->submitted_by ? (string) $session->submitted_by : '-'),
                    'submitted_at' => $session->submitted_at?->format('Y-m-d H:i:s') ?? '-',
                ]);
            }
        }

        // 2. Legacy rows (ProductionLog where work_session_id IS NULL)
        $hasWorkSessionCol = Schema::hasColumn('production_logs', 'work_session_id');
        $hasClaimTable = Schema::hasTable('production_claims');

        $legacyQuery = ProductionLog::with($hasClaimTable ? ['item', 'productionClaim'] : ['item'])
            ->whereBetween('production_date', [$this->startDate, $this->endDate.' 23:59:59']);

        if ($hasWorkSessionCol) {
            $legacyQuery->whereNull('work_session_id');
        }

        if ($cleanOp !== null) {
            $legacyQuery->whereRaw('LOWER(TRIM(operator_code)) = ?', [$cleanOp]);
        }

        $legacyLogs = $legacyQuery
            ->orderBy('production_date')
            ->orderBy('shift')
            ->orderBy('operator_code')
            ->orderBy('time_start')
            ->get();

        foreach ($legacyLogs as $log) {
            $opCode = strtoupper(trim((string) $log->operator_code));
            $opName = $operatorNames->get($opCode, $opCode);
            $claim = $hasClaimTable ? $log->productionClaim : null;
            $procName = $log->item->name ?? (string) $log->getRawOriginal('item_code');
            $rejectQty = $claim ? (int) $claim->reject_qty : 0;

            $rows->push([
                'production_date' => is_object($log->production_date) ? $log->production_date->format('Y-m-d') : (string) $log->production_date,
                'department' => $log->department_code,
                'operator_code' => $opCode,
                'operator_name' => $opName,
                'process' => $procName,
                'session_status' => $claim ? strtoupper((string) $claim->status) : 'LEGACY',
                'total_active_work_hours' => (float) $log->work_hours,
                'total_target' => (int) $log->target_qty,
                'total_actual_ok' => (int) $log->actual_qty,
                'total_reject' => $rejectQty,
                'achievement_percentage' => $log->achievement_percent.'%',
                'created_by' => $claim?->created_by_name ?? '-',
                'submitted_by' => $claim?->created_by_name ?? '-',
                'submitted_at' => $claim?->created_at?->format('Y-m-d H:i:s') ?? '-',
            ]);
        }

        return $rows;
    }

    public function headings(): array
    {
        return [
            'Production Date',
            'Department',
            'Operator Code',
            'Operator Name',
            'Process',
            'Session Status',
            'Total Active Work Hours',
            'Total Target',
            'Total Actual OK',
            'Total Reject',
            'Achievement Percentage',
            'Created By',
            'Submitted By',
            'Submitted At',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
