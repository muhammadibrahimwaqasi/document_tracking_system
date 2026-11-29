@php
    $statusLabels = [
        'registered' => 'Registered',
        'filed' => 'Filed',
        'with_dc' => 'With DC',
        'with_officer' => 'With officer',
        'with_branch' => 'With branch',
        'with_ac_mukh' => 'With AC / Mukhtiarkar',
        'closed' => 'Closed',
    ];
    $filtered = request()->filled('search') || request()->filled('status') || request()->filled('office');
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">{{ __('Documents') }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ __('Search and filter all documents you can see') }}</p>
            </div>
            <a href="{{ route('documents.create') }}"
               class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-600 focus:ring-offset-2">
                <x-icon name="file-plus" class="h-5 w-5" /> {{ __('New document') }}
            </a>
        </div>
    </x-slot>

    <div class="space-y-4 px-4 py-6 sm:px-8">
        @if (session('status'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif

        <form method="GET" action="{{ route('documents.index') }}" class="card flex flex-wrap items-end gap-3 p-4">
            <div class="min-w-64 flex-1">
                <x-input-label for="search" :value="__('Search')" />
                <div class="relative mt-1.5">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400"><x-icon name="search" class="h-5 w-5" /></span>
                    <x-text-input id="search" name="search" type="text" class="block w-full py-2.5 pl-10"
                                  :value="request('search')" :placeholder="__('Barcode, subject, source or file no')" />
                </div>
            </div>

            <div>
                <x-input-label for="status" :value="__('Status')" />
                <select id="status" name="status" class="mt-1.5 block rounded-lg border-slate-300 py-2.5 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ __($statusLabels[$status] ?? $status) }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <x-input-label for="office" :value="__('Office')" />
                <select id="office" name="office" class="mt-1.5 block rounded-lg border-slate-300 py-2.5 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600">
                    <option value="">{{ __('All offices') }}</option>
                    @foreach ($offices as $officeId => $officeName)
                        <option value="{{ $officeId }}" @selected((string) request('office') === (string) $officeId)>{{ $officeName }}</option>
                    @endforeach
                </select>
            </div>

            <x-primary-button class="py-2.5">{{ __('Search') }}</x-primary-button>

            @if ($filtered)
                <a href="{{ route('documents.index') }}" class="py-2.5 text-sm font-medium text-slate-600 hover:text-slate-900">{{ __('Clear') }}</a>
            @endif
        </form>

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="table-th">{{ __('Barcode') }}</th>
                            <th class="table-th">{{ __('Subject') }}</th>
                            <th class="table-th">{{ __('File no') }}</th>
                            <th class="table-th">{{ __('Status') }}</th>
                            <th class="table-th">{{ __('Current office') }}</th>
                            <th class="table-th">{{ __('Received') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($documents as $document)
                            <tr class="hover:bg-slate-50">
                                <td class="table-td whitespace-nowrap font-mono font-medium">
                                    <a href="{{ route('documents.show', $document) }}" class="text-brand-700 hover:underline">{{ $document->barcode_id }}</a>
                                </td>
                                <td class="table-td">
                                    <div class="font-medium text-slate-900">{{ $document->subject }}</div>
                                    <div class="text-xs text-slate-500">{{ $document->source }}</div>
                                </td>
                                <td class="table-td whitespace-nowrap">{{ $document->caseFile?->file_no ?? '—' }}</td>
                                <td class="table-td"><x-status-pill :status="$document->status" :awaiting="$document->awaiting_report" /></td>
                                <td class="table-td whitespace-nowrap">{{ $document->currentOffice?->name ?? '—' }}</td>
                                <td class="table-td whitespace-nowrap">{{ $document->received_on?->format('d M Y') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-10 text-center text-slate-500">{{ __('No documents found.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div>{{ $documents->links() }}</div>
    </div>
</x-app-layout>
