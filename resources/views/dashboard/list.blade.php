<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="mb-2 inline-flex items-center gap-1.5 text-sm font-medium text-brand-700 hover:underline">
            <x-icon name="arrow-left" class="h-4 w-4" /> {{ __('Back to dashboard') }}
        </a>
        <h1 class="text-2xl font-bold text-slate-900">{{ $title }}</h1>
    </x-slot>

    <div class="px-4 py-6 sm:px-8">
        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="table-th">{{ __('ID') }}</th>
                            <th class="table-th">{{ __('Subject') }}</th>
                            <th class="table-th">{{ __('Source') }}</th>
                            <th class="table-th">{{ __('Status') }}</th>
                            <th class="table-th">{{ __('Currently with') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($documents as $doc)
                            <tr class="hover:bg-slate-50">
                                <td class="table-td whitespace-nowrap font-medium">
                                    <a class="text-brand-700 hover:underline" href="{{ route('documents.show', $doc) }}">{{ $doc->barcode_id }}</a>
                                </td>
                                <td class="table-td">{{ $doc->subject }}</td>
                                <td class="table-td">{{ $doc->source }}</td>
                                <td class="table-td"><x-status-pill :status="$doc->status" :awaiting="$doc->awaiting_report" /></td>
                                <td class="table-td">{{ $offices[$doc->current_office_id] ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr><td class="table-td text-slate-500" colspan="5">{{ __('No documents.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-4">{{ $documents->links() }}</div>
    </div>
</x-app-layout>
