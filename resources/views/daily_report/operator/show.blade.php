@extends('layouts.app')

@section('title', 'Detail Harian Operator')

@section('content')

    <div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <a href="{{ route('daily_report.operator.index') }}"
                    class="text-gray-400 hover:text-gray-600 transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                </a>
                <h1 class="text-2xl font-bold text-gray-800">Detail Harian Operator</h1>
            </div>
            <p class="text-gray-500 ml-7">{{ \Carbon\Carbon::parse($date)->locale('id')->isoFormat('dddd, D MMMM Y') }}</p>
        </div>

        <div class="flex flex-wrap gap-2">
            {{-- EXCEL --}}
            <a href="{{ route('export.operator', $date) }}"
                class="inline-flex items-center justify-center px-3.5 py-2.5 min-h-[44px] bg-green-600 hover:bg-green-700 text-white text-sm font-medium rounded-lg transition-colors shadow-sm focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2">
                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                    xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                    </path>
                </svg>
                Export Excel
            </a>

            {{-- REFRESH --}}
            <form action="{{ route('api.manual.sync') }}" method="POST" class="inline-block">
                @csrf
                <input type="hidden" name="date" value="{{ $date }}">
                <button type="submit"
                    class="inline-flex items-center justify-center px-3.5 py-2.5 min-h-[44px] bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-medium rounded-lg transition-colors shadow-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2">
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                        xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15">
                        </path>
                    </svg>
                    Refresh Data
                </button>
            </form>

            <a href="{{ route('daily_report.operator.pdf', ['date' => $date, 'sort' => $currentSort, 'direction' => $currentDirection]) }}"
                target="_blank"
                class="inline-flex items-center justify-center px-3.5 py-2.5 min-h-[44px] bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition-colors shadow-sm focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2">
                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                    xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z">
                    </path>
                </svg>
                Export PDF
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="mb-4 p-4 bg-green-50 border-l-4 border-green-500 text-green-700 rounded-r shadow-sm flex items-center">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="mb-4 p-4 bg-red-50 border-l-4 border-red-500 text-red-700 rounded-r shadow-sm flex items-center">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
            {{ session('error') }}
        </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead
                    class="text-xs text-gray-500 uppercase bg-gray-50 border-b border-gray-100 font-semibold tracking-wider">
                    <tr>
                        {{-- Sortable Header Helper --}}
                        @php
                            if (!function_exists('getSortUrl')) {
                                function getSortUrl($column, $currentSort, $currentDirection, $date)
                                {
                                    if ($currentSort === $column) {
                                        // Toggle direction
                                        $newDirection = $currentDirection === 'asc' ? 'desc' : 'asc';
                                    } else {
                                        // Default to asc for new column
                                        $newDirection = 'asc';
                                    }
                                    return route('daily_report.operator.show', ['date' => $date, 'sort' => $column, 'direction' => $newDirection]);
                                }
                            }

                            if (!function_exists('getSortArrow')) {
                                function getSortArrow($column, $currentSort, $currentDirection)
                                {
                                    if ($currentSort === $column) {
                                        return $currentDirection === 'asc' ? '↑' : '↓';
                                    }
                                    return '↕';
                                }
                            }

                            if (!function_exists('isSorted')) {
                                function isSorted($column, $currentSort)
                                {
                                    return $currentSort === $column;
                                }
                            }
                        @endphp

                        {{-- Shift - Sortable --}}
                        <th class="px-4 py-3 text-center w-16">
                            <a href="{{ getSortUrl('shift', $currentSort, $currentDirection, $date) }}"
                                class="flex items-center justify-center gap-1 hover:text-emerald-600 transition-colors {{ isSorted('shift', $currentSort) ? 'text-emerald-600 font-bold' : '' }}">
                                Shift
                                <span class="text-xs">{{ getSortArrow('shift', $currentSort, $currentDirection) }}</span>
                            </a>
                        </th>

                        {{-- Operator - Sortable --}}
                        <th class="px-4 py-3">
                            <a href="{{ getSortUrl('operator', $currentSort, $currentDirection, $date) }}"
                                class="flex items-center gap-1 hover:text-emerald-600 transition-colors {{ isSorted('operator', $currentSort) ? 'text-emerald-600 font-bold' : '' }}">
                                Operator
                                <span class="text-xs">{{ getSortArrow('operator', $currentSort, $currentDirection) }}</span>
                            </a>
                        </th>

                        {{-- Mesin - Sortable --}}
                        <th class="px-4 py-3">
                            <a href="{{ getSortUrl('machine', $currentSort, $currentDirection, $date) }}"
                                class="flex items-center gap-1 hover:text-emerald-600 transition-colors {{ isSorted('machine', $currentSort) ? 'text-emerald-600 font-bold' : '' }}">
                                Mesin
                                <span class="text-xs">{{ getSortArrow('machine', $currentSort, $currentDirection) }}</span>
                            </a>
                        </th>

                        {{-- Pekerjaan - Not Sortable --}}
                        <th class="px-4 py-3">Pekerjaan</th>

                        {{-- Jam Kerja - Sortable --}}
                        <th class="px-4 py-3 text-right">
                            <a href="{{ getSortUrl('work_hours', $currentSort, $currentDirection, $date) }}"
                                class="flex items-center justify-end gap-1 hover:text-emerald-600 transition-colors {{ isSorted('work_hours', $currentSort) ? 'text-emerald-600 font-bold' : '' }}">
                                Jam Kerja
                                <span
                                    class="text-xs">{{ getSortArrow('work_hours', $currentSort, $currentDirection) }}</span>
                            </a>
                        </th>

                        {{-- Target - Sortable --}}
                        <th class="px-4 py-3 text-right">
                            <a href="{{ getSortUrl('target', $currentSort, $currentDirection, $date) }}"
                                class="flex items-center justify-end gap-1 hover:text-emerald-600 transition-colors {{ isSorted('target', $currentSort) ? 'text-emerald-600 font-bold' : '' }}">
                                Target
                                <span class="text-xs">{{ getSortArrow('target', $currentSort, $currentDirection) }}</span>
                            </a>
                        </th>

                        {{-- Aktual - Sortable --}}
                        <th class="px-4 py-3 text-right">
                            <a href="{{ getSortUrl('actual', $currentSort, $currentDirection, $date) }}"
                                class="flex items-center justify-end gap-1 hover:text-emerald-600 transition-colors {{ isSorted('actual', $currentSort) ? 'text-emerald-600 font-bold' : '' }}">
                                Aktual
                                <span class="text-xs">{{ getSortArrow('actual', $currentSort, $currentDirection) }}</span>
                            </a>
                        </th>

                        {{-- KPI (%) - Sortable --}}
                        <th class="px-4 py-3 text-center">
                            <a href="{{ getSortUrl('kpi', $currentSort, $currentDirection, $date) }}"
                                class="flex items-center justify-center gap-1 hover:text-emerald-600 transition-colors {{ isSorted('kpi', $currentSort) ? 'text-emerald-600 font-bold' : '' }}">
                                KPI (%)
                                <span class="text-xs">{{ getSortArrow('kpi', $currentSort, $currentDirection) }}</span>
                            </a>
                        </th>

                        {{-- Aksi - Not Sortable --}}
                        <th class="px-4 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($rows as $row)
                        <tr class="odd:bg-white even:bg-gray-50 hover:bg-emerald-50 transition-colors duration-150">
                            <td class="px-4 py-4 text-center font-bold text-gray-600">
                                {{ $row->shift ?? '-' }}
                            </td>
                            <td class="px-4 py-4">
                                <div class="font-semibold text-gray-800">{{ $row->operator->name ?? $row->operator_code }}</div>
                                <div class="text-xs text-gray-400 font-mono">{{ $row->operator_code }}</div>
                            </td>
                            <td class="px-4 py-4">
                                @if($row->machine_code)
                                    <span class="bg-gray-100 text-gray-700 px-2 py-1 rounded text-xs font-mono font-bold">{{ $row->machine_code }}</span>
                                @elseif($row->work_session_id)
                                    <span class="bg-indigo-100 text-indigo-700 px-2 py-1 rounded text-xs font-mono font-bold">SESSION #{{ $row->work_session_id }}</span>
                                @elseif($row->production_claim_id)
                                    <span class="bg-emerald-100 text-emerald-700 px-2 py-1 rounded text-xs font-mono font-bold">KITIR</span>
                                @else
                                    <span class="text-gray-400 text-xs">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-4">
                                <div class="font-bold text-gray-900">
                                    {{ $row->item->name ?? $row->item_code }}
                                    @if($row->production_claim_id)
                                        <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-blue-100 text-blue-700">Claim</span>
                                    @elseif($row->work_session_id)
                                        <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-indigo-100 text-indigo-700">Work Session</span>
                                    @endif
                                </div>
                                @if($row->work_session_id && isset($sessionSummaries[$row->work_session_id]) && $sessionSummaries[$row->work_session_id]['first_log_id'] === $row->id)
                                    @php $ss = $sessionSummaries[$row->work_session_id]; @endphp
                                    <div class="text-xs text-slate-600 mt-1 space-y-0.5">
                                        @foreach($ss['claims'] as $sc)
                                            <div>• <span class="font-mono">{{ $sc->traveler_number }}</span> ({{ $sc->actual_ok_qty }} OK @if($sc->reject_qty > 0), <span class="text-red-600">{{ $sc->reject_qty }} Reject</span>@endif)</div>
                                        @endforeach
                                    </div>
                                @endif
                                @if($row->productionClaim && $row->productionClaim->item_name)
                                    <div class="text-xs font-semibold text-gray-700 mt-0.5">{{ $row->productionClaim->item_name }}</div>
                                @endif
                                @if($row->heat_number)
                                    <div class="text-xs text-emerald-600 font-mono mt-0.5">Heat: {{ $row->heat_number }}</div>
                                @endif
                                @if($row->traveler_number)
                                    <div class="text-[11px] text-slate-400 font-mono mt-0.5">Traveler: {{ $row->traveler_number }}</div>
                                @endif
                                @if($row->remark)
                                    <div class="text-xs text-red-500 italic mt-1">{{ $row->remark }}</div>
                                @endif
                                @if($row->note)
                                    <div class="text-xs text-emerald-600 italic mt-1">{{ $row->note }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-4 text-right font-mono text-gray-600">
                                {{ number_format($row->work_hours, 2) }}
                                <div class="text-[10px] text-gray-400">
                                    {{ \Carbon\Carbon::parse($row->time_start)->format('H:i') }} -
                                    {{ \Carbon\Carbon::parse($row->time_end)->format('H:i') }}
                                </div>
                            </td>
                            <td class="px-4 py-4 text-right text-gray-600">
                                {{ $row->target_qty }}
                            </td>
                            <td class="px-4 py-4 text-right font-bold text-gray-800">
                                @if($row->work_session_id && isset($sessionSummaries[$row->work_session_id]))
                                    @php $ss = $sessionSummaries[$row->work_session_id]; @endphp
                                    @if($ss['first_log_id'] === $row->id)
                                        {{ $ss['total_ok_qty'] }}
                                        @if($ss['total_reject_qty'] > 0)
                                            <div class="text-[10px] text-red-500 font-normal">Reject: {{ $ss['total_reject_qty'] }}</div>
                                        @endif
                                    @else
                                        <span class="text-xs text-slate-400">(Interval)</span>
                                    @endif
                                @else
                                    {{ $row->actual_qty }}
                                @endif
                            </td>
                            <td class="px-4 py-4 text-center">
                                @php
                                    $rowAch = $row->achievement_percent;
                                    $isSecondaryInterval = false;
                                    if ($row->work_session_id && isset($sessionSummaries[$row->work_session_id])) {
                                        $ss = $sessionSummaries[$row->work_session_id];
                                        if ($ss['first_log_id'] === $row->id) {
                                            $rowAch = $ss['achievement_percent'];
                                        } else {
                                            $isSecondaryInterval = true;
                                        }
                                    }
                                    $kpiClass = 'bg-red-100 text-red-700';
                                    if ($rowAch >= 100)
                                        $kpiClass = 'bg-green-100 text-green-700';
                                    elseif ($rowAch >= 85)
                                        $kpiClass = 'bg-orange-100 text-orange-700';
                                @endphp
                                @if($isSecondaryInterval)
                                    <span class="text-xs text-slate-400">-</span>
                                @else
                                    <span
                                        class="inline-flex items-center justify-center px-2 py-0.5 rounded-full text-xs font-bold {{ $kpiClass }}">
                                        {{ $rowAch }}%
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-4 text-center">
                                @if($row->production_claim_id || $row->work_session_id)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-blue-50 text-blue-700 border border-blue-200" title="Kelola melalui halaman Production Claim">
                                        Via Claim
                                    </span>
                                @elseif(!$isLocked && !auth()->user()->isReadOnly())
                                    <div class="flex items-center justify-center gap-1">
                                        {{-- Edit Button --}}
                                        <a href="{{ route('daily_report.operator.edit', $row->id) }}"
                                            class="text-emerald-500 hover:text-emerald-700 hover:bg-emerald-50 p-2 rounded-full transition-colors"
                                            title="Edit Data">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                                </path>
                                            </svg>
                                        </a>
                                        {{-- Delete Button --}}
                                        <form action="{{ route('daily_report.operator.destroy', $row->id) }}" method="POST"
                                            class="inline-block delete-form">
                                            @csrf
                                            @method('DELETE')
                                            <button type="button"
                                                class="text-red-500 hover:text-red-700 hover:bg-red-50 p-2 rounded-full transition-colors btn-delete"
                                                title="Hapus Data">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                                    </path>
                                                </svg>
                                            </button>
                                        </form>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-6 py-10 text-center text-gray-500 italic bg-gray-50">
                                Data tidak ditemukan untuk tanggal ini
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @push('scripts')
        <script>
            document.querySelectorAll('.btn-delete').forEach(button => {
                button.addEventListener('click', function () {
                    const form = this.closest('.delete-form');
                    Swal.fire({
                        title: 'Apakah Anda yakin?',
                        text: "Data yang dihapus tidak dapat dikembalikan!",
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#d33',
                        cancelButtonColor: '#3085d6',
                        confirmButtonText: 'Ya, Hapus!',
                        cancelButtonText: 'Batal'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            form.submit();
                        }
                    })
                });
            });
        </script>
    @endpush

@endsection