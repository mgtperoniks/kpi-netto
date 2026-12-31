<?php

namespace App\Services;

use App\Models\ClaimAuditLog;
use App\Models\MdHeatNumberMirror;
use App\Models\MdOperatorMirror;
use App\Models\ProcessTarget;
use App\Models\ProductionClaim;
use App\Models\ProductionLog;
use App\Models\Scopes\DepartmentScope;
use App\Models\User;
use App\Services\Integration\KitirResolverService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductionClaimService
{
    public function __construct(protected KitirResolverService $kitirResolver) {}

    /**
     * Resolve active department strictly from RBAC & authorized session context (never from request payload).
     * - Admin / SPV: always locked to $actor->department_code (ignores session).
     * - Direktur / MR / Manager: uses session('selected_department_code') only if in allowed departments; 'all' returns null.
     */
    public function resolveActiveDepartment(User $actor): ?string
    {
        $role = strtolower(trim((string) ($actor->role ?? '')));

        if (in_array($role, ['direktur', 'mr', 'manager'], true)) {
            $sessionDept = session('selected_department_code');
            if ($sessionDept === null) {
                return null;
            }

            $cleanSessionDept = trim((string) $sessionDept);
            if ($cleanSessionDept === '' || strtolower($cleanSessionDept) === 'all') {
                return null;
            }

            $allowed = \App\Http\Controllers\ContextSwitcherController::getAllowedDepartmentCodesForUser($actor);

            return in_array($cleanSessionDept, $allowed, true) ? $cleanSessionDept : null;
        }

        $userDept = trim((string) ($actor->department_code ?? ''));

        return $userDept === '' ? null : $userDept;
    }

    /**
     * RBAC check for creating, correcting, or cancelling claims.
     */
    public function canMutateClaims(User $user): bool
    {
        if ($user->isReadOnly()) {
            return false;
        }

        return in_array(strtolower(trim((string) $user->role)), ['admin', 'admin_dept', 'spv', 'mr', 'direktur'], true);
    }

    /**
     * Create a new production claim inside an atomic DB transaction.
     *
     * @return array{claim: ProductionClaim, duplicate: bool}
     */
    public function createClaim(array $data, User $actor, ?string $ipAddress = null): array
    {
        if (! $this->canMutateClaims($actor)) {
            throw new AuthorizationException('Anda tidak memiliki hak akses untuk membuat claim produksi.');
        }

        $productionDate = (string) $data['production_date'];
        if (DateLockService::isLocked($productionDate)) {
            throw ValidationException::withMessages([
                'production_date' => "Tanggal {$productionDate} sudah dikunci.",
            ]);
        }

        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        if ($idempotencyKey === '') {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency key wajib dikirim.',
            ]);
        }

        $activeDept = $this->resolveActiveDepartment($actor);
        $cleanKtr = strtoupper(trim((string) $data['traveler_number']));
        $resolved = $this->kitirResolver->resolve($cleanKtr, $activeDept);
        if (! ($resolved['success'] ?? false)) {
            throw ValidationException::withMessages([
                'traveler_number' => $resolved['message'] ?? 'Kitir tidak valid.',
            ]);
        }

        $expectedDept = $this->kitirResolver->expectedDepartmentForKitir($cleanKtr);

        $operator = MdOperatorMirror::withoutGlobalScope(DepartmentScope::class)
            ->where('code', trim((string) $data['operator_code']))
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

        if ($processTarget->department_code !== $expectedDept || $processTarget->department_code !== $activeDept) {
            throw ValidationException::withMessages([
                'process_id' => "Proses {$processTarget->process_name} ({$processTarget->department_code}) tidak sesuai dengan jalur kitir {$cleanKtr} ({$expectedDept}).",
            ]);
        }

        $workHours = $this->calculateWorkHours((string) $data['time_start'], (string) $data['time_end']);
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

        $overrideReason = isset($data['override_reason']) ? trim((string) $data['override_reason']) : null;
        $overrideReason = $overrideReason === '' ? null : $overrideReason;

        $rejectReason = isset($data['reject_reason']) ? trim((string) $data['reject_reason']) : null;
        $rejectReason = $rejectReason === '' ? null : $rejectReason;

        return DB::transaction(function () use (
            $idempotencyKey,
            $cleanKtr,
            $actor,
            $activeDept,
            $productionDate,
            $processTarget,
            $operator,
            $data,
            $workHours,
            $actualOkQty,
            $rejectQty,
            $rejectReason,
            $overrideReason,
            $ipAddress
        ) {
            // 1. Idempotency guard (inside transaction)
            $existing = ProductionClaim::withoutGlobalScopes()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return ['claim' => $existing, 'duplicate' => true];
            }

            // 2. Lock kitir row to prevent concurrent over-claim race conditions
            $kitir = MdHeatNumberMirror::where('traveler_number', $cleanKtr)
                ->lockForUpdate()
                ->first();

            if (! $kitir || strtolower(trim((string) $kitir->status)) !== 'active') {
                throw ValidationException::withMessages([
                    'traveler_number' => "Kitir ({$cleanKtr}) tidak ditemukan atau berstatus tidak aktif.",
                ]);
            }

            $referenceQty = (int) $kitir->cor_qty;
            $processName = trim((string) $processTarget->process_name);

            // 3. Cumulative OK per (traveler_number, process_name) across active claims
            $existingOkForProcess = (int) ProductionClaim::withoutGlobalScopes()
                ->where('traveler_number', $cleanKtr)
                ->where('process_name', $processName)
                ->whereIn('status', ['submitted', 'corrected'])
                ->sum('actual_ok_qty');

            $cumulativeOkAfter = $existingOkForProcess + $actualOkQty;

            if ($cumulativeOkAfter > $referenceQty && $overrideReason === null) {
                throw ValidationException::withMessages([
                    'override_reason' => "Total kumulatif OK ({$cumulativeOkAfter} pcs) melebihi Qty Referensi ({$referenceQty} pcs) untuk proses {$processName}. Alasan override wajib diisi.",
                ]);
            }

            $claim = ProductionClaim::withoutGlobalScopes()->create([
                'department_code' => $activeDept,
                'traveler_number' => $kitir->traveler_number,
                'heat_number_mirror_id' => $kitir->id,
                'heat_number' => trim((string) $kitir->heat_number),
                'item_code' => $kitir->item_code !== null && trim((string) $kitir->item_code) !== '' ? trim((string) $kitir->item_code) : null,
                'item_name' => $kitir->item_name !== null && trim((string) $kitir->item_name) !== '' ? trim((string) $kitir->item_name) : null,
                'production_date' => $productionDate,
                'process_target_id' => $processTarget->id,
                'process_name' => $processName,
                'operator_code' => strtolower(trim((string) $operator->code)),
                'time_start' => $data['time_start'],
                'time_end' => $data['time_end'],
                'work_hours' => $workHours,
                'reference_qty' => $referenceQty,
                'actual_ok_qty' => $actualOkQty,
                'reject_qty' => $rejectQty,
                'reject_reason' => $rejectReason,
                'override_reason' => $overrideReason,
                'status' => 'submitted',
                'idempotency_key' => $idempotencyKey,
                'created_by' => $actor->id,
                'created_by_name' => $actor->name,
            ]);

            ClaimAuditLog::create([
                'production_claim_id' => $claim->id,
                'action' => 'created',
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'reason' => $overrideReason,
                'old_values' => null,
                'new_values' => $claim->only([
                    'traveler_number',
                    'production_date',
                    'process_name',
                    'operator_code',
                    'time_start',
                    'time_end',
                    'reference_qty',
                    'actual_ok_qty',
                    'reject_qty',
                    'override_reason',
                    'status',
                ]),
                'ip_address' => $ipAddress,
                'created_at' => now(),
            ]);

            $this->projectClaimToProductionLog($claim);
            DailyKpiService::generateOperatorDaily($claim->production_date->format('Y-m-d'));

            return ['claim' => $claim, 'duplicate' => false];
        });
    }

    /**
     * Correct an existing submitted claim (only while production_date is unlocked).
     */
    public function correctClaim(ProductionClaim $claim, array $data, User $actor, ?string $ipAddress = null): ProductionClaim
    {
        if (! $this->canMutateClaims($actor)) {
            throw new AuthorizationException('Anda tidak memiliki hak akses untuk mengoreksi claim.');
        }

        if ($claim->status !== 'submitted') {
            throw ValidationException::withMessages([
                'status' => "Hanya claim berstatus 'submitted' yang dapat dikoreksi (status saat ini: {$claim->status}).",
            ]);
        }

        $activeDept = $this->resolveActiveDepartment($actor);
        $expectedDept = $this->kitirResolver->expectedDepartmentForKitir((string) $claim->traveler_number);
        if ($activeDept === null || $expectedDept === null || $activeDept !== $expectedDept || $claim->department_code !== $expectedDept) {
            throw ValidationException::withMessages([
                'traveler_number' => "Claim ({$claim->traveler_number}) tidak sesuai dengan konteks departemen aktif.",
            ]);
        }

        $oldDate = $claim->production_date->format('Y-m-d');
        $newDate = (string) ($data['production_date'] ?? $oldDate);

        if (DateLockService::isLocked($oldDate) || DateLockService::isLocked($newDate)) {
            throw ValidationException::withMessages([
                'production_date' => 'Tanggal produksi sudah dikunci oleh DateLockService.',
            ]);
        }

        $correctionReason = trim((string) ($data['correction_reason'] ?? ''));
        if (strlen($correctionReason) < 3) {
            throw ValidationException::withMessages([
                'correction_reason' => 'Alasan koreksi wajib diisi (minimal 3 karakter).',
            ]);
        }

        if ($claim->work_session_id !== null) {
            $timeStart = null;
            $timeEnd = null;
            $workHours = 0;
        } else {
            $timeStart = (string) ($data['time_start'] ?? substr((string) $claim->time_start, 0, 5));
            $timeEnd = (string) ($data['time_end'] ?? substr((string) $claim->time_end, 0, 5));
            $workHours = $this->calculateWorkHours($timeStart, $timeEnd);
        }

        $actualOkQty = (int) ($data['actual_ok_qty'] ?? $claim->actual_ok_qty);
        $rejectQty = (int) ($data['reject_qty'] ?? $claim->reject_qty);

        if ($actualOkQty < 0 || $rejectQty < 0 || ($actualOkQty + $rejectQty <= 0)) {
            throw ValidationException::withMessages([
                'actual_ok_qty' => 'Kuantitas OK dan Reject harus >= 0 dan totalnya > 0.',
            ]);
        }

        $overrideReason = isset($data['override_reason']) ? trim((string) $data['override_reason']) : $claim->override_reason;
        $overrideReason = $overrideReason === '' ? null : $overrideReason;

        return DB::transaction(function () use (
            $claim,
            $newDate,
            $timeStart,
            $timeEnd,
            $workHours,
            $actualOkQty,
            $rejectQty,
            $overrideReason,
            $correctionReason,
            $data,
            $actor,
            $ipAddress
        ) {
            // Lock MdHeatNumberMirror first (same lock order as createClaim to prevent deadlocks)
            MdHeatNumberMirror::where('traveler_number', $claim->traveler_number)
                ->lockForUpdate()
                ->first();

            $lockedClaim = ProductionClaim::withoutGlobalScopes()
                ->where('id', $claim->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedClaim->status !== 'submitted') {
                throw ValidationException::withMessages([
                    'status' => 'Claim sudah berubah status dan tidak dapat dikoreksi.',
                ]);
            }

            $otherActiveOk = (int) ProductionClaim::withoutGlobalScopes()
                ->where('traveler_number', $lockedClaim->traveler_number)
                ->where('process_name', $lockedClaim->process_name)
                ->where('id', '!=', $lockedClaim->id)
                ->whereIn('status', ['submitted', 'corrected'])
                ->sum('actual_ok_qty');

            $cumulativeOkAfter = $otherActiveOk + $actualOkQty;
            if ($cumulativeOkAfter > $lockedClaim->reference_qty && $overrideReason === null) {
                throw ValidationException::withMessages([
                    'override_reason' => "Total kumulatif OK ({$cumulativeOkAfter} pcs) melebihi Qty Referensi ({$lockedClaim->reference_qty} pcs). Alasan override wajib diisi.",
                ]);
            }

            $oldDateStr = $lockedClaim->production_date->format('Y-m-d');
            $oldValues = $lockedClaim->only([
                'production_date',
                'time_start',
                'time_end',
                'work_hours',
                'actual_ok_qty',
                'reject_qty',
                'reject_reason',
                'override_reason',
                'status',
            ]);
            $oldValues['production_date'] = $oldDateStr;

            $lockedClaim->update([
                'production_date' => $newDate,
                'time_start' => $timeStart,
                'time_end' => $timeEnd,
                'work_hours' => $workHours,
                'actual_ok_qty' => $actualOkQty,
                'reject_qty' => $rejectQty,
                'reject_reason' => array_key_exists('reject_reason', $data) ? ($data['reject_reason'] ?: null) : $lockedClaim->reject_reason,
                'override_reason' => $overrideReason,
                'status' => 'corrected',
            ]);

            $newValues = $lockedClaim->only([
                'production_date',
                'time_start',
                'time_end',
                'work_hours',
                'actual_ok_qty',
                'reject_qty',
                'reject_reason',
                'override_reason',
                'status',
            ]);
            $newValues['production_date'] = $lockedClaim->production_date->format('Y-m-d');

            ClaimAuditLog::create([
                'production_claim_id' => $lockedClaim->id,
                'action' => 'corrected',
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'reason' => $correctionReason,
                'old_values' => $oldValues,
                'new_values' => $newValues,
                'ip_address' => $ipAddress,
                'created_at' => now(),
            ]);

            $freshClaim = $lockedClaim->fresh();
            if ($freshClaim->work_session_id === null) {
                $this->projectClaimToProductionLog($freshClaim);
            }

            DailyKpiService::generateOperatorDaily($newDate);
            if ($oldDateStr !== $newDate) {
                DailyKpiService::generateOperatorDaily($oldDateStr);
            }

            return $freshClaim;
        });
    }

    /**
     * Soft-cancel a submitted claim (never hard delete) while date is unlocked.
     */
    public function cancelClaim(ProductionClaim $claim, string $reason, User $actor, ?string $ipAddress = null): ProductionClaim
    {
        if (! $this->canMutateClaims($actor)) {
            throw new AuthorizationException('Anda tidak memiliki hak akses untuk membatalkan claim.');
        }

        if ($claim->status !== 'submitted') {
            throw ValidationException::withMessages([
                'status' => "Hanya claim berstatus 'submitted' yang dapat dibatalkan (status saat ini: {$claim->status}).",
            ]);
        }

        $date = $claim->production_date->format('Y-m-d');
        if (DateLockService::isLocked($date)) {
            throw ValidationException::withMessages([
                'production_date' => "Tanggal {$date} sudah dikunci oleh DateLockService.",
            ]);
        }

        $cleanReason = trim($reason);
        if (strlen($cleanReason) < 3) {
            throw ValidationException::withMessages([
                'cancel_reason' => 'Alasan pembatalan wajib diisi (minimal 3 karakter).',
            ]);
        }

        $activeDept = $this->resolveActiveDepartment($actor);

        return DB::transaction(function () use ($claim, $cleanReason, $actor, $activeDept, $ipAddress) {
            // Consistent lock ordering: MdHeatNumberMirror -> ProductionClaim
            \App\Models\MdHeatNumberMirror::where('traveler_number', $claim->traveler_number)
                ->lockForUpdate()
                ->first();

            $lockedClaim = ProductionClaim::withoutGlobalScopes()
                ->where('id', $claim->id)
                ->lockForUpdate()
                ->firstOrFail();

            $expectedDept = $this->kitirResolver->expectedDepartmentForKitir((string) $lockedClaim->traveler_number);
            if ($activeDept === null || $expectedDept === null || $activeDept !== $expectedDept || $lockedClaim->department_code !== $expectedDept) {
                throw ValidationException::withMessages([
                    'traveler_number' => "Claim ({$lockedClaim->traveler_number}) tidak sesuai dengan konteks departemen aktif.",
                ]);
            }

            if ($lockedClaim->status !== 'submitted') {
                throw ValidationException::withMessages([
                    'status' => 'Claim sudah tidak berstatus submitted.',
                ]);
            }

            $oldValues = ['status' => $lockedClaim->status];

            $lockedClaim->update([
                'status' => 'cancelled',
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancel_reason' => $cleanReason,
            ]);

            ClaimAuditLog::create([
                'production_claim_id' => $lockedClaim->id,
                'action' => 'cancelled',
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'reason' => $cleanReason,
                'old_values' => $oldValues,
                'new_values' => ['status' => 'cancelled', 'cancel_reason' => $cleanReason],
                'ip_address' => $ipAddress,
                'created_at' => now(),
            ]);

            $affectedDate = $lockedClaim->production_date->format('Y-m-d');

            ProductionLog::withoutGlobalScopes()
                ->where('production_claim_id', $lockedClaim->id)
                ->delete();

            DailyKpiService::generateOperatorDaily($affectedDate);

            return $lockedClaim->fresh();
        });
    }

    /**
     * Get claim history and per-process active totals for a traveler_number,
     * scoped to the expected department if activeDepartment is provided.
     */
    public function getClaimSummaryForKitir(string $travelerNumber, ?string $activeDepartment = null): array
    {
        $cleanKtr = strtoupper(trim($travelerNumber));
        $expectedDept = $this->kitirResolver->expectedDepartmentForKitir($cleanKtr);

        if ($activeDepartment !== null && ($expectedDept === null || trim($activeDepartment) !== $expectedDept)) {
            return [
                'per_process_totals' => [],
                'history' => [],
            ];
        }

        $query = ProductionClaim::withoutGlobalScopes()
            ->with('operator')
            ->where('traveler_number', $cleanKtr);

        if ($expectedDept !== null) {
            $query->where('department_code', $expectedDept);
        }

        $claims = $query->orderByDesc('id')->get();

        $perProcessTotals = [];
        foreach ($claims as $c) {
            if (! in_array($c->status, ['submitted', 'corrected'], true)) {
                continue;
            }
            $proc = $c->process_name;
            if (! isset($perProcessTotals[$proc])) {
                $perProcessTotals[$proc] = [
                    'process_name' => $proc,
                    'total_ok_qty' => 0,
                    'total_reject_qty' => 0,
                    'claim_count' => 0,
                ];
            }
            $perProcessTotals[$proc]['total_ok_qty'] += (int) $c->actual_ok_qty;
            $perProcessTotals[$proc]['total_reject_qty'] += (int) $c->reject_qty;
            $perProcessTotals[$proc]['claim_count']++;
        }

        return [
            'per_process_totals' => $perProcessTotals,
            'history' => $claims->map(function (ProductionClaim $c) {
                return [
                    'id' => $c->id,
                    'production_date' => $c->production_date->format('Y-m-d'),
                    'process_name' => $c->process_name,
                    'operator_code' => strtoupper($c->operator_code),
                    'operator_name' => $c->operator?->name ?? strtoupper($c->operator_code),
                    'time_start' => $c->time_start !== null ? substr((string) $c->time_start, 0, 5) : null,
                    'time_end' => $c->time_end !== null ? substr((string) $c->time_end, 0, 5) : null,
                    'work_session_id' => $c->work_session_id,
                    'work_hours' => $c->work_hours,
                    'reference_qty' => $c->reference_qty,
                    'actual_ok_qty' => $c->actual_ok_qty,
                    'reject_qty' => $c->reject_qty,
                    'reject_reason' => $c->reject_reason,
                    'override_reason' => $c->override_reason,
                    'status' => $c->status,
                    'created_by_name' => $c->created_by_name,
                    'created_at' => $c->created_at?->format('Y-m-d H:i'),
                ];
            })->values()->all(),
        ];
    }

    protected function calculateWorkHours(string $timeStart, string $timeEnd): float
    {
        $startSeconds = strtotime($timeStart);
        $endSeconds = strtotime($timeEnd);

        if ($startSeconds === false || $endSeconds === false) {
            throw ValidationException::withMessages([
                'time_start' => 'Format waktu tidak valid.',
            ]);
        }

        if ($endSeconds < $startSeconds) {
            $endSeconds += 86400; // Cross-day shift support
        }

        $workSeconds = $endSeconds - $startSeconds;
        if ($workSeconds <= 0) {
            throw ValidationException::withMessages([
                'time_end' => 'Jam selesai harus lebih besar dari jam mulai.',
            ]);
        }

        return round($workSeconds / 3600, 2);
    }

    /**
     * Project an active (submitted/corrected) ProductionClaim 1:1 into production_logs
     * so all legacy KPI calculations and reports include it without double counting.
     */
    public function projectClaimToProductionLog(ProductionClaim $claim): ProductionLog
    {
        $prodDate = $claim->production_date->format('Y-m-d');
        $workSeconds = $this->calculateWorkSeconds((string) $claim->time_start, (string) $claim->time_end);
        $workHours = round($workSeconds / 3600, 2);

        $shiftTarget = $this->resolveShiftTargetForClaim($claim, $prodDate);
        $fullShiftSeconds = 7 * 3600; // 25200 seconds (7 hours), identical to Netto legacy
        $targetQty = $shiftTarget > 0 ? (int) floor(($shiftTarget / $fullShiftSeconds) * $workSeconds) : 0;
        $actualQty = (int) $claim->actual_ok_qty;
        $achievementPercent = $targetQty > 0 ? round(($actualQty / $targetQty) * 100, 2) : 0;

        $mirror = $claim->heatNumberMirror;
        $remark = $claim->reject_qty > 0
            ? "Reject: {$claim->reject_qty} pcs".($claim->reject_reason ? " ({$claim->reject_reason})" : '')
            : null;
        $note = $claim->override_reason ? "Override: {$claim->override_reason}" : null;

        return ProductionLog::withoutGlobalScopes()->updateOrCreate(
            ['production_claim_id' => $claim->id],
            [
                'department_code' => $claim->department_code,
                'production_date' => $prodDate,
                'shift' => null,
                'operator_code' => strtolower(trim((string) $claim->operator_code)),
                'machine_code' => null,
                'item_code' => trim((string) $claim->process_name),
                'heat_number' => $claim->heat_number,
                'traveler_number' => $claim->traveler_number,
                'size' => $mirror?->size,
                'customer' => $mirror?->customer,
                'line' => $mirror?->line,
                'time_start' => substr((string) $claim->time_start, 0, 5),
                'time_end' => substr((string) $claim->time_end, 0, 5),
                'work_hours' => $workHours,
                'cycle_time_used_sec' => 0,
                'target_qty' => $targetQty,
                'actual_qty' => $actualQty,
                'achievement_percent' => $achievementPercent,
                'remark' => $remark,
                'note' => $note,
            ]
        );
    }

    protected function calculateWorkSeconds(string $timeStart, string $timeEnd): int
    {
        $startSeconds = strtotime($timeStart);
        $endSeconds = strtotime($timeEnd);

        if ($startSeconds === false || $endSeconds === false) {
            throw ValidationException::withMessages([
                'time_start' => 'Format waktu tidak valid.',
            ]);
        }

        if ($endSeconds < $startSeconds) {
            $endSeconds += 86400;
        }

        $workSeconds = $endSeconds - $startSeconds;
        if ($workSeconds <= 0) {
            throw ValidationException::withMessages([
                'time_end' => 'Jam selesai harus lebih besar dari jam mulai.',
            ]);
        }

        return $workSeconds;
    }

    protected function resolveShiftTargetForClaim(ProductionClaim $claim, string $prodDate): int
    {
        $month = (int) date('n', strtotime($prodDate));
        $year = (int) date('Y', strtotime($prodDate));
        $procKey = strtolower(trim((string) $claim->process_name));

        $pt = $claim->processTarget;
        if (
            $pt
            && (int) $pt->month === $month
            && (int) $pt->year === $year
            && trim((string) $pt->department_code) === trim((string) $claim->department_code)
            && strtolower(trim((string) $pt->process_name)) === $procKey
        ) {
            return (int) $pt->target_qty;
        }

        $fallback = ProcessTarget::withoutGlobalScopes()
            ->where('department_code', $claim->department_code)
            ->where('month', $month)
            ->where('year', $year)
            ->get()
            ->first(fn ($item) => strtolower(trim((string) $item->process_name)) === $procKey);

        return $fallback ? (int) $fallback->target_qty : 0;
    }
}
