@php
    $user = $user ?? null;
    $roleLabels = [
        'admin' => 'Administrator',
        'ri_operator' => 'R&I Operator',
        'officer' => 'Officer',
        'branch' => 'Branch User',
        'ac_mukh' => 'AC / Mukhtiarkar',
    ];
    $typeLabels = [
        'dc' => 'DC',
        'ri' => 'R&I Branch',
        'adc' => 'ADC',
        'acr' => 'ACR',
        'hq' => 'Mukh (HQ)',
        'branch' => 'Branch',
        'ac' => 'Assistant Commissioner',
        'mukh' => 'Mukhtiarkar',
    ];
    $selectClass = 'mt-1.5 block w-full rounded-lg border-slate-300 py-2.5 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600';
@endphp

<div class="grid gap-6">
    <div class="grid gap-6 sm:grid-cols-2">
        <div>
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input id="name" name="name" type="text" class="mt-1.5 block w-full py-2.5" :value="old('name', $user?->name)" required autofocus />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" name="email" type="email" class="mt-1.5 block w-full py-2.5" :value="old('email', $user?->email)" required />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>
    </div>

    <div>
        <x-input-label for="password" :value="__('Password')" />
        <x-text-input id="password" name="password" type="password" class="mt-1.5 block w-full py-2.5" autocomplete="new-password" :required="$user === null" />
        @if ($user)
            <p class="mt-1 text-xs text-slate-500">{{ __('Leave blank to keep the current password.') }}</p>
        @endif
        <x-input-error :messages="$errors->get('password')" class="mt-2" />
    </div>

    <div class="grid gap-6 sm:grid-cols-2">
        <div>
            <x-input-label for="office_id" :value="__('Office')" />
            <select id="office_id" name="office_id" class="{{ $selectClass }}">
                <option value="">{{ __('— None —') }}</option>
                @foreach ($offices as $office)
                    <option value="{{ $office->id }}" @selected((string) old('office_id', $user?->office_id) === (string) $office->id)>
                        {{ $office->name }} ({{ __($typeLabels[$office->type] ?? $office->type) }})
                    </option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('office_id')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="role" :value="__('Role')" />
            <select id="role" name="role" class="{{ $selectClass }}" required>
                @foreach ($roles as $role)
                    <option value="{{ $role }}" @selected(old('role', $user?->role) === $role)>{{ __($roleLabels[$role] ?? $role) }}</option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('role')" class="mt-2" />
        </div>
    </div>

    <div>
        <input type="hidden" name="is_active" value="0">
        <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="is_active" value="1" class="rounded border-slate-300 text-brand-600 shadow-sm focus:ring-brand-600" @checked(old('is_active', $user?->is_active ?? true))>
            <span class="text-sm text-slate-700">{{ __('Active') }}</span>
        </label>
        <x-input-error :messages="$errors->get('is_active')" class="mt-2" />
    </div>
</div>
