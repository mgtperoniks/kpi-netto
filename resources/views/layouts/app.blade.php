<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>@yield('title', 'KPI Netto')</title>

    {{-- Fonts & Icons (Localized via app.css) --}}

    {{-- Scripts & Styles --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    {{-- Page Specific Styles --}}
    @stack('styles')

    {{-- Select2 & jQuery Bundle (Local) --}}

</head>

<body class="bg-gray-100 text-gray-800 antialiased overflow-x-hidden">
    <div x-data="{ sidebarOpen: false }" @keydown.escape.window="sidebarOpen = false" class="min-h-screen flex">

        {{-- Mobile Drawer Overlay --}}
        <div x-show="sidebarOpen" x-cloak style="display: none;"
            @click="sidebarOpen = false"
            x-transition:enter="transition-opacity ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-40 bg-black/60 md:hidden"></div>

        {{-- Sidebar --}}
        @include('layouts.sidebar')

        {{-- Main Content --}}
        <div class="flex-1 min-w-0 flex flex-col">

            {{-- Mobile Header with Hamburger --}}
            <header class="md:hidden sticky top-0 z-30 bg-[#064e3b] text-white px-3 h-14 flex items-center justify-between shadow-sm shrink-0">
                <button type="button" @click="sidebarOpen = true" aria-label="Buka Menu"
                    class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-emerald-100 hover:bg-white/10 active:bg-white/20 transition-colors">
                    <span class="material-icons-round text-2xl">menu</span>
                </button>
                <div class="flex items-center gap-2 min-w-0">
                    <span class="material-icons-round text-xl text-emerald-400">content_cut</span>
                    <span class="font-bold text-base tracking-wide truncate">KPI Netto</span>
                </div>
                <div class="w-[44px]"></div>
            </header>

            {{-- Topbar (optional, aman walau kosong) --}}
            @includeIf('layouts.topbar')

            <main class="flex-1 min-w-0 p-3 sm:p-6">
                <div class="w-full min-w-0">
                    @yield('content')
                </div>
            </main>

            {{-- Footer (optional) --}}
            @includeIf('layouts.footer')

        </div>
    </div>

    {{-- Page Specific Scripts --}}
    @stack('scripts')

    @if (session('success'))
        <script>
            document.addEventListener("DOMContentLoaded", () => {
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: @json(session('success')),
                });
            });
        </script>
    @endif

    @if (session('error'))
        <script>
            document.addEventListener("DOMContentLoaded", () => {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: @json(session('error')),
                });
            });
        </script>
    @endif
</body>

</html>