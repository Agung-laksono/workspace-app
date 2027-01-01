@php
    $leafColumns = collect($columns)->filter(function ($col) use ($columns) {
        return collect($columns)->where('parent_id', $col['id'])->isEmpty();
    })->values();
    $colMap = collect($columns)->keyBy('id');
@endphp

<div class="p-4 sm:p-6 space-y-4">
    {{-- Bulk Action Toolbar --}}
    @if($isAdminOrLeader && count($selectedTaskIds) > 0)
    <div class="flex flex-wrap items-center justify-between gap-3 p-3 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800/60">
        <div class="flex items-center gap-2 text-xs font-semibold text-indigo-800 dark:text-indigo-200">
            <flux:icon.check-circle class="w-4 h-4 text-indigo-500" />
            <span>{{ count($selectedTaskIds) }} tugas dipilih</span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <select wire:model="bulkTargetColumnId" class="h-8 text-xs rounded-lg border border-indigo-200 dark:border-indigo-700 bg-white dark:bg-zinc-900 px-2.5 text-zinc-700 dark:text-zinc-200">
                <option value="">Pindah ke kolom...</option>
                @foreach($leafColumns as $lCol)
                    <option value="{{ $lCol['id'] }}">{{ $lCol['title'] }}</option>
                @endforeach
            </select>
            <flux:button size="xs" variant="primary" wire:click="applyBulkMove" :disabled="empty($bulkTargetColumnId)">Pindahkan</flux:button>

            <select wire:model="bulkPriority" class="h-8 text-xs rounded-lg border border-indigo-200 dark:border-indigo-700 bg-white dark:bg-zinc-900 px-2.5 text-zinc-700 dark:text-zinc-200">
                <option value="">Ubah prioritas...</option>
                <option value="critical">Critical</option>
                <option value="high">High</option>
                <option value="normal">Normal</option>
                <option value="low">Low</option>
            </select>
            <flux:button size="xs" variant="subtle" wire:click="applyBulkPriority" :disabled="empty($bulkPriority)">Terapkan</flux:button>
            <flux:button size="xs" variant="ghost" wire:click="$set('selectedTaskIds', [])">Batal</flux:button>
        </div>
    </div>
    @endif

    <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-zinc-200 dark:border-zinc-800 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 dark:border-zinc-800 bg-zinc-50/80 dark:bg-zinc-800/50 text-[11px] font-bold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                        @if($isAdminOrLeader)
                        <th class="p-3 w-10 text-center">
                            <input type="checkbox" wire:click="toggleSelectAllTasks" @checked(count($projects) > 0 && count($selectedTaskIds) === count($projects)) class="rounded border-zinc-300 dark:border-zinc-600 text-indigo-600 focus:ring-indigo-500" />
                        </th>
                        @endif
                        <th class="p-3 cursor-pointer hover:text-zinc-800 dark:hover:text-zinc-200" wire:click="sortTable('title')">
                            Tugas {{ $tableSortField === 'title' ? ($tableSortDirection === 'asc' ? '↑' : '↓') : '' }}
                        </th>
                        <th class="p-3">Status / Kolom</th>
                        <th class="p-3 cursor-pointer hover:text-zinc-800 dark:hover:text-zinc-200" wire:click="sortTable('priority')">
                            Prioritas {{ $tableSortField === 'priority' ? ($tableSortDirection === 'asc' ? '↑' : '↓') : '' }}
                        </th>
                        <th class="p-3">Assignees</th>
                        <th class="p-3 cursor-pointer hover:text-zinc-800 dark:hover:text-zinc-200" wire:click="sortTable('due_date')">
                            Deadline {{ $tableSortField === 'due_date' ? ($tableSortDirection === 'asc' ? '↑' : '↓') : '' }}
                        </th>
                        <th class="p-3">Progress</th>
                        <th class="p-3 text-right">Time Log</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @forelse($projects as $project)
                        @php
                            $col = $colMap->get($project['workspace_column_id']);
                            $pNorm = \App\Models\Task::normalizePriority($project['priority'] ?? 'normal');
                            $pColors = [
                                'critical' => 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
                                'high'     => 'bg-orange-100 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300',
                                'normal'   => 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300',
                                'low'      => 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400',
                            ];
                            $subTotal = count($project['subtasks'] ?? []);
                            $subDone = collect($project['subtasks'] ?? [])->where('is_completed', true)->count();
                            $tableLogs = collect($project['time_logs'] ?? []);
                            $loggedMin = (int) $tableLogs->whereNotNull('end_time')->sum('duration_minutes');
                            $tableActiveTimer = $tableLogs->first(fn ($l) => (int) ($l['user_id'] ?? 0) === (int) auth()->id() && empty($l['end_time']) && !empty($l['start_time']));
                            $isOverdue = !empty($project['due_date']) && empty($project['completed_at']) && \Carbon\Carbon::parse($project['due_date'])->endOfDay()->isPast();
                        @endphp
                        <tr class="hover:bg-zinc-50/80 dark:hover:bg-zinc-800/40 transition-colors cursor-pointer"
                            @click="$flux.modal('task-detail').show(); window.dispatchEvent(new CustomEvent('task-loading')); Livewire.dispatch('open-task-modal', { taskId: {{ $project['id'] }}, columns: {{ json_encode($columns) }} })">
                            @if($isAdminOrLeader)
                            <td class="p-3 text-center" @click.stop>
                                <input type="checkbox" wire:model.live="selectedTaskIds" value="{{ $project['id'] }}" class="rounded border-zinc-300 dark:border-zinc-600 text-indigo-600 focus:ring-indigo-500" />
                            </td>
                            @endif
                            <td class="p-3 font-semibold text-zinc-900 dark:text-zinc-100">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="truncate max-w-xs">{{ $project['title'] }}</span>
                                    @foreach(\App\Models\Task::parsePlatforms($project['platform'] ?? null) as $platName)
                                        <span class="px-1.5 py-0.5 rounded bg-zinc-100 dark:bg-zinc-800 text-[10px] font-medium text-zinc-500">{{ $platName }}</span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="p-3">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-medium bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300">
                                    {{ $col['title'] ?? '-' }}
                                </span>
                            </td>
                            <td class="p-3">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-bold uppercase {{ $pColors[$pNorm] ?? $pColors['normal'] }}">
                                    {{ ucfirst($pNorm) }}
                                </span>
                            </td>
                            <td class="p-3">
                                <div class="flex -space-x-1.5">
                                    @forelse($project['assignees'] ?? [] as $a)
                                        <div class="w-6 h-6 rounded-full bg-indigo-100 dark:bg-indigo-900/40 ring-2 ring-white dark:ring-zinc-900 flex items-center justify-center text-[10px] font-bold text-indigo-700 dark:text-indigo-300" title="{{ $a['name'] }}">
                                            {{ substr($a['name'], 0, 1) }}
                                        </div>
                                    @empty
                                        <span class="text-xs text-zinc-400 italic">-</span>
                                    @endforelse
                                </div>
                            </td>
                            <td class="p-3 text-xs {{ $isOverdue ? 'text-red-600 dark:text-red-400 font-bold' : 'text-zinc-600 dark:text-zinc-400' }}">
                                {{ !empty($project['due_date']) ? \Carbon\Carbon::parse($project['due_date'])->format('d M Y') : '-' }}
                            </td>
                            <td class="p-3 text-xs text-zinc-600 dark:text-zinc-300 tabular-nums">
                                @if($subTotal > 0)
                                    {{ $subDone }}/{{ $subTotal }}
                                @else
                                    -
                                @endif
                            </td>
                            <td class="p-3 text-right text-xs text-zinc-600 dark:text-zinc-300 tabular-nums">
                                @if($tableActiveTimer)
                                    <span wire:key="table-timer-{{ $project['id'] }}-{{ $tableActiveTimer['id'] }}"
                                          x-data="liveTaskTimer({{ \Carbon\Carbon::parse($tableActiveTimer['start_time'])->getTimestampMs() }}, {{ now()->getTimestampMs() }}, {{ $loggedMin }})"
                                          class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-rose-50 dark:bg-rose-950/50 text-rose-600 dark:text-rose-400 font-bold font-mono text-[11px]">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                                        <span x-text="shortClock()">00:00</span>
                                    </span>
                                @else
                                    {{ $loggedMin > 0 ? intdiv($loggedMin, 60) . 'j ' . ($loggedMin % 60) . 'm' : '-' }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $isAdminOrLeader ? 8 : 7 }}" class="p-12 text-center text-sm text-zinc-400">
                                Tidak ada tugas yang cocok dengan filter saat ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
