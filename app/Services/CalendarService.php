<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use PDO;
use RuntimeException;

final class CalendarService
{
    private readonly StorageProvisioner $storage;

    public function __construct(private readonly PDO $pdo, ?StorageProvisioner $storage = null)
    {
        $this->storage = $storage ?? new StorageProvisioner(dirname(__DIR__, 2), $pdo);
    }

    /** @return list<array{id: int, owner_user_id: ?int, team_id: ?int, name: string, name_confirmed: bool, is_team: bool, can_edit: bool}> */
    public function calendarsForUser(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, owner_user_id, team_id, name, name_confirmed
             FROM user_calendars WHERE owner_user_id = :user_id ORDER BY id'
        );
        $statement->execute(['user_id' => $userId]);
        $calendars = array_map(static fn (array $calendar): array => [
            'id' => (int) $calendar['id'],
            'owner_user_id' => (int) $calendar['owner_user_id'],
            'team_id' => null,
            'name' => (string) $calendar['name'],
            'name_confirmed' => (bool) $calendar['name_confirmed'],
            'is_team' => false,
            'can_edit' => true,
        ], $statement->fetchAll(PDO::FETCH_ASSOC));

        $hostId = (new TeamService($this->pdo))->activeTeamHostIdForUser($userId);
        if ($hostId === null) {
            return $calendars;
        }

        $teamCalendar = $this->pdo->prepare(
            'SELECT c.id, c.team_id, c.name, c.name_confirmed
             FROM user_calendars c
             JOIN team_members tm ON tm.team_id = c.team_id
             WHERE tm.user_id = :user_id'
        );
        $teamCalendar->execute(['user_id' => $userId]);
        $shared = $teamCalendar->fetch(PDO::FETCH_ASSOC);
        if ($shared === false) {
            throw new RuntimeException('The team calendar is missing. Run the latest database migrations.');
        }
        $calendars[] = [
            'id' => (int) $shared['id'],
            'owner_user_id' => null,
            'team_id' => (int) $shared['team_id'],
            'name' => (string) $shared['name'],
            'name_confirmed' => (bool) $shared['name_confirmed'],
            'is_team' => true,
            'can_edit' => $hostId === $userId,
        ];

