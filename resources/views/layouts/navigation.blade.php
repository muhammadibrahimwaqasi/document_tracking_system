@php
    $navUser = Auth::user();
    $isRi = $navUser->hasRole('ri_operator', 'admin');
    $isAdmin = $navUser->hasRole('admin');

    // label, url, icon, active?, visible?
    $navItems = [
        ['Dashboard', route('dashboard'), 'dashboard', request()->routeIs('dashboard', 'dashboard.*'), true],
        ['Scan', route('scan.index'), 'scan', request()->routeIs('scan.*'), true],
        ['Documents', route('documents.index'), 'documents', request()->routeIs('documents.index', 'documents.show', 'documents.label'), $isRi],
        ['New document', route('documents.create'), 'file-plus', request()->routeIs('documents.create'), $isRi],
        ['Offices & Users', route('admin.offices.index'), 'building', request()->routeIs('admin.*'), $isAdmin],
    ];
@endphp

<div class="flex h-full flex-col">
    <div class="flex items-center justify-between px-5 py-6">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
            <x-brand-logo variant="white" class="h-12 w-12" />
            <div class="leading-tight">
                <div class="text-lg font-bold">DC Tracker</div>
                <div class="text-xs text-emerald-200">{{ __('Document Tracking') }}</div>
            </div>
        </a>
        <button type="button" class="rounded-lg p-1.5 text-emerald-100 hover:bg-white/10 lg:hidden" @click="sidebar = false" aria-label="{{ __('Close menu') }}">
            <x-icon name="x" class="h-5 w-5" />
        </button>
    </div>

    <nav class="flex-1 space-y-1 px-3 py-2" aria-label="{{ __('Main menu') }}">
        @foreach ($navItems as [$label, $url, $icon, $active, $visible])
            @if ($visible)
                <a href="{{ $url }}"
                   @class([
                       'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                       'bg-white/15 text-white' => $active,
                       'text-emerald-100 hover:bg-white/10 hover:text-white' => ! $active,
                   ])
                   @if ($active) aria-current="page" @endif>
                    <x-icon :name="$icon" class="h-5 w-5 shrink-0" />
                    {{ __($label) }}
                </a>
            @endif
        @endforeach
    </nav>

    <div class="space-y-1 border-t border-white/10 px-3 py-4">
        <a href="{{ route('profile.edit') }}"
           @class([
               'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
               'bg-white/15 text-white' => request()->routeIs('profile.*'),
               'text-emerald-100 hover:bg-white/10 hover:text-white' => ! request()->routeIs('profile.*'),
           ])>
            <x-icon name="user" class="h-5 w-5 shrink-0" />
            {{ __('Profile') }}
        </a>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-emerald-100 transition hover:bg-white/10 hover:text-white">
                <x-icon name="logout" class="h-5 w-5 shrink-0" />
                {{ __('Log out') }}
            </button>
        </form>
    </div>
</div>
