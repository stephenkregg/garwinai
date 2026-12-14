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

    public function send(int $userId, ?int $senderUserId, string $kind, string $title, string $body, ?int $refId = null): void
    {
        if ($refId !== null) {
            $this->pdo->prepare(
                'INSERT INTO user_notifications (user_id, sender_user_id, kind, title, body, created_at, ref_id)
                 VALUES (:user_id, :sender, :kind, :title, :body, :created_at, :ref_id)'
            )->execute([
                'user_id' => $userId,
                'sender' => $senderUserId,
                'kind' => $kind,
                'title' => $title,
                'body' => $body,
                'created_at' => gmdate('Y-m-d H:i:s'),
                'ref_id' => $refId,
            ]);

            return;
        }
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
        foreach (['id, kind, title, body, created_at, ref_id', 'id, kind, title, body, created_at, NULL AS ref_id'] as $columns) {
            try {
                $statement = $this->pdo->prepare(
                    'SELECT ' . $columns . ' FROM user_notifications
                     WHERE user_id = :user_id AND read_at IS NULL ORDER BY created_at, id LIMIT ' . max(1, $limit)
                );
                $statement->execute(['user_id' => $userId]);

                return $statement->fetchAll(PDO::FETCH_ASSOC);
            } catch (\PDOException) {
                // Older database (no ref_id yet, or no notices table): try the simpler query, then give up quietly.
            }
        }

        return [];
    }

    public function markRead(int $userId, int $notificationId): void
    {
        $this->pdo->prepare('UPDATE user_notifications SET read_at = :now WHERE id = :id AND user_id = :user_id AND read_at IS NULL')
            ->execute(['now' => gmdate('Y-m-d H:i:s'), 'id' => $notificationId, 'user_id' => $userId]);
    }
}
