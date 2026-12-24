@extends('layouts.app')

@section('title', 'Unified Reporting Reconciliation (Read-Only)')

@section('content')
    <div class="space-y-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-800">Rekonsiliasi Legacy vs Claim vs Unified</h1>
                <p class="text-sm text-gray-500">Tampilan internal read-only (MR &amp; Direktur) • Tidak mengubah laporan lama</p>
            </div>
        </div>

        {{-- Filters --}}
        <form method="GET" action="{{ route('reporting.unified_reconciliation') }}"
            class="bg-white p-4 rounded-2xl border border-gray-100 shadow-sm grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
            <div>
                <label class="text-[11px] font-bold text-gray-500 uppercase block mb-1">Tanggal Mulai</label>
                <input type="date" name="start_date" value="{{ $filters['start_date'] }}"
                    class="w-full bg-gray-50 border border-gray-200 rounded-xl text-sm p-2.5">
            </div>
            <div>
                <label class="text-[11px] font-bold text-gray-500 uppercase block mb-1">Tanggal Akhir</label>
                <input type="date" name="end_date" value="{{ $filters['end_date'] }}"
                    class="w-full bg-gray-50 border border-gray-200 rounded-xl text-sm p-2.5">
            </div>
            <div>
                <label class="text-[11px] font-bold text-gray-500 uppercase block mb-1">Departemen</label>
                <select name="department_code" class="w-full bg-gray-50 border border-gray-200 rounded-xl text-sm p-2.5">
                    <option value="all" {{ empty($filters['department_code']) ? 'selected' : '' }}>Semua Departemen</option>
                    @foreach($allowedDepartments as $dept)
                        <option value="{{ $dept }}" {{ $filters['department_code'] === $dept ? 'selected' : '' }}>{{ $dept }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="text-[11px] font-bold text-gray-500 uppercase block mb-1">Operator</label>
                <select name="operator_code" class="w-full bg-gray-50 border border-gray-200 rounded-xl text-sm p-2.5">
                    <option value="all" {{ empty($filters['operator_code']) || $filters['operator_code'] === 'all' ? 'selected' : '' }}>Semua Operator</option>
                    @foreach($operators as $op)
                        <option value="{{ $op->code }}" {{ strtoupper((string) $filters['operator_code']) === strtoupper((string) $op->code) ? 'selected' : '' }}>
                            {{ $op->name }} ({{ $op->code }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <button type="submit"
                    class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-2.5 px-4 rounded-xl text-sm">
                    Filter
                </button>
            </div>
        </form>

        {{-- Summary Cards --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-4 rounded-2xl border border-gray-100 shadow-sm">
                <p class="text-xs font-bold text-gray-400 uppercase">Legacy (production_logs)</p>
                <p class="text-2xl font-black text-gray-800 mt-1">{{ number_format($summary['totals']['legacy_actual_qty']) }} <span class="text-xs font-normal text-gray-400">/ {{ number_format($summary['totals']['legacy_target_qty']) }}</span></p>
                <p class="text-xs text-gray-500 mt-1">{{ $summary['totals']['legacy_records'] }} aktivitas</p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-emerald-200 shadow-sm">
                <p class="text-xs font-bold text-emerald-600 uppercase">Claim Aktif (production_claims)</p>
                <p class="text-2xl font-black text-emerald-700 mt-1">{{ number_format($summary['totals']['claim_actual_qty']) }} <span class="text-xs font-normal text-gray-400">/ {{ number_format($summary['totals']['claim_target_qty']) }}</span></p>
                <p class="text-xs text-gray-500 mt-1">{{ $summary['totals']['claim_records'] }} aktivitas</p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-blue-200 shadow-sm">
                <p class="text-xs font-bold text-blue-600 uppercase">Unified (Legacy + Claim)</p>
                <p class="text-2xl font-black text-blue-700 mt-1">{{ number_format($summary['totals']['unified_actual_qty']) }} <span class="text-xs font-normal text-gray-400">/ {{ number_format($summary['totals']['unified_target_qty']) }}</span></p>
                <p class="text-xs text-gray-500 mt-1">{{ $summary['totals']['unified_records'] }} total aktivitas</p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-rose-200 shadow-sm">
                <p class="text-xs font-bold text-rose-600 uppercase">Reject Claim (Terpisah)</p>
                <p class="text-2xl font-black text-rose-700 mt-1">{{ number_format($summary['totals']['claim_reject_qty']) }} <span class="text-xs font-normal text-gray-400">PCS</span></p>
                <p class="text-xs text-gray-500 mt-1">Info kualitas (tidak digabung ke reject_logs)</p>
            </div>
        </div>

        {{-- Department KPI --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 border-b border-gray-100 font-bold text-gray-800 text-sm">KPI per Departemen</div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-3">Dept</th>
                            <th class="px-4 py-3 text-right">Legacy (Act/Tgt)</th>
                            <th class="px-4 py-3 text-right">Legacy KPI</th>
                            <th class="px-4 py-3 text-right">Claim (Act/Tgt)</th>
                            <th class="px-4 py-3 text-right">Reject Claim</th>
                            <th class="px-4 py-3 text-right">Unified (Act/Tgt)</th>
                            <th class="px-4 py-3 text-right">Unified KPI</th>
                            <th class="px-4 py-3 text-right">Delta KPI</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($summary['department_kpi'] as $d)
                            <tr>
                                <td class="px-4 py-3 font-mono font-bold">{{ $d['department_code'] }}</td>
                                <td class="px-4 py-3 text-right">{{ number_format($d['legacy_actual_qty']) }} / {{ number_format($d['legacy_target_qty']) }}</td>
                                <td class="px-4 py-3 text-right font-semibold">{{ $d['legacy_kpi_percent'] }}%</td>
                                <td class="px-4 py-3 text-right text-emerald-700 font-semibold">{{ number_format($d['claim_actual_qty']) }} / {{ number_format($d['claim_target_qty']) }}</td>
                                <td class="px-4 py-3 text-right text-rose-600">{{ number_format($d['claim_reject_qty']) }}</td>
                                <td class="px-4 py-3 text-right text-blue-700 font-bold">{{ number_format($d['unified_actual_qty']) }} / {{ number_format($d['unified_target_qty']) }}</td>
                                <td class="px-4 py-3 text-right font-bold">{{ $d['unified_kpi_percent'] }}%</td>
                                <td class="px-4 py-3 text-right font-bold text-blue-600">{{ $d['delta_kpi_percent'] >= 0 ? '+' : '' }}{{ $d['delta_kpi_percent'] }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-6 text-center text-gray-400">Tidak ada data pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Process Distribution --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 border-b border-gray-100 font-bold text-gray-800 text-sm">Distribusi Proses</div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-3">Dept</th>
                            <th class="px-4 py-3">Proses</th>
                            <th class="px-4 py-3 text-right">Aktivitas</th>
                            <th class="px-4 py-3 text-right">Legacy OK</th>
                            <th class="px-4 py-3 text-right">Claim OK</th>
                            <th class="px-4 py-3 text-right">Reject Claim</th>
                            <th class="px-4 py-3 text-right">Unified (Act/Tgt)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($summary['process_distribution'] as $p)
                            <tr>
                                <td class="px-4 py-3 font-mono">{{ $p['department_code'] }}</td>
                                <td class="px-4 py-3 font-semibold">{{ $p['process_name'] }}</td>
                                <td class="px-4 py-3 text-right">{{ $p['activity_count'] }}</td>
                                <td class="px-4 py-3 text-right">{{ number_format($p['legacy_actual_qty']) }}</td>
                                <td class="px-4 py-3 text-right text-emerald-700 font-semibold">{{ number_format($p['claim_actual_qty']) }}</td>
                                <td class="px-4 py-3 text-right text-rose-600">{{ number_format($p['claim_reject_qty']) }}</td>
                                <td class="px-4 py-3 text-right font-bold text-blue-700">{{ number_format($p['unified_actual_qty']) }} / {{ number_format($p['unified_target_qty']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400">Tidak ada data proses.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Operator Daily KPI --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 border-b border-gray-100 font-bold text-gray-800 text-sm">KPI Operator Harian</div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-3">Tanggal</th>
                            <th class="px-4 py-3">Dept</th>
                            <th class="px-4 py-3">Operator</th>
                            <th class="px-4 py-3 text-right">Legacy Act</th>
                            <th class="px-4 py-3 text-right">Unified Act/Tgt</th>
                            <th class="px-4 py-3 text-right">Reject Claim</th>
                            <th class="px-4 py-3 text-right">Unified KPI</th>
                            <th class="px-4 py-3 text-right">Selisih Act</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($summary['operator_daily'] as $o)
                            <tr>
                                <td class="px-4 py-3 font-mono">{{ $o['kpi_date'] }}</td>
                                <td class="px-4 py-3 font-mono">{{ $o['department_code'] }}</td>
                                <td class="px-4 py-3 font-semibold">{{ $o['operator_name'] }} <span class="text-xs text-gray-400 font-mono">({{ $o['operator_code'] }})</span></td>
                                <td class="px-4 py-3 text-right">{{ number_format($o['legacy_actual_qty']) }}</td>
                                <td class="px-4 py-3 text-right font-bold text-blue-700">{{ number_format($o['total_actual_qty']) }} / {{ number_format($o['total_target_qty']) }}</td>
                                <td class="px-4 py-3 text-right text-rose-600">{{ number_format($o['total_reject_qty']) }}</td>
                                <td class="px-4 py-3 text-right font-bold">{{ $o['kpi_percent'] }}%</td>
                                <td class="px-4 py-3 text-right font-bold text-emerald-700">{{ $o['delta_actual_qty'] >= 0 ? '+' : '' }}{{ number_format($o['delta_actual_qty']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-6 text-center text-gray-400">Tidak ada data operator.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
