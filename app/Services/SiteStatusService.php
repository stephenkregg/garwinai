<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Env;
use PDO;
use RuntimeException;

/**
 * Website on/off switch, "last updated" information, and the two Update buttons:
 *
 * - Admin → System Overview → Update: redeploys the newest code on main (www.onsloai.com).
 * - Settings → Update: publishes the builder site to the live site. It merges the builder branch
 *   (builder.onsloai.com) into main, then moves builder to that same commit, so both sites run
 *   identical code. Each push starts .github/workflows/deploy.yml, which uploads main to the live
 *   folder and builder to the builder folder.
 */
final class SiteStatusService
{
    private const OFFLINE_KEY = 'site_offline';
    private const OFFLINE_SINCE_KEY = 'site_offline_since';
    private const REPOSITORY = 'stephenkregg/onsloai';
    private const WORKFLOW = 'deploy.yml';
    public const LIVE_BRANCH = 'main';
    public const BUILDER_BRANCH = 'builder';

    /** @var \Closure(string, string, ?array): array{status: int, body: mixed} */
    private readonly \Closure $http;

    /**
     * @param (\Closure(string, string, ?array): array{status: int, body: mixed})|null $http
     *        GitHub transport (method, API path, JSON body). Tests pass a fake; null uses cURL.
     */
    public function __construct(private readonly PDO $pdo, private readonly string $root, ?\Closure $http = null)
    {
        $this->http = $http ?? fn (string $method, string $path, ?array $body): array => $this->curl($method, $path, $body);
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
        $response = $this->github('POST', '/actions/workflows/' . self::WORKFLOW . '/dispatches', ['ref' => self::LIVE_BRANCH]);
        if ($response['status'] !== 204) {
            throw new RuntimeException(match ($response['status']) {
                401, 403 => 'GitHub refused the token. It needs "Actions: Read and write" on the onsloai repository.',
                404 => 'GitHub could not find the deploy workflow (or the token cannot see this repository).',
                default => 'GitHub returned HTTP ' . $response['status'] . '.',
            });
        }
    }

    /**
     * What publishing would do: changes on builder that are not live yet.
     *
     * @return array{ready: bool, ahead: int, behind: int, commits: list<array{sha: string, message: string, author: string, date: string}>, error: ?string}
     */
    public function builderStatus(): array
    {
        $result = ['ready' => false, 'ahead' => 0, 'behind' => 0, 'commits' => [], 'error' => null];
        if ($this->token() === null) {
            $result['error'] = 'Add GITHUB_DEPLOY_TOKEN to the server .env to turn on the Update button.';

            return $result;
        }
        try {
            $response = $this->github('GET', '/compare/' . self::LIVE_BRANCH . '...' . self::BUILDER_BRANCH);
        } catch (RuntimeException $exception) {
            $result['error'] = $exception->getMessage();

            return $result;
        }
        if ($response['status'] !== 200 || !is_array($response['body'])) {
            $result['error'] = match ($response['status']) {
                401, 403 => 'GitHub refused the token. It needs "Contents: Read and write" on the onsloai repository.',
                404 => 'There is no "' . self::BUILDER_BRANCH . '" branch on GitHub yet.',
                default => 'GitHub returned HTTP ' . $response['status'] . '.',
            };

            return $result;
        }
        $body = $response['body'];
        $commits = array_reverse(is_array($body['commits'] ?? null) ? $body['commits'] : []);
        $result['ready'] = true;
        $result['ahead'] = (int) ($body['ahead_by'] ?? 0);
        $result['behind'] = (int) ($body['behind_by'] ?? 0);
        foreach (array_slice($commits, 0, 5) as $commit) {
            $result['commits'][] = [
                'sha' => substr((string) ($commit['sha'] ?? ''), 0, 7),
                'message' => strtok((string) ($commit['commit']['message'] ?? ''), "\n") ?: '',
                'author' => (string) ($commit['commit']['author']['name'] ?? ''),
                'date' => (string) ($commit['commit']['author']['date'] ?? ''),
            ];
        }

        return $result;
    }

