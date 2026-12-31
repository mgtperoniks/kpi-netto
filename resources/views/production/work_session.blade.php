@extends('layouts.app')

@section('title', 'Work Session Produksi')

@section('content')
    <div x-data="workSessionApp({
            defaultDate: @js($defaultDate),
            activeDepartment: @js($activeDepartment),
            csrfToken: @js(csrf_token()),
            urls: {
                lookups: @js(route('production.work_sessions.lookups')),
                list: @js(route('production.work_sessions.index')),
                store: @js(route('production.work_sessions.store')),
                base: @js(rtrim(route('production.work_sessions.store'), '/')),
            }
        })"
        x-init="init()"
        class="w-full max-w-6xl mx-auto pb-24 sm:pb-12 space-y-4 overflow-x-hidden">

        {{-- Top Header & Autosave Indicator --}}
        <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-lg sm:text-2xl font-bold text-slate-900">Work Session Produksi</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200"
                        x-text="activeDepartment ? 'Dept ' + activeDepartment : 'Pilih Departemen'"></span>
                </div>
                <p class="text-xs sm:text-sm text-slate-500 mt-0.5">Catat interval kerja dan multi-kitir dalam satu draft harian</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                {{-- Autosave Indicator --}}
                <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold border"
                    :class="{
                        'bg-blue-50 text-blue-700 border-blue-200': saveState === 'saving',
                        'bg-emerald-50 text-emerald-700 border-emerald-200': saveState === 'saved',
                        'bg-red-50 text-red-700 border-red-200': saveState === 'error',
                        'bg-slate-50 text-slate-500 border-slate-200': saveState === 'idle',
                    }">
                    <span class="material-icons-round text-sm"
                        x-text="saveState === 'saving' ? 'sync' : (saveState === 'saved' ? 'cloud_done' : (saveState === 'error' ? 'cloud_off' : 'edit_note'))"></span>
                    <span x-text="saveLabel"></span>
                    <button x-show="saveState === 'error'" x-cloak type="button" @click="retryFailedSaves()"
                        class="ml-1 underline font-bold text-red-800 hover:text-red-900">Retry</button>
                </div>

                <a href="{{ route('production.create') }}"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 transition-colors">
                    <span class="material-icons-round text-sm">history</span>
                    <span>Input Legacy</span>
                </a>
            </div>
        </div>

        {{-- Global Alert / Feedback Banner --}}
        <div x-ref="alertBanner" x-show="alertMessage" x-cloak style="display: none;"
            class="p-3.5 rounded-2xl border text-xs sm:text-sm flex items-start justify-between gap-3 shadow-sm"
            :class="{
                'bg-red-50 border-red-200 text-red-800': alertType === 'error',
                'bg-amber-50 border-amber-200 text-amber-800': alertType === 'warning',
                'bg-emerald-50 border-emerald-200 text-emerald-800': alertType === 'success',
                'bg-blue-50 border-blue-200 text-blue-800': alertType === 'info',
            }">
            <div class="flex items-start gap-2.5 min-w-0">
                <span class="material-icons-round text-lg shrink-0 mt-0.5"
                    x-text="alertType === 'error' ? 'error_outline' : (alertType === 'warning' ? 'warning_amber' : (alertType === 'success' ? 'check_circle' : 'info'))"></span>
                <p class="font-medium break-words" x-text="alertMessage"></p>
            </div>
            <button type="button" @click="alertMessage = ''" class="text-slate-400 hover:text-slate-700 shrink-0">
                <span class="material-icons-round text-base">close</span>
            </button>
        </div>

        {{-- Draft Management List --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <button type="button" @click="showDrafts = !showDrafts; if (showDrafts) loadDrafts(draftMeta.current_page)"
                class="w-full px-4 sm:px-5 py-3.5 flex items-center justify-between gap-2 bg-slate-50/70 hover:bg-slate-50 transition-colors text-left">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="material-icons-round text-blue-600 text-xl">folder_open</span>
                    <span class="font-bold text-sm sm:text-base text-slate-800">Daftar Draft Saya</span>
                    <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-blue-100 text-blue-700" x-text="draftMeta.total"></span>
                </div>
                <span class="material-icons-round text-slate-500 transition-transform" :class="showDrafts ? 'rotate-180' : ''">expand_more</span>
            </button>

            <div x-show="showDrafts" x-cloak class="p-4 sm:p-5 border-t border-slate-100 space-y-3">
                <template x-if="loadingDrafts">
                    <p class="text-xs sm:text-sm text-slate-500 py-2">Memuat daftar draft...</p>
                </template>

                <template x-if="!loadingDrafts && draftsLoadFailed">
                    <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-xs sm:text-sm flex items-center justify-between gap-3">
                        <span>Gagal memuat daftar draft. Silakan coba lagi.</span>
                        <button type="button" @click="loadDrafts(draftMeta.current_page)"
                            class="px-3 py-1.5 rounded-lg bg-white border border-red-200 text-red-700 font-bold text-xs hover:bg-red-100 shrink-0">
                            Coba Lagi
                        </button>
                    </div>
                </template>

                <template x-if="!loadingDrafts && !draftsLoadFailed && drafts.length === 0">
                    <div class="text-center py-6 bg-slate-50 rounded-xl border border-dashed border-slate-200">
                        <p class="text-sm font-semibold text-slate-600">Belum ada draft Work Session aktif</p>
                        <p class="text-xs text-slate-400 mt-1">Pilih tanggal, operator, dan proses di bawah untuk memulai draft baru.</p>
                    </div>
                </template>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3" x-show="!loadingDrafts && !draftsLoadFailed && drafts.length > 0">
                    <template x-for="d in drafts" :key="d.id">
                        <div class="p-3.5 rounded-xl border border-slate-200 hover:border-blue-300 bg-white flex flex-col justify-between gap-3 transition-colors"
                            :class="session && session.id === d.id ? 'ring-2 ring-blue-500 border-blue-400 bg-blue-50/20' : ''">
                            <div class="space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-sm text-slate-900 truncate" x-text="d.operator_name + ' (' + d.operator_code + ')'"></span>
                                    <span class="text-[11px] font-mono font-semibold text-slate-500 shrink-0" x-text="d.production_date"></span>
                                </div>
                                <p class="text-xs font-semibold text-blue-700" x-text="d.process_name"></p>
                                <div class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-500 pt-1">
                                    <span><strong class="text-slate-700" x-text="d.intervals_count"></strong> interval (<strong class="text-slate-700" x-text="d.total_work_hours"></strong> jam)</span>
                                    <span><strong class="text-slate-700" x-text="d.items_count"></strong> kitir (<strong class="text-slate-700" x-text="d.total_ok_qty"></strong> OK)</span>
                                </div>
                            </div>
                            <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100">
                                <span class="text-[11px] text-slate-400" x-text="'Update: ' + formatDateTime(d.updated_at)"></span>
                                <button type="button" @click="resumeDraftById(d.id)"
                                    class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition-colors">
                                    Resume
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- Pagination --}}
                <div x-show="draftMeta.last_page > 1" class="flex items-center justify-between pt-2 text-xs text-slate-600">
                    <span x-text="'Halaman ' + draftMeta.current_page + ' dari ' + draftMeta.last_page"></span>
                    <div class="flex items-center gap-2">
                        <button type="button" :disabled="draftMeta.current_page <= 1" @click="loadDrafts(draftMeta.current_page - 1)"
                            class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 disabled:opacity-40 font-semibold">Prev</button>
                        <button type="button" :disabled="draftMeta.current_page >= draftMeta.last_page" @click="loadDrafts(draftMeta.current_page + 1)"
                            class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 disabled:opacity-40 font-semibold">Next</button>
                    </div>
                </div>
            </div>
        </div>

        {{-- A. Session Header --}}
        <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-sm space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div class="flex items-center gap-2">
                    <span class="w-6 h-6 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center shrink-0">1</span>
                    <h2 class="font-bold text-base text-slate-800">Session Header</h2>
                </div>
                <template x-if="session">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-mono text-slate-500" x-text="'#' + session.id"></span>
                        <span class="px-2.5 py-1 rounded-full text-xs font-bold uppercase tracking-wide"
                            :class="{
                                'bg-blue-100 text-blue-700': session.status === 'DRAFT',
                                'bg-emerald-100 text-emerald-700': session.status === 'SUBMITTED',
                                'bg-red-100 text-red-700': session.status === 'CANCELLED',
                            }"
                            x-text="session.status"></span>
                    </div>
                </template>
            </div>

            <div x-show="isDateLocked" x-cloak style="display: none;"
                class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs sm:text-sm font-medium flex items-center gap-2">
                <span class="material-icons-round text-lg shrink-0">lock</span>
                <span>Tanggal produksi ini sudah dikunci oleh DateLockService. Pembuatan atau perubahan draft dinonaktifkan.</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
                <div>
                    <label for="ws-date" class="block text-xs font-bold text-slate-600 mb-1">Tanggal Produksi</label>
                    <input id="ws-date" type="date" x-model="header.production_date" @change="loadLookups()"
                        class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm font-medium text-slate-800 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-h-[44px]">
                </div>

                <div>
                    <label for="ws-operator" class="block text-xs font-bold text-slate-600 mb-1">Operator</label>
                    <select id="ws-operator" x-model="header.operator_code"
                        class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm font-medium text-slate-800 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-h-[44px]">
                        <option value="">-- Pilih Operator --</option>
                        <template x-for="op in lookups.operators" :key="op.code">
                            <option :value="op.code" x-text="op.name + ' (' + op.code.toUpperCase() + ')'"></option>
                        </template>
                    </select>
                </div>

                <div>
                    <label for="ws-process" class="block text-xs font-bold text-slate-600 mb-1">Process</label>
                    <select id="ws-process" x-model="header.process_id"
                        class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm font-medium text-slate-800 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-h-[44px]">
                        <option value="">-- Pilih Process --</option>
                        <template x-for="proc in lookups.processes" :key="proc.id">
                            <option :value="String(proc.id)" x-text="proc.process_name"></option>
                        </template>
                    </select>
                </div>

                <div>
                    <button type="button" @click="startOrResumeSession()"
                        :disabled="isDateLocked || startingSession || !header.production_date || !header.operator_code || !header.process_id"
                        class="w-full min-h-[44px] px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white font-bold text-sm flex items-center justify-center gap-2 shadow-sm transition-colors">
                        <span class="material-icons-round text-lg">play_circle</span>
                        <span x-text="startingSession ? 'Memproses...' : 'Mulai / Lanjutkan Draft'"></span>
                    </button>
                </div>
            </div>
        </div>

        {{-- Active Session Workspace --}}
        <template x-if="!session">
            <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-8 text-center">
                <span class="material-icons-round text-4xl text-blue-400">assignment</span>
                <p class="text-sm sm:text-base font-bold text-slate-700 mt-2">Pilih Tanggal, Operator, dan Process untuk Memulai</p>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">Atau buka Daftar Draft Saya di atas untuk melanjutkan pekerjaan yang tersimpan.</p>
            </div>
        </template>

        <div x-show="session" x-cloak style="display: none;" class="space-y-4">

            {{-- Read-Only Banner for SUBMITTED / CANCELLED --}}
            <div x-show="isReadOnlySession"
                class="p-4 rounded-2xl border text-xs sm:text-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                :class="session?.status === 'SUBMITTED' ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-red-50 border-red-200 text-red-900'">
                <div class="flex items-center gap-2.5">
                    <span class="material-icons-round text-xl" x-text="session?.status === 'SUBMITTED' ? 'verified' : 'block'"></span>
                    <div>
                        <p class="font-bold" x-text="session?.status === 'SUBMITTED' ? 'Work Session Sudah Disubmit (Read-Only)' : 'Work Session Dibatalkan (Read-Only)'"></p>
                        <p class="text-xs opacity-85" x-show="session?.submitted_at"
                            x-text="'Disubmit oleh ' + (session?.submitted_by_name || '-') + ' pada ' + formatDateTime(session?.submitted_at)"></p>
                    </div>
                </div>
                <button type="button" @click="resetToNewSession()"
                    class="px-3 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-700 font-bold text-xs hover:bg-slate-50 self-start sm:self-auto">
                    Buat Session Lain
                </button>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">

                {{-- B. Work Intervals (5 cols on desktop) --}}
                <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-sm space-y-4">
                    <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center shrink-0">2</span>
                            <h2 class="font-bold text-base text-slate-800">Work Interval</h2>
                        </div>
                        <span class="text-xs font-bold px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700"
                            x-text="'Total: ' + (session?.total_work_hours ?? 0) + ' jam'"></span>
                    </div>

                    {{-- Add Interval Form --}}
                    <div x-show="canEditSession" class="grid grid-cols-2 sm:grid-cols-5 gap-2 items-end bg-slate-50 p-3 rounded-xl border border-slate-200">
                        <div class="sm:col-span-2">
                            <label for="iv-start" class="block text-[11px] font-bold text-slate-600 mb-1">Mulai (24j)</label>
                            <input id="iv-start" type="time" x-model="newInterval.time_start"
                                class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-sm font-mono min-h-[42px]">
                        </div>
                        <div class="sm:col-span-2">
                            <label for="iv-end" class="block text-[11px] font-bold text-slate-600 mb-1">Selesai (24j)</label>
                            <input id="iv-end" type="time" x-model="newInterval.time_end"
                                class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-sm font-mono min-h-[42px]">
                        </div>
                        <div class="col-span-2 sm:col-span-1">
                            <button type="button" @click="addInterval()" :disabled="busyInterval || !newInterval.time_start || !newInterval.time_end"
                                class="w-full min-h-[42px] px-3 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white font-bold text-xs flex items-center justify-center gap-1">
                                <span class="material-icons-round text-base">add</span>
                                <span class="sm:hidden">Tambah Interval</span>
                            </button>
                        </div>
                    </div>

                    {{-- Interval List --}}
                    <template x-if="(session?.intervals || []).length === 0">
                        <p class="text-xs text-slate-400 italic py-3 text-center">Belum ada interval kerja. Tambahkan minimal 1 interval.</p>
                    </template>

                    <div class="space-y-2" x-show="(session?.intervals || []).length > 0">
                        <template x-for="(iv, idx) in (session?.intervals || [])" :key="iv.id">
                            <div class="p-3 rounded-xl border border-slate-200 bg-white">
                                <template x-if="editingIntervalId !== iv.id">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-2">
                                                <span class="text-xs font-bold text-slate-400" x-text="'#' + (idx + 1)"></span>
                                                <span class="font-mono font-bold text-sm text-slate-800" x-text="iv.time_start + ' - ' + iv.time_end"></span>
                                            </div>
                                            <p class="text-xs text-blue-700 font-semibold mt-0.5" x-text="iv.work_hours + ' jam'"></p>
                                        </div>
                                        <div x-show="canEditSession" class="flex items-center gap-1 shrink-0">
                                            <button type="button" @click="startEditInterval(iv)" title="Edit Interval"
                                                class="p-2 rounded-lg text-slate-500 hover:text-blue-600 hover:bg-blue-50">
                                                <span class="material-icons-round text-base">edit</span>
                                            </button>
                                            <button type="button" @click="deleteInterval(iv.id)" title="Hapus Interval"
                                                class="p-2 rounded-lg text-slate-500 hover:text-red-600 hover:bg-red-50">
                                                <span class="material-icons-round text-base">delete</span>
                                            </button>
                                        </div>
                                    </div>
                                </template>

                                <template x-if="editingIntervalId === iv.id">
                                    <div class="grid grid-cols-2 gap-2 items-end">
                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-500 mb-1">Mulai</label>
                                            <input type="time" x-model="editIntervalForm.time_start" class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-sm font-mono">
                                        </div>
                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-500 mb-1">Selesai</label>
                                            <input type="time" x-model="editIntervalForm.time_end" class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-sm font-mono">
                                        </div>
                                        <div class="col-span-2 flex justify-end gap-2 pt-1">
                                            <button type="button" @click="editingIntervalId = null" class="px-3 py-1 rounded-lg bg-slate-100 text-xs font-semibold text-slate-600">Batal</button>
                                            <button type="button" @click="saveEditInterval(iv.id)" class="px-3 py-1 rounded-lg bg-blue-600 text-xs font-bold text-white">Simpan</button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- C. Kitir Scanner & Multi-Kitir Cart (7 cols on desktop) --}}
                <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-sm space-y-4">
                    <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center shrink-0">3</span>
                            <h2 class="font-bold text-base text-slate-800">Scan Kitir &amp; Multi-Kitir Cart</h2>
                        </div>
                        <span class="text-xs font-bold px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700"
                            x-text="(session?.items_count ?? 0) + ' Kitir'"></span>
                    </div>

                    {{-- Scanner Box --}}
                    <div x-show="canEditSession" class="bg-blue-50/60 border border-blue-200 rounded-2xl p-3.5 space-y-2.5">
                        <label for="kitir-scanner-input" class="block text-xs font-bold text-blue-900">Masukkan / Scan Nomor Kitir</label>
                        <div class="flex flex-col gap-2">
                            <input id="kitir-scanner-input" x-ref="scannerInput" type="text" x-model="scanInput"
                                @keydown.enter.prevent="addManualKitir()"
                                placeholder="Contoh: PFKTR-20261228-0042"
                                autocomplete="off"
                                class="w-full rounded-xl border border-blue-200 bg-white px-3.5 py-3 text-base sm:text-sm font-mono font-semibold text-slate-800 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-h-[48px]">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <button type="button" @click="scannerOpen ? stopScanner() : startScanner()"
                                    class="min-h-[48px] px-4 py-3 rounded-xl font-bold text-sm flex items-center justify-center gap-2 shadow-sm transition-colors"
                                    :class="scannerOpen ? 'bg-red-600 hover:bg-red-700 text-white' : 'bg-slate-800 hover:bg-slate-900 text-white'">
                                    <span class="material-icons-round text-xl" x-text="scannerOpen ? 'videocam_off' : 'photo_camera'"></span>
                                    <span x-text="scannerOpen ? 'Tutup Kamera' : 'Aktifkan Kamera'"></span>
                                </button>
                                <button type="button" @click="addManualKitir()" :disabled="scanningKitir || !scanInput.trim()"
                                    class="min-h-[48px] px-4 py-3 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white font-bold text-sm flex items-center justify-center gap-2 shadow-sm transition-colors">
                                    <span class="material-icons-round text-xl">add_box</span>
                                    <span x-text="scanningKitir ? 'Menambahkan...' : 'Tambah Manual'"></span>
                                </button>
                            </div>
                        </div>
                    </div>

                    {{-- Empty Cart --}}
                    <template x-if="(session?.items || []).length === 0">
                        <div class="text-center py-8 bg-slate-50 rounded-xl border border-dashed border-slate-200">
                            <span class="material-icons-round text-3xl text-slate-300">shopping_cart</span>
                            <p class="text-sm font-semibold text-slate-600 mt-1">Keranjang kitir masih kosong</p>
                            <p class="text-xs text-slate-400 mt-0.5">Scan atau ketik nomor traveler lalu tekan Enter.</p>
                        </div>
                    </template>

                    {{-- Mobile Cart Cards (< md) --}}
                    <div class="space-y-3 md:hidden" x-show="(session?.items || []).length > 0">
                        <template x-for="item in (session?.items || [])" :key="item.id">
                            <div class="p-3.5 rounded-xl border border-slate-200 bg-white space-y-3"
                                :class="itemErrors[item.id] ? 'border-red-300 bg-red-50/30' : ''">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="font-mono font-bold text-sm text-blue-700 break-all" x-text="item.traveler_number"></p>
                                        <p class="text-xs font-semibold text-slate-800 mt-0.5 break-words" x-text="item.item_name || item.item_code || '-'"></p>
                                        <p class="text-[11px] text-slate-500 mt-0.5">
                                            Heat: <span class="font-mono font-semibold" x-text="item.heat_number"></span> • Ref: <strong x-text="item.reference_qty"></strong> PCS
                                        </p>
                                    </div>
                                    <button x-show="canEditSession" type="button" @click="deleteItem(item.id)"
                                        class="p-2 rounded-lg text-slate-400 hover:text-red-600 hover:bg-red-50 shrink-0" title="Hapus Kitir">
                                        <span class="material-icons-round text-lg">delete</span>
                                    </button>
                                </div>

                                <div class="grid grid-cols-2 gap-2.5">
                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Actual OK</label>
                                        <input type="number" inputmode="numeric" min="0"
                                            :disabled="!canEditSession"
                                            x-model.number="item.actual_ok_qty"
                                            @input="queueItemSave(item)"
                                            class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-base font-bold text-slate-900 min-h-[44px]">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Reject</label>
                                        <input type="number" inputmode="numeric" min="0"
                                            :disabled="!canEditSession"
                                            x-model.number="item.reject_qty"
                                            @input="queueItemSave(item)"
                                            class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-base font-bold text-red-700 min-h-[44px]">
                                    </div>
                                </div>

                                <div x-show="Number(item.reject_qty) > 0">
                                    <input type="text" :disabled="!canEditSession" x-model="item.reject_reason" @input="queueItemSave(item)"
                                        placeholder="Alasan reject (opsional)"
                                        class="w-full rounded-lg border border-slate-200 px-3 py-2 text-xs">
                                </div>

                                <div x-show="needsOverride(item) || item.override_reason">
                                    <input type="text" :disabled="!canEditSession" x-model="item.override_reason" @input="queueItemSave(item)"
                                        placeholder="Alasan override (wajib jika melebihi qty referensi)"
                                        class="w-full rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs">
                                </div>

                                <p x-show="itemErrors[item.id]" class="text-xs font-semibold text-red-600" x-text="itemErrors[item.id]"></p>
                            </div>
                        </template>
                    </div>

                    {{-- Desktop Cart Table (>= md) --}}
                    <div class="hidden md:block overflow-x-auto" x-show="(session?.items || []).length > 0">
                        <table class="w-full text-sm text-left">
                            <thead class="bg-slate-50 text-slate-600 text-xs uppercase border-y border-slate-200">
                                <tr>
                                    <th class="py-2.5 px-3">Kitir &amp; Heat</th>
                                    <th class="py-2.5 px-3">Item</th>
                                    <th class="py-2.5 px-3 text-right">Ref</th>
                                    <th class="py-2.5 px-3 w-28">Actual OK</th>
                                    <th class="py-2.5 px-3 w-24">Reject</th>
                                    <th class="py-2.5 px-3 text-center w-14">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="item in (session?.items || [])" :key="item.id">
                                    <tr class="hover:bg-slate-50/60 align-top">
                                        <td class="py-2.5 px-3">
                                            <div class="font-mono font-bold text-xs text-blue-700" x-text="item.traveler_number"></div>
                                            <div class="text-[11px] font-mono text-slate-500" x-text="item.heat_number"></div>
                                        </td>
                                        <td class="py-2.5 px-3">
                                            <div class="text-xs font-semibold text-slate-800" x-text="item.item_name || item.item_code || '-'"></div>
                                            <div class="text-[11px] text-slate-400" x-show="item.item_code" x-text="item.item_code"></div>
                                            <div x-show="Number(item.reject_qty) > 0" class="mt-1">
                                                <input type="text" :disabled="!canEditSession" x-model="item.reject_reason" @input="queueItemSave(item)"
                                                    placeholder="Alasan reject" class="w-full rounded-lg border border-slate-200 px-2 py-1 text-xs">
                                            </div>
                                            <div x-show="needsOverride(item) || item.override_reason" class="mt-1">
                                                <input type="text" :disabled="!canEditSession" x-model="item.override_reason" @input="queueItemSave(item)"
                                                    placeholder="Alasan override (wajib)" class="w-full rounded-lg border border-amber-300 bg-amber-50 px-2 py-1 text-xs">
                                            </div>
                                            <p x-show="itemErrors[item.id]" class="text-[11px] font-semibold text-red-600 mt-1" x-text="itemErrors[item.id]"></p>
                                        </td>
                                        <td class="py-2.5 px-3 text-right font-semibold text-slate-700" x-text="item.reference_qty"></td>
                                        <td class="py-2.5 px-3">
                                            <input type="number" inputmode="numeric" min="0"
                                                :disabled="!canEditSession"
                                                x-model.number="item.actual_ok_qty"
                                                @input="queueItemSave(item)"
                                                class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm font-bold text-slate-900">
                                        </td>
                                        <td class="py-2.5 px-3">
                                            <input type="number" inputmode="numeric" min="0"
                                                :disabled="!canEditSession"
                                                x-model.number="item.reject_qty"
                                                @input="queueItemSave(item)"
                                                class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm font-bold text-red-700">
                                        </td>
                                        <td class="py-2.5 px-3 text-center">
                                            <button x-show="canEditSession" type="button" @click="deleteItem(item.id)"
                                                class="p-1.5 rounded-lg text-slate-400 hover:text-red-600 hover:bg-red-50" title="Hapus Kitir">
                                                <span class="material-icons-round text-base">delete</span>
                                            </button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- D. Summary Card & Submit --}}
            <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-sm flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 flex-1">
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                        <span class="text-[10px] font-bold text-slate-400 uppercase block">Total Kitir</span>
                        <span class="text-lg font-extrabold text-slate-900" x-text="session?.items_count ?? 0"></span>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                        <span class="text-[10px] font-bold text-slate-400 uppercase block">Total Reference</span>
                        <span class="text-lg font-extrabold text-slate-900" x-text="session?.total_reference_qty ?? 0"></span>
                    </div>
                    <div class="p-3 rounded-xl bg-blue-50 border border-blue-100">
                        <span class="text-[10px] font-bold text-blue-600 uppercase block">Total Actual OK</span>
                        <span class="text-lg font-extrabold text-blue-700" x-text="computedTotalOk"></span>
                    </div>
                    <div class="p-3 rounded-xl bg-red-50 border border-red-100">
                        <span class="text-[10px] font-bold text-red-500 uppercase block">Total Reject</span>
                        <span class="text-lg font-extrabold text-red-600" x-text="computedTotalReject"></span>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                        <span class="text-[10px] font-bold text-slate-400 uppercase block">Total Work Hours</span>
                        <span class="text-lg font-extrabold text-slate-900" x-text="(session?.total_work_hours ?? 0) + ' jam'"></span>
                    </div>
                    <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-100" x-show="session?.status === 'SUBMITTED' && session?.achievement_percent !== null">
                        <span class="text-[10px] font-bold text-emerald-600 uppercase block">Achievement</span>
                        <span class="text-lg font-extrabold text-emerald-700" x-text="(session?.achievement_percent ?? 0) + '%'"></span>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row gap-2 shrink-0" x-show="canEditSession">
                    <button type="button" @click="saveToDraft()"
                        :disabled="savingDraft || submitting || !canEditSession"
                        class="w-full sm:w-auto min-h-[48px] px-5 py-3 rounded-xl border border-blue-200 bg-blue-50 hover:bg-blue-100 disabled:opacity-50 text-blue-700 font-bold text-sm flex items-center justify-center gap-2 transition-colors">
                        <span class="material-icons-round text-xl" x-text="savingDraft ? 'sync' : 'save'"></span>
                        <span x-text="savingDraft ? 'Menyimpan Draft...' : 'Simpan ke Draft'"></span>
                    </button>
                    <button type="button" @click="openSubmitModal()"
                        :disabled="!canSubmitSession || saveState === 'saving' || savingDraft"
                        class="w-full sm:w-auto min-h-[48px] px-6 py-3 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white font-bold text-sm flex items-center justify-center gap-2 shadow-md shadow-blue-500/20">
                        <span class="material-icons-round text-xl">check_circle</span>
                        <span>Submit Session</span>
                    </button>
                </div>
            </div>
        </div>

        {{-- Submit Confirmation Modal --}}
        <div x-show="showSubmitModal" x-cloak style="display: none;"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div @click.away="if (!submitting) showSubmitModal = false"
                class="bg-white rounded-2xl max-w-md w-full p-5 shadow-xl space-y-4">
                <div class="flex items-center gap-2.5 border-b border-slate-100 pb-3">
                    <span class="material-icons-round text-blue-600 text-2xl">fact_check</span>
                    <h3 class="font-bold text-lg text-slate-900">Konfirmasi Submit Work Session</h3>
                </div>

                <div class="bg-slate-50 rounded-xl p-3.5 text-xs sm:text-sm space-y-1.5 border border-slate-200">
                    <div class="flex justify-between"><span class="text-slate-500">Operator:</span><strong x-text="session?.operator_name"></strong></div>
                    <div class="flex justify-between"><span class="text-slate-500">Process:</span><strong x-text="session?.process_name"></strong></div>
                    <div class="flex justify-between"><span class="text-slate-500">Tanggal Produksi:</span><strong x-text="session?.production_date"></strong></div>
                    <div class="flex justify-between"><span class="text-slate-500">Total Interval:</span><strong x-text="(session?.intervals_count ?? 0) + ' interval (' + (session?.total_work_hours ?? 0) + ' jam)'"></strong></div>
                    <div class="flex justify-between"><span class="text-slate-500">Total Kitir:</span><strong x-text="(session?.items_count ?? 0) + ' kitir'"></strong></div>
                    <div class="flex justify-between"><span class="text-slate-500">Total Actual OK:</span><strong class="text-blue-700" x-text="computedTotalOk + ' PCS'"></strong></div>
                    <div class="flex justify-between"><span class="text-slate-500">Total Reject:</span><strong class="text-red-600" x-text="computedTotalReject + ' PCS'"></strong></div>
                </div>

                <p class="text-xs text-slate-500">Setelah disubmit, draft menjadi read-only dan data masuk ke perhitungan KPI Netto.</p>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showSubmitModal = false" :disabled="submitting"
                        class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-semibold">Batal</button>
                    <button type="button" @click="confirmSubmit()" :disabled="submitting"
                        class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white text-sm font-bold">
                        <span x-text="submitting ? 'Menyimpan...' : 'Konfirmasi Submit'"></span>
                    </button>
                </div>
            </div>
        </div>

        {{-- Camera QR / Barcode Scanner Modal --}}
        <div x-show="scannerOpen" x-cloak style="display: none;"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/85 p-3 sm:p-4">
            <div class="w-full max-w-md max-h-[90dvh] overflow-y-auto bg-slate-900 text-white rounded-3xl shadow-2xl border border-slate-800 flex flex-col">
                <div class="p-3.5 sm:p-4 border-b border-slate-800 flex items-center justify-between shrink-0">
                    <div class="flex items-center gap-2">
                        <span class="material-icons-round text-blue-400">qr_code_scanner</span>
                        <h3 class="font-bold text-sm sm:text-base">Kamera Scan Kitir</h3>
                    </div>
                    <button type="button" @click="stopScanner()"
                        class="px-3 py-1.5 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-bold flex items-center gap-1 min-h-[40px]">
                        <span class="material-icons-round text-base">close</span>
                        <span>Tutup Kamera</span>
                    </button>
                </div>

                <div class="relative bg-black min-h-[220px] sm:min-h-[280px] max-h-[55dvh] flex items-center justify-center overflow-hidden">
                    <video id="ws-scanner-video" autoplay playsinline muted class="w-full h-full object-cover"></video>

                    <div x-show="!cameraError" class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none">
                        <div class="w-56 h-36 border-2 border-blue-400/80 rounded-2xl shadow-[0_0_0_9999px_rgba(0,0,0,0.4)]"></div>
                    </div>

                    <div x-show="cameraError" x-cloak class="absolute inset-0 bg-slate-900/95 flex flex-col items-center justify-center p-5 text-center space-y-3">
                        <span class="material-icons-round text-4xl text-red-400">videocam_off</span>
                        <p class="text-sm font-bold text-red-300">Kamera Gagal Diaktifkan</p>
                        <p class="text-xs text-slate-300" x-text="cameraErrorMessage"></p>
                    </div>
                </div>

                <div class="p-3.5 sm:p-4 space-y-2.5 text-xs">
                    <p class="text-slate-300 font-medium" x-text="scannerStatusText"></p>
                    <div x-show="scannerFeedback" x-cloak
                        class="p-2.5 rounded-xl border font-semibold"
                        :class="{
                            'bg-emerald-950/80 border-emerald-700 text-emerald-300': scannerFeedbackType === 'success',
                            'bg-amber-950/80 border-amber-700 text-amber-300': scannerFeedbackType === 'warning',
                            'bg-red-950/80 border-red-700 text-red-300': scannerFeedbackType === 'error',
                        }"
                        x-text="scannerFeedback"></div>
                    <div class="flex items-center justify-between pt-1">
                        <span class="text-slate-400" x-text="'Total di Cart: ' + (session?.items_count ?? 0) + ' kitir'"></span>
                        <button type="button" @click="stopScanner()"
                            class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-white font-bold text-xs">
                            Tutup Kamera
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Camera Scan Confirmation Modal --}}
        <div x-show="showScanConfirmModal" x-cloak style="display: none;"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/55 p-4">
            <div class="bg-white rounded-2xl max-w-sm w-full p-5 shadow-xl space-y-4">
                <div class="flex items-center gap-2.5 border-b border-slate-100 pb-3">
                    <span class="material-icons-round text-blue-600 text-2xl">qr_code_2</span>
                    <h3 class="font-bold text-base sm:text-lg text-slate-900">Konfirmasi Kitir</h3>
                </div>

                <p class="text-sm text-slate-700 font-medium break-words"
                    x-text="'Kitir ' + pendingScannedCode + ' ditemukan. Tambahkan ke keranjang?'"></p>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="cancelScannedKitir()" :disabled="scanningKitir"
                        class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 disabled:opacity-50 text-slate-700 text-sm font-semibold">
                        Tidak
                    </button>
                    <button type="button" @click="confirmScannedKitir()" :disabled="scanningKitir"
                        class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white text-sm font-bold">
                        <span x-text="scanningKitir ? 'Menambahkan...' : 'Ya, Tambahkan'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
