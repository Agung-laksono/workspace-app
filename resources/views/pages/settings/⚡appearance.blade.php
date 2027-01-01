<?php

use Livewire\Attributes\Lazy;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Lazy] #[Title('Appearance settings')] class extends Component {
    public function placeholder()
    {
        return view('components.page-skeleton', ['variant' => 'settings']);
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-pages::settings.layout :heading="__('Appearance')" :subheading="__('Atur tema warna aplikasi Anda')">
        <flux:radio.group x-data variant="segmented" x-model="$flux.appearance" label="Tema Aplikasi">
            <flux:radio value="light" icon="sun">{{ __('Light') }}</flux:radio>
            <flux:radio value="dark" icon="moon">{{ __('Dark') }}</flux:radio>
            <flux:radio value="system" icon="computer-desktop">{{ __('System') }}</flux:radio>
        </flux:radio.group>
    </x-pages::settings.layout>
</section>
