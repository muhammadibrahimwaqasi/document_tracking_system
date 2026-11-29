@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'rounded-lg border-slate-300 text-sm shadow-sm placeholder:text-slate-500 focus:border-brand-600 focus:ring-brand-600 disabled:bg-slate-100']) }}>
