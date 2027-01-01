<?php

use App\Concerns\ProfileValidationRules;
use App\Support\ImageUploadHelper;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Lazy] #[Title('Profile settings')] class extends Component {
    use ProfileValidationRules;
    use WithFileUploads;

    public string $name = '';
    public string $username = '';
    public string $email = '';
    public $photo;

    public function placeholder()
    {
        return view('components.page-skeleton', ['variant' => 'settings']);
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('profile.view'), 403);
        $this->name = Auth::user()->name;
        $this->username = Auth::user()->username ?? '';
        $this->email = Auth::user()->email;
    }

    public function updateProfileInformation(): void
    {
        abort_if(auth()->user()->cannot('profile.view'), 403);

        $user = Auth::user();
        $validated = $this->validate($this->profileRules($user->id));

        if ($this->photo === '__remove__') {
            if ($user->avatar) {
                Storage::disk('public')->delete($user->avatar);
            }
            $user->avatar = null;
        } elseif ($this->photo) {
            if (is_string($this->photo) && str_starts_with($this->photo, 'data:image')) {
                $filename = ImageUploadHelper::storeBase64Image($this->photo, 'avatars', 'avatar');
                if ($filename) {
                    if ($user->avatar) {
                        Storage::disk('public')->delete($user->avatar);
                    }
                    $user->avatar = $filename;
                }
            } else {
                $this->validate(['photo' => ['file', 'mimes:jpg,jpeg,png,gif,webp', 'max:2048']]);
                if ($user->avatar) {
                    Storage::disk('public')->delete($user->avatar);
                }
                $user->avatar = $this->photo->store('avatars', 'public');
            }
        }

        $user->fill($validated);
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }
        $user->save();

        $this->photo = null;
        Flux::toast(variant: 'success', text: __('Profil berhasil diperbarui.'));
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-pages::settings.layout :heading="__('Profil')" :subheading="__('Perbarui foto, nama, username, dan alamat email Anda')">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <div class="mb-4 max-w-xs">
                <flux:label class="mb-2">{{ __('Foto Profil') }}</flux:label>
                <x-image-cropper wire:model="photo" :image="auth()->user()->avatar" label="Foto Profil" />
            </div>

            <flux:input wire:model="name" :label="__('Nama Lengkap')" type="text" required autofocus autocomplete="name" />
            <flux:input wire:model="username" :label="__('Username')" type="text" required autocomplete="username" />
            <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit" data-test="update-profile-button">
                    {{ __('Simpan') }}
                </flux:button>
            </div>
        </form>
    </x-pages::settings.layout>
</section>
