<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\AppUpdaterService;
use App\Services\BackupService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class AppUpdaterTest extends TestCase
{
    use RefreshDatabase;

    private array $tempPaths = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('public');
        Livewire::withoutLazyLoading();
    }

    protected function tearDown(): void
    {
        foreach ($this->tempPaths as $path) {
            if (is_dir($path)) {
                File::deleteDirectory($path);
            } elseif (is_file($path)) {
                @unlink($path);
            }
        }
        parent::tearDown();
    }

    private function makeTempWorkspace(): string
    {
        $dir = sys_get_temp_dir().'/updater-workspace-'.uniqid();
        mkdir($dir, 0755, true);
        mkdir($dir.'/storage/app/updater', 0755, true);
        mkdir($dir.'/database', 0755, true);
        mkdir($dir.'/public', 0755, true);

        file_put_contents($dir.'/.env', "APP_KEY=secret-do-not-overwrite\n");
        file_put_contents($dir.'/database/database.sqlite', 'original-sqlite-bytes');
        file_put_contents($dir.'/public/robots.txt', "User-agent: *\nDisallow: /\n");
        file_put_contents($dir.'/public/apple-touch-icon.png', 'custom-icon');
        file_put_contents($dir.'/storage/app/keep.txt', 'keep-storage');
        file_put_contents($dir.'/version.json', json_encode(['version' => '1.0.0']));

        $this->tempPaths[] = $dir;

        return $dir;
    }

    private function createGithubZip(string $zipPath, array $files, string $wrapperDir = 'Agung-laksono-workspace-app-abc1234'): void
    {
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $relPath => $content) {
            $entry = $wrapperDir !== '' ? $wrapperDir.'/'.$relPath : $relPath;
            $zip->addFromString($entry, $content);
        }
        $zip->close();
        $this->tempPaths[] = $zipPath;
    }

    public function test_non_super_admin_cannot_access_update_settings(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole('Manager');

        $this->actingAs($manager);

        $this->get(route('settings.update'))->assertRedirect(route('workspaces.index'));
        Livewire::withoutLazyLoading();
        Volt::test('settings.update')->assertForbidden();
    }

    public function test_super_admin_can_view_and_save_github_update_configuration(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');

        $this->actingAs($admin);
        $this->get(route('settings.update'))->assertOk()->assertSee('Update Aplikasi (GitHub)');

        Livewire::withoutLazyLoading();
        Volt::test('settings.update')
            ->set('repo', 'https://github.com/Agung-laksono/workspace-app.git')
            ->set('branch', 'develop')
            ->set('mode', 'releases')
            ->set('githubToken', 'ghp_secret_token_123')
            ->set('autoBackup', false)
            ->call('saveConfig')
            ->assertSet('repo', 'Agung-laksono/workspace-app')
            ->assertSet('hasToken', true)
            ->assertSet('githubToken', '');

        $this->assertSame('Agung-laksono/workspace-app', Setting::where('key', 'update_github_repo')->value('value'));
        $this->assertSame('develop', Setting::where('key', 'update_github_branch')->value('value'));
        $this->assertSame('releases', Setting::where('key', 'update_source_mode')->value('value'));
        $this->assertSame('0', Setting::where('key', 'update_auto_backup')->value('value'));

        $encryptedToken = Setting::where('key', 'update_github_token')->value('value');
        $this->assertNotSame('ghp_secret_token_123', $encryptedToken);
        $this->assertSame('ghp_secret_token_123', Crypt::decryptString($encryptedToken));

        // Clear token
        Livewire::withoutLazyLoading();
        Volt::test('settings.update')
            ->set('clearToken', true)
            ->call('saveConfig')
            ->assertSet('hasToken', false);

        $this->assertNull(Setting::where('key', 'update_github_token')->value('value'));
    }

    public function test_check_updates_detects_new_github_release_and_build_asset(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $this->actingAs($admin);

        Http::fake([
            'https://api.github.com/repos/Agung-laksono/workspace-app/releases/latest' => Http::response([
                'tag_name' => 'v1.2.0',
                'name' => 'Release v1.2.0',
                'body' => "- Tambah fitur update GitHub\n- Perbaikan bug",
                'published_at' => '2026-12-31T08:00:00Z',
                'html_url' => 'https://github.com/Agung-laksono/workspace-app/releases/tag/v1.2.0',
                'zipball_url' => 'https://api.github.com/repos/Agung-laksono/workspace-app/zipball/v1.2.0',
                'target_commitish' => 'main',
                'assets' => [
                    [
                        'name' => 'build.zip',
                        'url' => 'https://api.github.com/repos/Agung-laksono/workspace-app/releases/assets/999',
                        'browser_download_url' => 'https://github.com/Agung-laksono/workspace-app/releases/download/v1.2.0/build.zip',
                    ],
                ],
            ], 200),
        ]);

        Livewire::withoutLazyLoading();
        $component = Volt::test('settings.update')->call('checkUpdates');
        $result = $component->get('updateResult');

        $this->assertTrue($result['has_update']);
        $this->assertSame('release', $result['source_type']);
        $this->assertSame('1.2.0', $result['latest_version']);
        $this->assertTrue($result['has_build_asset']);
        $this->assertSame('https://api.github.com/repos/Agung-laksono/workspace-app/zipball/v1.2.0', $result['download_url']);
        $this->assertSame('https://api.github.com/repos/Agung-laksono/workspace-app/releases/assets/999', $result['build_asset_url']);
    }

    public function test_auto_mode_falls_back_to_branch_when_no_releases_exist(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $this->actingAs($admin);

        Http::fake([
            'https://api.github.com/repos/Agung-laksono/workspace-app/releases/latest' => Http::response([
                'message' => 'Not Found',
            ], 404),
            'https://api.github.com/repos/Agung-laksono/workspace-app/commits/main' => Http::response([
                'sha' => 'deadbeef1234567890abcdef1234567890abcdef',
                'html_url' => 'https://github.com/Agung-laksono/workspace-app/commit/deadbeef',
                'commit' => [
                    'message' => 'Feat: add auto updater',
                    'author' => [
                        'name' => 'Agung',
                        'date' => '2026-12-31T08:30:00Z',
                    ],
                ],
            ], 200),
        ]);

        Livewire::withoutLazyLoading();
        $component = Volt::test('settings.update')->call('checkUpdates');
        $result = $component->get('updateResult');

        $this->assertTrue($result['has_update']);
        $this->assertSame('branch', $result['source_type']);
        $this->assertSame('deadbeef', substr($result['latest_commit'], 0, 8));
        $this->assertSame('https://api.github.com/repos/Agung-laksono/workspace-app/zipball/main', $result['download_url']);
    }

    public function test_apply_from_zip_updates_app_files_and_build_assets_while_preserving_protected_paths(): void
    {
        $workspace = $this->makeTempWorkspace();
        $service = new AppUpdaterService(app(BackupService::class), $workspace);

        $packageZip = sys_get_temp_dir().'/pkg-'.uniqid().'.zip';
        $this->createGithubZip($packageZip, [
            'artisan' => "#!/usr/bin/env php\n",
            'composer.json' => '{"name":"workspace/app"}',
            'version.json' => json_encode(['version' => '1.3.0']),
            'app/NewFeature.php' => "<?php\n// updated code\n",
            '.env' => "APP_KEY=HACKED\n",
            'database/database.sqlite' => 'corrupted-db',
            'public/robots.txt' => 'User-agent: *',
            'public/apple-touch-icon.png' => 'overwritten-icon',
            'storage/app/keep.txt' => 'overwritten-storage',
        ]);

        $buildZip = sys_get_temp_dir().'/build-'.uniqid().'.zip';
        $buildArchive = new ZipArchive;
        $buildArchive->open($buildZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $buildArchive->addFromString('build/manifest.json', '{"app.js":"assets/app.js"}');
        $buildArchive->addFromString('build/assets/app.js', 'console.log("v1.3.0");');
        $buildArchive->addFromString('__MACOSX/build/._manifest.json', 'junk');
        $buildArchive->close();
        $this->tempPaths[] = $buildZip;

        $result = $service->applyFromZip($packageZip, $buildZip);

        $this->assertTrue($result['build_updated']);
        $this->assertGreaterThanOrEqual(4, $result['files_updated']);

        // Updated files exist
        $this->assertFileExists($workspace.'/app/NewFeature.php');
        $this->assertSame('1.3.0', json_decode(file_get_contents($workspace.'/version.json'), true)['version']);
        $this->assertFileExists($workspace.'/public/build/manifest.json');
        $this->assertFileExists($workspace.'/public/build/assets/app.js');
        $this->assertFileDoesNotExist($workspace.'/public/build/__MACOSX');

        // Protected paths untouched
        $this->assertSame("APP_KEY=secret-do-not-overwrite\n", file_get_contents($workspace.'/.env'));
        $this->assertSame('original-sqlite-bytes', file_get_contents($workspace.'/database/database.sqlite'));
        $this->assertSame("User-agent: *\nDisallow: /\n", file_get_contents($workspace.'/public/robots.txt'));
        $this->assertSame('custom-icon', file_get_contents($workspace.'/public/apple-touch-icon.png'));
        $this->assertSame('keep-storage', file_get_contents($workspace.'/storage/app/keep.txt'));
    }

    public function test_apply_from_zip_rejects_zip_slip_and_invalid_packages(): void
    {
        $workspace = $this->makeTempWorkspace();
        $service = new AppUpdaterService(app(BackupService::class), $workspace);

        // Zip-Slip check
        $slipZip = sys_get_temp_dir().'/slip-'.uniqid().'.zip';
        $zip = new ZipArchive;
        $zip->open($slipZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('repo/artisan', '#!/usr/bin/env php');
        $zip->addFromString('repo/../../evil.php', '<?php evil();');
        $zip->close();
        $this->tempPaths[] = $slipZip;

        try {
            $service->applyFromZip($slipZip);
            $this->fail('Expected RuntimeException for Zip-Slip entry.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Entri ZIP tidak aman', $e->getMessage());
        }

        // Invalid non-Laravel archive check
        $invalidZip = sys_get_temp_dir().'/invalid-'.uniqid().'.zip';
        $this->createGithubZip($invalidZip, [
            'README.md' => 'Not a laravel package',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('struktur aplikasi Laravel yang valid');
        $service->applyFromZip($invalidZip);
    }

    public function test_apply_update_downloads_from_github_persists_state_and_records_history(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $this->actingAs($admin);

        $workspace = $this->makeTempWorkspace();

        $packageZip = sys_get_temp_dir().'/gh-release-'.uniqid().'.zip';
        $this->createGithubZip($packageZip, [
            'artisan' => "#!/usr/bin/env php\n",
            'composer.json' => '{"name":"workspace/app"}',
            'version.json' => json_encode(['version' => '1.4.0']),
        ]);
        $zipBinary = file_get_contents($packageZip);

        // Bind sandboxed AppUpdaterService so test never modifies real repo files
        $sandboxService = new AppUpdaterService(app(BackupService::class), $workspace);
        $this->app->instance(AppUpdaterService::class, $sandboxService);

        Http::fake([
            'https://api.github.com/repos/Agung-laksono/workspace-app/releases/latest' => Http::response([
                'tag_name' => 'v1.4.0',
                'name' => 'v1.4.0',
                'body' => 'Update release',
                'zipball_url' => 'https://api.github.com/repos/Agung-laksono/workspace-app/zipball/v1.4.0',
                'target_commitish' => '1234567890abcdef',
                'assets' => [],
            ], 200),
            'https://api.github.com/repos/Agung-laksono/workspace-app/zipball/v1.4.0' => Http::response($zipBinary, 200, [
                'Content-Type' => 'application/zip',
            ]),
        ]);

        Livewire::withoutLazyLoading();
        $component = Volt::test('settings.update')
            ->call('checkUpdates')
            ->call('applyUpdate');

        $history = $component->get('history');
        $this->assertNotEmpty($history);
        $this->assertSame('success', $history[0]['status']);
        $this->assertSame('1.0.0', $history[0]['from_version']);
        $this->assertSame('1.4.0', $history[0]['to_version']);
        $this->assertSame('1.4.0', Setting::where('key', 'app_current_version')->value('value'));
        $this->assertSame('v1.4.0', Setting::where('key', 'app_installed_tag')->value('value'));
    }

    public function test_apply_update_rejects_untrusted_download_host(): void
    {
        $workspace = $this->makeTempWorkspace();
        $service = new AppUpdaterService(app(BackupService::class), $workspace);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Host unduhan tidak diizinkan');

        $service->applyUpdate([
            'source_type' => 'release',
            'download_url' => 'https://evil.example.com/payload.zip',
        ]);
    }
}
