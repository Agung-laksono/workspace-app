<?php

use App\Models\Setting;
use App\Services\BeamsService;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Lazy;
use Livewire\Volt\Component;

new #[Lazy] class extends Component {
    public string $pusherAppId = '';
    public string $pusherKey = '';
    public string $pusherSecret = '';
    public string $pusherCluster = 'ap1';
    public string $beamsInstanceId = '';
    public string $beamsSecretKey = '';
    public bool $enablePusherSound = true;

    public ?string $channelsTestStatus = null;
    public ?string $beamsTestStatus = null;

    public function placeholder()
    {
        return view('components.page-skeleton', ['variant' => 'settings']);
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('settings.integrations.manage'), 403);

        $this->pusherAppId = Setting::where('key', 'pusher_app_id')->value('value') ?? config('broadcasting.connections.pusher.app_id', '');
        $this->pusherKey = Setting::where('key', 'pusher_key')->value('value') ?? config('broadcasting.connections.pusher.key', '');
        $this->pusherSecret = Setting::where('key', 'pusher_secret')->value('value') ?? config('broadcasting.connections.pusher.secret', '');
        $this->pusherCluster = Setting::where('key', 'pusher_cluster')->value('value') ?? config('broadcasting.connections.pusher.options.cluster', 'ap1');
        $this->beamsInstanceId = Setting::where('key', 'beams_instance_id')->value('value') ?? config('beams.instance_id', '');
        $this->beamsSecretKey = Setting::where('key', 'beams_secret_key')->value('value') ?? config('beams.secret_key', '');
        $this->enablePusherSound = (Setting::where('key', 'enable_pusher_sound')->value('value') ?? '1') === '1';
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('settings.integrations.manage'), 403);

        $pairs = [
            'pusher_app_id' => trim($this->pusherAppId),
            'pusher_key' => trim($this->pusherKey),
            'pusher_secret' => trim($this->pusherSecret),
            'pusher_cluster' => trim($this->pusherCluster) ?: 'ap1',
            'beams_instance_id' => trim($this->beamsInstanceId),
            'beams_secret_key' => trim($this->beamsSecretKey),
            'enable_pusher_sound' => $this->enablePusherSound ? '1' : '0',
        ];

        foreach ($pairs as $k => $v) {
            Setting::updateOrCreate(['key' => $k], ['value' => $v]);
        }

        Cache::forget('app_integration_settings');
        Cache::forget('setting_enable_pusher_sound');

        \Flux::toast('Pengaturan Pusher & Beams berhasil disimpan.', variant: 'success');
    }

    public function testBeams(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('settings.integrations.manage'), 403);

        $this->save();
        try {
            config([
                'beams.instance_id' => trim($this->beamsInstanceId),
                'beams.secret_key' => trim($this->beamsSecretKey),
            ]);

            $beams = new BeamsService();
            if (! $beams->isConfigured()) {
                $this->beamsTestStatus = 'error';
                \Flux::toast('Instance ID & Secret Key Pusher Beams belum diisi.', variant: 'warning');
                return;
            }

            $ok = $beams->sendToUser(
                auth()->id(),
                '🔔 Tes Pusher Beams',
                'Push notification berhasil dikirim ke akun Anda!',
                [],
                '/workspaces'
            );

            $this->beamsTestStatus = $ok ? 'success' : 'error';
            \Flux::toast($ok ? 'Tes Beams berhasil dikirim!' : 'Gagal mengirim tes Beams.', variant: $ok ? 'success' : 'danger');
        } catch (\Throwable $e) {
            $this->beamsTestStatus = 'error';
            \Flux::toast('Error Beams: '.$e->getMessage(), variant: 'danger');
        }
    }
};
?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-pages::settings.layout
        heading="Integrasi Realtime & Push"
        subheading="Konfigurasi Pusher Channels untuk sinkronisasi Kanban realtime dan Pusher Beams untuk web push notification.">

        <form wire:submit="save" class="space-y-6">
            <div class="p-5 rounded-2xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 space-y-4">
                <flux:heading size="lg">Pusher Channels (Realtime Kanban)</flux:heading>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <flux:input wire:model="pusherAppId" label="Pusher App ID" placeholder="123456" />
                    <flux:input wire:model="pusherCluster" label="Pusher Cluster" placeholder="ap1" />
                    <flux:input wire:model="pusherKey" label="Pusher Key" placeholder="key..." />
                    <flux:input wire:model="pusherSecret" type="password" label="Pusher Secret" viewable />
                </div>

                <div class="pt-2">
                    <flux:switch
                        wire:model="enablePusherSound"
                        label="Aktifkan Suara Notifikasi Realtime"
                        description="Putar notification.mp3 ketika ada pembaruan task dari anggota lain."
                    />
                </div>
            </div>

            <div class="p-5 rounded-2xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <flux:heading size="lg">Pusher Beams (Web Push Notification)</flux:heading>
                    <flux:button type="button" size="sm" variant="outline" wire:click="testBeams">
                        Tes Kirim Push
                    </flux:button>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <flux:input wire:model="beamsInstanceId" label="Beams Instance ID" placeholder="xxxxxxxx-xxxx-..." />
                    <flux:input wire:model="beamsSecretKey" type="password" label="Beams Secret Key" viewable />
                </div>
            </div>

            <div class="flex justify-end">
                <flux:button type="submit" variant="primary" icon="check">
                    Simpan Integrasi
                </flux:button>
            </div>
        </form>
    </x-pages::settings.layout>
</section>
