<?php

use Livewire\Attributes\On;
use Livewire\Volt\Component;
use Spatie\Permission\Models\Role;

new class extends Component {
    public string $newRoleName = '';
    public $editRoleId = null;
    public string $editRoleName = '';

    public function placeholder()
    {
        return view('components.page-skeleton', ['variant' => 'okr-kpi']);
    }

    public function getRoles()
    {
        abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('roles.view'), 403);

        return Role::where('name', '!=', 'Super Admin')
            ->withCount('permissions')
            ->get();
    }

    public function createRole(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('roles.create'), 403);

        $this->validate([
            'newRoleName' => 'required|string|max:255|unique:roles,name',
        ]);

        abort_if(strtolower(trim($this->newRoleName)) === 'super admin', 403);

        Role::create(['name' => trim($this->newRoleName)]);

        $this->newRoleName = '';
        \Flux::toast('Jabatan baru berhasil ditambahkan!');
        \Flux::modal('create-role-modal')->close();
    }

    public function openEditModal($id): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('roles.update'), 403);

        $role = Role::findOrFail($id);
        abort_if($role->name === 'Super Admin', 403);
        $this->editRoleId = $role->id;
        $this->editRoleName = $role->name;
        \Flux::modal('edit-role-modal')->show();
    }

    public function updateRole(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin') || auth()->user()?->can('roles.update'), 403);

        $this->validate([
            'editRoleName' => 'required|string|max:255|unique:roles,name,'.$this->editRoleId,
        ]);

        $role = Role::findOrFail($this->editRoleId);
        abort_if($role->name === 'Super Admin' || strtolower(trim($this->editRoleName)) === 'super admin', 403);
        $role->update(['name' => trim($this->editRoleName)]);

        \Flux::toast('Nama jabatan berhasil diperbarui!');
        \Flux::modal('edit-role-modal')->close();
    }

    #[On('permissions-updated')]
    public function refreshFromPermissions(): void
    {
        // Re-render
    }
}; ?>

<div>
    <div class="mb-6 flex justify-between items-center">
        <div>
            <flux:heading size="lg">Jabatan &amp; Wewenang</flux:heading>
            <flux:subheading>Kelola daftar jabatan (Role) dan wewenang (Permissions).</flux:subheading>
        </div>
        <flux:button x-on:click="$flux.modal('create-role-modal').show()" variant="primary" icon="plus">Tambah Jabatan</flux:button>
    </div>

    <div class="space-y-2">
        @forelse ($this->getRoles() as $role)
            <div class="flex items-center justify-between gap-3 px-3 py-2.5 rounded-xl bg-zinc-50 dark:bg-zinc-800/50 border border-zinc-100 dark:border-zinc-700/50">
                <div class="min-w-0">
                    <p class="font-medium text-sm text-zinc-900 dark:text-zinc-100 truncate">{{ $role->name }}</p>
                    <flux:badge size="sm" class="mt-1 bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">
                        {{ $role->permissions_count }} Hak Akses
                    </flux:badge>
                </div>
                <div class="flex items-center gap-1 shrink-0">
                    <flux:button size="sm" wire:click="openEditModal({{ $role->id }})" variant="ghost" icon="pencil-square" class="text-zinc-500 hover:text-zinc-900 dark:hover:text-zinc-100">
                        Edit
                    </flux:button>
                    <flux:button size="sm" x-on:click="$dispatch('open-role-permissions', { roleId: {{ $role->id }} })" variant="ghost" icon="cog-8-tooth" class="text-blue-600 hover:text-blue-700">
                        Akses
                    </flux:button>
                </div>
            </div>
        @empty
            <div class="flex flex-col items-center justify-center py-10 text-zinc-400">
                <flux:icon.shield-check class="w-10 h-10 mb-2 text-zinc-300" />
                <p class="text-sm">Belum ada jabatan khusus.</p>
            </div>
        @endforelse
    </div>

    <template x-teleport="body">
        <flux:modal name="create-role-modal" class="md:w-96">
            <form wire:submit="createRole" class="space-y-6">
                <div>
                    <flux:heading size="lg">Tambah Jabatan Baru</flux:heading>
                    <flux:subheading>Buat peran baru untuk pengguna.</flux:subheading>
                </div>
                <flux:input wire:model="newRoleName" label="Nama Jabatan" placeholder="Contoh: Team Lead" required />
                <div class="flex mt-6 gap-2">
                    <flux:spacer />
                    <flux:modal.close><flux:button variant="ghost">Batal</flux:button></flux:modal.close>
                    <flux:button icon="check" type="submit" variant="primary">Simpan</flux:button>
                </div>
            </form>
        </flux:modal>
    </template>

    <template x-teleport="body">
        <flux:modal name="edit-role-modal" class="md:w-96">
            <form wire:submit="updateRole" class="space-y-6">
                <div>
                    <flux:heading size="lg">Edit Jabatan</flux:heading>
                    <flux:subheading>Ubah nama jabatan ini.</flux:subheading>
                </div>
                <flux:input wire:model="editRoleName" label="Nama Jabatan" required />
                <div class="flex mt-6 gap-2">
                    <flux:spacer />
                    <flux:modal.close><flux:button variant="ghost">Batal</flux:button></flux:modal.close>
                    <flux:button icon="check" type="submit" variant="primary">Simpan</flux:button>
                </div>
            </form>
        </flux:modal>
    </template>

    <livewire:settings.role-permissions-modal />
</div>
