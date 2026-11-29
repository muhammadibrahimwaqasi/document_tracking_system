{{-- Used inside the Actions tab, after workflow-actions: @include('documents.partials.report-actions', ['document' => $document]) --}}
@inject('rw', 'App\Services\ReportWorkflow')
@php
    $user = auth()->user();
    $reports = \App\Models\Report::where('document_id', $document->id)->orderByDesc('id')->get();
    $open = $reports->first(fn ($r) => $r->isOpen());
    $canAsk = $rw->canRequestReport($document, $user) === null;
    $canReceiveReport = $rw->canReceiveReport($document, $user) === null;
    $canAccept = $rw->canAcceptReport($document, $user) === null;
    $canCancel = $rw->canCancelReport($document, $user) === null;
    $canSubmit = $rw->canSubmitReport($document, $user) === null;
    $canClose = $rw->canClose($document, $user) === null;

    $order = \App\Support\ForwardRules::groupOrder();
    $reportTargets = ($canAsk && $user->office)
        ? \App\Support\ForwardRules::reportTargetsFor($user->office)
            ->groupBy(fn ($o) => \App\Support\ForwardRules::groupLabel($o))
            ->sortBy(fn ($offices, $label) => array_search($label, $order))
        : collect();

    $field = 'mt-1.5 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600';
@endphp

