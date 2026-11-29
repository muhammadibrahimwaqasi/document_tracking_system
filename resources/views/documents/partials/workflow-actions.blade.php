{{-- Used inside the Actions tab: @include('documents.partials.workflow-actions', ['document' => $document]) --}}
@inject('wf', 'App\Services\DocumentWorkflow')
@php
    $user = auth()->user();
    $pending = $wf->pending($document);
    $canReceive = $pending && $wf->canReceive($user, $pending);
    $blocked = $wf->canForward($document, $user);
    $targets = $blocked === null ? \App\Support\ForwardRules::targetsFor($user->office, $document) : collect();
    $order = \App\Support\ForwardRules::groupOrder();
    $grouped = $targets
        ->groupBy(fn ($t) => \App\Support\ForwardRules::groupLabel($t))
        ->sortBy(fn ($offices, $label) => array_search($label, $order));
    $isHolder = $user->office_id && (int) $document->current_office_id === (int) $user->office_id;
@endphp

<div class="space-y-4">
    @if ($canReceive)
        <form method="POST" action="{{ route('workflow.receive', $document) }}" class="space-y-3 rounded-lg border border-emerald-200 bg-emerald-50 p-4">
            @csrf
            <p class="text-sm text-emerald-900">{{ __('This document was sent to your office and has not been received yet.') }}</p>
            <button class="rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-600 focus:ring-offset-2">{{ __('Receive') }}</button>
        </form>
    @elseif ($blocked === null)
        @if ($targets->isEmpty())
            <p class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">{{ __('No office with an active user is available to send this to.') }}</p>
        @else
            <form method="POST" action="{{ route('workflow.forward', $document) }}" class="space-y-4">
                @csrf
                <h3 class="text-sm font-semibold text-slate-900">{{ __('Forward document') }}</h3>
                <div>
                    <label for="to_office_id" class="block text-sm font-medium text-slate-700">{{ __('Send to') }}</label>
                    <select id="to_office_id" name="to_office_id" class="mt-1.5 w-full rounded-lg border-slate-300 py-2.5 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600" required>
                        <option value="">{{ __('-- choose --') }}</option>
                        @foreach ($grouped as $group => $offices)
                            <optgroup label="{{ __($group) }}">
                                @foreach ($offices as $t)
                                    <option value="{{ $t->id }}" @selected(old('to_office_id') == $t->id)>{{ $t->name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @error('to_office_id') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="remark" class="block text-sm font-medium text-slate-700">{{ __('Remark / description') }}</label>
                    <textarea id="remark" name="remark" rows="3" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600" required>{{ old('remark') }}</textarea>
                    @error('remark') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <button class="rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-600 focus:ring-offset-2">{{ __('Forward') }}</button>
            </form>
        @endif
    @elseif ($isHolder)
        <p class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">{{ $blocked }}</p>
    @else
        <p class="text-sm text-slate-500">{{ __('This document is not with your office right now.') }}</p>
    @endif
</div>
