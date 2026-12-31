<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DowntimeController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ProductionController;
use App\Http\Controllers\RejectController;
use App\Http\Controllers\TrackingDowntimeController;
use App\Http\Controllers\TrackingMachineController;
use App\Http\Controllers\TrackingOperatorController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login']);
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

Route::middleware('auth')->group(function () {
    /*
    |--------------------------------------------------------------------------
    | Redirect Default
    |--------------------------------------------------------------------------
    */
    Route::get('/', fn () => redirect()->route('dashboard'));

    /*
    |--------------------------------------------------------------------------
    | Dashboard
    |--------------------------------------------------------------------------
    */
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

    Route::get('/dashboard/operator', [DashboardController::class, 'operatorDashboard'])
        ->name('dashboard.operator');

    Route::get('/leaderboard', [\App\Http\Controllers\LeaderboardController::class, 'index'])
        ->name('leaderboard.index');
    Route::get('/leaderboard/export/pdf', [\App\Http\Controllers\LeaderboardController::class, 'exportPdf'])
        ->name('leaderboard.export.pdf');
    Route::get('/leaderboard/export/excel', [\App\Http\Controllers\LeaderboardController::class, 'exportExcel'])
        ->name('leaderboard.export.excel');

    /*
    |--------------------------------------------------------------------------
    | Production
    |--------------------------------------------------------------------------
    */
    Route::prefix('production')->name('production.')->group(function () {

        Route::get('/create', [ProductionController::class, 'create'])
            ->name('create');

        Route::post('/store', [ProductionController::class, 'store'])
            ->name('store');

        Route::prefix('claims')->name('claims.')->group(function () {
            Route::get('/', [\App\Http\Controllers\ProductionClaimController::class, 'index'])->name('index');
            Route::post('/store', [\App\Http\Controllers\ProductionClaimController::class, 'store'])->name('store');
            Route::put('/{claim}/correct', [\App\Http\Controllers\ProductionClaimController::class, 'correct'])->name('correct');
            Route::post('/{claim}/cancel', [\App\Http\Controllers\ProductionClaimController::class, 'cancel'])->name('cancel');
        });

        Route::get('/work-session', [\App\Http\Controllers\WorkSessionController::class, 'page'])->name('work_sessions.page');

        Route::prefix('work-sessions')->name('work_sessions.')->group(function () {
            Route::get('/', [\App\Http\Controllers\WorkSessionController::class, 'index'])->name('index');
            Route::get('/lookups', [\App\Http\Controllers\WorkSessionController::class, 'lookups'])->name('lookups');
            Route::post('/', [\App\Http\Controllers\WorkSessionController::class, 'store'])->name('store');
            Route::get('/{session}', [\App\Http\Controllers\WorkSessionController::class, 'show'])->name('show');
            Route::post('/{session}/intervals', [\App\Http\Controllers\WorkSessionController::class, 'addInterval'])->name('intervals.store');
            Route::put('/{session}/intervals/{interval}', [\App\Http\Controllers\WorkSessionController::class, 'updateInterval'])->name('intervals.update');
            Route::delete('/{session}/intervals/{interval}', [\App\Http\Controllers\WorkSessionController::class, 'deleteInterval'])->name('intervals.destroy');
            Route::post('/{session}/items', [\App\Http\Controllers\WorkSessionController::class, 'addItem'])->name('items.store');
            Route::patch('/{session}/items/{item}', [\App\Http\Controllers\WorkSessionController::class, 'updateItem'])->name('items.update');
            Route::delete('/{session}/items/{item}', [\App\Http\Controllers\WorkSessionController::class, 'deleteItem'])->name('items.destroy');
            Route::post('/{session}/cancel', [\App\Http\Controllers\WorkSessionController::class, 'cancel'])->name('cancel');
            Route::post('/{session}/admin-cancel', [\App\Http\Controllers\WorkSessionController::class, 'adminCancel'])->name('admin_cancel');
            Route::post('/{session}/submit', [\App\Http\Controllers\WorkSessionController::class, 'submit'])->name('submit');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Reject
    |--------------------------------------------------------------------------
    */
    Route::prefix('reject')->name('reject.')->group(function () {

        Route::get('/', [RejectController::class, 'index'])
            ->name('index');

        Route::get('/create', [RejectController::class, 'create'])
            ->name('create');

        Route::post('/store', [RejectController::class, 'store'])
            ->name('store');
    });

    /*
    |--------------------------------------------------------------------------
    | Downtime
    |--------------------------------------------------------------------------
    */
    Route::prefix('downtime')->name('downtime.')->group(function () {

        Route::get('/create', [DowntimeController::class, 'create'])
            ->name('create');

        Route::post('/store', [DowntimeController::class, 'store'])
            ->name('store');

        Route::get('/', [TrackingDowntimeController::class, 'index'])
            ->name('tracking');

        Route::get('/tracking/pdf', [TrackingDowntimeController::class, 'exportPdf'])
            ->name('tracking.pdf');
    });

    /*
    |--------------------------------------------------------------------------
    | Tracking
    |--------------------------------------------------------------------------
    */
    Route::prefix('tracking')->name('tracking.')->group(function () {

        Route::prefix('operator')->name('operator.')->group(function () {

            Route::get('/', [TrackingOperatorController::class, 'index'])
                ->name('index');

            Route::get('/pdf', [TrackingOperatorController::class, 'exportPdf'])
                ->name('pdf');

            Route::get('/{operator}/{date}', [TrackingOperatorController::class, 'show'])
                ->name('show');
        });

        Route::prefix('mesin')->name('mesin.')->group(function () {

            Route::get('/', [TrackingMachineController::class, 'index'])
                ->name('index');

            Route::get('/pdf', [TrackingMachineController::class, 'exportPdf'])
                ->name('pdf');

            Route::get('/{machine}/{date}', [TrackingMachineController::class, 'show'])
                ->name('show');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Daily Report (Daftar Harian)
    |--------------------------------------------------------------------------
    */
    Route::prefix('daily-report')->name('daily_report.')->group(function () {

        Route::prefix('operator')->name('operator.')->group(function () {
            Route::get('/', [\App\Http\Controllers\DailyReportController::class, 'operatorIndex'])->name('index');
            Route::get('/show/{date}', [\App\Http\Controllers\DailyReportController::class, 'operatorShow'])->name('show');
            Route::get('/edit/{id}', [\App\Http\Controllers\DailyReportController::class, 'operatorEdit'])->name('edit');
            Route::put('/update/{id}', [\App\Http\Controllers\DailyReportController::class, 'operatorUpdate'])->name('update');
            Route::delete('/destroy/{id}', [\App\Http\Controllers\DailyReportController::class, 'operatorDestroy'])->name('destroy');
            Route::get('/pdf/{date}', [\App\Http\Controllers\DailyReportController::class, 'operatorExportPdf'])->name('pdf');
            // Re-use lock toggle as it is date-based
            Route::post('/toggle-lock', [\App\Http\Controllers\DailyReportController::class, 'toggleLock'])->name('toggle_lock');
        });

        Route::prefix('reject')->name('reject.')->group(function () {
            Route::get('/', [\App\Http\Controllers\DailyReportController::class, 'rejectIndex'])->name('index');
            Route::get('/show/{date}', [\App\Http\Controllers\DailyReportController::class, 'rejectShow'])->name('show');
            Route::delete('/destroy/{id}', [\App\Http\Controllers\DailyReportController::class, 'rejectDestroy'])->name('destroy');
            Route::get('/pdf/{date}', [\App\Http\Controllers\DailyReportController::class, 'rejectExportPdf'])->name('pdf');
        });

        Route::prefix('downtime')->name('downtime.')->group(function () {
            Route::get('/', [\App\Http\Controllers\DailyReportController::class, 'downtimeIndex'])->name('index');
            Route::get('/show/{date}', [\App\Http\Controllers\DailyReportController::class, 'downtimeShow'])->name('show');
            Route::delete('/destroy/{id}', [\App\Http\Controllers\DailyReportController::class, 'downtimeDestroy'])->name('destroy');
            Route::get('/pdf/{date}', [\App\Http\Controllers\DailyReportController::class, 'downtimeExportPdf'])->name('pdf');
            // Re-use lock toggle as it is date-based
            Route::post('/toggle-lock', [\App\Http\Controllers\DailyReportController::class, 'toggleLock'])->name('toggle_lock');
        });

    });

    /*
    |--------------------------------------------------------------------------
    | HR Report
    |--------------------------------------------------------------------------
    | Monitoring anomali, issue harian, dan tindak lanjut perbaikan.
    */
    Route::prefix('hr-report')->name('hr_report.')->group(function () {
        Route::get('/', [\App\Http\Controllers\HrReportController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\HrReportController::class, 'create'])->name('create');
        Route::post('/store', [\App\Http\Controllers\HrReportController::class, 'store'])->name('store');
        Route::get('/{id}', [\App\Http\Controllers\HrReportController::class, 'show'])->name('show');
        Route::get('/{id}/edit', [\App\Http\Controllers\HrReportController::class, 'edit'])->name('edit');
        Route::put('/{id}', [\App\Http\Controllers\HrReportController::class, 'update'])->name('update');
        Route::delete('/{id}', [\App\Http\Controllers\HrReportController::class, 'destroy'])->name('destroy');
        Route::get('/{id}/pdf', [\App\Http\Controllers\HrReportController::class, 'exportPdf'])->name('pdf');
        Route::patch('/{id}/status', [\App\Http\Controllers\HrReportController::class, 'updateStatus'])->name('update_status');
        Route::post('/{id}/submit', [\App\Http\Controllers\HrReportController::class, 'submit'])->name('submit');
        Route::post('/{id}/approve', [\App\Http\Controllers\HrReportController::class, 'approve'])->name('approve');
        Route::post('/{id}/reject', [\App\Http\Controllers\HrReportController::class, 'reject'])->name('reject');
    });

    /*
    |--------------------------------------------------------------------------
    | Export
    |--------------------------------------------------------------------------
    */
    Route::prefix('export')->name('export.')->group(function () {

        Route::get('/operator/{date?}', [ExportController::class, 'operatorKpi'])
            ->name('operator');

        Route::get('/machine/{date}', [ExportController::class, 'machineKpi'])
            ->name('machine');

        Route::get('/downtime/{date}', [ExportController::class, 'downtime'])
            ->name('downtime');
    });

    /*
    |--------------------------------------------------------------------------
    | Settings (Process Targets)
    |--------------------------------------------------------------------------
    */
    Route::get('/settings', [\App\Http\Controllers\SettingController::class, 'index'])->name('settings.index');
    Route::post('/settings', [\App\Http\Controllers\SettingController::class, 'updateTargets'])->name('settings.update');

    /*
    |--------------------------------------------------------------------------
    | Audit Logs (MR & Direktur Only)
    |--------------------------------------------------------------------------
    */
    Route::get('/audit-logs', [\App\Http\Controllers\AuditLogController::class, 'index'])
        ->name('audit_logs.index');

    /*
    |--------------------------------------------------------------------------
    | Internal API / Autocomplete
    |--------------------------------------------------------------------------
    */
    Route::prefix('api')->name('api.')->group(function () {
        Route::get('/search/items', [\App\Http\Controllers\AutocompleteController::class, 'searchItems'])->name('search.items');
        Route::get('/search/operators', [\App\Http\Controllers\AutocompleteController::class, 'searchOperators'])->name('search.operators');
        Route::get('/search/machines', [\App\Http\Controllers\AutocompleteController::class, 'searchMachines'])->name('search.machines');
        Route::get('/search/heat-numbers', [\App\Http\Controllers\AutocompleteController::class, 'searchHeatNumbers'])->name('search.heat_numbers');
        Route::get('/resolve/ktr', [\App\Http\Controllers\AutocompleteController::class, 'resolveKtr'])->name('resolve.ktr');
        Route::get('/reporting/unified-comparison', [\App\Http\Controllers\UnifiedReportingController::class, 'comparison'])->name('reporting.unified_comparison');
        Route::get('/item-stats/{code}', [\App\Http\Controllers\AutocompleteController::class, 'getItemStats'])->name('item.stats');

        Route::any('/sync', [\App\Http\Controllers\ManualSyncController::class, 'sync'])->name('manual.sync');

        // Context Switcher
        Route::get('/context/departments', [\App\Http\Controllers\ContextSwitcherController::class, 'getDepartments'])->name('context.departments');
        Route::post('/context/set', [\App\Http\Controllers\ContextSwitcherController::class, 'setDepartment'])->name('context.set');
    });

    Route::get('/reporting/unified-reconciliation', [\App\Http\Controllers\UnifiedReportingController::class, 'reconciliation'])
        ->name('reporting.unified_reconciliation');
});
