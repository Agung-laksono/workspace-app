@php
    $startOfMonth = \Carbon\Carbon::create($calendarYear, $calendarMonth, 1)->startOfMonth();
    $endOfMonth = $startOfMonth->copy()->endOfMonth();
    $gridStart = $startOfMonth->copy()->startOfWeek(\Carbon\Carbon::MONDAY);
    $gridEnd = $endOfMonth->copy()->endOfWeek(\Carbon\Carbon::SUNDAY);

    $tasksByDate = collect($projects)
        ->filter(fn ($p) => !empty($p['due_date']))
        ->groupBy(fn ($p) => \Carbon\Carbon::parse($p['due_date'])->format('Y-m-d'));

    $unscheduled = collect($projects)->filter(fn ($p) => empty($p['due_date']));
@endphp

<div class="p-4 sm:p-6 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-zinc-900 p-4 rounded-2xl border border-zinc-200 dark:border-zinc-800 shadow-sm">
        <div class="flex items-center gap-3">
            <h2 class="text-base sm:text-lg font-bold text-zinc-900 dark:text-white">
                {{ $startOfMonth->translatedFormat('F Y') }}
            </h2>
            <flux:button size="xs" variant="subtle" wire:click="goToCalendarToday">Hari Ini</flux:button>
        </div>
        <div class="flex items-center gap-1.5">
            <flux:button size="sm" variant="ghost" icon="chevron-left" wire:click="prevCalendarMonth" />
            <flux:button size="sm" variant="ghost" icon="chevron-right" wire:click="nextCalendarMonth" />
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-4 gap-4">
        <div class="xl:col-span-3 bg-white dark:bg-zinc-900 rounded-2xl border border-zinc-200 dark:border-zinc-800 shadow-sm overflow-hidden">
            <div class="grid grid-cols-7 border-b border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-800/50 text-center text-[11px] font-bold uppercase tracking-wider text-zinc-500 py-2.5">
                <div>Sen</div><div>Sel</div><div>Rab</div><div>Kam</div><div>Jum</div><div>Sab</div><div>Min</div>
            </div>
            <div class="grid grid-cols-7 auto-rows-fr divide-x divide-y divide-zinc-100 dark:divide-zinc-800">
                @for($day = $gridStart->copy(); $day->lte($gridEnd); $day->addDay())
                    @php
                        $dateKey = $day->format('Y-m-d');
                        $isCurrentMonth = $day->month === $calendarMonth;
                        $isToday = $day->isToday();
                        $dayTasks = $tasksByDate->get($dateKey, collect());
                    @endphp
                    <div class="min-h-[108px] p-2 {{ $isCurrentMonth ? 'bg-white dark:bg-zinc-900' : 'bg-zinc-50/70 dark:bg-zinc-950/40 opacity-60' }}">
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="inline-flex items-center justify-center w-6 h-6 rounded-full text-xs font-bold {{ $isToday ? 'bg-indigo-600 text-white' : 'text-zinc-700 dark:text-zinc-300' }}">
                                {{ $day->day }}
                            </span>
                            @if($dayTasks->isNotEmpty())
                                <span class="text-[10px] font-semibold text-zinc-400">{{ $dayTasks->count() }}</span>
                            @endif
                        </div>
                        <div class="space-y-1">
                            @foreach($dayTasks->take(3) as $t)
                                @php
                                    $isDone = !empty($t['completed_at']);
                                    $isOverdue = !$isDone && $day->lt(\Carbon\Carbon::today());
                                @endphp
                                <button type="button"
                                        @click="$flux.modal('task-detail').show(); window.dispatchEvent(new CustomEvent('task-loading')); Livewire.dispatch('open-task-modal', { taskId: {{ $t['id'] }}, columns: {{ json_encode($columns) }} })"
                                        class="w-full text-left px-1.5 py-1 rounded-md text-[11px] font-medium truncate transition-colors {{ $isDone ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300 line-through' : ($isOverdue ? 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-300' : 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300 hover:bg-indigo-100') }}"
                                        title="{{ $t['title'] }}">
                                    {{ $t['title'] }}
                                </button>
                            @endforeach
                            @if($dayTasks->count() > 3)
                                <div class="text-[10px] text-zinc-400 font-medium px-1">+{{ $dayTasks->count() - 3 }} lainnya</div>
                            @endif
                        </div>
                    </div>
                @endfor
            </div>
        </div>

        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-zinc-200 dark:border-zinc-800 shadow-sm p-4 space-y-3 h-fit">
            <h3 class="text-xs font-bold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                Tanpa Deadline ({{ $unscheduled->count() }})
            </h3>
            <div class="space-y-2 max-h-[520px] overflow-y-auto custom-scrollbar">
                @forelse($unscheduled as $uTask)
                    <button type="button"
                            @click="$flux.modal('task-detail').show(); window.dispatchEvent(new CustomEvent('task-loading')); Livewire.dispatch('open-task-modal', { taskId: {{ $uTask['id'] }}, columns: {{ json_encode($columns) }} })"
                            class="w-full text-left p-2.5 rounded-xl border border-zinc-200 dark:border-zinc-800 hover:border-indigo-300 dark:hover:border-indigo-700 bg-zinc-50/50 dark:bg-zinc-800/40 text-xs font-semibold text-zinc-800 dark:text-zinc-200 transition-colors">
                        {{ $uTask['title'] }}
                    </button>
                @empty
                    <p class="text-xs text-zinc-400 italic">Semua tugas sudah memiliki deadline.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
