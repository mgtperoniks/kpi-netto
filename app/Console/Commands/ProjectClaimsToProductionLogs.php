<?php

namespace App\Console\Commands;

use App\Models\ProductionClaim;
use App\Services\DailyKpiService;
use App\Services\ProductionClaimService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProjectClaimsToProductionLogs extends Command
{
    protected $signature = 'claims:project-to-logs {--dry-run : Preview projection plan without writing to database}';

    protected $description = 'Backfill active (submitted/corrected) ProductionClaim records into production_logs idempotently';

    public function handle(ProductionClaimService $claimService): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $pendingClaims = ProductionClaim::withoutGlobalScopes()
            ->with(['processTarget', 'heatNumberMirror'])
            ->whereIn('status', ['submitted', 'corrected'])
            ->whereDoesntHave('productionLog')
            ->orderBy('id')
            ->get();

        $cancelledCount = ProductionClaim::withoutGlobalScopes()
            ->where('status', 'cancelled')
            ->count();

        $affectedDates = $pendingClaims
            ->map(fn (ProductionClaim $c) => $c->production_date->format('Y-m-d'))
            ->unique()
            ->sort()
            ->values()
            ->all();

        $this->info('=== Claim Projection Backfill ===');
        $this->line('Mode              : ' . ($dryRun ? 'DRY-RUN (no writes)' : 'LIVE'));
        $this->line('Claims to project : ' . $pendingClaims->count());
        $this->line('Cancelled skipped : ' . $cancelledCount);
        $this->line('Affected dates    : ' . (empty($affectedDates) ? '-' : implode(', ', $affectedDates)));

        if ($pendingClaims->isEmpty()) {
            $this->info('No pending active claims require projection.');
            return self::SUCCESS;
        }

        if ($dryRun) {
            foreach ($pendingClaims as $claim) {
                $this->line(sprintf(
                    '  [DRY-RUN] Claim #%d | %s | %s | %s | %s | OK: %d',
                    $claim->id,
                    $claim->production_date->format('Y-m-d'),
                    $claim->department_code,
                    $claim->traveler_number,
                    $claim->operator_code,
                    $claim->actual_ok_qty
                ));
            }
            $this->info('Dry-run complete. No database changes were made.');
            return self::SUCCESS;
        }

        $projectedCount = 0;

        DB::transaction(function () use ($pendingClaims, $affectedDates, $claimService, &$projectedCount) {
            foreach ($pendingClaims as $claim) {
                $claimService->projectClaimToProductionLog($claim);
                $projectedCount++;
            }

            foreach ($affectedDates as $date) {
                DailyKpiService::generateOperatorDaily($date);
            }
        });

        $this->info("Backfill complete. Projected {$projectedCount} claim(s) across " . count($affectedDates) . ' date(s).');

        return self::SUCCESS;
    }
}
