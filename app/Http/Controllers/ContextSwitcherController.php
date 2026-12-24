<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ContextSwitcherController extends Controller
{
    /**
     * Get available departments for the current user.
     */
    public function getDepartments()
    {
        $user = Auth::user();
        $departments = [];

        // Direktur, MR, HR, Guest (and Special HR Emails): Can see all bubut departments
        $isSpecialHr = in_array($user->email, ['adminhr@peroniks.com', 'managerhr@peroniks.com']);

        if (in_array($user->role, ['direktur', 'mr', 'hr_admin', 'hr_manager', 'guest']) || $isSpecialHr) {
            $departments = \Illuminate\Support\Facades\DB::connection('master')
                ->table('md_departments')
                ->whereIn('code', ['403.1.1', '403.2.1', '403.4.1'])
                ->where('status', 'active')
                ->orderBy('code')
                ->get(['code', 'name']);
        }

        // Manager: Can see allowed departments
        if ($user->role === 'manager') {
            $allowedDepts = array_merge(
                [$user->department_code],
                $user->additional_department_codes ?? []
            );
            $allowedDepts = array_filter($allowedDepts);

            $departments = \Illuminate\Support\Facades\DB::connection('master')
                ->table('md_departments')
                ->where('status', 'active')
                ->where(function ($q) use ($allowedDepts) {
                    foreach ($allowedDepts as $code) {
                        $q->orWhere('code', 'LIKE', $code . '%');
                    }
                })
                ->orderBy('code')
                ->get(['code', 'name']);
        }

        return response()->json([
            'current' => session('selected_department_code', 'all'),
            'departments' => $departments,
        ]);
    }

    /**
     * Check if user has a context-switcher role.
     */
    public static function isContextSwitcher($user): bool
    {
        if (! $user) {
            return false;
        }

        $isSpecialHr = in_array($user->email, ['adminhr@peroniks.com', 'managerhr@peroniks.com'], true);

        return in_array($user->role, ['direktur', 'mr', 'manager', 'hr_admin', 'hr_manager', 'guest'], true) || $isSpecialHr;
    }

    /**
     * Get allowed department codes for a context-switcher user.
     *
     * @return array<int, string>
     */
    public static function getAllowedDepartmentCodesForUser($user): array
    {
        if (! self::isContextSwitcher($user)) {
            return [];
        }

        $isSpecialHr = in_array($user->email, ['adminhr@peroniks.com', 'managerhr@peroniks.com'], true);
        $isGlobal = in_array($user->role, ['direktur', 'mr', 'hr_admin', 'hr_manager', 'guest'], true) || $isSpecialHr;

        try {
            if ($isGlobal) {
                return DB::connection('master')
                    ->table('md_departments')
                    ->whereIn('code', ['403.1.1', '403.2.1', '403.4.1'])
                    ->where('status', 'active')
                    ->orderBy('code')
                    ->pluck('code')
                    ->all();
            }

            if ($user->role === 'manager') {
                $allowedPrefixes = array_filter(array_merge(
                    [$user->department_code],
                    $user->additional_department_codes ?? []
                ));

                if (empty($allowedPrefixes)) {
                    return [];
                }

                return DB::connection('master')
                    ->table('md_departments')
                    ->where('status', 'active')
                    ->where(function ($q) use ($allowedPrefixes) {
                        foreach ($allowedPrefixes as $code) {
                            $q->orWhere('code', 'LIKE', $code . '%');
                        }
                    })
                    ->orderBy('code')
                    ->pluck('code')
                    ->all();
            }
        } catch (Throwable $e) {
            Log::error('[ContextSwitcher:ERROR] Failed to resolve allowed departments.', [
                'exception' => get_class($e),
            ]);

            return [];
        }

        return [];
    }

    /**
     * Set the selected department context.
     */
    public function setDepartment(Request $request)
    {
        $user = Auth::user();
        $rawCode = $request->input('department_code');
        $code = $rawCode !== null ? trim((string) $rawCode) : '';

        if (! self::isContextSwitcher($user)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if ($code === '') {
            return response()->json(['error' => 'Department code tidak boleh kosong.'], 422);
        }

        if (strtolower($code) === 'all') {
            session()->forget('selected_department_code');

            return response()->json([
                'success' => true,
                'selected' => 'all',
            ]);
        }

        $allowedDepartments = self::getAllowedDepartmentCodesForUser($user);
        if (! in_array($code, $allowedDepartments, true)) {
            return response()->json(['error' => 'Departemen tidak diizinkan untuk akun Anda.'], 403);
        }

        session(['selected_department_code' => $code]);

        return response()->json([
            'success' => true,
            'selected' => $code,
        ]);
    }
}
