@php
    $typeLabels = [
        'dc' => 'DC',
        'ri' => 'R&I Branch',
        'adc' => 'ADC',
        'acr' => 'ACR',
        'hq' => 'Mukh (HQ)',
        'branch' => 'Branch',
        'ac' => 'Assistant Commissioner',
        'mukh' => 'Mukhtiarkar',
    ];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">{{ __('Offices & Users') }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ __('Manage offices, branches and user accounts') }}</p>
            </div>
            <a href="{{ route('admin.offices.create') }}"
               class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-600 focus:ring-offset-2">
                <x-icon name="plus" class="h-5 w-5" /> {{ __('Add office') }}
            </a>
        </div>
    </x-slot>

    <div class="px-4 py-6 sm:px-8">
        @include('admin._tabs')

        @if (session('status'))
            <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="table-th">{{ __('Office') }}</th>
                            <th class="table-th">{{ __('Type') }}</th>
                            <th class="table-th">{{ __('Parent') }}</th>
                            <th class="table-th">{{ __('Status') }}</th>
                            <th class="table-th text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($rows as $row)
                            @php($office = $row['office'])
                            <tr class="hover:bg-slate-50">
                                <td class="table-td whitespace-nowrap font-medium text-slate-900">
                                    <span style="padding-inline-start: {{ $row['depth'] * 20 }}px">
                                        @if ($row['depth'] > 0)
                                            <span class="text-slate-400">&rsaquo;</span>
                                        @endif
                                        {{ $office->name }}
                                    </span>
                                </td>
                                <td class="table-td whitespace-nowrap">{{ __($typeLabels[$office->type] ?? $office->type) }}</td>
                                <td class="table-td whitespace-nowrap">{{ $office->parent?->name ?? '—' }}</td>
                                <td class="table-td whitespace-nowrap">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $office->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $office->is_active ? __('Active') : __('Inactive') }}
                                    </span>
                                </td>
                                <td class="table-td whitespace-nowrap text-right">
                                    <div class="inline-flex items-center gap-1">
                                        <a href="{{ route('admin.offices.edit', $office) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"
                                           class="rounded-lg p-2 text-brand-700 hover:bg-brand-50">
                                            <x-icon name="edit" class="h-5 w-5" />
                                        </a>
                                        <form method="POST" action="{{ route('admin.offices.destroy', $office) }}" class="inline"
                                              onsubmit="return confirm('{{ __('Delete this office?') }}')">
                                            @csrf
                                            @method('delete')
                                            <button type="submit" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"
                                                    class="rounded-lg p-2 text-red-600 hover:bg-red-50">
                                                <x-icon name="trash" class="h-5 w-5" />
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-10 text-center text-slate-500">{{ __('No offices found.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <p class="mt-4 text-sm text-slate-500">
            {{ __('To keep the history of a branch, set it to inactive instead of deleting it.') }}
        </p>
    </div>
</x-app-layout>
