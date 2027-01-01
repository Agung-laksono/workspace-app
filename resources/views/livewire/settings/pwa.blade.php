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
            'app_icon' => 'nullable',
        ]);

        Setting::updateOrCreate(['key' => 'pwa_name'], ['value' => $this->app_name]);
        Setting::updateOrCreate(['key' => 'pwa_short_name'], ['value' => $this->app_short_name]);
        Setting::updateOrCreate(['key' => 'pwa_description'], ['value' => $this->app_description]);
        Setting::updateOrCreate(['key' => 'pwa_theme_color_light'], ['value' => $this->theme_color_light]);
        Setting::updateOrCreate(['key' => 'pwa_theme_color_dark'], ['value' => $this->theme_color_dark]);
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
        Cache::forget('setting_seo_allow_indexing');
        Cache::forget('setting_seo_block_ai_crawlers');

        $this->syncRobotsTxt();

        $iconUrl = $this->currentIcon ? '/storage/' . ltrim($this->currentIcon, '/') . '?v=' . time() : null;
        $this->dispatch('item-saved');
        $this->dispatch('app-branding-updated', name: $this->app_name, iconUrl: $iconUrl);

        \Flux::toast('Pengaturan aplikasi & SEO berhasil disimpan.', variant: 'success');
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
