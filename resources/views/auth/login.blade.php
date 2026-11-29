<x-guest-layout>
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-slate-900">{{ __('Welcome back') }}</h1>
        <p class="mt-2 text-slate-600">{{ __('Sign in to your account') }}</p>
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-5" x-data="{ show: false }">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email address')" />
            <div class="relative mt-1.5">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                    <x-icon name="mail" class="h-5 w-5" />
                </span>
                <x-text-input id="email" class="block w-full py-2.5 pl-10" type="email" name="email" :value="old('email')"
                              required autofocus autocomplete="username" :placeholder="__('Enter your email address')" />
            </div>
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div>
            <x-input-label for="password" :value="__('Password')" />
            <div class="relative mt-1.5">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                    <x-icon name="lock" class="h-5 w-5" />
                </span>
                <x-text-input id="password" class="block w-full py-2.5 pl-10 pr-11" type="password" x-bind:type="show ? 'text' : 'password'"
                              name="password" required autocomplete="current-password" :placeholder="__('Enter your password')" />
                <button type="button" class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-500 hover:text-slate-700"
                        @click="show = ! show" x-bind:aria-label="show ? '{{ __('Hide password') }}' : '{{ __('Show password') }}'">
                    <span x-show="! show"><x-icon name="eye" class="h-5 w-5" /></span>
                    <span x-show="show" x-cloak><x-icon name="eye-off" class="h-5 w-5" /></span>
                </button>
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me / Forgot password -->
        <div class="flex items-center justify-between">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="rounded border-slate-300 text-brand-600 shadow-sm focus:ring-brand-600" name="remember">
                <span class="ms-2 text-sm text-slate-600">{{ __('Remember me') }}</span>
            </label>

            @if (Route::has('password.request'))
                <a class="text-sm font-medium text-brand-700 hover:text-brand-900 hover:underline" href="{{ route('password.request') }}">
                    {{ __('Forgot password?') }}
                </a>
            @endif
        </div>

        <x-primary-button class="w-full py-3 text-base">
            {{ __('Sign in') }}
        </x-primary-button>
    </form>

    <p class="mt-8 text-center text-sm text-slate-600">
        {{ __("Don't have an account?") }}
        <span class="font-medium text-brand-700">{{ __('Contact your administrator.') }}</span>
    </p>
</x-guest-layout>
