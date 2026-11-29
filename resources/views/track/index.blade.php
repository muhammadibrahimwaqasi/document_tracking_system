<x-public-layout>
    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <h1 class="text-2xl font-bold text-slate-900">{{ __('Track document') }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ __('Enter the document ID or the full tracking link to check its status.') }}</p>

        <form method="GET" action="{{ route('track.index') }}" class="mt-6 flex flex-col gap-3 sm:flex-row">
            <input type="text" name="id" value="{{ $old }}" required maxlength="300" autofocus autocomplete="off"
                   placeholder="{{ __('Enter ID or tracking link') }}"
                   aria-label="{{ __('Document ID or tracking link') }}"
                   class="w-full rounded-lg border-slate-300 py-2.5 text-sm shadow-sm placeholder:text-slate-500 focus:border-brand-600 focus:ring-brand-600">
            <button class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-brand-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-600 focus:ring-offset-2">
                <x-icon name="search" class="h-5 w-5" /> {{ __('Track') }}
            </button>
        </form>

        @if ($error)
            <p class="mt-3 text-sm text-red-600">{{ $error }}</p>
        @endif

        <p class="mt-4 text-xs text-slate-500">{{ __('Example: DC-2026-000001') }}</p>
    </div>
</x-public-layout>
