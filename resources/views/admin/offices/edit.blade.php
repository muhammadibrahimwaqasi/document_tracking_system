<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('admin.offices.index') }}" class="mb-2 inline-flex items-center gap-1.5 text-sm font-medium text-brand-700 hover:underline">
            <x-icon name="arrow-left" class="h-4 w-4" /> {{ __('Back to offices') }}
        </a>
        <h1 class="text-2xl font-bold text-slate-900">{{ __('Edit office') }}: {{ $office->name }}</h1>
    </x-slot>

    <div class="px-4 py-6 sm:px-8">
        <form method="POST" action="{{ route('admin.offices.update', $office) }}" class="card mx-auto max-w-3xl space-y-6 p-6 sm:p-8">
            @csrf
            @method('patch')
            @include('admin.offices._form')

            <div class="flex items-center justify-end gap-3">
                <a href="{{ route('admin.offices.index') }}"
                   class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50">{{ __('Cancel') }}</a>
                <x-primary-button class="px-6">{{ __('Update') }}</x-primary-button>
            </div>
        </form>
    </div>
</x-app-layout>
