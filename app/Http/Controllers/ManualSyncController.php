<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use App\Services\DailyKpiService;
use Carbon\Carbon;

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
            // 1. Pull Master Data (Bersifat opsional, jika gagal tetap lanjut ke KPI)
            $commands = [
                'pull:master-items',
                'pull:master-operators',
                'pull:master-machines',
                'pull:master-heat-numbers'
            ];

            foreach ($commands as $cmd) {
                try {
                    \Log::info("Executing manual sync: $cmd");
                    Artisan::call($cmd);
                    \Log::info("Manual sync $cmd finished: " . Artisan::output());
                } catch (\Exception $e) {
                    \Log::error("Sync $cmd failed: " . $e->getMessage());
                }
            }

            // 2. Regenerate KPI for the range (or single date)
            $current = \Carbon\Carbon::parse($startDate);
            $last = \Carbon\Carbon::parse($endDate);

            \Log::info("Regenerating KPI range: $startDate to $endDate");

            while ($current->lte($last)) {
                DailyKpiService::generateOperatorDaily($current->toDateString());
                DailyKpiService::generateMachineDaily($current->toDateString());
                $current->addDay();
            }

            $dateLabel = ($startDate === $endDate) ? $startDate : "$startDate s/d $endDate";
            return back()->with('success', 'KPI telah diperbarui untuk ' . $dateLabel);
        } catch (\Exception $e) {
            \Log::error("Manual Sync Fatal Error: " . $e->getMessage());
            return back()->with('error', 'Gagal melakukan sinkronisasi: ' . $e->getMessage());
        }
    }
}
