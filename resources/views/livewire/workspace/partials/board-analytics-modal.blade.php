<flux:modal name="board-analytics" wire:key="board-analytics-modal" wire:model.live="showAnalyticsModal" class="w-full md:max-w-4xl">
    @if($isAdminOrLeader && $showAnalyticsModal)
    @php
        $analytics = $this->workspaceAnalytics;
    @endphp
    <div class="p-4 sm:p-6 space-y-6 max-h-[85vh] overflow-y-auto custom-scrollbar">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 dark:border-zinc-800 pb-4">
            <div>
                <h2 class="text-lg font-bold text-zinc-900 dark:text-white flex items-center gap-2">
                    <flux:icon.presentation-chart-line class="w-5 h-5 text-indigo-500" />
                    Analitik & Performa Workspace
                </h2>
                <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">Ringkasan kecepatan penyelesaian, ketepatan waktu, dan beban tim.</p>
            </div>
            <flux:button size="sm" variant="subtle" icon="arrow-down-tray" wire:click="exportTasksCsv">Export CSV</flux:button>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div class="p-3.5 rounded-xl bg-indigo-50/70 dark:bg-indigo-950/30 border border-indigo-200/70 dark:border-indigo-800/50">
                <div class="text-2xl font-bold text-indigo-700 dark:text-indigo-300">{{ $analytics['done_count'] }}/{{ $analytics['total_count'] }}</div>
                <div class="text-[11px] font-medium text-indigo-600 dark:text-indigo-400 mt-1">Tugas Selesai</div>
            </div>
            <div class="p-3.5 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200/70 dark:border-emerald-800/50">
                <div class="text-2xl font-bold text-emerald-700 dark:text-emerald-300">{{ $analytics['on_time_rate'] }}%</div>
                <div class="text-[11px] font-medium text-emerald-600 dark:text-emerald-400 mt-1">Ketepatan Deadline</div>
            </div>
            <div class="p-3.5 rounded-xl bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200/70 dark:border-amber-800/50">
                <div class="text-2xl font-bold text-amber-700 dark:text-amber-300">{{ $analytics['avg_cycle_days'] }} hari</div>
                <div class="text-[11px] font-medium text-amber-600 dark:text-amber-400 mt-1">Rata-rata Cycle Time</div>
            </div>
            <div class="p-3.5 rounded-xl bg-rose-50/70 dark:bg-rose-950/30 border border-rose-200/70 dark:border-rose-800/50">
                <div class="text-2xl font-bold text-rose-700 dark:text-rose-300">{{ $analytics['overdue_count'] }}</div>
                <div class="text-[11px] font-medium text-rose-600 dark:text-rose-400 mt-1">Tugas Terlambat</div>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-zinc-50/50 dark:bg-zinc-900/40 space-y-3">
                <h3 class="text-xs font-bold uppercase tracking-wider text-zinc-500">Distribusi Tugas per Kolom</h3>
                <div class="space-y-2">
                    @foreach($analytics['by_column'] as $colStat)
                        <div>
                            <div class="flex justify-between text-xs mb-1">
                                <span class="font-medium text-zinc-700 dark:text-zinc-300">{{ $colStat['title'] }}</span>
                                <span class="font-bold text-zinc-900 dark:text-zinc-100 tabular-nums">{{ $colStat['count'] }}</span>
                            </div>
                            <div class="h-1.5 rounded-full bg-zinc-200 dark:bg-zinc-800 overflow-hidden">
                                <div class="h-full bg-indigo-500 rounded-full" style="width: {{ $analytics['total_count'] > 0 ? round(($colStat['count'] / $analytics['total_count']) * 100) : 0 }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-zinc-50/50 dark:bg-zinc-900/40 space-y-3">
                <h3 class="text-xs font-bold uppercase tracking-wider text-zinc-500">Beban Kerja & Time Log Anggota</h3>
                <div class="space-y-2 max-h-56 overflow-y-auto custom-scrollbar">
                    @forelse($analytics['member_workload'] as $mw)
                        <div class="flex items-center justify-between text-xs p-2 rounded-lg bg-white dark:bg-zinc-900 border border-zinc-200/70 dark:border-zinc-800">
                            <div>
                                <div class="font-semibold text-zinc-800 dark:text-zinc-200">{{ $mw['name'] }}</div>
                                <div class="text-[10px] text-zinc-400">{{ $mw['active_tasks'] }} aktif · {{ $mw['done_tasks'] }} selesai</div>
                            </div>
                            <div class="text-right tabular-nums">
                                <span class="px-2 py-0.5 rounded bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 font-semibold">
                                    {{ intdiv($mw['logged_minutes'], 60) }}j {{ $mw['logged_minutes'] % 60 }}m
                                </span>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-zinc-400 italic">Belum ada data beban kerja.</p>
                    @endforelse
                </div>
            </div>
        </div>

        @if(!empty($analytics['time_by_stage']))
        <div class="p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-zinc-50/50 dark:bg-zinc-900/40 space-y-3">
            <h3 class="text-xs font-bold uppercase tracking-wider text-zinc-500">Total Waktu Kerja per Tahapan / Kolom</h3>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                @foreach($analytics['time_by_stage'] as $st)
                    <div class="p-3 rounded-xl bg-white dark:bg-zinc-900 border border-zinc-200/70 dark:border-zinc-800">
                        <div class="text-xs font-semibold text-zinc-700 dark:text-zinc-300 truncate">{{ $st['stage'] }}</div>
                        <div class="text-base font-bold text-indigo-600 dark:text-indigo-400 mt-1 tabular-nums">
                            {{ intdiv($st['minutes'], 60) }}j {{ $st['minutes'] % 60 }}m
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        @endif
    </div>
    @endif
</flux:modal>
