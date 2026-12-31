<flux:modal name="board-trash" wire:key="board-trash-modal" wire:model.live="showTrashModal" class="w-full max-w-2xl">
    @if($isAdminOrLeader && $showTrashModal)
    <div class="p-4 sm:p-6 space-y-4 max-h-[80vh] overflow-y-auto custom-scrollbar">
        <div class="flex items-center justify-between border-b border-zinc-200 dark:border-zinc-800 pb-3">
            <div>
                <h2 class="text-lg font-bold text-zinc-900 dark:text-white flex items-center gap-2">
                    <flux:icon.trash class="w-5 h-5 text-red-500" />
                    Trash (Tugas Terhapus)
                </h2>
                <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">Pulihkan tugas yang terhapus atau hapus secara permanen.</p>
            </div>
        </div>

        @php
            $trashedTasks = $this->trashedTasks;
        @endphp

        @if($trashedTasks->isEmpty())
            <div class="py-12 text-center text-sm text-zinc-400">
                Trash kosong.
            </div>
        @else
            <div class="divide-y divide-zinc-200 dark:divide-zinc-800 border border-zinc-200 dark:border-zinc-800 rounded-xl overflow-hidden">
                @foreach($trashedTasks as $tTask)
                    <div class="p-3 flex items-center justify-between gap-3 bg-white dark:bg-zinc-900">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-zinc-800 dark:text-zinc-200 truncate">{{ $tTask->title }}</p>
                            <p class="text-[11px] text-zinc-400">Dihapus {{ $tTask->deleted_at?->diffForHumans() }}</p>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <flux:button size="xs" variant="subtle" icon="arrow-uturn-left" wire:click="restoreTask({{ $tTask->id }})">Pulihkan</flux:button>
                            <flux:button size="xs" variant="danger" icon="trash" wire:click="forceDeleteTask({{ $tTask->id }})" wire:confirm="Hapus permanen tugas ini? Tindakan ini tidak bisa dibatalkan.">Hapus Permanen</flux:button>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
    @endif
</flux:modal>
