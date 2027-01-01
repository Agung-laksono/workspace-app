<?php

use Livewire\Attributes\On;
use Livewire\Volt\Component;

new class extends Component {
    public bool $showModal = false;
    public string $filter = 'all'; // 'all' | 'unread'
    public int $perPage = 15;

    #[On('notifications-updated')]
    public function syncFromEvent(): void
    {
        // Triggers re-render when notifications change elsewhere
    }

    public function openModal(): void
    {
        $this->perPage = 15;
        $this->showModal = true;
    }

    public function loadMore(): void
    {
        $this->perPage += 15;
    }

    public function setFilter(string $filter): void
    {
        $this->filter = in_array($filter, ['all', 'unread'], true) ? $filter : 'all';
        $this->perPage = 15;
    }

    public function markAsRead(string $notificationId): void
    {
        $user = auth()->user();
        if (!$user) return;

        $notification = $user->notifications()->find($notificationId);
        if ($notification && !$notification->read_at) {
            $notification->markAsRead();
            $this->dispatch('notifications-updated', unreadCount: $user->unreadNotifications()->count());
            \Flux::toast('Notifikasi ditandai sudah dibaca.');
        }
    }

    public function openNotification(string $notificationId, ?string $url = null): void
    {
        $user = auth()->user();
        if (!$user) return;

        $notification = $user->notifications()->find($notificationId);
        if ($notification && !$notification->read_at) {
            $notification->markAsRead();
        }

        $this->dispatch('notifications-updated', unreadCount: $user->unreadNotifications()->count());
        $this->showModal = false;

        if ($url) {
            $this->redirect($url, navigate: true);
        }
    }

    public function markAllAsRead(): void
    {
        $user = auth()->user();
        if (!$user) return;

        $user->unreadNotifications->markAsRead();
        $this->dispatch('notifications-updated', unreadCount: 0);
        \Flux::toast('Semua notifikasi ditandai sudah dibaca.');
    }

    public function deleteNotification(string $notificationId): void
    {
        $user = auth()->user();
        if (!$user) return;

        $notification = $user->notifications()->find($notificationId);
        if ($notification) {
            $notification->delete();
            $this->dispatch('notifications-updated', unreadCount: $user->unreadNotifications()->count());
            \Flux::toast('Notifikasi berhasil dihapus.');
        }
    }

    public function deleteAll(): void
    {
        $user = auth()->user();
        if (!$user) return;

        $user->notifications()->delete();
        $this->dispatch('notifications-updated', unreadCount: 0);
        \Flux::toast('Semua notifikasi berhasil dihapus.');
    }

    public function with(): array
    {
        $user = auth()->user();
        if (!$user || !$this->showModal) {
            return [
                'notifications' => collect(),
                'totalCount' => 0,
                'unreadCount' => $user ? $user->unreadNotifications()->count() : 0,
                'hasMore' => false,
            ];
        }

        $baseQuery = $this->filter === 'unread'
            ? $user->unreadNotifications()
            : $user->notifications();

        $totalCount = $baseQuery->count();
        $items = (clone $baseQuery)->latest()->limit($this->perPage)->get();

        return [
            'notifications' => $items,
            'totalCount' => $totalCount,
            'unreadCount' => $user->unreadNotifications()->count(),
            'hasMore' => $totalCount > $items->count(),
        ];
    }
}; ?>

