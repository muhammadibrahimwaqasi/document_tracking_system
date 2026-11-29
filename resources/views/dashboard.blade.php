@php
    // key => [label, icon, card classes, icon classes, number classes]
    $cardStyles = [
        'receive_pending' => ['Pending receipt', 'inbox', 'border-orange-100 bg-orange-50', 'bg-orange-100 text-orange-600', 'text-orange-700'],
        'held' => ['With me', 'user-check', 'border-sky-100 bg-sky-50', 'bg-sky-100 text-sky-600', 'text-sky-700'],
        'awaiting_report' => ['Awaiting report', 'clock', 'border-purple-100 bg-purple-50', 'bg-purple-100 text-purple-600', 'text-purple-700'],
        'report_tasks' => ['Reports to submit', 'upload', 'border-rose-100 bg-rose-50', 'bg-rose-100 text-rose-600', 'text-rose-700'],
        'report_review' => ['Reports to review', 'clipboard-check', 'border-emerald-100 bg-emerald-50', 'bg-emerald-100 text-emerald-600', 'text-emerald-700'],
        'forwarded' => ['Sent onward', 'send', 'border-blue-100 bg-blue-50', 'bg-blue-100 text-blue-600', 'text-blue-700'],
        'total' => ['Total received', 'layers', 'border-slate-200 bg-slate-50', 'bg-slate-200 text-slate-600', 'text-slate-700'],
    ];
    $viewAllUrl = Auth::user()->hasRole('ri_operator', 'admin') ? route('documents.index') : route('dashboard.list', 'total');
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-2xl font-bold text-slate-900">{{ __('Dashboard') }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ __('Welcome back, :name', ['name' => Auth::user()->name]) }}</p>
    </x-slot>

    <div class="space-y-8 px-4 py-6 sm:px-8">
        @if ($cards)
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ($cardStyles as $key => [$label, $icon, $cardClass, $iconClass, $numberClass])
                    <a href="{{ route('dashboard.list', $key) }}"
                       class="group block rounded-xl border p-5 transition hover:shadow-md focus:outline-none focus:ring-2 focus:ring-brand-600 {{ $cardClass }}">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium text-slate-700">{{ __($label) }}</span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-full {{ $iconClass }}">
                                <x-icon :name="$icon" class="h-5 w-5" />
                            </span>
                        </div>
                        <div class="mt-3 text-3xl font-bold {{ $numberClass }}">{{ $cards[$key] ?? 0 }}</div>
                    </a>
                @endforeach
            </div>
        @else
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                {{ __('Your office is not set. Please contact the admin.') }}
            </div>
        @endif

        <!-- Recent documents -->
        <section class="card overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <h2 class="text-base font-semibold text-slate-900">{{ __('Recent documents') }}</h2>
                <a href="{{ $viewAllUrl }}" class="text-sm font-medium text-brand-700 hover:underline">{{ __('View all') }}</a>
            </div>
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
                        @forelse ($recent as $doc)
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
                            <tr><td class="table-td text-slate-500" colspan="5">{{ __('No documents yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @if ($isDc)
            <!-- Office summary (DC only) -->
            <section class="card overflow-hidden">
                <div class="border-b border-slate-100 px-5 py-4">
                    <h2 class="text-base font-semibold text-slate-900">{{ __('Office summary') }}</h2>
                    <p class="text-sm text-slate-500">{{ __('Documents held by each office') }}</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="table-th">{{ __('Office') }}</th>
                                <th class="table-th">{{ __('Held') }}</th>
                                <th class="table-th">{{ __('Pending receipt') }}</th>
                                <th class="table-th">{{ __('More than :hours hours', ['hours' => $hours]) }}</th>
                                <th class="table-th">{{ __('Oldest (days)') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($rows as $row)
                                <tr class="hover:bg-slate-50">
                                    <td class="table-td font-medium">
                                        <a class="text-brand-700 hover:underline"
                                           href="{{ route('dashboard.list', ['filter' => 'office', 'office' => $row->id]) }}">{{ $row->name }}</a>
                                    </td>
                                    <td class="table-td">{{ $row->held }}</td>
                                    <td class="table-td">{{ (int) $row->unreceived }}</td>
                                    <td class="table-td">
                                        @if ((int) $row->overdue > 0)
                                            <span class="inline-flex min-w-[1.75rem] justify-center rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700">{{ (int) $row->overdue }}</span>
                                        @else
                                            <span class="inline-flex min-w-[1.75rem] justify-center rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700">0</span>
                                        @endif
                                    </td>
                                    <td class="table-td">{{ (int) \Carbon\Carbon::parse($row->oldest_sent)->diffInDays(now()) }}</td>
                                </tr>
                            @empty
                                <tr><td class="table-td text-slate-500" colspan="5">{{ __('No documents yet.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
</x-app-layout>
