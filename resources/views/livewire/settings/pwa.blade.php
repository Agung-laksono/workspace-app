<?php

use App\Models\Setting;
use App\Services\PwaIconService;
use App\Support\ImageUploadHelper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Lazy;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Lazy] class extends Component {
    use WithFileUploads;

    public string $app_name = '';
    public string $app_short_name = '';
    public string $app_description = '';
    public string $theme_color_light = '#ffffff';
    public string $theme_color_dark = '#18181b';
    public $app_icon = null;
    public ?string $currentIcon = null;
    public array $login_banners = [];
    public $new_login_banner = null;
    public int $login_slider_interval = 5;
    public bool $seo_allow_indexing = false;
    public bool $seo_block_ai_crawlers = true;

    public function placeholder()
    {
        return view('components.page-skeleton', ['variant' => 'settings']);
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('settings.pwa.manage'), 403);

        $this->app_name = Setting::where('key', 'pwa_name')->value('value') ?? 'Workspace App';
        $this->app_short_name = Setting::where('key', 'pwa_short_name')->value('value') ?? 'Workspace';
        $this->app_description = Setting::where('key', 'pwa_description')->value('value') ?? 'Aplikasi Manajemen Workspace, Kanban, OKR & KPI';
        $this->theme_color_light = Setting::where('key', 'pwa_theme_color_light')->value('value') ?? '#ffffff';
        $this->theme_color_dark = Setting::where('key', 'pwa_theme_color_dark')->value('value') ?? '#18181b';
        $this->currentIcon = Setting::where('key', 'pwa_icon')->value('value');

        $rawBanners = Setting::where('key', 'login_banners')->value('value');
        $decodedBanners = is_string($rawBanners) ? json_decode($rawBanners, true) : null;
        if (is_array($decodedBanners) && !empty($decodedBanners)) {
            $this->login_banners = array_values(array_filter($decodedBanners, fn ($p) => is_string($p) && $p !== ''));
        } else {
            $legacyBanner = Setting::where('key', 'login_banner')->value('value');
            $this->login_banners = $legacyBanner ? [$legacyBanner] : [];
        }
        $this->login_slider_interval = max(3, min(15, (int) (Setting::where('key', 'login_slider_interval')->value('value') ?? 5)));

        $this->seo_allow_indexing = (bool) (Setting::where('key', 'seo_allow_indexing')->value('value') ?? false);
        $this->seo_block_ai_crawlers = (bool) (Setting::where('key', 'seo_block_ai_crawlers')->value('value') ?? true);
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('settings.pwa.manage'), 403);

        $this->validate([
            'app_name' => 'required|string|max:50',
            'app_short_name' => 'required|string|max:20',
            'app_description' => 'nullable|string|max:200',
            'theme_color_light' => 'required|string|max:20',
            'theme_color_dark' => 'required|string|max:20',
            'login_slider_interval' => 'required|integer|min:3|max:15',
            'app_icon' => 'nullable',
        ]);

        Setting::updateOrCreate(['key' => 'pwa_name'], ['value' => $this->app_name]);
        Setting::updateOrCreate(['key' => 'pwa_short_name'], ['value' => $this->app_short_name]);
        Setting::updateOrCreate(['key' => 'pwa_description'], ['value' => $this->app_description]);
        Setting::updateOrCreate(['key' => 'pwa_theme_color_light'], ['value' => $this->theme_color_light]);
        Setting::updateOrCreate(['key' => 'pwa_theme_color_dark'], ['value' => $this->theme_color_dark]);
        Setting::updateOrCreate(['key' => 'login_slider_interval'], ['value' => (string) $this->login_slider_interval]);
        Setting::updateOrCreate(['key' => 'seo_allow_indexing'], ['value' => $this->seo_allow_indexing ? '1' : '0']);
        Setting::updateOrCreate(['key' => 'seo_block_ai_crawlers'], ['value' => $this->seo_block_ai_crawlers ? '1' : '0']);

        if ($this->app_icon === '__remove__') {
            if ($this->currentIcon) {
                Storage::disk('public')->delete($this->currentIcon);
            }
            Storage::disk('public')->delete([
                'pwa/icon-192x192.png',
                'pwa/icon-512x512.png',
                'pwa/icon-maskable-512x512.png',
            ]);
            if (file_exists(public_path('apple-touch-icon.png'))) {
                @unlink(public_path('apple-touch-icon.png'));
            }
            Setting::where('key', 'pwa_icon')->delete();
            $this->currentIcon = null;
            $this->app_icon = null;
        } elseif ($this->app_icon && is_string($this->app_icon) && str_starts_with($this->app_icon, 'data:image')) {
            $filename = ImageUploadHelper::storeBase64Image($this->app_icon, 'pwa', 'icon');
            if ($filename) {
                if ($this->currentIcon) {
                    Storage::disk('public')->delete($this->currentIcon);
                }
                $imageData = Storage::disk('public')->get($filename);
                PwaIconService::generatePngSet(
                    $imageData,
                    Storage::disk('public')->path('pwa'),
                    $this->theme_color_light
                );
                PwaIconService::generateAppleTouchIcon(
                    $imageData,
                    public_path('apple-touch-icon.png'),
                    $this->theme_color_light
                );

                Setting::updateOrCreate(['key' => 'pwa_icon'], ['value' => $filename]);
                $this->currentIcon = $filename;
                $this->app_icon = null;
            }
        } elseif ($this->currentIcon && Storage::disk('public')->exists($this->currentIcon)) {
            $existingData = Storage::disk('public')->get($this->currentIcon);
            if ($existingData) {
                PwaIconService::generatePngSet(
                    $existingData,
                    Storage::disk('public')->path('pwa'),
                    $this->theme_color_light
                );
            }
        }

        Cache::forget('setting_pwa_theme_colors');
        Cache::forget('setting_pwa_icon');
        Cache::forget('setting_pwa_name');
        Cache::forget('setting_login_slider_interval');
        Cache::forget('setting_seo_allow_indexing');
        Cache::forget('setting_seo_block_ai_crawlers');

        $this->syncRobotsTxt();

        $iconUrl = $this->currentIcon ? '/storage/' . ltrim($this->currentIcon, '/') . '?v=' . time() : null;
        $this->dispatch('item-saved');
        $this->dispatch('app-branding-updated', name: $this->app_name, iconUrl: $iconUrl);

        \Flux::toast('Pengaturan aplikasi & SEO berhasil disimpan.', variant: 'success');
    }

    public function updatedNewLoginBanner($value): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('settings.pwa.manage'), 403);

        if (! is_string($value) || ! str_starts_with($value, 'data:image')) {
            $this->new_login_banner = null;
            return;
        }

        if (count($this->login_banners) >= 8) {
            $this->new_login_banner = null;
            $this->dispatch('reset-cropper', id: 'login-banner-cropper');
            \Flux::toast('Maksimal 8 gambar hero login.', variant: 'warning');
            return;
        }

        $filename = ImageUploadHelper::storeBase64Image($value, 'pwa', 'login_banner');
        $this->new_login_banner = null;
        $this->dispatch('reset-cropper', id: 'login-banner-cropper');

        if (! $filename) {
            \Flux::toast('Format gambar hero tidak valid.', variant: 'danger');
            return;
        }

        $this->login_banners[] = $filename;
        $this->persistLoginBanners();
        \Flux::toast('Gambar hero login berhasil ditambahkan.', variant: 'success');
    }

    public function moveLoginBanner(int $index, string $direction): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('settings.pwa.manage'), 403);

        $targetIndex = $direction === 'up' ? $index - 1 : $index + 1;
        if (! isset($this->login_banners[$index], $this->login_banners[$targetIndex])) {
            return;
        }

        [$this->login_banners[$index], $this->login_banners[$targetIndex]] = [
            $this->login_banners[$targetIndex],
            $this->login_banners[$index],
        ];
        $this->login_banners = array_values($this->login_banners);
        $this->persistLoginBanners();
    }

    public function removeLoginBanner(int $index): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('settings.pwa.manage'), 403);

        if (! isset($this->login_banners[$index])) {
            return;
        }

        $path = $this->login_banners[$index];
        if (is_string($path) && str_starts_with($path, 'pwa/')) {
            Storage::disk('public')->delete($path);
        }

        unset($this->login_banners[$index]);
        $this->login_banners = array_values($this->login_banners);
        $this->persistLoginBanners();

        \Flux::toast('Gambar hero login dihapus.', variant: 'success');
    }

    public function clearLoginBanners(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('settings.pwa.manage'), 403);

        foreach ($this->login_banners as $path) {
            if (is_string($path) && str_starts_with($path, 'pwa/')) {
                Storage::disk('public')->delete($path);
            }
        }

        $this->login_banners = [];
        $this->persistLoginBanners();

        \Flux::toast('Semua gambar kustom dihapus. Halaman login kembali memakai 3 slide animasi bawaan.', variant: 'success');
    }

    private function persistLoginBanners(): void
    {
        if (empty($this->login_banners)) {
            Setting::where('key', 'login_banners')->delete();
        } else {
            Setting::updateOrCreate(
                ['key' => 'login_banners'],
                ['value' => json_encode(array_values($this->login_banners))]
            );
        }

        Setting::where('key', 'login_banner')->delete();
        Cache::forget('setting_login_banners');
        Cache::forget('setting_login_banner');
    }

    public function syncRobotsTxt(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('settings.pwa.manage'), 403);
        $content = self::generateRobotsTxt((bool) $this->seo_allow_indexing, (bool) $this->seo_block_ai_crawlers);
        try {
            file_put_contents(public_path('robots.txt'), $content);
        } catch (\Throwable $e) {
            Log::warning('Gagal mengupdate robots.txt: '.$e->getMessage());
        }
    }

    public static function generateRobotsTxt(bool $allowIndexing, bool $blockAi): string
    {
        if (! $allowIndexing) {
            return "# Robots.txt - Dibuat otomatis oleh Sistem\nUser-agent: *\nDisallow: /\n";
        }

        if ($blockAi) {
            return "# Robots.txt - Dibuat otomatis oleh Sistem\nUser-agent: Googlebot\nAllow: /\n\nUser-agent: Bingbot\nAllow: /\n\nUser-agent: GPTBot\nDisallow: /\n\nUser-agent: ClaudeBot\nDisallow: /\n\nUser-agent: PerplexityBot\nDisallow: /\n\nUser-agent: CCBot\nDisallow: /\n\nUser-agent: *\nAllow: /\n";
        }

        return "# Robots.txt - Dibuat otomatis oleh Sistem\nUser-agent: *\nDisallow:\n";
    }
};
?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-pages::settings.layout
        heading="Aplikasi, Ikon & SEO"
        subheading="Perbarui judul (title), ikon aplikasi (favicon & PWA), serta izin perayapan mesin pencari.">

        <form wire:submit="save" class="space-y-8">
            <div class="flex flex-col sm:flex-row gap-6 items-start">
                <div class="w-full sm:w-48 shrink-0">
                    <flux:label class="mb-2">Ikon Aplikasi (1:1)</flux:label>
                    <x-image-cropper
                        id="pwa-icon-cropper"
                        wire:model="app_icon"
                        :image="$currentIcon"
                        default-ratio="1:1"
                        accept="image/*"
                    />
                    <p class="text-[11px] text-zinc-400 mt-2 text-center">Dipakai di sidebar, tab browser (favicon), dan ikon saat dipasang di HP</p>
                </div>

                <div class="flex-1 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <flux:input wire:model="app_name" label="Judul / Nama Aplikasi" placeholder="Workspace App" required maxlength="50" />
                        <flux:input wire:model="app_short_name" label="Nama Singkat (PWA)" placeholder="Workspace" required maxlength="20" />
                    </div>

                    <flux:textarea wire:model="app_description" label="Deskripsi Aplikasi" rows="3" maxlength="200" />

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <flux:label class="mb-2">Warna Bar (Tema Terang)</flux:label>
                            <div class="flex items-center gap-3">
                                <input type="color" wire:model.live="theme_color_light" class="h-10 w-16 rounded cursor-pointer border border-zinc-300 dark:border-zinc-600 bg-transparent p-0.5" />
                                <flux:input wire:model="theme_color_light" placeholder="#ffffff" class="w-full font-mono" />
                            </div>
                        </div>
                        <div>
                            <flux:label class="mb-2">Warna Bar (Tema Gelap)</flux:label>
                            <div class="flex items-center gap-3">
                                <input type="color" wire:model.live="theme_color_dark" class="h-10 w-16 rounded cursor-pointer border border-zinc-300 dark:border-zinc-600 bg-transparent p-0.5" />
                                <flux:input wire:model="theme_color_dark" placeholder="#18181b" class="w-full font-mono" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700/80 rounded-2xl p-5 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <flux:heading size="lg">Gambar Hero Halaman Login (Multi-Slide &amp; Animasi)</flux:heading>
                        <flux:subheading>
                            Unggah hingga 8 gambar untuk ditampilkan bergantian dengan animasi crossfade &amp; zoom halus. Jika kosong, tampil 3 slide ilustrasi animasi bawaan.
                        </flux:subheading>
                    </div>
                    @if(count($login_banners) > 0)
                        <flux:button
                            type="button"
                            wire:click="clearLoginBanners"
                            wire:confirm="Hapus semua gambar kustom dan kembali ke 3 slide animasi bawaan?"
                            variant="ghost"
                            size="sm"
                            icon="trash"
                            class="text-rose-500 shrink-0"
                        >
                            Reset ke Bawaan
                        </flux:button>
                    @endif
                </div>

                @if(count($login_banners) > 0)
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        @foreach($login_banners as $idx => $bannerPath)
                            <div wire:key="login-banner-{{ $idx }}-{{ md5($bannerPath) }}" class="group relative rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 overflow-hidden shadow-xs">
                                <div class="aspect-video w-full bg-zinc-100 dark:bg-zinc-800 overflow-hidden">
                                    <img src="/storage/{{ ltrim($bannerPath, '/') }}" alt="Slide {{ $idx + 1 }}" class="w-full h-full object-cover" />
                                </div>
                                <span class="absolute top-1.5 left-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-black/60 text-white">
                                    Slide {{ $idx + 1 }}
                                </span>
                                <div class="flex items-center justify-between gap-1 p-1.5 border-t border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/80">
                                    <div class="flex items-center gap-1">
                                        <button
                                            type="button"
                                            wire:click="moveLoginBanner({{ $idx }}, 'up')"
                                            @disabled($idx === 0)
                                            title="Geser Kiri"
                                            class="p-1 rounded-md text-zinc-600 dark:text-zinc-300 hover:bg-zinc-200/70 dark:hover:bg-zinc-700 disabled:opacity-30 disabled:pointer-events-none"
                                        >
                                            <flux:icon.chevron-left class="w-3.5 h-3.5" />
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="moveLoginBanner({{ $idx }}, 'down')"
                                            @disabled($idx === count($login_banners) - 1)
                                            title="Geser Kanan"
                                            class="p-1 rounded-md text-zinc-600 dark:text-zinc-300 hover:bg-zinc-200/70 dark:hover:bg-zinc-700 disabled:opacity-30 disabled:pointer-events-none"
                                        >
                                            <flux:icon.chevron-right class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                    <button
                                        type="button"
                                        wire:click="removeLoginBanner({{ $idx }})"
                                        title="Hapus Gambar"
                                        class="p-1 rounded-md text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40"
                                    >
                                        <flux:icon.trash class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 bg-white/70 dark:bg-zinc-900/50 px-4 py-3 text-xs text-zinc-500 dark:text-zinc-400">
                        Belum ada gambar kustom. Halaman login saat ini menampilkan <strong>3 slide ilustrasi animasi bawaan</strong> (Topografi, Kanban, dan Analitik OKR).
                    </div>
                @endif

                <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 pt-1">
                    <div class="flex items-center gap-3">
                        <x-image-cropper
                            id="login-banner-cropper"
                            wire:model="new_login_banner"
                            mode="button"
                            default-ratio="16:9"
                            label="Tambah Gambar Hero ({{ count($login_banners) }}/8)"
                            accept="image/*"
                        />
                        <span wire:loading wire:target="new_login_banner" class="text-xs text-zinc-500 dark:text-zinc-400">
                            Menyimpan gambar...
                        </span>
                    </div>

                    <div class="w-full sm:w-52">
                        <flux:input
                            type="number"
                            min="3"
                            max="15"
                            wire:model="login_slider_interval"
                            label="Durasi Pergantian Slide (detik)"
                        />
                    </div>
                </div>
            </div>

            <div class="bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700/80 rounded-2xl p-5 space-y-4">
                <flux:heading size="lg">Izin Perayapan Web &amp; Bot AI (SEO)</flux:heading>
                <div class="p-4 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700/80 rounded-xl">
                    <flux:switch
                        wire:model.live="seo_allow_indexing"
                        label="Izinkan Mesin Pencari (Google, Bing, dll.)"
                        description="Nonaktifkan jika aplikasi ini adalah workspace internal tertutup."
                    />
                </div>
                @if($seo_allow_indexing)
                    <div class="p-4 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700/80 rounded-xl">
                        <flux:switch
                            wire:model="seo_block_ai_crawlers"
                            label="Blokir Bot AI (GPTBot, ClaudeBot, Perplexity, CCBot)"
                            description="Tetap izinkan mesin pencari utama, tetapi tolak bot scraper AI."
                        />
                    </div>
                @endif
            </div>

            <div class="flex justify-end">
                <flux:button type="submit" variant="primary" icon="check">
                    Simpan Pengaturan
                </flux:button>
            </div>
        </form>
    </x-pages::settings.layout>
</section>
