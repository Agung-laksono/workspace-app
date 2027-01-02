@props(['searchModel' => null, 'searchPlaceholder' => 'Cari...', 'title' => null])

<div data-docked-toolbar
     x-data="{
        searchFocused: false,
        searchOpen: false,
        searchValue: '',
        blurTimer: null,
        lastScroll: 0,
        show: true,
        initSearch() {
            @if($searchModel)
            if (typeof $wire !== 'undefined') {
                const initial = $wire.get('{{ $searchModel }}');
                this.searchValue = initial ? String(initial) : '';
                if (this.searchValue.length > 0) this.searchOpen = true;
                $wire.$watch('{{ $searchModel }}', (val) => {
                    this.searchValue = val ? String(val) : '';
                    if (this.searchValue.length > 0) {
                        this.searchOpen = true;
                    } else if (!this.searchFocused) {
                        this.searchOpen = false;
                    }
                });
            }
            @endif
        },
        clearSearch() {
            clearTimeout(this.blurTimer);
            this.searchValue = '';
            const input = this.$refs.searchBox?.querySelector('input');
            if (input) {
                input.value = '';
                input.focus();
            }
            @if($searchModel)
            if (typeof $wire !== 'undefined') {
                $wire.set('{{ $searchModel }}', '');
            }
            @endif
        }
     }"
     x-init="initSearch()"
     @scroll.window="
        let current = window.scrollY;
        if (current > 50 && current > lastScroll) { show = false; }
        else if (current < lastScroll) { show = true; }
        lastScroll = current;
     "
     class="sticky top-0 z-[15] flex items-center justify-between gap-2 sm:gap-4 bg-white dark:bg-zinc-900 px-4 py-2 sm:px-5 sm:h-12 sm:py-0 border-b border-zinc-200 dark:border-zinc-800 rounded-none shadow-none transition-transform duration-300"
     :class="show ? 'translate-y-0' : '-translate-y-full'">

    @if($title)
        <div class="flex items-center gap-2 min-w-0">
            <h1 class="text-sm font-bold text-zinc-900 dark:text-white truncate">{{ $title }}</h1>
        </div>
    @endif

    @if($searchModel)
        <div x-ref="searchBox" class="relative flex-1 min-w-0 max-w-md">
            <flux:input
                x-on:focus="clearTimeout(blurTimer); searchFocused = window.innerWidth < 640"
                x-on:blur="searchFocused = false"
                x-on:input="searchValue = $event.target.value"
                x-on:keydown.escape="$event.target.blur()"
                wire:model.live.debounce.300ms="{{ $searchModel }}"
                icon="magnifying-glass"
                placeholder="{{ $searchPlaceholder }}"
                class="[&_input]:h-8 [&_input]:text-xs [&_input]:pr-8"
            />
            <button type="button"
                    x-show="searchValue.length > 0"
                    x-cloak
                    @mousedown.prevent
                    @click="clearSearch()"
                    title="Bersihkan Pencarian"
                    aria-label="Bersihkan Pencarian"
                    class="absolute right-2 top-1/2 -translate-y-1/2 w-5 h-5 rounded-full flex items-center justify-center text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 hover:bg-zinc-200/70 dark:hover:bg-zinc-700/70 transition-colors cursor-pointer">
                <flux:icon.x-mark class="w-3.5 h-3.5" />
            </button>
        </div>
    @endif

    <div data-docked-actions class="{{ ($searchModel || $title) ? '' : 'w-full justify-end ' }}flex items-center shrink-0 gap-2 ml-auto">
        {{ $slot }}
    </div>
</div>
