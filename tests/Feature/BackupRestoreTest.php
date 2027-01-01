<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Services\BackupService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class BackupRestoreTest extends TestCase
{
    use RefreshDatabase;

    private array $tempFilesToCleanup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('public');
        Livewire::withoutLazyLoading();
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFilesToCleanup as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        parent::tearDown();
    }

    public function test_non_super_admin_cannot_access_or_mutate_backups(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole('Manager');

        $this->actingAs($manager);

        $this->get(route('settings.backup'))->assertRedirect(route('workspaces.index'));
        $this->get(route('settings.backup.download', ['filename' => 'backup-test.zip']))->assertRedirect(route('workspaces.index'));

        Livewire::withoutLazyLoading();
        Volt::test('settings.backup')->assertForbidden();
    }

    public function test_super_admin_can_create_download_restore_and_delete_backup(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');

        $workspace = Workspace::create([
            'name' => 'Workspace Backup Target',
            'owner_id' => $admin->id,
            'is_active' => true,
        ]);
        Setting::updateOrCreate(['key' => 'pwa_name'], ['value' => 'Original App Title']);

        $this->actingAs($admin);
        $this->get(route('settings.backup'))->assertOk()->assertSee('Backup & Restore');

        Livewire::withoutLazyLoading();
        $component = Volt::test('settings.backup')->call('createBackup', false);
        $backups = $component->get('backups');
        $this->assertNotEmpty($backups);

        $backupName = $backups[0]['name'];
        $backupPath = app(BackupService::class)->resolveBackupPath($backupName);
        $this->assertNotNull($backupPath);
        $this->tempFilesToCleanup[] = $backupPath;

        $this->get(route('settings.backup.download', ['filename' => $backupName]))->assertOk();

        // Mutate state after backup
        $workspace->delete();
        Setting::updateOrCreate(['key' => 'pwa_name'], ['value' => 'Modified Title']);

        $this->assertDatabaseMissing('workspaces', ['name' => 'Workspace Backup Target']);

        // Restore from saved backup
        $component->call('restoreFromSaved', $backupName);

        $this->assertDatabaseHas('workspaces', ['name' => 'Workspace Backup Target']);
        $this->assertSame('Original App Title', Setting::where('key', 'pwa_name')->value('value'));

        // Delete saved backup
        $component->call('deleteBackup', $backupName);
        $this->assertNull(app(BackupService::class)->resolveBackupPath($backupName));
    }

    public function test_restore_rejects_zip_slip_traversal_entries(): void
    {
        $maliciousZip = sys_get_temp_dir().'/malicious-backup-'.uniqid().'.zip';
        $this->tempFilesToCleanup[] = $maliciousZip;

        $zip = new ZipArchive;
        $zip->open($maliciousZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('database.json', json_encode(['format_version' => 1, 'tables' => ['settings' => []]]));
        $zip->addFromString('storage/../../evil.txt', 'pwned');
        $zip->close();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Entri ZIP tidak aman');

        app(BackupService::class)->restoreFromZip($maliciousZip);
    }
}
