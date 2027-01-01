<?php

use App\Services\AppUpdaterService;
use Livewire\Attributes\Lazy;
use Livewire\Volt\Component;

new #[Lazy] class extends Component {
    public string $repo = '';
    public string $branch = 'main';
    public string $mode = 'auto';
    public string $githubToken = '';
    public bool $hasToken = false;
    public bool $clearToken = false;
    public bool $autoBackup = true;
    public bool $runMigrations = true;
    public bool $clearCache = true;

    public array $currentState = [];
    public array $envChecks = [];
    public array $history = [];
    public ?array $updateResult = null;
    public ?string $checkError = null;
    public ?string $lastCheckedAt = null;

    public function placeholder()
    {
        return view('components.page-skeleton', ['variant' => 'settings']);
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin'), 403);
        $this->loadState();
    }

    public function loadState(): void
    {
        $service = app(AppUpdaterService::class);
        $config = $service->getConfig();

        $this->repo = $config['repo'];
        $this->branch = $config['branch'];
        $this->mode = $config['mode'];
        $this->hasToken = $config['has_token'];
        $this->autoBackup = $config['auto_backup'];
        $this->runMigrations = $config['run_migrations'];
        $this->clearCache = $config['clear_cache'];

        $this->currentState = $service->getCurrentState();
        $this->envChecks = $service->getEnvironmentChecks();
        $this->history = $service->getHistory();
    }

    public function saveConfig(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin'), 403);

        $this->validate([
            'repo' => 'required|string|max:160',
            'branch' => 'required|string|max:80',
            'mode' => 'required|in:auto,releases,branch',
            'githubToken' => 'nullable|string|max:255',
        ], [
            'repo.required' => 'Repository GitHub wajib diisi.',
            'branch.required' => 'Branch default wajib diisi.',
        ]);

        try {
            $service = app(AppUpdaterService::class);
            $service->saveConfig([
                'repo' => $this->repo,
                'branch' => $this->branch,
                'mode' => $this->mode,
                'github_token' => $this->githubToken,
                'clear_token' => $this->clearToken,
                'auto_backup' => $this->autoBackup,
                'run_migrations' => $this->runMigrations,
                'clear_cache' => $this->clearCache,
            ]);

            $this->githubToken = '';
            $this->clearToken = false;
            $this->loadState();

            \Flux::toast('Konfigurasi update GitHub berhasil disimpan.', variant: 'success');
        } catch (\Throwable $e) {
            \Flux::toast('Gagal menyimpan konfigurasi: '.$e->getMessage(), variant: 'danger');
        }
    }

    public function checkUpdates(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin'), 403);

        $this->checkError = null;

        try {
            $service = app(AppUpdaterService::class);
            $this->updateResult = $service->checkForUpdates();
            $this->lastCheckedAt = now()->format('Y-m-d H:i:s');
            $this->currentState = $service->getCurrentState();

            if (! empty($this->updateResult['has_update'])) {
                \Flux::toast($this->updateResult['message'] ?? 'Pembaruan tersedia!', variant: 'success');
            } else {
                \Flux::toast($this->updateResult['message'] ?? 'Aplikasi sudah versi terbaru.', variant: 'success');
            }
        } catch (\Throwable $e) {
            $this->updateResult = null;
            $this->checkError = $e->getMessage();
            \Flux::toast('Gagal memeriksa update: '.$e->getMessage(), variant: 'danger');
        }
    }

    public function applyUpdate(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin'), 403);

        try {
            $service = app(AppUpdaterService::class);
            $entry = $service->applyUpdate($this->updateResult);
            $this->updateResult = null;
            $this->checkError = null;
            $this->loadState();

            $targetLabel = $entry['to_version']
                ? 'v'.$entry['to_version'].($entry['to_commit'] ? " ({$entry['to_commit']})" : '')
                : ($entry['to_commit'] ?? 'terbaru');

            \Flux::toast("Update ke {$targetLabel} berhasil! ({$entry['files_updated']} file diperbarui).", variant: 'success');
        } catch (\Throwable $e) {
            $this->loadState();
            \Flux::toast('Proses update gagal: '.$e->getMessage(), variant: 'danger');
        }
    }

    public function clearHistory(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin'), 403);

        app(AppUpdaterService::class)->clearHistory();
        $this->history = [];
        \Flux::toast('Riwayat update dibersihkan.', variant: 'success');
    }

    public function formatBytes(?int $bytes): string
    {
        if ($bytes === null) {
            return 'Tidak diketahui';
        }
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1).' KB';
        }
        if ($bytes < 1073741824) {
            return number_format($bytes / 1048576, 1).' MB';
        }

        return number_format($bytes / 1073741824, 2).' GB';
    }
};
?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-pages::settings.layout
        heading="Update Aplikasi (GitHub)"
        subheading="Periksa dan pasang pembaruan aplikasi langsung dari repository GitHub dengan proteksi backup otomatis.">

        <div class="space-y-8">
            {{-- Status Versi & Cek Pembaruan --}}
            <div class="bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700/80 rounded-2xl p-5 space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:heading size="lg">Versi Saat Ini: v{{ $currentState['version'] ?? '1.0.0' }}</flux:heading>
                            @if(! empty($currentState['short_commit']))
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold bg-zinc-200/80 dark:bg-zinc-700 text-zinc-700 dark:text-zinc-200">
                                    #{{ $currentState['short_commit'] }}
                                </span>
                            @endif
                        </div>
                        <p class="text-xs sm:text-sm text-zinc-500 dark:text-zinc-400 mt-1">
                            Sumber GitHub: <span class="font-mono font-medium text-zinc-700 dark:text-zinc-300">{{ $repo }}</span>
                            @if(! empty($currentState['last_updated_at']))
                                &bull; Terakhir diperbarui {{ $currentState['last_updated_at'] }}
                            @endif
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <flux:button type="button"
                                     wire:click="checkUpdates"
                                     wire:loading.attr="disabled"
                                     wire:target="checkUpdates,applyUpdate"
                                     variant="primary"
                                     icon="arrow-path"
                                     size="sm">
                            <span wire:loading.remove wire:target="checkUpdates">Cek Pembaruan</span>
                            <span wire:loading wire:target="checkUpdates">Memeriksa GitHub...</span>
                        </flux:button>
                    </div>
                </div>

                {{-- Pre-flight Environment Checks --}}
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700/80 rounded-xl p-3">
                        <div class="text-[11px] uppercase tracking-wider text-zinc-400 font-semibold">PHP Runtime</div>
                        <div class="text-sm font-bold text-zinc-900 dark:text-white mt-0.5 tabular-nums">{{ $envChecks['php_version'] ?? PHP_VERSION }}</div>
                    </div>
                    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700/80 rounded-xl p-3">
                        <div class="text-[11px] uppercase tracking-wider text-zinc-400 font-semibold">ZipArchive</div>
                        <div class="text-sm font-bold mt-0.5 {{ ! empty($envChecks['zip_archive']) ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                            {{ ! empty($envChecks['zip_archive']) ? 'Tersedia' : 'Tidak Ada' }}
                        </div>
                    </div>
                    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700/80 rounded-xl p-3">
                        <div class="text-[11px] uppercase tracking-wider text-zinc-400 font-semibold">Izin Tulis App</div>
                        <div class="text-sm font-bold mt-0.5 {{ ! empty($envChecks['base_writable']) ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                            {{ ! empty($envChecks['base_writable']) ? 'Siap' : 'Read-only' }}
                        </div>
                    </div>
                    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700/80 rounded-xl p-3">
                        <div class="text-[11px] uppercase tracking-wider text-zinc-400 font-semibold">Ruang Disk</div>
                        <div class="text-sm font-bold text-zinc-900 dark:text-white mt-0.5 tabular-nums">{{ $this->formatBytes($envChecks['disk_free_bytes'] ?? null) }}</div>
                    </div>
                </div>

                {{-- Error Banner --}}
                @if($checkError)
                    <div class="rounded-xl border border-rose-200 dark:border-rose-800/70 bg-rose-50 dark:bg-rose-950/40 p-4 text-sm text-rose-700 dark:text-rose-300 flex items-start gap-3">
                        <flux:icon.exclamation-triangle class="w-5 h-5 shrink-0 mt-0.5" />
                        <div class="space-y-1 min-w-0">
                            <div class="font-semibold">Gagal terhubung ke GitHub</div>
                            <p class="text-xs leading-relaxed">{{ $checkError }}</p>
                        </div>
                    </div>
                @endif

                {{-- Update Result Banner --}}
                @if($updateResult)
                    @if(! empty($updateResult['has_update']))
                        <div class="rounded-xl border border-indigo-200 dark:border-indigo-800/70 bg-white dark:bg-zinc-900 p-4 sm:p-5 space-y-4 shadow-xs">
                            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                                <div class="space-y-1 min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-100 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-300">
                                            Pembaruan Tersedia
                                        </span>
                                        <span class="text-sm font-bold text-zinc-900 dark:text-white">
                                            {{ $updateResult['release_name'] ?? ('v'.($updateResult['latest_version'] ?? '')) }}
                                        </span>
                                        @if(! empty($updateResult['has_build_asset']))
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-medium bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">
                                                + build.zip
                                            </span>
                                        @endif
                                    </div>
                                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                        Sumber: {{ ($updateResult['source_type'] ?? 'release') === 'release' ? 'GitHub Release' : 'Branch '.$branch }}
                                        @if(! empty($updateResult['published_at']))
                                            &bull; {{ \Carbon\Carbon::parse($updateResult['published_at'])->format('d M Y H:i') }}
                                        @endif
                                        @if(! empty($updateResult['html_url']))
                                            &bull; <a href="{{ $updateResult['html_url'] }}" target="_blank" rel="noopener noreferrer" class="text-indigo-600 dark:text-indigo-400 hover:underline">Lihat di GitHub</a>
                                        @endif
                                    </p>
                                </div>

                                <flux:button type="button"
                                             wire:click="applyUpdate"
                                             wire:confirm="Aplikasi akan masuk mode maintenance sebentar untuk memasang update dari GitHub{{ $autoBackup ? ' setelah membuat backup otomatis' : '' }}. Lanjutkan?"
                                             wire:loading.attr="disabled"
                                             wire:target="applyUpdate"
                                             variant="primary"
                                             icon="cloud-arrow-down"
                                             size="sm"
                                             class="shrink-0">
                                    <span wire:loading.remove wire:target="applyUpdate">Pasang Pembaruan Sekarang</span>
                                    <span wire:loading wire:target="applyUpdate">Mengunduh &amp; Memasang...</span>
                                </flux:button>
                            </div>

                            @if(! empty($updateResult['release_notes']))
                                <div class="rounded-lg bg-zinc-50 dark:bg-zinc-800/70 border border-zinc-200 dark:border-zinc-700/70 p-3 text-xs text-zinc-700 dark:text-zinc-300 whitespace-pre-line font-mono max-h-48 overflow-y-auto">{{ $updateResult['release_notes'] }}</div>
                            @endif
                        </div>
                    @else
                        <div class="rounded-xl border border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/70 dark:bg-emerald-950/30 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex items-start gap-3">
                                <flux:icon.check-circle class="w-5 h-5 text-emerald-600 dark:text-emerald-400 shrink-0 mt-0.5" />
                                <div>
                                    <div class="text-sm font-semibold text-emerald-800 dark:text-emerald-300">
                                        {{ $updateResult['message'] ?? 'Aplikasi sudah menggunakan versi terbaru.' }}
                                    </div>
                                    <div class="text-xs text-emerald-700/80 dark:text-emerald-400/80 mt-0.5">
                                        @if($lastCheckedAt)
                                            Diperiksa pada {{ $lastCheckedAt }}
                                        @endif
                                        @if(! empty($updateResult['html_url']))
                                            &bull; <a href="{{ $updateResult['html_url'] }}" target="_blank" rel="noopener noreferrer" class="underline">Buka di GitHub</a>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            @if(! empty($updateResult['download_url']))
                                <flux:button type="button"
                                             wire:click="applyUpdate"
                                             wire:confirm="Pasang ulang paket versi saat ini dari GitHub? File .env, storage, dan database Anda tetap aman."
                                             wire:loading.attr="disabled"
                                             wire:target="applyUpdate"
                                             variant="outline"
                                             size="xs"
                                             icon="arrow-path"
                                             class="shrink-0">
                                    Pasang Ulang
                                </flux:button>
                            @endif
                        </div>
                    @endif
                @endif
            </div>

            {{-- Konfigurasi Sumber GitHub --}}
            <form wire:submit="saveConfig" class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-2xl p-5 space-y-5">
                <div>
                    <flux:heading size="lg">Konfigurasi Sumber GitHub</flux:heading>
                    <p class="text-xs sm:text-sm text-zinc-500 dark:text-zinc-400 mt-1">
                        File konfigurasi <code class="text-[11px]">.env</code>, <code class="text-[11px]">storage/</code>, <code class="text-[11px]">vendor/</code>, dan database SQLite dilindungi otomatis dan tidak akan tertimpa saat update.
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <flux:input wire:model="repo"
                                label="Repository GitHub"
                                placeholder="Agung-laksono/workspace-app"
                                description="Format owner/repo atau URL lengkap repository GitHub." />

                    <flux:select wire:model="mode" label="Mode Sumber Update">
                        <flux:select.option value="auto">Otomatis (GitHub Releases, fallback ke Branch)</flux:select.option>
                        <flux:select.option value="releases">GitHub Releases (Tag &amp; Asset ZIP)</flux:select.option>
                        <flux:select.option value="branch">Branch Git (Commit Terbaru)</flux:select.option>
                    </flux:select>

                    <flux:input wire:model="branch"
                                label="Branch Default"
                                placeholder="main" />

                    <flux:input wire:model="githubToken"
                                type="password"
                                viewable
                                label="GitHub Token (Opsional)"
                                placeholder="{{ $hasToken ? 'Token tersimpan (kosongkan jika tetap)' : 'ghp_xxxxxxxxxxxx' }}"
                                description="Diperlukan untuk repository private atau menaikkan batas API GitHub." />
                </div>

                @if($hasToken)
                    <div class="flex items-center justify-between rounded-xl bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700/70 px-3.5 py-2.5 text-xs">
                        <span class="text-zinc-600 dark:text-zinc-300">GitHub Personal Access Token terenkripsi sudah tersimpan.</span>
                        <label class="inline-flex items-center gap-2 text-rose-600 dark:text-rose-400 cursor-pointer font-medium">
                            <input type="checkbox" wire:model="clearToken" class="rounded border-zinc-300 dark:border-zinc-600" />
                            <span>Hapus token</span>
                        </label>
                    </div>
                @endif

                <div class="space-y-3 pt-1 border-t border-zinc-100 dark:border-zinc-800">
                    <flux:switch wire:model="autoBackup"
                                 label="Backup Otomatis Sebelum Update"
                                 description="Membuat snapshot database &amp; media via BackupService sebelum file aplikasi diperbarui." />
                    <flux:switch wire:model="runMigrations"
                                 label="Jalankan Migrasi Database Otomatis"
                                 description="Menjalankan php artisan migrate --force setelah pembaruan selesai diekstrak." />
                    <flux:switch wire:model="clearCache"
                                 label="Bersihkan Cache Setelah Update"
                                 description="Menjalankan optimize:clear agar konfigurasi, route, dan view terbaru langsung aktif." />
                </div>

                <div class="flex justify-end pt-2">
                    <flux:button type="submit" variant="primary" icon="check">
                        Simpan Konfigurasi
                    </flux:button>
                </div>
            </form>

            {{-- Riwayat Update --}}
            <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-2xl overflow-hidden shadow-xs">
                <div class="px-5 py-4 border-b border-zinc-200 dark:border-zinc-800 flex items-center justify-between">
                    <div>
                        <flux:heading size="lg">Riwayat Pembaruan</flux:heading>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">Catatan pembaruan yang pernah dijalankan dari panel ini.</p>
                    </div>
                    @if(count($history) > 0)
                        <flux:button type="button"
                                     wire:click="clearHistory"
                                     wire:confirm="Bersihkan seluruh catatan riwayat update?"
                                     variant="ghost"
                                     size="xs"
                                     class="text-zinc-500">
                            Bersihkan
                        </flux:button>
                    @endif
                </div>

                @if(count($history) > 0)
                    <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach($history as $item)
                            <div wire:key="update-history-{{ $item['id'] ?? $loop->index }}" class="px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if(($item['status'] ?? '') === 'success')
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">
                                                Berhasil
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">
                                                Gagal
                                            </span>
                                        @endif
                                        <span class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                                            v{{ $item['from_version'] ?? '?' }}
                                            &rarr;
                                            v{{ $item['to_version'] ?? '?' }}
                                        </span>
                                        @if(! empty($item['to_commit']))
                                            <span class="text-[11px] font-mono text-zinc-500 dark:text-zinc-400">#{{ $item['to_commit'] }}</span>
                                        @endif
                                    </div>
                                    <div class="text-xs text-zinc-500 dark:text-zinc-400 mt-1 flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <span>{{ $item['created_at'] ?? '' }}</span>
                                        @if(isset($item['files_updated']))
                                            <span>&bull; {{ $item['files_updated'] }} file</span>
                                        @endif
                                        @if(! empty($item['build_updated']))
                                            <span>&bull; build.zip diterapkan</span>
                                        @endif
                                        @if(! empty($item['backup_name']))
                                            <span>&bull; Backup: <span class="font-mono">{{ $item['backup_name'] }}</span></span>
                                        @endif
                                    </div>
                                    @if(! empty($item['error']))
                                        <p class="text-xs text-rose-600 dark:text-rose-400 mt-1">{{ $item['error'] }}</p>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="px-5 py-10 text-center">
                        <flux:icon.cloud-arrow-down class="w-8 h-8 text-zinc-300 dark:text-zinc-600 mx-auto mb-2" />
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">Belum ada riwayat pembaruan aplikasi.</p>
                    </div>
                @endif
            </div>
        </div>
    </x-pages::settings.layout>
</section>
