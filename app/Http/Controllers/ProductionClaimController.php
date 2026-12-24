<?php

namespace App\Http\Controllers;

use App\Models\ProductionClaim;
use App\Services\ProductionClaimService;
use Illuminate\Http\Request;

class ProductionClaimController extends Controller
{
    public function __construct(protected ProductionClaimService $claimService)
    {
    }

    /**
     * Fetch claim history & per-process summary for a given traveler_number.
     */
    public function index(Request $request)
    {
        $travelerNumber = trim((string) $request->get('traveler_number', ''));
        if ($travelerNumber === '') {
            return response()->json([
                'per_process_totals' => [],
                'history' => [],
            ]);
        }

        $activeDept = $this->claimService->resolveActiveDepartment($request->user());
        $kitirResolver = app(\App\Services\Integration\KitirResolverService::class);
        $expectedDept = $kitirResolver->expectedDepartmentForKitir($travelerNumber);

        if ($activeDept === null || $expectedDept === null || $activeDept !== $expectedDept) {
            return response()->json([
                'success' => false,
                'error_code' => 'OUT_OF_SCOPE',
                'message' => 'Kitir tidak sesuai dengan departemen aktif.',
                'per_process_totals' => [],
                'history' => [],
            ], 422);
        }

        return response()->json(
            $this->claimService->getClaimSummaryForKitir($travelerNumber, $activeDept)
        );
    }

    /**
     * Store a new production claim (Phase 3).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'traveler_number' => 'required|string|max:60',
            'production_date' => 'required|date',
            'process_id' => 'required|integer',
            'operator_code' => 'required|string|max:30',
            'time_start' => 'required|date_format:H:i',
            'time_end' => 'required|date_format:H:i',
            'actual_ok_qty' => 'required|integer|min:0',
            'reject_qty' => 'nullable|integer|min:0',
            'reject_reason' => 'nullable|string|max:255',
            'override_reason' => 'nullable|string|max:255',
            'idempotency_key' => 'required|string|max:64',
        ]);

        $result = $this->claimService->createClaim(
            $validated,
            $request->user(),
            $request->ip()
        );

        $claim = $result['claim'];
        $summary = $this->claimService->getClaimSummaryForKitir($claim->traveler_number);

        return response()->json([
            'success' => true,
            'duplicate' => $result['duplicate'],
            'message' => $result['duplicate']
                ? 'Claim sudah tercatat sebelumnya (idempotent).'
                : "Claim untuk {$claim->traveler_number} ({$claim->process_name}) berhasil disimpan.",
            'claim' => $claim,
            'claim_summary' => $summary,
        ], $result['duplicate'] ? 200 : 201);
    }

    /**
     * Correct an existing submitted claim.
     */
    public function correct(Request $request, ProductionClaim $claim)
    {
        $validated = $request->validate([
            'production_date' => 'nullable|date',
            'time_start' => 'nullable|date_format:H:i',
            'time_end' => 'nullable|date_format:H:i',
            'actual_ok_qty' => 'required|integer|min:0',
            'reject_qty' => 'nullable|integer|min:0',
            'reject_reason' => 'nullable|string|max:255',
            'override_reason' => 'nullable|string|max:255',
            'correction_reason' => 'required|string|min:3|max:255',
        ]);

        $updated = $this->claimService->correctClaim(
            $claim,
            $validated,
            $request->user(),
            $request->ip()
        );

        return response()->json([
            'success' => true,
            'message' => "Claim #{$updated->id} berhasil dikoreksi.",
            'claim' => $updated,
            'claim_summary' => $this->claimService->getClaimSummaryForKitir($updated->traveler_number),
        ]);
    }

    /**
     * Cancel an existing submitted claim (soft-cancel, no hard delete).
     */
    public function cancel(Request $request, ProductionClaim $claim)
    {
        $validated = $request->validate([
            'cancel_reason' => 'required|string|min:3|max:255',
        ]);

        $cancelled = $this->claimService->cancelClaim(
            $claim,
            $validated['cancel_reason'],
            $request->user(),
            $request->ip()
        );

        return response()->json([
            'success' => true,
            'message' => "Claim #{$cancelled->id} berhasil dibatalkan.",
            'claim' => $cancelled,
            'claim_summary' => $this->claimService->getClaimSummaryForKitir($cancelled->traveler_number),
        ]);
    }
}
