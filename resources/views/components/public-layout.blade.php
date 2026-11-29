<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ __('Track a document') }} | DC Tracker</title>
        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
        <link rel="icon" type="image/png" href="{{ asset('images/favicon-32.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-slate-800 antialiased">
        <div class="flex min-h-screen flex-col bg-gradient-to-b from-brand-50 via-white to-white">
            <header class="mx-auto flex w-full max-w-5xl items-center gap-3 px-6 py-5">
                <x-brand-logo variant="green" class="h-11 w-11" />
                <div class="leading-tight">
                    <div class="text-lg font-bold text-brand-900">DC Tracker</div>
                    <div class="text-xs text-slate-500">{{ __('Document Tracking System') }}</div>
                </div>
            </header>

            <main class="mx-auto w-full max-w-xl flex-1 px-6 py-8">
                {{ $slot }}
            </main>

            <div class="pointer-events-none mt-auto">
                <img src="{{ asset('images/skyline.webp') }}" alt="" class="w-full select-none" loading="lazy">
            </div>
            <footer class="bg-white px-6 py-4 text-center text-xs text-slate-500">
                DC Tracker &middot; {{ __('DC Office') }}
            </footer>
        </div>
    </body>
</html>
