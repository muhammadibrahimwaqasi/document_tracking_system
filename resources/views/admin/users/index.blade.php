@php
    $roleLabels = [
        'admin' => 'Administrator',
        'ri_operator' => 'R&I Operator',
        'officer' => 'Officer',
        'branch' => 'Branch User',
        'ac_mukh' => 'AC / Mukhtiarkar',
    ];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">{{ __('Offices & Users') }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ __('Manage offices, branches and user accounts') }}</p>
            </div>
            <a href="{{ route('admin.users.create') }}"
               class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-600 focus:ring-offset-2">
                <x-icon name="plus" class="h-5 w-5" /> {{ __('Add user') }}
            </a>
        </div>
    </x-slot>

    <div class="px-4 py-6 sm:px-8">
        @include('admin._tabs')

        @if (session('status'))
            <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif

        @if ($errors->has('user'))
            <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">{{ $errors->first('user') }}</div>
        @endif

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="table-th">{{ __('Name') }}</th>
                            <th class="table-th">{{ __('Email') }}</th>
                            <th class="table-th">{{ __('Office') }}</th>
                            <th class="table-th">{{ __('Role') }}</th>
                            <th class="table-th">{{ __('Status') }}</th>
                            <th class="table-th text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($users as $user)
                            <tr class="hover:bg-slate-50">
                                <td class="table-td whitespace-nowrap font-medium text-slate-900">{{ $user->name }}</td>
                                <td class="table-td whitespace-nowrap">{{ $user->email }}</td>
                                <td class="table-td whitespace-nowrap">{{ $user->office?->name ?? '—' }}</td>
                                <td class="table-td whitespace-nowrap">{{ __($roleLabels[$user->role] ?? $user->role) }}</td>
                                <td class="table-td whitespace-nowrap">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $user->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $user->is_active ? __('Active') : __('Inactive') }}
                                    </span>
                                </td>
                                <td class="table-td whitespace-nowrap text-right">
                                    <div class="inline-flex items-center gap-1">
                                        <a href="{{ route('admin.users.edit', $user) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"
                                           class="rounded-lg p-2 text-brand-700 hover:bg-brand-50">
                                            <x-icon name="edit" class="h-5 w-5" />
                                        </a>
                                        <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="inline"
                                              onsubmit="return confirm('{{ __('Delete this user?') }}')">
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
                                <td colspan="6" class="px-6 py-10 text-center text-slate-500">{{ __('No users found.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
