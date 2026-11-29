@props(['status', 'awaiting' => false])

@php
    $map = [
        'registered' => ['Registered', 'bg-slate-100 text-slate-700'],
        'filed' => ['Filed', 'bg-slate-100 text-slate-700'],
        'with_dc' => ['With DC', 'bg-emerald-100 text-emerald-800'],
        'with_officer' => ['With officer', 'bg-blue-100 text-blue-800'],
        'with_branch' => ['With branch', 'bg-sky-100 text-sky-800'],
        'with_ac_mukh' => ['With AC / Mukhtiarkar', 'bg-violet-100 text-violet-800'],
        'closed' => ['Closed', 'bg-slate-200 text-slate-700'],
    ];
    [$label, $classes] = $map[$status] ?? [ucfirst(str_replace('_', ' ', (string) $status)), 'bg-slate-100 text-slate-700'];
@endphp

<span class="inline-flex flex-wrap items-center gap-1">
    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $classes }}">{{ __($label) }}</span>
    @if ($awaiting && $status !== 'closed')
        <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">{{ __('Awaiting report') }}</span>
    @endif
</span>
