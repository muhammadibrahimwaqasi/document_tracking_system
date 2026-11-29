{{-- QR copy status and position (inside the Attachments tab) --}}
@php
    $canManageQr = auth()->user()->hasRole('ri_operator', 'admin');
    $qrStatus = $document->stamp_status;
    $hasQrCopy = $qrStatus === 'ready' && $document->stamped_path;
@endphp

<div class="mt-5 space-y-3 rounded-lg border border-slate-200 p-4">
    <h4 class="text-sm font-semibold text-slate-900">{{ __('QR copy') }}</h4>

    @if ($hasQrCopy)
        <p class="text-sm text-emerald-700">
            {{ __('QR copy ready. Preview, download and print use this copy.') }}
            ({{ __(\App\Services\QrStamper::label($document->stamp_position)) }})
        </p>
        <a href="{{ route('documents.scan', ['document' => $document, 'original' => 1]) }}" class="text-sm font-medium text-brand-700 hover:underline">{{ __('Download original') }}</a>
    @elseif ($qrStatus === 'pending')
        <p class="text-sm text-amber-700">{{ __('The QR copy is being prepared.') }}</p>
    @elseif ($qrStatus === 'failed')
        <p class="text-sm text-red-700">
            {{ __('The QR copy could not be created. The original file is unchanged.') }}
            @if ($document->stamp_error)
                <span class="block text-xs">{{ $document->stamp_error }}</span>
            @endif
        </p>
    @elseif ($qrStatus === 'unsupported')
        <p class="text-sm text-slate-600">{{ __('A QR code cannot be added to this file type yet. The original file is shown. Use the printed label instead.') }}</p>
    @else
        <p class="text-sm text-slate-600">{{ __('No QR copy has been created for this scan yet.') }}</p>
    @endif

    @if ($canManageQr && $qrStatus !== 'unsupported')
        <form method="POST" action="{{ route('documents.restamp', $document) }}" class="flex flex-wrap items-end gap-3">
            @csrf
            <div>
                <label for="qr_position_change" class="block text-xs font-medium text-slate-600">{{ __('QR code position') }}</label>
                <select id="qr_position_change" name="qr_position" class="mt-1 rounded-lg border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600">
                    @foreach (\App\Services\QrStamper::groupedLabels() as $group => $options)
                        <optgroup label="{{ __($group) }}">
                            @foreach ($options as $value => $label)
                                <option value="{{ $value }}" @selected($document->stamp_position === $value)>{{ __($label) }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                {{ $hasQrCopy ? __('Change position') : __('Create QR copy') }}
            </button>
        </form>
    @endif
</div>
