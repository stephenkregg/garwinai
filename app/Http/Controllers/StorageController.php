<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\StorageProvisioner;
use App\Services\StorageItemNotFound;
use App\Support\Csrf;
use PDO;
use PDOException;
use RuntimeException;

final class StorageController
{
    private const MAX_UPLOAD_BYTES = 104857600;

    private const DEFAULT_FOLDERS = StorageProvisioner::DEFAULT_FOLDERS;

    public function index(): void
    {
        $user = current_user();
        if ($user === null) {
            redirect('/login');
        }
        if ($user['is_admin']) {
            redirect('/admin');
        }

        $pdo = app_db();
        $storage = $this->storageProvisioner($pdo);
        $driveService = new \App\Services\StorageDriveService($pdo, $storage);
        $drives = $driveService->drivesForUser((int) $user['id']);
        if ($drives === []) {
            throw new RuntimeException('No storage drives are configured for this account.');
        }
        $driveInput = $_GET['drive_id'] ?? '';
        $driveId = is_string($driveInput) ? filter_var($driveInput, FILTER_VALIDATE_INT) : false;
        if ($driveId === false || $driveId === null || $driveId < 1) {
            $activeHostId = (new \App\Services\TeamService($pdo))->activeTeamHostIdForUser((int) $user['id']);
            $defaultOwnerId = $activeHostId ?? (int) $user['id'];
            $ownerDrives = array_values(array_filter(
                $drives,
                static fn (array $candidate): bool => (int) $candidate['owner_user_id'] === $defaultOwnerId
            ));
            $driveId = (int) ($ownerDrives[0]['id'] ?? $drives[0]['id']);
        }
        try {
            $drive = $driveService->driveForUser((int) $user['id'], (int) $driveId);
        } catch (\InvalidArgumentException) {
            redirect('/storage');
        }
        $folders = $driveService->folders((int) $drive['id']);
        $folderInput = $_GET['folder'] ?? '';
        $selectedFolder = is_string($folderInput) ? trim($folderInput) : '';
        $contents = [];
        $folderIsEmpty = false;
        if ($selectedFolder !== '') {
            if (!in_array($selectedFolder, $folders, true)) {
                redirect('/storage?drive_id=' . (int) $drive['id']);
            }
            $contents = $storage->listContents((string) $drive['storage_key'], $selectedFolder);
            $folderIsEmpty = $contents === [];
            $queryInput = $_GET['q'] ?? '';
            $query = is_string($queryInput) ? trim($queryInput) : '';
            if ($query !== '') {
                $contents = array_values(array_filter(
                    $contents,
                    static fn (array $entry): bool => mb_stripos($entry['name'], $query) !== false
                ));
            }
        }

        $preferencesStatement = $pdo->prepare('SELECT preferences_json FROM user_preferences WHERE user_id = :user_id');
        $preferencesStatement->execute(['user_id' => $user['id']]);
        $preferences = json_decode((string) $preferencesStatement->fetchColumn(), true);

        $account = [
            'quota_bytes' => (int) $drive['quota_bytes'],
            'used_bytes' => (int) $drive['used_bytes'],
        ];
        $storagePercent = min(100, (int) round($account['used_bytes'] / max(1, $account['quota_bytes']) * 100));
        $isDriveOwner = (int) $drive['owner_user_id'] === (int) $user['id'];
        $canWriteDrive = $driveService->canWriteDrive($drive);
        $canManageDrive = $driveService->canManageDrive((int) $user['id'], $drive);
        $teamAccess = $canManageDrive
            ? $driveService->teamAccessForDrive((int) $user['id'], (int) $drive['id'])
            : [];
        $canSplitDrives = $isDriveOwner
            && (new \App\Services\TeamService($pdo))->isPaidHost((int) $drive['owner_user_id']);
        render('storage/index', [
            'title' => 'Storage',
            'user' => $user,
            'drives' => $drives,
            'drive' => $drive,
            'folders' => $folders,
            'selectedFolder' => $selectedFolder,
            'contents' => $contents,
            'account' => $account,
            'storagePercent' => $storagePercent,
            'driveLabel' => (string) $drive['drive_identifier'],
            'storageView' => is_array($preferences) ? ($preferences['storage_view'] ?? 'grid') : 'grid',
            'searchQuery' => is_string($_GET['q'] ?? null) ? (string) $_GET['q'] : '',
            'flashMessage' => take_flash_message(),
            'folderIsEmpty' => $folderIsEmpty,
            'canSplitDrives' => $canSplitDrives,
            'canWriteDrive' => $canWriteDrive,
            'canManageDrive' => $canManageDrive,
            'isDriveOwner' => $isDriveOwner,
            'teamAccess' => $teamAccess,
        ]);
    }

    public function share(): void
    {
        $this->requireWorkspaceUser();
        set_flash_message('error', 'File sharing permissions are managed through your team drive.');
        redirect('/storage');
    }

