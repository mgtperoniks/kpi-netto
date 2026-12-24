@extends('layouts.app')

@section('title', 'Daftar Harian Operator')

@section('content')

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-800">Daftar Harian Operator</h1>
        <p class="text-gray-500">Pilih tanggal untuk melihat detail laporan harian.</p>
    </div>

    @if($dates->isEmpty())
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-10 text-center">
            <svg class="w-16 h-16 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
            </svg>
            <h3 class="text-lg font-medium text-gray-900">Belum ada data produksi</h3>
            <p class="text-gray-500 mt-1">Data produksi yang diinput akan muncul di sini berdasarkan tanggal.</p>
        </div>
    @else
        <div class="flex flex-col gap-3">
            @foreach($dates as $row)
                <a href="{{ route('daily_report.operator.show', $row->production_date) }}"
                    class="group bg-white rounded-xl border border-gray-200 p-4 shadow-sm hover:shadow-md hover:border-emerald-400 transition-all duration-200 flex flex-col md:flex-row md:items-center justify-between gap-4">

                    <div class="flex items-center gap-3 sm:gap-4 min-w-0">
                        <div
                            class="flex items-center justify-center w-12 h-12 rounded-full bg-emerald-50 text-emerald-600 group-hover:bg-emerald-600 group-hover:text-white transition-colors shrink-0">
                            <span
                                class="text-xs font-bold uppercase">{{ \Carbon\Carbon::parse($row->production_date)->locale('id')->isoFormat('MMM') }}</span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-base sm:text-lg font-bold text-gray-800 group-hover:text-emerald-700 truncate">
                                {{ \Carbon\Carbon::parse($row->production_date)->locale('id')->isoFormat('dddd, D MMMM Y') }}
                            </h3>
                            <p class="text-xs text-gray-400 font-mono">
                                {{ \Carbon\Carbon::parse($row->production_date)->format('d-m-Y') }} • {{ $row->total_logs }} Input
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:flex sm:flex-wrap md:flex-nowrap items-center gap-3 sm:gap-4 md:gap-6 text-left md:text-right w-full md:w-auto pt-3 md:pt-0 border-t md:border-t-0 border-gray-100">
                        {{-- DISTRIBUTION METRICS --}}
                        @if($activeDepartment === '403.1.1')
                            <div class="min-w-0">
                                <p class="text-[10px] text-gray-400 uppercase tracking-wider font-semibold">Total Distribusi</p>
                                <p class="text-sm font-bold text-gray-800">
                                    {{ number_format($row->distribusi_fl['actual']) }} / {{ number_format($row->distribusi_fl['target']) }}
                                    <span class="text-[10px] font-normal text-gray-500">pcs</span>
                                </p>
                            </div>
                            <div class="hidden md:block w-px h-8 bg-gray-100"></div>
                        @elseif($activeDepartment === '403.2.1')
                            <div class="min-w-0">
                                <p class="text-[10px] text-gray-400 uppercase tracking-wider font-semibold">Total Distribusi PF</p>
                                <p class="text-sm font-bold text-gray-800">
                                    {{ number_format($row->distribusi_pf['actual']) }} / {{ number_format($row->distribusi_pf['target']) }}
                                    <span class="text-[10px] font-normal text-gray-500">pcs</span>
                                </p>
                            </div>
                            <div class="hidden md:block w-px h-8 bg-gray-100"></div>
                            <div class="min-w-0">
                                <p class="text-[10px] text-gray-400 uppercase tracking-wider font-semibold">Total Distribusi FF</p>
                                <p class="text-sm font-bold text-gray-800">
                                    {{ number_format($row->distribusi_ff['actual']) }} / {{ number_format($row->distribusi_ff['target']) }}
                                    <span class="text-[10px] font-normal text-gray-500">pcs</span>
                                </p>
                            </div>
                            <div class="hidden md:block w-px h-8 bg-gray-100"></div>
                        @endif

                        <div class="min-w-0">
                            <p class="text-[10px] text-gray-400 uppercase tracking-wider font-semibold">Total Output</p>
                            <p class="text-sm font-bold text-gray-800">
                                {{ number_format($row->total_qty) }} / {{ number_format($row->total_target) }}
                                <span class="text-[10px] font-normal text-gray-500">pcs</span>
                            </p>
                        </div>
                        <div class="hidden md:block w-px h-8 bg-gray-100"></div>
                        <div class="min-w-0">
                            <p class="text-[10px] text-gray-400 uppercase tracking-wider font-semibold">Rata-rata KPI</p>
                            @php
                                $kpiClass = 'text-red-600';
                                if ($row->avg_kpi >= 100)
                                    $kpiClass = 'text-green-600';
                                elseif ($row->avg_kpi >= 85)
                                    $kpiClass = 'text-orange-600';
                            @endphp
                            <p class="text-sm font-bold {{ $kpiClass }}">{{ number_format($row->avg_kpi, 2) }}%</p>
                        </div>

                        {{-- LOCK ICON + CHEVRON --}}
                        <div class="col-span-2 sm:col-span-1 flex items-center justify-end gap-2 ml-auto">
                            <div class="min-w-[44px] min-h-[44px] flex items-center justify-center cursor-pointer z-10 rounded-lg hover:bg-gray-50" onclick="toggleLock(event, '{{ $row->production_date }}')"
                                title="{{ $row->is_locked ? 'Locked (Click to Unlock)' : 'Unlocked (Click to Lock)' }}">
                                @if($row->is_locked)
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"
                                        class="w-6 h-6 text-green-600 hover:text-green-700 transition-colors">
                                        <path fill-rule="evenodd"
                                            d="M12 1.5a5.25 5.25 0 00-5.25 5.25v3a3 3 0 00-3 3v6.75a3 3 0 003 3h10.5a3 3 0 003-3v-6.75a3 3 0 00-3-3v-3c0-2.9-2.35-5.25-5.25-5.25zm3.75 8.25v-3a3.75 3.75 0 10-7.5 0v3h7.5z"
                                            clip-rule="evenodd" />
                                    </svg>
                                @else
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                                        stroke="currentColor" class="w-6 h-6 text-gray-400 hover:text-gray-600 transition-colors">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M13.5 10.5V6.75a4.5 4.5 0 119 0v3.75M3.75 21.75h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H3.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                                    </svg>
                                @endif
                            </div>
                            <div class="pl-1 md:pl-3">
                                <svg class="w-5 h-5 text-gray-300 group-hover:text-emerald-500 transition-colors" fill="none"
                                    stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                </svg>
                            </div>
                        </div>
                    </div>

                </a>
            @endforeach
        </div>
    @endif

@endsection

@push('scripts')
    <script>
        function toggleLock(event, date) {
            // Prevent clicking the parent link
            event.preventDefault();
            event.stopPropagation();

            fetch("{{ route('daily_report.operator.toggle_lock') }}", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": "{{ csrf_token() }}"
                },
                body: JSON.stringify({ date: date })
            })
                .then(response => {
                    if (response.status === 403) {
                        Swal.fire('Unauthorized', 'Hanya Direction/MR yang bisa mengubah lock.', 'error');
                        return Promise.reject('Unauthorized');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        // Reload to reflect icon change
                        window.location.reload();
                    } else {
                        Swal.fire('Error', 'Gagal update lock status', 'error');
                    }
                })
                .catch(err => console.error(err));
        }
    </script>
@endpush