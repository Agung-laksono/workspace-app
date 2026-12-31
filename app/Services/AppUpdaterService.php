<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use ZipArchive;

class AppUpdaterService
{
    public const MAX_HISTORY_ITEMS = 20;

    public function __construct(
        protected BackupService $backupService,
        protected ?string $basePath = null,
    ) {}

    public function rootPath(): string
    {
        return rtrim($this->basePath ?? base_path(), DIRECTORY_SEPARATOR);
    }

    public function updaterDirectory(): string
    {
        $dir = $this->rootPath().DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'updater';
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $dir;
    }

    public function getConfig(): array
    {
        $repo = Setting::get('update_github_repo') ?: (string) config('updater.github_repo', 'Agung-laksono/workspace-app');
        $branch = Setting::get('update_github_branch') ?: (string) config('updater.github_branch', 'main');
        $mode = Setting::get('update_source_mode') ?: (string) config('updater.source_mode', 'auto');

        if (! in_array($mode, ['auto', 'releases', 'branch'], true)) {
            $mode = 'auto';
        }

        return [
            'repo' => $repo,
            'branch' => $branch,
            'mode' => $mode,
            'has_token' => $this->resolveGithubToken() !== null,
            'auto_backup' => (Setting::get('update_auto_backup', '1') ?? '1') === '1',
            'run_migrations' => (Setting::get('update_run_migrations', '1') ?? '1') === '1',
            'clear_cache' => (Setting::get('update_clear_cache', '1') ?? '1') === '1',
        ];
    }

    public function saveConfig(array $data): void
    {
        $repo = $this->normalizeRepo((string) ($data['repo'] ?? ''));
        $branch = trim((string) ($data['branch'] ?? 'main'));
        if ($branch === '' || ! preg_match('/^[A-Za-z0-9._\/-]+$/', $branch) || str_contains($branch, '..')) {
            throw new RuntimeException('Nama branch GitHub tidak valid.');
        }

        $mode = (string) ($data['mode'] ?? 'auto');
        if (! in_array($mode, ['auto', 'releases', 'branch'], true)) {
            throw new RuntimeException('Mode sumber update tidak valid.');
        }

        $pairs = [
            'update_github_repo' => $repo,
            'update_github_branch' => $branch,
            'update_source_mode' => $mode,
            'update_auto_backup' => ! empty($data['auto_backup']) ? '1' : '0',
            'update_run_migrations' => ! empty($data['run_migrations']) ? '1' : '0',
            'update_clear_cache' => ! empty($data['clear_cache']) ? '1' : '0',
        ];

        foreach ($pairs as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        if (! empty($data['clear_token'])) {
            Setting::where('key', 'update_github_token')->delete();
        } elseif (! empty($data['github_token'])) {
            $token = trim((string) $data['github_token']);
            Setting::updateOrCreate(
                ['key' => 'update_github_token'],
                ['value' => Crypt::encryptString($token)]
            );
        }
    }

    public function normalizeRepo(string $input): string
    {
        $trimmed = trim($input);
        $trimmed = preg_replace('#^https?://(?:www\.)?github\.com/#i', '', $trimmed) ?? $trimmed;
        $trimmed = preg_replace('#\.git$#i', '', $trimmed) ?? $trimmed;
        $trimmed = trim($trimmed, '/');

        if (! preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $trimmed)) {
            throw new RuntimeException('Format repository GitHub harus "owner/repo" atau URL GitHub yang valid.');
        }

        return $trimmed;
    }

    public function getCurrentState(): array
    {
        $versionFile = $this->rootPath().DIRECTORY_SEPARATOR.'version.json';
        $fileMeta = [];
        if (is_file($versionFile)) {
            $decoded = json_decode((string) file_get_contents($versionFile), true);
            if (is_array($decoded)) {
                $fileMeta = $decoded;
            }
        }

        $version = $fileMeta['version']
            ?? Setting::get('app_current_version')
            ?? (string) config('updater.version', '1.0.0');

        $commit = Setting::get('app_current_commit') ?: $this->detectLocalGitCommit();
        $installedTag = Setting::get('app_installed_tag');
        $lastUpdatedAt = Setting::get('app_last_updated_at');

        return [
            'version' => ltrim((string) $version, 'vV'),
            'commit' => $commit,
            'short_commit' => $commit ? substr($commit, 0, 7) : null,
            'installed_tag' => $installedTag,
            'released_at' => $fileMeta['released_at'] ?? null,
            'last_updated_at' => $lastUpdatedAt,
        ];
    }

