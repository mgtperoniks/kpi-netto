<?php

namespace App\Http\Controllers;

use App\Services\DailyKpiService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

class ManualSyncController extends Controller
{
    /**
     * Trigger manual sync and KPI regeneration
     */
    public function sync(Request $request)
    {
        // Handle Department Context Switch for authorized roles only
        if ($request->has('department_context')) {
            $user = $request->user();
            $context = trim((string) $request->input('department_context', ''));

            if (! ContextSwitcherController::isContextSwitcher($user)) {
                if ($request->expectsJson()) {
                    return response()->json(['error' => 'Unauthorized'], 403);
                }
                abort(403, 'Unauthorized');
            }

            if (strtoupper($context) === 'ALL') {
                session()->forget('selected_department_code');

                return back()->with('info', 'Switched to department: ALL');
            }

            $allowedDepartments = ContextSwitcherController::getAllowedDepartmentCodesForUser($user);
            if ($context === '' || ! in_array($context, $allowedDepartments, true)) {
                if ($request->expectsJson()) {
                    return response()->json(['error' => 'Departemen tidak diizinkan.'], 403);
                }
                abort(403, 'Departemen tidak diizinkan.');
            }

            session(['selected_department_code' => $context]);

            return back()->with('info', 'Switched to department: ' . $context);
        }

        $date = $request->get('date', now()->toDateString());
        $startDate = $request->get('start_date', $date);
        $endDate = $request->get('end_date', $date);

        try {
            // 1. Pull Master Data (periksa exit code tiap command, jangan klaim sukses jika ada yang gagal)
            $commands = [
                'pull:master-items',
                'pull:master-operators',
                'pull:master-machines',
                'pull:master-heat-numbers',
            ];

            $succeededCommands = [];
            $failedCommands = [];

            foreach ($commands as $cmd) {
                try {
                    $this->safeLog('info', "Executing manual sync: {$cmd}");
                    $exitCode = Artisan::call($cmd);
                    $output = trim((string) Artisan::output());
                    $this->safeLog('info', "Manual sync {$cmd} finished (exit={$exitCode}): {$output}");

                    if ($exitCode === 0) {
                        $succeededCommands[] = $cmd;
                    } else {
                        $failedCommands[] = $cmd;
                        $this->safeLog('error', "Sync {$cmd} exited with code {$exitCode}: {$output}");
                    }
                } catch (Throwable $e) {
                    $failedCommands[] = $cmd;
                    $this->safeLog('error', "Sync {$cmd} failed: " . $e->getMessage(), [
                        'exception' => get_class($e),
                    ]);
                }
            }

            // 2. Regenerate KPI for the range (or single date)
            $current = Carbon::parse($startDate);
            $last = Carbon::parse($endDate);

            $this->safeLog('info', "Regenerating KPI range: {$startDate} to {$endDate}");

            while ($current->lte($last)) {
                DailyKpiService::generateOperatorDaily($current->toDateString());
                DailyKpiService::generateMachineDaily($current->toDateString());
                $current->addDay();
            }

            $dateLabel = ($startDate === $endDate) ? $startDate : "{$startDate} s/d {$endDate}";
            $successSummary = empty($succeededCommands) ? 'tidak ada' : implode(', ', $succeededCommands);

            if (! empty($failedCommands)) {
                $failSummary = implode(', ', $failedCommands);

                return back()->with(
                    'error',
                    "Sinkronisasi selesai dengan kegagalan untuk {$dateLabel}. Berhasil: [{$successSummary}]. Gagal: [{$failSummary}]."
                );
            }

            return back()->with(
                'success',
                "KPI telah diperbarui untuk {$dateLabel}. Sync berhasil: [{$successSummary}]."
            );
        } catch (Throwable $e) {
            $this->safeLog('error', 'Manual Sync Fatal Error: ' . $e->getMessage(), [
                'exception' => get_class($e),
            ]);

            return back()->with('error', 'Gagal melakukan sinkronisasi: ' . $e->getMessage());
        }
    }

    /**
     * Write log with tiered fallback so logging permission/stream errors never mask the primary exception:
     * 1. Primary logger -> 2. stderr_errors channel -> 3. native error_log().
     */
    protected function safeLog(string $level, string $message, array $context = []): void
    {
        try {
            Log::{$level}($message, $context);
        } catch (Throwable $primaryLogException) {
            try {
                Log::channel('stderr_errors')->{$level}($message, array_merge($context, [
                    'primary_log_error' => $primaryLogException->getMessage(),
                ]));
            } catch (Throwable $fallbackLogException) {
                @error_log(
                    "[ManualSyncController:{$level}] {$message} "
                    . "(primary_log_error: {$primaryLogException->getMessage()}; "
                    . "stderr_errors_error: {$fallbackLogException->getMessage()})"
                );
            }
        }
    }
}
