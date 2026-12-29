<?php

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use function Livewire\Volt\{state, on};

state([
    'roleId' => null,
    'role' => null,
    'selectedPermissions' => [],
    'searchFilter' => '',
]);

$getAvailablePermissions = function () {
    return Permission::pluck('name')->toArray();
};

$getPermissionDescriptions = function () {
    return [
        'workspace.view' => 'Melihat daftar dan board Workspace yang diikuti',
        'workspace.create' => 'Membuat Workspace baru (juga tersedia untuk role Manager)',
        'workspace.update' => 'Mengubah detail dan pengaturan Workspace',
        'workspace.delete' => 'Menghapus Workspace secara permanen',
        'users.view' => 'Melihat daftar pengguna & jabatan sistem',
        'users.create' => 'Menambah akun pengguna baru',
        'users.update' => 'Mengubah data pengguna & menetapkan Role',
        'users.delete' => 'Menghapus akun pengguna',
        'roles.view' => 'Melihat daftar Role & hak akses',
        'roles.create' => 'Membuat Role baru',
        'roles.update' => 'Mengubah hak akses Role',
        'roles.delete' => 'Menghapus Role',
        'profile.view' => 'Melihat & memperbarui profil akun sendiri',
        'settings.view' => 'Membuka menu pengaturan aplikasi',
        'settings.pwa.manage' => 'Mengelola pengaturan PWA & SEO',
        'settings.integrations.manage' => 'Mengelola integrasi Pusher & Beams',
    ];
};

on(['open-role-permissions' => function (int $roleId) {
    abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('roles.update'), 403);

    $this->roleId = $roleId;
    $this->role = Role::with('permissions')->find($this->roleId);

    if ($this->role && $this->role->name !== 'Super Admin') {
        $this->selectedPermissions = $this->role->permissions->pluck('name')->toArray();
        \Flux::modal('role-permissions-modal')->show();
    }
}]);

$save = function () {
    abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('roles.update'), 403);

    if (! $this->roleId) {
        return;
    }

    $role = Role::find($this->roleId);
    if (! $role || $role->name === 'Super Admin') {
        return;
    }

    $validPermissions = Permission::whereIn('name', $this->selectedPermissions ?? [])->pluck('name')->toArray();
    $role->syncPermissions($validPermissions);

    \Flux::toast("Wewenang untuk jabatan {$role->name} berhasil diperbarui!", variant: 'success');
    \Flux::modal('role-permissions-modal')->close();
    $this->dispatch('permissions-updated');
};

?>

<div>
    <template x-teleport="body">
        <flux:modal name="role-permissions-modal" class="w-full" style="width: 720px; max-width: 92vw;" scroll="body" :dismissible="false">
            <div class="space-y-5">
                <div>
                    <flux:heading size="lg">Atur Wewenang Jabatan</flux:heading>
                    <flux:subheading>Kelola izin fitur untuk peran ini.</flux:subheading>
                </div>

                @if($role)
                    <div class="flex items-center justify-between gap-3 p-3 rounded-xl bg-violet-50/50 dark:bg-violet-950/20 border border-violet-200/60 dark:border-violet-800/40">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-lg bg-violet-600 flex items-center justify-center text-white font-bold shadow-sm">
                                <flux:icon.shield-check class="w-5 h-5" />
                            </div>
                            <div class="flex flex-col">
                                <span class="font-bold text-sm text-zinc-900 dark:text-zinc-100">Jabatan: {{ $role->name }}</span>
                                <span class="text-xs text-zinc-500">Centang hak akses yang diberikan</span>
                            </div>
                        </div>
                        <div class="w-48">
                            <flux:input wire:model.live.debounce.200ms="searchFilter" placeholder="Cari izin..." size="sm" icon="magnifying-glass" />
                        </div>
                    </div>

                    @php
                        $permissions = $this->getAvailablePermissions();
                        $descriptions = $this->getPermissionDescriptions();
                        if (! empty($this->searchFilter)) {
                            $q = strtolower($this->searchFilter);
                            $permissions = array_filter($permissions, fn ($p) => str_contains(strtolower($p), $q) || str_contains(strtolower($descriptions[$p] ?? ''), $q));
                        }
                    @endphp

                    <div class="max-h-[420px] overflow-y-auto space-y-2 pr-1">
                        @foreach($permissions as $pKey)
                            <label class="flex items-start gap-3 px-4 py-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800/60 hover:bg-violet-50/40 dark:hover:bg-violet-950/20 cursor-pointer transition-colors">
                                <div class="pt-0.5 shrink-0">
                                    <flux:checkbox wire:model="selectedPermissions" value="{{ $pKey }}" />
                                </div>
                                <div class="flex-1 min-w-0">
                                    <span class="font-semibold text-sm text-zinc-900 dark:text-zinc-100">{{ $pKey }}</span>
                                    <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">{{ $descriptions[$pKey] ?? $pKey }}</p>
                                </div>
                            </label>
                        @endforeach
                    </div>
                @endif

                <div class="flex mt-4 gap-2 pt-2 border-t border-zinc-100 dark:border-zinc-800">
                    <flux:spacer />
                    <flux:modal.close>
                        <flux:button variant="ghost"> Batal </flux:button>
                    </flux:modal.close>
                    <flux:button icon="check" wire:click="save" wire:target="save" wire:loading.attr="disabled" variant="primary"> Simpan Wewenang </flux:button>
                </div>
            </div>
        </flux:modal>
    </template>
</div>