<div x-data="{ loadingNotifs: false }"
     @open-notifications-modal.window="loadingNotifs = true; $flux.modal('notifications-modal').show(); $wire.openModal().finally(() => loadingNotifs = false)">
    <flux:modal wire:model="showModal"
                name="notifications-modal"
                :closable="false"
                class="w-full md:max-w-3xl !p-0 !overflow-hidden max-sm:!m-0 max-sm:!w-[100vw] max-sm:!max-w-[100vw] max-sm:!h-[100dvh] max-sm:!max-h-[100dvh] max-sm:!rounded-none">
        <div class="flex flex-col h-[80vh] max-h-[80vh] max-sm:h-[100dvh] max-sm:max-h-[100dvh] bg-white dark:bg-zinc-900">
            {{-- Sticky Header --}}
            <div class="px-4 py-3 sm:px-6 sm:py-4 border-b border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shrink-0 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="p-1.5 rounded-lg bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 shrink-0">
                            <flux:icon.bell class="w-4 h-4 sm:w-5 sm:h-5" />
                        </div>
                        <h3 class="text-base sm:text-lg font-bold text-zinc-900 dark:text-white truncate">Notifikasi</h3>
                        @if($unreadCount > 0)
                            <span class="px-2 py-0.5 text-[11px] font-bold rounded-full bg-red-50 text-red-600 dark:bg-red-500/15 dark:text-red-400 shrink-0 tabular-nums">
                                {{ $unreadCount }} baru
                            </span>
                        @endif
                    </div>

                    <div class="flex items-center gap-1 shrink-0">
                        @if($unreadCount > 0)
                            <flux:button wire:click="markAllAsRead" variant="ghost" icon="check-circle" size="xs" title="Tandai semua dibaca" class="text-indigo-600 dark:text-indigo-400">
                                <span class="hidden sm:inline">Tandai Dibaca</span>
                            </flux:button>
                        @endif
                        @if($totalCount > 0 || $unreadCount > 0)
                            <flux:button wire:click="deleteAll" wire:confirm="Hapus seluruh riwayat notifikasi?" variant="ghost" icon="trash" size="xs" title="Bersihkan semua" class="text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/20">
                                <span class="hidden sm:inline">Bersihkan</span>
                            </flux:button>
                        @endif
                        <flux:modal.close>
                            <flux:button variant="ghost" size="sm" icon="x-mark" aria-label="{{ __('Close modal') }}" class="text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white" />
                        </flux:modal.close>
                    </div>
                </div>

                {{-- Filter Tabs --}}
                <div class="flex items-center gap-1.5">
                    <button type="button"
                            wire:click="setFilter('all')"
                            class="px-3 py-1 rounded-full text-xs font-medium transition-colors cursor-pointer {{ $filter === 'all' ? 'bg-indigo-100 dark:bg-indigo-900/40 text-indigo-700 dark:text-indigo-300' : 'text-zinc-500 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-800' }}">
                        Semua
                    </button>
                    <button type="button"
                            wire:click="setFilter('unread')"
                            class="px-3 py-1 rounded-full text-xs font-medium transition-colors cursor-pointer {{ $filter === 'unread' ? 'bg-indigo-100 dark:bg-indigo-900/40 text-indigo-700 dark:text-indigo-300' : 'text-zinc-500 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-800' }}">
                        Belum Dibaca
                    </button>
                </div>
            </div>

            {{-- Scrollable Notification List --}}
            <div class="flex-1 min-h-0 overflow-y-auto custom-scrollbar divide-y divide-zinc-100 dark:divide-zinc-800">
                <div x-show="loadingNotifs" x-cloak class="p-4 sm:px-6 space-y-4">
                    @for ($i = 0; $i < 4; $i++)
                        <div class="flex items-start gap-3 animate-pulse">
                            <div class="w-9 h-9 rounded-full bg-zinc-200 dark:bg-zinc-700 shrink-0"></div>
                            <div class="flex-1 space-y-2 py-0.5">
                                <div class="h-3.5 w-3/4 rounded bg-zinc-200 dark:bg-zinc-700"></div>
                                <div class="h-3 w-1/2 rounded bg-zinc-200/75 dark:bg-zinc-700/60"></div>
                            </div>
                        </div>
                    @endfor
                </div>

                <div x-show="!loadingNotifs" class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($notifications as $notification)
                    <div wire:key="modal-notif-{{ $notification->id }}"
                         class="group relative flex items-start gap-3 sm:gap-4 p-4 sm:px-6 transition-colors {{ $notification->read_at ? 'bg-transparent opacity-70 hover:opacity-100' : 'bg-indigo-50/40 dark:bg-indigo-500/10 hover:bg-indigo-50/70 dark:hover:bg-indigo-500/15' }}">
                        @if (!$notification->read_at)
                            <div class="absolute left-0 top-3 bottom-3 w-1 bg-indigo-500 rounded-r"></div>
                        @endif

                        <div class="shrink-0 mt-0.5">
                            <div class="flex h-9 w-9 items-center justify-center rounded-full bg-white dark:bg-zinc-800 ring-1 ring-zinc-200 dark:ring-zinc-700 shadow-xs">
                                <flux:icon.bell class="h-4 w-4 {{ $notification->read_at ? 'text-zinc-400' : 'text-indigo-500' }}" />
                            </div>
                        </div>

                        <div class="flex-1 min-w-0">
                            <div class="flex items-start justify-between gap-2">
                                <p class="text-sm font-semibold text-zinc-900 dark:text-zinc-100 leading-snug">
                                    {{ $notification->data['title'] ?? 'Pemberitahuan Sistem' }}
                                </p>
                                <span class="shrink-0 text-[11px] text-zinc-400 font-medium bg-zinc-100 dark:bg-zinc-800 px-2 py-0.5 rounded-md">
                                    {{ $notification->created_at->diffForHumans() }}
                                </span>
                            </div>

                            @if(!empty($notification->data['message']))
                                <p class="text-xs sm:text-sm text-zinc-600 dark:text-zinc-400 break-words leading-relaxed mt-1">
                                    {{ $notification->data['message'] }}
                                </p>
                            @endif

                            <div class="flex items-center justify-between gap-2 mt-2.5">
                                @if(isset($notification->data['url']))
                                    <button type="button"
                                            wire:click="openNotification('{{ $notification->id }}', {{ Js::from($notification->data['url']) }})"
                                            class="inline-flex items-center gap-1 text-xs font-semibold text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300 cursor-pointer">
                                        <span>Lihat Detail</span>
                                        <span>&rarr;</span>
                                    </button>
                                @else
                                    <span></span>
                                @endif

                                <div class="flex items-center gap-1 opacity-100 lg:opacity-0 group-hover:opacity-100 transition-opacity">
                                    @if (!$notification->read_at)
                                        <flux:button wire:click="markAsRead('{{ $notification->id }}')" variant="ghost" size="xs" icon="check" class="text-zinc-500 hover:text-indigo-600" title="Tandai dibaca" />
                                    @endif
                                    <flux:button wire:click="deleteNotification('{{ $notification->id }}')" wire:confirm="Hapus notifikasi ini?" variant="ghost" size="xs" icon="trash" class="text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/20" title="Hapus" />
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="py-16 px-6 text-center flex flex-col items-center">
                        <div class="h-14 w-14 bg-zinc-100 dark:bg-zinc-800 rounded-full flex items-center justify-center mb-3">
                            <flux:icon.bell-slash class="h-7 w-7 text-zinc-400 dark:text-zinc-500" />
                        </div>
                        <h4 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100 mb-1">
                            {{ $filter === 'unread' ? 'Tidak ada notifikasi belum dibaca' : 'Belum ada notifikasi' }}
                        </h4>
                        <p class="text-xs sm:text-sm text-zinc-500 dark:text-zinc-400 max-w-sm mx-auto">
                            Pemberitahuan penugasan task, komentar, keanggotaan workspace, dan pengingat deadline akan muncul di sini.
                        </p>
                    </div>
                @endforelse

                @if($hasMore)
                    <div class="p-4 text-center">
                        <flux:button wire:click="loadMore" variant="subtle" size="sm">
                            Muat lebih banyak
                        </flux:button>
                    </div>
                @endif
                </div>
            </div>
        </div>
    </flux:modal>
</div>