function workSessionApp(config) {
    return {
        defaultDate: config.defaultDate,
        activeDepartment: config.activeDepartment,
        csrfToken: config.csrfToken,
        urls: config.urls,

        header: {
            production_date: config.defaultDate,
            operator_code: '',
            process_id: '',
        },
        lookups: {
            operators: [],
            processes: [],
        },
        isDateLocked: false,

        session: null,
        drafts: [],
        draftMeta: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
        showDrafts: false,
        loadingDrafts: false,
        draftsLoadFailed: false,
        draftLoadSeq: 0,
        sessionSwitchSeq: 0,
        savingDraft: false,
        sessionMutations: [],

        startingSession: false,
        busyInterval: false,
        newInterval: { time_start: '', time_end: '' },
        editingIntervalId: null,
        editIntervalForm: { time_start: '', time_end: '' },

        scanInput: '',
        scanningKitir: false,
        scannerOpen: false,
        scannerStream: null,
        scannerRafId: null,
        scannerCooldownUntil: 0,
        cameraError: false,
        cameraErrorMessage: '',
        scannerStatusText: '',
        scannerFeedback: '',
        scannerFeedbackType: 'success',
        showScanConfirmModal: false,
        pendingScannedCode: '',
        lifecycleBound: false,

        itemTimers: {},
        itemQueues: {},
        failedItems: {},
        itemErrors: {},
        overrideRequiredIds: {},

        saveState: 'idle',
        alertMessage: '',
        alertType: 'info',

        showSubmitModal: false,
        submitting: false,
        pendingSubmitKey: null,

        get saveLabel() {
            if (this.saveState === 'saving') return 'Menyimpan...';
            if (this.saveState === 'saved') return 'Tersimpan';
            if (this.saveState === 'error') return 'Gagal menyimpan';
            return 'Siap';
        },
        get isReadOnlySession() {
            return Boolean(this.session && this.session.status !== 'DRAFT');
        },
        get canEditSession() {
            return Boolean(this.session && this.session.status === 'DRAFT' && !this.isDateLocked);
        },
        get computedTotalOk() {
            if (!this.session) return 0;
            if (this.session.status === 'SUBMITTED') return this.session.total_ok_qty ?? 0;
            return (this.session.items || []).reduce((acc, i) => acc + Math.max(0, Number(i.actual_ok_qty) || 0), 0);
        },
        get computedTotalReject() {
            if (!this.session) return 0;
            if (this.session.status === 'SUBMITTED') return this.session.total_reject_qty ?? 0;
            return (this.session.items || []).reduce((acc, i) => acc + Math.max(0, Number(i.reject_qty) || 0), 0);
        },
        get canSubmitSession() {
            return this.canEditSession
                && (this.session?.intervals_count ?? 0) > 0
                && (this.session?.items_count ?? 0) > 0
                && Object.keys(this.failedItems).length === 0;
        },

        async init() {
            if (!this.lifecycleBound) {
                this.lifecycleBound = true;
                window.addEventListener('pagehide', () => this.stopScanner());
                window.addEventListener('beforeunload', () => this.stopScanner());
            }
            await Promise.all([this.loadLookups(), this.loadDrafts(1)]);
            const params = new URLSearchParams(window.location.search);
            const sessionId = params.get('session');
            if (sessionId) {
                await this.resumeDraftById(sessionId);
            }
        },

        setAlert(type, message) {
            this.alertType = type;
            this.alertMessage = message;
            if (message && (type === 'error' || type === 'warning')) {
                this.$nextTick(() => {
                    this.$refs.alertBanner?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                });
            }
        },

        async apiFetch(url, options = {}) {
            let res;
            try {
                res = await fetch(url, {
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        ...(options.headers || {}),
                    },
                    ...options,
                });
            } catch (networkErr) {
                const err = new Error('Koneksi ke server gagal. Periksa jaringan dan coba lagi.');
                err.status = 0;
                throw err;
            }

            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                let msg = 'Terjadi kesalahan pada server. Silakan hubungi administrator.';
                if (res.status >= 500) {
                    msg = 'Terjadi kesalahan pada server. Silakan hubungi administrator.';
                } else if (res.status === 401 || res.status === 419) {
                    msg = 'Sesi login berakhir atau token keamanan kedaluwarsa. Silakan muat ulang halaman.';
                } else if (res.status === 403) {
                    msg = data.message || 'Anda tidak memiliki hak akses untuk tindakan ini.';
                } else if (res.status === 404) {
                    msg = data.message || 'Data work session tidak ditemukan.';
                } else {
                    msg = data.message || 'Permintaan tidak valid.';
                    if (data.errors) {
                        const firstKey = Object.keys(data.errors)[0];
                        if (firstKey && Array.isArray(data.errors[firstKey]) && data.errors[firstKey].length) {
                            msg = data.errors[firstKey][0];
                        }
                    }
                }
                const err = new Error(msg);
                err.status = res.status;
                err.data = data;
                throw err;
            }
            return data;
        },

        async loadLookups() {
            try {
                const date = this.header.production_date || this.defaultDate;
                const data = await this.apiFetch(`${this.urls.lookups}?production_date=${encodeURIComponent(date)}`);
                this.lookups.operators = data.operators || [];
                this.lookups.processes = data.processes || [];
                this.isDateLocked = Boolean(data.is_date_locked);
                this.activeDepartment = data.department_code || this.activeDepartment;
            } catch (e) {
                this.setAlert('error', e.message);
            }
        },

        async loadDrafts(page = 1, { throwOnError = false } = {}) {
            const seq = ++this.draftLoadSeq;
            this.loadingDrafts = true;
            this.draftsLoadFailed = false;
            try {
                const data = await this.apiFetch(`${this.urls.list}?status=DRAFT&per_page=10&page=${page}`);
                if (seq !== this.draftLoadSeq) return;
                const seen = new Set();
                this.drafts = (data.data || []).filter(d => {
                    if (!d || seen.has(d.id)) return false;
                    seen.add(d.id);
                    return true;
                });
                this.draftMeta = data.meta || this.draftMeta;
            } catch (e) {
                if (seq !== this.draftLoadSeq) return;
                this.drafts = [];
                this.draftsLoadFailed = true;
                this.setAlert('error', e.message);
                if (throwOnError) throw e;
            } finally {
                if (seq === this.draftLoadSeq) {
                    this.loadingDrafts = false;
                }
            }
        },

        async startOrResumeSession() {
            const switchSeq = ++this.sessionSwitchSeq;
            this.startingSession = true;
            this.alertMessage = '';
            try {
                const data = await this.apiFetch(this.urls.store, {
                    method: 'POST',
                    body: JSON.stringify({
                        production_date: this.header.production_date,
                        operator_code: this.header.operator_code,
                        process_id: Number(this.header.process_id),
                    }),
                });
                if (switchSeq !== this.sessionSwitchSeq) return;
                this.applySession(data.session);
                this.saveState = 'saved';
                this.setAlert('info', data.resumed ? 'Melanjutkan draft Work Session yang sudah ada.' : 'Draft Work Session baru dibuat.');
                await this.loadDrafts(1);
                if (switchSeq === this.sessionSwitchSeq) {
                    this.$nextTick(() => this.$refs.scannerInput?.focus());
                }
            } catch (e) {
                if (switchSeq === this.sessionSwitchSeq) {
                    this.setAlert('error', e.message);
                }
            } finally {
                if (switchSeq === this.sessionSwitchSeq) {
                    this.startingSession = false;
                }
            }
        },

        async resumeDraftById(id) {
            const switchSeq = ++this.sessionSwitchSeq;
            this.alertMessage = '';
            try {
                const data = await this.apiFetch(`${this.urls.base}/${id}`);
                if (switchSeq !== this.sessionSwitchSeq) return;
                this.applySession(data.session);
                this.header.production_date = data.session.production_date;
                await this.loadLookups();
                if (switchSeq !== this.sessionSwitchSeq) return;
                this.header.operator_code = data.session.operator_code.toLowerCase();
                this.header.process_id = data.session.process_target_id ? String(data.session.process_target_id) : '';
                this.saveState = 'saved';
                this.showDrafts = false;
                this.$nextTick(() => this.$refs.scannerInput?.focus());
            } catch (e) {
                if (switchSeq === this.sessionSwitchSeq) {
                    this.setAlert('error', e.message);
                }
            }
        },

        flushPendingTimersForSession(targetSessionId) {
            if (!targetSessionId) return;
            for (const key of Object.keys(this.itemTimers)) {
                const entry = this.itemTimers[key];
                if (entry && entry.sessionId === targetSessionId) {
                    clearTimeout(entry.timerId);
                    delete this.itemTimers[key];
                    this.persistItem(entry.item, targetSessionId);
                }
            }
        },

        trackSessionMutation(targetSessionId, promise) {
            const tracked = {
                sessionId: targetSessionId,
                promise: Promise.resolve(promise).catch(() => {}),
            };
            this.sessionMutations.push(tracked);
            tracked.promise.finally(() => {
                this.sessionMutations = this.sessionMutations.filter(m => m !== tracked);
            });
            return promise;
        },

        applySession(sess) {
            const oldSessionId = this.session?.id ?? null;
            if (oldSessionId && oldSessionId !== (sess?.id ?? null)) {
                this.flushPendingTimersForSession(oldSessionId);
            }
            this.session = sess;
            this.editingIntervalId = null;
            this.itemErrors = {};
            this.failedItems = {};
            this.overrideRequiredIds = {};
            const url = new URL(window.location.href);
            if (sess && sess.id) {
                url.searchParams.set('session', String(sess.id));
            } else {
                url.searchParams.delete('session');
            }
            window.history.replaceState({}, '', url.toString());
        },

        resetToNewSession() {
            this.applySession(null);
            this.saveState = 'idle';
            this.alertMessage = '';
        },

        async addInterval() {
            if (!this.session) return;
            const targetSessionId = this.session.id;
            this.busyInterval = true;
            this.saveState = 'saving';
            this.alertMessage = '';
            const req = (async () => {
                try {
                    const data = await this.apiFetch(`${this.urls.base}/${targetSessionId}/intervals`, {
                        method: 'POST',
                        body: JSON.stringify(this.newInterval),
                    });
                    if (!this.session || this.session.id !== targetSessionId) return;
                    this.session = data.session;
                    this.newInterval = { time_start: '', time_end: '' };
                    this.saveState = 'saved';
                    await this.loadDrafts(1);
                } catch (e) {
                    if (this.session && this.session.id === targetSessionId) {
                        this.saveState = 'error';
                        this.setAlert('error', e.message);
                    }
                } finally {
                    this.busyInterval = false;
                }
            })();
            return this.trackSessionMutation(targetSessionId, req);
        },

        startEditInterval(iv) {
            this.editingIntervalId = iv.id;
            this.editIntervalForm = { time_start: iv.time_start, time_end: iv.time_end };
        },

        async saveEditInterval(intervalId) {
            if (!this.session) return;
            const targetSessionId = this.session.id;
            this.saveState = 'saving';
            this.alertMessage = '';
            const req = (async () => {
                try {
                    const data = await this.apiFetch(`${this.urls.base}/${targetSessionId}/intervals/${intervalId}`, {
                        method: 'PUT',
                        body: JSON.stringify(this.editIntervalForm),
                    });
                    if (!this.session || this.session.id !== targetSessionId) return;
                    this.session = data.session;
                    this.editingIntervalId = null;
                    this.saveState = 'saved';
                    await this.loadDrafts(1);
                } catch (e) {
                    if (this.session && this.session.id === targetSessionId) {
                        this.saveState = 'error';
                        this.setAlert('error', e.message);
                    }
                }
            })();
            return this.trackSessionMutation(targetSessionId, req);
        },

        async deleteInterval(intervalId) {
            if (!this.session) return;
            const targetSessionId = this.session.id;
            this.saveState = 'saving';
            this.alertMessage = '';
            const req = (async () => {
                try {
                    const data = await this.apiFetch(`${this.urls.base}/${targetSessionId}/intervals/${intervalId}`, {
                        method: 'DELETE',
                    });
                    if (!this.session || this.session.id !== targetSessionId) return;
                    this.session = data.session;
                    this.saveState = 'saved';
                    await this.loadDrafts(1);
                } catch (e) {
                    if (this.session && this.session.id === targetSessionId) {
                        this.saveState = 'error';
                        this.setAlert('error', e.message);
                    }
                }
            })();
            return this.trackSessionMutation(targetSessionId, req);
        },

        async startScanner() {
            this.stopScanner();
            this.cameraError = false;
            this.cameraErrorMessage = '';
            this.scannerFeedback = '';
            this.showScanConfirmModal = false;
            this.pendingScannedCode = '';
            this.scannerOpen = true;
            this.scannerStatusText = 'Meminta izin & menghubungkan kamera belakang...';

            this.$nextTick(async () => {
                const video = document.getElementById('ws-scanner-video');
                if (!video) return;

                if (!window.BarcodeDetector) {
                    this.cameraError = true;
                    this.cameraErrorMessage = 'Browser ini tidak mendukung BarcodeDetector native. Gunakan Tambah Manual.';
                    this.setAlert('error', this.cameraErrorMessage);
                    return;
                }

                try {
                    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                        throw new Error('Browser tidak mendukung akses kamera web.');
                    }

                    this.scannerStream = await navigator.mediaDevices.getUserMedia({
                        video: {
                            facingMode: { ideal: 'environment' },
                            width: { ideal: 1280 },
                            height: { ideal: 720 },
                        },
                        audio: false,
                    });

                    video.srcObject = this.scannerStream;
                    await video.play();
                    this.scannerStatusText = 'Arahkan kamera ke QR / Barcode Kitir...';
                    this.startBarcodeDetection(video);
                } catch (err) {
                    this.cameraError = true;
                    if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
                        this.cameraErrorMessage = 'Izin kamera ditolak. Berikan izin kamera di browser atau gunakan Tambah Manual.';
                    } else {
                        this.cameraErrorMessage = err.message || 'Kamera tidak dapat dimulai.';
                    }
                    this.setAlert('error', this.cameraErrorMessage);
                }
            });
        },

        startBarcodeDetection(video) {
            const detector = new window.BarcodeDetector({
                formats: ['qr_code', 'code_128', 'code_39', 'ean_13'],
            });

            const detectFrame = async () => {
                if (!this.scannerOpen) return;

                if (!this.scanningKitir && Date.now() >= this.scannerCooldownUntil && video.readyState === video.HAVE_ENOUGH_DATA) {
                    try {
                        const barcodes = await detector.detect(video);
                        if (barcodes.length > 0) {
                            const rawCode = (barcodes[0].rawValue || '').trim();
                            if (rawCode !== '') {
                                this.scannerCooldownUntil = Date.now() + 1500;
                                this.stopScanner();
                                this.pendingScannedCode = rawCode;
                                this.showScanConfirmModal = true;
                                return;
                            }
                        }
                    } catch (e) {}
                }

                if (this.scannerOpen) {
                    this.scannerRafId = requestAnimationFrame(detectFrame);
                }
            };

            this.scannerRafId = requestAnimationFrame(detectFrame);
        },

        stopScanner() {
            if (this.scannerRafId !== null) {
                cancelAnimationFrame(this.scannerRafId);
                this.scannerRafId = null;
            }
            if (this.scannerStream) {
                this.scannerStream.getTracks().forEach(track => track.stop());
                this.scannerStream = null;
            }
            const video = document.getElementById('ws-scanner-video');
            if (video) {
                video.srcObject = null;
            }
            this.scannerOpen = false;
        },

        async confirmScannedKitir() {
            const code = (this.pendingScannedCode || '').trim();
            if (!code || this.scanningKitir) return;
            await this.addKitirByCode(code, { fromCamera: true });
            this.showScanConfirmModal = false;
            this.pendingScannedCode = '';
        },

        cancelScannedKitir() {
            this.showScanConfirmModal = false;
            this.pendingScannedCode = '';
        },

        async addManualKitir() {
            await this.addKitirByCode(this.scanInput, { fromCamera: false });
        },

        async addKitirByCode(rawCode, { fromCamera = false } = {}) {
            const code = (rawCode || '').trim();
            if (!this.session || !code || this.scanningKitir) return;
            const targetSessionId = this.session.id;
            this.scanningKitir = true;
            this.saveState = 'saving';
            this.alertMessage = '';
            const req = (async () => {
                try {
                    const data = await this.apiFetch(`${this.urls.base}/${targetSessionId}/items`, {
                        method: 'POST',
                        body: JSON.stringify({ traveler_number: code }),
                    });
                    if (!this.session || this.session.id !== targetSessionId) return;
                    this.session = data.session;
                    if (data.requires_override && data.item?.id) {
                        this.overrideRequiredIds[data.item.id] = true;
                    }
                    if (!fromCamera) {
                        this.scanInput = '';
                    }
                    this.saveState = 'saved';
                    if (data.duplicate) {
                        const msg = `Kitir ${code.toUpperCase()} sudah ada di cart (tidak diduplikasi).`;
                        this.setAlert('warning', msg);
                        this.scannerFeedbackType = 'warning';
                        this.scannerFeedback = msg;
                    } else {
                        const msg = `Kitir ${data.item.traveler_number} ditambahkan ke cart.`;
                        this.setAlert('success', msg);
                        this.scannerFeedbackType = 'success';
                        this.scannerFeedback = msg;
                    }
                    await this.loadDrafts(1);
                } catch (e) {
                    if (this.session && this.session.id === targetSessionId) {
                        this.saveState = 'error';
                        this.setAlert('error', e.message);
                        this.scannerFeedbackType = 'error';
                        this.scannerFeedback = e.message;
                    }
                } finally {
                    this.scanningKitir = false;
                    if (!fromCamera && this.session && this.session.id === targetSessionId) {
                        this.$nextTick(() => this.$refs.scannerInput?.focus());
                    }
                }
            })();
            return this.trackSessionMutation(targetSessionId, req);
        },

        needsOverride(item) {
            return Boolean(this.overrideRequiredIds[item.id] || Number(item.actual_ok_qty) > Number(item.reference_qty));
        },

        queueItemSave(item) {
            if (!this.canEditSession || !this.session) return;
            const targetSessionId = this.session.id;
            const timerKey = `${targetSessionId}:${item.id}`;
            if (this.itemTimers[timerKey]) {
                clearTimeout(this.itemTimers[timerKey].timerId);
                delete this.itemTimers[timerKey];
            }
            if (Number(item.actual_ok_qty) < 0 || Number(item.reject_qty) < 0) {
                this.itemErrors[item.id] = 'Nilai tidak boleh negatif.';
                this.failedItems[item.id] = item;
                this.saveState = 'error';
                return;
            }
            delete this.itemErrors[item.id];
            this.saveState = 'saving';
            this.itemTimers[timerKey] = {
                sessionId: targetSessionId,
                item,
                timerId: setTimeout(() => {
                    delete this.itemTimers[timerKey];
                    this.persistItem(item, targetSessionId);
                }, 500),
            };
        },

        async persistItem(item, explicitSessionId = null) {
            const targetSessionId = explicitSessionId || this.session?.id;
            if (!targetSessionId) return;
            const queueKey = `${targetSessionId}:${item.id}`;
            const prev = this.itemQueues[queueKey] || Promise.resolve();
            const run = prev.then(async () => {
                const isCurrent = () => Boolean(this.session && this.session.id === targetSessionId);
                if (isCurrent()) {
                    this.saveState = 'saving';
                }
                try {
                    const data = await this.apiFetch(`${this.urls.base}/${targetSessionId}/items/${item.id}`, {
                        method: 'PATCH',
                        body: JSON.stringify({
                            actual_ok_qty: Number(item.actual_ok_qty) || 0,
                            reject_qty: Number(item.reject_qty) || 0,
                            reject_reason: item.reject_reason || null,
                            override_reason: item.override_reason || null,
                        }),
                    });
                    if (isCurrent()) {
                        delete this.failedItems[item.id];
                        delete this.itemErrors[item.id];
                        this.session.total_ok_qty = data.session.total_ok_qty;
                        this.session.total_reject_qty = data.session.total_reject_qty;
                        this.saveState = Object.keys(this.failedItems).length ? 'error' : 'saved';
                        if (Object.keys(this.failedItems).length === 0) {
                            await this.loadDrafts(1);
                        }
                    } else {
                        await this.loadDrafts(1);
                    }
                } catch (e) {
                    if (isCurrent()) {
                        this.failedItems[item.id] = item;
                        this.itemErrors[item.id] = e.message;
                        if (e.data?.errors?.override_reason) {
                            this.overrideRequiredIds[item.id] = true;
                        }
                        this.saveState = 'error';
                    }
                }
            });
            this.itemQueues[queueKey] = run;
            return run;
        },

        async retryFailedSaves() {
            if (!this.session) return;
            const targetSessionId = this.session.id;
            const items = Object.values(this.failedItems);
            for (const item of items) {
                await this.persistItem(item, targetSessionId);
            }
        },

        async saveToDraft() {
            if (!this.session || !this.canEditSession || this.savingDraft) return;
            const targetSessionId = this.session.id;
            const switchSeq = this.sessionSwitchSeq;
            this.savingDraft = true;
            this.saveState = 'saving';
            this.alertMessage = '';

            try {
                if (this.editingIntervalId !== null) {
                    await this.saveEditInterval(this.editingIntervalId);
                    if (!this.session || this.session.id !== targetSessionId || switchSeq !== this.sessionSwitchSeq) return;
                    if (this.editingIntervalId !== null) {
                        return;
                    }
                }

                const pendingMutations = this.sessionMutations
                    .filter(m => m.sessionId === targetSessionId)
                    .map(m => m.promise);
                if (pendingMutations.length > 0) {
                    await Promise.all(pendingMutations);
                }
                if (!this.session || this.session.id !== targetSessionId || switchSeq !== this.sessionSwitchSeq) return;

                this.flushPendingTimersForSession(targetSessionId);
                for (const item of Object.values(this.failedItems)) {
                    this.persistItem(item, targetSessionId);
                }

                const sessionQueues = Object.entries(this.itemQueues)
                    .filter(([key]) => key.startsWith(`${targetSessionId}:`))
                    .map(([, p]) => p);
                if (sessionQueues.length > 0) {
                    await Promise.all(sessionQueues);
                }
                if (!this.session || this.session.id !== targetSessionId || switchSeq !== this.sessionSwitchSeq) return;

                if (Object.keys(this.failedItems).length > 0 || Object.keys(this.itemErrors).length > 0) {
                    this.saveState = 'error';
                    this.setAlert('error', 'Sebagian perubahan item gagal disimpan. Periksa item yang ditandai lalu klik Retry atau Simpan ke Draft lagi.');
                    return;
                }

                const fresh = await this.apiFetch(`${this.urls.base}/${targetSessionId}`);
                if (!this.session || this.session.id !== targetSessionId || switchSeq !== this.sessionSwitchSeq) return;

                const hasNewTimers = Object.values(this.itemTimers).some(entry => entry && entry.sessionId === targetSessionId);
                if (!hasNewTimers && Object.keys(this.failedItems).length === 0) {
                    this.session = fresh.session;
                }

                await this.loadDrafts(1, { throwOnError: true });
                if (!this.session || this.session.id !== targetSessionId || switchSeq !== this.sessionSwitchSeq) return;

                this.saveState = 'saved';
                this.setAlert('success', 'Draft berhasil disimpan.');
            } catch (e) {
                if (this.session && this.session.id === targetSessionId && switchSeq === this.sessionSwitchSeq) {
                    this.saveState = 'error';
                    this.setAlert('error', e.message || 'Gagal menyimpan draft. Silakan coba lagi.');
                }
            } finally {
                this.savingDraft = false;
            }
        },

        async deleteItem(itemId) {
            if (!this.session) return;
            const targetSessionId = this.session.id;
            const timerKey = `${targetSessionId}:${itemId}`;
            if (this.itemTimers[timerKey]) {
                clearTimeout(this.itemTimers[timerKey].timerId);
                delete this.itemTimers[timerKey];
            }
            this.saveState = 'saving';
            this.alertMessage = '';
            const req = (async () => {
                try {
                    const data = await this.apiFetch(`${this.urls.base}/${targetSessionId}/items/${itemId}`, {
                        method: 'DELETE',
                    });
                    if (!this.session || this.session.id !== targetSessionId) return;
                    delete this.failedItems[itemId];
                    delete this.itemErrors[itemId];
                    this.session = data.session;
                    this.saveState = 'saved';
                    await this.loadDrafts(1);
                } catch (e) {
                    if (this.session && this.session.id === targetSessionId) {
                        this.saveState = 'error';
                        this.setAlert('error', e.message);
                    }
                }
            })();
            return this.trackSessionMutation(targetSessionId, req);
        },

        openSubmitModal() {
            this.pendingSubmitKey = (window.crypto && crypto.randomUUID)
                ? crypto.randomUUID()
                : 'ws-' + Date.now() + '-' + Math.random().toString(16).slice(2);
            this.showSubmitModal = true;
        },

        async confirmSubmit() {
            if (!this.session || this.submitting) return;
            this.submitting = true;
            this.alertMessage = '';
            try {
                const data = await this.apiFetch(`${this.urls.base}/${this.session.id}/submit`, {
                    method: 'POST',
                    body: JSON.stringify({ idempotency_key: this.pendingSubmitKey }),
                });
                this.session = data.session;
                this.showSubmitModal = false;
                this.saveState = 'saved';
                this.setAlert('success', data.message || 'Work session berhasil disubmit.');
                this.loadDrafts(1);
            } catch (e) {
                this.showSubmitModal = false;
                this.setAlert('error', e.message);
            } finally {
                this.submitting = false;
            }
        },

        formatDateTime(iso) {
            if (!iso) return '-';
            try {
                return new Date(iso).toLocaleString('id-ID', {
                    day: '2-digit', month: '2-digit', year: 'numeric',
                    hour: '2-digit', minute: '2-digit',
                });
            } catch {
                return iso;
            }
        },
    };
}
</script>
@endpush