    /**
     * Publishes builder.onsloai.com to www.onsloai.com: merges builder into main (a normal merge
     * commit, nothing is force-pushed), then fast-forwards builder to that commit so both branches,
     * and so both sites, are identical. Pushing main starts the live deploy.
     *
     * @return array{status: string, sha: ?string, message: string}
     */
    public function publishBuilder(string $byName): array
    {
        $merge = $this->github('POST', '/merges', [
            'base' => self::LIVE_BRANCH,
            'head' => self::BUILDER_BRANCH,
            'commit_message' => 'Publish builder.onsloai.com to www.onsloai.com' . ($byName !== '' ? "\n\nStarted from Settings → Update by " . $byName . '.' : ''),
        ]);

        if ($merge['status'] === 204) {
            $mirror = $this->mirrorBuilder($this->branchSha(self::LIVE_BRANCH));

            return [
                'status' => 'up_to_date',
                'sha' => null,
                'message' => 'The live site already has everything from the builder site.' . ($mirror ? ' The builder site was brought up to date with the live site.' : ''),
            ];
        }
        if ($merge['status'] !== 201) {
            throw new RuntimeException(match ($merge['status']) {
                401, 403 => 'GitHub refused the token. It needs "Contents: Read and write" on the onsloai repository.',
                404 => 'GitHub could not find the "' . self::BUILDER_BRANCH . '" or "' . self::LIVE_BRANCH . '" branch.',
                409 => 'The builder and live code conflict, so nothing was published. Resolve the conflict on GitHub (merge main into builder), then press Update again.',
                default => 'GitHub returned HTTP ' . $merge['status'] . '. Nothing was published.',
            });
        }

        $sha = is_array($merge['body']) ? (string) ($merge['body']['sha'] ?? '') : '';
        $mirrored = $sha !== '' && $this->mirrorBuilder($sha);

        return [
            'status' => 'published',
            'sha' => $sha !== '' ? substr($sha, 0, 7) : null,
            'message' => 'Published. www.onsloai.com is updating now; it usually takes 1–3 minutes.'
                . ($mirrored ? '' : ' The builder branch could not be moved to the same commit; it will catch up on the next Update.'),
        ];
    }

    /** Fast-forwards builder to $sha (never forced). Returns false if that was not possible. */
    private function mirrorBuilder(?string $sha): bool
    {
        if ($sha === null || $sha === '') {
            return false;
        }
        $response = $this->github('PATCH', '/git/refs/heads/' . self::BUILDER_BRANCH, ['sha' => $sha, 'force' => false]);

        return $response['status'] === 200;
    }

    private function branchSha(string $branch): ?string
    {
        $response = $this->github('GET', '/git/ref/heads/' . $branch);
        $sha = is_array($response['body']) ? ($response['body']['object']['sha'] ?? null) : null;

        return $response['status'] === 200 && is_string($sha) ? $sha : null;
    }

    /** @return array{status: int, body: mixed} */
    private function github(string $method, string $path, ?array $body = null): array
    {
        if ($this->token() === null) {
            throw new \InvalidArgumentException('Add GITHUB_DEPLOY_TOKEN to the server .env first (see docs/builder-and-update.md).');
        }

        return ($this->http)($method, $path, $body);
    }

    /** @return array{status: int, body: mixed} */
    private function curl(string $method, string $path, ?array $body): array
    {
        $curl = curl_init('https://api.github.com/repos/' . self::REPOSITORY . $path);
        if ($curl === false) {
            throw new RuntimeException('Could not contact GitHub.');
        }
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $method === 'GET' ? 8 : 20,
            CURLOPT_HTTPHEADER => [
                'Accept: application/vnd.github+json',
                'Authorization: Bearer ' . $this->token(),
                'User-Agent: onsloai-admin',
                'X-GitHub-Api-Version: 2022-11-28',
                'Content-Type: application/json',
            ],
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_THROW_ON_ERROR);
        }
        curl_setopt_array($curl, $options);
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($response === false) {
            throw new RuntimeException('Could not contact GitHub: ' . $error);
        }

        return ['status' => $status, 'body' => $response === '' ? null : json_decode((string) $response, true)];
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
