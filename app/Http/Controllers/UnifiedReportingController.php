<?php

namespace App\Http\Controllers;

use App\Services\Reporting\UnifiedProductionService;
use Illuminate\Http\Request;

class UnifiedReportingController extends Controller
{
    public function __construct(protected UnifiedProductionService $unifiedService)
    {
    }

    /**
     * Internal read-only comparison JSON endpoint (Legacy vs Claim vs Unified) for MR & Direktur only.
     */
    public function comparison(Request $request)
    {
        $resolved = $this->resolveAuthorizedFilters($request);
        if ($resolved instanceof \Illuminate\Http\JsonResponse) {
            return $resolved;
        }

        return response()->json(
            $this->unifiedService->getComparisonSummary(
                $resolved['start_date'],
                $resolved['end_date'],
                $resolved['department_code'],
                $resolved['operator_code']
            )
        );
    }

    /**
     * Internal read-only reconciliation page for MR & Direktur only.
     */
    public function reconciliation(Request $request)
    {
        $user = $request->user();
        if (! $user || ! in_array(strtolower(trim((string) $user->role)), ['direktur', 'mr'], true)) {
            abort(403, 'Unauthorized');
        }

        $resolved = $this->resolveAuthorizedFilters($request);
        if ($resolved instanceof \Illuminate\Http\JsonResponse) {
            abort(403, 'Departemen tidak diizinkan.');
        }

        $summary = $this->unifiedService->getComparisonSummary(
            $resolved['start_date'],
            $resolved['end_date'],
            $resolved['department_code'],
            $resolved['operator_code']
        );

        $allowedDepartments = ContextSwitcherController::getAllowedDepartmentCodesForUser($user);
        $operators = \App\Models\MdOperatorMirror::withoutGlobalScopes()
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['code', 'name']);

        return view('reporting.unified_reconciliation', [
            'summary' => $summary,
            'filters' => $resolved,
            'allowedDepartments' => $allowedDepartments,
            'operators' => $operators,
        ]);
    }

    protected function resolveAuthorizedFilters(Request $request): array|\Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        if (! $user || ! in_array(strtolower(trim((string) $user->role)), ['direktur', 'mr'], true)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'department_code' => 'nullable|string|max:20',
            'operator_code' => 'nullable|string|max:30',
        ]);

        $startDate = $validated['start_date'] ?? date('Y-m-d');
        $endDate = $validated['end_date'] ?? $startDate;
        $allowed = ContextSwitcherController::getAllowedDepartmentCodesForUser($user);

        $requestedDept = isset($validated['department_code']) ? trim((string) $validated['department_code']) : null;
        if ($requestedDept !== null && $requestedDept !== '' && strtolower($requestedDept) !== 'all') {
            if (! in_array($requestedDept, $allowed, true)) {
                return response()->json(['error' => 'Departemen tidak diizinkan.'], 403);
            }
            $departmentCode = $requestedDept;
        } elseif ($requestedDept !== null && strtolower($requestedDept) === 'all') {
            $departmentCode = null;
        } else {
            $sessionDept = session('selected_department_code');
            $departmentCode = ($sessionDept && in_array($sessionDept, $allowed, true)) ? $sessionDept : null;
        }

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'department_code' => $departmentCode,
            'operator_code' => $validated['operator_code'] ?? null,
        ];
    }
}