    public function renameDrive(): void
    {
        $user = $this->requireWorkspaceUser();
        if (!$this->validateCsrf()) {
            return;
        }
        $driveId = $this->postedDriveId();
        $title = $_POST['title'] ?? '';
        if (!is_string($title)) {
            set_flash_message('error', 'Enter a valid drive title.');
            redirect('/storage');
        }
        try {
            $pdo = app_db();
            $service = new \App\Services\StorageDriveService($pdo, $this->storageProvisioner($pdo));
            $service->renameDrive((int) $user['id'], $driveId, $title);
        } catch (\InvalidArgumentException $exception) {
            set_flash_message('error', $exception->getMessage());
            redirect('/storage?drive_id=' . $driveId);
        }
        set_flash_message('success', 'Drive title updated.');
        redirect('/storage?drive_id=' . $driveId);
    }

    public function createDrive(): void
    {
        $user = $this->requireWorkspaceUser();
        if (!$this->validateCsrf()) {
            return;
        }
        $sourceDriveId = $this->postedDriveId();
        $sizeInput = $_POST['size_gb'] ?? '';
        $sizeGigabytes = is_string($sizeInput) ? filter_var($sizeInput, FILTER_VALIDATE_INT) : false;
        if ($sizeGigabytes === false || $sizeGigabytes === null) {
            set_flash_message('error', 'Enter a whole-number drive allocation in GB.');
            redirect('/storage?drive_id=' . $sourceDriveId);
        }
        $pdo = app_db();
        $storage = $this->storageProvisioner($pdo);
        try {
            $driveId = (new \App\Services\StorageDriveService($pdo, $storage))
                ->createDrive((int) $user['id'], $sourceDriveId, (int) $sizeGigabytes);
        } catch (\InvalidArgumentException $exception) {
            set_flash_message('error', $exception->getMessage());
            redirect('/storage?drive_id=' . $sourceDriveId);
        }
        set_flash_message('success', 'Drive created.');
        redirect('/storage?drive_id=' . $driveId);
    }

    public function updateDriveAccess(): void
    {
        $user = $this->requireWorkspaceUser();
        if (!$this->validateCsrf()) {
            return;
        }

        $driveId = $this->postedDriveId();
        $memberIdInput = $_POST['member_id'] ?? '';
        $memberId = is_string($memberIdInput) ? filter_var($memberIdInput, FILTER_VALIDATE_INT) : false;
        $permissionInput = $_POST['permission'] ?? '';
        if ($memberId === false || $memberId === null || $memberId < 1 || !is_string($permissionInput)) {
            set_flash_message('error', 'Choose a valid team member and drive permission.');
            redirect('/storage?drive_id=' . $driveId);
        }

        $permission = match ($permissionInput) {
            'read', 'write' => $permissionInput,
            'none' => null,
            default => false,
        };
        if ($permission === false) {
            set_flash_message('error', 'Choose read-only, edit, or no access.');
            redirect('/storage?drive_id=' . $driveId);
        }

        try {
            $pdo = app_db();
            (new \App\Services\StorageDriveService($pdo, $this->storageProvisioner($pdo)))
                ->setDriveAccess((int) $user['id'], $driveId, (int) $memberId, $permission);
        } catch (\InvalidArgumentException $exception) {
            set_flash_message('error', $exception->getMessage());
            redirect('/storage?drive_id=' . $driveId);
        }

        set_flash_message('success', 'Drive access updated.');
        redirect('/storage?drive_id=' . $driveId);
    }

