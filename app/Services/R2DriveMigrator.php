<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Env;
use PDO;
use PDOException;
use Throwable;

/**
 * Gives every storage drive its area in R2 and, unless asked for folders only, copies the files
 * kept on this server (local folders and database-stored files). Originals are never removed.
 */
final class R2DriveMigrator
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly R2StorageDriver $r2,
        private readonly string $projectRoot
    ) {
    }

    /**
     * @param callable(string, bool): void $log message, is it a problem
     * @return array{copied: int, bytes: int, skipped: int}
     */
    public function run(bool $foldersOnly, bool $dryRun, callable $log): array
    {
        $configured = Env::get('GARWIN_STORAGE_PATH', 'var/private-storage');
        $localRoot = (str_starts_with($configured, '/') ? $configured : $this->projectRoot . '/' . $configured)
            . '/ACSD-73h5ZXp1Q';
        $folderPattern = '/\A[A-Za-z0-9 _-]{1,64}\z/';
        $copied = 0;
        $bytes = 0;
        $skipped = 0;

        foreach ($this->pdo->query('SELECT storage_key FROM storage_drives ORDER BY storage_key')->fetchAll(PDO::FETCH_COLUMN) as $storageKey) {
            $storageKey = (string) $storageKey;
            $files = [];
            $knownFolders = $this->pdo->prepare(
                'SELECT f.folder_name FROM storage_drive_folders f JOIN storage_drives d ON d.id = f.drive_id
                 WHERE d.storage_key = :storage_key'
            );
            $knownFolders->execute(['storage_key' => $storageKey]);
            foreach ($knownFolders->fetchAll(PDO::FETCH_COLUMN) as $folder) {
                $files[(string) $folder] ??= [];
            }
            $drivePath = $localRoot . '/' . $storageKey;
            if (!$foldersOnly && is_dir($drivePath) && !is_link($drivePath)) {
                foreach (scandir($drivePath) ?: [] as $folder) {
                    if ($folder === '.' || $folder === '..' || !is_dir($drivePath . '/' . $folder) || is_link($drivePath . '/' . $folder)) {
                        continue;
                    }
                    if (preg_match($folderPattern, $folder) !== 1) {
                        $log("Skipped folder with unsupported name: {$storageKey}/{$folder}", true);
                        $skipped++;
                        continue;
                    }
                    $files[$folder] ??= [];
                    foreach (scandir($drivePath . '/' . $folder) ?: [] as $file) {
                        $path = $drivePath . '/' . $folder . '/' . $file;
                        if (is_file($path) && !is_link($path)) {
                            $files[$folder][$file] = ['path' => $path];
                        }
                    }
                }
            }

            if (!$foldersOnly) {
                try {
                    $blobs = $this->pdo->prepare('SELECT folder_name, file_name FROM storage_blobs WHERE storage_key = :storage_key');
                    $blobs->execute(['storage_key' => $storageKey]);
                    foreach ($blobs->fetchAll(PDO::FETCH_ASSOC) as $blob) {
                        $files[(string) $blob['folder_name']][(string) $blob['file_name']] = ['blob' => true];
                    }
                } catch (PDOException) {
                    // No database-stored files on this installation.
                }
            }

            $folders = array_values(array_filter(array_keys($files), static fn (string $f): bool => preg_match($folderPattern, $f) === 1));
            $fileCount = array_sum(array_map('count', $files));
            $log("{$storageKey}: " . count($folders) . " folders, {$fileCount} files", false);
            if ($dryRun) {
                continue;
            }

            $this->r2->ensureDrive($storageKey, $folders);
            if ($foldersOnly) {
                continue;
            }
            foreach ($files as $folder => $folderFiles) {
                foreach ($folderFiles as $file => $source) {
                    $temporary = null;
                    try {
                        $path = $source['path'] ?? null;
                        if ($path === null) {
                            $temporary = tempnam(sys_get_temp_dir(), 'r2copy');
                            $stream = fopen($temporary, 'wb');
                            (new DatabaseStorageDriver($this->pdo, $this->projectRoot))
                                ->streamFileForUser($storageKey, (string) $folder, (string) $file, $stream);
                            fclose($stream);
                            $path = $temporary;
                        }
                        $bytes += $this->r2->putLocalFile($storageKey, (string) $folder, (string) $file, $path, true);
                        $copied++;
                    } catch (Throwable $exception) {
                        $log("Could not copy {$storageKey}/{$folder}/{$file}: {$exception->getMessage()}", true);
                        $skipped++;
                    } finally {
                        if ($temporary !== null && is_file($temporary)) {
                            unlink($temporary);
                        }
                    }
                }
            }
        }

        return ['copied' => $copied, 'bytes' => $bytes, 'skipped' => $skipped];
    }

    /** Sets every user's "space used" back to the starting amount. */
    public function resetUsage(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->pdo->prepare('UPDATE storage_drives SET used_bytes = CASE WHEN drive_number = 1 THEN :system ELSE 0 END, updated_at = :now')
            ->execute(['system' => StorageProvisioner::SYSTEM_FILES_BYTES, 'now' => $now]);
        $this->pdo->prepare('UPDATE storage_accounts SET used_bytes = :system, updated_at = :now')
            ->execute(['system' => StorageProvisioner::SYSTEM_FILES_BYTES, 'now' => $now]);
    }
}
