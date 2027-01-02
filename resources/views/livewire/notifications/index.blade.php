<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Lazy] #[Layout('layouts::app')] class extends Component {
    use WithPagination;

    public function placeholder()
    {
        return view('components.page-skeleton', ['variant' => 'list']);
    }

    public function markAsRead($notificationId): void
    {
        $notification = auth()->user()->notifications()->find($notificationId);
        if ($notification) {
            $notification->markAsRead();
            $this->dispatch('notifications-updated', unreadCount: auth()->user()->unreadNotifications()->count());
            \Flux::toast('Notifikasi ditandai sudah dibaca.');
        }
    }

    public function markAllAsRead(): void
    {
        auth()->user()->unreadNotifications->markAsRead();
        $this->dispatch('notifications-updated', unreadCount: 0);
        \Flux::toast('Semua notifikasi ditandai sudah dibaca.');
    }

    public function delete($notificationId): void
    {
        $notification = auth()->user()->notifications()->find($notificationId);
        if ($notification) {
            $notification->delete();
            $this->dispatch('notifications-updated', unreadCount: auth()->user()->unreadNotifications()->count());
            \Flux::toast('Notifikasi berhasil dihapus.');
        }
    }

    public function deleteAll(): void
    {
        auth()->user()->notifications()->delete();
        $this->dispatch('notifications-updated', unreadCount: 0);
        \Flux::toast('Semua notifikasi berhasil dihapus.');
    }

    public function with(): array
    {
        return [
            'notifications' => auth()->user()->notifications()->paginate(15),
        ];
    }
}; ?>

<div class="w-full">
    <div class="sticky top-0 z-[15] w-full bg-white dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800 px-4 sm:px-6 min-h-12 flex items-center justify-between gap-4">
        <div class="flex items-center gap-3 min-w-0 py-2 sm:py-0">
            <h1 class="text-sm font-bold text-zinc-900 dark:text-white tracking-tight shrink-0">Notifikasi</h1>
            <span class="hidden md:inline text-xs text-zinc-400 dark:text-zinc-500 truncate">Daftar pemberitahuan aktivitas workspace dan task Anda</span>
        </div>

        <div class="flex gap-2 shrink-0">
            @if(auth()->user()->unreadNotifications()->count() > 0)
                <flux:button wire:click="markAllAsRead" variant="subtle" icon="check-circle" size="xs">
                    Tandai Semua Dibaca
                </flux:button>
            @endif
            @if(auth()->user()->notifications()->count() > 0)
                <flux:button wire:click="deleteAll" wire:confirm="Hapus seluruh riwayat notifikasi?" variant="danger" icon="trash" size="xs">
                    Bersihkan Semua
                </flux:button>
            @endif
        </div>
    </div>

    <div class="max-w-4xl mx-auto p-4 sm:p-6">
    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-xl overflow-hidden shadow-sm">
        @if($notifications->count() > 0)
            <div class="divide-y divide-zinc-200 dark:divide-zinc-800">
                @foreach ($notifications as $notification)
                    <div class="group relative flex items-center gap-4 p-5 transition-all duration-200 {{ $notification->read_at ? 'bg-transparent opacity-60 hover:opacity-90' : 'bg-blue-50/70 dark:bg-blue-900/20 hover:bg-blue-100/70 dark:hover:bg-blue-900/30' }}">
                        <div class="shrink-0">
                            <div class="flex h-10 w-10 items-center justify-center rounded-full bg-white dark:bg-zinc-800 ring-1 ring-zinc-200 dark:ring-zinc-700 shadow-sm">
                                <flux:icon.bell class="h-5 w-5 {{ $notification->read_at ? 'text-zinc-400' : 'text-indigo-500' }}" />
                            </div>
                        </div>

                        <div class="flex-1 min-w-0">
                            <div class="flex justify-between items-start gap-4">
                                <div>
                                    <p class="text-sm font-semibold text-zinc-900 dark:text-zinc-100 mb-1">
                                        {{ $notification->data['title'] ?? 'Pemberitahuan Sistem' }}
                                    </p>
                                    <p class="text-sm text-zinc-600 dark:text-zinc-400 break-words leading-relaxed">
                                        {{ $notification->data['message'] ?? '' }}
                                    </p>
                                </div>
                                <span class="shrink-0 text-xs text-zinc-400 font-medium bg-zinc-100 dark:bg-zinc-800 px-2 py-1 rounded-md">
                                    {{ $notification->created_at->diffForHumans() }}
                                </span>
                            </div>

                            @if(isset($notification->data['url']))
                                <div class="mt-3">
                                    <flux:button href="{{ $notification->data['url'] }}" wire:navigate variant="ghost" size="sm" class="text-blue-600 dark:text-blue-400 -ml-3">
                                        Lihat Detail &rarr;
                                    </flux:button>
                                </div>
                            @endif
                        </div>

                        <div class="absolute right-4 bottom-4 flex items-center gap-1 opacity-100 lg:opacity-0 group-hover:opacity-100 transition-opacity">
                            @if (!$notification->read_at)
                                <flux:button wire:click="markAsRead('{{ $notification->id }}')" variant="ghost" size="sm" icon="check" class="text-zinc-500" title="Tandai dibaca" />
                            @endif
                            <flux:button wire:click="delete('{{ $notification->id }}')" wire:confirm="Hapus notifikasi ini?" variant="ghost" size="sm" icon="trash" class="text-rose-500" title="Hapus" />
                        </div>

                        @if (!$notification->read_at)
                            <div class="absolute left-0 top-1/2 -translate-y-1/2 w-1 h-12 bg-blue-500 rounded-r"></div>
                        @endif
                    </div>
                @endforeach
            </div>

            @if($notifications->hasPages())
                <div class="p-4 border-t border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-800/50">
                    {{ $notifications->links() }}
                </div>
            @endif
        @else
            <div class="py-16 px-6 text-center flex flex-col items-center">
                <div class="h-16 w-16 bg-zinc-100 dark:bg-zinc-800 rounded-full flex items-center justify-center mb-4">
                    <flux:icon.bell-slash class="h-8 w-8 text-zinc-400 dark:text-zinc-500" />
                </div>
                <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100 mb-1">Belum ada notifikasi</h3>
                <p class="text-sm text-zinc-500 dark:text-zinc-400 max-w-sm mx-auto">
                    Pemberitahuan penugasan task, komentar, keanggotaan workspace, dan pengingat deadline akan muncul di sini.
                </p>
            </div>
        @endif
    </div>
    </div>
</div>
