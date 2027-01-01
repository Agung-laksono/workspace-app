<?php

use App\Services\BackupService;
use Livewire\Attributes\Lazy;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Lazy] class extends Component {
    use WithFileUploads;

    public $backupFile = null;
    public array $backups = [];
    public array $stats = [
        'driver' => 'sqlite',
        'tables' => 0,
        'records' => 0,
        'media_files' => 0,
    ];

    public function placeholder()
    {
        return view('components.page-skeleton', ['variant' => 'settings']);
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin'), 403);
        $this->refreshState();
    }

    public function refreshState(): void
    {
        $service = app(BackupService::class);
        $this->backups = $service->listBackups();
        $this->stats = $service->getStats();
    }

    public function createBackup(bool $downloadImmediately = false)
    {
        abort_unless(auth()->user()?->hasRole('Super Admin'), 403);

        try {
            $result = app(BackupService::class)->createBackup();
            $this->refreshState();

            \Flux::toast("Backup '{$result['name']}' berhasil dibuat ({$result['tables']} tabel, {$result['media_files']} file).", variant: 'success');

            if ($downloadImmediately) {
                return redirect()->route('settings.backup.download', ['filename' => $result['name']]);
            }
        } catch (\Throwable $e) {
            \Flux::toast('Gagal membuat backup: ' . $e->getMessage(), variant: 'danger');
        }
    }

    public function restoreFromSaved(string $filename): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin'), 403);

        $service = app(BackupService::class);
        $path = $service->resolveBackupPath($filename);
        if (! $path) {
            \Flux::toast('File backup tidak valid atau tidak ditemukan.', variant: 'danger');
            return;
        }

        try {
            $result = $service->restoreFromZip($path);
            $this->refreshState();
            $this->dispatch('app-branding-updated', name: \App\Models\Setting::where('key', 'pwa_name')->value('value') ?? config('app.name', 'Workspace App'), iconUrl: ($icon = \App\Models\Setting::where('key', 'pwa_icon')->value('value')) ? '/storage/' . ltrim($icon, '/') . '?v=' . time() : null);
            \Flux::toast("Restore selesai ({$result['tables']} tabel, {$result['rows']} baris, {$result['media_files']} file).", variant: 'success');
        } catch (\Throwable $e) {
            \Flux::toast('Restore gagal: ' . $e->getMessage(), variant: 'danger');
        }
    }

    public function restoreFromUpload(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin'), 403);

        $this->validate([
            'backupFile' => 'required|file|mimes:zip|max:102400',
        ], [
            'backupFile.required' => 'Pilih file backup (.zip) terlebih dahulu.',
            'backupFile.mimes' => 'File harus berformat .zip.',
            'backupFile.max' => 'Ukuran file backup maksimal 100 MB.',
        ]);

        try {
            $result = app(BackupService::class)->restoreFromZip($this->backupFile->getRealPath());
            $this->backupFile = null;
            $this->refreshState();
            $this->dispatch('app-branding-updated', name: \App\Models\Setting::where('key', 'pwa_name')->value('value') ?? config('app.name', 'Workspace App'), iconUrl: ($icon = \App\Models\Setting::where('key', 'pwa_icon')->value('value')) ? '/storage/' . ltrim($icon, '/') . '?v=' . time() : null);
            \Flux::toast("Restore dari file selesai ({$result['tables']} tabel, {$result['rows']} baris, {$result['media_files']} file).", variant: 'success');
        } catch (\Throwable $e) {
            \Flux::toast('Restore gagal: ' . $e->getMessage(), variant: 'danger');
        }
    }

    public function deleteBackup(string $filename): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin'), 403);

        if (app(BackupService::class)->deleteBackup($filename)) {
            $this->refreshState();
            \Flux::toast("Backup '{$filename}' dihapus.", variant: 'success');
        } else {
            \Flux::toast('File backup tidak ditemukan.', variant: 'danger');
        }
    }

    public function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) return $bytes . ' B';
        if ($bytes < 1048576) return number_format($bytes / 1024, 1) . ' KB';
        return number_format($bytes / 1048576, 2) . ' MB';
    }
};
?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-pages::settings.layout
        heading="Backup &amp; Restore"
        subheading="Cadangkan seluruh data database dan file media ke arsip ZIP, atau pulihkan sistem dari file backup.">

        <div class="space-y-8">
            {{-- Ringkasan & Buat Backup --}}
            <div class="bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700/80 rounded-2xl p-5 space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <flux:heading size="lg">Buat Backup Baru</flux:heading>
                        <p class="text-xs sm:text-sm text-zinc-500 dark:text-zinc-400 mt-1">
                            Mencakup snapshot seluruh tabel aplikasi + semua lampiran, avatar, cover workspace, dan ikon di storage.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <flux:button type="button" wire:click="createBackup(false)" wire:loading.attr="disabled" variant="outline" icon="archive-box-arrow-down" size="sm">
                            Simpan di Server
                        </flux:button>
                        <flux:button type="button" wire:click="createBackup(true)" wire:loading.attr="disabled" variant="primary" icon="arrow-down-tray" size="sm">
                            Backup &amp; Unduh
                        </flux:button>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700/80 rounded-xl p-3">
                        <div class="text-[11px] uppercase tracking-wider text-zinc-400 font-semibold">Database</div>
                        <div class="text-base font-bold text-zinc-900 dark:text-white mt-0.5 uppercase">{{ $stats['driver'] }}</div>
                    </div>
                    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700/80 rounded-xl p-3">
                        <div class="text-[11px] uppercase tracking-wider text-zinc-400 font-semibold">Tabel</div>
                        <div class="text-base font-bold text-zinc-900 dark:text-white mt-0.5 tabular-nums">{{ number_format($stats['tables']) }}</div>
                    </div>
                    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700/80 rounded-xl p-3">
                        <div class="text-[11px] uppercase tracking-wider text-zinc-400 font-semibold">Total Baris</div>
                        <div class="text-base font-bold text-zinc-900 dark:text-white mt-0.5 tabular-nums">{{ number_format($stats['records']) }}</div>
                    </div>
                    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700/80 rounded-xl p-3">
                        <div class="text-[11px] uppercase tracking-wider text-zinc-400 font-semibold">File Media</div>
                        <div class="text-base font-bold text-zinc-900 dark:text-white mt-0.5 tabular-nums">{{ number_format($stats['media_files']) }}</div>
                    </div>
                </div>
            </div>

            {{-- Restore dari Upload ZIP --}}
            <div class="bg-white dark:bg-zinc-900 border border-amber-200 dark:border-amber-800/60 rounded-2xl p-5 space-y-4">
                <div class="flex items-start gap-3">
                    <div class="p-2 rounded-xl bg-amber-50 dark:bg-amber-900/30 text-amber-600 dark:text-amber-400 shrink-0">
                        <flux:icon.arrow-path class="w-5 h-5" />
                    </div>
                    <div>
                        <flux:heading size="lg">Restore dari File Backup (.zip)</flux:heading>
                        <p class="text-xs sm:text-sm text-zinc-500 dark:text-zinc-400 mt-1">
                            Mengembalikan seluruh data dan file media dari file backup yang Anda unggah. Data saat ini akan digantikan oleh isi backup.
                        </p>
                    </div>
                </div>

                <form wire:submit="restoreFromUpload" class="flex flex-col sm:flex-row items-stretch sm:items-end gap-3 pt-1">
                    <div class="flex-1 min-w-0">
                        <input type="file"
                               wire:model="backupFile"
                               accept=".zip,application/zip"
                               class="block w-full text-sm text-zinc-600 dark:text-zinc-300 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-zinc-100 file:text-zinc-700 hover:file:bg-zinc-200 dark:file:bg-zinc-800 dark:file:text-zinc-200 border border-zinc-200 dark:border-zinc-700 rounded-xl p-1.5 bg-zinc-50/50 dark:bg-zinc-800/40" />
                        <div class="mt-1">
                            <flux:error name="backupFile" />
                        </div>
                        <div wire:loading wire:target="backupFile" class="text-xs text-indigo-600 dark:text-indigo-400 mt-1">
                            Mengunggah file backup...
                        </div>
                    </div>
                    <flux:button type="submit"
                                 variant="danger"
                                 icon="arrow-up-tray"
                                 wire:confirm="PERINGATAN: Restore akan menimpa seluruh data database dan file media saat ini dengan isi backup. Lanjutkan?"
                                 wire:loading.attr="disabled"
                                 x-bind:disabled="!$wire.backupFile"
                                 class="shrink-0">
                        Restore Sekarang
                    </flux:button>
                </form>
            </div>

            {{-- Daftar Backup Tersimpan --}}
            <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-2xl overflow-hidden shadow-xs">
                <div class="px-5 py-4 border-b border-zinc-200 dark:border-zinc-800 flex items-center justify-between">
                    <div>
                        <flux:heading size="lg">Riwayat Backup di Server</flux:heading>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">Tersimpan aman di <code class="text-[11px]">storage/app/backups</code> (tidak dapat diakses publik).</p>
                    </div>
                    <span class="text-xs font-semibold text-zinc-500 dark:text-zinc-400 tabular-nums">{{ count($backups) }} file</span>
                </div>

                @if(count($backups) > 0)
                    <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach($backups as $backup)
                            <div wire:key="backup-{{ $backup['name'] }}" class="px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40 transition-colors">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <flux:icon.archive-box class="w-4 h-4 text-indigo-500 shrink-0" />
                                        <span class="text-sm font-semibold text-zinc-900 dark:text-zinc-100 truncate font-mono">{{ $backup['name'] }}</span>
                                    </div>
                                    <div class="text-xs text-zinc-500 dark:text-zinc-400 mt-1 flex items-center gap-3">
                                        <span>{{ $backup['created_at'] }}</span>
                                        <span>&bull;</span>
                                        <span class="tabular-nums">{{ $this->formatBytes($backup['size']) }}</span>
                                    </div>
                                </div>

                                <div class="flex items-center gap-1.5 shrink-0">
                                    <flux:button href="{{ route('settings.backup.download', ['filename' => $backup['name']]) }}" variant="outline" size="xs" icon="arrow-down-tray">
                                        Unduh
                                    </flux:button>
                                    <flux:button type="button"
                                                 wire:click="restoreFromSaved('{{ $backup['name'] }}')"
                                                 wire:confirm="PERINGATAN: Restore dari '{{ $backup['name'] }}' akan menimpa seluruh data saat ini. Lanjutkan?"
                                                 variant="subtle"
                                                 size="xs"
                                                 icon="arrow-path"
                                                 class="text-amber-600 dark:text-amber-400 hover:bg-amber-50 dark:hover:bg-amber-900/20">
                                        Restore
                                    </flux:button>
                                    <flux:button type="button"
                                                 wire:click="deleteBackup('{{ $backup['name'] }}')"
                                                 wire:confirm="Hapus file backup '{{ $backup['name'] }}'?"
                                                 variant="ghost"
                                                 size="xs"
                                                 icon="trash"
                                                 class="text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/20"
                                                 title="Hapus" />
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="px-5 py-10 text-center">
                        <flux:icon.archive-box class="w-8 h-8 text-zinc-300 dark:text-zinc-600 mx-auto mb-2" />
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">Belum ada backup tersimpan di server.</p>
                    </div>
                @endif
            </div>
        </div>
    </x-pages::settings.layout>
</section>
