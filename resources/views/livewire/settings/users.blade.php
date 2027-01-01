<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\On;
use Livewire\Volt\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

new #[Lazy] class extends Component {
    use WithPagination;

    protected $paginationTheme = 'tailwind';

    public string $search = '';
    public int $perPage = 10;

    public string $newUserName = '';
    public string $newUserUsername = '';
    public string $newUserEmail = '';
    public string $newUserPhone = '';
    public string $newUserPassword = '';
    public string $newUserPasswordConfirmation = '';
    public array $newUserRoles = [];

    public $editUserId = null;
    public string $editUserName = '';
    public string $editUserUsername = '';
    public string $editUserEmail = '';
    public string $editUserPhone = '';
    public string $editUserPassword = '';
    public string $editUserPasswordConfirmation = '';

    public function placeholder()
    {
        return view('components.page-skeleton', ['variant' => 'table']);
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('users.view'), 403);
    }

    public function getAvailableRoles(): array
    {
        return Role::where('name', '!=', 'Super Admin')->orderBy('name')->pluck('name')->toArray();
    }

    public function getUsers()
    {
        abort_unless(auth()->user()?->can('users.view'), 403);

        return User::query()
            ->with('roles')
            ->when($this->search, function ($query) {
                $query->where('name', 'like', '%'.$this->search.'%')
                    ->orWhere('email', 'like', '%'.$this->search.'%')
                    ->orWhere('username', 'like', '%'.$this->search.'%')
                    ->orWhere('phone', 'like', '%'.$this->search.'%');
            })
            ->paginate($this->perPage);
    }

    public function loadMore(): void
    {
        abort_unless(auth()->user()?->can('users.view'), 403);
        $this->perPage += 10;
    }

    public function createUser(): void
    {
        abort_if(auth()->user()->cannot('users.create'), 403);

        $this->validate([
            'newUserName' => 'required|string|max:255',
            'newUserUsername' => 'required|string|alpha_dash|max:255|unique:users,username',
            'newUserEmail' => 'required|string|email|max:255|unique:users,email',
            'newUserPhone' => 'nullable|string|max:50',
            'newUserPassword' => 'required|string|min:8|same:newUserPasswordConfirmation',
            'newUserRoles' => 'nullable|array',
            'newUserRoles.*' => 'string|exists:roles,name',
        ]);

        $rolesToAssign = $this->newUserRoles ?? [];
        if (! auth()->user()->hasRole('Super Admin')) {
            abort_if(in_array('Super Admin', $rolesToAssign, true), 403);
        }

        $createdUser = User::create([
            'name' => $this->newUserName,
            'username' => Str::lower($this->newUserUsername),
            'email' => $this->newUserEmail,
            'phone' => $this->newUserPhone,
            'password' => Hash::make($this->newUserPassword),
        ]);

        if (! empty($rolesToAssign)) {
            $createdUser->syncRoles($rolesToAssign);
        } else {
            $createdUser->assignRole('Member');
        }

        $this->reset('newUserName', 'newUserUsername', 'newUserEmail', 'newUserPhone', 'newUserPassword', 'newUserPasswordConfirmation', 'newUserRoles');

        \Flux::toast('Pengguna berhasil didaftarkan!', variant: 'success');
        \Flux::modal('create-user-modal')->close();
    }

    public function editUser($id): void
    {
        abort_if(auth()->user()->cannot('users.update'), 403);
        $user = User::findOrFail($id);
        abort_if($user->hasRole('Super Admin') && ! auth()->user()->hasRole('Super Admin'), 403);
        $this->editUserId = $user->id;
        $this->editUserName = $user->name;
        $this->editUserUsername = $user->username ?? '';
        $this->editUserEmail = $user->email;
        $this->editUserPhone = $user->phone ?? '';
        $this->editUserPassword = '';
        $this->editUserPasswordConfirmation = '';
        $this->resetValidation();
        \Flux::modal('edit-user-modal')->show();
    }

    public function updateUser(): void
    {
        abort_if(auth()->user()->cannot('users.update'), 403);
        $user = User::findOrFail($this->editUserId);
        abort_if($user->hasRole('Super Admin') && ! auth()->user()->hasRole('Super Admin'), 403);

        $rules = [
            'editUserName' => 'required|string|max:255',
            'editUserUsername' => 'required|string|alpha_dash|max:255|unique:users,username,'.$user->id,
            'editUserEmail' => 'required|string|email|max:255|unique:users,email,'.$user->id,
            'editUserPhone' => 'nullable|string|max:50',
        ];

        if (! empty($this->editUserPassword)) {
            $rules['editUserPassword'] = 'required|string|min:8|same:editUserPasswordConfirmation';
        }

        $this->validate($rules);

        $user->name = $this->editUserName;
        $user->username = Str::lower($this->editUserUsername);
        $user->email = $this->editUserEmail;
        $user->phone = $this->editUserPhone;

        if (! empty($this->editUserPassword)) {
            $user->password = Hash::make($this->editUserPassword);
        }

        $user->save();

        \Flux::toast('Data pengguna berhasil diperbarui!', variant: 'success');
        \Flux::modal('edit-user-modal')->close();
    }

    public function deleteUser($id): void
    {
        abort_if(auth()->user()->cannot('users.delete'), 403);
        if ((int) $id === (int) auth()->id()) {
            \Flux::toast('Tidak dapat menghapus akun sendiri.', variant: 'warning');
            return;
        }

        $user = User::findOrFail($id);
        abort_if($user->hasRole('Super Admin') && ! auth()->user()->hasRole('Super Admin'), 403);
        $user->delete();
        \Flux::toast('Pengguna berhasil dihapus.', variant: 'warning');
    }

    #[On('role-updated')]
    public function refreshFromRoleEvent(): void
    {
        // Re-render list
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-pages::settings.layout :wide="true" :heading="__('Users & Roles')" :subheading="__('Kelola akun pengguna, jabatan, dan hak akses sistem.')">
        <div class="mb-6 flex flex-col sm:flex-row justify-between items-stretch sm:items-center gap-3">
            <div class="w-full sm:w-64">
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Cari user..." />
            </div>
            <div class="flex gap-2 justify-end">
                @can('users.create')
                <flux:button x-on:click="$flux.modal('create-user-modal').show()" variant="ghost" icon="user-plus">
                    <span>Tambah User</span>
                </flux:button>
                @endcan
                @role('Super Admin')
                <flux:button x-on:click="$flux.modal('roles-list-modal').show()" variant="primary" icon="shield-check">
                    <span>Kelola Jabatan</span>
                </flux:button>
                @endrole
            </div>
        </div>

        <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-700 overflow-hidden mb-6 shadow-sm px-4 pb-2">
            <x-table.wrapper>
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Nama &amp; Email / Username</flux:table.column>
                        <flux:table.column>Role Aktif</flux:table.column>
                        <flux:table.column>Aksi</flux:table.column>
                    </flux:table.columns>

                    <flux:table.rows>
                        @forelse ($this->getUsers() as $user)
                            <flux:table.row :key="$user->id">
                                <flux:table.cell>
                                    <div class="flex items-center gap-3">
                                        <flux:avatar size="sm" :initials="$user->initials()" :src="$user->avatarUrl()" />
                                        <div class="flex items-center gap-2">
                                            <div class="flex flex-col">
                                                <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $user->name }}</span>
                                                <span class="text-xs text-zinc-500">{{ $user->email }} @if($user->username)&bull; {{ $user->username }}@endif @if($user->phone)&bull; {{ $user->phone }}@endif</span>
                                            </div>
                                            @can('users.update')
                                                @if(!$user->hasRole('Super Admin') || auth()->user()->hasRole('Super Admin'))
                                                    <flux:button size="sm" x-on:click="$wire.editUser({{ $user->id }})" variant="subtle" icon="pencil-square" class="text-zinc-400 hover:text-zinc-700 px-2 h-7" />
                                                @endif
                                            @endcan
                                        </div>
                                    </div>
                                </flux:table.cell>

                                <flux:table.cell>
                                    <div class="flex flex-wrap gap-1">
                                        @forelse($user->roles as $role)
                                            <flux:badge size="sm" color="{{ $role->name === 'Super Admin' ? 'red' : ($role->name === 'Manager' ? 'indigo' : 'blue') }}">
                                                {{ $role->name }}
                                            </flux:badge>
                                        @empty
                                            <span class="text-xs text-zinc-400 italic">No Role</span>
                                        @endforelse
                                    </div>
                                </flux:table.cell>

                                <flux:table.cell>
                                    <div class="flex items-center gap-1">
                                        @if($user->id !== auth()->id() && (!$user->hasRole('Super Admin') || auth()->user()->hasRole('Super Admin')))
                                            @can('users.update')
                                            <flux:button size="sm" x-on:click="$dispatch('open-assign-role', { userId: {{ $user->id }} })" variant="ghost" class="text-blue-600 hover:text-blue-700">Ubah Role</flux:button>
                                            @endcan
                                            @can('users.delete')
                                            <flux:button size="sm" wire:click="deleteUser({{ $user->id }})" wire:confirm="Hapus pengguna '{{ $user->name }}'?" variant="ghost" icon="trash" class="text-red-500 hover:text-red-600" />
                                            @endcan
                                        @elseif($user->id === auth()->id())
                                            <span class="text-xs text-zinc-400 italic">Akun Anda</span>
                                        @else
                                            <span class="text-xs text-zinc-400 italic">Dilindungi</span>
                                        @endif
                                    </div>
                                </flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row>
                                <flux:table.cell colspan="3">
                                    <div class="flex flex-col items-center justify-center py-8 text-zinc-500">
                                        <flux:icon.users class="w-12 h-12 mb-3 text-zinc-300" />
                                        <p>Tidak ada pengguna ditemukan.</p>
                                    </div>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            </x-table.wrapper>
        </div>

        @if($this->getUsers()->hasMorePages())
            <div class="flex justify-center mt-4">
                <flux:button wire:click="loadMore" variant="subtle" class="w-full sm:w-auto">Muat Lebih Banyak</flux:button>
            </div>
        @endif

        <flux:modal name="create-user-modal" class="md:w-[500px]">
            <form wire:submit="createUser" class="space-y-4">
                <div>
                    <flux:heading size="lg">Tambah Pengguna Baru</flux:heading>
                    <flux:subheading>Daftarkan akun pengguna baru dan tetapkan perannya.</flux:subheading>
                </div>

                <flux:input wire:model="newUserName" label="Nama Lengkap" required />
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <flux:input wire:model="newUserUsername" label="Username" placeholder="tanpa_spasi" required x-on:input="$el.value = $el.value.toLowerCase()" />
                    <flux:input wire:model="newUserPhone" label="Nomor HP / WhatsApp" placeholder="081234567890" />
                </div>
                <flux:input wire:model="newUserEmail" type="email" label="Alamat Email" required />
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <flux:input wire:model="newUserPassword" type="password" label="Kata Sandi" required viewable />
                    <flux:input wire:model="newUserPasswordConfirmation" type="password" label="Konfirmasi Kata Sandi" required viewable />
                </div>

                <div class="pt-2 border-t border-zinc-200 dark:border-zinc-700 space-y-3">
                    <flux:checkbox.group wire:model="newUserRoles" label="Peran / Jabatan (default: Member)">
                        <div class="grid grid-cols-2 gap-2 max-h-40 overflow-y-auto p-1">
                            @foreach($this->getAvailableRoles() as $role)
                                <flux:checkbox :value="$role" :label="$role" />
                            @endforeach
                        </div>
                    </flux:checkbox.group>
                </div>

                <div class="flex mt-6 gap-2">
                    <flux:spacer />
                    <flux:modal.close>
                        <flux:button variant="ghost"> Batal </flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary">Daftarkan</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="edit-user-modal" class="md:w-96">
            <form wire:submit="updateUser" class="space-y-6">
                <div>
                    <flux:heading size="lg">Edit Pengguna</flux:heading>
                    <flux:subheading>Ubah informasi dasar pengguna.</flux:subheading>
                </div>

                <flux:input wire:model="editUserName" label="Nama Lengkap" required />
                <flux:input wire:model="editUserUsername" label="Username" placeholder="tanpa_spasi" required x-on:input="$el.value = $el.value.toLowerCase()" />
                <flux:input wire:model="editUserEmail" type="email" label="Alamat Email" required />
                <flux:input wire:model="editUserPhone" label="Nomor HP / WhatsApp" placeholder="081234567890" />

                <div class="pt-2 border-t border-zinc-200 dark:border-zinc-700">
                    <flux:label class="mb-2">Ubah Kata Sandi <span class="text-zinc-400 text-xs font-normal">(Kosongkan jika tidak ingin diubah)</span></flux:label>
                    <div class="space-y-4 mt-2">
                        <flux:input wire:model="editUserPassword" type="password" placeholder="Kata sandi baru" viewable />
                        <flux:input wire:model="editUserPasswordConfirmation" type="password" placeholder="Konfirmasi kata sandi baru" viewable />
                    </div>
                </div>

                <div class="flex mt-6 gap-2">
                    <flux:spacer />
                    <flux:modal.close>
                        <flux:button variant="ghost"> Batal </flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary">Simpan Perubahan</flux:button>
                </div>
            </form>
        </flux:modal>

        <livewire:settings.assign-role-modal />

        @role('Super Admin')
        <flux:modal name="roles-list-modal" class="w-full" style="max-width: min(95vw, 900px);" scroll="body">
            <livewire:settings.roles lazy />
        </flux:modal>
        @endrole
    </x-pages::settings.layout>
</section>
