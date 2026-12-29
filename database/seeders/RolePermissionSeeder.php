<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'profile.view',
            'users.view',
            'users.create',
            'users.update',
            'users.delete',
            'roles.view',
            'roles.create',
            'roles.update',
            'roles.delete',
            'workspace.view',
            'workspace.create',
            'workspace.update',
            'workspace.delete',
            'settings.view',
            'settings.pwa.manage',
            'settings.integrations.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        Role::firstOrCreate(['name' => 'Super Admin']);

        $manager = Role::firstOrCreate(['name' => 'Manager']);
        $manager->syncPermissions([
            'profile.view',
            'users.view',
            'users.create',
            'users.update',
            'workspace.view',
            'workspace.create',
            'workspace.update',
            'workspace.delete',
        ]);

        $member = Role::firstOrCreate(['name' => 'Member']);
        $member->syncPermissions([
            'profile.view',
            'workspace.view',
        ]);
    }
}
