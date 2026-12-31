<aside
    class="fixed inset-y-0 left-0 z-50 w-64 bg-[#064e3b] text-white flex flex-col overflow-y-auto scrollbar-thin transform transition-transform duration-200 ease-out md:sticky md:top-0 md:h-screen md:translate-x-0 shrink-0"
    :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0'"
    style="scrollbar-width:thin;scrollbar-color:rgba(255,255,255,0.15) transparent">
    <div class="h-16 flex items-center justify-between px-4 sm:px-6 border-b border-white/10 shrink-0">
        <div class="flex items-center min-w-0">
            <span class="material-icons-round text-2xl mr-2 text-emerald-400">content_cut</span>
            <div class="truncate">
                <h1 class="font-bold text-lg tracking-wide">KPI Netto</h1>
                <p class="text-[10px] text-emerald-200 uppercase tracking-wider">Tracking System</p>
            </div>
        </div>
        <button type="button" @click="sidebarOpen = false" aria-label="Tutup Menu"
            class="md:hidden min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-emerald-200 hover:text-white hover:bg-white/10 transition-colors">
            <span class="material-icons-round text-2xl">close</span>
        </button>
    </div>

    {{-- User Profile Section - Moved to Top for better UX --}}
    <div class="px-6 py-5 border-b border-white/10 bg-black/10 shrink-0">
        <div class="flex items-center justify-between group">
            <div class="flex items-center gap-3 overflow-hidden">
                <div
                    class="shrink-0 w-9 h-9 rounded-xl bg-emerald-500/20 border border-emerald-400/30 flex items-center justify-center text-xs font-black text-emerald-300 shadow-inner uppercase">
                    {{ substr(Auth::user()->name, 0, 1) }}
                </div>
                <div class="truncate">
                    <p class="text-xs font-bold text-white truncate leading-tight">{{ Auth::user()->name }}</p>
                    <p class="text-[9px] text-emerald-300 uppercase tracking-tighter mt-0.5">{{ Auth::user()->role }}
                    </p>
                </div>
            </div>
            <form action="{{ route('logout') }}" method="POST" class="shrink-0 ml-2">
                @csrf
                <button type="submit"
                    class="p-1.5 rounded-lg text-emerald-400 hover:text-white hover:bg-red-500/20 transition-all"
                    title="Sign Out">
                    <span class="material-icons-round text-lg leading-none">logout</span>
                </button>
            </form>
        </div>
        <div class="mt-2 pl-12">
            <p class="text-[8px] text-emerald-400/60 truncate font-mono">{{ Auth::user()->email }}</p>
        </div>
    </div>

    @php
        $currUser = Auth::user();
        $isSpecialHr = in_array($currUser->email, ['adminhr@peroniks.com', 'managerhr@peroniks.com']);
        $isDirekturOrMR = in_array($currUser->role, ['direktur', 'mr', 'hr_admin', 'hr_manager', 'guest']) || $isSpecialHr;
        $isManager = $currUser->role === 'manager';
        $additionalDepts = $currUser->additional_department_codes ?? [];
        $hasAdditionalDepts = !empty($additionalDepts);
        $isReadOnly = $currUser->isReadOnly();
    @endphp

    @if($isDirekturOrMR || ($isManager && ($currUser->department_code || $hasAdditionalDepts)))
        <div class="px-4 py-4 border-b border-white/5 bg-black/10">
            <label class="block text-[10px] font-bold text-emerald-400 uppercase tracking-widest mb-2 px-2">
                {{ $isDirekturOrMR ? 'System Context' : 'Department Access' }}
            </label>
            <select id="contextSwitcher"
                class="w-full bg-black/20 border-white/10 rounded-xl text-xs font-bold text-emerald-100 focus:ring-emerald-500/50 focus:border-emerald-400 transition-all cursor-pointer py-2 px-3">

                @if($isDirekturOrMR)
                    <option value="all" {{ !session('selected_department_code') ? 'selected' : '' }}>🌎 ALL DEPARTMENTS</option>
                    @foreach(\Illuminate\Support\Facades\DB::connection('master')->table('md_departments')->whereIn('code', ['403.1.1', '403.2.1', '403.4.1'])->where('status', 'active')->orderBy('code')->get() as $dept)
                        <option value="{{ $dept->code }}" {{ session('selected_department_code') == $dept->code ? 'selected' : '' }}>
                            🏢 {{ $dept->code }} - {{ $dept->name }}
                        </option>
                    @endforeach
                @elseif($isManager)
                    @php
                        $allowedCodes = array_merge([$currUser->department_code], $additionalDepts);
                        $allowedDepts = \Illuminate\Support\Facades\DB::connection('master')
                            ->table('md_departments')
                            ->where(function ($q) use ($allowedCodes) {
                                foreach (array_filter($allowedCodes) as $code) {
                                    $q->orWhere('code', 'LIKE', $code . '%');
                                }
                            })
                            ->where('status', 'active')
                            ->orderBy('code')
                            ->get();
                    @endphp

                    <option value="all" {{ !session('selected_department_code') ? 'selected' : '' }}>🌎 ALL MY DEPARTMENTS
                    </option>
                    @foreach($allowedDepts as $dept)
                        <option value="{{ $dept->code }}" {{ session('selected_department_code') == $dept->code ? 'selected' : '' }}>
                            🏢 {{ $dept->code }} - {{ $dept->name }}
                        </option>
                    @endforeach
                @endif
            </select>
        </div>
        <script>
            document.getElementById('contextSwitcher').addEventListener('change', async function () {
                const code = this.value;
                try {
                    const res = await fetch('{{ route("api.context.set") }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ department_code: code })
                    });
                    if (res.ok) {
                        window.location.reload();
                    }
                } catch (e) {
                    console.error('Context switch failed', e);
                }
            });
        </script>
    @endif

    <nav @click="if ($event.target.closest('a')) sidebarOpen = false" class="flex-1 py-6 px-3 space-y-1 text-sm">

        <p class="px-3 text-[10px] font-semibold text-emerald-300 uppercase tracking-wider mb-2">Menu Utama</p>

        <a href="{{ url('/dashboard') }}"
            class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->is('dashboard') && !request()->is('dashboard/*') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-900/50' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
            <div class="w-6 flex justify-center">
                <span class="material-icons-round text-xl">dashboard</span>
            </div>
            <span class="font-medium">Dashboard</span>
        </a>

        <a href="{{ url('/dashboard/operator') }}"
            class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->is('dashboard/operator') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-900/50' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
            <div class="w-6 flex justify-center">
                <span class="material-icons-round text-xl">insights</span>
            </div>
            <span class="font-medium">KPI Trend</span>
        </a>

        <a href="{{ route('leaderboard.index') }}"
            class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->routeIs('leaderboard.*') ? 'bg-emerald-600 text-white shadow-lg shadow-emerald-900/50' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
            <div class="w-6 flex justify-center">
                <span class="material-icons-round text-xl">emoji_events</span>
            </div>
            <span class="font-medium">Leaderboard</span>
        </a>

        @if(!$isReadOnly)
            <div class="mt-6 mb-2 px-3 text-[10px] font-semibold text-emerald-300 uppercase tracking-wider">Produksi</div>

            <a href="{{ route('production.work_sessions.page') }}"
                class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->routeIs('production.work_sessions.page') ? 'bg-emerald-600 text-white shadow-lg' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
                <div class="w-6 flex justify-center">
                    <span class="material-icons-round text-xl">playlist_add_check</span>
                </div>
                <span class="font-medium">Work Session</span>
            </a>

            <a href="{{ route('production.create') }}"
                class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->routeIs('production.create') ? 'bg-emerald-600 text-white shadow-lg' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
                <div class="w-6 flex justify-center">
                    <span class="material-icons-round text-xl">add_circle</span>
                </div>
                <span class="font-medium">Input Produksi</span>
            </a>

            <a href="{{ route('reject.create') }}"
                class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->routeIs('reject.*') ? 'bg-emerald-600 text-white shadow-lg' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
                <div class="w-6 flex justify-center">
                    <span class="material-icons-round text-xl">error</span>
                </div>
                <span class="font-medium">Input Reject</span>
            </a>

            <a href="{{ route('downtime.create') }}"
                class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->routeIs('downtime.create') ? 'bg-emerald-600 text-white shadow-lg' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
                <div class="w-6 flex justify-center">
                    <span class="material-icons-round text-xl">timer_off</span>
                </div>
                <span class="font-medium">Input Downtime</span>
            </a>
        @endif

        <div class="mt-6 mb-2 px-3 text-[10px] font-semibold text-emerald-300 uppercase tracking-wider">Laporan</div>

        <a href="{{ url('/tracking/operator') }}"
            class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->is('tracking/operator') ? 'bg-emerald-600 text-white shadow-lg' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
            <div class="w-6 flex justify-center">
                <span class="material-icons-round text-xl">groups</span>
            </div>
            <span class="font-medium">Operator KPI</span>
        </a>

        <a href="{{ url('/tracking/mesin') }}"
            class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->is('tracking/mesin') ? 'bg-emerald-600 text-white shadow-lg' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
            <div class="w-6 flex justify-center">
                <span class="material-icons-round text-xl">precision_manufacturing</span>
            </div>
            <span class="font-medium">Mesin KPI</span>
        </a>

        <a href="{{ url('/downtime') }}"
            class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->is('downtime') && !request()->is('downtime/input') ? 'bg-emerald-600 text-white shadow-lg' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
            <div class="w-6 flex justify-center">
                <span class="material-icons-round text-xl">history</span>
            </div>
            <span class="font-medium">Riwayat Downtime</span>
        </a>

        <div class="mt-6 mb-2 px-3 text-[10px] font-semibold text-emerald-300 uppercase tracking-wider">Daftar Harian
        </div>

        <a href="{{ route('daily_report.operator.index') }}"
            class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->routeIs('daily_report.operator.*') ? 'bg-emerald-600 text-white shadow-lg' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
            <div class="w-6 flex justify-center">
                <span class="material-icons-round text-xl">assignment_ind</span>
            </div>
            <span class="font-medium">Operator</span>
        </a>

        <a href="{{ route('daily_report.reject.index') }}"
            class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->routeIs('daily_report.reject.*') ? 'bg-emerald-600 text-white shadow-lg' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
            <div class="w-6 flex justify-center">
                <span class="material-icons-round text-xl">error_outline</span>
            </div>
            <span class="font-medium">Reject</span>
        </a>

        <a href="{{ route('daily_report.downtime.index') }}"
            class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->routeIs('daily_report.downtime.*') ? 'bg-emerald-600 text-white shadow-lg' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
            <div class="w-6 flex justify-center">
                <span class="material-icons-round text-xl">timer_off</span>
            </div>
            <span class="font-medium">Downtime</span>
        </a>

        <div class="mt-6 mb-2 px-3 text-[10px] font-semibold text-emerald-300 uppercase tracking-wider">System</div>

        @if(in_array(Auth::user()->role, ['direktur', 'mr']))
            <a href="{{ route('audit_logs.index') }}"
                class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->routeIs('audit_logs.*') ? 'bg-emerald-600 text-white shadow-lg' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
                <div class="w-6 flex justify-center">
                    <span class="material-icons-round text-xl">security</span>
                </div>
                <span class="font-medium">Audit Logs</span>
            </a>
        @endif

        <a href="{{ route('settings.index') }}"
            class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->routeIs('settings.*') ? 'bg-emerald-600 text-white shadow-lg' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
            <div class="w-6 flex justify-center">
                <span class="material-icons-round text-xl">settings</span>
            </div>
            <span class="font-medium">Setting</span>
        </a>

        @if(in_array(Auth::user()->role, ['direktur', 'mr', 'admin_dept', 'manager']))
            @if(!in_array(Auth::user()->role, ['direktur', 'mr']))
                <div class="mt-6 mb-2 px-3 text-[10px] font-semibold text-emerald-300 uppercase tracking-wider">HR</div>
            @endif
            <a href="{{ route('hr_report.index') }}"
                class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition-colors {{ request()->routeIs('hr_report.*') ? 'bg-emerald-600 text-white shadow-lg' : 'text-emerald-100 hover:bg-white/5 hover:text-white' }}">
                <div class="w-6 flex justify-center">
                    <span class="material-icons-round text-xl">report_problem</span>
                </div>
                <span class="font-medium">Report HR</span>
            </a>
        @endif

    </nav>

</aside>