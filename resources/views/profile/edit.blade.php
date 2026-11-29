@php
    $roleLabels = [
        'admin' => 'Administrator',
        'ri_operator' => 'R&I Operator',
        'officer' => 'Officer',
        'branch' => 'Branch User',
        'ac_mukh' => 'AC / Mukhtiarkar',
    ];
    $initials = collect(preg_split('/\s+/', trim($user->name)))
        ->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-2xl font-bold text-slate-900">{{ __('My profile') }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ __('Manage your account settings') }}</p>
    </x-slot>

    <div class="px-4 py-6 sm:px-8">
        <div class="mx-auto grid max-w-5xl gap-6 lg:grid-cols-3">
            <aside class="card h-fit p-6 text-center">
                <div class="mx-auto flex h-20 w-20 items-center justify-center rounded-full bg-brand-100 text-2xl font-bold text-brand-800">{{ $initials }}</div>
                <h2 class="mt-4 text-lg font-semibold text-slate-900">{{ $user->name }}</h2>
                <p class="text-sm text-slate-500">{{ $user->email }}</p>
                <dl class="mt-5 space-y-3 border-t border-slate-100 pt-5 text-left text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ __('Role') }}</dt>
                        <dd class="font-medium text-slate-900">{{ __($roleLabels[$user->role] ?? $user->role) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ __('Office') }}</dt>
                        <dd class="font-medium text-slate-900">{{ $user->office?->name ?? '—' }}</dd>
                    </div>
                </dl>
            </aside>

            <div class="space-y-6 lg:col-span-2">
                <div class="card p-6 sm:p-8">
                    <div class="max-w-xl">
                        @include('profile.partials.update-profile-information-form')
                    </div>
                </div>

                <div class="card p-6 sm:p-8">
                    <div class="max-w-xl">
                        @include('profile.partials.update-password-form')
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
