<div class="min-h-full flex flex-col bg-gray-50/50 dark:bg-transparent">
    <x-table.header title="Dashboard PM">
        <flux:button href="{{ route('workspaces.index') }}" wire:navigate variant="primary" size="sm" icon="briefcase">
            Semua Workspace
        </flux:button>
    </x-table.header>

    <div class="p-4 sm:p-6 space-y-6">
        {{-- Summary KPIs --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <button type="button" wire:click="$set('taskFilter', 'all')" class="text-left p-4 rounded-2xl bg-white dark:bg-zinc-900 border {{ $taskFilter === 'all' ? 'border-indigo-400 ring-2 ring-indigo-500/20' : 'border-zinc-200 dark:border-zinc-800' }} shadow-sm hover:border-indigo-300 transition-all cursor-pointer">
                <div class="text-2xl font-bold text-indigo-600 dark:text-indigo-400 tabular-nums">{{ $counts['total'] }}</div>
                <div class="text-xs font-semibold text-zinc-500 dark:text-zinc-400 mt-1">Tugas Aktif Saya</div>
            </button>
            <button type="button" wire:click="$set('taskFilter', 'overdue')" class="text-left p-4 rounded-2xl bg-white dark:bg-zinc-900 border {{ $taskFilter === 'overdue' ? 'border-rose-400 ring-2 ring-rose-500/20' : 'border-zinc-200 dark:border-zinc-800' }} shadow-sm hover:border-rose-300 transition-all cursor-pointer">
                <div class="text-2xl font-bold text-rose-600 dark:text-rose-400 tabular-nums">{{ $counts['overdue'] }}</div>
                <div class="text-xs font-semibold text-zinc-500 dark:text-zinc-400 mt-1">Terlambat (Overdue)</div>
            </button>
            <button type="button" wire:click="$set('taskFilter', 'today')" class="text-left p-4 rounded-2xl bg-white dark:bg-zinc-900 border {{ $taskFilter === 'today' ? 'border-amber-400 ring-2 ring-amber-500/20' : 'border-zinc-200 dark:border-zinc-800' }} shadow-sm hover:border-amber-300 transition-all cursor-pointer">
                <div class="text-2xl font-bold text-amber-600 dark:text-amber-400 tabular-nums">{{ $counts['today'] }}</div>
                <div class="text-xs font-semibold text-zinc-500 dark:text-zinc-400 mt-1">Deadline Hari Ini</div>
            </button>
            <button type="button" wire:click="$set('taskFilter', 'week')" class="text-left p-4 rounded-2xl bg-white dark:bg-zinc-900 border {{ $taskFilter === 'week' ? 'border-emerald-400 ring-2 ring-emerald-500/20' : 'border-zinc-200 dark:border-zinc-800' }} shadow-sm hover:border-emerald-300 transition-all cursor-pointer">
                <div class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 tabular-nums">{{ $counts['week'] }}</div>
                <div class="text-xs font-semibold text-zinc-500 dark:text-zinc-400 mt-1">7 Hari ke Depan</div>
            </button>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            {{-- My Tasks Cross-Workspace --}}
            <div class="{{ $canSeePortfolio ? 'xl:col-span-2' : 'xl:col-span-3' }} bg-white dark:bg-zinc-900 rounded-2xl border border-zinc-200 dark:border-zinc-800 shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b border-zinc-200 dark:border-zinc-800 flex items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-zinc-900 dark:text-white">Daftar Tugas Saya (Lintas Workspace)</h2>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">Prioritaskan pekerjaan yang mendekati atau melewati deadline.</p>
                    </div>
                </div>
                <div class="divide-y divide-zinc-100 dark:divide-zinc-800 max-h-[480px] overflow-y-auto custom-scrollbar">
                    @forelse($myTasks as $task)
                        @php
                            $pNorm = \App\Models\Task::normalizePriority($task->priority);
                            $isOverdue = $task->due_date && $task->due_date->lt(\Carbon\Carbon::today());
                            $isToday = $task->due_date && $task->due_date->isToday();
                        @endphp
                        <a href="{{ route('workspaces.show', $task->workspace_id) }}" wire:navigate class="flex items-center justify-between gap-3 px-5 py-3.5 hover:bg-zinc-50 dark:hover:bg-zinc-800/40 transition-colors">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2 mb-1">
                                    <span class="px-2 py-0.5 rounded bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 text-[10px] font-bold">
                                        {{ $task->workspace?->name }}
                                    </span>
                                    <span class="text-[11px] text-zinc-400">{{ $task->workspaceColumn?->title }}</span>
                                    @if(in_array($pNorm, ['critical', 'high'], true))
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase {{ $pNorm === 'critical' ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' : 'bg-orange-100 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300' }}">
                                            {{ $pNorm }}
                                        </span>
                                    @endif
                                </div>
                                <p class="text-sm font-semibold text-zinc-900 dark:text-zinc-100 truncate">{{ $task->title }}</p>
                            </div>
                            <div class="shrink-0 text-right">
                                @if($task->due_date)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold {{ $isOverdue ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300' : ($isToday ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300') }}">
                                        {{ $task->due_date->format('d M Y') }}
                                    </span>
                                @else
                                    <span class="text-xs text-zinc-400">Tanpa deadline</span>
                                @endif
                            </div>
                        </a>
                    @empty
                        <div class="py-12 text-center text-sm text-zinc-400">
                            Tidak ada tugas pada kategori ini. Kerja bagus!
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- Portfolio Health (Leader/Admin/Manager/Observer only) --}}
            @if($canSeePortfolio)
            <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-zinc-200 dark:border-zinc-800 shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b border-zinc-200 dark:border-zinc-800">
                    <h2 class="text-base font-bold text-zinc-900 dark:text-white">Kesehatan Portfolio</h2>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">Ringkasan progres per workspace aktif.</p>
                </div>
                <div class="p-4 space-y-3 max-h-[480px] overflow-y-auto custom-scrollbar">
                    @forelse($portfolio as $ws)
                        <a href="{{ route('workspaces.show', $ws['id']) }}" wire:navigate class="block p-3.5 rounded-xl border border-zinc-200 dark:border-zinc-800 hover:border-indigo-300 dark:hover:border-indigo-700 bg-zinc-50/50 dark:bg-zinc-800/30 transition-all space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-bold text-zinc-900 dark:text-zinc-100 truncate">{{ $ws['name'] }}</span>
                                @if($ws['overdue_tasks'] > 0)
                                    <span class="px-2 py-0.5 rounded-full bg-rose-100 dark:bg-rose-900/40 text-rose-700 dark:text-rose-300 text-[10px] font-bold shrink-0">
                                        {{ $ws['overdue_tasks'] }} terlambat
                                    </span>
                                @endif
                            </div>
                            <div>
                                <div class="flex justify-between text-[11px] text-zinc-500 mb-1">
                                    <span>Selesai {{ $ws['done_tasks'] }}/{{ $ws['total_tasks'] }}</span>
                                    <span class="font-bold text-zinc-700 dark:text-zinc-300">{{ $ws['completion_pct'] }}%</span>
                                </div>
                                <div class="h-1.5 rounded-full bg-zinc-200 dark:bg-zinc-800 overflow-hidden">
                                    <div class="h-full bg-indigo-500 rounded-full" style="width: {{ $ws['completion_pct'] }}%"></div>
                                </div>
                            </div>
                            <div class="flex items-center justify-between text-[11px] text-zinc-500">
                                <span>OKR: <strong class="text-zinc-700 dark:text-zinc-300">{{ $ws['okr_avg'] }}%</strong></span>
                                <span>KPI aktif: <strong class="text-zinc-700 dark:text-zinc-300">{{ $ws['kpi_count'] }}</strong></span>
                                <span>{{ $ws['members_count'] }} anggota</span>
                            </div>
                        </a>
                    @empty
                        <div class="py-10 text-center text-sm text-zinc-400">Belum ada workspace aktif.</div>
                    @endforelse
                </div>
            </div>
            @endif
        </div>

        {{-- Team Workload (Managers / Leaders / Admins) --}}
        @if($hasManagedWorkspaces && $teamWorkload->isNotEmpty())
        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-zinc-200 dark:border-zinc-800 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-zinc-200 dark:border-zinc-800">
                <h2 class="text-base font-bold text-zinc-900 dark:text-white">Radar Beban Kerja Tim</h2>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">Pantau distribusi tugas aktif, prioritas tinggi, dan jam kerja 7 hari terakhir pada workspace yang Anda kelola.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 dark:border-zinc-800 bg-zinc-50/70 dark:bg-zinc-800/50 text-[11px] font-bold uppercase tracking-wider text-zinc-500">
                            <th class="p-3.5">Anggota</th>
                            <th class="p-3.5 text-center">Tugas Aktif</th>
                            <th class="p-3.5 text-center">High / Critical</th>
                            <th class="p-3.5 text-center">Terlambat</th>
                            <th class="p-3.5 text-right">Time Log (7 Hari)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach($teamWorkload as $member)
                            <tr class="hover:bg-zinc-50/60 dark:hover:bg-zinc-800/30">
                                <td class="p-3.5 font-semibold text-zinc-900 dark:text-zinc-100">{{ $member['name'] }}</td>
                                <td class="p-3.5 text-center tabular-nums">
                                    <span class="px-2 py-0.5 rounded-full text-xs font-bold {{ $member['active_count'] >= 8 ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' }}">
                                        {{ $member['active_count'] }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-center tabular-nums text-orange-600 dark:text-orange-400 font-semibold">{{ $member['high_priority_count'] }}</td>
                                <td class="p-3.5 text-center tabular-nums {{ $member['overdue_count'] > 0 ? 'text-rose-600 dark:text-rose-400 font-bold' : 'text-zinc-400' }}">{{ $member['overdue_count'] }}</td>
                                <td class="p-3.5 text-right tabular-nums text-emerald-600 dark:text-emerald-400 font-semibold">
                                    {{ intdiv($member['logged_minutes_7d'], 60) }}j {{ $member['logged_minutes_7d'] % 60 }}m
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif
    </div>
</div>
