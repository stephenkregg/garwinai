<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/** Pop-up notices shown to a member the next time they open the app (for example, a message from an admin). */
final class UserNotificationService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function send(int $userId, ?int $senderUserId, string $kind, string $title, string $body): void
    {
        $this->pdo->prepare(
            'INSERT INTO user_notifications (user_id, sender_user_id, kind, title, body, created_at)
             VALUES (:user_id, :sender, :kind, :title, :body, :created_at)'
        )->execute([
            'user_id' => $userId,
            'sender' => $senderUserId,
            'kind' => $kind,
            'title' => $title,
            'body' => $body,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /** @return list<array{id: int, kind: string, title: string, body: string, created_at: string}> */
    public function unread(int $userId, int $limit = 3): array
    {
        try {
            $statement = $this->pdo->prepare(
                'SELECT id, kind, title, body, created_at FROM user_notifications
                 WHERE user_id = :user_id AND read_at IS NULL ORDER BY created_at, id LIMIT ' . max(1, $limit)
            );
            $statement->execute(['user_id' => $userId]);

            return $statement->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException) {
            return [];
        }
    }

    public function markRead(int $userId, int $notificationId): void
    {
        $this->pdo->prepare('UPDATE user_notifications SET read_at = :now WHERE id = :id AND user_id = :user_id AND read_at IS NULL')
            ->execute(['now' => gmdate('Y-m-d H:i:s'), 'id' => $notificationId, 'user_id' => $userId]);
    }
}
