<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Models\ProcessTarget;
use App\Services\ProcessTargetRolloverService;

class SettingController extends Controller
{
    public function index(Request $request, ProcessTargetRolloverService $rolloverService)
    {
        $selectedMonth = (int) $request->get('month', date('n'));
        $selectedYear = (int) $request->get('year', date('Y'));

        $currentMonth = (int) date('n');
        $currentYear = (int) date('Y');

        // Check if the selected month is in the past
        $isLocked = false;
        if ($selectedYear < $currentYear || ($selectedYear == $currentYear && $selectedMonth < $currentMonth)) {
            $isLocked = true;
        }

        $activeDepartment = session('selected_department_code', auth()->user()->department_code);

        // View process targets for the active department matching the selected month and year
        $targets = ProcessTarget::where('month', $selectedMonth)
            ->where('year', $selectedYear)
            ->where('department_code', $activeDepartment)
            ->orderBy('process_name')
            ->get();

        // Self-healing rollover ONLY for unlocked current/future Netto departments
        if ($targets->isEmpty() && ! $isLocked && $activeDepartment && str_starts_with($activeDepartment, '403.')) {
            $result = $rolloverService->rolloverDepartment($activeDepartment, $selectedYear, $selectedMonth, false);

            if ($result['created_count'] > 0) {
                $targets = ProcessTarget::where('month', $selectedMonth)
                    ->where('year', $selectedYear)
                    ->where('department_code', $activeDepartment)
                    ->orderBy('process_name')
                    ->get();
            }
        }

        return view('settings.index', compact('targets', 'selectedMonth', 'selectedYear', 'isLocked'));
    }

    public function updateTargets(Request $request)
    {
        if (auth()->user()->isReadOnly()) {
            return redirect()->back()->with('error', 'Anda tidak memiliki hak akses (Read-Only).');
        }

        $selectedMonth = $request->input('month');
        $selectedYear = $request->input('year');
        $currentMonth = date('n');
        $currentYear = date('Y');

        if ($selectedYear < $currentYear || ($selectedYear == $currentYear && $selectedMonth < $currentMonth)) {
            return redirect()->back()->with('error', 'Tidak dapat mengubah target untuk bulan yang sudah berlalu (Terkunci).');
        }

        $request->validate([
            'targets' => 'required|array',
            'targets.*' => 'required|integer|min:0',
        ]);

        foreach ($request->targets as $id => $qty) {
            $target = ProcessTarget::find($id);
            if ($target && $target->department_code == session('selected_department_code', auth()->user()->department_code)) {
                $target->update(['target_qty' => $qty]);
            }
        }

        return redirect()->back()->with('success', 'Target produksi berhasil diperbarui.');
    }
}
