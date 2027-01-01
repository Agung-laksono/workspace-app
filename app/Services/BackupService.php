<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use ZipArchive;

class BackupService
{
    public const FORMAT_VERSION = 1;

    /**
     * Ordered list of application tables (parents before children).
     */
    public const BACKUP_TABLES = [
        'permissions',
        'roles',
        'role_has_permissions',
        'users',
        'model_has_permissions',
        'model_has_roles',
        'passkeys',
        'settings',
        'workspaces',
        'user_workspace',
        'workspace_columns',
        'task_labels',
        'task_platforms',
        'tasks',
        'task_label',
        'task_assignee',
        'task_subtasks',
        'checklist_templates',
        'task_comments',
        'task_attachments',
        'task_urls',
        'task_activities',
        'task_time_logs',
        'task_links',
        'task_user_reads',
        'objectives',
        'key_results',
        'key_result_task',
        'kpis',
        'kpi_logs',
        'notifications',
    ];

    public function backupDirectory(): string
    {
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $dir;
    }

    public function listBackups(): array
    {
        $dir = $this->backupDirectory();
        $files = glob($dir.'/backup-*.zip') ?: [];

        $items = [];
        foreach ($files as $path) {
            if (! is_file($path)) {
                continue;
            }
            $name = basename($path);
            if (! $this->isValidFilename($name)) {
                continue;
            }
            $mtime = filemtime($path) ?: time();
            $items[] = [
                'name' => $name,
                'size' => filesize($path) ?: 0,
                'created_at' => date('Y-m-d H:i:s', $mtime),
                'timestamp' => $mtime,
            ];
        }

        usort($items, fn (array $a, array $b) => $b['timestamp'] <=> $a['timestamp']);

        return $items;
    }

    public function isValidFilename(string $filename): bool
    {
        return (bool) preg_match('/^[a-zA-Z0-9_-]+\.zip$/', $filename);
    }

    public function resolveBackupPath(string $filename): ?string
    {
        if (! $this->isValidFilename($filename)) {
            return null;
        }

        $dir = realpath($this->backupDirectory());
        if (! $dir) {
            return null;
        }

        $candidate = realpath($dir.DIRECTORY_SEPARATOR.$filename);
        if (! $candidate || ! is_file($candidate)) {
            return null;
        }

        if (! str_starts_with($candidate, $dir.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $candidate;
    }

    public function deleteBackup(string $filename): bool
    {
        $path = $this->resolveBackupPath($filename);
        if (! $path) {
            return false;
        }

        return @unlink($path);
    }

    public function getStats(): array
    {
        $tableCount = 0;
        $recordCount = 0;
        foreach (self::BACKUP_TABLES as $table) {
            if (Schema::hasTable($table)) {
                $tableCount++;
                $recordCount += DB::table($table)->count();
            }
        }

        $mediaCount = 0;
        $publicDir = storage_path('app/public');
        if (is_dir($publicDir)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($publicDir, RecursiveDirectoryIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $mediaCount++;
                }
            }
        }

        return [
            'driver' => DB::getDriverName(),
            'tables' => $tableCount,
            'records' => $recordCount,
            'media_files' => $mediaCount,
        ];
    }

    public function createBackup(): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak tersedia.');
        }

        $dir = $this->backupDirectory();
        $filename = 'backup-'.now()->format('Y-m-d-His').'-'.substr(bin2hex(random_bytes(3)), 0, 6).'.zip';
        $zipPath = $dir.DIRECTORY_SEPARATOR.$filename;

        $tablesPayload = [];
        foreach (self::BACKUP_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $rows = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
            $tablesPayload[$table] = $rows;
        }

        $metadata = [
            'format_version' => self::FORMAT_VERSION,
            'created_at' => now()->toIso8601String(),
            'app_name' => config('app.name'),
            'db_driver' => DB::getDriverName(),
            'tables' => $tablesPayload,
        ];