    public function getEnvironmentChecks(): array
    {
        $root = $this->rootPath();
        $updaterDir = $this->updaterDirectory();
        $diskFree = @disk_free_space($root);

        return [
            'php_version' => PHP_VERSION,
            'zip_archive' => class_exists(ZipArchive::class),
            'base_writable' => is_writable($root),
            'updater_writable' => is_writable($updaterDir),
            'http_client' => function_exists('curl_init') || (bool) ini_get('allow_url_fopen'),
            'disk_free_bytes' => is_numeric($diskFree) ? (int) $diskFree : null,
        ];
    }

    public function checkForUpdates(): array
    {
        $config = $this->getConfig();
        $repo = $this->normalizeRepo($config['repo']);
        $branch = $config['branch'];
        $mode = $config['mode'];
        $current = $this->getCurrentState();

        if ($mode === 'releases' || $mode === 'auto') {
            $releaseCheck = $this->fetchLatestRelease($repo, $current);
            if ($releaseCheck['found']) {
                return $releaseCheck['payload'];
            }

            if ($mode === 'releases') {
                return $releaseCheck['payload'];
            }
        }

        return $this->fetchBranchHead($repo, $branch, $current);
    }

    public function applyUpdate(?array $updateInfo = null): array
    {
        $checks = $this->getEnvironmentChecks();
        if (! $checks['zip_archive']) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak tersedia.');
        }
        if (! $checks['base_writable']) {
            throw new RuntimeException('Direktori aplikasi tidak memiliki izin tulis.');
        }

        $info = $updateInfo ?? $this->checkForUpdates();
        $downloadUrl = $info['download_url'] ?? null;
        if (! is_string($downloadUrl) || $downloadUrl === '') {
            throw new RuntimeException('URL paket update dari GitHub tidak tersedia.');
        }

        $this->assertAllowedDownloadUrl($downloadUrl);
        if (! empty($info['build_asset_url'])) {
            $this->assertAllowedDownloadUrl((string) $info['build_asset_url']);
        }

        $config = $this->getConfig();
        $current = $this->getCurrentState();
        $updaterDir = $this->updaterDirectory();
        $stamp = now()->format('Ymd-His').'-'.substr(bin2hex(random_bytes(3)), 0, 6);

        $packageZip = $updaterDir.DIRECTORY_SEPARATOR."package-{$stamp}.zip";
        $buildZip = null;
        $backupName = null;