@if ($canAsk || $canReceiveReport || $canAccept || $canCancel || $canSubmit || $reports->isNotEmpty() || $document->awaiting_report)
    <div class="space-y-5 border-t border-slate-100 pt-6">
        <h3 class="text-sm font-semibold text-slate-900">{{ __('Reports') }}</h3>

        {{-- Banner for the open report --}}
        @if ($document->awaiting_report && $open)
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                @if ($open->isInternal())
                    @if ($open->isSubmitted())
                        <strong>{{ __(':office has submitted the report. Please review it.', ['office' => $open->requested_from]) }}</strong>
                    @else
                        <strong>{{ __('Waiting for :office to submit the report.', ['office' => $open->requested_from]) }}</strong>
                    @endif
                @else
                    <strong>{{ __('Awaiting report:') }}</strong> {{ $open->requested_from }}
                @endif
                @if ($open->purpose)<div class="mt-1">{{ $open->purpose }}</div>@endif
                <div class="mt-1 text-xs">{{ __('The document cannot move on until the report arrives.') }}</div>
            </div>
        @endif

        {{-- The requested office submits its report --}}
        @if ($canSubmit)
            <form method="POST" action="{{ route('reports.submit', $document) }}" enctype="multipart/form-data" class="space-y-3 rounded-lg border border-slate-200 p-4">
                @csrf
                <p class="text-sm font-medium text-slate-800">{{ __('Report requested from your office') }}</p>
                <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" class="block text-sm text-slate-600">
                @error('file') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                <textarea name="note" rows="3" class="{{ $field }}" placeholder="{{ __('Write the report or a note') }}">{{ old('note') }}</textarea>
                @error('note') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                <button class="rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">{{ __('Submit report') }}</button>
            </form>
        @endif

        {{-- The requesting office reviews a submitted report --}}
        @if ($canAccept && $open)
            <div class="space-y-3 rounded-lg border border-slate-200 p-4">
                <p class="text-sm font-medium text-slate-800">{{ __('Review the submitted report') }}</p>
                @if ($open->submitted_note)
                    <p class="text-sm text-slate-700"><span class="text-slate-500">{{ __('Submitted note:') }}</span> {{ $open->submitted_note }}</p>
                @endif
                @if ($open->submitted_file_path)
                    <a class="text-sm font-medium text-brand-700 hover:underline" href="{{ route('reports.download', $open) }}">{{ __('file') }}</a>
                @endif

                <form method="POST" action="{{ route('reports.accept', $document) }}" class="space-y-2">
                    @csrf
                    <textarea name="note" rows="2" class="{{ $field }}" placeholder="{{ __('Note (optional)') }}"></textarea>
                    <button class="rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">{{ __('Accept report') }}</button>
                </form>

                <details>
                    <summary class="cursor-pointer text-sm font-medium text-slate-700">{{ __('Send back for correction') }}</summary>
                    <form method="POST" action="{{ route('reports.return', $document) }}" class="mt-3 space-y-2">
                        @csrf
                        <textarea name="return_remark" rows="2" required class="{{ $field }}" placeholder="{{ __('What needs to be corrected?') }}">{{ old('return_remark') }}</textarea>
                        @error('return_remark') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                        <button class="rounded-lg bg-amber-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-amber-700">{{ __('Send back') }}</button>
                    </form>
                </details>
            </div>
        @endif

        {{-- A report from outside the system arrived --}}
        @if ($canReceiveReport)
            <form method="POST" action="{{ route('reports.receive', $document) }}" enctype="multipart/form-data" class="space-y-3 rounded-lg border border-slate-200 p-4">
                @csrf
                <p class="text-sm font-medium text-slate-800">{{ __('Report received?') }}</p>
                <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" class="block text-sm text-slate-600">
                @error('file') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                <textarea name="note" rows="2" class="{{ $field }}" placeholder="{{ __('Note (optional)') }}">{{ old('note') }}</textarea>
                @error('note') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                <button class="rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">{{ __('Receive report') }}</button>
            </form>
        @endif

        {{-- Request a report --}}
        @if ($canAsk)
            <details class="rounded-lg border border-slate-200 p-4">
                <summary class="cursor-pointer text-sm font-medium text-slate-800">{{ __('Request report') }}</summary>
                <form method="POST" action="{{ route('reports.ask', $document) }}" class="mt-3 space-y-3">
                    @csrf
                    <div>
                        <label class="block text-sm text-slate-700">{{ __('Office in the system (optional)') }}</label>
                        <select name="requested_from_office_id" class="{{ $field }}">
                            <option value="">{{ __('-- no office (outside the system) --') }}</option>
                            @foreach ($reportTargets as $group => $offices)
                                <optgroup label="{{ __($group) }}">
                                    @foreach ($offices as $o)
                                        <option value="{{ $o->id }}" @selected(old('requested_from_office_id') == $o->id)>{{ $o->name }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </div>
                    <input name="requested_from" value="{{ old('requested_from') }}" maxlength="255"
                           placeholder="{{ __('Or name someone outside the system') }}" class="{{ $field }}">
                    @error('requested_from') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    <textarea name="purpose" rows="2" class="{{ $field }}" placeholder="{{ __('Purpose (optional)') }}">{{ old('purpose') }}</textarea>
                    @error('purpose') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    <button class="rounded-lg bg-amber-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-amber-700">{{ __('Request report') }}</button>
                </form>
            </details>
        @endif

        {{-- Withdraw an open report request --}}
        @if ($canCancel)
            <details class="rounded-lg border border-slate-200 p-4">
                <summary class="cursor-pointer text-sm font-medium text-slate-800">{{ __('Cancel report request') }}</summary>
                <form method="POST" action="{{ route('reports.cancel', $document) }}" class="mt-3 space-y-3">
                    @csrf
                    <textarea name="cancel_remark" rows="2" required class="{{ $field }}" placeholder="{{ __('Reason for cancelling') }}">{{ old('cancel_remark') }}</textarea>
                    @error('cancel_remark') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    <button class="rounded-lg bg-slate-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-slate-800">{{ __('Cancel report request') }}</button>
                </form>
            </details>
        @endif

        @if ($reports->isNotEmpty())
            <div>
                <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Report history') }}</p>
                <ul class="space-y-1 text-sm text-slate-700">
                    @foreach ($reports as $r)
                        <li>
                            {{ $r->requested_from }}:
                            @if ($r->cancelled_at)
                                {{ __('cancelled') }}
                            @elseif ($r->received_at)
                                {{ __('received :time', ['time' => $r->received_at->format('d M Y H:i')]) }}
                            @elseif ($r->isSubmitted())
                                {{ __('submitted, waiting for review') }}
                            @else
                                {{ __('pending') }}
                            @endif
                            @if ($r->file_path || $r->submitted_file_path)
                                <a class="font-medium text-brand-700 hover:underline" href="{{ route('reports.download', $r) }}">{{ __('file') }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
@endif

{{-- Closing the document --}}
@if ($canClose)
    <details class="rounded-lg border border-slate-200 p-4">
        <summary class="cursor-pointer text-sm font-medium text-slate-800">{{ __('Close document') }}</summary>
        <form method="POST" action="{{ route('workflow.close', $document) }}" class="mt-3 space-y-3">
            @csrf
            <textarea name="close_remark" rows="2" required class="{{ $field }}" placeholder="{{ __('Closing remark') }}">{{ old('close_remark') }}</textarea>
            @error('close_remark') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            <button class="rounded-lg bg-red-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-red-700">{{ __('Close') }}</button>
        </form>
    </details>
@endif