        $json = json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Gagal mengkodekan data backup ke JSON.');
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip backup ZIP.');
        }

        $zip->addFromString('database.json', $json);

        $mediaCount = 0;
        $publicDir = storage_path('app/public');
        if (is_dir($publicDir)) {
            $baseLen = strlen(rtrim($publicDir, DIRECTORY_SEPARATOR)) + 1;
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($publicDir, RecursiveDirectoryIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }
                $relPath = str_replace('\\', '/', substr($file->getPathname(), $baseLen));
                $zip->addFile($file->getPathname(), 'storage/'.$relPath);
                $mediaCount++;
            }
        }

        $zip->close();

        return [
            'name' => $filename,
            'path' => $zipPath,
            'size' => filesize($zipPath) ?: 0,
            'media_files' => $mediaCount,
            'tables' => count($tablesPayload),
        ];
    }

    public function restoreFromZip(string $zipPath): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak tersedia.');
        }

        if (! is_file($zipPath)) {
            throw new RuntimeException('File backup tidak ditemukan.');
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('File ZIP tidak valid atau rusak.');
        }

        try {
            $rawJson = $zip->getFromName('database.json');
            if ($rawJson === false) {
                throw new RuntimeException('Arsip backup tidak memiliki database.json.');
            }

            $payload = json_decode($rawJson, true);
            if (! is_array($payload) || empty($payload['tables']) || ! is_array($payload['tables'])) {
                throw new RuntimeException('Format database.json tidak valid.');
            }

            $mediaEntries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (! is_string($entryName) || $entryName === '' || str_ends_with($entryName, '/')) {
                    continue;
                }
                if ($entryName === 'database.json') {
                    continue;
                }
                $normalized = str_replace('\\', '/', $entryName);
                if (
                    str_contains($normalized, '..')
                    || str_contains($normalized, "\0")
                    || str_starts_with($normalized, '/')
                    || ! str_starts_with($normalized, 'storage/')
                ) {
                    throw new RuntimeException("Entri ZIP tidak aman ditolak: {$entryName}");
                }
                $relMediaPath = substr($normalized, strlen('storage/'));
                if ($relMediaPath !== '') {
                    $mediaEntries[] = [$i, $relMediaPath];
                }
            }

            $restoredTables = 0;
            $restoredRows = 0;

            Schema::disableForeignKeyConstraints();
            try {
                DB::transaction(function () use ($payload, &$restoredTables, &$restoredRows) {
                    // Delete existing records in reverse dependency order
                    foreach (array_reverse(self::BACKUP_TABLES) as $table) {
                        if (Schema::hasTable($table)) {
                            DB::table($table)->delete();
                        }
                    }

                    // Restore records in topological order
                    foreach (self::BACKUP_TABLES as $table) {
                        if (! Schema::hasTable($table) || ! isset($payload['tables'][$table]) || ! is_array($payload['tables'][$table])) {
                            continue;
                        }

                        $rows = $payload['tables'][$table];
                        if (empty($rows)) {
                            $restoredTables++;
                            continue;
                        }

                        $validColumns = array_flip(Schema::getColumnListing($table));
                        $filteredRows = [];
                        $maxId = 0;

                        foreach ($rows as $row) {
                            if (! is_array($row)) {
                                continue;
                            }
                            $filtered = array_intersect_key($row, $validColumns);
                            if (isset($filtered['id']) && is_numeric($filtered['id'])) {
                                $maxId = max($maxId, (int) $filtered['id']);
                            }
                            $filteredRows[] = $filtered;
                        }

                        foreach (array_chunk($filteredRows, 50) as $chunk) {
                            DB::table($table)->insert($chunk);
                        }

                        if ($maxId > 0 && DB::getDriverName() === 'sqlite' && Schema::hasTable('sqlite_sequence')) {
                            $seqExists = DB::table('sqlite_sequence')->where('name', $table)->exists();
                            if ($seqExists) {
                                DB::table('sqlite_sequence')->where('name', $table)->update(['seq' => $maxId]);
                            } else {
                                DB::table('sqlite_sequence')->insert(['name' => $table, 'seq' => $maxId]);
                            }
                        }

                        $restoredTables++;
                        $restoredRows += count($filteredRows);
                    }
                });
            } finally {
                Schema::enableForeignKeyConstraints();
            }

            // Restore storage/app/public media safely
            $publicDir = storage_path('app/public');
            if (! is_dir($publicDir)) {
                mkdir($publicDir, 0755, true);
            }
            $realPublicDir = realpath($publicDir);

            // Clean old public storage contents before extracting backup snapshot
            if ($realPublicDir && is_dir($realPublicDir)) {
                File::cleanDirectory($realPublicDir);
            }

            $restoredMedia = 0;
            foreach ($mediaEntries as [$index, $relMediaPath]) {
                $targetPath = $realPublicDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relMediaPath);
                $targetDir = dirname($targetPath);
                if (! is_dir($targetDir)) {
                    mkdir($targetDir, 0755, true);
                }
                $realTargetDir = realpath($targetDir);
                if (! $realTargetDir || ! str_starts_with($realTargetDir, $realPublicDir)) {
                    continue;
                }
                $stream = $zip->getStream($zip->getNameIndex($index));
                if ($stream !== false) {
                    $contents = stream_get_contents($stream);
                    fclose($stream);
                    if ($contents !== false) {
                        file_put_contents($targetPath, $contents);
                        $restoredMedia++;
                    }
                }
            }

            Cache::flush();
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return [
                'tables' => $restoredTables,
                'rows' => $restoredRows,
                'media_files' => $restoredMedia,
            ];
        } finally {
            $zip->close();
        }
    }
}
