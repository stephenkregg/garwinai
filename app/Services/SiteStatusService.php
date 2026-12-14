<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Env;
use PDO;
use RuntimeException;

/**
 * Website on/off switch, "last updated" information, and the Update button (redeploy from GitHub).
 */
final class SiteStatusService
{
    private const OFFLINE_KEY = 'site_offline';
    private const OFFLINE_SINCE_KEY = 'site_offline_since';
    private const REPOSITORY = 'stephenkregg/onsloai';
    private const WORKFLOW = 'deploy.yml';

    public function __construct(private readonly PDO $pdo, private readonly string $root)
    {
    }

    public function isOffline(): bool
    {
        try {
            return $this->setting(self::OFFLINE_KEY) === '1';
        } catch (\PDOException) {
            return false;
        }
    }

    public function offlineSince(): ?string
    {
        return $this->isOffline() ? $this->setting(self::OFFLINE_SINCE_KEY) : null;
    }

    public function setOffline(bool $offline): void
    {
        $this->saveSetting(self::OFFLINE_KEY, $offline ? '1' : '0');
        $this->saveSetting(self::OFFLINE_SINCE_KEY, $offline ? gmdate('Y-m-d H:i:s') : '');
    }

    /** Written by the deploy workflow into deploy-info.json. @return array{commit: string, message: string, deployed_at: string}|null */
    public function lastUpdate(): ?array
    {
        $file = $this->root . '/deploy-info.json';
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true);
        if (!is_array($data) || !is_string($data['deployed_at'] ?? null)) {
            return null;
        }

        return [
            'commit' => substr((string) ($data['commit'] ?? ''), 0, 7),
            'message' => (string) ($data['message'] ?? ''),
            'deployed_at' => (string) $data['deployed_at'],
        ];
    }

    public function canUpdate(): bool
    {
        return $this->token() !== null;
    }

    /** Starts the "Deploy to GoDaddy" workflow on GitHub for the newest code on main. */
    public function startUpdate(): void
    {
        $token = $this->token();
        if ($token === null) {
            throw new \InvalidArgumentException('Add GITHUB_DEPLOY_TOKEN to the server .env first (see Settings → Update button).');
        }
        $curl = curl_init('https://api.github.com/repos/' . self::REPOSITORY . '/actions/workflows/' . self::WORKFLOW . '/dispatches');
        if ($curl === false) {
            throw new RuntimeException('Could not contact GitHub.');
        }
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['ref' => 'main'], JSON_THROW_ON_ERROR),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'Accept: application/vnd.github+json',
                'Authorization: Bearer ' . $token,
                'User-Agent: onsloai-admin',
                'X-GitHub-Api-Version: 2022-11-28',
                'Content-Type: application/json',
            ],
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($body === false) {
            throw new RuntimeException('Could not contact GitHub: ' . $error);
        }
        if ($status !== 204) {
            throw new RuntimeException(match ($status) {
                401, 403 => 'GitHub refused the token. It needs "Actions: Read and write" on the onsloai repository.',
                404 => 'GitHub could not find the deploy workflow (or the token cannot see this repository).',
                default => 'GitHub returned HTTP ' . $status . '.',
            });
        }
    }

    private function token(): ?string
    {
        $token = trim((string) Env::get('GITHUB_DEPLOY_TOKEN', ''));

        return $token !== '' ? $token : null;
    }

    private function setting(string $key): ?string
    {
        $statement = $this->pdo->prepare('SELECT value_text FROM platform_settings WHERE setting_key = :key');
        $statement->execute(['key' => $key]);
        $value = $statement->fetchColumn();

        return is_string($value) ? $value : null;
    }

    private function saveSetting(string $key, string $value): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $update = $this->pdo->prepare('UPDATE platform_settings SET value_text = :value, updated_at = :now WHERE setting_key = :key');
        $update->execute(['value' => $value, 'now' => $now, 'key' => $key]);
        if ($update->rowCount() === 0) {
            $this->pdo->prepare('INSERT INTO platform_settings (setting_key, value_text, updated_at) VALUES (:key, :value, :now)')
                ->execute(['key' => $key, 'value' => $value, 'now' => $now]);
        }
    }
}
