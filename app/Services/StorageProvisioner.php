<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Env;
use PDO;
use RuntimeException;

final class StorageProvisioner
{
    public const SYSTEM_FILES_BYTES = 161061274;

    public const DEFAULT_FOLDERS = ['System', 'Documents', 'Media', 'Apps', 'Widgets', 'Themes'];

    private readonly StorageDriver $driver;

    public function __construct(string $projectRoot, ?PDO $pdo = null)
    {
        $driver = self::activeDriver($pdo);
        $this->driver = match ($driver) {
            'local' => new LocalStorageDriver($projectRoot),
            'webdav' => new WebDavStorageDriver(),
            'r2' => new R2StorageDriver($pdo),
            'database' => new DatabaseStorageDriver(
                $pdo ?? (function_exists('app_db')
                    ? app_db()
                    : throw new RuntimeException('Database storage requires a PDO connection.')),
                $projectRoot
            ),
            default => throw new RuntimeException('Unsupported APP_STORAGE_DRIVER. Use local, webdav, database, or r2.'),
        };
    }

    /** The Admin page's R2 switch overrides APP_STORAGE_DRIVER. */
    public static function activeDriver(?PDO $pdo): string
    {
        if ($pdo !== null) {
            try {
                $statement = $pdo->query("SELECT value_text FROM platform_settings WHERE setting_key = 'storage_driver'");
                if ($statement !== false && $statement->fetchColumn() === 'r2') {
                    return 'r2';
                }
            } catch (\PDOException) {
                // The settings table has not been created yet.
            }
        }

        return strtolower(trim((string) Env::get('APP_STORAGE_DRIVER', 'local')));
    }

    public function createForUser(string $publicUserId): string
    {
        return $this->driver->createForUser($publicUserId);
    }

    public function createForDrive(string $publicUserId, int $driveNumber): string
    {
        return $this->driver->createForDrive($publicUserId, $driveNumber);
    }

    public function removeForUser(string $directoryName): void
    {
        $this->driver->removeForUser($directoryName);
    }

    /** @return list<array{name: string, type: string, size: int, modified_at: int}> */
    public function listContents(string $directoryName, string $folderName): array
    {
        return $this->driver->listContents($directoryName, $folderName);
    }

    public function createFolderForUser(string $directoryName, string $folderName): void
    {
        $this->driver->createFolderForUser($directoryName, $folderName);
    }

    public function removeEmptyFolderForUser(string $directoryName, string $folderName): void
    {
        $this->driver->removeEmptyFolderForUser($directoryName, $folderName);
    }

    public function storeUploadedFile(
        string $directoryName,
        string $folderName,
        string $temporaryPath,
        string $fileName
    ): int {
        return $this->driver->storeUploadedFile($directoryName, $folderName, $temporaryPath, $fileName);
    }

    public function writeFileForUser(string $directoryName, string $folderName, string $fileName, string $contents): int
    {
        return $this->driver->writeFileForUser($directoryName, $folderName, $fileName, $contents);
    }

    public function filePathForUser(string $directoryName, string $folderName, string $fileName): string
    {
        if (!$this->driver instanceof LocalStorageDriver) {
            throw new RuntimeException('Files in remote storage have no local filesystem path.');
        }

        return $this->driver->filePathForUser($directoryName, $folderName, $fileName);
    }

    /**
     * Size and modified time of one file, for any storage driver. Returns null when the file is missing.
     *
     * @return array{size: int, modified_at: int}|null
     */
    public function fileDetailsForUser(string $directoryName, string $folderName, string $fileName): ?array
    {
        if ($this->driver instanceof LocalStorageDriver) {
            $path = $this->driver->filePathForUser($directoryName, $folderName, $fileName);
            if (!is_file($path)) {
                return null;
            }

            return ['size' => (int) filesize($path), 'modified_at' => (int) filemtime($path)];
        }

        foreach ($this->driver->listContents($directoryName, $folderName) as $entry) {
            if ($entry['type'] === 'file' && $entry['name'] === $fileName) {
                return ['size' => $entry['size'], 'modified_at' => $entry['modified_at']];
            }
        }

        return null;
    }

    public function driver(): StorageDriver
    {
        return $this->driver;
    }

    public function fileSizeForUser(string $directoryName, string $folderName, string $fileName): int
    {
        return $this->driver->fileSizeForUser($directoryName, $folderName, $fileName);
    }

    /** @param resource $destination */
    public function streamFileForUser(
        string $directoryName,
        string $folderName,
        string $fileName,
        $destination
    ): void {
        $this->driver->streamFileForUser($directoryName, $folderName, $fileName, $destination);
    }

    public function deleteFileForUser(string $directoryName, string $folderName, string $fileName): int
    {
        return $this->driver->deleteFileForUser($directoryName, $folderName, $fileName);
    }

    /** @return array{ready: bool, detail: string, fix: string} */
    public function readiness(PDO $pdo): array
    {
        return $this->driver->readiness($pdo);
    }
}
