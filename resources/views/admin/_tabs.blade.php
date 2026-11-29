<div class="mb-6 flex gap-1 border-b border-slate-200">
    <a href="{{ route('admin.offices.index') }}"
       @class([
           'border-b-2 px-4 py-3 text-sm font-medium transition',
           'border-brand-600 text-brand-700' => request()->routeIs('admin.offices.*'),
           'border-transparent text-slate-500 hover:text-slate-700' => ! request()->routeIs('admin.offices.*'),
       ])>{{ __('Offices') }}</a>
    <a href="{{ route('admin.users.index') }}"
       @class([
           'border-b-2 px-4 py-3 text-sm font-medium transition',
           'border-brand-600 text-brand-700' => request()->routeIs('admin.users.*'),
           'border-transparent text-slate-500 hover:text-slate-700' => ! request()->routeIs('admin.users.*'),
       ])>{{ __('Users') }}</a>
</div>
