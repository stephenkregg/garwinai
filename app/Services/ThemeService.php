<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Each member's ONSLO theme. Dark is the official appearance and the default for every member
 * until they choose otherwise. Stored as "theme" in user_preferences.preferences_json, so no
 * schema change is needed.
 */
final class ThemeService
{
    public const DARK = 'dark';
    public const LIGHT = 'light';
    public const THEMES = [self::DARK, self::LIGHT];
    public const DEFAULT = self::DARK;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function isValid(mixed $theme): bool
    {
        return is_string($theme) && in_array($theme, self::THEMES, true);
    }

    public function forUser(int $userId): string
    {
        $theme = $this->preferences($userId)['theme'] ?? null;

        return self::isValid($theme) ? $theme : self::DEFAULT;
    }

    public function save(int $userId, string $theme): void
    {
        if (!self::isValid($theme)) {
            throw new \InvalidArgumentException('Unknown theme.');
        }

        $now = gmdate('Y-m-d H:i:s');
        $exists = $this->pdo->prepare('SELECT preferences_json FROM user_preferences WHERE user_id = :user_id');
        $exists->execute(['user_id' => $userId]);
        $json = $exists->fetchColumn();
        $preferences = $json === false ? [] : json_decode((string) $json, true);
        $preferences = is_array($preferences) ? $preferences : [];
        $preferences['theme'] = $theme;
        $encoded = json_encode($preferences, JSON_THROW_ON_ERROR);

        if ($json === false) {
            $this->pdo->prepare(
                'INSERT INTO user_preferences (user_id, preferences_json, created_at, updated_at) VALUES (:user_id, :json, :now, :now2)'
            )->execute(['user_id' => $userId, 'json' => $encoded, 'now' => $now, 'now2' => $now]);

            return;
        }

        $this->pdo->prepare('UPDATE user_preferences SET preferences_json = :json, updated_at = :now WHERE user_id = :user_id')
            ->execute(['json' => $encoded, 'now' => $now, 'user_id' => $userId]);
    }

    /** @return array<string, mixed> */
    private function preferences(int $userId): array
    {
        $statement = $this->pdo->prepare('SELECT preferences_json FROM user_preferences WHERE user_id = :user_id');
        $statement->execute(['user_id' => $userId]);
        $preferences = json_decode((string) $statement->fetchColumn(), true);

        return is_array($preferences) ? $preferences : [];
    }
}
