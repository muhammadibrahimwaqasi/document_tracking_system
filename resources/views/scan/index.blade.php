<x-app-layout>
    <x-slot name="header">
        <h1 class="text-2xl font-bold text-slate-900">{{ __('Scan document') }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ __('Scan a barcode or QR code, or type the document ID') }}</p>
    </x-slot>

    <div class="px-4 py-6 sm:px-8">
        <div class="mx-auto max-w-2xl space-y-5">
            <form method="POST" action="{{ route('scan.lookup') }}" class="card p-6 sm:p-8">
                @csrf
                <div class="flex justify-center text-brand-600">
                    <x-icon name="scan" class="h-14 w-14" />
                </div>

                <label for="code" class="mt-5 block text-sm font-medium text-slate-700">{{ __('Scan the barcode or type the ID') }}</label>
                <div class="mt-1.5 flex flex-col gap-3 sm:flex-row">
                    <input id="code" name="code" type="text" value="{{ old('code') }}" autofocus autocomplete="off"
                           placeholder="{{ __('Scan or enter ID (e.g. DC-2026-000001)') }}"
                           class="w-full rounded-lg border-slate-300 py-2.5 text-sm shadow-sm placeholder:text-slate-500 focus:border-brand-600 focus:ring-brand-600">
                    <button class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-brand-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-600 focus:ring-offset-2">
                        <x-icon name="search" class="h-5 w-5" /> {{ __('Open') }}
                    </button>
                </div>
                @error('code') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
            </form>

            <div class="card p-6 sm:p-8">
                <p class="text-sm text-slate-600">{{ __('Or use the camera (works on HTTPS or localhost only)') }}</p>
                <button type="button" id="cam-btn"
                        class="mt-3 inline-flex w-full items-center justify-center gap-2 rounded-lg border border-brand-200 bg-brand-50 px-5 py-3 text-sm font-semibold text-brand-800 hover:bg-brand-100 focus:outline-none focus:ring-2 focus:ring-brand-600 focus:ring-offset-2">
                    <x-icon name="scan" class="h-5 w-5" /> {{ __('Scan with camera') }}
                </button>
                <div id="reader" class="mt-4"></div>
            </div>

            <div class="rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900">
                {{ __('You can scan the full tracking link from a QR code or just the document ID.') }}
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <script>
        document.getElementById('cam-btn').addEventListener('click', async () => {
            const reader = new Html5Qrcode('reader');
            let done = false;
            try {
                await reader.start({ facingMode: 'environment' }, { fps: 10, qrbox: 250 }, async (text) => {
                    if (done) return;
                    done = true;
                    await reader.stop();
                    const input = document.getElementById('code');
                    input.value = text;
                    input.form.submit();
                });
            } catch (e) {
                alert('Could not start the camera: ' + e);
            }
        });
    </script>
</x-app-layout>
