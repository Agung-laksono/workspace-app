@props([
    'title' => 'EDITOR CATATAN',
    'subtitle' => 'RICH TEXT MODE',
    'wireModel' => 'tempNoteContent',
    'onSave' => 'saveEditor()',
    'onCancel' => 'showEditor = false',
    'showVariable' => 'showEditor',
])

<dialog wire:ignore.self
        data-rich-editor-modal
        x-effect="if ({{ $showVariable }}) { if (!$el.open) $el.showModal(); } else { if ($el.open) $el.close(); }"
        @cancel.prevent="if ($el.querySelector('.tinymce-aux-host .tox-dialog, .tinymce-aux-host .tox-menu, .tox-silver-sink .tox-dialog, .tox-silver-sink .tox-menu')) return; {{ $onCancel }}"
        @click.self="{{ $onCancel }}"
        class="fixed inset-0 m-0 p-4 sm:p-6 w-screen h-screen max-w-none max-h-none bg-transparent border-0 outline-none shadow-none items-center justify-center overflow-visible backdrop:bg-zinc-900/55 dark:backdrop:bg-zinc-950/80 backdrop:backdrop-blur-sm">

    <div class="relative bg-white dark:bg-zinc-900 rounded-xl shadow-2xl w-full max-w-[850px] h-[90vh] max-h-full overflow-hidden flex flex-col border border-zinc-200/80 dark:border-zinc-800">

        <div class="p-4 border-b border-zinc-200 dark:border-zinc-800 flex justify-between items-center bg-white dark:bg-zinc-900 shrink-0">
            <div>
                <h3 class="font-semibold text-lg text-zinc-800 dark:text-zinc-100 uppercase tracking-widest">{{ $title }}</h3>
                <p class="text-[10px] text-zinc-400 tracking-wider uppercase mt-0.5">{{ $subtitle }}</p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="{{ $onCancel }}"
                        class="text-zinc-400 hover:text-rose-500 transition-colors p-2 rounded-full hover:bg-rose-50 dark:hover:bg-rose-900/20">
                    <flux:icon.x-mark class="w-5 h-5" />
                </button>
            </div>
        </div>

        <div class="flex-1 min-h-0 relative p-2 sm:p-4 w-full max-w-full flex flex-col" wire:ignore>
            <div class="flex-1 min-h-0 w-full max-w-full border border-zinc-200 dark:border-zinc-700 rounded-lg bg-white dark:bg-zinc-900 shadow-sm flex flex-col overflow-hidden">
                <x-rich-editor wire:model="{{ $wireModel }}" height="100%" />
            </div>
        </div>

        <div x-data="{ isSaving: false }" class="p-4 border-t border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 flex justify-end gap-2 shrink-0">
            <flux:button variant="ghost" @click="{{ $onCancel }}" x-bind:disabled="isSaving"> Batal </flux:button>
            <flux:button variant="primary" @click="isSaving = true; try { {{ $onSave }} } finally { isSaving = false; }" x-bind:disabled="isSaving" class="min-w-[140px]">
                <span x-show="!isSaving" class="flex items-center gap-2 justify-center"><flux:icon.check class="w-4 h-4" /> Simpan Catatan</span>
                <span x-show="isSaving" x-cloak class="flex items-center gap-2 justify-center">
                    <svg class="animate-spin h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                    Menyimpan...
                </span>
            </flux:button>
        </div>
    </div>

    <div class="tinymce-aux-host" wire:ignore></div>
</dialog>

@once
<style>
    dialog[data-rich-editor-modal][open] {
        display: flex;
    }
    dialog[data-rich-editor-modal]:not([open]) {
        display: none;
    }
</style>
@endonce