    public function createFolder(): void
    {
        $user = $this->requireWorkspaceUser();
        if (!$this->validateCsrf()) {
            return;
        }
        $nameInput = $_POST['name'] ?? '';
        if (!is_string($nameInput)) {
            set_flash_message('error', 'Enter a valid folder name.');
            redirect('/storage');
        }
        $name = trim($nameInput);
        $pdo = app_db();
        $driveId = $this->postedDriveId();
        $storage = $this->storageProvisioner($pdo);
        $driveService = new \App\Services\StorageDriveService($pdo, $storage);
        try {
            $drive = $driveService->driveForUser((int) $user['id'], $driveId);
        } catch (\InvalidArgumentException) {
            set_flash_message('error', 'Choose a valid drive.');
            redirect('/storage');
        }
        if (!$driveService->canWriteDrive($drive)) {
            set_flash_message('error', 'You have read-only access to this drive.');
            redirect('/storage?drive_id=' . (int) $drive['id']);
        }
        $existing = $pdo->prepare(
            'SELECT 1 FROM storage_drive_folders WHERE drive_id = :drive_id AND folder_name = :folder_name'
        );
        $existing->execute(['drive_id' => $drive['id'], 'folder_name' => $name]);
        if ($existing->fetchColumn() !== false) {
            set_flash_message('error', 'A folder with that name already exists.');
            redirect('/storage?drive_id=' . (int) $drive['id']);
        }

        $created = false;
        try {
            $pdo->beginTransaction();
            $storage->createFolderForUser((string) $drive['storage_key'], $name);
            $created = true;
            $pdo->prepare(
                'INSERT INTO storage_drive_folders (drive_id, folder_name, created_at)
                 VALUES (:drive_id, :folder_name, :created_at)'
            )->execute([
                'drive_id' => $drive['id'],
                'folder_name' => $name,
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $pdo->commit();
        } catch (RuntimeException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($created) {
                $storage->removeEmptyFolderForUser((string) $drive['storage_key'], $name);
            }
            set_flash_message('error', $exception->getMessage());
            redirect('/storage?drive_id=' . (int) $drive['id']);
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($created) {
                $storage->removeEmptyFolderForUser((string) $drive['storage_key'], $name);
            }
            if (str_contains($exception->getMessage(), 'UNIQUE') || str_contains($exception->getMessage(), 'Duplicate')) {
                set_flash_message('error', 'A folder with that name already exists.');
                redirect('/storage?drive_id=' . (int) $drive['id']);
            }
            throw $exception;
        }

        set_flash_message('success', 'Folder created.');
        redirect('/storage?drive_id=' . (int) $drive['id']);
    }

    public function deleteFolder(): void
    {
        $user = $this->requireWorkspaceUser();
        if (!$this->validateCsrf()) {
            return;
        }
        $nameInput = $_POST['name'] ?? '';
        if (!is_string($nameInput)) {
            set_flash_message('error', 'Choose a valid folder.');
            redirect('/storage');
        }
        $name = trim($nameInput);
        if (in_array($name, self::DEFAULT_FOLDERS, true)) {
            set_flash_message('error', 'Default workspace folders cannot be deleted.');
            redirect('/storage?folder=' . rawurlencode($name) . '&drive_id=' . $this->postedDriveId());
        }
        $pdo = app_db();
        $driveId = $this->postedDriveId();
        $storage = $this->storageProvisioner($pdo);
        $driveService = new \App\Services\StorageDriveService($pdo, $storage);
        try {
            $drive = $driveService->driveForUser((int) $user['id'], $driveId);
        } catch (\InvalidArgumentException) {
            set_flash_message('error', 'Choose a valid drive.');
            redirect('/storage');
        }
        if (!$driveService->canWriteDrive($drive)) {
            set_flash_message('error', 'You have read-only access to this drive.');
            redirect('/storage?drive_id=' . (int) $drive['id']);
        }
        $folder = $pdo->prepare(
            'SELECT 1 FROM storage_drive_folders WHERE drive_id = :drive_id AND folder_name = :folder_name'
        );
        $folder->execute(['drive_id' => $drive['id'], 'folder_name' => $name]);
        if ($folder->fetchColumn() === false) {
            set_flash_message('error', 'Folder not found.');
            redirect('/storage?drive_id=' . (int) $drive['id']);
        }

        try {
            $storage->removeEmptyFolderForUser((string) $drive['storage_key'], $name);
            $pdo->prepare('DELETE FROM storage_drive_folders WHERE drive_id = :drive_id AND folder_name = :folder_name')
                ->execute(['drive_id' => $drive['id'], 'folder_name' => $name]);
        } catch (RuntimeException $exception) {
            set_flash_message('error', $exception->getMessage());
            redirect('/storage?folder=' . rawurlencode($name) . '&drive_id=' . (int) $drive['id']);
        }

        set_flash_message('success', 'Empty folder deleted.');
        redirect('/storage?drive_id=' . (int) $drive['id']);
    }

    public function upload(): void
    {
        $user = $this->requireWorkspaceUser();
        if (!$this->validateCsrf()) {
            return;
        }
        $folderInput = $_POST['folder'] ?? '';
        $upload = $_FILES['upload'] ?? null;
        if (!is_string($folderInput) || !is_array($upload)
            || !isset($upload['name'], $upload['tmp_name'], $upload['error'], $upload['size'])
            || !is_string($upload['name']) || !is_string($upload['tmp_name'])
            || !is_int($upload['error']) || !is_int($upload['size'])) {
            set_flash_message('error', 'Choose a file and destination folder.');
            redirect('/storage');
        }
        $folderName = trim($folderInput);
        $pdo = app_db();
        $driveId = $this->postedDriveId();
        $storage = $this->storageProvisioner($pdo);
        $driveService = new \App\Services\StorageDriveService($pdo, $storage);
        try {
            $drive = $driveService->driveForUser((int) $user['id'], $driveId);
        } catch (\InvalidArgumentException) {
            set_flash_message('error', 'Choose a valid drive.');
            redirect('/storage');
        }
        if (!$driveService->canWriteDrive($drive)) {
            set_flash_message('error', 'You have read-only access to this drive.');
            redirect('/storage?drive_id=' . (int) $drive['id']);
        }
        if (!in_array($folderName, $driveService->folders((int) $drive['id']), true)) {
            set_flash_message('error', 'Choose a valid storage folder.');
            redirect('/storage?drive_id=' . (int) $drive['id']);
        }
        if ($upload['error'] !== UPLOAD_ERR_OK) {
            set_flash_message('error', $this->uploadError($upload['error']));
            redirect('/storage?folder=' . rawurlencode($folderName) . '&drive_id=' . (int) $drive['id']);
        }
        if ($upload['size'] < 0 || $upload['size'] > self::MAX_UPLOAD_BYTES) {
            set_flash_message('error', 'Files must be 100 MB or smaller.');
            redirect('/storage?folder=' . rawurlencode($folderName) . '&drive_id=' . (int) $drive['id']);
        }
        if (!is_uploaded_file($upload['tmp_name'])) {
            set_flash_message('error', 'The uploaded file could not be verified.');
            redirect('/storage?folder=' . rawurlencode($folderName) . '&drive_id=' . (int) $drive['id']);
        }

        $ownerUserId = (int) $drive['owner_user_id'];
        $size = filesize($upload['tmp_name']);
        if ($size === false || $size !== $upload['size']) {
            set_flash_message('error', 'The uploaded file could not be verified.');
            redirect('/storage?folder=' . rawurlencode($folderName) . '&drive_id=' . (int) $drive['id']);
        }
        if ($size > 0) {
            if (!$this->reserveDriveQuota($pdo, (int) $drive['id'], $ownerUserId, $size)) {
                set_flash_message('error', 'This file exceeds the drive or plan storage quota.');
                redirect('/storage?folder=' . rawurlencode($folderName) . '&drive_id=' . (int) $drive['id']);
            }
        }

        try {
            $storedSize = $storage->storeUploadedFile(
                (string) $drive['storage_key'],
                $folderName,
                $upload['tmp_name'],
                $upload['name']
            );
            if ($storedSize !== $size) {
                $storage->deleteFileForUser(
                    (string) $drive['storage_key'],
                    $folderName,
                    $upload['name']
                );
                throw new RuntimeException('The uploaded file size changed while being stored.');
            }
        } catch (RuntimeException $exception) {
            if ($size > 0) {
                $this->releaseDriveQuota($pdo, (int) $drive['id'], $ownerUserId, $size);
            }
            set_flash_message('error', $exception->getMessage());
            redirect('/storage?folder=' . rawurlencode($folderName) . '&drive_id=' . (int) $drive['id']);
        } catch (\Throwable $exception) {
            if ($size > 0) {
                $this->releaseDriveQuota($pdo, (int) $drive['id'], $ownerUserId, $size);
            }
            throw $exception;
        }

        set_flash_message('success', 'File uploaded.');
        redirect('/storage?folder=' . rawurlencode($folderName) . '&drive_id=' . (int) $drive['id']);
    }

    public function download(): void
    {
        $user = $this->requireWorkspaceUser();
        $folderInput = $_GET['folder'] ?? '';
        $fileInput = $_GET['file'] ?? '';
        $driveInput = $_GET['drive_id'] ?? '';
        $driveId = is_string($driveInput) ? filter_var($driveInput, FILTER_VALIDATE_INT) : false;
        if (!is_string($folderInput) || !is_string($fileInput) || $driveId === false || $driveId === null || $driveId < 1) {
            http_response_code(404);
            echo 'File not found.';
            return;
        }
        $pdo = app_db();
        $storage = $this->storageProvisioner($pdo);
        $driveService = new \App\Services\StorageDriveService($pdo, $storage);
        try {
            $drive = $driveService->driveForUser((int) $user['id'], (int) $driveId);
        } catch (\InvalidArgumentException) {
            http_response_code(404);
            echo 'File not found.';
            return;
        }
        if (!in_array($folderInput, $driveService->folders((int) $drive['id']), true)) {
            http_response_code(404);
            echo 'File not found.';
            return;
        }
        $temporaryDownload = fopen('php://temp', 'w+b');
        if ($temporaryDownload === false) {
            throw new RuntimeException('Unable to prepare the storage file for download.');
        }
        try {
            $size = $storage->fileSizeForUser(
                (string) $drive['storage_key'],
                $folderInput,
                $fileInput
            );
            $storage->streamFileForUser(
                (string) $drive['storage_key'],
                $folderInput,
                $fileInput,
                $temporaryDownload
            );
        } catch (StorageItemNotFound) {
            fclose($temporaryDownload);
            http_response_code(404);
            echo 'File not found.';
            return;
        }
        if (!rewind($temporaryDownload)) {
            fclose($temporaryDownload);
            throw new RuntimeException('Unable to prepare the storage file for download.');
        }
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename*=UTF-8\'\'' . rawurlencode($fileInput));
        header('Content-Length: ' . $size);
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        fpassthru($temporaryDownload);
        fclose($temporaryDownload);
    }

    public function deleteFile(): void
    {
        $user = $this->requireWorkspaceUser();
        if (!$this->validateCsrf()) {
            return;
        }
        $folderInput = $_POST['folder'] ?? '';
        $fileInput = $_POST['file'] ?? '';
        if (!is_string($folderInput) || !is_string($fileInput)) {
            set_flash_message('error', 'Choose a valid storage file.');
            redirect('/storage');
        }
        $pdo = app_db();
        $driveId = $this->postedDriveId();
        $storage = $this->storageProvisioner($pdo);
        $driveService = new \App\Services\StorageDriveService($pdo, $storage);
        try {
            $drive = $driveService->driveForUser((int) $user['id'], $driveId);
        } catch (\InvalidArgumentException) {
            set_flash_message('error', 'Choose a valid drive.');
            redirect('/storage');
        }
        if (!$driveService->canWriteDrive($drive)) {
            set_flash_message('error', 'You have read-only access to this drive.');
            redirect('/storage?drive_id=' . (int) $drive['id']);
        }
        if (!in_array($folderInput, $driveService->folders((int) $drive['id']), true)) {
            set_flash_message('error', 'Choose a valid storage file.');
            redirect('/storage?drive_id=' . (int) $drive['id']);
        }
        $ownerUserId = (int) $drive['owner_user_id'];
        try {
            $size = $storage->fileSizeForUser((string) $drive['storage_key'], $folderInput, $fileInput);
            if ($size > 0) {
                $this->releaseDriveQuota($pdo, (int) $drive['id'], $ownerUserId, $size);
            }
            try {
                $storage->deleteFileForUser((string) $drive['storage_key'], $folderInput, $fileInput);
            } catch (RuntimeException $exception) {
                if ($size > 0) {
                    $this->addDriveQuota($pdo, (int) $drive['id'], $ownerUserId, $size);
                }
                throw $exception;
            }
        } catch (RuntimeException $exception) {
            set_flash_message('error', $exception->getMessage());
            redirect('/storage?folder=' . rawurlencode($folderInput) . '&drive_id=' . (int) $drive['id']);
        }

        set_flash_message('success', 'File deleted.');
        redirect('/storage?folder=' . rawurlencode($folderInput) . '&drive_id=' . (int) $drive['id']);
    }

    private function ensureSharedDriveTables(PDO $pdo): void
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $statements = match ($driver) {
            'sqlite' => [
                'CREATE TABLE IF NOT EXISTS shared_drive_members (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    user_id INTEGER NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
                    team_name TEXT NOT NULL DEFAULT "team-drive",
                    created_at TEXT NOT NULL
                )',
                'CREATE TABLE IF NOT EXISTS storage_file_permissions (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                    folder_name TEXT NOT NULL,
                    file_name TEXT NOT NULL,
                    visibility TEXT NOT NULL DEFAULT "team",
                    allowed_users_json TEXT NOT NULL DEFAULT "[]",
                    is_locked INTEGER NOT NULL DEFAULT 0,
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL,
                    UNIQUE (user_id, folder_name, file_name)
                )',
            ],
            'mysql' => [
                'CREATE TABLE IF NOT EXISTS shared_drive_members (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    user_id BIGINT UNSIGNED NOT NULL UNIQUE,
                    team_name VARCHAR(64) NOT NULL DEFAULT "team-drive",
                    created_at DATETIME NOT NULL,
                    CONSTRAINT shared_drive_members_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
                'CREATE TABLE IF NOT EXISTS storage_file_permissions (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    user_id BIGINT UNSIGNED NOT NULL,
                    folder_name VARCHAR(128) NOT NULL,
                    file_name VARCHAR(255) NOT NULL,
                    visibility VARCHAR(16) NOT NULL DEFAULT "team",
                    allowed_users_json JSON NOT NULL,
                    is_locked TINYINT(1) NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL,
                    UNIQUE KEY storage_file_perm_unique (user_id, folder_name, file_name),
                    CONSTRAINT storage_file_perm_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            ],
            'pgsql' => [
                'CREATE TABLE IF NOT EXISTS shared_drive_members (
                    id BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
                    user_id BIGINT NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
                    team_name VARCHAR(64) NOT NULL DEFAULT "team-drive",
                    created_at TIMESTAMP NOT NULL
                )',
                'CREATE TABLE IF NOT EXISTS storage_file_permissions (
                    id BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
                    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                    folder_name VARCHAR(128) NOT NULL,
                    file_name VARCHAR(255) NOT NULL,
                    visibility VARCHAR(16) NOT NULL DEFAULT "team",
                    allowed_users_json JSONB NOT NULL DEFAULT "[]"::jsonb,
                    is_locked SMALLINT NOT NULL DEFAULT 0,
                    created_at TIMESTAMP NOT NULL,
                    updated_at TIMESTAMP NOT NULL,
                    UNIQUE (user_id, folder_name, file_name)
                )',
            ],
            default => [],
        };

        foreach ($statements as $statement) {
            $pdo->exec($statement);
        }
    }

    /** @return list<array{id:int,name:string,email:string}> */
    private function teamMembers(PDO $pdo, int $userId): array
    {
        $this->ensureSharedDriveTables($pdo);
        $teamStatement = $pdo->prepare(
            'SELECT u.id, u.first_name, u.last_name, u.email
             FROM shared_drive_members s
             JOIN users u ON u.id = s.user_id
             WHERE s.team_name = :team_name ORDER BY u.first_name, u.last_name, u.id'
        );
        $teamStatement->execute(['team_name' => 'team-drive']);
        $members = $teamStatement->fetchAll(PDO::FETCH_ASSOC);
        if ($members !== []) {
            return array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'name' => trim((string) $row['first_name'] . ' ' . $row['last_name']), 'email' => (string) $row['email']], $members);
        }

        $allStatement = $pdo->query(
            'SELECT id, first_name, last_name, email FROM users ORDER BY first_name, last_name, id'
        );
        $allUsers = $allStatement->fetchAll(PDO::FETCH_ASSOC);
        $insert = $pdo->prepare('INSERT OR IGNORE INTO shared_drive_members (user_id, team_name, created_at) VALUES (:user_id, :team_name, :created_at)');
        foreach ($allUsers as $row) {
            $insert->execute(['user_id' => (int) $row['id'], 'team_name' => 'team-drive', 'created_at' => gmdate('Y-m-d H:i:s')]);
        }

        return array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'name' => trim((string) $row['first_name'] . ' ' . $row['last_name']), 'email' => (string) $row['email']], $allUsers);
    }

    /** @return list<array{name:string, owner_name:string, owner_email:string, size:int, modified_at:int, visibility:string, allowed_users:list<int>, locked:bool}> */
    private function teamDriveContents(PDO $pdo, int $viewerUserId): array
    {
        $this->ensureSharedDriveTables($pdo);
        $memberIds = array_map(static fn (array $member): int => (int) $member['id'], $this->teamMembers($pdo, $viewerUserId));
        if ($memberIds === []) {
            return [];
        }

        $memberIdsPlaceholder = implode(',', array_fill(0, count($memberIds), '?'));
        $statement = $pdo->prepare(
            'SELECT p.user_id, p.folder_name, p.file_name, p.visibility, p.allowed_users_json, p.is_locked,
                    u.first_name, u.last_name
             FROM storage_file_permissions p
             JOIN users u ON u.id = p.user_id
             WHERE p.user_id IN (' . $memberIdsPlaceholder . ')
             ORDER BY p.user_id, p.folder_name, p.file_name'
        );
        $statement->execute($memberIds);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $contents = [];
        foreach ($rows as $row) {
            $ownerUserId = (int) $row['user_id'];
            $permission = $this->sharedFilePermissionPayload($row);
            if (!$this->canViewFile($pdo, $viewerUserId, $ownerUserId, $permission)) {
                continue;
            }
            $storageKey = $this->storageAccount($pdo, $ownerUserId)['storage_key'];
            $folderName = (string) $row['folder_name'];
            $fileName = (string) $row['file_name'];
            try {
                $details = $this->storageProvisioner()->fileDetailsForUser((string) $storageKey, $folderName, $fileName);
            } catch (RuntimeException) {
                $details = null;
            }
            if ($details === null) {
                continue;
            }
            $contents[] = [
                'name' => $fileName,
                'owner_name' => trim((string) $row['first_name'] . ' ' . $row['last_name']),
                'owner_email' => '',
                'size' => $details['size'],
                'modified_at' => $details['modified_at'],
                'visibility' => $permission['visibility'],
                'allowed_users' => $permission['allowed_users'],
                'locked' => $permission['locked'],
                'owner_user_id' => $ownerUserId,
                'folder_name' => $folderName,
            ];
        }

        return $contents;
    }

    private function sharedFilePermission(PDO $pdo, int $viewerUserId, string $fileName): ?array
    {
        $statement = $pdo->prepare(
            'SELECT p.user_id, p.folder_name, p.file_name, p.visibility, p.allowed_users_json, p.is_locked,
                    u.first_name, u.last_name, u.email
             FROM storage_file_permissions p
             JOIN users u ON u.id = p.user_id
             WHERE p.file_name = :file_name AND p.user_id IN (
                 SELECT user_id FROM shared_drive_members WHERE team_name = :team_name
             )
             ORDER BY p.updated_at DESC LIMIT 1'
        );
        $statement->execute(['file_name' => trim($fileName), 'team_name' => 'team-drive']);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        $permission = $this->sharedFilePermissionPayload($row);
        if (!$this->canViewFile($pdo, $viewerUserId, (int) $row['user_id'], $permission)) {
            return null;
        }

        return [
            'user_id' => (int) $row['user_id'],
            'folder_name' => (string) $row['folder_name'],
            'file_name' => (string) $row['file_name'],
            'visibility' => $permission['visibility'],
            'allowed_users' => $permission['allowed_users'],
            'locked' => $permission['locked'],
        ];
    }

    /** @return array{visibility:string, allowed_users:list<int>, locked:bool} */
    private function sharedFilePermissionPayload(array $row): array
    {
        $allowed = json_decode((string) ($row['allowed_users_json'] ?? '[]'), true);
        $allowedUsers = is_array($allowed) ? array_values(array_filter(array_map(static fn ($value): int => is_numeric((string) $value) ? (int) $value : 0, $allowed), static fn (int $id): bool => $id > 0)) : [];

        return [
            'visibility' => in_array((string) ($row['visibility'] ?? 'team'), ['team', 'private', 'shared'], true) ? (string) $row['visibility'] : 'team',
            'allowed_users' => $allowedUsers,
            'locked' => ((int) ($row['is_locked'] ?? 0)) === 1,
        ];
    }

    private function canViewFile(PDO $pdo, int $viewerUserId, int $ownerUserId, array $permission): bool
    {
        if ($viewerUserId === $ownerUserId) {
            return true;
        }
        if (($permission['visibility'] ?? 'team') === 'private') {
            return false;
        }
        if (($permission['visibility'] ?? 'team') === 'team') {
            $teamStatement = $pdo->prepare('SELECT 1 FROM shared_drive_members WHERE user_id = :user_id AND team_name = :team_name LIMIT 1');
            $teamStatement->execute(['user_id' => $viewerUserId, 'team_name' => 'team-drive']);
            return $teamStatement->fetchColumn() !== false;
        }

        return in_array($viewerUserId, $permission['allowed_users'] ?? [], true);
    }

    private function canEditFile(PDO $pdo, int $viewerUserId, array $row): bool
    {
        if ((int) $row['user_id'] === $viewerUserId) {
            return true;
        }
        $permission = $this->sharedFilePermissionPayload($row);
        if ($permission['locked']) {
            return false;
        }
        if ($permission['visibility'] === 'team') {
            $teamStatement = $pdo->prepare('SELECT 1 FROM shared_drive_members WHERE user_id = :user_id AND team_name = :team_name LIMIT 1');
            $teamStatement->execute(['user_id' => $viewerUserId, 'team_name' => 'team-drive']);
            return $teamStatement->fetchColumn() !== false;
        }

        return in_array($viewerUserId, $permission['allowed_users'], true);
    }

    private function requireWorkspaceUser(): array
    {
        $user = current_user();
        if ($user === null) {
            redirect('/login');
        }
        if ($user['is_admin']) {
            redirect('/admin');
        }

        return $user;
    }

    private function validateCsrf(): bool
    {
        $token = $_POST['_token'] ?? null;
        if (Csrf::isValid(is_string($token) ? $token : null)) {
            return true;
        }
        render('error', ['title' => 'Request expired', 'message' => 'Refresh the page and try again.'], 419);

        return false;
    }

    private function storageAccount(PDO $pdo, int $userId): array
    {
        $statement = $pdo->prepare(
            'SELECT storage_key, quota_bytes, used_bytes FROM storage_accounts WHERE user_id = :user_id'
        );
        $statement->execute(['user_id' => $userId]);
        $account = $statement->fetch(PDO::FETCH_ASSOC);
        if ($account === false) {
            throw new RuntimeException('Storage account is not configured.');
        }

        return $account;
    }

    private function folderExists(PDO $pdo, int $userId, string $folderName): bool
    {
        $statement = $pdo->prepare(
            'SELECT 1 FROM storage_folders WHERE user_id = :user_id AND folder_name = :folder_name'
        );
        $statement->execute(['user_id' => $userId, 'folder_name' => $folderName]);

        return $statement->fetchColumn() !== false;
    }

    private function releaseQuota(PDO $pdo, int $userId, int $size): void
    {
        if ($size === 0) {
            return;
        }
        $statement = $pdo->prepare(
            'UPDATE storage_accounts
             SET used_bytes = CASE WHEN used_bytes >= :check_size THEN used_bytes - :subtract_size ELSE 0 END,
                 updated_at = :updated_at WHERE user_id = :user_id'
        );
        $statement->execute([
            'check_size' => $size,
            'subtract_size' => $size,
            'updated_at' => gmdate('Y-m-d H:i:s'),
            'user_id' => $userId,
        ]);
        if ($statement->rowCount() === 0) {
            throw new RuntimeException('Unable to update storage usage.');
        }
    }

    private function addQuota(PDO $pdo, int $userId, int $size): void
    {
        $statement = $pdo->prepare(
            'UPDATE storage_accounts SET used_bytes = used_bytes + :size, updated_at = :updated_at
             WHERE user_id = :user_id'
        );
        $statement->execute([
            'size' => $size,
            'updated_at' => gmdate('Y-m-d H:i:s'),
            'user_id' => $userId,
        ]);
        if ($statement->rowCount() === 0) {
            throw new RuntimeException('Unable to restore storage usage after a failed delete.');
        }
    }

    private function reserveDriveQuota(PDO $pdo, int $driveId, int $ownerUserId, int $size): bool
    {
        $pdo->beginTransaction();
        try {
            $account = $pdo->prepare(
                'UPDATE storage_accounts
                 SET used_bytes = used_bytes + :size, updated_at = :updated_at
                 WHERE user_id = :user_id AND used_bytes + :size_check <= quota_bytes'
            );
            $account->execute([
                'size' => $size,
                'updated_at' => gmdate('Y-m-d H:i:s'),
                'user_id' => $ownerUserId,
                'size_check' => $size,
            ]);
            if ($account->rowCount() !== 1) {
                $pdo->rollBack();
                return false;
            }

            $drive = $pdo->prepare(
                'UPDATE storage_drives
                 SET used_bytes = used_bytes + :size, updated_at = :updated_at
                 WHERE id = :drive_id AND owner_user_id = :owner_user_id
                   AND used_bytes + :size_check <= quota_bytes'
            );
            $drive->execute([
                'size' => $size,
                'updated_at' => gmdate('Y-m-d H:i:s'),
                'drive_id' => $driveId,
                'owner_user_id' => $ownerUserId,
                'size_check' => $size,
            ]);
            if ($drive->rowCount() !== 1) {
                $pdo->rollBack();
                return false;
            }
            $pdo->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function releaseDriveQuota(PDO $pdo, int $driveId, int $ownerUserId, int $size): void
    {
        $this->adjustDriveQuota($pdo, $driveId, $ownerUserId, $size, false);
    }

    private function addDriveQuota(PDO $pdo, int $driveId, int $ownerUserId, int $size): void
    {
        $this->adjustDriveQuota($pdo, $driveId, $ownerUserId, $size, true);
    }

    private function adjustDriveQuota(PDO $pdo, int $driveId, int $ownerUserId, int $size, bool $add): void
    {
        if ($size <= 0) {
            return;
        }
        $pdo->beginTransaction();
        try {
            $accountSql = $add
                ? 'UPDATE storage_accounts SET used_bytes = used_bytes + :size, updated_at = :updated_at WHERE user_id = :user_id'
                : 'UPDATE storage_accounts SET used_bytes = CASE WHEN used_bytes >= :check_size THEN used_bytes - :subtract_size ELSE 0 END,
                     updated_at = :updated_at WHERE user_id = :user_id';
            $account = $pdo->prepare($accountSql);
            $accountParams = ['updated_at' => gmdate('Y-m-d H:i:s'), 'user_id' => $ownerUserId];
            if ($add) {
                $accountParams['size'] = $size;
            } else {
                $accountParams['check_size'] = $size;
                $accountParams['subtract_size'] = $size;
            }
            $account->execute($accountParams);
            if ($account->rowCount() !== 1) {
                throw new RuntimeException('Unable to update storage usage.');
            }

            $driveSql = $add
                ? 'UPDATE storage_drives SET used_bytes = used_bytes + :size, updated_at = :updated_at
                   WHERE id = :drive_id AND owner_user_id = :owner_user_id'
                : 'UPDATE storage_drives
                   SET used_bytes = CASE WHEN used_bytes >= :check_size THEN used_bytes - :subtract_size ELSE 0 END,
                       updated_at = :updated_at WHERE id = :drive_id AND owner_user_id = :owner_user_id';
            $drive = $pdo->prepare($driveSql);
            $driveParams = ['updated_at' => gmdate('Y-m-d H:i:s'), 'drive_id' => $driveId, 'owner_user_id' => $ownerUserId];
            if ($add) {
                $driveParams['size'] = $size;
            } else {
                $driveParams['check_size'] = $size;
                $driveParams['subtract_size'] = $size;
            }
            $drive->execute($driveParams);
            if ($drive->rowCount() !== 1) {
                throw new RuntimeException('Unable to update storage drive usage.');
            }
            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function postedDriveId(): int
    {
        $input = $_POST['drive_id'] ?? '';
        $driveId = is_string($input) ? filter_var($input, FILTER_VALIDATE_INT) : false;
        if ($driveId === false || $driveId === null || $driveId < 1) {
            return 0;
        }

        return (int) $driveId;
    }

    private function storageProvisioner(PDO $pdo): StorageProvisioner
    {
        return new StorageProvisioner(dirname(__DIR__, 3), $pdo);
    }

    private function uploadError(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the server upload limit.',
            UPLOAD_ERR_PARTIAL => 'The file upload was incomplete. Try again.',
            UPLOAD_ERR_NO_FILE => 'Choose a file to upload.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => 'The server could not store this upload.',
            default => 'The upload failed. Try again.',
        };
    }
}
