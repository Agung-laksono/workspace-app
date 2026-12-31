<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    @php
        $unreadCount = auth()->check() ? auth()->user()->unreadNotifications()->count() : 0;
        $appName = \Illuminate\Support\Facades\Cache::rememberForever('setting_pwa_name', function () {
            if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return config('app.name', 'Workspace App');
            return \App\Models\Setting::where('key', 'pwa_name')->value('value') ?? config('app.name', 'Workspace App');
        });
        $pwaIcon = \Illuminate\Support\Facades\Cache::rememberForever('setting_pwa_icon', function () {
            if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return null;
            return \App\Models\Setting::where('key', 'pwa_icon')->value('value');
        });
        $pwaIconUrl = $pwaIcon ? '/storage/' . ltrim($pwaIcon, '/') : null;
    @endphp
    <body class="min-h-screen bg-zinc-50 dark:bg-zinc-950 antialiased"
          x-data="{
              unreadCount: {{ $unreadCount }},
              appName: @js($appName),
              appIconUrl: @js($pwaIconUrl)
          }"
          @notifications-updated.window="if ($event.detail && typeof $event.detail.unreadCount === 'number') unreadCount = $event.detail.unreadCount;"
          @app-branding-updated.window="
              if ($event.detail) {
                  if (typeof $event.detail.name === 'string' && $event.detail.name.trim() !== '') {
                      appName = $event.detail.name;
                      document.title = appName;
                  }
                  if ('iconUrl' in $event.detail) {
                      appIconUrl = $event.detail.iconUrl;
                      const fav = document.getElementById('app-favicon');
                      if (fav) fav.setAttribute('href', appIconUrl || '/favicon.ico');
                  }
              }
          ">
        <flux:sidebar sticky collapsible class="border-r border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <flux:sidebar.header class="in-data-flux-sidebar-collapsed-desktop:flex-col in-data-flux-sidebar-collapsed-desktop:items-center in-data-flux-sidebar-collapsed-desktop:gap-2">
                <a href="{{ route('workspaces.index') }}" class="flex items-center gap-2.5 px-1 min-w-0 flex-1 in-data-flux-sidebar-collapsed-desktop:px-0 in-data-flux-sidebar-collapsed-desktop:flex-none" wire:navigate>
                    <div class="flex aspect-square size-8 shrink-0 items-center justify-center rounded-lg bg-indigo-600 text-white shadow-sm overflow-hidden">
                        <template x-if="appIconUrl">
                            <img :src="appIconUrl" :alt="appName" class="w-full h-full object-cover">
                        </template>
                        <template x-if="!appIconUrl">
                            <flux:icon.briefcase class="size-4 text-white" />
                        </template>
                    </div>
                    <span class="font-bold text-sm tracking-tight text-zinc-900 dark:text-zinc-100 truncate in-data-flux-sidebar-collapsed-desktop:hidden" x-text="appName">{{ $appName }}</span>
                </a>

                <div class="flex items-center gap-1 shrink-0 in-data-flux-sidebar-collapsed-desktop:flex-col">
                    <flux:tooltip content="Notifikasi" position="right">
                        <button type="button"
                                @click="$dispatch('open-notifications-modal')"
                                aria-label="Notifikasi"
                                class="relative inline-flex items-center justify-center size-8 rounded-lg transition-colors cursor-pointer text-zinc-500 hover:text-zinc-900 hover:bg-zinc-100 dark:text-zinc-400 dark:hover:text-zinc-100 dark:hover:bg-zinc-800"
                                :class="unreadCount > 0 ? 'bell-has-unread' : ''">
                            <flux:icon.bell class="size-4.5" />
                            <span x-show="unreadCount > 0"
                                  x-text="unreadCount > 99 ? '99+' : unreadCount"
                                  x-cloak
                                  class="absolute -top-1 -right-1 inline-flex items-center justify-center px-1 min-w-[16px] h-4 text-[10px] font-bold leading-none rounded-full bg-red-500 text-white ring-2 ring-white dark:ring-zinc-900 tabular-nums"></span>
                        </button>
                    </flux:tooltip>

                    <flux:sidebar.collapse class="hidden lg:flex in-data-flux-sidebar-collapsed-desktop:top-4 in-data-flux-sidebar-collapsed-desktop:left-2" tooltip="Ciutkan / Lebarkan Sidebar" />
                    <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />
                </div>
            </flux:sidebar.header>

            @can('workspace.view')
            <flux:sidebar.nav>
                <div class="px-3 py-2 text-xs font-medium text-zinc-400 leading-none truncate in-data-flux-sidebar-collapsed-desktop:hidden">
                    Menu Utama
                </div>
                <flux:sidebar.item
                    icon="home"
                    :href="route('dashboard')"
                    :current="request()->routeIs('dashboard')"
                    wire:navigate
                >
                    Dashboard PM
                </flux:sidebar.item>
                <flux:sidebar.item
                    icon="briefcase"
                    :href="route('workspaces.index')"
                    :current="request()->routeIs('workspaces.*')"
                    wire:navigate
                >
                    Workspace
                </flux:sidebar.item>
            </flux:sidebar.nav>
            @endcan

            <flux:sidebar.spacer />

            <flux:sidebar.nav>
                <flux:sidebar.item
                    icon="cog-6-tooth"
                    :href="route('settings.index')"
                    :current="request()->routeIs('profile.edit', 'security.edit', 'appearance.edit', 'settings.*')"
                    wire:navigate
                >
                    Pengaturan
                </flux:sidebar.item>
            </flux:sidebar.nav>

            <!-- Desktop User Menu -->
            <flux:dropdown position="top" align="start">
                <flux:sidebar.profile
                    :name="auth()->user()->name"
                    :initials="auth()->user()->initials()"
                    :avatar="auth()->user()->avatarUrl()"
                    icon:trailing="chevrons-up-down"
                />

                <flux:menu class="w-[230px]">
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                <flux:avatar size="sm" :name="auth()->user()->name" :initials="auth()->user()->initials()" :src="auth()->user()->avatarUrl()" />
                                <div class="grid flex-1 text-left text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                                    <span class="truncate text-xs text-zinc-500">{{ auth()->user()->email }}</span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    @can('profile.view')
                    <flux:menu.item :href="route('profile.edit')" icon="user" wire:navigate>Profil</flux:menu.item>
                    @endcan
                    <flux:menu.item :href="route('security.edit')" icon="shield-check" wire:navigate>Keamanan (2FA &amp; Passkey)</flux:menu.item>
                    <flux:menu.item :href="route('appearance.edit')" icon="paint-brush" wire:navigate>Tampilan</flux:menu.item>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full text-red-600 dark:text-red-400">
                            Keluar
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:sidebar>

        @unless(request()->routeIs('workspaces.show'))
        <!-- Mobile Header -->
        <flux:header class="lg:hidden border-b border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <a href="{{ route('workspaces.index') }}" class="ml-2 flex items-center gap-2 font-semibold text-sm text-zinc-900 dark:text-zinc-100" wire:navigate>
                <span x-text="appName">{{ $appName }}</span>
            </a>

            <flux:spacer />

            <button type="button"
                    @click="$dispatch('open-notifications-modal')"
                    aria-label="Notifikasi"
                    class="relative p-2 rounded-lg text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800 cursor-pointer"
                    :class="unreadCount > 0 ? 'bell-has-unread' : ''">
                <flux:icon.bell class="w-5 h-5" />
                <span x-show="unreadCount > 0" x-cloak class="absolute top-1.5 right-1.5 w-2 h-2 rounded-full bg-red-500"></span>
            </button>

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    :avatar="auth()->user()->avatarUrl()"
                    :chevron="false"
                    circle
                />

                <flux:menu>
                    @can('profile.view')
                    <flux:menu.item :href="route('profile.edit')" icon="user" wire:navigate>Profil</flux:menu.item>
                    @endcan
                    <flux:menu.item :href="route('security.edit')" icon="shield-check" wire:navigate>Keamanan</flux:menu.item>
                    <flux:menu.item :href="route('appearance.edit')" icon="paint-brush" wire:navigate>Tampilan</flux:menu.item>
                    <flux:menu.separator />
                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full text-red-600">
                            Keluar
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>
        @endunless

        {{ $slot }}

        <livewire:notifications.modal />

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
