{{-- Used inside the Tracking chain tab: @include('documents.partials.timeline', ['document' => $document]) --}}
@php
    $labels = [
        'register' => 'Registered',
        'qr_restamped' => 'QR copy updated',
        'forward' => 'Forwarded',
        'return' => 'Returned',
        'report_request' => 'Report requested',
        'report_submitted' => 'Report submitted',
        'report_returned' => 'Report sent back',
        'report_received' => 'Report received',
        'report_cancelled' => 'Report request cancelled',
        'close' => 'Closed',
    ];
    $dotColors = [
        'register' => 'bg-brand-600',
        'qr_restamped' => 'bg-slate-400',
        'forward' => 'bg-brand-600',
        'return' => 'bg-amber-500',
        'report_request' => 'bg-purple-500',
        'report_submitted' => 'bg-purple-500',
        'report_returned' => 'bg-amber-500',
        'report_received' => 'bg-purple-500',
        'report_cancelled' => 'bg-slate-400',
        'close' => 'bg-slate-700',
    ];
    $movements = $document->movements()->with(['from', 'to'])->orderBy('id')->get();
    $actors = \App\Models\User::whereIn('id', $movements->pluck('acted_by')->unique())->pluck('name', 'id');
@endphp

<h3 class="mb-4 text-sm font-semibold text-slate-900">{{ __('Tracking chain') }}</h3>

<ol class="relative ms-3 space-y-6 border-s-2 border-slate-200">
    @foreach ($movements as $m)
        <li class="ms-6">
            <span class="absolute -start-[7px] mt-1.5 h-3 w-3 rounded-full ring-4 ring-white {{ $dotColors[$m->action] ?? 'bg-slate-400' }}"></span>

            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                <div class="text-sm font-semibold text-slate-900">
                    {{ __($labels[$m->action] ?? $m->action) }}
                    @if ($m->from || $m->to)
                        <span class="font-normal text-slate-500">:
                            {{ $m->from?->name ?? '-' }}@if ($m->to) <span class="inline-block rtl:rotate-180">&rarr;</span> {{ $m->to->name }}@endif
                        </span>
                    @endif
                </div>
                <div class="text-xs text-slate-500" dir="ltr">{{ $m->sent_at?->format('d M Y H:i') }}</div>
            </div>

            <div class="mt-0.5 text-xs text-slate-500">
                {{ $actors[$m->acted_by] ?? '-' }}
                {{-- Receipt only applies to real transfers (forward / return), not to report steps --}}
                @if ($m->to_office_id && in_array($m->action, ['forward', 'return']))
                    &middot;
                    @if ($m->received_at)
                        {{ __('Received:') }} <span dir="ltr">{{ $m->received_at->format('d M Y H:i') }}</span>
                    @else
                        <span class="font-medium text-red-600">{{ __('not received') }}</span>
                    @endif
                @endif
            </div>

            @if ($m->remark)
                <div class="mt-2 rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700">{{ $m->remark }}</div>
            @endif
        </li>
    @endforeach
</ol>
