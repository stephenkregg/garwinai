<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class StorageDriveService
{
    private const MAX_DRIVES = 5;
    private const BYTES_PER_GIGABYTE = 1073741824;

    private readonly TeamService $teams;

    public function __construct(
        private readonly PDO $pdo,
        private readonly StorageProvisioner $storage
    ) {
        $this->teams = new TeamService($pdo);
    }

    /** @return list<array<string, mixed>> */
    public function drivesForUser(int $userId): array
    {
        $owners = $this->accessibleOwnerIds($userId);
        $placeholders = implode(',', array_fill(0, count($owners), '?'));
        $statement = $this->pdo->prepare(
            'SELECT d.*, u.user_id AS owner_public_id, u.first_name AS owner_first_name, u.last_name AS owner_last_name
             FROM storage_drives d JOIN users u ON u.id = d.owner_user_id
             WHERE d.owner_user_id IN (' . $placeholders . ')
             ORDER BY d.owner_user_id, d.drive_number'
        );
        $statement->execute($owners);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['is_shared'] = (int) $row['owner_user_id'] !== $userId;
        }
        unset($row);

        return $rows;
    }

    public function driveForUser(int $userId, int $driveId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT d.*, u.user_id AS owner_public_id, u.first_name AS owner_first_name, u.last_name AS owner_last_name
             FROM storage_drives d JOIN users u ON u.id = d.owner_user_id
             WHERE d.id = :drive_id'
        );
        $statement->execute(['drive_id' => $driveId]);
        $drive = $statement->fetch(PDO::FETCH_ASSOC);
        if ($drive === false || !in_array((int) $drive['owner_user_id'], $this->accessibleOwnerIds($userId), true)) {
            throw new \InvalidArgumentException('That drive is not available to your account.');
        }
        $drive['is_shared'] = (int) $drive['owner_user_id'] !== $userId;

        return $drive;
    }

    /** @return list<string> */
    public function folders(int $driveId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT folder_name FROM storage_drive_folders WHERE drive_id = :drive_id ORDER BY folder_name'
        );
        $statement->execute(['drive_id' => $driveId]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    public function renameDrive(int $userId, int $driveId, string $title): void
    {
        $title = trim(preg_replace('/\s+/u', ' ', $title) ?? '');
        if ($title === '' || mb_strlen($title) > 64) {
            throw new \InvalidArgumentException('Drive titles must be between 1 and 64 characters.');
        }
        $drive = $this->driveForUser($userId, $driveId);
        $statement = $this->pdo->prepare(
            'UPDATE storage_drives SET title = :title, updated_at = :updated_at WHERE id = :id'
        );
        $statement->execute(['title' => $title, 'updated_at' => gmdate('Y-m-d H:i:s'), 'id' => $drive['id']]);
    }

    public function createDrive(int $userId, int $sourceDriveId, int $sizeGigabytes): int
    {
        if ($sizeGigabytes < 1 || $sizeGigabytes > 100000) {
            throw new \InvalidArgumentException('Enter a drive allocation of at least 1 GB.');
        }
        $source = $this->driveForUser($userId, $sourceDriveId);
        $ownerId = (int) $source['owner_user_id'];
        if (!$this->teams->isPaidHost($ownerId)) {
            throw new \InvalidArgumentException('An active paid Host Member plan is required to split storage.');
        }

        $count = $this->pdo->prepare('SELECT COUNT(*) FROM storage_drives WHERE owner_user_id = :owner_user_id');
        $count->execute(['owner_user_id' => $ownerId]);
        if ((int) $count->fetchColumn() >= self::MAX_DRIVES) {
            throw new \InvalidArgumentException('A Host Member can have up to five drives.');
        }
        $sizeBytes = $sizeGigabytes * self::BYTES_PER_GIGABYTE;
        if ((int) $source['quota_bytes'] - (int) $source['used_bytes'] < $sizeBytes) {
            throw new \InvalidArgumentException('The selected drive does not have enough unused allocation to split.');
        }

        $numberStatement = $this->pdo->prepare(
            'SELECT COALESCE(MAX(drive_number), 0) + 1 FROM storage_drives WHERE owner_user_id = :owner_user_id'
        );
        $numberStatement->execute(['owner_user_id' => $ownerId]);
        $driveNumber = (int) $numberStatement->fetchColumn();
        $publicIdStatement = $this->pdo->prepare('SELECT user_id FROM users WHERE id = :owner_user_id');
        $publicIdStatement->execute(['owner_user_id' => $ownerId]);
        $publicId = $publicIdStatement->fetchColumn();
        if (!is_string($publicId) || $driveNumber > self::MAX_DRIVES) {
            throw new RuntimeException('Unable to allocate a new storage drive.');
        }

        $storageKey = $this->storage->createForDrive($publicId, $driveNumber);
        $now = gmdate('Y-m-d H:i:s');
        $driveId = 0;
        $this->pdo->beginTransaction();
        try {
            $reduce = $this->pdo->prepare(
                'UPDATE storage_drives
                 SET quota_bytes = quota_bytes - :size, updated_at = :updated_at
                 WHERE id = :id AND quota_bytes - :size_check >= used_bytes'
            );
            $reduce->execute([
                'size' => $sizeBytes,
                'updated_at' => $now,
                'id' => $source['id'],
                'size_check' => $sizeBytes,
            ]);
            if ($reduce->rowCount() !== 1) {
                throw new \InvalidArgumentException('The selected drive no longer has enough free capacity.');
            }

            $sql = 'INSERT INTO storage_drives
                (owner_user_id, drive_number, title, drive_identifier, storage_key, quota_bytes, used_bytes, created_at, updated_at)
                VALUES (:owner_user_id, :drive_number, :title, :drive_identifier, :storage_key, :quota_bytes, 0, :created_at, :updated_at)';
            if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
                $sql .= ' RETURNING id';
            }
            $insert = $this->pdo->prepare($sql);
            $insert->execute([
                'owner_user_id' => $ownerId,
                'drive_number' => $driveNumber,
                'title' => 'Drive ' . $driveNumber,
                'drive_identifier' => 'USD-' . $publicId . '-' . str_pad((string) $driveNumber, 3, '0', STR_PAD_LEFT),
                'storage_key' => $storageKey,
                'quota_bytes' => $sizeBytes,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $driveId = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
                ? (int) $insert->fetchColumn()
                : (int) $this->pdo->lastInsertId();
            $folder = $this->pdo->prepare(
                'INSERT INTO storage_drive_folders (drive_id, folder_name, created_at)
                 VALUES (:drive_id, :folder_name, :created_at)'
            );
            foreach (StorageProvisioner::DEFAULT_FOLDERS as $folderName) {
                $folder->execute([
                    'drive_id' => $driveId,
                    'folder_name' => $folderName,
                    'created_at' => $now,
                ]);
            }
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->storage->removeForUser($storageKey);
            throw $exception;
        }

        return $driveId;
    }

    /** @return list<int> */
    private function accessibleOwnerIds(int $userId): array
    {
        $teamHostId = $this->teams->activeTeamHostIdForUser($userId);
        $owners = $teamHostId === null ? [$userId] : [$teamHostId, $userId];

        return array_values(array_unique(array_map('intval', $owners)));
    }
}
