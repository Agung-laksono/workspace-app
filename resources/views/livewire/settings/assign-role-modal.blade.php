<?php

use App\Models\User;
use Spatie\Permission\Models\Role;
use function Livewire\Volt\{state, on};

state([
    'userId' => null,
    'user' => null,
    'selectedRoles' => [],
]);

$getAvailableRoles = function () {
    $query = Role::query()->orderBy('name');
    if (! auth()->user()?->hasRole('Super Admin')) {
        $query->where('name', '!=', 'Super Admin');
    }

    return $query->pluck('name')->toArray();
};

on(['open-assign-role' => function (int $userId) {
    abort_if(auth()->user()?->cannot('users.update'), 403);

    $this->userId = $userId;
    $this->user = User::with('roles')->find($this->userId);

    if ($this->user) {
        abort_if($this->user->hasRole('Super Admin') && ! auth()->user()->hasRole('Super Admin'), 403);
        $this->selectedRoles = $this->user->roles->pluck('name')->toArray();
        \Flux::modal('assign-role-modal')->show();
    }
}]);

$save = function () {
    abort_if(auth()->user()->cannot('users.update'), 403);

    if (! $this->userId || (int) $this->userId === (int) auth()->id()) {
        return;
    }
    $user = User::find($this->userId);
    if (! $user) {
        return;
    }

    $isSuperAdmin = auth()->user()->hasRole('Super Admin');
    abort_if($user->hasRole('Super Admin') && ! $isSuperAdmin, 403);

    $rolesToAssign = $this->selectedRoles ?? [];
    if (! $isSuperAdmin) {
        abort_if(in_array('Super Admin', $rolesToAssign, true), 403);
    }

    $validRoles = Role::whereIn('name', $rolesToAssign)->pluck('name')->toArray();
    $user->syncRoles($validRoles);

    \Flux::toast('Hak akses pengguna berhasil diperbarui!', variant: 'success');
    \Flux::modal('assign-role-modal')->close();
    $this->dispatch('role-updated');
};

?>

<flux:modal name="assign-role-modal" class="md:w-96">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">Ubah Hak Akses</flux:heading>
            <flux:subheading>Tentukan jabatan (Role) untuk pengguna ini.</flux:subheading>
        </div>

        @if($user)
            <div class="flex items-center gap-3 p-3 rounded-lg bg-zinc-50 dark:bg-zinc-800/50 border border-zinc-200 dark:border-zinc-700">
                <flux:avatar size="sm" :initials="$user->initials()" :src="$user->avatarUrl()" />
                <div class="flex flex-col">
                    <span class="font-medium text-sm text-zinc-900 dark:text-zinc-100">{{ $user->name }}</span>
                    <span class="text-xs text-zinc-500">{{ $user->email }}</span>
                </div>
            </div>

            <div class="space-y-4 pt-2">
                <flux:checkbox.group wire:model="selectedRoles" label="Jabatan (Role)">
                    <div class="grid grid-cols-2 gap-2">
                        @foreach($this->getAvailableRoles() as $role)
                            <flux:checkbox :value="$role" :label="$role" />
                        @endforeach
                    </div>
                </flux:checkbox.group>
            </div>
        @endif

        <div class="flex mt-6 gap-2">
            <flux:spacer />
            <flux:modal.close>
                <flux:button variant="ghost"> Batal </flux:button>
            </flux:modal.close>
            <flux:button icon="check" wire:click="save" wire:target="save" wire:loading.attr="disabled" variant="primary"> Simpan Role </flux:button>
        </div>
    </div>
</flux:modal>
