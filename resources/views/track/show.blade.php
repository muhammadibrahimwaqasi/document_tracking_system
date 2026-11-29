<x-public-layout>
    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <h1 class="text-2xl font-bold text-slate-900">{{ __('Track document') }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ __('Tracking ID') }}: <span class="font-mono font-medium text-slate-700">{{ $barcode }}</span></p>

        @if ($document)
            <div class="mt-6 rounded-xl border border-brand-100 bg-brand-50 p-5">
                <div class="text-xs font-semibold uppercase tracking-wide text-brand-700">{{ __('Current status') }}</div>
                <div class="mt-1 text-lg font-semibold text-brand-900">{{ $stage }}</div>
                @if ($document->awaiting_report && $document->status !== 'closed')
                    <div class="mt-2 text-sm text-amber-700">{{ __('Awaiting a report from the concerned office.') }}</div>
                @endif
            </div>

            <dl class="mt-6 divide-y divide-slate-100 text-sm">
                <div class="flex justify-between py-3">
                    <dt class="text-slate-500">{{ __('Received on') }}</dt>
                    <dd class="font-medium text-slate-800">{{ \Illuminate\Support\Carbon::parse($document->received_on)->format('d M Y') }}</dd>
                </div>
                <div class="flex justify-between py-3">
                    <dt class="text-slate-500">{{ __('Last updated') }}</dt>
                    <dd class="font-medium text-slate-800">{{ $document->updated_at->format('d M Y, H:i') }}</dd>
                </div>
            </dl>

            <p class="mt-4 text-xs text-slate-500">{{ __('For more details, please contact the DC Office (R&I Branch).') }}</p>
        @else
            <div class="mt-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                {{ __('No document found for this ID. Please check the ID and try again.') }}
            </div>
        @endif
    </div>
    <p class="mt-5 text-center">
        <a href="{{ route('track.index') }}" class="text-sm font-medium text-brand-700 hover:underline">{{ __('Track another document') }}</a>
    </p>
</x-public-layout>