        try {
            if ($config['auto_backup'] && $this->basePath === null) {
                $backup = $this->backupService->createBackup();
                $backupName = $backup['name'] ?? null;
            }

            $this->downloadArchive($downloadUrl, $packageZip, 'application/vnd.github+json');

            if (! empty($info['build_asset_url'])) {
                $buildZip = $updaterDir.DIRECTORY_SEPARATOR."build-{$stamp}.zip";
                $this->downloadArchive((string) $info['build_asset_url'], $buildZip, 'application/octet-stream');
            }

            $result = $this->applyFromZip($packageZip, $buildZip);

            $newState = $this->persistUpdatedState($info);

            $historyEntry = [
                'id' => $stamp,
                'status' => 'success',
                'source_type' => $info['source_type'] ?? 'github',
                'repo' => $config['repo'],
                'from_version' => $current['version'],
                'to_version' => $newState['version'],
                'from_commit' => $current['short_commit'],
                'to_commit' => $newState['short_commit'],
                'backup_name' => $backupName,
                'files_updated' => $result['files_updated'],
                'build_updated' => $result['build_updated'],
                'migrated' => $result['migrated'],
                'cache_cleared' => $result['cache_cleared'],
                'created_at' => now()->toDateTimeString(),
            ];
            $this->appendHistory($historyEntry);

            return $historyEntry;
        } catch (\Throwable $e) {
            $this->appendHistory([
                'id' => $stamp,
                'status' => 'failed',
                'source_type' => $info['source_type'] ?? 'github',
                'repo' => $config['repo'],
                'from_version' => $current['version'],
                'to_version' => $info['latest_version'] ?? null,
                'from_commit' => $current['short_commit'],
                'to_commit' => isset($info['latest_commit']) ? substr((string) $info['latest_commit'], 0, 7) : null,
                'backup_name' => $backupName,
                'error' => $e->getMessage(),
                'created_at' => now()->toDateTimeString(),
            ]);

            throw $e;
        } finally {
            @unlink($packageZip);
            if ($buildZip !== null) {
                @unlink($buildZip);
            }
        }
    }

    public function applyFromZip(string $packageZipPath, ?string $buildZipPath = null): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak tersedia.');
        }

        if (! is_file($packageZipPath) || filesize($packageZipPath) === 0) {
            throw new RuntimeException('File paket update tidak ditemukan atau kosong.');
        }

        $stagingDir = $this->updaterDirectory().DIRECTORY_SEPARATOR.'staging-'.uniqid();
        mkdir($stagingDir, 0755, true);

        $enteredMaintenance = false;

        try {
            $sourceRoot = $this->extractAndValidatePackage($packageZipPath, $stagingDir);

            if ($this->shouldManageMaintenanceMode()) {
                Artisan::call('down', ['--retry' => 15]);
                $enteredMaintenance = true;
            }

            $filesUpdated = $this->syncExtractedFiles($sourceRoot, $this->rootPath());

            $buildUpdated = false;
            if ($buildZipPath !== null && is_file($buildZipPath) && filesize($buildZipPath) > 0) {
                $buildUpdated = $this->extractBuildAssets($buildZipPath);
            }

            $config = $this->getConfig();
            $migrated = false;
            $cacheCleared = false;

            if ($this->basePath === null) {
                if ($config['run_migrations']) {
                    Artisan::call('migrate', ['--force' => true]);
                    $migrated = true;
                }
                if ($config['clear_cache']) {
                    Artisan::call('optimize:clear');
                    $cacheCleared = true;
                }
            }

            return [
                'files_updated' => $filesUpdated,
                'build_updated' => $buildUpdated,
                'migrated' => $migrated,
                'cache_cleared' => $cacheCleared,
            ];
        } finally {
            if ($enteredMaintenance) {
                try {
                    Artisan::call('up');
                } catch (\Throwable) {
                    // Ensure maintenance file does not block recovery
                    @unlink(storage_path('framework/down'));
                }
            }
            File::deleteDirectory($stagingDir);
        }
    }

    public function getHistory(): array
    {
        $path = $this->historyFilePath();
        if (! is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    public function clearHistory(): void
    {
        $path = $this->historyFilePath();
        if (is_file($path)) {
            @unlink($path);
        }
    }

    protected function fetchLatestRelease(string $repo, array $current): array
    {
        $response = $this->githubClient()->get("https://api.github.com/repos/{$repo}/releases/latest");

        if ($response->status() === 404) {
            return [
                'found' => false,
                'payload' => [
                    'status' => 'ok',
                    'source_type' => 'release',
                    'repo' => $repo,
                    'has_update' => false,
                    'no_releases' => true,
                    'current_version' => $current['version'],
                    'current_commit' => $current['commit'],
                    'latest_version' => null,
                    'latest_commit' => null,
                    'release_name' => null,
                    'release_notes' => null,
                    'published_at' => null,
                    'html_url' => "https://github.com/{$repo}/releases",
                    'download_url' => null,
                    'build_asset_url' => null,
                    'message' => 'Belum ada GitHub Release yang dipublikasikan pada repository ini.',
                ],
            ];
        }

        $this->throwIfGithubError($response, $repo);

        $data = $response->json();
        if (! is_array($data) || empty($data['tag_name'])) {
            throw new RuntimeException('Respons GitHub Release tidak valid.');
        }

        $tagName = (string) $data['tag_name'];
        $latestVersion = ltrim($tagName, 'vV');
        $assets = is_array($data['assets'] ?? null) ? $data['assets'] : [];

        $packageAssetUrl = null;
        $buildAssetUrl = null;

        foreach ($assets as $asset) {
            if (! is_array($asset)) {
                continue;
            }
            $name = strtolower((string) ($asset['name'] ?? ''));
            $url = (string) ($asset['url'] ?? $asset['browser_download_url'] ?? '');
            if ($url === '' || ! str_ends_with($name, '.zip')) {
                continue;
            }
            if ($name === 'build.zip') {
                $buildAssetUrl = $url;
            } elseif (
                str_contains($name, 'release')
                || str_contains($name, 'workspace')
                || str_contains($name, 'full')
            ) {
                $packageAssetUrl ??= $url;
            }
        }

        $downloadUrl = $packageAssetUrl ?: (string) ($data['zipball_url'] ?? '');
        $hasUpdate = version_compare($latestVersion, $current['version'], '>');

        if (! $hasUpdate && $current['installed_tag'] !== null && $current['installed_tag'] !== $tagName && version_compare($latestVersion, $current['version'], '>=')) {
            $hasUpdate = true;
        }

        return [
            'found' => true,
            'payload' => [
                'status' => 'ok',
                'source_type' => 'release',
                'repo' => $repo,
                'has_update' => $hasUpdate,
                'no_releases' => false,
                'current_version' => $current['version'],
                'current_commit' => $current['commit'],
                'latest_version' => $latestVersion,
                'tag_name' => $tagName,
                'latest_commit' => $data['target_commitish'] ?? null,
                'release_name' => $data['name'] ?: $tagName,
                'release_notes' => (string) ($data['body'] ?? ''),
                'published_at' => $data['published_at'] ?? null,
                'html_url' => $data['html_url'] ?? "https://github.com/{$repo}/releases",
                'download_url' => $downloadUrl,
                'build_asset_url' => $buildAssetUrl,
                'has_build_asset' => $buildAssetUrl !== null,
                'message' => $hasUpdate
                    ? "Versi baru {$tagName} tersedia di GitHub Releases."
                    : "Aplikasi sudah menggunakan versi terbaru ({$tagName}).",
            ],
        ];
    }

    protected function fetchBranchHead(string $repo, string $branch, array $current): array
    {
        $response = $this->githubClient()->get("https://api.github.com/repos/{$repo}/commits/{$branch}");
        $this->throwIfGithubError($response, $repo);

        $data = $response->json();
        if (! is_array($data) || empty($data['sha'])) {
            throw new RuntimeException('Respons commit branch GitHub tidak valid.');
        }

        $sha = (string) $data['sha'];
        $shortSha = substr($sha, 0, 7);
        $commitMessage = (string) data_get($data, 'commit.message', '');
        $authorName = (string) data_get($data, 'commit.author.name', '');
        $committedAt = data_get($data, 'commit.author.date');

        $currentCommit = $current['commit'];
        $hasUpdate = $currentCommit
            ? ! str_starts_with($sha, $currentCommit) && ! str_starts_with($currentCommit, $sha)
            : true;

        $downloadUrl = "https://api.github.com/repos/{$repo}/zipball/{$branch}";

        return [
            'status' => 'ok',
            'source_type' => 'branch',
            'repo' => $repo,
            'branch' => $branch,
            'has_update' => $hasUpdate,
            'no_releases' => false,
            'current_version' => $current['version'],
            'current_commit' => $currentCommit,
            'latest_version' => $current['version'],
            'tag_name' => null,
            'latest_commit' => $sha,
            'short_commit' => $shortSha,
            'release_name' => "Branch {$branch} ({$shortSha})",
            'release_notes' => trim($commitMessage.($authorName ? "\n\nOleh: {$authorName}" : '')),
            'published_at' => $committedAt,
            'html_url' => $data['html_url'] ?? "https://github.com/{$repo}/tree/{$branch}",
            'download_url' => $downloadUrl,
            'build_asset_url' => null,
            'has_build_asset' => false,
            'message' => $hasUpdate
                ? "Commit terbaru {$shortSha} tersedia pada branch {$branch}."
                : "Aplikasi sudah sinkron dengan commit terbaru ({$shortSha}) di branch {$branch}.",
        ];
    }

    protected function githubClient(string $accept = 'application/vnd.github+json'): PendingRequest
    {
        $headers = [
            'Accept' => $accept,
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent' => 'Workspace-App-Updater',
        ];

        $token = $this->resolveGithubToken();
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        return Http::withHeaders($headers)->timeout((int) config('updater.timeout', 120));
    }

    protected function resolveGithubToken(): ?string
    {
        $encrypted = Setting::get('update_github_token');
        if (is_string($encrypted) && $encrypted !== '') {
            try {
                $decrypted = Crypt::decryptString($encrypted);
                if (trim($decrypted) !== '') {
                    return trim($decrypted);
                }
            } catch (\Throwable) {
                return null;
            }
        }

        $envToken = config('updater.github_token');

        return is_string($envToken) && trim($envToken) !== '' ? trim($envToken) : null;
    }

    protected function throwIfGithubError(Response $response, string $repo): void
    {
        if ($response->successful()) {
            return;
        }

        $status = $response->status();
        $apiMessage = (string) ($response->json('message') ?? '');

        if ($status === 401) {
            throw new RuntimeException('Autentikasi GitHub gagal (401). Periksa kembali Personal Access Token Anda.');
        }

        if ($status === 403 && $response->header('X-RateLimit-Remaining') === '0') {
            throw new RuntimeException('Batas rate limit GitHub API tercapai. Tambahkan GitHub Token untuk meningkatkan kuota.');
        }

        if ($status === 404) {
            throw new RuntimeException("Repository atau branch '{$repo}' tidak ditemukan di GitHub (404). Jika repository bersifat private, isi GitHub Token.");
        }

        throw new RuntimeException("Gagal menghubungi GitHub API (HTTP {$status}".($apiMessage ? ": {$apiMessage}" : '').').');
    }

    protected function assertAllowedDownloadUrl(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        $allowedHosts = array_map('strtolower', (array) config('updater.allowed_download_hosts', []));

        if ($scheme !== 'https' || $host === '' || ! in_array($host, $allowedHosts, true)) {
            throw new RuntimeException("Host unduhan tidak diizinkan: {$url}");
        }
    }

    protected function downloadArchive(string $url, string $destination, string $accept): void
    {
        $response = $this->githubClient($accept)
            ->withOptions(['sink' => $destination])
            ->get($url);

        if (! $response->successful() || ! is_file($destination) || filesize($destination) === 0) {
            @unlink($destination);
            throw new RuntimeException("Gagal mengunduh paket update dari GitHub (HTTP {$response->status()}).");
        }
    }

    protected function extractAndValidatePackage(string $zipPath, string $stagingDir): string
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('File paket update ZIP tidak valid atau rusak.');
        }

        try {
            if ($zip->numFiles === 0) {
                throw new RuntimeException('Arsip paket update kosong.');
            }

            $topLevelDirs = [];
            $validatedEntries = [];

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (! is_string($name) || $name === '') {
                    continue;
                }

                $normalized = str_replace('\\', '/', $name);
                if (
                    str_contains($normalized, '..')
                    || str_contains($normalized, "\0")
                    || str_starts_with($normalized, '/')
                ) {
                    throw new RuntimeException("Entri ZIP tidak aman ditolak: {$name}");
                }

                if (str_starts_with($normalized, '__MACOSX/')) {
                    continue;
                }

                $trimmed = trim($normalized, '/');
                if ($trimmed !== '') {
                    $firstSegment = explode('/', $trimmed, 2)[0];
                    $topLevelDirs[$firstSegment] = true;
                }

                $validatedEntries[] = [$i, $normalized];
            }

            foreach ($validatedEntries as [$index, $normalized]) {
                $targetPath = $stagingDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $normalized);
                if (str_ends_with($normalized, '/')) {
                    if (! is_dir($targetPath)) {
                        mkdir($targetPath, 0755, true);
                    }

                    continue;
                }

                $parent = dirname($targetPath);
                if (! is_dir($parent)) {
                    mkdir($parent, 0755, true);
                }

                $stream = $zip->getStream($zip->getNameIndex($index));
                if ($stream === false) {
                    continue;
                }
                $contents = stream_get_contents($stream);
                fclose($stream);
                if ($contents !== false) {
                    file_put_contents($targetPath, $contents);
                }
            }

            // GitHub zipballs wrap files inside a single root folder like owner-repo-sha/
            $sourceRoot = $stagingDir;
            if (count($topLevelDirs) === 1) {
                $singleRoot = array_key_first($topLevelDirs);
                $candidate = $stagingDir.DIRECTORY_SEPARATOR.$singleRoot;
                if (is_dir($candidate)) {
                    $sourceRoot = $candidate;
                }
            }

            if (! is_file($sourceRoot.DIRECTORY_SEPARATOR.'artisan') && ! is_file($sourceRoot.DIRECTORY_SEPARATOR.'composer.json')) {
                throw new RuntimeException('Paket ZIP tidak berisi struktur aplikasi Laravel yang valid (artisan / composer.json tidak ditemukan).');
            }

            return $sourceRoot;
        } finally {
            $zip->close();
        }
    }

    protected function syncExtractedFiles(string $sourceRoot, string $destinationRoot): int
    {
        $sourceRoot = rtrim($sourceRoot, DIRECTORY_SEPARATOR);
        $destinationRoot = rtrim($destinationRoot, DIRECTORY_SEPARATOR);
        $baseLen = strlen($sourceRoot) + 1;
        $updated = 0;

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceRoot, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $relPath = str_replace('\\', '/', substr($item->getPathname(), $baseLen));
            if ($relPath === '' || $this->isProtectedPath($relPath)) {
                continue;
            }

            $targetPath = $destinationRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relPath);

            if ($item->isDir()) {
                if (! is_dir($targetPath)) {
                    mkdir($targetPath, 0755, true);
                }

                continue;
            }

            $targetDir = dirname($targetPath);
            if (! is_dir($targetDir)) {
                mkdir($targetDir, 0755, true);
            }

            if (! copy($item->getPathname(), $targetPath)) {
                throw new RuntimeException("Gagal menyalin file update: {$relPath}");
            }

            $updated++;
        }

        return $updated;
    }

    protected function extractBuildAssets(string $buildZipPath): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($buildZipPath) !== true) {
            throw new RuntimeException('File asset build.zip tidak valid.');
        }

        try {
            $buildTarget = $this->rootPath().DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'build';
            $stagingBuild = $this->updaterDirectory().DIRECTORY_SEPARATOR.'build-staging-'.uniqid();
            mkdir($stagingBuild, 0755, true);

            try {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    if (! is_string($name) || $name === '' || str_ends_with($name, '/')) {
                        continue;
                    }

                    $normalized = str_replace('\\', '/', $name);
                    if (
                        str_contains($normalized, '..')
                        || str_contains($normalized, "\0")
                        || str_starts_with($normalized, '/')
                    ) {
                        throw new RuntimeException("Entri build.zip tidak aman ditolak: {$name}");
                    }

                    if (str_starts_with($normalized, '__MACOSX/') || str_starts_with(basename($normalized), '._')) {
                        continue;
                    }

                    $rel = $normalized;
                    if (str_starts_with($rel, 'public/build/')) {
                        $rel = substr($rel, strlen('public/build/'));
                    } elseif (str_starts_with($rel, 'build/')) {
                        $rel = substr($rel, strlen('build/'));
                    }

                    if ($rel === '') {
                        continue;
                    }

                    $targetFile = $stagingBuild.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel);
                    $parent = dirname($targetFile);
                    if (! is_dir($parent)) {
                        mkdir($parent, 0755, true);
                    }

                    $stream = $zip->getStream($name);
                    if ($stream !== false) {
                        $contents = stream_get_contents($stream);
                        fclose($stream);
                        if ($contents !== false) {
                            file_put_contents($targetFile, $contents);
                        }
                    }
                }

                if (is_dir($buildTarget)) {
                    File::cleanDirectory($buildTarget);
                } else {
                    mkdir($buildTarget, 0755, true);
                }

                File::copyDirectory($stagingBuild, $buildTarget);

                return true;
            } finally {
                File::deleteDirectory($stagingBuild);
            }
        } finally {
            $zip->close();
        }
    }

    public function isProtectedPath(string $relativePath): bool
    {
        $normalized = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($normalized === '') {
            return true;
        }

        // Protect all .env files except .env.example
        $basename = basename($normalized);
        if (str_starts_with($basename, '.env') && $basename !== '.env.example') {
            return true;
        }

        // Protect SQLite database files anywhere inside database/
        if (str_starts_with($normalized, 'database/') && preg_match('/\.sqlite(-shm|-wal)?$/i', $normalized)) {
            return true;
        }

        foreach ((array) config('updater.protected_paths', []) as $protected) {
            $protected = trim(str_replace('\\', '/', (string) $protected), '/');
            if ($protected === '') {
                continue;
            }
            if ($normalized === $protected || str_starts_with($normalized, $protected.'/')) {
                return true;
            }
        }

        return false;
    }

    protected function persistUpdatedState(array $info): array
    {
        $versionFile = $this->rootPath().DIRECTORY_SEPARATOR.'version.json';
        $fileVersion = null;
        if (is_file($versionFile)) {
            $decoded = json_decode((string) file_get_contents($versionFile), true);
            if (is_array($decoded) && ! empty($decoded['version'])) {
                $fileVersion = ltrim((string) $decoded['version'], 'vV');
            }
        }

        $version = $fileVersion
            ?: ($info['latest_version'] ? ltrim((string) $info['latest_version'], 'vV') : null)
            ?: $this->getCurrentState()['version'];

        $commit = $info['latest_commit'] ?? null;
        $tag = $info['tag_name'] ?? null;
        $now = now()->toDateTimeString();

        Setting::updateOrCreate(['key' => 'app_current_version'], ['value' => $version]);
        if ($commit) {
            Setting::updateOrCreate(['key' => 'app_current_commit'], ['value' => (string) $commit]);
        }
        if ($tag) {
            Setting::updateOrCreate(['key' => 'app_installed_tag'], ['value' => (string) $tag]);
        }
        Setting::updateOrCreate(['key' => 'app_last_updated_at'], ['value' => $now]);

        Cache::forget('app_updater_last_check');

        return [
            'version' => $version,
            'commit' => $commit,
            'short_commit' => $commit ? substr((string) $commit, 0, 7) : null,
            'tag' => $tag,
            'updated_at' => $now,
        ];
    }

    protected function detectLocalGitCommit(): ?string
    {
        $headFile = $this->rootPath().DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR.'HEAD';
        if (! is_file($headFile)) {
            return null;
        }

        $head = trim((string) @file_get_contents($headFile));
        if ($head === '') {
            return null;
        }

        if (str_starts_with($head, 'ref: ')) {
            $ref = substr($head, 5);
            $refFile = $this->rootPath().DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $ref);
            if (is_file($refFile)) {
                $sha = trim((string) @file_get_contents($refFile));

                return $sha !== '' ? $sha : null;
            }

            $packedRefs = $this->rootPath().DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR.'packed-refs';
            if (is_file($packedRefs)) {
                foreach (file($packedRefs, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                    if (str_starts_with($line, '#') || str_starts_with($line, '^')) {
                        continue;
                    }
                    [$sha, $refName] = array_pad(explode(' ', $line, 2), 2, '');
                    if ($refName === $ref && $sha !== '') {
                        return $sha;
                    }
                }
            }

            return null;
        }

        return preg_match('/^[0-9a-f]{40}$/i', $head) ? $head : null;
    }

    protected function shouldManageMaintenanceMode(): bool
    {
        return $this->basePath === null && ! app()->runningUnitTests();
    }

    protected function historyFilePath(): string
    {
        return $this->updaterDirectory().DIRECTORY_SEPARATOR.'history.json';
    }

    protected function appendHistory(array $entry): void
    {
        $history = $this->getHistory();
        array_unshift($history, $entry);
        $history = array_slice($history, 0, self::MAX_HISTORY_ITEMS);

        file_put_contents(
            $this->historyFilePath(),
            json_encode($history, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
    }
}
