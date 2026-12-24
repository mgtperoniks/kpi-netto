@extends('layouts.app')

@section('title', 'Input Hasil Produksi & Claim Kitir')

@section('content')
    <div x-data="productionForm()" class="w-full max-w-4xl mx-auto px-1 sm:px-4 pb-36 md:pb-12 scroll-pb-36 overflow-x-hidden">

        {{-- Header --}}
        <div class="mb-4 sm:mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-xl sm:text-2xl font-bold text-gray-800 truncate">Produksi Netto</h1>
                <p class="text-xs sm:text-sm text-slate-500">Departemen Netto • Claim Kitir & KPI Tracking</p>
            </div>
            <button type="button" @click="activeMode = 'claim'; startScanner()"
                class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-3 bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white font-bold text-sm rounded-xl shadow-md shadow-emerald-500/20 transition-all min-h-[48px]">
                <span class="material-icons-round text-xl">qr_code_scanner</span>
                <span>Scan QR Kitir</span>
            </button>
        </div>

        {{-- Mode Switcher (Claim Kitir vs Form Produksi Legacy) --}}
        <div class="grid grid-cols-2 gap-2 bg-slate-100 p-1.5 rounded-2xl mb-5">
            <button type="button" @click="activeMode = 'claim'"
                :class="activeMode === 'claim' ? 'bg-white text-emerald-700 shadow-sm' : 'text-slate-600 hover:text-slate-800'"
                class="py-2.5 px-3 rounded-xl text-xs sm:text-sm font-bold flex items-center justify-center gap-1.5 transition-all min-h-[44px]">
                <span class="material-icons-round text-base">qr_code_2</span>
                <span>Claim Kitir</span>
            </button>
            <button type="button" @click="activeMode = 'legacy'"
                :class="activeMode === 'legacy' ? 'bg-white text-slate-800 shadow-sm' : 'text-slate-600 hover:text-slate-800'"
                class="py-2.5 px-3 rounded-xl text-xs sm:text-sm font-bold flex items-center justify-center gap-1.5 transition-all min-h-[44px]">
                <span class="material-icons-round text-base">edit_note</span>
                <span>Input Harian (Legacy)</span>
            </button>
        </div>

        {{-- ================================================================= --}}
        {{-- MODE 1: PRODUCTION CLAIM ENGINE (MOBILE-FIRST STEP-BY-STEP FLOW)  --}}
        {{-- ================================================================= --}}
        <div x-show="activeMode === 'claim'" class="space-y-4">

            {{-- STEP 1: SCAN QR / MANUAL TRAVELER NUMBER --}}
            <div class="bg-white p-4 sm:p-6 rounded-2xl shadow-sm border border-slate-100 space-y-4">
                <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-6 h-6 rounded-full bg-emerald-600 text-white text-xs font-bold flex items-center justify-center shrink-0">1</span>
                        <h2 class="font-bold text-base sm:text-lg text-slate-800 truncate">Scan / Cari Kitir</h2>
                    </div>
                    <span x-show="resolvedKitir" x-cloak class="text-xs font-mono font-bold px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200" x-text="resolvedKitir?.traveler_number"></span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                    <div class="sm:col-span-4">
                        <button type="button" @click="startScanner()"
                            class="w-full bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 active:scale-[0.98] text-white font-bold py-3 px-4 rounded-xl shadow-md shadow-emerald-500/20 flex items-center justify-center gap-2 transition-all min-h-[48px]">
                            <span class="material-icons-round text-xl">qr_code_scanner</span>
                            <span>Scan QR</span>
                        </button>
                    </div>

                    <div class="sm:col-span-6">
                        <label for="manual-traveler-input" class="sr-only">Input Manual Traveler Number</label>
                        <input id="manual-traveler-input" type="text" x-model="manualKtrInput"
                            @keydown.enter.prevent="resolveManualKtr()"
                            placeholder="Ketik Traveler Number (KTR-... / PFKTR-...)"
                            class="w-full bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 text-base sm:text-sm p-3 font-mono font-medium text-slate-700 min-h-[48px]">
                    </div>

                    <div class="sm:col-span-2">
                        <button type="button" @click="resolveManualKtr()" :disabled="isResolvingKtr"
                            class="w-full bg-slate-800 hover:bg-slate-900 disabled:opacity-50 text-white font-bold py-3 px-4 rounded-xl flex items-center justify-center gap-1.5 transition-colors min-h-[48px]">
                            <span class="material-icons-round text-lg">search</span>
                            <span>Cek</span>
                        </button>
                    </div>
                </div>

                {{-- Error / Inactive Banner --}}
                <div x-show="kitirError" x-cloak style="display: none;"
                    class="p-3.5 rounded-xl border text-xs sm:text-sm flex items-start gap-2.5"
                    :class="kitirErrorCode === 'INACTIVE' ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-red-50 border-red-200 text-red-700'">
                    <span class="material-icons-round text-xl shrink-0"
                        x-text="kitirErrorCode === 'INACTIVE' ? 'block' : 'error_outline'"></span>
                    <div class="space-y-1 flex-1 min-w-0">
                        <p class="font-bold" x-text="kitirErrorCode === 'INACTIVE' ? 'Kitir Tidak Aktif' : 'Kitir Tidak Valid'"></p>
                        <p class="break-words" x-text="kitirError"></p>
                        <template x-if="inactiveKitirData">
                            <div class="mt-2 text-xs bg-white/80 rounded-lg p-2.5 border border-amber-200 grid grid-cols-2 gap-2">
                                <div><span class="text-slate-500">Traveler:</span> <strong class="font-mono" x-text="inactiveKitirData.traveler_number"></strong></div>
                                <div><span class="text-slate-500">Status:</span> <span class="px-1.5 py-0.5 rounded bg-red-100 text-red-700 font-bold uppercase" x-text="inactiveKitirData.status"></span></div>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- STEP 2: RINGKASAN KITIR TERVERIFIKASI --}}
                <div x-show="resolvedKitir" x-cloak style="display: none;"
                    class="bg-emerald-50/60 border border-emerald-200 rounded-2xl p-4 space-y-3">
                    <div class="flex items-center justify-between gap-2 border-b border-emerald-200/70 pb-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="material-icons-round text-emerald-600 shrink-0">verified</span>
                            <span class="font-bold text-sm text-slate-800 truncate" x-text="resolvedKitir?.item_name || resolvedKitir?.item_code || 'Kitir Aktif'"></span>
                        </div>
                        <button type="button" @click="clearResolvedKitir()"
                            class="text-xs font-semibold text-slate-500 hover:text-slate-800 px-2 py-1 rounded-lg bg-white border border-slate-200 shrink-0">
                            Ganti Kitir
                        </button>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-xs">
                        <div class="bg-white/80 p-2 rounded-xl border border-emerald-100">
                            <span class="text-[10px] text-slate-400 uppercase font-bold block">Traveler</span>
                            <span class="font-bold font-mono text-slate-800 break-all" x-text="resolvedKitir?.traveler_number"></span>
                        </div>
                        <div class="bg-white/80 p-2 rounded-xl border border-emerald-100">
                            <span class="text-[10px] text-slate-400 uppercase font-bold block">Heat Number</span>
                            <span class="font-bold font-mono text-slate-800" x-text="resolvedKitir?.heat_number || '-'"></span>
                        </div>
                        <div class="bg-white/80 p-2 rounded-xl border border-emerald-100">
                            <span class="text-[10px] text-slate-400 uppercase font-bold block">Kode Produksi</span>
                            <span class="font-bold text-slate-800" x-text="resolvedKitir?.kode_produksi || '-'"></span>
                        </div>
                        <div class="bg-white/80 p-2 rounded-xl border border-emerald-100">
                            <span class="text-[10px] text-slate-400 uppercase font-bold block">Qty Cor (Ref)</span>
                            <span class="font-black text-emerald-700 text-sm" x-text="(resolvedKitir?.cor_qty ?? 0) + ' PCS'"></span>
                        </div>
                        <div class="bg-white/80 p-2 rounded-xl border border-emerald-100">
                            <span class="text-[10px] text-slate-400 uppercase font-bold block">Kode Item</span>
                            <span class="font-semibold font-mono text-slate-700" x-text="resolvedKitir?.item_code || '-'"></span>
                        </div>
                        <div class="bg-white/80 p-2 rounded-xl border border-emerald-100">
                            <span class="text-[10px] text-slate-400 uppercase font-bold block">Size</span>
                            <span class="font-semibold text-slate-700" x-text="resolvedKitir?.size || '-'"></span>
                        </div>
                        <div class="col-span-2 bg-white/80 p-2 rounded-xl border border-emerald-100">
                            <span class="text-[10px] text-slate-400 uppercase font-bold block">Customer</span>
                            <span class="font-semibold text-slate-700 truncate block" x-text="resolvedKitir?.customer || '-'"></span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- STEP 3–8: FORM INPUT CLAIM (Tampil Setelah Kitir Valid) --}}
            <div x-show="resolvedKitir" x-cloak style="display: none;"
                class="bg-white p-4 sm:p-6 rounded-2xl shadow-sm border border-slate-100 space-y-5">

                <div class="flex items-center gap-2 border-b border-slate-100 pb-3">
                    <span class="w-6 h-6 rounded-full bg-emerald-600 text-white text-xs font-bold flex items-center justify-center shrink-0">2</span>
                    <h2 class="font-bold text-base sm:text-lg text-slate-800">Catat Pekerjaan & Hasil Claim</h2>
                </div>

                {{-- Tanggal Produksi --}}
                <div class="space-y-1.5">
                    <label for="claim-date" class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block">Tanggal Pekerjaan</label>
                    <input id="claim-date" type="date" x-model="claimForm.production_date"
                        class="w-full bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 text-sm p-3 font-semibold text-slate-700 min-h-[48px]">
                </div>

                {{-- Pilih Proses Netto --}}
                <div class="space-y-2">
                    <label for="claim-process" class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block">Proses Netto</label>
                    <select id="claim-process" x-model="claimForm.process_id" @change="onClaimProcessChange($event)"
                        class="w-full bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 text-base sm:text-sm p-3 font-semibold text-slate-700 min-h-[48px]">
                        <option value="">-- Pilih Proses Netto --</option>
                        @foreach($processTargets as $pt)
                            <option value="{{ $pt->id }}" data-name="{{ $pt->process_name }}">
                                {{ $pt->process_name }}
                            </option>
                        @endforeach
                    </select>

                    {{-- Info Kumulatif Per Proses --}}
                    <div x-show="claimForm.process_name" x-cloak
                        class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs flex flex-wrap items-center justify-between gap-2">
                        <span class="text-slate-600">
                            Sudah diklaim (<strong x-text="claimForm.process_name"></strong>):
                            <strong class="text-slate-800" x-text="currentProcessClaimedOk + ' PCS'"></strong>
                        </span>
                        <span class="font-bold"
                            :class="projectedCumulativeOk > (resolvedKitir?.cor_qty ?? 0) ? 'text-amber-600' : 'text-emerald-700'"
                            x-text="'Proyeksi Total: ' + projectedCumulativeOk + ' / ' + (resolvedKitir?.cor_qty ?? 0) + ' PCS'">
                        </span>
                    </div>
                </div>

                {{-- Pilih Operator (One-Tap Chips + Autocomplete Fallback) --}}
                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <label class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Operator</label>
                        <span x-show="claimForm.operator_name" class="text-xs font-bold text-emerald-700 flex items-center gap-1">
                            <span class="material-icons-round text-sm">check_circle</span>
                            <span x-text="claimForm.operator_name"></span>
                        </span>
                    </div>

                    @if(isset($nettoOperators) && $nettoOperators->isNotEmpty())
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            @foreach($nettoOperators->take(12) as $op)
                                <button type="button"
                                    @click="selectClaimOperator('{{ $op->code }}', '{{ addslashes($op->name) }}')"
                                    :class="claimForm.operator_code === '{{ $op->code }}' ? 'bg-emerald-600 text-white border-emerald-600 shadow-sm' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-emerald-50'"
                                    class="py-2.5 px-3 rounded-xl border text-xs font-bold text-left truncate transition-all min-h-[44px]">
                                    {{ $op->name }}
                                </button>
                            @endforeach
                        </div>
                    @endif

                    <div class="relative" @click.outside="showClaimOpSuggestions = false">
                        <input type="text" x-model="claimOpSearch" @input.debounce.300ms="searchClaimOperators"
                            placeholder="Atau cari nama/kode operator..."
                            class="w-full bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 text-sm p-3 pl-10 font-medium text-slate-700 min-h-[46px]">
                        <span class="material-icons-round absolute left-3 top-3 text-slate-400 text-lg">person_search</span>

                        <div x-show="showClaimOpSuggestions && claimOpList.length > 0" x-cloak
                            class="absolute z-20 w-full bg-white border border-slate-200 rounded-xl shadow-lg mt-1 max-h-52 overflow-y-auto">
                            <template x-for="op in claimOpList" :key="op.code">
                                <div @click="selectClaimOperator(op.code, op.name); showClaimOpSuggestions = false"
                                    class="p-3 hover:bg-emerald-50 cursor-pointer border-b border-slate-50 last:border-none">
                                    <p class="text-sm font-bold text-slate-700" x-text="op.name"></p>
                                    <p class="text-xs text-slate-400" x-text="op.code"></p>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                {{-- Waktu Mulai & Selesai --}}
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1.5">
                        <label for="claim-time-start" class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block">Jam Mulai</label>
                        <input id="claim-time-start" type="time" x-model="claimForm.time_start"
                            class="w-full bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 text-sm p-3 font-bold text-slate-700 min-h-[48px]">
                    </div>
                    <div class="space-y-1.5">
                        <label for="claim-time-end" class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block">Jam Selesai</label>
                        <input id="claim-time-end" type="time" x-model="claimForm.time_end"
                            class="w-full bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 text-sm p-3 font-bold text-slate-700 min-h-[48px]">
                    </div>
                </div>

                {{-- Hasil OK & Reject (Numeric Keyboard) --}}
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1.5">
                        <label for="claim-ok-qty" class="text-[11px] font-bold text-emerald-700 uppercase tracking-wider block">Hasil OK (PCS)</label>
                        <input id="claim-ok-qty" type="number" inputmode="numeric" min="0" x-model="claimForm.actual_ok_qty"
                            placeholder="0"
                            class="w-full bg-emerald-50/40 border-2 border-emerald-400 rounded-xl focus:ring-4 focus:ring-emerald-100 focus:border-emerald-600 text-center font-black text-emerald-700 text-xl p-3 min-h-[52px]">
                    </div>
                    <div class="space-y-1.5">
                        <label for="claim-reject-qty" class="text-[11px] font-bold text-rose-600 uppercase tracking-wider block">Reject (PCS)</label>
                        <input id="claim-reject-qty" type="number" inputmode="numeric" min="0" x-model="claimForm.reject_qty"
                            placeholder="0"
                            class="w-full bg-rose-50/40 border border-rose-200 rounded-xl focus:ring-2 focus:ring-rose-400 focus:border-rose-500 text-center font-bold text-rose-700 text-xl p-3 min-h-[52px]">
                    </div>
                </div>

                {{-- Keterangan Reject (Muncul jika reject > 0) --}}
                <div x-show="(parseInt(claimForm.reject_qty) || 0) > 0" x-cloak class="space-y-1.5">
                    <label for="claim-reject-reason" class="text-[11px] font-bold text-rose-600 uppercase tracking-wider block">Keterangan Reject (Opsional)</label>
                    <input id="claim-reject-reason" type="text" x-model="claimForm.reject_reason"
                        placeholder="Contoh: Retak / Keropos / Salah potong"
                        class="w-full bg-rose-50/30 border border-rose-200 rounded-xl text-sm p-3 text-slate-700 min-h-[46px]">
                </div>

                {{-- Alasan Override (Wajib jika kumulatif OK > cor_qty) --}}
                <div x-show="requiresOverrideReason || claimForm.override_reason" x-cloak
                    class="p-3.5 rounded-xl border space-y-1.5"
                    :class="requiresOverrideReason ? 'bg-amber-50 border-amber-300' : 'bg-slate-50 border-slate-200'">
                    <div class="flex items-center gap-1.5 text-xs font-bold"
                        :class="requiresOverrideReason ? 'text-amber-800' : 'text-slate-600'">
                        <span class="material-icons-round text-base">warning</span>
                        <span x-text="requiresOverrideReason ? 'Total OK melebihi Qty Cor Referensi — Alasan Override Wajib Diisi' : 'Alasan Override (Opsional)'"></span>
                    </div>
                    <input id="claim-override-reason" type="text" x-model="claimForm.override_reason"
                        placeholder="Jelaskan alasan selisih kuantitas..."
                        class="w-full bg-white border border-amber-300 rounded-xl text-sm p-3 text-slate-700 min-h-[46px]">
                </div>

                {{-- Validation Error Summary --}}
                <div x-show="claimFormError" x-cloak
                    class="p-3.5 rounded-xl bg-red-50 border border-red-200 text-xs sm:text-sm text-red-700 font-medium"
                    x-text="claimFormError">
                </div>

                {{-- Desktop Submit Button --}}
                <div class="hidden md:block pt-2">
                    @if(auth()->user()->isReadOnly())
                        <div class="bg-amber-50 border border-amber-200 text-amber-700 p-3 rounded-xl text-sm font-medium">
                            Mode Read-Only aktif ({{ auth()->user()->role }}).
                        </div>
                    @else
                        <button type="button" @click="confirmSaveClaim()" :disabled="isSubmittingClaim"
                            class="w-full bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-bold py-4 rounded-2xl shadow-lg shadow-emerald-500/25 flex items-center justify-center gap-2 transition-all">
                            <span class="material-icons-round">save_alt</span>
                            <span x-text="isSubmittingClaim ? 'Menyimpan...' : 'Simpan Claim Produksi'"></span>
                        </button>
                    @endif
                </div>
            </div>

            {{-- RIWAYAT CLAIM KITIR --}}
            <div x-show="resolvedKitir" x-cloak style="display: none;"
                class="bg-white p-4 sm:p-6 rounded-2xl shadow-sm border border-slate-100 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                    <div class="flex items-center gap-2">
                        <span class="material-icons-round text-slate-500">history</span>
                        <h3 class="font-bold text-sm sm:text-base text-slate-800">Riwayat Claim Kitir</h3>
                    </div>
                    <span class="text-xs font-bold text-slate-500" x-text="claimHistory.length + ' transaksi'"></span>
                </div>

                <div x-show="claimHistory.length === 0" class="text-xs text-slate-400 py-4 text-center">
                    Belum ada claim tercatat untuk kitir ini.
                </div>

                <div class="space-y-2.5">
                    <template x-for="item in claimHistory" :key="item.id">
                        <div class="p-3 rounded-xl border text-xs space-y-2"
                            :class="item.status === 'cancelled' ? 'bg-slate-50 border-slate-200 opacity-70' : 'bg-white border-slate-200'">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-800 truncate" x-text="item.process_name + ' • ' + item.operator_name"></p>
                                    <p class="text-slate-500" x-text="item.production_date + ' (' + item.time_start + ' - ' + item.time_end + ')'"></p>
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase shrink-0"
                                    :class="{
                                        'bg-emerald-100 text-emerald-700': item.status === 'submitted',
                                        'bg-blue-100 text-blue-700': item.status === 'corrected',
                                        'bg-red-100 text-red-700': item.status === 'cancelled'
                                    }"
                                    x-text="item.status"></span>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1 border-t border-slate-100">
                                <div class="flex items-center gap-3">
                                    <span>OK: <strong class="text-emerald-700" x-text="item.actual_ok_qty"></strong></span>
                                    <span>Reject: <strong class="text-rose-600" x-text="item.reject_qty"></strong></span>
                                </div>
                                <div x-show="item.status === 'submitted'" class="flex items-center gap-1.5">
                                    <button type="button" @click="promptCorrectClaim(item)"
                                        class="px-2.5 py-1.5 rounded-lg bg-blue-50 text-blue-700 hover:bg-blue-100 font-bold">
                                        Koreksi
                                    </button>
                                    <button type="button" @click="promptCancelClaim(item)"
                                        class="px-2.5 py-1.5 rounded-lg bg-red-50 text-red-700 hover:bg-red-100 font-bold">
                                        Batalkan
                                    </button>
                                </div>
                            </div>
                            <p x-show="item.override_reason" class="text-[11px] text-amber-700 bg-amber-50 px-2 py-1 rounded">
                                Override: <span x-text="item.override_reason"></span>
                            </p>
                        </div>
                    </template>
                </div>
            </div>

            {{-- Mobile Sticky Bottom Submit Bar for Claim --}}
            <div x-show="resolvedKitir" x-cloak style="display: none; padding-bottom: max(0.75rem, env(safe-area-inset-bottom));"
                class="md:hidden fixed bottom-0 left-0 right-0 p-3 bg-white/95 backdrop-blur-md border-t border-slate-200 shadow-2xl z-30">
                @if(auth()->user()->isReadOnly())
                    <div class="text-center text-xs text-amber-700 font-semibold py-2">
                        Mode Read-Only Aktif
                    </div>
                @else
                    <button type="button" @click="confirmSaveClaim()" :disabled="isSubmittingClaim"
                        class="w-full bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 disabled:opacity-50 text-white font-bold py-3.5 px-4 rounded-xl shadow-lg shadow-emerald-600/30 flex items-center justify-center gap-2 min-h-[48px]">
                        <span class="material-icons-round text-xl">save_alt</span>
                        <span class="text-base" x-text="isSubmittingClaim ? 'Menyimpan...' : 'Simpan Claim'"></span>
                    </button>
                @endif
            </div>
        </div>

        {{-- ================================================================= --}}
        {{-- MODE 2: FORM PRODUKSI LEGACY (TETAP INDEPENDEN & UTUH)            --}}
        {{-- ================================================================= --}}
        <div x-show="activeMode === 'legacy'" x-cloak style="display: none;">
            <form id="production-form" action="{{ route('production.store') }}" method="POST" class="space-y-4 sm:space-y-6">
                @csrf

                {{-- Section 1: Waktu & Shift (Responsive 1->2->4 col) --}}
                <div class="bg-white p-4 sm:p-6 rounded-2xl shadow-sm border border-slate-100">
                    <div class="flex items-center gap-2 mb-4 sm:mb-6 border-b border-slate-50 pb-3 sm:pb-4">
                        <span class="material-icons-round text-emerald-500">calendar_today</span>
                        <h2 class="font-bold text-base sm:text-lg text-slate-700">Waktu & Shift</h2>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3.5 sm:gap-4">
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Tanggal</label>
                            <input type="date" name="production_date" value="{{ date('Y-m-d', strtotime('-1 day')) }}"
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 text-sm p-3 font-medium text-slate-700 min-h-[46px]">
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Shift</label>
                            <select name="shift" required
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 text-sm p-3 font-medium text-slate-700 min-h-[46px]">
                                <option value="1">Shift 1 (07:00-15:00)</option>
                                <option value="2">Shift 2 (15:00-23:00)</option>
                                <option value="3">Shift 3 (23:00-07:00)</option>
                                <option value="non_shift">Non Shift</option>
                            </select>
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Waktu Mulai</label>
                            <input type="time" name="time_start" x-model="timeStart" @change="calculateTarget" required
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 text-sm p-3 font-medium text-slate-700 min-h-[46px]">
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Waktu Selesai</label>
                            <input type="time" name="time_end" x-model="timeEnd" @change="calculateTarget" required
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 text-sm p-3 font-medium text-slate-700 min-h-[46px]">
                        </div>
                    </div>
                </div>

                {{-- Section 2: Sumber Daya --}}
                <div class="bg-white p-4 sm:p-6 rounded-2xl shadow-sm border border-slate-100">
                    <div class="flex items-center gap-2 mb-4 sm:mb-6 border-b border-slate-50 pb-3 sm:pb-4">
                        <span class="material-icons-round text-emerald-500">group_work</span>
                        <h2 class="font-bold text-base sm:text-lg text-slate-700">Sumber Daya</h2>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="space-y-1.5 relative" @click.outside="showOperatorSuggestions = false">
                            <label class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Operator</label>
                            <div class="relative">
                                <input type="text" x-model="operatorSearch" @input.debounce.300ms="searchOperators"
                                    placeholder="Cari Operator..."
                                    class="w-full bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 text-sm p-3 font-medium text-slate-700 pl-10 min-h-[46px]">
                                <span class="material-icons-round absolute left-3 top-3 text-slate-400 text-lg">person_search</span>
                                <input type="hidden" name="operator_code" x-model="selectedOperatorCode" required>
                            </div>
                            <div x-show="showOperatorSuggestions && operatorList.length > 0"
                                class="absolute z-10 w-full bg-white border border-slate-200 rounded-xl shadow-lg mt-1 max-h-60 overflow-y-auto"
                                style="display: none;">
                                <template x-for="op in operatorList" :key="op.code">
                                    <div @click="selectOperator(op)"
                                        class="p-3 hover:bg-emerald-50 cursor-pointer border-b border-slate-50 last:border-none">
                                        <p class="text-sm font-bold text-slate-700" x-text="op.name"></p>
                                        <p class="text-xs text-slate-400" x-text="op.code"></p>
                                    </div>
                                </template>
                            </div>
                            <div x-show="selectedOperatorName"
                                class="text-xs text-emerald-600 font-bold flex items-center gap-1 mt-1">
                                <span class="material-icons-round text-sm">check_circle</span>
                                <span x-text="selectedOperatorName"></span>
                            </div>
                        </div>

                        <div class="space-y-1.5 relative" @click.outside="showMachineSuggestions = false">
                            <label class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Mesin</label>
                            <div class="relative">
                                <input type="text" x-model="machineSearch" @input.debounce.300ms="searchMachines"
                                    placeholder="Cari Mesin..."
                                    class="w-full bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 text-sm p-3 font-medium text-slate-700 pl-10 min-h-[46px]"
                                    autocomplete="off">
                                <span class="material-icons-round absolute left-3 top-3 text-slate-400 text-lg">precision_manufacturing</span>
                                <input type="hidden" name="machine_code" x-model="selectedMachineCode" required>
                            </div>
                            <div x-show="showMachineSuggestions && machineList.length > 0"
                                class="absolute z-10 w-full bg-white border border-slate-200 rounded-xl shadow-lg mt-1 max-h-60 overflow-y-auto"
                                style="display: none;">
                                <template x-for="machine in machineList" :key="machine.code">
                                    <div @click="selectMachine(machine)"
                                        class="p-3 hover:bg-emerald-50 cursor-pointer border-b border-slate-50 last:border-none">
                                        <p class="text-sm font-bold text-slate-700" x-text="machine.name"></p>
                                        <div class="flex gap-2 text-xs text-slate-400">
                                            <span x-text="machine.code"></span>
                                            <span x-show="machine.line_code" x-text="'• Line: ' + machine.line_code"></span>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Section 3: Proses & Hasil --}}
                <div class="bg-white p-4 sm:p-6 rounded-2xl shadow-sm border border-slate-100 space-y-4">
                    <div class="flex items-center gap-2 border-b border-slate-50 pb-3 sm:pb-4">
                        <span class="material-icons-round text-emerald-500">inventory_2</span>
                        <h2 class="font-bold text-base sm:text-lg text-slate-700">Proses & Hasil</h2>
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Proses Produksi</label>
                        <select name="process_id" required x-model="selectedProcessId" @change="onProcessChange"
                            class="w-full bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 text-sm p-3 font-medium text-slate-700 min-h-[46px]">
                            <option value="" disabled selected>Pilih Proses...</option>
                            @foreach($processTargets as $pt)
                                <option value="{{ $pt->id }}" data-target="{{ $pt->target_qty }}" data-name="{{ $pt->process_name }}">
                                    {{ $pt->process_name }}
                                </option>
                            @endforeach
                        </select>
                        <input type="hidden" name="process_name" x-model="selectedProcessName">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Target (Auto)</label>
                            <input type="number" readonly x-model="targetQty" name="target_qty"
                                class="w-full bg-slate-100 border border-slate-200 rounded-xl text-center font-bold text-slate-600 text-lg p-3 cursor-not-allowed min-h-[46px]">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-emerald-600 uppercase tracking-wider">Hasil (OK)</label>
                            <input type="number" inputmode="numeric" name="actual_qty" x-model="actualQty" @input="calculateAchievement" required min="0"
                                class="w-full bg-white border border-emerald-300 rounded-xl focus:ring-4 focus:ring-emerald-100 focus:border-emerald-500 text-center font-bold text-emerald-700 text-lg p-3 min-h-[46px]"
                                placeholder="0">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Keterangan (Opsional)</label>
                            <select name="remark"
                                class="w-full bg-slate-50 border border-slate-200 rounded-xl text-sm p-3 font-medium text-slate-700 min-h-[46px]">
                                <option value="" selected>Normal (Selesai)</option>
                            </select>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Capaian</label>
                            <div class="w-full rounded-xl text-center font-bold text-lg p-3 border min-h-[46px]"
                                :class="{
                                    'bg-emerald-50 text-emerald-600 border-emerald-200': achievement >= 100,
                                    'bg-amber-50 text-amber-600 border-amber-200': achievement >= 80 && achievement < 100,
                                    'bg-red-50 text-red-600 border-red-200': achievement < 80
                                }">
                                <span x-text="achievement + '%'">0%</span>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Catatan (Opsional)</label>
                        <input type="text" name="note"
                            class="w-full bg-slate-50 border border-slate-200 rounded-xl text-sm p-3 font-medium text-slate-700 min-h-[46px]"
                            placeholder="Keterangan tambahan...">
                    </div>
                </div>

                @if(auth()->user()->isReadOnly())
                    <div class="bg-amber-50 border border-amber-200 text-amber-700 p-4 rounded-2xl text-sm font-medium">
                        Anda berada dalam mode **Read-Only** ({{ auth()->user()->role }}).
                    </div>
                @else
                    <button type="button" @click="confirmSubmit"
                        class="w-full bg-emerald-600 text-white font-bold py-4 rounded-2xl shadow-lg shadow-emerald-500/30 flex items-center justify-center gap-2 hover:bg-emerald-700 active:scale-[0.99] transition-all min-h-[52px]">
                        <span class="material-icons-round">save_alt</span>
                        <span>Simpan Data Produksi</span>
                    </button>
                @endif

                @if(session('success'))
                    <div class="bg-green-100 border border-green-200 text-green-700 p-4 rounded-xl flex items-center gap-2 text-sm">
                        <span class="material-icons-round">check_circle</span>
                        {{ session('success') }}
                    </div>
                @endif

                @if($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded-xl text-sm">
                        <ul class="list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </form>
        </div>

        {{-- Camera QR Scanner Modal --}}
        <div x-show="scannerOpen" x-cloak style="display: none;"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/85 p-3 sm:p-4">
            <div class="w-full max-w-md max-h-[90dvh] overflow-y-auto bg-slate-900 text-white rounded-3xl shadow-2xl border border-slate-800 flex flex-col">
                <div class="p-3.5 sm:p-4 border-b border-slate-800 flex items-center justify-between shrink-0">
                    <div class="flex items-center gap-2">
                        <span class="material-icons-round text-emerald-400">qr_code_scanner</span>
                        <h3 class="font-bold text-sm sm:text-base">Pindai QR Kitir</h3>
                    </div>
                    <button type="button" @click="stopScanner()" class="text-slate-400 hover:text-white min-w-[44px] min-h-[44px] flex items-center justify-center rounded-lg">
                        <span class="material-icons-round text-2xl">close</span>
                    </button>
                </div>

                <div class="relative bg-black min-h-[200px] sm:min-h-[280px] max-h-[55dvh] flex items-center justify-center overflow-hidden">
                    <video id="scanner-video" autoplay playsinline muted class="w-full h-full object-cover"></video>

                    <div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none">
                        <div class="w-44 h-44 sm:w-56 sm:h-56 border-2 border-emerald-400 rounded-2xl relative shadow-lg shadow-emerald-500/20">
                            <div class="absolute inset-x-0 top-0 h-0.5 bg-red-500 animate-pulse"></div>
                        </div>
                    </div>

                    <div class="absolute bottom-3 inset-x-3 bg-black/65 backdrop-blur-sm py-2 px-3 rounded-xl text-center text-xs text-emerald-200">
                        <span x-text="scannerStatusText">Arahkan kamera ke QR Code Kitir...</span>
                    </div>

                    <div x-show="cameraError" x-cloak style="display: none;"
                        class="absolute inset-0 bg-slate-900/95 p-6 flex flex-col items-center justify-center text-center space-y-3">
                        <span class="material-icons-round text-amber-400 text-4xl">videocam_off</span>
                        <p class="text-sm font-semibold text-white" x-text="cameraErrorMessage">Kamera tidak tersedia.</p>
                        <p class="text-xs text-slate-400">Gunakan input manual Traveler Number untuk melanjutkan.</p>
                        <button type="button" @click="focusManualInput()"
                            class="mt-2 px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold min-h-[44px]">
                            Gunakan Input Manual
                        </button>
                    </div>
                </div>

                <div class="p-3.5 bg-slate-950 border-t border-slate-800 flex items-center justify-between gap-2">
                    <button type="button" @click="focusManualInput()"
                        class="text-xs text-slate-300 hover:text-white px-3 py-2 rounded-lg font-medium min-h-[44px]">
                        Input Manual Traveler Number
                    </button>
                    <button type="button" @click="stopScanner()"
                        class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-white rounded-xl text-xs font-bold min-h-[44px]">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function productionForm() {
            return {
                activeMode: 'claim',

                // Scanner & Kitir Resolver State
                scannerOpen: false,
                scannerStream: null,
                isResolvingKtr: false,
                scannerStatusText: 'Arahkan kamera ke QR Code Kitir...',
                cameraError: false,
                cameraErrorMessage: '',
                manualKtrInput: '',
                resolvedKitir: null,
                inactiveKitirData: null,
                kitirError: '',
                kitirErrorCode: '',

                // Claim State (Phase 3)
                perProcessTotals: {},
                claimHistory: [],
                isSubmittingClaim: false,
                claimFormError: '',
                claimOpSearch: '',
                claimOpList: [],
                showClaimOpSuggestions: false,
                claimForm: {
                    production_date: '{{ date('Y-m-d') }}',
                    process_id: '',
                    process_name: '',
                    operator_code: '',
                    operator_name: '',
                    time_start: '',
                    time_end: '',
                    actual_ok_qty: '',
                    reject_qty: '0',
                    reject_reason: '',
                    override_reason: '',
                    idempotency_key: ''
                },

                // Legacy Form State
                timeStart: '',
                timeEnd: '',
                selectedProcessId: '',
                selectedProcessName: '',
                operatorSearch: '',
                selectedOperatorCode: '',
                selectedOperatorName: '',
                operatorList: [],
                showOperatorSuggestions: false,
                machineSearch: '',
                selectedMachineCode: '',
                machineList: [],
                showMachineSuggestions: false,
                baseTargetQty: 0,
                targetQty: 0,
                actualQty: '',
                achievement: 0,

                init() {
                    window.addEventListener('pagehide', () => this.stopScanner());
                    window.addEventListener('beforeunload', () => this.stopScanner());
                    this.resetIdempotencyKey();
                },

                get currentProcessClaimedOk() {
                    if (!this.claimForm.process_name) return 0;
                    const row = this.perProcessTotals[this.claimForm.process_name];
                    return row ? (parseInt(row.total_ok_qty) || 0) : 0;
                },

                get projectedCumulativeOk() {
                    return this.currentProcessClaimedOk + (parseInt(this.claimForm.actual_ok_qty) || 0);
                },

                get requiresOverrideReason() {
                    if (!this.resolvedKitir || !this.claimForm.process_name) return false;
                    return this.projectedCumulativeOk > (parseInt(this.resolvedKitir.cor_qty) || 0);
                },

                resetIdempotencyKey() {
                    if (window.crypto && window.crypto.randomUUID) {
                        this.claimForm.idempotency_key = window.crypto.randomUUID();
                    } else {
                        this.claimForm.idempotency_key = 'clm-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
                    }
                },

                async startScanner() {
                    this.stopScanner();
                    this.cameraError = false;
                    this.cameraErrorMessage = '';
                    this.scannerOpen = true;
                    this.scannerStatusText = 'Menghubungkan ke kamera belakang...';

                    this.$nextTick(async () => {
                        const video = document.getElementById('scanner-video');
                        if (!video) return;

                        if (!window.BarcodeDetector) {
                            this.cameraError = true;
                            this.cameraErrorMessage = 'Browser ini tidak mendukung pemindai kamera native (BarcodeDetector). Silakan gunakan input manual Traveler Number.';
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
                                    height: { ideal: 720 }
                                },
                                audio: false
                            });
                            video.srcObject = this.scannerStream;
                            await video.play();

                            this.scannerStatusText = 'Memindai QR Code Kitir...';
                            this.startBarcodeDetection(video);
                        } catch (err) {
                            this.cameraError = true;
                            if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
                                this.cameraErrorMessage = 'Izin kamera ditolak. Berikan izin kamera atau gunakan input manual Traveler Number.';
                            } else {
                                this.cameraErrorMessage = err.message || 'Kamera tidak dapat dimulai.';
                            }
                        }
                    });
                },

                startBarcodeDetection(video) {
                    const barcodeDetector = new BarcodeDetector({
                        formats: ['qr_code', 'code_128', 'code_39', 'ean_13']
                    });

                    const detectFrame = async () => {
                        if (!this.scannerOpen || this.isResolvingKtr) return;

                        try {
                            if (video.readyState === video.HAVE_ENOUGH_DATA) {
                                const barcodes = await barcodeDetector.detect(video);
                                if (barcodes.length > 0) {
                                    const rawCode = (barcodes[0].rawValue || '').trim();
                                    if (rawCode !== '') {
                                        this.stopScanner();
                                        this.manualKtrInput = rawCode;
                                        await this.resolveKitirCode(rawCode);
                                        return;
                                    }
                                }
                            }
                        } catch (e) {}

                        if (this.scannerOpen && !this.isResolvingKtr) {
                            requestAnimationFrame(detectFrame);
                        }
                    };

                    requestAnimationFrame(detectFrame);
                },

                stopScanner() {
                    if (this.scannerStream) {
                        this.scannerStream.getTracks().forEach(track => track.stop());
                        this.scannerStream = null;
                    }
                    const video = document.getElementById('scanner-video');
                    if (video) video.srcObject = null;
                    this.scannerOpen = false;
                },

                focusManualInput() {
                    this.stopScanner();
                    this.$nextTick(() => {
                        const el = document.getElementById('manual-traveler-input');
                        if (el) el.focus();
                    });
                },

                async resolveManualKtr() {
                    await this.resolveKitirCode(this.manualKtrInput);
                },

                async resolveKitirCode(rawCode) {
                    const code = (rawCode || '').trim();
                    this.kitirError = '';
                    this.kitirErrorCode = '';
                    this.inactiveKitirData = null;
                    this.claimFormError = '';

                    if (!code) {
                        this.resolvedKitir = null;
                        this.kitirErrorCode = 'EMPTY_CODE';
                        this.kitirError = 'Masukkan atau pindai Traveler Number terlebih dahulu.';
                        return;
                    }

                    this.isResolvingKtr = true;
                    try {
                        const res = await fetch(`{{ route('api.resolve.ktr') }}?code=${encodeURIComponent(code)}`, {
                            headers: { 'Accept': 'application/json' }
                        });
                        const payload = await res.json();

                        if (res.ok && payload.success) {
                            this.resolvedKitir = payload.data;
                            this.manualKtrInput = payload.data.traveler_number;
                            this.perProcessTotals = payload.claim_summary?.per_process_totals || {};
                            this.claimHistory = payload.claim_summary?.history || [];
                            this.resetIdempotencyKey();
                        } else {
                            this.resolvedKitir = null;
                            this.perProcessTotals = {};
                            this.claimHistory = [];
                            this.kitirErrorCode = payload.error_code || 'ERROR';
                            this.kitirError = payload.message || 'Kitir tidak ditemukan.';
                            if (payload.error_code === 'INACTIVE' && payload.data) {
                                this.inactiveKitirData = payload.data;
                            }
                        }
                    } catch (e) {
                        this.resolvedKitir = null;
                        this.kitirErrorCode = 'NETWORK_ERROR';
                        this.kitirError = 'Gagal menghubungi server untuk memverifikasi Kitir.';
                    } finally {
                        this.isResolvingKtr = false;
                    }
                },

                clearResolvedKitir() {
                    this.resolvedKitir = null;
                    this.inactiveKitirData = null;
                    this.perProcessTotals = {};
                    this.claimHistory = [];
                    this.kitirError = '';
                    this.kitirErrorCode = '';
                    this.manualKtrInput = '';
                    this.claimFormError = '';
                },

                onClaimProcessChange(e) {
                    const option = e.target.options[e.target.selectedIndex];
                    this.claimForm.process_name = option ? (option.getAttribute('data-name') || '') : '';
                },

                selectClaimOperator(code, name) {
                    this.claimForm.operator_code = code;
                    this.claimForm.operator_name = name;
                    this.claimOpSearch = name;
                },

                async searchClaimOperators() {
                    if (this.claimOpSearch.length < 1) return;
                    const res = await fetch(`{{ route('api.search.operators') }}?q=${encodeURIComponent(this.claimOpSearch)}`);
                    this.claimOpList = await res.json();
                    this.showClaimOpSuggestions = true;
                },

                confirmSaveClaim() {
                    this.claimFormError = '';
                    const ok = parseInt(this.claimForm.actual_ok_qty) || 0;
                    const rej = parseInt(this.claimForm.reject_qty) || 0;

                    if (!this.resolvedKitir || !this.claimForm.process_id || !this.claimForm.operator_code || !this.claimForm.time_start || !this.claimForm.time_end) {
                        this.claimFormError = 'Lengkapi proses Netto, operator, jam mulai, dan jam selesai.';
                        return;
                    }
                    if (ok < 0 || rej < 0 || (ok + rej <= 0)) {
                        this.claimFormError = 'Jumlah OK atau Reject harus >= 0 dan totalnya lebih dari 0.';
                        return;
                    }
                    if (this.requiresOverrideReason && (!this.claimForm.override_reason || this.claimForm.override_reason.trim().length < 3)) {
                        this.claimFormError = 'Total OK melebihi Qty Referensi. Alasan override wajib diisi (min. 3 karakter).';
                        return;
                    }

                    const summaryHtml = `
                        <div class="text-left text-xs sm:text-sm text-slate-600 space-y-1.5 bg-slate-50 p-3.5 rounded-xl border border-slate-200">
                            <div class="flex justify-between"><span>Kitir:</span><strong class="font-mono text-slate-800">${this.resolvedKitir.traveler_number}</strong></div>
                            <div class="flex justify-between"><span>Proses:</span><strong class="text-slate-800">${this.claimForm.process_name}</strong></div>
                            <div class="flex justify-between"><span>Operator:</span><strong class="text-slate-800">${this.claimForm.operator_name}</strong></div>
                            <div class="flex justify-between"><span>Waktu:</span><strong class="text-slate-800">${this.claimForm.time_start} - ${this.claimForm.time_end}</strong></div>
                            <div class="flex justify-between pt-1 border-t border-slate-200"><span>Hasil OK / Reject:</span><strong class="text-emerald-700">${ok} OK / ${rej} Reject</strong></div>
                        </div>
                    `;

                    Swal.fire({
                        title: 'Konfirmasi Simpan Claim',
                        html: summaryHtml,
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, Simpan Claim',
                        cancelButtonText: 'Periksa Lagi',
                        confirmButtonColor: '#059669',
                        cancelButtonColor: '#dc2626',
                        reverseButtons: true
                    }).then((result) => {
                        if (result.isConfirmed) {
                            this.submitClaim();
                        }
                    });
                },

                async submitClaim() {
                    this.isSubmittingClaim = true;
                    this.claimFormError = '';

                    try {
                        const res = await fetch(`{{ route('production.claims.store') }}`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: JSON.stringify({
                                traveler_number: this.resolvedKitir.traveler_number,
                                production_date: this.claimForm.production_date,
                                process_id: parseInt(this.claimForm.process_id),
                                operator_code: this.claimForm.operator_code,
                                time_start: this.claimForm.time_start,
                                time_end: this.claimForm.time_end,
                                actual_ok_qty: parseInt(this.claimForm.actual_ok_qty) || 0,
                                reject_qty: parseInt(this.claimForm.reject_qty) || 0,
                                reject_reason: this.claimForm.reject_reason,
                                override_reason: this.claimForm.override_reason,
                                idempotency_key: this.claimForm.idempotency_key
                            })
                        });

                        const data = await res.json();
                        if (res.ok && data.success) {
                            this.perProcessTotals = data.claim_summary?.per_process_totals || {};
                            this.claimHistory = data.claim_summary?.history || [];
                            this.claimForm.actual_ok_qty = '';
                            this.claimForm.reject_qty = '0';
                            this.claimForm.reject_reason = '';
                            this.claimForm.override_reason = '';
                            this.resetIdempotencyKey();

                            Swal.fire({
                                icon: 'success',
                                title: 'Claim Tersimpan',
                                text: data.message,
                                timer: 2000,
                                showConfirmButton: false
                            });
                        } else {
                            const firstErr = data.errors ? Object.values(data.errors).flat()[0] : null;
                            this.claimFormError = firstErr || data.message || 'Gagal menyimpan claim.';
                        }
                    } catch (e) {
                        this.claimFormError = 'Gagal terhubung ke server saat menyimpan claim.';
                    } finally {
                        this.isSubmittingClaim = false;
                    }
                },

                async promptCorrectClaim(item) {
                    const procRow = this.perProcessTotals[item.process_name];
                    const procTotalOk = procRow ? (parseInt(procRow.total_ok_qty) || 0) : 0;
                    const otherActiveOk = Math.max(0, procTotalOk - (parseInt(item.actual_ok_qty) || 0));
                    const refQty = parseInt(item.reference_qty) || 0;
                    const prevOverride = (item.override_reason || '').replace(/"/g, '&quot;');

                    const { value: formValues } = await Swal.fire({
                        title: `Koreksi Claim #${item.id}`,
                        html: `
                            <div class="text-left space-y-2 text-xs">
                                <label class="block font-bold">Hasil OK (PCS)</label>
                                <input id="swal-ok" type="number" min="0" value="${item.actual_ok_qty}" class="swal2-input !m-0 !w-full">
                                <label class="block font-bold mt-2">Reject (PCS)</label>
                                <input id="swal-rej" type="number" min="0" value="${item.reject_qty}" class="swal2-input !m-0 !w-full">
                                <label class="block font-bold mt-2">Alasan Override (Wajib jika total > ${refQty} PCS)</label>
                                <input id="swal-override" type="text" value="${prevOverride}" placeholder="Opsional kecuali melebihi Qty Referensi" class="swal2-input !m-0 !w-full">
                                <label class="block font-bold mt-2">Alasan Koreksi (Wajib)</label>
                                <input id="swal-reason" type="text" placeholder="Contoh: Salah baca angka kitir" class="swal2-input !m-0 !w-full">
                            </div>
                        `,
                        showCancelButton: true,
                        confirmButtonText: 'Simpan Koreksi',
                        confirmButtonColor: '#2563eb',
                        preConfirm: () => {
                            const ok = parseInt(document.getElementById('swal-ok').value) || 0;
                            const rej = parseInt(document.getElementById('swal-rej').value) || 0;
                            const overrideReason = (document.getElementById('swal-override').value || '').trim();
                            const reason = (document.getElementById('swal-reason').value || '').trim();
                            if (!reason || reason.length < 3) {
                                Swal.showValidationMessage('Alasan koreksi wajib diisi (min. 3 karakter).');
                                return false;
                            }
                            if ((otherActiveOk + ok) > refQty && overrideReason.length < 3) {
                                Swal.showValidationMessage(`Total kumulatif OK (${otherActiveOk + ok} PCS) melebihi Qty Referensi (${refQty} PCS). Alasan override wajib diisi (min. 3 karakter).`);
                                return false;
                            }
                            return {
                                actual_ok_qty: ok,
                                reject_qty: rej,
                                override_reason: overrideReason || null,
                                correction_reason: reason
                            };
                        }
                    });

                    if (!formValues) return;

                    const res = await fetch(`{{ url('/production/claims') }}/${item.id}/correct`, {
                        method: 'PUT',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify(formValues)
                    });
                    const data = await res.json();
                    if (res.ok && data.success) {
                        this.perProcessTotals = data.claim_summary?.per_process_totals || {};
                        this.claimHistory = data.claim_summary?.history || [];
                        Swal.fire({ icon: 'success', title: 'Berhasil', text: data.message, timer: 1800, showConfirmButton: false });
                    } else {
                        const firstErr = data.errors ? Object.values(data.errors).flat()[0] : null;
                        Swal.fire({ icon: 'error', title: 'Gagal Koreksi', text: firstErr || data.message || 'Gagal.' });
                    }
                },

                async promptCancelClaim(item) {
                    const { value: reason } = await Swal.fire({
                        title: `Batalkan Claim #${item.id}?`,
                        input: 'text',
                        inputLabel: 'Alasan pembatalan (wajib)',
                        inputPlaceholder: 'Contoh: Salah pilih operator',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, Batalkan',
                        confirmButtonColor: '#dc2626',
                        inputValidator: (val) => {
                            if (!val || val.trim().length < 3) return 'Alasan pembatalan wajib diisi (min. 3 karakter).';
                        }
                    });

                    if (!reason) return;

                    const res = await fetch(`{{ url('/production/claims') }}/${item.id}/cancel`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ cancel_reason: reason.trim() })
                    });
                    const data = await res.json();
                    if (res.ok && data.success) {
                        this.perProcessTotals = data.claim_summary?.per_process_totals || {};
                        this.claimHistory = data.claim_summary?.history || [];
                        Swal.fire({ icon: 'success', title: 'Dibatalkan', text: data.message, timer: 1800, showConfirmButton: false });
                    } else {
                        const firstErr = data.errors ? Object.values(data.errors).flat()[0] : null;
                        Swal.fire({ icon: 'error', title: 'Gagal Batalkan', text: firstErr || data.message || 'Gagal.' });
                    }
                },

                // Legacy Form Actions
                onProcessChange(e) {
                    const option = e.target.options[e.target.selectedIndex];
                    this.selectedProcessName = option.getAttribute('data-name');
                    this.baseTargetQty = parseInt(option.getAttribute('data-target')) || 0;
                    this.calculateTarget();
                },

                calculateTarget() {
                    if (!this.timeStart || !this.timeEnd || !this.baseTargetQty) {
                        this.targetQty = this.baseTargetQty || 0;
                        this.calculateAchievement();
                        return;
                    }
                    const start = this.parseTime(this.timeStart);
                    const end = this.parseTime(this.timeEnd);
                    let diffMinutes = end - start;
                    if (diffMinutes <= 0) diffMinutes += 1440;
                    const workSeconds = diffMinutes * 60;
                    const fullShiftSeconds = 7 * 3600;
                    this.targetQty = Math.floor((this.baseTargetQty / fullShiftSeconds) * workSeconds);
                    this.calculateAchievement();
                },

                async searchOperators() {
                    if (this.operatorSearch.length < 1) return;
                    const res = await fetch(`{{ route('api.search.operators') }}?q=${this.operatorSearch}`);
                    this.operatorList = await res.json();
                    this.showOperatorSuggestions = true;
                },

                selectOperator(op) {
                    this.selectedOperatorCode = op.code;
                    this.selectedOperatorName = op.name;
                    this.operatorSearch = op.name;
                    this.showOperatorSuggestions = false;
                },

                async searchMachines() {
                    if (this.machineSearch.length < 1) return;
                    const res = await fetch(`{{ route('api.search.machines') }}?q=${this.machineSearch}`);
                    this.machineList = await res.json();
                    this.showMachineSuggestions = true;
                },

                selectMachine(machine) {
                    this.selectedMachineCode = machine.code;
                    this.machineSearch = machine.name;
                    this.showMachineSuggestions = false;
                },

                calculateAchievement() {
                    if (!this.targetQty || this.targetQty <= 0) {
                        this.achievement = 0;
                        return;
                    }
                    const actual = parseInt(this.actualQty) || 0;
                    this.achievement = ((actual / this.targetQty) * 100).toFixed(1);
                },

                parseTime(t) {
                    if (!t) return 0;
                    const [h, m] = t.split(':');
                    return parseInt(h) * 60 + parseInt(m);
                },

                confirmSubmit() {
                    if (!this.selectedOperatorCode || !this.selectedMachineCode || !this.selectedProcessId || !this.timeStart || !this.timeEnd || this.actualQty === '' || this.actualQty === null) {
                        Swal.fire({
                            icon: 'error',
                            title: 'Data Belum Lengkap',
                            text: 'Mohon lengkapi semua field yang diberi tanda diharuskan.',
                            confirmButtonColor: '#3b82f6'
                        });
                        return;
                    }

                    if (this.targetQty <= 0) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Target Kosong',
                            text: 'Target proses harian ini 0. Pastikan target di setting terlebih dahulu, atau lanjutkan jika memang tidak ada target.',
                            showCancelButton: true,
                            confirmButtonText: 'Lanjutkan',
                            cancelButtonText: 'Batal',
                        }).then((result) => {
                            if (result.isConfirmed) {
                                this.showConfirmationSummary();
                            }
                        });
                    } else {
                        this.showConfirmationSummary();
                    }
                },

                showConfirmationSummary() {
                    const summaryHtml = `
                        <div class="text-left text-sm text-slate-600 space-y-2 bg-slate-50 p-4 rounded-xl border border-slate-200">
                            <div class="flex justify-between border-b border-slate-200 pb-2"><span class="font-medium">Operator:</span><span class="font-bold text-slate-800">${this.selectedOperatorName}</span></div>
                            <div class="flex justify-between border-b border-slate-200 pb-2"><span class="font-medium">Mesin:</span><span class="font-bold text-slate-800">${this.machineSearch}</span></div>
                            <div class="flex justify-between border-b border-slate-200 pb-2"><span class="font-medium">Proses:</span><span class="font-bold text-slate-800">${this.selectedProcessName}</span></div>
                            <div class="flex justify-between border-b border-slate-200 pb-2"><span class="font-medium">Waktu:</span><span class="font-bold text-slate-800">${this.timeStart} - ${this.timeEnd}</span></div>
                            <div class="flex justify-between pt-1"><span class="font-medium">Hasil Output:</span><span class="font-bold text-emerald-600 text-lg">${this.actualQty} PCS</span></div>
                        </div>
                    `;

                    Swal.fire({
                        title: 'Verifikasi Data',
                        html: summaryHtml,
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, Lanjutkan',
                        cancelButtonText: 'Periksa Lagi',
                        confirmButtonColor: '#059669',
                        cancelButtonColor: '#dc2626',
                        reverseButtons: true,
                        focusConfirm: false
                    }).then((result) => {
                        if (result.isConfirmed) {
                            document.getElementById('production-form').submit();
                        }
                    });
                }
            }
        }
    </script>
@endsection
