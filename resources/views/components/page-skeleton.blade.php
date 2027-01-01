@props([
    'variant' => 'settings',
])
<div data-page-skeleton="{{ $variant }}">
@if($variant === 'board')
<div class="h-screen w-full flex flex-col bg-zinc-50 dark:bg-zinc-950 overflow-hidden">
    <div class="h-12 sm:h-14 border-b border-zinc-200 dark:border-zinc-800 bg-white/90 dark:bg-zinc-900/95 flex items-center justify-between px-3 sm:px-6 shrink-0">
        <div class="flex items-center gap-2 sm:gap-3">
            <div class="w-8 h-8 rounded-lg bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
            <div class="w-28 sm:w-48 h-5 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
        </div>
        <div class="flex items-center gap-1.5 sm:gap-2.5">
            <div class="w-16 sm:w-24 h-8 rounded-lg bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
            <div class="w-8 h-8 rounded-lg bg-zinc-200 dark:bg-zinc-700/80 animate-pulse"></div>
        </div>
    </div>
    <div class="flex-1 overflow-x-auto overflow-y-hidden p-3 sm:p-6">
        <div class="flex h-full gap-3 sm:gap-5 items-start">
            @for($c = 0; $c < 4; $c++)
                <div class="w-[84vw] max-w-[320px] sm:w-80 shrink-0 flex flex-col rounded-2xl bg-zinc-100/80 dark:bg-zinc-900/90 p-3 sm:p-4 border border-zinc-200/70 dark:border-zinc-800">
                    <div class="w-28 h-5 mb-4 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
                    <div class="p-3.5 mb-2.5 rounded-xl bg-white dark:bg-zinc-800/90 border border-zinc-200/60 dark:border-zinc-700/60 space-y-2.5 animate-pulse">
                        <div class="w-3/4 h-4 rounded bg-zinc-200 dark:bg-zinc-700"></div>
                        <div class="w-1/2 h-3 rounded bg-zinc-200/70 dark:bg-zinc-700/60"></div>
                    </div>
                    <div class="p-3.5 mb-2.5 rounded-xl bg-white dark:bg-zinc-800/90 border border-zinc-200/60 dark:border-zinc-700/60 space-y-2.5 animate-pulse">
                        <div class="w-5/6 h-4 rounded bg-zinc-200 dark:bg-zinc-700"></div>
                        <div class="w-2/3 h-3 rounded bg-zinc-200/70 dark:bg-zinc-700/60"></div>
                        <div class="w-1/3 h-3 rounded bg-zinc-200/60 dark:bg-zinc-700/50"></div>
                    </div>
                    @if($c !== 1)
                        <div class="p-3.5 rounded-xl bg-white dark:bg-zinc-800/90 border border-zinc-200/60 dark:border-zinc-700/60 space-y-2 animate-pulse">
                            <div class="w-2/3 h-4 rounded bg-zinc-200 dark:bg-zinc-700"></div>
                            <div class="w-1/2 h-3 rounded bg-zinc-200/70 dark:bg-zinc-700/60"></div>
                        </div>
                    @endif
                </div>
            @endfor
        </div>
    </div>
</div>
@elseif($variant === 'dashboard')
<div class="min-h-full flex flex-col bg-gray-50/50 dark:bg-transparent">
    <div class="h-12 border-b border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 px-4 sm:px-6 flex items-center justify-between">
        <div class="w-36 h-5 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
        <div class="w-32 h-8 rounded-lg bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
    </div>
    <div class="p-4 sm:p-6 space-y-6">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            @for($i = 0; $i < 4; $i++)
                <div class="p-4 rounded-2xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700/80 space-y-2">
                    <div class="w-12 h-7 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
                    <div class="w-24 h-3.5 rounded bg-zinc-200/80 dark:bg-zinc-700/60 animate-pulse"></div>
                </div>
            @endfor
        </div>
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <div class="xl:col-span-2 bg-white dark:bg-zinc-900 rounded-2xl border border-zinc-200 dark:border-zinc-700/80 p-5 space-y-3">
                <div class="w-56 h-5 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
                @for($r = 0; $r < 4; $r++)
                    <div class="h-14 rounded-xl bg-zinc-100 dark:bg-zinc-800 border border-zinc-200/50 dark:border-zinc-700/50 animate-pulse"></div>
                @endfor
            </div>
            <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-zinc-200 dark:border-zinc-700/80 p-5 space-y-3">
                <div class="w-40 h-5 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
                @for($r = 0; $r < 3; $r++)
                    <div class="h-16 rounded-xl bg-zinc-100 dark:bg-zinc-800 border border-zinc-200/50 dark:border-zinc-700/50 animate-pulse"></div>
                @endfor
            </div>
        </div>
    </div>
