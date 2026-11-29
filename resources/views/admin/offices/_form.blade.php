@php
    $office = $office ?? null;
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
    <div>
        <x-input-label for="name" :value="__('Name')" />
        <x-text-input id="name" name="name" type="text" class="mt-1.5 block w-full py-2.5" :value="old('name', $office?->name)" required autofocus />
        <x-input-error :messages="$errors->get('name')" class="mt-2" />
    </div>

    <div class="grid gap-6 sm:grid-cols-2">
        <div>
            <x-input-label for="type" :value="__('Type')" />
            <select id="type" name="type" class="{{ $selectClass }}" required>
                @foreach (\App\Models\Office::TYPES as $type)
                    <option value="{{ $type }}" @selected(old('type', $office?->type) === $type)>{{ __($typeLabels[$type] ?? $type) }}</option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('type')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="parent_id" :value="__('Parent office')" />
            <select id="parent_id" name="parent_id" class="{{ $selectClass }}">
                <option value="">{{ __('— None —') }}</option>
                @foreach ($offices as $parent)
                    <option value="{{ $parent->id }}" @selected((string) old('parent_id', $office?->parent_id) === (string) $parent->id)>
                        {{ $parent->name }} ({{ __($typeLabels[$parent->type] ?? $parent->type) }})
                    </option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('parent_id')" class="mt-2" />
        </div>
    </div>

    <div>
        <input type="hidden" name="is_active" value="0">
        <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="is_active" value="1" class="rounded border-slate-300 text-brand-600 shadow-sm focus:ring-brand-600" @checked(old('is_active', $office?->is_active ?? true))>
            <span class="text-sm text-slate-700">{{ __('Active') }}</span>
        </label>
        <x-input-error :messages="$errors->get('is_active')" class="mt-2" />
    </div>
</div>
