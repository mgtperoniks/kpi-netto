<?php

namespace App\Console\Commands;

use App\Models\MdHeatNumberMirror;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PullMasterHeatNumbers extends Command
{
    protected $signature = 'pull:master-heat-numbers';

    protected $description = 'Pull Heat Numbers / Kitir from masterdatakpi source';

    public function handle(): int
    {
        $this->info('Starting Heat Number synchronization...');

        $createdCount = 0;
        $updatedCount = 0;
        $deactivatedCount = 0;
        $unchangedCount = 0;

        try {
            // Fail-fast check: abort without touching local mirror if master connection fails
            DB::connection('master')->getPdo();

            DB::connection('master')
                ->table('md_heat_numbers')
                ->chunkById(500, function ($rows) use (&$createdCount, &$updatedCount, &$deactivatedCount, &$unchangedCount) {
                    foreach ($rows as $row) {
                        $heatNumber = $this->normalizeNullable($row->heat_number ?? null);
                        if ($heatNumber === null) {
                            continue;
                        }

                        $travelerNumber = $this->normalizeNullable($row->traveler_number ?? null);
                        $itemCode = $this->normalizeNullable($row->item_code ?? null);
                        $kodeProduksi = $this->normalizeNullable($row->kode_produksi ?? null);
                        $itemName = $this->normalizeNullable($row->item_name ?? null);
                        $size = $this->normalizeNullable($row->size ?? null);
                        $customer = $this->normalizeNullable($row->customer ?? null);
                        $line = $this->normalizeNullable($row->line ?? null);
                        $heatDate = $this->normalizeDate($row->heat_date ?? null);
                        $corQty = (int) ($row->cor_qty ?? 0);
                        $status = strtolower($this->normalizeNullable($row->status ?? null) ?? 'active');
                        $sourceUpdatedAt = $row->updated_at ?? null;

                        $mirror = $this->findExistingMirror(
                            $travelerNumber,
                            $heatNumber,
                            $itemCode,
                            $itemName,
                            $kodeProduksi
                        );

                        if (
                            $mirror
                            && $mirror->source_updated_at
                            && $sourceUpdatedAt
                            && Carbon::parse($mirror->source_updated_at)->equalTo(Carbon::parse($sourceUpdatedAt))
                            && strtolower((string) $mirror->status) === $status
                        ) {
                            $unchangedCount++;
                            continue;
                        }

                        $payload = [
                            'traveler_number' => $travelerNumber,
                            'heat_number' => $heatNumber,
                            'kode_produksi' => $kodeProduksi,
                            'heat_date' => $heatDate,
                            'item_code' => $itemCode,
                            'item_name' => $itemName,
                            'size' => $size,
                            'customer' => $customer,
                            'line' => $line,
                            'cor_qty' => $corQty,
                            'status' => $status,
                            'source_updated_at' => $sourceUpdatedAt,
                            'last_sync_at' => now(),
                        ];

                        if ($mirror) {
                            $wasActive = strtolower((string) $mirror->status) === 'active';
                            $mirror->update($payload);

                            if ($wasActive && $status !== 'active') {
                                $deactivatedCount++;
                            } else {
                                $updatedCount++;
                            }
                        } else {
                            MdHeatNumberMirror::create($payload);
                            $createdCount++;
                        }
                    }
                }, 'id');
        } catch (Throwable $e) {
            $errorMessage = 'Heat Number synchronization aborted: ' . $e->getMessage();

            // 1. Emit root exception to STDERR/console first so logging failures never mask it
            if (defined('STDERR')) {
                @fwrite(STDERR, "[PullMasterHeatNumbers:ERROR] {$errorMessage}\n");
            }
            $this->error($errorMessage);

            // 2. Primary logger -> 3. stderr_errors channel -> 4. native error_log()
            $logMessage = '[PullMasterHeatNumbers:ERROR] Failed to sync from masterdatakpi: ' . $e->getMessage();
            $logContext = ['exception' => get_class($e)];

            try {
                Log::error($logMessage, $logContext);
            } catch (Throwable $primaryLogException) {
                try {
                    Log::channel('stderr_errors')->error($logMessage, array_merge($logContext, [
                        'primary_log_error' => $primaryLogException->getMessage(),
                    ]));
                } catch (Throwable $fallbackLogException) {
                    @error_log(
                        "[PullMasterHeatNumbers:ERROR] {$errorMessage} "
                        . "(primary_log_error: {$primaryLogException->getMessage()}; "
                        . "stderr_errors_error: {$fallbackLogException->getMessage()})"
                    );
                }
            }

            return self::FAILURE;
        }

        $this->info(
            "Heat Number synchronization finished. Created: {$createdCount}, Updated: {$updatedCount}, Deactivated: {$deactivatedCount}, Unchanged: {$unchangedCount}"
        );

        return self::SUCCESS;
    }

    /**
     * Find an existing mirror record safely.
     * - When traveler_number is present, match strictly by traveler_number.
     * - For legacy rows (traveler_number NULL), disambiguate NULL item_code rows using item_name and kode_produksi
     *   so distinct legacy records never overwrite one another.
     */
    protected function findExistingMirror(
        ?string $travelerNumber,
        string $heatNumber,
        ?string $itemCode,
        ?string $itemName,
        ?string $kodeProduksi
    ): ?MdHeatNumberMirror {
        if ($travelerNumber !== null) {
            return MdHeatNumberMirror::where('traveler_number', $travelerNumber)->first();
        }

        $query = MdHeatNumberMirror::whereNull('traveler_number')
            ->where('heat_number', $heatNumber);

        if ($itemCode !== null) {
            $query->where('item_code', $itemCode);
        } else {
            $query->whereNull('item_code');

            if ($itemName !== null) {
                $query->where('item_name', $itemName);
            } else {
                $query->whereNull('item_name');
            }

            if ($kodeProduksi !== null) {
                $query->where('kode_produksi', $kodeProduksi);
            } else {
                $query->whereNull('kode_produksi');
            }
        }

        return $query->first();
    }

    protected function normalizeNullable(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    protected function normalizeDate(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }

        return Carbon::parse($trimmed)->toDateString();
    }
}
