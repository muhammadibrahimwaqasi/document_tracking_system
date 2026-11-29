<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>DC Tracker</title>
        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
        <link rel="icon" type="image/png" href="{{ asset('images/favicon-32.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-slate-800 antialiased">
        <div class="min-h-screen bg-white lg:grid lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
            <!-- Brand panel (large screens) -->
            <aside class="relative hidden flex-col justify-between overflow-hidden bg-brand-900 p-12 text-white lg:flex">
                <img src="{{ asset('images/login-bg.jpg') }}" alt="" class="absolute inset-0 h-full w-full object-cover" style="object-position: 62% 60%;">
                <div class="absolute inset-0 bg-gradient-to-b from-brand-950/90 via-brand-900/55 to-brand-950/85"></div>

                <div class="relative">
                    <x-brand-logo variant="white" class="h-20 w-20" />
                    <h1 class="mt-6 text-4xl font-bold tracking-tight">DC Tracker</h1>
                    <p class="mt-2 text-lg text-emerald-100">{{ __('Document Tracking System') }}</p>
                    <p class="text-emerald-100">{{ __('DC Office') }}</p>
                </div>

                <div class="relative">
                    <p class="text-2xl font-semibold">{{ __('Track. Manage. Serve.') }}</p>
                    <p class="mt-2 max-w-sm text-sm text-emerald-100">{{ __('Efficient document tracking for a transparent and connected office.') }}</p>
                </div>
            </aside>

            <!-- Form panel -->
            <main class="flex min-h-screen flex-col px-6 py-8 sm:px-12 lg:min-h-0 lg:px-16">
                <div class="mb-8 flex items-center gap-3 lg:hidden">
                    <x-brand-logo variant="green" class="h-12 w-12" />
                    <div class="leading-tight">
                        <div class="text-lg font-bold text-brand-900">DC Tracker</div>
                        <div class="text-xs text-slate-500">{{ __('Document Tracking System') }}</div>
                    </div>
                </div>

                <div class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center">
                    {{ $slot }}
                </div>

                <p class="mt-8 text-center text-xs text-slate-500">
                    DC Tracker &nbsp;|&nbsp; {{ __('Version 2') }} &nbsp;|&nbsp; {{ now()->format('F Y') }}
                </p>
            </main>
        </div>
    </body>
</html>
