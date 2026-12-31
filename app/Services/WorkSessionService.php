<?php

namespace App\Services;

use App\Models\ClaimAuditLog;
use App\Models\MdHeatNumberMirror;
use App\Models\MdOperatorMirror;
use App\Models\OperatorWorkInterval;
use App\Models\OperatorWorkSession;
use App\Models\OperatorWorkSessionItem;
use App\Models\ProcessTarget;
use App\Models\ProductionClaim;
use App\Models\ProductionLog;
use App\Models\Scopes\DepartmentScope;
use App\Models\User;
use App\Services\Integration\KitirResolverService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class WorkSessionService
{
    public function __construct(
        protected ProductionClaimService $claimService,
        protected KitirResolverService $kitirResolver,
        protected WorkDurationCalculator $durationCalculator
    ) {}

    /**
     * Create a new DRAFT session or resume the actor's existing DRAFT for (department, date, operator, process).
     *
     * @return array{session: OperatorWorkSession, resumed: bool}
     */
    public function createOrResumeSession(array $data, User $actor): array
    {
        if (! $this->claimService->canMutateClaims($actor)) {
            throw new AuthorizationException('Anda tidak memiliki hak akses untuk mengelola work session.');
        }

        $activeDept = $this->claimService->resolveActiveDepartment($actor);
        if ($activeDept === null) {
            throw ValidationException::withMessages([
                'department_code' => 'Konteks departemen aktif tidak tersedia.',
            ]);
        }

        $productionDate = (string) $data['production_date'];
        if (DateLockService::isLocked($productionDate)) {
            throw ValidationException::withMessages([
                'production_date' => "Tanggal {$productionDate} sudah dikunci.",
            ]);
        }

        $operatorCode = strtolower(trim((string) $data['operator_code']));
        $operator = MdOperatorMirror::withoutGlobalScope(DepartmentScope::class)
            ->whereRaw('LOWER(TRIM(code)) = ?', [$operatorCode])
            ->where('status', 'active')
            ->first();

        if (! $operator) {
            throw ValidationException::withMessages([
                'operator_code' => 'Operator tidak ditemukan atau tidak aktif.',
            ]);
        }

        $processTarget = ProcessTarget::withoutGlobalScopes()->find($data['process_id'] ?? null);
        if (! $processTarget) {
            throw ValidationException::withMessages([
                'process_id' => 'Proses Netto tidak ditemukan.',
            ]);
        }

        if ($processTarget->department_code !== $activeDept) {
            throw ValidationException::withMessages([
                'process_id' => "Proses {$processTarget->process_name} ({$processTarget->department_code}) tidak sesuai dengan departemen aktif ({$activeDept}).",
            ]);
        }

        $processName = trim((string) $processTarget->process_name);
        $canonicalOpCode = strtolower(trim((string) $operator->code));

        return DB::transaction(function () use (
            $actor,
            $activeDept,
            $productionDate,
            $canonicalOpCode,
            $processTarget,
            $processName
        ) {
            MdOperatorMirror::withoutGlobalScope(DepartmentScope::class)
                ->whereRaw('LOWER(TRIM(code)) = ?', [$canonicalOpCode])
                ->lockForUpdate()
                ->first();

            $existingDraft = OperatorWorkSession::withoutGlobalScopes()
                ->where('department_code', $activeDept)
                ->whereDate('production_date', $productionDate)
                ->where('operator_code', $canonicalOpCode)
                ->where('process_name', $processName)
                ->where('created_by', $actor->id)
                ->where('status', OperatorWorkSession::STATUS_DRAFT)
                ->orderByDesc('id')
                ->first();

            if ($existingDraft) {
                return [
                    'session' => $existingDraft->load(['intervals', 'items', 'operator']),
                    'resumed' => true,
                ];
            }

            $session = OperatorWorkSession::withoutGlobalScopes()->create([
                'department_code' => $activeDept,
                'production_date' => $productionDate,
                'operator_code' => $canonicalOpCode,
                'process_target_id' => $processTarget->id,
                'process_name' => $processName,
                'status' => OperatorWorkSession::STATUS_DRAFT,
                'created_by' => $actor->id,
                'created_by_name' => $actor->name,
            ]);

            return [
                'session' => $session->load(['intervals', 'items', 'operator']),
                'resumed' => false,
            ];
        });
    }

    /**
     * Retrieve a session strictly enforcing DepartmentScope and draft ownership.
     */
    public function getSession(OperatorWorkSession $session, User $actor): OperatorWorkSession
    {
        $this->assertCanAccessSession($session, $actor);

        return $session->load(['intervals', 'items', 'operator', 'claims', 'productionLogs']);
    }

    /**
     * List work sessions owned by the authenticated actor in their active department (defaults to DRAFT).
     */
    public function listSessions(User $actor, array $filters = []): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        if (! $this->claimService->canMutateClaims($actor)) {
            throw new AuthorizationException('Anda tidak memiliki hak akses untuk melihat daftar work session.');
        }

        $activeDept = $this->claimService->resolveActiveDepartment($actor);
        if ($activeDept === null) {
            throw ValidationException::withMessages([
                'department_code' => 'Konteks departemen aktif tidak tersedia.',
            ]);
        }

        $status = strtoupper(trim((string) ($filters['status'] ?? OperatorWorkSession::STATUS_DRAFT)));
        if (! in_array($status, [
            OperatorWorkSession::STATUS_DRAFT,
            OperatorWorkSession::STATUS_SUBMITTED,
            OperatorWorkSession::STATUS_CANCELLED,
        ], true)) {
            $status = OperatorWorkSession::STATUS_DRAFT;
        }

        $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 15)));

        $query = OperatorWorkSession::withoutGlobalScopes()
            ->with(['intervals', 'items', 'operator'])
            ->where('department_code', $activeDept)
            ->where('created_by', $actor->id)
            ->where('status', $status);

        if (! empty($filters['production_date'])) {
            $query->whereDate('production_date', (string) $filters['production_date']);
        }

        return $query->orderByDesc('production_date')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Add a work interval to a DRAFT session with overlap validation (intra-session, inter-session, cross-midnight).
     */
    public function addInterval(OperatorWorkSession $session, array $data, User $actor): OperatorWorkInterval
    {
        $this->assertCanMutateDraft($session, $actor);

        $prodDate = $session->production_date->format('Y-m-d');
        $range = $this->buildValidatedRange($prodDate, (string) $data['time_start'], (string) $data['time_end']);

        return DB::transaction(function () use ($session, $range, $actor) {
            $this->lockOperatorForSession($session->operator_code);

            $lockedSession = OperatorWorkSession::withoutGlobalScopes()
                ->where('id', $session->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanMutateDraft($lockedSession, $actor);
            $this->assertNoOverlap(
                $lockedSession->department_code,
                $lockedSession->operator_code,
                $range['start_at'],
                $range['end_at']
            );

            return OperatorWorkInterval::create([
                'work_session_id' => $lockedSession->id,
                'start_at' => $range['start_at']->format('Y-m-d H:i:s'),
                'end_at' => $range['end_at']->format('Y-m-d H:i:s'),
                'work_seconds' => $range['work_seconds'],
            ]);
        });
    }

    /**
     * Update an existing work interval in a DRAFT session.
     */
    public function updateInterval(
        OperatorWorkSession $session,
        OperatorWorkInterval $interval,
        array $data,
        User $actor
    ): OperatorWorkInterval {
        $this->assertIntervalBelongsToSession($session, $interval);
        $this->assertCanMutateDraft($session, $actor);

        $prodDate = $session->production_date->format('Y-m-d');
        $range = $this->buildValidatedRange($prodDate, (string) $data['time_start'], (string) $data['time_end']);

        return DB::transaction(function () use ($session, $interval, $range, $actor) {
            $this->lockOperatorForSession($session->operator_code);

            $lockedSession = OperatorWorkSession::withoutGlobalScopes()
                ->where('id', $session->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanMutateDraft($lockedSession, $actor);

            $lockedInterval = OperatorWorkInterval::where('id', $interval->id)
                ->where('work_session_id', $lockedSession->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertNoOverlap(
                $lockedSession->department_code,
                $lockedSession->operator_code,
                $range['start_at'],
                $range['end_at'],
                $lockedInterval->id
            );

            $lockedInterval->update([
                'start_at' => $range['start_at']->format('Y-m-d H:i:s'),
                'end_at' => $range['end_at']->format('Y-m-d H:i:s'),
                'work_seconds' => $range['work_seconds'],
            ]);

            return $lockedInterval->fresh();
        });
    }

    /**
     * Delete a work interval from a DRAFT session.
     */
    public function deleteInterval(
        OperatorWorkSession $session,
        OperatorWorkInterval $interval,
        User $actor
    ): void {
        $this->assertIntervalBelongsToSession($session, $interval);
        $this->assertCanMutateDraft($session, $actor);

        DB::transaction(function () use ($session, $interval, $actor) {
            $this->lockOperatorForSession($session->operator_code);

            $lockedSession = OperatorWorkSession::withoutGlobalScopes()
                ->where('id', $session->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanMutateDraft($lockedSession, $actor);

            OperatorWorkInterval::where('id', $interval->id)
                ->where('work_session_id', $lockedSession->id)
                ->delete();
        });
    }

    /**
     * Scan/add a kitir into a DRAFT session cart (idempotent on duplicate traveler in the same session).
     *
     * @return array{item: OperatorWorkSessionItem, duplicate: bool, existing_ok_qty: int, requires_override: bool}
     */
    public function addItem(OperatorWorkSession $session, array $data, User $actor): array
    {
        $this->assertCanMutateDraft($session, $actor);

        $activeDept = $this->claimService->resolveActiveDepartment($actor);
        $cleanKtr = strtoupper(trim((string) $data['traveler_number']));
        $resolved = $this->kitirResolver->resolve($cleanKtr, $activeDept);

        if (! ($resolved['success'] ?? false)) {
            throw ValidationException::withMessages([
                'traveler_number' => $resolved['message'] ?? 'Kitir tidak valid.',
            ]);
        }

        return DB::transaction(function () use ($session, $cleanKtr, $actor) {
            $lockedSession = OperatorWorkSession::withoutGlobalScopes()
                ->where('id', $session->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanMutateDraft($lockedSession, $actor);

            $existing = OperatorWorkSessionItem::where('work_session_id', $lockedSession->id)
                ->where('traveler_number', $cleanKtr)
                ->first();

            $existingOkForProcess = $this->getExistingActiveOkQty($cleanKtr, $lockedSession->process_name);

            if ($existing) {
                $requiresOverride = ($existingOkForProcess + (int) $existing->actual_ok_qty) > (int) $existing->reference_qty;

                return [
                    'item' => $existing,
                    'duplicate' => true,
                    'existing_ok_qty' => $existingOkForProcess,
                    'requires_override' => $requiresOverride,
                ];
            }

            $kitir = MdHeatNumberMirror::where('traveler_number', $cleanKtr)->first();
            if (! $kitir || strtolower(trim((string) $kitir->status)) !== 'active') {
                throw ValidationException::withMessages([
                    'traveler_number' => "Kitir ({$cleanKtr}) tidak ditemukan atau berstatus tidak aktif.",
                ]);
            }

            $referenceQty = (int) $kitir->cor_qty;
            $item = OperatorWorkSessionItem::create([
                'work_session_id' => $lockedSession->id,
                'traveler_number' => $kitir->traveler_number,
                'heat_number_mirror_id' => $kitir->id,
                'heat_number' => trim((string) $kitir->heat_number),
                'item_code' => $kitir->item_code !== null && trim((string) $kitir->item_code) !== '' ? trim((string) $kitir->item_code) : null,
                'item_name' => $kitir->item_name !== null && trim((string) $kitir->item_name) !== '' ? trim((string) $kitir->item_name) : null,
                'reference_qty' => $referenceQty,
                'actual_ok_qty' => $referenceQty,
                'reject_qty' => 0,
            ]);

            $requiresOverride = ($existingOkForProcess + $referenceQty) > $referenceQty;

            return [
                'item' => $item,
                'duplicate' => false,
                'existing_ok_qty' => $existingOkForProcess,
                'requires_override' => $requiresOverride,
            ];
        });
    }

    /**
     * Update actual OK, reject, reject_reason, and override_reason for an item in a DRAFT session.
     */
    public function updateItem(
        OperatorWorkSession $session,
        OperatorWorkSessionItem $item,
        array $data,
        User $actor
    ): OperatorWorkSessionItem {
        $this->assertItemBelongsToSession($session, $item);
        $this->assertCanMutateDraft($session, $actor);

        $actualOkQty = (int) $data['actual_ok_qty'];
        $rejectQty = (int) ($data['reject_qty'] ?? 0);

        if ($actualOkQty < 0 || $rejectQty < 0) {
            throw ValidationException::withMessages([
                'actual_ok_qty' => 'Kuantitas OK dan Reject tidak boleh bernilai negatif.',
            ]);
        }

        if ($actualOkQty + $rejectQty <= 0) {
            throw ValidationException::withMessages([
                'actual_ok_qty' => 'Total kuantitas OK dan Reject harus lebih dari 0.',
            ]);
        }

        $rejectReason = isset($data['reject_reason']) ? trim((string) $data['reject_reason']) : null;
        $rejectReason = $rejectReason === '' ? null : $rejectReason;

        $overrideReason = isset($data['override_reason']) ? trim((string) $data['override_reason']) : null;
        $overrideReason = $overrideReason === '' ? null : $overrideReason;

        return DB::transaction(function () use (
            $session,
            $item,
            $actualOkQty,
            $rejectQty,
            $rejectReason,
            $overrideReason,
            $actor
        ) {
            $lockedSession = OperatorWorkSession::withoutGlobalScopes()
                ->where('id', $session->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanMutateDraft($lockedSession, $actor);

            $lockedItem = OperatorWorkSessionItem::where('id', $item->id)
                ->where('work_session_id', $lockedSession->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existingOkForProcess = $this->getExistingActiveOkQty($lockedItem->traveler_number, $lockedSession->process_name);
            $cumulativeOkAfter = $existingOkForProcess + $actualOkQty;

            if ($cumulativeOkAfter > (int) $lockedItem->reference_qty && $overrideReason === null) {
                throw ValidationException::withMessages([
                    'override_reason' => "Total kumulatif OK ({$cumulativeOkAfter} pcs) melebihi Qty Referensi ({$lockedItem->reference_qty} pcs) untuk proses {$lockedSession->process_name}. Alasan override wajib diisi.",
                ]);
            }

            $lockedItem->update([
                'actual_ok_qty' => $actualOkQty,
                'reject_qty' => $rejectQty,
                'reject_reason' => $rejectReason,
                'override_reason' => $overrideReason,
            ]);

            return $lockedItem->fresh();
        });
    }

    /**
     * Remove an item from a DRAFT session cart.
     */
    public function deleteItem(
        OperatorWorkSession $session,
        OperatorWorkSessionItem $item,
        User $actor
    ): void {
        $this->assertItemBelongsToSession($session, $item);
        $this->assertCanMutateDraft($session, $actor);

        DB::transaction(function () use ($session, $item, $actor) {
            $lockedSession = OperatorWorkSession::withoutGlobalScopes()
                ->where('id', $session->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanMutateDraft($lockedSession, $actor);

            OperatorWorkSessionItem::where('id', $item->id)
                ->where('work_session_id', $lockedSession->id)
                ->delete();
        });
    }

    /**
     * Cancel/discard a DRAFT session (only by created_by while status === DRAFT).
     */
    public function cancelDraft(OperatorWorkSession $session, User $actor, ?string $reason = null): OperatorWorkSession
    {
        $this->assertCanMutateDraft($session, $actor);

        return DB::transaction(function () use ($session, $actor, $reason) {
            $lockedSession = OperatorWorkSession::withoutGlobalScopes()
                ->where('id', $session->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanMutateDraft($lockedSession, $actor);

            $lockedSession->update([
                'status' => OperatorWorkSession::STATUS_CANCELLED,
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancel_reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : 'Draft dibatalkan.',
            ]);

            return $lockedSession->fresh();
        });
    }

    /**
     * Administratively cancel a SUBMITTED work session:
     * - Requires administrative role (admin, admin_dept, mr, direktur) + DepartmentScope + unlocked date.
     * - Marks session CANCELLED (cancelled_by, cancelled_at, cancel_reason).
     * - Soft-cancels active ProductionClaims in the session & records ClaimAuditLog (never physical delete).
     * - Preserves operator_work_intervals for audit history.
     * - Removes session interval projections from production_logs and recomputes DailyKpiService.
     */
    public function cancelSubmittedSession(
        OperatorWorkSession $session,
        string $reason,
        User $actor,
        ?string $ipAddress = null
    ): OperatorWorkSession {
        if (! $this->canAdminCancelSession($actor)) {
            throw new AuthorizationException('Anda tidak memiliki hak akses administratif untuk membatalkan work session.');
        }

        $activeDept = $this->claimService->resolveActiveDepartment($actor);
        if ($activeDept === null || $session->department_code !== $activeDept) {
            throw new AuthorizationException('Work session tidak sesuai dengan konteks departemen aktif.');
        }

        $cleanReason = trim($reason);
        if (strlen($cleanReason) < 3) {
            throw ValidationException::withMessages([
                'cancel_reason' => 'Alasan pembatalan wajib diisi (minimal 3 karakter).',
            ]);
        }

        $prodDate = $session->production_date->format('Y-m-d');
        if (DateLockService::isLocked($prodDate)) {
            throw ValidationException::withMessages([
                'production_date' => "Tanggal {$prodDate} sudah dikunci.",
            ]);
        }

        return DB::transaction(function () use ($session, $cleanReason, $actor, $prodDate, $ipAddress) {
            $this->lockOperatorForSession($session->operator_code);

            $lockedSession = OperatorWorkSession::withoutGlobalScopes()
                ->where('id', $session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedSession->isSubmitted()) {
                throw ValidationException::withMessages([
                    'status' => "Hanya session berstatus SUBMITTED yang dapat dibatalkan secara administratif (status saat ini: {$lockedSession->status}).",
                ]);
            }

            $lockedSession->update([
                'status' => OperatorWorkSession::STATUS_CANCELLED,
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancel_reason' => $cleanReason,
            ]);

            $activeClaims = ProductionClaim::withoutGlobalScopes()
                ->where('work_session_id', $lockedSession->id)
                ->whereIn('status', ['submitted', 'corrected'])
                ->lockForUpdate()
                ->get();

            foreach ($activeClaims as $claim) {
                $oldStatus = $claim->status;
                $claim->update([
                    'status' => 'cancelled',
                    'cancelled_by' => $actor->id,
                    'cancelled_at' => now(),
                    'cancel_reason' => $cleanReason,
                ]);

                ClaimAuditLog::create([
                    'production_claim_id' => $claim->id,
                    'action' => 'cancelled',
                    'actor_id' => $actor->id,
                    'actor_name' => $actor->name,
                    'reason' => $cleanReason,
                    'old_values' => ['status' => $oldStatus],
                    'new_values' => ['status' => 'cancelled', 'cancel_reason' => $cleanReason],
                    'ip_address' => $ipAddress,
                    'created_at' => now(),
                ]);
            }

            ProductionLog::withoutGlobalScopes()
                ->where('work_session_id', $lockedSession->id)
                ->delete();

            DailyKpiService::generateOperatorDaily($prodDate);

            return $lockedSession->fresh(['intervals', 'items', 'operator']);
        });
    }

    protected function canAdminCancelSession(User $actor): bool
    {
        if ($actor->isReadOnly()) {
            return false;
        }

        return in_array(strtolower(trim((string) $actor->role)), ['admin', 'admin_dept', 'mr', 'direktur'], true);
    }

    /**
     * Finalize a DRAFT work session into SUBMITTED atomically:
     * - Re-validates RBAC, ownership, date lock, operator, process, intervals, items, and cumulative overrides.
     * - Creates 1 ProductionClaim + ClaimAuditLog per cart item (nullable time_start/time_end).
     * - Creates 1 ProductionLog per work interval (actual_qty = 0).
     *
     * @return array{session: OperatorWorkSession, duplicate: bool}
     */
    public function submitSession(
        OperatorWorkSession $session,
        string $idempotencyKey,
        User $actor,
        ?string $ipAddress = null
    ): array {
        $this->assertCanAccessSession($session, $actor);

        $cleanKey = trim($idempotencyKey);
        if ($cleanKey === '') {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency key wajib dikirim.',
            ]);
        }

        $activeDept = $this->claimService->resolveActiveDepartment($actor);
        if ($activeDept === null) {
            throw ValidationException::withMessages([
                'department_code' => 'Konteks departemen aktif tidak tersedia.',
            ]);
        }

        $prodDate = $session->production_date->format('Y-m-d');
        if (DateLockService::isLocked($prodDate)) {
            throw ValidationException::withMessages([
                'production_date' => "Tanggal {$prodDate} sudah dikunci.",
            ]);
        }

        return DB::transaction(function () use ($session, $cleanKey, $actor, $activeDept, $prodDate, $ipAddress) {
            // Lock order: 1. MdOperatorMirror -> 2. OperatorWorkSession -> 3. MdHeatNumberMirror (ordered)
            $operator = MdOperatorMirror::withoutGlobalScope(DepartmentScope::class)
                ->whereRaw('LOWER(TRIM(code)) = ?', [strtolower(trim((string) $session->operator_code))])
                ->lockForUpdate()
                ->first();

            if (! $operator || strtolower(trim((string) $operator->status)) !== 'active') {
                throw ValidationException::withMessages([
                    'operator_code' => 'Operator tidak ditemukan atau tidak aktif.',
                ]);
            }

            $lockedSession = OperatorWorkSession::withoutGlobalScopes()
                ->where('id', $session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSession->isSubmitted()) {
                if ($lockedSession->idempotency_key === $cleanKey) {
                    return [
                        'session' => $lockedSession->load(['intervals', 'items', 'operator']),
                        'duplicate' => true,
                    ];
                }

                throw ValidationException::withMessages([
                    'status' => 'Session sudah disubmit sebelumnya.',
                ]);
            }

            if (! $lockedSession->isDraft()) {
                throw ValidationException::withMessages([
                    'status' => "Session berstatus {$lockedSession->status} tidak dapat disubmit.",
                ]);
            }

            $existingByKey = OperatorWorkSession::withoutGlobalScopes()
                ->where('idempotency_key', $cleanKey)
                ->first();

            if ($existingByKey) {
                return [
                    'session' => $existingByKey->load(['intervals', 'items', 'operator']),
                    'duplicate' => true,
                ];
            }

            $processTarget = $this->resolveActiveProcessTarget($lockedSession, $activeDept, $prodDate);
            $shiftTarget = $processTarget ? (int) $processTarget->target_qty : 0;

            $intervals = OperatorWorkInterval::where('work_session_id', $lockedSession->id)
                ->orderBy('start_at')
                ->get();

            if ($intervals->isEmpty()) {
                throw ValidationException::withMessages([
                    'intervals' => 'Minimal satu work interval wajib ditambahkan sebelum submit.',
                ]);
            }

            $items = OperatorWorkSessionItem::where('work_session_id', $lockedSession->id)
                ->orderBy('id')
                ->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Minimal satu kitir wajib ditambahkan sebelum submit.',
                ]);
            }

            // Re-validate all intervals & ensure no overlaps
            $validatedIntervals = [];
            foreach ($intervals as $interval) {
                try {
                    $workSeconds = $this->durationCalculator->calculateIntervalSeconds(
                        $interval->start_at,
                        $interval->end_at
                    );
                } catch (InvalidArgumentException $e) {
                    throw ValidationException::withMessages([
                        'intervals' => $e->getMessage(),
                    ]);
                }

                $this->assertNoOverlap(
                    $lockedSession->department_code,
                    $lockedSession->operator_code,
                    $interval->start_at->toImmutable(),
                    $interval->end_at->toImmutable(),
                    $interval->id
                );

                $validatedIntervals[] = [
                    'model' => $interval,
                    'work_seconds' => $workSeconds,
                    'work_hours' => $this->durationCalculator->secondsToHours($workSeconds),
                ];
            }

            // Lock all referenced MdHeatNumberMirror rows in deterministic traveler_number order
            $travelers = $items->pluck('traveler_number')
                ->map(fn ($t) => strtoupper(trim((string) $t)))
                ->unique()
                ->sort()
                ->values()
                ->all();

            $kitirMap = MdHeatNumberMirror::whereIn('traveler_number', $travelers)
                ->orderBy('traveler_number')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (MdHeatNumberMirror $k) => strtoupper(trim((string) $k->traveler_number)));

            $runningOkPerTraveler = [];

            foreach ($items as $item) {
                $cleanKtr = strtoupper(trim((string) $item->traveler_number));
                $kitir = $kitirMap->get($cleanKtr);

                if (! $kitir || strtolower(trim((string) $kitir->status)) !== 'active') {
                    throw ValidationException::withMessages([
                        'traveler_number' => "Kitir ({$cleanKtr}) tidak ditemukan atau berstatus tidak aktif.",
                    ]);
                }

                $actualOk = (int) $item->actual_ok_qty;
                $rejectQty = (int) $item->reject_qty;

                if ($actualOk < 0 || $rejectQty < 0 || ($actualOk + $rejectQty <= 0)) {
                    throw ValidationException::withMessages([
                        'items' => "Kuantitas kitir {$cleanKtr} tidak valid.",
                    ]);
                }

                if (! array_key_exists($cleanKtr, $runningOkPerTraveler)) {
                    $runningOkPerTraveler[$cleanKtr] = $this->getExistingActiveOkQty($cleanKtr, $lockedSession->process_name);
                }

                $runningOkPerTraveler[$cleanKtr] += $actualOk;
                $referenceQty = (int) $kitir->cor_qty;
                $overrideReason = $item->override_reason !== null && trim((string) $item->override_reason) !== ''
                    ? trim((string) $item->override_reason)
                    : null;

                if ($runningOkPerTraveler[$cleanKtr] > $referenceQty && $overrideReason === null) {
                    throw ValidationException::withMessages([
                        'override_reason' => "Total kumulatif OK ({$runningOkPerTraveler[$cleanKtr]} pcs) untuk {$cleanKtr} melebihi Qty Referensi ({$referenceQty} pcs). Alasan override wajib diisi.",
                    ]);
                }
            }

            // 1. Create 1 ProductionClaim + ClaimAuditLog per item
            foreach ($items as $item) {
                $cleanKtr = strtoupper(trim((string) $item->traveler_number));
                $kitir = $kitirMap->get($cleanKtr);

                $claim = ProductionClaim::withoutGlobalScopes()->create([
                    'work_session_id' => $lockedSession->id,
                    'work_session_item_id' => $item->id,
                    'department_code' => $lockedSession->department_code,
                    'traveler_number' => $kitir->traveler_number,
                    'heat_number_mirror_id' => $kitir->id,
                    'heat_number' => trim((string) $kitir->heat_number),
                    'item_code' => $kitir->item_code !== null && trim((string) $kitir->item_code) !== '' ? trim((string) $kitir->item_code) : null,
                    'item_name' => $kitir->item_name !== null && trim((string) $kitir->item_name) !== '' ? trim((string) $kitir->item_name) : null,
                    'production_date' => $prodDate,
                    'process_target_id' => $lockedSession->process_target_id,
                    'process_name' => $lockedSession->process_name,
                    'operator_code' => strtolower(trim((string) $lockedSession->operator_code)),
                    'time_start' => null,
                    'time_end' => null,
                    'work_hours' => 0,
                    'reference_qty' => (int) $kitir->cor_qty,
                    'actual_ok_qty' => (int) $item->actual_ok_qty,
                    'reject_qty' => (int) $item->reject_qty,
                    'reject_reason' => $item->reject_reason,
                    'override_reason' => $item->override_reason,
                    'status' => 'submitted',
                    'idempotency_key' => "ws:{$lockedSession->id}:item:{$item->id}",
                    'created_by' => $actor->id,
                    'created_by_name' => $actor->name,
                ]);

                ClaimAuditLog::create([
                    'production_claim_id' => $claim->id,
                    'action' => 'created',
                    'actor_id' => $actor->id,
                    'actor_name' => $actor->name,
                    'reason' => $item->override_reason,
                    'old_values' => null,
                    'new_values' => $claim->only([
                        'work_session_id',
                        'work_session_item_id',
                        'traveler_number',
                        'production_date',
                        'process_name',
                        'operator_code',
                        'reference_qty',
                        'actual_ok_qty',
                        'reject_qty',
                        'override_reason',
                        'status',
                    ]),
                    'ip_address' => $ipAddress,
                    'created_at' => now(),
                ]);
            }

            // 2. Create 1 ProductionLog per work interval (actual_qty = 0, no fabricated actual distribution)
            $fullShiftSeconds = 7 * 3600;
            $totalReject = (int) $items->sum('reject_qty');
            $sessionRemark = $totalReject > 0
                ? substr("Session #{$lockedSession->id} ({$items->count()} kitir) | Reject: {$totalReject} pcs", 0, 50)
                : null;

            foreach ($validatedIntervals as $idx => $entry) {
                /** @var OperatorWorkInterval $interval */
                $interval = $entry['model'];
                $workSeconds = $entry['work_seconds'];
                $workHours = $entry['work_hours'];
                $targetQty = $shiftTarget > 0
                    ? (int) floor(($shiftTarget / $fullShiftSeconds) * $workSeconds)
                    : 0;

                ProductionLog::withoutGlobalScopes()->create([
                    'production_claim_id' => null,
                    'work_session_id' => $lockedSession->id,
                    'work_session_interval_id' => $interval->id,
                    'department_code' => $lockedSession->department_code,
                    'production_date' => $prodDate,
                    'shift' => null,
                    'operator_code' => strtolower(trim((string) $lockedSession->operator_code)),
                    'machine_code' => null,
                    'item_code' => trim((string) $lockedSession->process_name),
                    'heat_number' => null,
                    'traveler_number' => null,
                    'size' => null,
                    'customer' => null,
                    'line' => null,
                    'time_start' => $interval->start_at->format('H:i'),
                    'time_end' => $interval->end_at->format('H:i'),
                    'work_hours' => $workHours,
                    'cycle_time_used_sec' => 0,
                    'target_qty' => $targetQty,
                    'actual_qty' => 0,
                    'achievement_percent' => 0,
                    'remark' => $idx === 0 ? $sessionRemark : null,
                    'note' => null,
                ]);
            }

            // 3. Mark session SUBMITTED
            $lockedSession->update([
                'status' => OperatorWorkSession::STATUS_SUBMITTED,
                'submitted_by' => $actor->id,
                'submitted_by_name' => $actor->name,
                'submitted_at' => now(),
                'idempotency_key' => $cleanKey,
            ]);

            DailyKpiService::generateOperatorDaily($prodDate);

            return [
                'session' => $lockedSession->fresh(['intervals', 'items', 'operator']),
                'duplicate' => false,
            ];
        });
    }

    protected function resolveActiveProcessTarget(
        OperatorWorkSession $session,
        string $activeDept,
        string $prodDate
    ): ?ProcessTarget {
        $pt = $session->process_target_id
            ? ProcessTarget::withoutGlobalScopes()->find($session->process_target_id)
            : null;

        if (! $pt) {
            $month = (int) date('n', strtotime($prodDate));
            $year = (int) date('Y', strtotime($prodDate));
            $procKey = strtolower(trim((string) $session->process_name));

            $pt = ProcessTarget::withoutGlobalScopes()
                ->where('department_code', $activeDept)
                ->where('month', $month)
                ->where('year', $year)
                ->get()
                ->first(fn (ProcessTarget $item) => strtolower(trim((string) $item->process_name)) === $procKey);
        }

        if ($pt && trim((string) $pt->department_code) !== $activeDept) {
            throw ValidationException::withMessages([
                'process_id' => "Proses {$pt->process_name} ({$pt->department_code}) tidak sesuai dengan departemen aktif ({$activeDept}).",
            ]);
        }

        return $pt;
    }

    protected function assertCanAccessSession(OperatorWorkSession $session, User $actor): void
    {
        if (! $this->claimService->canMutateClaims($actor)) {
            throw new AuthorizationException('Anda tidak memiliki hak akses untuk mengakses work session.');
        }

        $activeDept = $this->claimService->resolveActiveDepartment($actor);
        if ($activeDept === null || $session->department_code !== $activeDept) {
            throw new AuthorizationException('Work session tidak sesuai dengan konteks departemen aktif.');
        }

        if ((int) $session->created_by !== (int) $actor->id) {
            throw new AuthorizationException('Anda hanya berhak mengakses work session yang Anda buat sendiri.');
        }
    }

    protected function assertCanMutateDraft(OperatorWorkSession $session, User $actor): void
    {
        $this->assertCanAccessSession($session, $actor);

        if (! $session->isDraft()) {
            throw ValidationException::withMessages([
                'status' => "Session berstatus {$session->status} tidak dapat diubah.",
            ]);
        }

        $prodDate = $session->production_date->format('Y-m-d');
        if (DateLockService::isLocked($prodDate)) {
            throw ValidationException::withMessages([
                'production_date' => "Tanggal {$prodDate} sudah dikunci.",
            ]);
        }
    }

    protected function assertIntervalBelongsToSession(OperatorWorkSession $session, OperatorWorkInterval $interval): void
    {
        if ((int) $interval->work_session_id !== (int) $session->id) {
            throw ValidationException::withMessages([
                'interval_id' => 'Interval tidak ditemukan pada work session ini.',
            ]);
        }
    }

    protected function assertItemBelongsToSession(OperatorWorkSession $session, OperatorWorkSessionItem $item): void
    {
        if ((int) $item->work_session_id !== (int) $session->id) {
            throw ValidationException::withMessages([
                'item_id' => 'Item kitir tidak ditemukan pada work session ini.',
            ]);
        }
    }

    /**
     * @return array{start_at: CarbonImmutable, end_at: CarbonImmutable, work_seconds: int}
     */
    protected function buildValidatedRange(string $productionDate, string $timeStart, string $timeEnd): array
    {
        try {
            return $this->durationCalculator->buildAbsoluteRange($productionDate, $timeStart, $timeEnd);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'time_end' => $e->getMessage(),
            ]);
        }
    }

    protected function lockOperatorForSession(string $operatorCode): void
    {
        MdOperatorMirror::withoutGlobalScope(DepartmentScope::class)
            ->whereRaw('LOWER(TRIM(code)) = ?', [strtolower(trim($operatorCode))])
            ->lockForUpdate()
            ->first();
    }

    protected function assertNoOverlap(
        string $departmentCode,
        string $operatorCode,
        CarbonImmutable $startAt,
        CarbonImmutable $endAt,
        ?int $ignoreIntervalId = null
    ): void {
        $query = OperatorWorkInterval::query()
            ->whereHas('session', function ($q) use ($departmentCode, $operatorCode) {
                $q->withoutGlobalScopes()
                    ->where('department_code', $departmentCode)
                    ->where('operator_code', strtolower(trim($operatorCode)))
                    ->whereIn('status', [
                        OperatorWorkSession::STATUS_DRAFT,
                        OperatorWorkSession::STATUS_SUBMITTED,
                    ]);
            })
            ->where('start_at', '<', $endAt->format('Y-m-d H:i:s'))
            ->where('end_at', '>', $startAt->format('Y-m-d H:i:s'));

        if ($ignoreIntervalId !== null) {
            $query->where('id', '!=', $ignoreIntervalId);
        }

        $conflict = $query->first();
        if ($conflict) {
            $s = $conflict->start_at->format('H:i');
            $e = $conflict->end_at->format('H:i');
            throw ValidationException::withMessages([
                'time_start' => "Interval waktu bertumpuk dengan jadwal kerja yang sudah ada ({$s} - {$e}).",
            ]);
        }
    }

    protected function getExistingActiveOkQty(string $travelerNumber, string $processName): int
    {
        return (int) ProductionClaim::withoutGlobalScopes()
            ->where('traveler_number', strtoupper(trim($travelerNumber)))
            ->where('process_name', trim($processName))
            ->whereIn('status', ['submitted', 'corrected'])
            ->sum('actual_ok_qty');
    }
}
