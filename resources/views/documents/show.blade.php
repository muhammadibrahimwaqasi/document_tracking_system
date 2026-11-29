@php
    $tabs = [
        'details' => 'Details',
        'chain' => 'Tracking chain',
        'actions' => 'Actions',
        'remarks' => 'Remarks',
        'attachments' => 'Attachments',
    ];
    // After an error stay on Actions; after a successful action show the updated chain.
    $startTab = $errors->any() ? 'actions' : (session('tab') ?? (session('status') ? 'chain' : 'details'));
    $remarkMovements = $document->movements->filter(fn ($m) => filled($m->remark));
    $documentReports = $document->reports()->orderByDesc('id')->get();
    $backUrl = Auth::user()->hasRole('ri_operator', 'admin') ? route('documents.index') : route('dashboard');
    $actionLabels = [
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
@endphp

<x-app-layout>
    <x-slot name="header">
        <a href="{{ $backUrl }}" class="mb-2 inline-flex items-center gap-1.5 text-sm font-medium text-brand-700 hover:underline">
            <x-icon name="arrow-left" class="h-4 w-4" /> {{ __('Back to list') }}
        </a>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="font-mono text-2xl font-bold text-slate-900">{{ $document->barcode_id }}</h1>
                    <x-status-pill :status="$document->status" :awaiting="$document->awaiting_report" />
                </div>
                <p class="mt-1 text-sm text-slate-500">{{ $document->subject }}</p>
            </div>
            <a href="{{ route('documents.label', $document) }}"
               class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50">
                {{ __('Print label') }}
            </a>
        </div>
    </x-slot>

    <div class="space-y-4 px-4 py-6 sm:px-8">
        @if (session('status'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @error('workflow')
            <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">{{ $message }}</div>
        @enderror

        <div x-data="{ tab: '{{ $startTab }}' }" class="grid gap-6 lg:grid-cols-3">
            <div class="min-w-0 lg:col-span-2">
                <div class="card">
                    <!-- Tabs -->
                    <div class="flex gap-1 overflow-x-auto border-b border-slate-200 px-3" role="tablist">
                        @foreach ($tabs as $key => $label)
                            <button type="button" role="tab" @click="tab = '{{ $key }}'"
                                    :aria-selected="tab === '{{ $key }}'"
                                    :class="tab === '{{ $key }}' ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-500 hover:text-slate-700'"
                                    class="whitespace-nowrap border-b-2 px-4 py-3 text-sm font-medium transition">
                                {{ __($label) }}
                            </button>
                        @endforeach
                    </div>

                    <div class="p-5 sm:p-6">
                        <!-- Details -->
                        <div x-show="tab === 'details'" @if ($startTab !== 'details') x-cloak @endif>
                            <dl class="grid gap-x-6 gap-y-5 sm:grid-cols-2">
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Subject') }}</dt>
                                    <dd class="mt-1 text-sm text-slate-900">{{ $document->subject }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Source') }}</dt>
                                    <dd class="mt-1 text-sm text-slate-900">{{ $document->source }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Received on') }}</dt>
                                    <dd class="mt-1 text-sm text-slate-900">{{ $document->received_on?->format('d M Y') }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Case file') }}</dt>
                                    <dd class="mt-1 text-sm text-slate-900">
                                        @if ($document->caseFile)
                                            {{ $document->caseFile->file_no }} — {{ $document->caseFile->subject }}
                                            @if ($document->caseFile->concernOffice)
                                                <span class="block text-xs text-slate-500">{{ $document->caseFile->concernOffice->name }}</span>
                                            @endif
                                        @else
                                            —
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Registered by') }}</dt>
                                    <dd class="mt-1 text-sm text-slate-900">{{ $document->creator?->name ?? '—' }}</dd>
                                </div>
                                <div class="sm:col-span-2">
                                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Description') }}</dt>
                                    <dd class="mt-1 whitespace-pre-line text-sm text-slate-900">{{ $document->description ?: '—' }}</dd>
                                </div>
                            </dl>
                        </div>

                        <!-- Tracking chain -->
                        <div x-show="tab === 'chain'" @if ($startTab !== 'chain') x-cloak @endif>
                            @include('documents.partials.timeline', ['document' => $document])
                        </div>

                        <!-- Actions -->
                        <div x-show="tab === 'actions'" @if ($startTab !== 'actions') x-cloak @endif>
                            <div class="space-y-6">
                                @include('documents.partials.workflow-actions', ['document' => $document])
                                @include('documents.partials.report-actions', ['document' => $document])
                            </div>
                        </div>

                        <!-- Remarks -->
                        <div x-show="tab === 'remarks'" x-cloak>
                            @if ($remarkMovements->isEmpty())
                                <p class="text-sm text-slate-500">{{ __('No remarks yet.') }}</p>
                            @else
                                <ul class="space-y-4">
                                    @foreach ($remarkMovements as $m)
                                        <li class="rounded-lg border border-slate-200 p-4">
                                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                                                <span class="font-semibold text-slate-700">
                                                    {{ __($actionLabels[$m->action] ?? $m->action) }}:
                                                    {{ $m->from?->name ?? '-' }}@if ($m->to) <span class="inline-block rtl:rotate-180">&rarr;</span> {{ $m->to->name }}@endif
                                                </span>
                                                <span><span dir="ltr">{{ $m->sent_at?->format('d M Y H:i') }}</span> &middot; {{ $m->actor?->name ?? '-' }}</span>
                                            </div>
                                            <p class="mt-2 whitespace-pre-line text-sm text-slate-800">{{ $m->remark }}</p>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>

                        <!-- Attachments -->
                        <div x-show="tab === 'attachments'" x-cloak>
                            <div class="space-y-5">
                                <div>
                                    <h3 class="text-sm font-semibold text-slate-900">{{ __('Scanned document') }}</h3>
                                    @if ($document->scan_path)
                                        @php
                                            $scanExtension = strtolower(pathinfo($document->scan_path, PATHINFO_EXTENSION));
                                            $scanName = \App\Support\DownloadName::forDocument($document, $scanExtension);
                                        @endphp
                                        <div class="mt-2 flex flex-wrap gap-2">
                                            <a href="{{ route('documents.preview', $document) }}" target="_blank" rel="noopener"
                                               class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50">
                                                {{ __('Open in new tab') }}
                                            </a>
                                            <a href="{{ route('documents.scan', $document) }}"
                                               class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                                                <x-icon name="documents" class="h-5 w-5" /> {{ __('Download') }}
                                            </a>
                                        </div>
                                        <p class="mt-2 text-xs text-slate-500">{{ __('Downloaded as') }}: <span class="font-mono">{{ $scanName }}</span></p>
                                        @include('documents.partials.qr-copy', ['document' => $document])

                                        <div class="mt-3 overflow-hidden rounded-lg border border-slate-200 bg-slate-50">
                                            @if ($scanExtension === 'pdf')
                                                <iframe src="{{ route('documents.preview', $document) }}" title="{{ __('Document preview') }}" loading="lazy" class="h-[75vh] w-full"></iframe>
                                            @elseif (\App\Support\DownloadName::previewMime($scanExtension))
                                                <img src="{{ route('documents.preview', $document) }}" alt="{{ __('Document preview') }}" loading="lazy" class="mx-auto max-h-[75vh] w-auto">
                                            @else
                                                <p class="p-4 text-sm text-slate-500">{{ __('This file type cannot be previewed. Please download it.') }}</p>
                                            @endif
                                        </div>
                                        <p class="mt-2 text-xs text-slate-500">{{ __('If the preview does not appear on your phone, use Open in new tab.') }}</p>
                                    @else
                                        <p class="mt-2 text-sm text-slate-500">{{ __('No scan attached.') }}</p>
                                    @endif
                                </div>

                                <div>
                                    <h3 class="text-sm font-semibold text-slate-900">{{ __('Report files') }}</h3>
                                    @php $reportFiles = $documentReports->filter(fn ($r) => $r->file_path || $r->submitted_file_path); @endphp
                                    @if ($reportFiles->isEmpty())
                                        <p class="mt-2 text-sm text-slate-500">{{ __('No report files yet.') }}</p>
                                    @else
                                        <ul class="mt-2 divide-y divide-slate-100 rounded-lg border border-slate-200">
                                            @foreach ($reportFiles as $r)
                                                <li class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                                    <span class="text-slate-700">{{ $r->requested_from }}</span>
                                                    <a class="font-medium text-brand-700 hover:underline" href="{{ route('reports.download', $r) }}">{{ __('file') }}</a>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Side panel -->
            <aside class="space-y-6">
                <div class="card p-6 text-center">
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('QR label') }}</h2>
                    <img src="{{ route('documents.qr', $document) }}" alt="{{ __('QR code') }}" class="mx-auto mt-4 h-44 w-44">
                    <p class="mt-3 font-mono text-sm font-medium text-slate-900">{{ $document->barcode_id }}</p>
                </div>

                <div class="card p-6">
                    <dl class="space-y-4 text-sm">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Current office') }}</dt>
                            <dd class="mt-1 font-medium text-slate-900">{{ $document->currentOffice?->name ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('File no') }}</dt>
                            <dd class="mt-1 font-medium text-slate-900">{{ $document->caseFile?->file_no ?? '—' }}</dd>
                        </div>
                    </dl>
                </div>
            </aside>
        </div>
    </div>
</x-app-layout>
