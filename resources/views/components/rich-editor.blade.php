@props(['height' => '400px', 'id' => 'editor-' . uniqid()])

<div
    x-data="richEditorComponent({
        value: @entangle($attributes->wire('model')),
        height: @js($height),
        uploadUrl: @js(route('media.upload')),
        listUrl: @js(route('media.list')),
        deleteUrl: @js(route('media.delete'))
    })"
    x-init="initEditor()"
    wire:ignore
    class="relative w-full max-w-full flex-1 h-full flex flex-col min-w-0 min-h-0 rich-editor-container"
    style="min-height: {{ $height === '100%' ? '250px' : $height }};"
>
    <div x-show="editorLoading" x-transition.opacity.duration.200ms class="absolute inset-0 z-[10] flex flex-col items-center justify-center bg-white/90 dark:bg-zinc-900/90 backdrop-blur-sm rounded-lg" style="display: none;">
        <svg class="w-8 h-8 text-indigo-500 animate-spin mb-3" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        <span class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Menyiapkan Editor...</span>
    </div>

    <div class="w-full max-w-full flex-1 h-full min-h-0 flex flex-col bg-white dark:bg-zinc-900 relative z-0 rounded-lg overflow-hidden">
        <textarea x-ref="textarea" class="w-full flex-1 h-full border-0 focus:outline-none p-4 text-sm text-zinc-800 dark:text-zinc-200 bg-transparent resize-none"></textarea>
    </div>

    <template x-teleport="body">
        <div x-show="showMedia" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100" x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" style="display: none;" class="fixed inset-0 z-[200] flex flex-col bg-white dark:bg-zinc-900">
            <div class="p-4 border-b border-zinc-200 dark:border-zinc-700 flex items-center justify-between gap-4 shrink-0">
                <div>
                    <h3 class="font-bold text-zinc-800 dark:text-zinc-100 text-base">📁 Media Library</h3>
                    <p class="text-[12px] text-zinc-400 mt-0.5">Kelola dan pilih gambar untuk disisipkan ke catatan.</p>
                </div>
                <div class="flex items-center gap-2">
                    <label class="cursor-pointer bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 rounded-lg text-sm font-medium transition-colors">
                        Upload Baru
                        <input type="file" class="hidden" accept="image/*" multiple @change="uploadMediaFiles($event.target.files)">
                    </label>
                    <button @click="closeMediaLibrary()" type="button" class="text-zinc-400 hover:text-rose-500 transition-colors p-1.5 rounded-full hover:bg-rose-50 dark:hover:bg-rose-900/20">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </div>

            <div class="px-4 py-2 border-b border-zinc-100 dark:border-zinc-800 shrink-0">
                <div class="relative">
                    <svg class="absolute left-2.5 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" x-model="mediaSearch" @input.debounce.400ms="loadMedia()" placeholder="Cari gambar berdasarkan nama..." class="w-full pl-8 pr-4 py-1.5 text-sm rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-800 dark:text-zinc-200 focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
            </div>

            <div class="flex flex-1 overflow-hidden">
                <div class="flex-1 overflow-y-auto p-4 custom-scrollbar" @dragover.prevent="mediaDragover = true" @dragleave.prevent="mediaDragover = false" @drop.prevent="mediaDragover = false; uploadMediaFiles($event.dataTransfer.files)">
                    <div x-show="mediaUploading" class="mb-4 w-full max-w-sm mx-auto flex items-center justify-center gap-2 text-sm text-indigo-600 dark:text-indigo-400 bg-indigo-50 dark:bg-indigo-900/20 p-3 rounded-lg shadow-sm">
                        <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                        Menyimpan gambar...
                    </div>

                    <div x-show="mediaLoading" class="flex justify-center items-center h-40">
                        <svg class="w-8 h-8 text-zinc-300 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                    </div>

                    <div x-show="!mediaLoading && mediaImages.length > 0" class="grid grid-cols-3 sm:grid-cols-4 lg:grid-cols-5 gap-2">
                        <template x-for="img in mediaImages" :key="img.path">
                            <div @click="mediaSelected = img"
                                 :class="mediaSelected?.path === img.path ? 'ring-2 ring-indigo-500 ring-offset-2' : 'ring-1 ring-zinc-200 dark:ring-zinc-700 hover:ring-indigo-300'"
                                 class="relative cursor-pointer rounded-lg overflow-hidden aspect-square bg-zinc-100 dark:bg-zinc-800 group transition-all">
                                <img :src="img.url" :alt="img.name" class="w-full h-full object-cover">
                                <div x-show="mediaSelected?.path === img.path" class="absolute top-1 right-1 w-5 h-5 bg-indigo-500 rounded-full flex items-center justify-center">
                                    <svg class="w-3 h-3 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <div x-show="mediaSelected" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0" class="w-64 border-l border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/50 p-4 flex flex-col shrink-0">
                    <h4 class="font-bold text-sm text-zinc-800 dark:text-zinc-200 mb-4 uppercase tracking-wider">Detail Gambar</h4>
                    <template x-if="mediaSelected">
                        <div class="space-y-4">
                            <div class="rounded-lg overflow-hidden border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 aspect-video flex items-center justify-center">
                                <img :src="mediaSelected.url" class="max-w-full max-h-full object-contain">
                            </div>
                            <div class="space-y-2 text-sm">
                                <div>
                                    <span class="block text-xs text-zinc-400">Nama File</span>
                                    <span class="block text-zinc-800 dark:text-zinc-200 truncate" x-text="mediaSelected.name"></span>
                                </div>
                                <div>
                                    <span class="block text-xs text-zinc-400">Ukuran</span>
                                    <span class="block text-zinc-800 dark:text-zinc-200" x-text="formatSize(mediaSelected.size)"></span>
                                </div>
                            </div>
                            <div class="pt-4 mt-4 border-t border-zinc-200 dark:border-zinc-700 flex flex-col gap-2">
                                <flux:button variant="primary" size="sm" class="w-full" @click="insertSelectedMedia()">Sisipkan ke Editor</flux:button>
                                <flux:button variant="ghost" size="sm" class="w-full text-red-500 hover:bg-red-50 dark:hover:bg-red-900/20" @click="deleteMedia(mediaSelected)">Hapus Permanen</flux:button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </template>
</div>

@once
<style>
    .tox-toolbar__primary { flex-wrap: wrap !important; }
    .tox-tinymce-aux { z-index: 999999 !important; pointer-events: none; }
    .tox-tinymce-aux > * { pointer-events: auto; }
    .tox-tinymce { flex: 1 1 0% !important; min-height: 200px !important; border: none !important; border-radius: 0.5rem !important; }
</style>
@endonce
