@props(['variant' => 'green'])

<img src="{{ asset('images/logo-'.($variant === 'white' ? 'white' : 'green').'.png') }}"
     alt="{{ __('DC Tracker logo') }}"
     {{ $attributes->merge(['class' => 'h-10 w-10 object-contain']) }}>
