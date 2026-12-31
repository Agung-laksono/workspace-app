@php
    $timelineTasks = collect($projects)
        ->filter(fn ($p) => !empty($p['start_date']) || !empty($p['due_date']))
        ->map(function ($p) {
            $start = !empty($p['start_date'])
                ? \Carbon\Carbon::parse($p['start_date'])->startOfDay()
                : \Carbon\Carbon::parse($p['due_date'])->startOfDay()->subDays(3);
            $end = !empty($p['due_date'])
                ? \Carbon\Carbon::parse($p['due_date'])->startOfDay()
                : $start->copy()->addDays(3);
            if ($end->lt($start)) {
                $end = $start->copy();
            }
            $p['_tl_start'] = $start;
            $p['_tl_end'] = $end;
            return $p;
        })
        ->sortBy('_tl_start')
        ->values();

    $rangeStart = $timelineTasks->isNotEmpty() ? $timelineTasks->min('_tl_start')->copy()->subDays(1) : \Carbon\Carbon::today()->startOfWeek();
    $rangeEnd = $timelineTasks->isNotEmpty() ? $timelineTasks->max('_tl_end')->copy()->addDays(2) : $rangeStart->copy()->addDays(14);
    $totalDays = max(7, (int) $rangeStart->diffInDays($rangeEnd) + 1);
@endphp

<div class="p-4 sm:p-6 space-y-4">
    <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-zinc-200 dark:border-zinc-800 shadow-sm p-4 sm:p-6">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h2 class="text-base font-bold text-zinc-900 dark:text-white">Timeline / Gantt Jadwal Tugas</h2>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">Menampilkan tugas yang memiliki Start Date atau Due Date ({{ $timelineTasks->count() }} tugas).</p>
            </div>
            <div class="text-xs text-zinc-500 font-medium">
                {{ $rangeStart->format('d M') }} — {{ $rangeEnd->format('d M Y') }}
            </div>
        </div>

        @if($timelineTasks->isEmpty())
            <div class="py-16 text-center text-sm text-zinc-400">
                Belum ada tugas dengan Start Date atau Due Date. Atur tanggal pada detail tugas untuk melihat timeline.
            </div>
        @else
            <div class="space-y-3 overflow-x-auto custom-scrollbar pb-2">
                @foreach($timelineTasks as $t)
                    @php
                        $offsetDays = max(0, (int) $rangeStart->diffInDays($t['_tl_start']));
                        $spanDays = max(1, (int) $t['_tl_start']->diffInDays($t['_tl_end']) + 1);
                        $leftPct = round(($offsetDays / $totalDays) * 100, 2);
                        $widthPct = max(4, round(($spanDays / $totalDays) * 100, 2));
                        $isDone = !empty($t['completed_at']);
                        $isOverdue = !$isDone && !empty($t['due_date']) && \Carbon\Carbon::parse($t['due_date'])->endOfDay()->isPast();
                        $barClass = $isDone ? 'bg-emerald-500' : ($isOverdue ? 'bg-rose-500' : 'bg-indigo-500');
                    @endphp
                    <div class="grid grid-cols-12 items-center gap-3 py-1.5 border-b border-zinc-100 dark:border-zinc-800/70 last:border-0 min-w-[680px]">
                        <button type="button"
                                @click="$flux.modal('task-detail').show(); window.dispatchEvent(new CustomEvent('task-loading')); Livewire.dispatch('open-task-modal', { taskId: {{ $t['id'] }}, columns: {{ json_encode($columns) }} })"
                                class="col-span-4 text-left text-xs font-semibold text-zinc-800 dark:text-zinc-200 hover:text-indigo-600 dark:hover:text-indigo-400 truncate pr-2">
                            {{ $t['title'] }}
                            <span class="block text-[10px] font-normal text-zinc-400">
                                {{ $t['_tl_start']->format('d M') }} → {{ $t['_tl_end']->format('d M') }}
                            </span>
                        </button>
                        <div class="col-span-8 relative h-7 bg-zinc-100 dark:bg-zinc-800/70 rounded-lg overflow-hidden">
                            <button type="button"
                                    @click="$flux.modal('task-detail').show(); window.dispatchEvent(new CustomEvent('task-loading')); Livewire.dispatch('open-task-modal', { taskId: {{ $t['id'] }}, columns: {{ json_encode($columns) }} })"
                                    style="left: {{ $leftPct }}%; width: {{ min(100 - $leftPct, $widthPct) }}%;"
                                    class="absolute top-1 bottom-1 {{ $barClass }} text-white text-[10px] font-bold px-2 rounded-md flex items-center truncate shadow-sm hover:opacity-90 transition-opacity"
                                    title="{{ $t['title'] }} ({{ $t['_tl_start']->format('d M') }} - {{ $t['_tl_end']->format('d M') }})">
                                {{ $spanDays }}h
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