        return $calendars;
    }

    public function pendingCalendarName(int $userId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, name FROM user_calendars
             WHERE owner_user_id = :user_id AND name_confirmed = :name_confirmed
             ORDER BY id LIMIT 1'
        );
        $statement->execute(['user_id' => $userId, 'name_confirmed' => 0]);
        $calendar = $statement->fetch(PDO::FETCH_ASSOC);

        return $calendar === false ? null : $calendar;
    }

    public function personalCalendarLimit(int $userId): int
    {
        $statement = $this->pdo->prepare(
            'SELECT p.price_cents, m.status
             FROM memberships m JOIN membership_plans p ON p.plan_key = m.plan_key
             WHERE m.user_id = :user_id'
        );
        $statement->execute(['user_id' => $userId]);
        $membership = $statement->fetch(PDO::FETCH_ASSOC);
        if ($membership === false) {
            throw new RuntimeException('The account membership plan is missing.');
        }

        return $membership['status'] === 'active' && (int) $membership['price_cents'] > 0 ? 5 : 1;
    }

    public function createPersonalCalendar(int $userId, string $name): int
    {
        $name = self::validateName($name);
        $this->pdo->beginTransaction();
        try {
            if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
                $this->pdo->prepare('SELECT user_id FROM memberships WHERE user_id = :user_id FOR UPDATE')
                    ->execute(['user_id' => $userId]);
            }
            $limit = $this->personalCalendarLimit($userId);
            $count = $this->pdo->prepare(
                'SELECT COUNT(*) FROM user_calendars WHERE owner_user_id = :user_id'
            );
            $count->execute(['user_id' => $userId]);
            if ((int) $count->fetchColumn() >= $limit) {
                throw new InvalidArgumentException('Your plan has reached its personal calendar limit.');
            }
            $this->ensureUniqueName($userId, $name);
            $now = gmdate('Y-m-d H:i:s');
            $insertSql = 'INSERT INTO user_calendars (owner_user_id, team_id, name, name_confirmed, created_at, updated_at)
                          VALUES (:user_id, NULL, :name, :name_confirmed, :created_at, :updated_at)';
            if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
                $insertSql .= ' RETURNING id';
            }
            $insert = $this->pdo->prepare($insertSql);
            $insert->execute([
                'user_id' => $userId,
                'name' => $name,
                'name_confirmed' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $id = (int) ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
                ? $insert->fetchColumn()
                : $this->pdo->lastInsertId());
            $this->pdo->commit();

            return $id;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function namePendingCalendar(int $userId, int $calendarId, string $name): void
    {
        $name = self::validateName($name);
        $pending = $this->pdo->prepare(
            'SELECT 1 FROM user_calendars
             WHERE id = :id AND owner_user_id = :user_id AND name_confirmed = :name_confirmed'
        );
        $pending->execute(['id' => $calendarId, 'user_id' => $userId, 'name_confirmed' => 0]);
        if ($pending->fetchColumn() === false) {
            throw new InvalidArgumentException('That calendar is not waiting for a name.');
        }
        $this->ensureUniqueName($userId, $name, $calendarId);
        $update = $this->pdo->prepare(
            'UPDATE user_calendars SET name = :name, name_confirmed = :name_confirmed, updated_at = :updated_at
             WHERE id = :id AND owner_user_id = :user_id'
        );
        $update->execute([
            'name' => $name,
            'name_confirmed' => 1,
            'updated_at' => gmdate('Y-m-d H:i:s'),
            'id' => $calendarId,
            'user_id' => $userId,
        ]);
    }

    /** @return array{id: int, owner_user_id: ?int, team_id: ?int, name: string, name_confirmed: bool, is_team: bool, can_edit: bool}|null */
    public function calendarForUser(int $userId, int $calendarId): ?array
    {
        foreach ($this->calendarsForUser($userId) as $calendar) {
            if ($calendar['id'] === $calendarId) {
                return $calendar;
            }
        }

        return null;
    }

    private function ensureUniqueName(int $userId, string $name, ?int $exceptCalendarId = null): void
    {
        $sql = 'SELECT 1 FROM user_calendars WHERE owner_user_id = :user_id AND name = :name';
        $params = ['user_id' => $userId, 'name' => $name];
        if ($exceptCalendarId !== null) {
            $sql .= ' AND id <> :except_id';
            $params['except_id'] = $exceptCalendarId;
        }
        $statement = $this->pdo->prepare($sql . ' LIMIT 1');
        $statement->execute($params);
        if ($statement->fetchColumn() !== false) {
            throw new InvalidArgumentException('You already have a calendar with that name.');
        }
    }

    public function syncCalendar(int $calendarId): void
    {
        $calendarStatement = $this->pdo->prepare(
            'SELECT id, owner_user_id, team_id, name
             FROM user_calendars WHERE id = :id AND name_confirmed = :name_confirmed'
        );
        $calendarStatement->execute(['id' => $calendarId, 'name_confirmed' => 1]);
        $calendar = $calendarStatement->fetch(PDO::FETCH_ASSOC);
        if ($calendar === false) {
            throw new InvalidArgumentException('That calendar is not ready to be synchronized.');
        }

        if ($calendar['team_id'] !== null) {
            $storageStatement = $this->pdo->prepare(
                'SELECT d.storage_key
                 FROM teams t JOIN storage_drives d ON d.owner_user_id = t.host_user_id
                 WHERE t.id = :team_id AND d.drive_number = :drive_number'
            );
            $storageStatement->execute(['team_id' => $calendar['team_id'], 'drive_number' => 1]);
        } else {
            $storageStatement = $this->pdo->prepare(
                'SELECT storage_key FROM storage_drives
                 WHERE owner_user_id = :user_id AND drive_number = :drive_number'
            );
            $storageStatement->execute(['user_id' => $calendar['owner_user_id'], 'drive_number' => 1]);
        }
        $storageKey = $storageStatement->fetchColumn();
        if (!is_string($storageKey) || $storageKey === '') {
            throw new RuntimeException('The calendar storage drive is not configured.');
        }

        $eventsStatement = $this->pdo->prepare(
            'SELECT id, title, description, starts_at, ends_at
             FROM calendar_events WHERE calendar_id = :calendar_id ORDER BY starts_at, id'
        );
        $eventsStatement->execute(['calendar_id' => $calendarId]);
        $contents = json_encode([
            'calendar_id' => (int) $calendar['id'],
            'name' => (string) $calendar['name'],
            'timezone' => 'UTC',
            'updated_at' => gmdate('Y-m-d H:i:s'),
            'events' => $eventsStatement->fetchAll(PDO::FETCH_ASSOC),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";

        $this->storage->writeFileForUser(
            (string) $storageKey,
            'System',
            'calendar-' . (int) $calendar['id'] . '.json',
            $contents
        );
    }

    private static function validateName(string $name): string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80 || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            throw new InvalidArgumentException('Enter a calendar name of up to 80 characters.');
        }

        return $name;
    }
}
