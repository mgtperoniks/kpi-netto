<?php

namespace App\Exports\Sheets;

use App\Models\MdOperatorMirror;
use App\Models\ProductionClaim;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class OperatorKpiKitirDetailsSheet implements FromCollection, WithHeadings, WithStyles, WithTitle
{
    public function __construct(
        protected string $startDate,
        protected string $endDate,
        protected ?string $operatorCode = null
    ) {}

    public function title(): string
    {
        return 'Kitir Details';
    }

    public function collection(): Collection
    {
        if (! Schema::hasTable('production_claims')) {
            return collect();
        }

        $cleanOp = $this->operatorCode !== null && $this->operatorCode !== '' && strtolower($this->operatorCode) !== 'all'
            ? strtolower(trim($this->operatorCode))
            : null;

        $operatorNames = MdOperatorMirror::withoutGlobalScopes()
            ->pluck('name', 'code')
            ->mapWithKeys(fn ($name, $code) => [strtoupper(trim((string) $code)) => $name]);

        $query = ProductionClaim::query()
            ->whereBetween('production_date', [$this->startDate, $this->endDate.' 23:59:59']);

        if ($cleanOp !== null) {
            $query->whereRaw('LOWER(TRIM(operator_code)) = ?', [$cleanOp]);
        }

        return $query
            ->orderBy('production_date')
            ->orderBy('operator_code')
            ->orderBy('id')
            ->get()
            ->map(function (ProductionClaim $claim) use ($operatorNames) {
                $opCode = strtoupper(trim((string) $claim->operator_code));
                $opName = $operatorNames->get($opCode, $opCode);

                return [
                    'production_date' => $claim->production_date?->format('Y-m-d'),
                    'department' => $claim->department_code,
                    'operator' => "{$opName} ({$opCode})",
                    'process' => $claim->process_name,
                    'traveler_number' => $claim->traveler_number,
                    'heat_number' => $claim->heat_number,
                    'item_code' => $claim->item_code ?? '-',
                    'item_name' => $claim->item_name ?? '-',
                    'reference_quantity' => (int) $claim->reference_qty,
                    'actual_ok_quantity' => (int) $claim->actual_ok_qty,
                    'reject_quantity' => (int) $claim->reject_qty,
                    'reject_reason' => $claim->reject_reason ?? '-',
                    'override_reason' => $claim->override_reason ?? '-',
                    'claim_status' => $claim->status,
                    'session_id' => $claim->work_session_id ?? '-',
                ];
            });
    }

    public function headings(): array
    {
        return [
            'Production Date',
            'Department',
            'Operator',
            'Process',
            'Traveler Number',
            'Heat Number',
            'Item Code',
            'Item Name',
            'Reference Quantity',
            'Actual OK Quantity',
            'Reject Quantity',
            'Reject Reason',
            'Override Reason',
            'Claim Status',
            'Session ID',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