</div>
@elseif($variant === 'grid')
<div class="min-h-full flex flex-col bg-gray-50/50 dark:bg-transparent">
    <div class="h-12 border-b border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 px-4 sm:px-6 flex items-center justify-between">
        <div class="w-28 h-5 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
        <div class="flex gap-2">
            <div class="w-24 h-8 rounded-lg bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
            <div class="w-32 h-8 rounded-lg bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
        </div>
    </div>
    <div class="p-4 sm:p-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
        @for($i = 0; $i < 4; $i++)
            <div class="rounded-2xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700/80 overflow-hidden">
                <div class="h-24 bg-zinc-200/70 dark:bg-zinc-800 animate-pulse"></div>
                <div class="p-5 space-y-3">
                    <div class="w-3/4 h-5 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
                    <div class="w-full h-3.5 rounded bg-zinc-200/70 dark:bg-zinc-700/60 animate-pulse"></div>
                    <div class="grid grid-cols-3 gap-2 pt-2">
                        <div class="h-12 rounded-lg bg-zinc-100 dark:bg-zinc-800 border border-zinc-200/50 dark:border-zinc-700/50 animate-pulse"></div>
                        <div class="h-12 rounded-lg bg-zinc-100 dark:bg-zinc-800 border border-zinc-200/50 dark:border-zinc-700/50 animate-pulse"></div>
                        <div class="h-12 rounded-lg bg-zinc-100 dark:bg-zinc-800 border border-zinc-200/50 dark:border-zinc-700/50 animate-pulse"></div>
                    </div>
                </div>
            </div>
        @endfor
    </div>
</div>
@elseif($variant === 'list')
<div class="w-full">
    <div class="h-12 border-b border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 px-4 sm:px-6 flex items-center justify-between">
        <div class="w-28 h-4 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
        <div class="w-32 h-7 rounded-lg bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
    </div>
    <div class="max-w-4xl mx-auto p-4 sm:p-6 space-y-3">
        @for($i = 0; $i < 5; $i++)
            <div class="p-4 rounded-xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700/80 flex items-center gap-3">
                <div class="w-9 h-9 rounded-full bg-zinc-200 dark:bg-zinc-700 animate-pulse shrink-0"></div>
                <div class="flex-1 space-y-2">
                    <div class="w-2/3 h-4 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
                    <div class="w-1/3 h-3 rounded bg-zinc-200/70 dark:bg-zinc-700/60 animate-pulse"></div>
                </div>
            </div>
        @endfor
    </div>
</div>
@elseif($variant === 'table')
<div class="w-full">
    <div class="h-11 bg-white dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800 px-4 sm:px-6 flex items-center gap-4">
        @for($t = 0; $t < 4; $t++)
            <div class="w-20 h-4 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
        @endfor
    </div>
    <div class="max-w-5xl mx-auto p-4 sm:p-6 space-y-4">
        <div class="space-y-1.5">
            <div class="w-40 h-6 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
            <div class="w-64 h-4 rounded bg-zinc-200/70 dark:bg-zinc-700/60 animate-pulse"></div>
        </div>
        <div class="flex justify-between gap-3">
            <div class="w-64 h-9 rounded-lg bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
            <div class="w-32 h-9 rounded-lg bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
        </div>
        <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-700/80 p-4 space-y-3">
            @for($r = 0; $r < 5; $r++)
                <div class="h-12 rounded-lg bg-zinc-100 dark:bg-zinc-800 border border-zinc-200/50 dark:border-zinc-700/50 animate-pulse"></div>
            @endfor
        </div>
    </div>
</div>
@elseif($variant === 'okr-kpi')
<div class="space-y-4 py-2">
    <div class="flex items-center justify-between gap-3">
        <div class="w-40 h-6 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
        <div class="w-28 h-8 rounded-lg bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @for($i = 0; $i < 2; $i++)
            <div class="p-4 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-100/80 dark:bg-zinc-900/75 space-y-3">
                <div class="w-2/3 h-5 rounded bg-zinc-300/80 dark:bg-zinc-700 animate-pulse"></div>
                <div class="w-full h-2.5 rounded-full bg-zinc-200 dark:bg-zinc-700/80 animate-pulse"></div>
                <div class="w-1/2 h-4 rounded bg-zinc-200/80 dark:bg-zinc-700/60 animate-pulse"></div>
            </div>
        @endfor
    </div>
</div>
@else
<div class="w-full">
    <div class="h-11 bg-white dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800 px-4 sm:px-6 flex items-center gap-4">
        @for($t = 0; $t < 4; $t++)
            <div class="w-20 h-4 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
        @endfor
    </div>
    <div class="max-w-4xl mx-auto p-4 sm:p-6 space-y-5">
        <div class="space-y-1.5">
            <div class="w-44 h-6 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
            <div class="w-72 h-4 rounded bg-zinc-200/70 dark:bg-zinc-700/60 animate-pulse"></div>
        </div>
        <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-700/80 p-5 space-y-4">
            @for($r = 0; $r < 4; $r++)
                <div class="space-y-2">
                    <div class="w-32 h-3.5 rounded bg-zinc-200 dark:bg-zinc-700 animate-pulse"></div>
                    <div class="w-full h-10 rounded-lg bg-zinc-100 dark:bg-zinc-800 border border-zinc-200/50 dark:border-zinc-700/50 animate-pulse"></div>
                </div>
            @endfor
        </div>
    </div>
</div>
@endif
</div>
