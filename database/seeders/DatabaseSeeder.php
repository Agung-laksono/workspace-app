<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
        ]);

        $superAdmin = User::firstOrCreate(
            ['email' => 'admin@a.com'],
            [
                'name' => 'Admin (Super Admin)',
                'username' => 'admin',
                'password' => bcrypt('semangat'),
            ]
        );
        $superAdmin->assignRole('Super Admin');

        $manager = User::firstOrCreate(
            ['email' => 'manager@a.com'],
            [
                'name' => 'Manager User',
                'username' => 'manager',
                'password' => bcrypt('semangat'),
            ]
        );
        $manager->assignRole('Manager');

        $member = User::firstOrCreate(
            ['email' => 'member@a.com'],
            [
                'name' => 'Member User',
                'username' => 'member',
                'password' => bcrypt('semangat'),
            ]
        );
        $member->assignRole('Member');

        Setting::firstOrCreate(['key' => 'pwa_name'], ['value' => 'Workspace App']);
        Setting::firstOrCreate(['key' => 'pwa_short_name'], ['value' => 'Workspace']);
        Setting::firstOrCreate(['key' => 'pwa_description'], ['value' => 'Aplikasi Manajemen Workspace, Kanban, OKR & KPI']);
        Setting::firstOrCreate(['key' => 'pwa_theme_color_light'], ['value' => '#ffffff']);
        Setting::firstOrCreate(['key' => 'pwa_theme_color_dark'], ['value' => '#18181b']);
        Setting::firstOrCreate(['key' => 'enable_pusher_sound'], ['value' => '1']);

        $this->call([
            WorkspaceDemoSeeder::class,
        ]);
    }
}
