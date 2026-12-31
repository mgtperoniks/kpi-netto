<?php

namespace App\Http\Controllers;

use App\Models\OperatorWorkInterval;
use App\Models\OperatorWorkSession;
use App\Models\OperatorWorkSessionItem;
use App\Services\WorkDurationCalculator;
use App\Services\WorkSessionService;
use Illuminate\Http\Request;

class WorkSessionController extends Controller
{
    public function __construct(
        protected WorkSessionService $workSessionService,
        protected WorkDurationCalculator $durationCalculator,
        protected \App\Services\ProductionClaimService $claimService
    ) {}

    /**
     * Render the Work Session UI page.
     */
    public function page(Request $request)
    {
        $user = $request->user();
        if (! $this->claimService->canMutateClaims($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuka Work Session.');
        }

        $activeDept = $this->claimService->resolveActiveDepartment($user);

        return view('production.work_session', [
            'activeDepartment' => $activeDept,
            'defaultDate' => date('Y-m-d'),
        ]);
    }

    /**
     * List work sessions owned by the authenticated actor (defaults to DRAFT, paginated).
     */
    public function index(Request $request)
    {
        $validated = $request->validate([
            'status' => 'nullable|string|in:DRAFT,SUBMITTED,CANCELLED',
            'production_date' => 'nullable|date',
            'per_page' => 'nullable|integer|min:1|max:50',
        ]);

        $paginator = $this->workSessionService->listSessions($request->user(), $validated);

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())->map(fn (OperatorWorkSession $s) => $this->formatSessionSummary($s))->values()->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Lookup active Netto operators, active ProcessTargets for production_date, and DateLock status.
     */
    public function lookups(Request $request)
    {
        $user = $request->user();
        if (! $this->claimService->canMutateClaims($user)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $activeDept = $this->claimService->resolveActiveDepartment($user);
        if ($activeDept === null) {
            return response()->json([
                'success' => false,
                'message' => 'Konteks departemen aktif tidak tersedia.',
            ], 422);
        }

        $date = (string) ($request->get('production_date') ?: date('Y-m-d'));
        $ts = strtotime($date) ?: time();
        $month = (int) date('n', $ts);
        $year = (int) date('Y', $ts);

        $operators = \App\Models\MdOperatorMirror::withoutGlobalScope(\App\Models\Scopes\DepartmentScope::class)
            ->where('status', 'active')
            ->when(str_starts_with($activeDept, '403.'), fn ($q) => $q->where('department_code', 'like', '403.%'))
            ->orderBy('employment_seq')
            ->orderBy('name')
            ->get(['code', 'name', 'department_code']);

        $processes = \App\Models\ProcessTarget::withoutGlobalScopes()
            ->where('department_code', $activeDept)
            ->where('month', $month)
            ->where('year', $year)
            ->orderBy('process_name')
            ->get(['id', 'department_code', 'process_name', 'month', 'year', 'target_qty']);

        return response()->json([
            'success' => true,
            'department_code' => $activeDept,
            'production_date' => date('Y-m-d', $ts),
            'is_date_locked' => \App\Services\DateLockService::isLocked(date('Y-m-d', $ts)),
            'operators' => $operators,
            'processes' => $processes,
        ]);
    }

    /**
     * Create a new DRAFT work session or resume the actor's existing DRAFT.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'production_date' => 'required|date',
            'operator_code' => 'required|string|max:30',
            'process_id' => 'required|integer',
        ]);

        $result = $this->workSessionService->createOrResumeSession($validated, $request->user());

        return response()->json([
            'success' => true,
            'resumed' => $result['resumed'],
            'session' => $this->formatSessionPayload($result['session']),
        ], $result['resumed'] ? 200 : 201);
    }

    /**
     * Show a work session owned by the authenticated actor.
     */
    public function show(Request $request, OperatorWorkSession $session)
    {
        $loaded = $this->workSessionService->getSession($session, $request->user());

        return response()->json([
            'success' => true,
            'session' => $this->formatSessionPayload($loaded),
        ]);
    }

    /**
     * Add a work interval to a DRAFT session.
     */
    public function addInterval(Request $request, OperatorWorkSession $session)
    {
        $validated = $request->validate([
            'time_start' => 'required|date_format:H:i',
            'time_end' => 'required|date_format:H:i',
        ]);

        $interval = $this->workSessionService->addInterval($session, $validated, $request->user());

        return response()->json([
            'success' => true,
            'interval' => $this->formatInterval($interval),
            'session' => $this->formatSessionPayload($session->fresh(['intervals', 'items', 'operator'])),
        ], 201);
    }

    /**
     * Update an existing work interval in a DRAFT session.
     */
    public function updateInterval(Request $request, OperatorWorkSession $session, OperatorWorkInterval $interval)
    {
        $validated = $request->validate([
            'time_start' => 'required|date_format:H:i',
            'time_end' => 'required|date_format:H:i',
        ]);

        $updated = $this->workSessionService->updateInterval($session, $interval, $validated, $request->user());

        return response()->json([
            'success' => true,
            'interval' => $this->formatInterval($updated),
            'session' => $this->formatSessionPayload($session->fresh(['intervals', 'items', 'operator'])),
        ]);
    }

    /**
     * Delete a work interval from a DRAFT session.
     */
    public function deleteInterval(Request $request, OperatorWorkSession $session, OperatorWorkInterval $interval)
    {
        $this->workSessionService->deleteInterval($session, $interval, $request->user());

        return response()->json([
            'success' => true,
            'session' => $this->formatSessionPayload($session->fresh(['intervals', 'items', 'operator'])),
        ]);
    }

    /**
     * Scan/add a kitir into a DRAFT session cart.
     */
    public function addItem(Request $request, OperatorWorkSession $session)
    {
        $validated = $request->validate([
            'traveler_number' => 'required|string|max:60',
        ]);

        $result = $this->workSessionService->addItem($session, $validated, $request->user());

        return response()->json([
            'success' => true,
            'duplicate' => $result['duplicate'],
            'existing_ok_qty' => $result['existing_ok_qty'],
            'requires_override' => $result['requires_override'],
            'item' => $result['item'],
            'session' => $this->formatSessionPayload($session->fresh(['intervals', 'items', 'operator'])),
        ], $result['duplicate'] ? 200 : 201);
    }

    /**
     * Update actual_ok_qty, reject_qty, reject_reason, and override_reason for a cart item.
     */
    public function updateItem(Request $request, OperatorWorkSession $session, OperatorWorkSessionItem $item)
    {
        $validated = $request->validate([
            'actual_ok_qty' => 'required|integer|min:0',
            'reject_qty' => 'nullable|integer|min:0',
            'reject_reason' => 'nullable|string|max:255',
            'override_reason' => 'nullable|string|max:255',
        ]);

        $updated = $this->workSessionService->updateItem($session, $item, $validated, $request->user());

        return response()->json([
            'success' => true,
            'item' => $updated,
            'session' => $this->formatSessionPayload($session->fresh(['intervals', 'items', 'operator'])),
        ]);
    }

    /**
     * Remove a cart item from a DRAFT session.
     */
    public function deleteItem(Request $request, OperatorWorkSession $session, OperatorWorkSessionItem $item)
    {
        $this->workSessionService->deleteItem($session, $item, $request->user());

        return response()->json([
            'success' => true,
            'session' => $this->formatSessionPayload($session->fresh(['intervals', 'items', 'operator'])),
        ]);
    }

    /**
     * Cancel/discard a DRAFT session.
     */
    public function cancel(Request $request, OperatorWorkSession $session)
    {
        $validated = $request->validate([
            'cancel_reason' => 'nullable|string|max:255',
        ]);

        $cancelled = $this->workSessionService->cancelDraft(
            $session,
            $request->user(),
            $validated['cancel_reason'] ?? null
        );

        return response()->json([
            'success' => true,
            'session' => $this->formatSessionPayload($cancelled->load(['intervals', 'items', 'operator'])),
        ]);
    }

    /**
     * Finalize a DRAFT session into SUBMITTED.
     */
    public function submit(Request $request, OperatorWorkSession $session)
    {
        $validated = $request->validate([
            'idempotency_key' => 'required|string|max:64',
        ]);

        $result = $this->workSessionService->submitSession(
            $session,
            $validated['idempotency_key'],
            $request->user(),
            $request->ip()
        );

        $submitted = $result['session'];

        return response()->json([
            'success' => true,
            'duplicate' => $result['duplicate'],
            'message' => $result['duplicate']
                ? 'Work session sudah disubmit sebelumnya (idempotent).'
                : "Work session #{$submitted->id} berhasil disubmit.",
            'session' => $this->formatSessionPayload($submitted),
        ], $result['duplicate'] ? 200 : 201);
    }

    /**
     * Administratively cancel a SUBMITTED work session.
     */
    public function adminCancel(Request $request, OperatorWorkSession $session)
    {
        $validated = $request->validate([
            'cancel_reason' => 'required|string|min:3|max:255',
        ]);

        $cancelled = $this->workSessionService->cancelSubmittedSession(
            $session,
            $validated['cancel_reason'],
            $request->user(),
            $request->ip()
        );

        return response()->json([
            'success' => true,
            'message' => "Work session #{$cancelled->id} berhasil dibatalkan.",
            'session' => $this->formatSessionPayload($cancelled),
        ]);
    }

    protected function formatSessionSummary(OperatorWorkSession $session): array
    {
        $totalSeconds = $session->intervals->isNotEmpty()
            ? $this->durationCalculator->calculateMergedWorkSeconds($session->intervals)
            : 0;

        return [
            'id' => $session->id,
            'department_code' => $session->department_code,
            'production_date' => $session->production_date?->format('Y-m-d'),
            'operator_code' => strtoupper((string) $session->operator_code),
            'operator_name' => $session->operator?->name ?? strtoupper((string) $session->operator_code),
            'process_target_id' => $session->process_target_id,
            'process_name' => $session->process_name,
            'status' => $session->status,
            'intervals_count' => $session->intervals->count(),
            'total_work_hours' => $this->durationCalculator->secondsToHours($totalSeconds),
            'items_count' => $session->items->count(),
            'total_reference_qty' => (int) $session->items->sum('reference_qty'),
            'total_ok_qty' => (int) $session->items->sum('actual_ok_qty'),
            'total_reject_qty' => (int) $session->items->sum('reject_qty'),
            'created_at' => $session->created_at?->toIso8601String(),
            'updated_at' => $session->updated_at?->toIso8601String(),
        ];
    }

    protected function formatSessionPayload(OperatorWorkSession $session): array
    {
        $totalSeconds = $session->intervals->isNotEmpty()
            ? $this->durationCalculator->calculateMergedWorkSeconds($session->intervals)
            : 0;

        $totalOk = (int) $session->items->sum('actual_ok_qty');
        $totalReject = (int) $session->items->sum('reject_qty');
        $achievementPercent = null;

        if ($session->isSubmitted()) {
            $activeClaims = $session->relationLoaded('claims')
                ? $session->claims->whereIn('status', ['submitted', 'corrected'])
                : $session->claims()->whereIn('status', ['submitted', 'corrected'])->get();

            $totalOk = (int) $activeClaims->sum('actual_ok_qty');
            $totalReject = (int) $activeClaims->sum('reject_qty');

            $totalTarget = $session->relationLoaded('productionLogs')
                ? (int) $session->productionLogs->sum('target_qty')
                : (int) $session->productionLogs()->sum('target_qty');

            $achievementPercent = $totalTarget > 0 ? round(($totalOk / $totalTarget) * 100, 2) : 0.0;
        }

        return [
            'id' => $session->id,
            'department_code' => $session->department_code,
            'production_date' => $session->production_date?->format('Y-m-d'),
            'operator_code' => strtoupper((string) $session->operator_code),
            'operator_name' => $session->operator?->name ?? strtoupper((string) $session->operator_code),
            'process_target_id' => $session->process_target_id,
            'process_name' => $session->process_name,
            'status' => $session->status,
            'created_by' => $session->created_by,
            'created_by_name' => $session->created_by_name,
            'created_at' => $session->created_at?->toIso8601String(),
            'updated_at' => $session->updated_at?->toIso8601String(),
            'submitted_by' => $session->submitted_by,
            'submitted_by_name' => $session->submitted_by_name,
            'submitted_at' => $session->submitted_at?->toIso8601String(),
            'items_count' => $session->items->count(),
            'intervals_count' => $session->intervals->count(),
            'total_work_seconds' => $totalSeconds,
            'total_work_hours' => $this->durationCalculator->secondsToHours($totalSeconds),
            'total_reference_qty' => (int) $session->items->sum('reference_qty'),
            'total_ok_qty' => $totalOk,
            'total_reject_qty' => $totalReject,
            'achievement_percent' => $achievementPercent,
            'intervals' => $session->intervals->map(fn (OperatorWorkInterval $i) => $this->formatInterval($i))->values()->all(),
            'items' => $session->items->values()->all(),
        ];
    }

    protected function formatInterval(OperatorWorkInterval $interval): array
    {
        return [
            'id' => $interval->id,
            'work_session_id' => $interval->work_session_id,
            'start_at' => $interval->start_at?->format('Y-m-d H:i:s'),
            'end_at' => $interval->end_at?->format('Y-m-d H:i:s'),
            'time_start' => $interval->start_at?->format('H:i'),
            'time_end' => $interval->end_at?->format('H:i'),
            'work_seconds' => (int) $interval->work_seconds,
            'work_hours' => $interval->work_hours,
        ];
    }
}
