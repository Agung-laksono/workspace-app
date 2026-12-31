@props([
    'heading' => null,
    'subheading' => null,
    'wide' => false,
])

<div class="w-full">
    {{-- Horizontal Settings Header Sub-Menu (Desktop & Mobile) --}}
    <div class="bg-white dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800 px-4 sm:px-6 overflow-x-auto no-scrollbar">
        <nav aria-label="{{ __('Settings') }}" class="flex items-center gap-1 w-max min-w-full">
            @can('profile.view')
                <a href="{{ route('profile.edit') }}" wire:navigate
                   class="inline-flex items-center gap-2 px-3 py-2.5 text-xs sm:text-sm font-medium whitespace-nowrap border-b-2 -mb-px transition-colors {{ request()->routeIs('profile.edit') ? 'border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400' : 'border-transparent text-zinc-500 hover:text-zinc-900 hover:border-zinc-300 dark:text-zinc-400 dark:hover:text-zinc-100 dark:hover:border-zinc-700' }}">
                    <flux:icon.user class="w-4 h-4 shrink-0" />
                    <span>{{ __('Profil') }}</span>
                </a>
            @endcan

            <a href="{{ route('security.edit') }}" wire:navigate
               class="inline-flex items-center gap-2 px-3 py-2.5 text-xs sm:text-sm font-medium whitespace-nowrap border-b-2 -mb-px transition-colors {{ request()->routeIs('security.edit') ? 'border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400' : 'border-transparent text-zinc-500 hover:text-zinc-900 hover:border-zinc-300 dark:text-zinc-400 dark:hover:text-zinc-100 dark:hover:border-zinc-700' }}">
                <flux:icon.shield-check class="w-4 h-4 shrink-0" />
                <span>{{ __('Keamanan') }}</span>
            </a>

            <a href="{{ route('appearance.edit') }}" wire:navigate
               class="inline-flex items-center gap-2 px-3 py-2.5 text-xs sm:text-sm font-medium whitespace-nowrap border-b-2 -mb-px transition-colors {{ request()->routeIs('appearance.edit') ? 'border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400' : 'border-transparent text-zinc-500 hover:text-zinc-900 hover:border-zinc-300 dark:text-zinc-400 dark:hover:text-zinc-100 dark:hover:border-zinc-700' }}">
                <flux:icon.paint-brush class="w-4 h-4 shrink-0" />
                <span>{{ __('Tampilan') }}</span>
            </a>

            @can('users.view')
                <a href="{{ route('settings.users') }}" wire:navigate
                   class="inline-flex items-center gap-2 px-3 py-2.5 text-xs sm:text-sm font-medium whitespace-nowrap border-b-2 -mb-px transition-colors {{ request()->routeIs('settings.users') ? 'border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400' : 'border-transparent text-zinc-500 hover:text-zinc-900 hover:border-zinc-300 dark:text-zinc-400 dark:hover:text-zinc-100 dark:hover:border-zinc-700' }}">
                    <flux:icon.users class="w-4 h-4 shrink-0" />
                    <span>{{ __('Users & Roles') }}</span>
                </a>
            @endcan

            @if(auth()->user()->hasRole('Super Admin') || auth()->user()->can('settings.integrations.manage'))
                <a href="{{ route('settings.integrations') }}" wire:navigate
                   class="inline-flex items-center gap-2 px-3 py-2.5 text-xs sm:text-sm font-medium whitespace-nowrap border-b-2 -mb-px transition-colors {{ request()->routeIs('settings.integrations') ? 'border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400' : 'border-transparent text-zinc-500 hover:text-zinc-900 hover:border-zinc-300 dark:text-zinc-400 dark:hover:text-zinc-100 dark:hover:border-zinc-700' }}">
                    <flux:icon.link class="w-4 h-4 shrink-0" />
                    <span>{{ __('Integrasi') }}</span>
                </a>
            @endif

            @if(auth()->user()->hasRole('Super Admin') || auth()->user()->can('settings.pwa.manage'))
                <a href="{{ route('settings.pwa') }}" wire:navigate
                   class="inline-flex items-center gap-2 px-3 py-2.5 text-xs sm:text-sm font-medium whitespace-nowrap border-b-2 -mb-px transition-colors {{ request()->routeIs('settings.pwa') ? 'border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400' : 'border-transparent text-zinc-500 hover:text-zinc-900 hover:border-zinc-300 dark:text-zinc-400 dark:hover:text-zinc-100 dark:hover:border-zinc-700' }}">
                    <flux:icon.device-phone-mobile class="w-4 h-4 shrink-0" />
                    <span>{{ __('Aplikasi, Ikon & SEO') }}</span>
                </a>
            @endif

            @role('Super Admin')
                <a href="{{ route('settings.backup') }}" wire:navigate
                   class="inline-flex items-center gap-2 px-3 py-2.5 text-xs sm:text-sm font-medium whitespace-nowrap border-b-2 -mb-px transition-colors {{ request()->routeIs('settings.backup') ? 'border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400' : 'border-transparent text-zinc-500 hover:text-zinc-900 hover:border-zinc-300 dark:text-zinc-400 dark:hover:text-zinc-100 dark:hover:border-zinc-700' }}">
                    <flux:icon.archive-box class="w-4 h-4 shrink-0" />
                    <span>{{ __('Backup & Restore') }}</span>
                </a>
                <a href="{{ route('settings.update') }}" wire:navigate
                   class="inline-flex items-center gap-2 px-3 py-2.5 text-xs sm:text-sm font-medium whitespace-nowrap border-b-2 -mb-px transition-colors {{ request()->routeIs('settings.update') ? 'border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400' : 'border-transparent text-zinc-500 hover:text-zinc-900 hover:border-zinc-300 dark:text-zinc-400 dark:hover:text-zinc-100 dark:hover:border-zinc-700' }}">
                    <flux:icon.cloud-arrow-down class="w-4 h-4 shrink-0" />
                    <span>{{ __('Update Aplikasi') }}</span>
                </a>
            @endrole
        </nav>
    </div>

    <div class="w-full {{ $wide ? 'max-w-5xl' : 'max-w-4xl' }} mx-auto p-4 sm:p-6">
        @if($heading ?? false)
            <div class="mb-5">
                <flux:heading>{{ $heading }}</flux:heading>
                <flux:subheading>{{ $subheading ?? '' }}</flux:subheading>
            </div>
        @endif

        <div class="w-full">
            {{ $slot }}
        </div>
    </div>
</div>
