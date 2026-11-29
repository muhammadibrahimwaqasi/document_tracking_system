@php
    $authUser = Auth::user();
    $roleLabels = [
        'admin' => 'Administrator',
        'ri_operator' => 'R&I Operator',
        'officer' => 'Officer',
        'branch' => 'Branch User',
        'ac_mukh' => 'AC / Mukhtiarkar',
    ];
    $initials = collect(preg_split('/\s+/', trim($authUser->name)))
        ->filter()
        ->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ isset($title) ? $title.' | ' : '' }}DC Tracker</title>
        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
        <link rel="icon" type="image/png" href="{{ asset('images/favicon-32.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div x-data="{ sidebar: false }" class="min-h-screen lg:flex">
            <!-- Mobile overlay -->
            <div x-show="sidebar" x-cloak x-transition.opacity class="fixed inset-0 z-30 bg-slate-900/50 lg:hidden" @click="sidebar = false"></div>

            <!-- Sidebar -->
            <aside :class="sidebar ? 'translate-x-0' : '-translate-x-full'"
                   class="fixed inset-y-0 left-0 z-40 w-64 transform bg-brand-900 text-white transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0 lg:shrink-0">
                @include('layouts.navigation')
            </aside>

            <div class="flex min-w-0 flex-1 flex-col">
                <!-- Top bar -->
                <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200 bg-white px-4 sm:px-8">
                    <button type="button" class="rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden" @click="sidebar = true" aria-label="{{ __('Open menu') }}">
                        <x-icon name="menu" class="h-6 w-6" />
                    </button>

                    @if ($authUser->hasRole('ri_operator', 'admin'))
                        <form method="GET" action="{{ route('documents.index') }}" class="relative hidden max-w-xl flex-1 sm:block">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                                <x-icon name="search" class="h-5 w-5" />
                            </span>
                            <input type="search" name="search" value="{{ request('search') }}"
                                   placeholder="{{ __('Search by ID, subject, source or file number') }}"
                                   class="w-full rounded-lg border-slate-200 bg-slate-50 py-2 pl-10 text-sm placeholder:text-slate-500 focus:border-brand-600 focus:bg-white focus:ring-brand-600">
                        </form>
                    @endif

                    <div class="ms-auto flex items-center gap-3">
                        <div class="hidden text-right leading-tight sm:block">
                            <div class="text-sm font-semibold text-slate-800">{{ $authUser->name }}</div>
                            <div class="text-xs text-slate-500">{{ __($roleLabels[$authUser->role] ?? ucfirst($authUser->role)) }}</div>
                        </div>
                        <div class="flex h-10 w-10 items-center justify-center rounded-full bg-brand-100 text-sm font-bold text-brand-800" title="{{ $authUser->name }}">
                            {{ $initials }}
                        </div>
                    </div>
                </header>

                <!-- Page heading -->
                @isset($header)
                    <div class="px-4 pt-6 sm:px-8">
                        {{ $header }}
                    </div>
                @endisset

                <!-- Page content -->
                <main class="flex-1 pb-8">
                    {{ $slot }}
                </main>

                <footer class="px-4 pb-6 text-xs text-slate-500 sm:px-8">
                    DC Tracker &middot; {{ __('DC Office') }}
                </footer>
            </div>
        </div>
    </body>
</html>
