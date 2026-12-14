<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/** Switches user storage to Cloudflare R2 from the Admin page, and back. */
final class R2Activation
{
    public function __construct(private readonly PDO $pdo, private readonly string $projectRoot)
    {
    }

    public function isActive(): bool
    {
        return StorageProvisioner::activeDriver($this->pdo) === 'r2';
    }

    /** True when the Admin switch (not .env) is what selected R2. */
    public function canSwitchBack(): bool
    {
        return $this->pdo->query("SELECT 1 FROM platform_settings WHERE setting_key = 'storage_driver'")->fetchColumn() !== false;
    }

    public function activate(bool $startFresh): string
    {
        if ($this->isActive()) {
            throw new RuntimeException('Cloudflare R2 is already the active storage.');
        }
        if (!$startFresh && StorageProvisioner::activeDriver($this->pdo) === 'webdav') {
            throw new RuntimeException('Files stored over WebDAV cannot be copied automatically. Choose "Start fresh" or move them first.');
        }

        $r2 = new R2StorageDriver($this->pdo);
        $migrator = new R2DriveMigrator($this->pdo, $r2, $this->projectRoot);
        $problems = [];
        $result = $migrator->run($startFresh, false, static function (string $message, bool $problem) use (&$problems): void {
            if ($problem) {
                $problems[] = $message;
            }
        });
        if ($problems !== []) {
            throw new RuntimeException('Storage was not switched. ' . count($problems) . ' item(s) could not be copied. ' . $problems[0]);
        }

        $readiness = $r2->readiness($this->pdo);
        if (!$readiness['ready']) {
            throw new RuntimeException('Storage was not switched. ' . $readiness['detail']);
        }

        if ($startFresh) {
            $migrator->resetUsage();
        }
        $this->pdo->prepare('INSERT INTO platform_settings (setting_key, value_text, updated_at) VALUES (:key, :value, :now)')
            ->execute(['key' => 'storage_driver', 'value' => 'r2', 'now' => gmdate('Y-m-d H:i:s')]);

        return $startFresh
            ? 'Cloudflare R2 is now your storage. Every drive has empty folders.'
            : 'Cloudflare R2 is now your storage. Copied ' . $result['copied'] . ' file(s).';
    }

    public function deactivate(): void
    {
        $this->pdo->exec("DELETE FROM platform_settings WHERE setting_key = 'storage_driver'");
    }
}
