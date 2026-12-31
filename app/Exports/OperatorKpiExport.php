<?php

namespace App\Exports;

use App\Exports\Sheets\OperatorKpiKitirDetailsSheet;
use App\Exports\Sheets\OperatorKpiSessionSummarySheet;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class OperatorKpiExport implements WithMultipleSheets
{
    public function __construct(
        protected string $startDate,
        protected string $endDate,
        protected ?string $operatorCode = null
    ) {}

    public function sheets(): array
    {
        return [
            new OperatorKpiSessionSummarySheet($this->startDate, $this->endDate, $this->operatorCode),
            new OperatorKpiKitirDetailsSheet($this->startDate, $this->endDate, $this->operatorCode),
        ];
    }

    /**
     * Backward-compatible summary collection accessor.
     */
    public function collection(): Collection
    {
        return (new OperatorKpiSessionSummarySheet($this->startDate, $this->endDate, $this->operatorCode))->collection();
    }
}
