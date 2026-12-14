<?php
$myAppsIcons = require __DIR__ . '/../partials/icons.php';
$myAppsIcon = static fn (string $name): string => '<svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">' . ($myAppsIcons[$name] ?? $myAppsIcons['app']) . '</svg>';
?>
<section class="my-apps-page">
    <header class="my-apps-header">
        <?= icon_tile('apps', 'lg') ?>
        <div>
            <h1>My Apps</h1>
            <p class="page-subtitle">Open an app, or change its settings.</p>
        </div>
    </header>

    <?php if ($myApps === []): ?>
        <p class="my-apps-empty">You don't have any apps turned on yet. Find one in AppZone below.</p>
    <?php else: ?>
        <ul class="my-apps-grid" aria-label="My Apps">
            <?php foreach ($myApps as $app): ?>
                <?php $launch = (string) ($app['launchHref'] ?? $app['href']); ?>
                <li class="my-apps-card">
                    <a class="my-apps-open" href="<?= e($launch) ?>" title="Open <?= e($app['label']) ?>">
                        <?= icon_tile($app['icon'], 'lg') ?>
                        <span class="my-apps-text">
                            <strong><?= e($app['label']) ?></strong>
                            <span><?= e((string) ($app['description'] ?? '')) ?></span>
                        </span>
                    </a>
                    <div class="my-apps-actions">
                        <a class="my-apps-action" href="/apps/settings?app=<?= e(rawurlencode($app['key'])) ?>"
                           title="<?= e($app['label']) ?> settings" aria-label="<?= e($app['label']) ?> settings"><?= $myAppsIcon('gear') ?></a>
                        <a class="button my-apps-launch" href="<?= e($launch) ?>" aria-label="Open <?= e($app['label']) ?>">Open</a>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <div class="my-apps-find">
        <a class="my-apps-find-button" href="/appzone"><?= icon_tile('appzone', 'sm') ?><span>Find a New App</span></a>
    </div>
</section>
