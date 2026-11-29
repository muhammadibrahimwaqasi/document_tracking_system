<x-app-layout>
    <x-slot name="header">
        <h1 class="text-2xl font-bold text-slate-900">{{ __('New document') }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ __('Register a letter or application received at the R&I Branch') }}</p>
    </x-slot>

    <div class="px-4 py-6 sm:px-8">
        <form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data" class="mx-auto max-w-4xl space-y-6"
              x-data="documentUpload()" @submit.prevent="send($event)">
            @csrf

            <!-- Document details -->
            <section class="card p-6">
                <h2 class="text-base font-semibold text-slate-900">{{ __('Document details') }}</h2>

                <div class="mt-5 grid gap-5 sm:grid-cols-2">
                    <div>
                        <x-input-label for="subject" :value="__('Subject').' *'" />
                        <x-text-input id="subject" name="subject" type="text" class="mt-1.5 block w-full py-2.5" :value="old('subject')"
                                      required autofocus :placeholder="__('Enter subject')" />
                        <x-input-error :messages="$errors->get('subject')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="source" :value="__('Source (who sent it)').' *'" />
                        <x-text-input id="source" name="source" type="text" class="mt-1.5 block w-full py-2.5" :value="old('source')"
                                      required :placeholder="__('Enter source')" />
                        <x-input-error :messages="$errors->get('source')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="received_on" :value="__('Received on').' *'" />
                        <x-text-input id="received_on" name="received_on" type="date" class="mt-1.5 block w-full py-2.5"
                                      :value="old('received_on', now()->toDateString())" required />
                        <x-input-error :messages="$errors->get('received_on')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="description" :value="__('Description')" />
                        <textarea id="description" name="description" rows="3" placeholder="{{ __('Enter description') }}"
                                  class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm shadow-sm placeholder:text-slate-500 focus:border-brand-600 focus:ring-brand-600">{{ old('description') }}</textarea>
                        <x-input-error :messages="$errors->get('description')" class="mt-2" />
                    </div>
                </div>
            </section>

            <!-- Case file -->
            <section class="card p-6" x-data="{ mode: '{{ old('new_case_file_file_no') ? 'new' : 'existing' }}' }">
                <h2 class="text-base font-semibold text-slate-900">{{ __('Case file') }}</h2>

                <div class="mt-4 flex flex-wrap gap-6 text-sm text-slate-700">
                    <label class="inline-flex items-center gap-2">
                        <input type="radio" name="case_file_mode" value="existing" x-model="mode" class="border-slate-300 text-brand-600 shadow-sm focus:ring-brand-600">
                        <span>{{ __('Choose existing') }}</span>
                    </label>
                    <label class="inline-flex items-center gap-2">
                        <input type="radio" name="case_file_mode" value="new" x-model="mode" class="border-slate-300 text-brand-600 shadow-sm focus:ring-brand-600">
                        <span>{{ __('Create new') }}</span>
                    </label>
                </div>

                <div class="mt-5" x-show="mode === 'existing'">
                    <x-input-label for="case_file_id" :value="__('Existing case file')" />
                    <select id="case_file_id" name="case_file_id" class="mt-1.5 block w-full rounded-lg border-slate-300 py-2.5 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600">
                        <option value="">{{ __('— None —') }}</option>
                        @foreach ($caseFiles as $caseFile)
                            <option value="{{ $caseFile->id }}" @selected((string) old('case_file_id') === (string) $caseFile->id)>
                                {{ $caseFile->file_no }} — {{ $caseFile->subject }}{{ $caseFile->concernOffice ? ' ('.$caseFile->concernOffice->name.')' : '' }}
                            </option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('case_file_id')" class="mt-2" />
                </div>

                <div class="mt-5 grid gap-5" x-show="mode === 'new'" x-cloak>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <x-input-label for="new_case_file_file_no" :value="__('New file no')" />
                            <x-text-input id="new_case_file_file_no" name="new_case_file_file_no" type="text" class="mt-1.5 block w-full py-2.5" :value="old('new_case_file_file_no')" />
                            <x-input-error :messages="$errors->get('new_case_file_file_no')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="new_case_file_subject" :value="__('New file subject')" />
                            <x-text-input id="new_case_file_subject" name="new_case_file_subject" type="text" class="mt-1.5 block w-full py-2.5" :value="old('new_case_file_subject')" />
                            <x-input-error :messages="$errors->get('new_case_file_subject')" class="mt-2" />
                        </div>
                    </div>

                    <div>
                        <x-input-label for="new_case_file_concern_office_id" :value="__('Concern office')" />
                        <select id="new_case_file_concern_office_id" name="new_case_file_concern_office_id" class="mt-1.5 block w-full rounded-lg border-slate-300 py-2.5 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600">
                            <option value="">{{ __('— None —') }}</option>
                            @foreach ($offices as $office)
                                <option value="{{ $office->id }}" @selected((string) old('new_case_file_concern_office_id') === (string) $office->id)>
                                    {{ $office->name }} ({{ $office->type }})
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('new_case_file_concern_office_id')" class="mt-2" />
                    </div>
                </div>
            </section>

            <!-- Attachment -->
            <section class="card p-6">
                <h2 class="text-base font-semibold text-slate-900">{{ __('Scan') }} <span class="text-sm font-normal text-slate-500">({{ __('optional') }})</span></h2>

                <div class="mt-4" x-data="{ name: '', over: false }"
                     @dragover.prevent="over = true" @dragleave.prevent="over = false"
                     @drop.prevent="over = false; $refs.file.files = $event.dataTransfer.files; name = $refs.file.files[0] ? $refs.file.files[0].name : ''">
                    <label for="scan" class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed px-6 py-8 text-center transition"
                           :class="over ? 'border-brand-600 bg-brand-50' : 'border-slate-300 bg-slate-50 hover:bg-slate-100'">
                        <x-icon name="upload" class="h-8 w-8 text-brand-600" />
                        <span class="mt-2 text-sm font-medium text-slate-700" x-text="name || '{{ __('Drag and drop a file here, or click to upload') }}'"></span>
                        <span class="mt-1 text-xs text-slate-500">{{ __('PDF, JPG or PNG, up to :mb MB', ['mb' => config('tracking.max_upload_mb')]) }}</span>
                    </label>
                    <input id="scan" name="scan" type="file" x-ref="file" accept=".pdf,.jpg,.jpeg,.png" class="sr-only"
                           @change="name = $refs.file.files[0] ? $refs.file.files[0].name : ''">
                    <x-input-error :messages="$errors->get('scan')" class="mt-2" />
                </div>

                <div class="mt-5">
                    <x-input-label for="qr_position" :value="__('QR code position on the scan')" />
                    <select id="qr_position" name="qr_position" class="mt-1.5 block w-full rounded-lg border-slate-300 py-2.5 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600">
                        @foreach (\App\Services\QrStamper::groupedLabels() as $group => $options)
                            <optgroup label="{{ __($group) }}">
                                @foreach ($options as $value => $label)
                                    <option value="{{ $value }}" @selected(old('qr_position', 'top-band') === $value)>{{ __($label) }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">{{ __('The system adds a QR code to a copy of the scan. The original file is always kept unchanged. A strip adds space above or below the page, so nothing on the letter is covered.') }}</p>
                    <x-input-error :messages="$errors->get('qr_position')" class="mt-2" />
                    @if (str_contains((string) config('app.url'), 'localhost') || str_contains((string) config('app.url'), '127.0.0.1'))
                        <p class="mt-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">{{ __('The application address is a local address, so QR codes added now will point to it. Set the official address (APP_URL) before real use.') }}</p>
                    @endif
                </div>
            </section>

            <div x-show="errors.length" x-cloak class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700" role="alert">
                <template x-for="message in errors" :key="message">
                    <p x-text="message"></p>
                </template>
            </div>

            <div x-show="busy" x-cloak class="card p-4" role="status">
                <div class="flex items-center justify-between text-sm font-medium text-slate-700">
                    <span x-text="label"></span>
                    <span x-text="percent + '%'"></span>
                </div>
                <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-slate-200">
                    <div class="h-2.5 rounded-full bg-brand-600 transition-all" :style="'width: ' + percent + '%'"></div>
                </div>
                <p class="mt-2 text-xs text-slate-500">{{ __('Please keep this page open. The document is registered as soon as the upload finishes.') }}</p>
            </div>

            <div class="flex items-center justify-end gap-3">
                <a href="{{ route('documents.index') }}"
                   class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50">{{ __('Cancel') }}</a>
                <x-primary-button class="px-6" x-bind:disabled="busy">{{ __('Register document') }}</x-primary-button>
            </div>
        </form>
    </div>

    <script>
        // Sends the form in the background. The scan is uploaded in small parts first (with a progress bar
        // and automatic retries), then the document is registered.
        function documentUpload() {
            const text = {
                uploading: @js(__('Uploading the scan...')),
                registering: @js(__('Upload complete. Registering the document and adding the QR code...')),
                saving: @js(__('Registering the document...')),
                tooLarge: @js(__('The file is larger than the server accepts.')),
                expired: @js(__('Your session has expired. Reload the page and sign in again.')),
                failed: @js(__('The document could not be registered. Please try again.')),
                lost: @js(__('The connection was lost during the upload. Please try again.')),
            };

            return {
                busy: false,
                percent: 0,
                label: '',
                errors: [],
                done: null, // { key, id } of a scan that is already on the server

                // One request; resolves with { status, data } or rejects on a network error.
                request(url, body, onProgress) {
                    return new Promise((resolve, reject) => {
                        const xhr = new XMLHttpRequest();
                        xhr.open('POST', url);
                        xhr.setRequestHeader('Accept', 'application/json');
                        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                        if (onProgress) {
                            xhr.upload.onprogress = (e) => { if (e.lengthComputable) onProgress(e.loaded); };
                        }
                        xhr.onload = () => {
                            let data = null;
                            try { data = JSON.parse(xhr.responseText); } catch (e) { data = null; }
                            resolve({ status: xhr.status, data });
                        };
                        xhr.onerror = () => reject(new Error('network'));
                        xhr.send(body);
                    });
                },

                // Turns a failed answer into messages for the user.
                problem(response) {
                    if (response.status === 422 && response.data && response.data.errors) {
                        return Object.values(response.data.errors).flat();
                    }
                    if (response.status === 413) return [text.tooLarge];
                    if (response.status === 419 || response.status === 401) return [text.expired];

                    return [text.failed];
                },

                fields(token, values) {
                    const body = new FormData();
                    body.append('_token', token);
                    Object.entries(values).forEach(([key, value]) => body.append(key, value));

                    return body;
                },

                // Uploads the file in parts and returns the upload id.
                async upload(file, token) {
                    const key = [file.name, file.size, file.lastModified].join('|');
                    if (this.done && this.done.key === key) {
                        return this.done.id; // already uploaded (the form is being sent again)
                    }

                    this.label = text.uploading;
                    const started = await this.request(@js(route('uploads.start')), this.fields(token, { name: file.name, size: file.size }));
                    if (started.status !== 200 || ! started.data) throw this.problem(started);

                    const size = started.data.chunk_size;
                    const parts = Math.ceil(file.size / size);

                    for (let index = 0; index < parts; index++) {
                        const from = index * size;
                        const blob = file.slice(from, Math.min(file.size, from + size));

                        for (let attempt = 1; ; attempt++) {
                            let response = null;
                            try {
                                response = await this.request(
                                    started.data.url,
                                    this.fields(token, { index: index, chunk: blob }),
                                    (loaded) => { this.percent = Math.min(99, Math.floor(((from + Math.min(loaded, blob.size)) / file.size) * 100)); }
                                );
                            } catch (e) {
                                response = null;
                            }

                            if (response && response.status === 200) break;
                            // Retry network errors and server errors a few times; give up on anything else.
                            const retry = ! response || response.status >= 500;
                            if (! retry || attempt >= 4) throw response ? this.problem(response) : [text.lost];
                            await new Promise((wait) => setTimeout(wait, attempt * 1500));
                        }
                    }

                    this.percent = 100;
                    this.done = { key: key, id: started.data.id };

                    return started.data.id;
                },

                async send(event) {
                    const form = event.target;
                    const file = form.querySelector('#scan').files[0];
                    const token = form.querySelector('input[name="_token"]').value;

                    this.errors = [];
                    this.busy = true;
                    this.percent = 0;
                    this.label = text.saving;

                    try {
                        const uploadId = file ? await this.upload(file, token) : null;

                        this.percent = 100;
                        this.label = file ? text.registering : text.saving;

                        const body = new FormData(form);
                        body.delete('scan');
                        if (uploadId) body.append('upload_id', uploadId);

                        const saved = await this.request(form.action, body);
                        if (saved.status >= 200 && saved.status < 300 && saved.data && saved.data.redirect) {
                            window.location.href = saved.data.redirect;

                            return;
                        }

                        // The scan stays on the server unless it was the scan itself that was refused.
                        if (saved.data && saved.data.errors && saved.data.errors.scan) this.done = null;
                        throw this.problem(saved);
                    } catch (problem) {
                        this.busy = false;
                        this.errors = Array.isArray(problem) ? problem : [text.lost];
                    }
                },
            };
        }
    </script>
</x-app-layout>
