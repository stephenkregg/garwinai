<?php
$myAppsIcons = require __DIR__ . '/../partials/icons.php';
$myAppsIcon = static fn (string $name): string => '<svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">' . ($myAppsIcons[$name] ?? $myAppsIcons['app']) . '</svg>';
$formatDownloads = static function (int $n): string {
    return $n >= 100000 ? round($n / 1000) . 'k' : rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'k';
};
?>
<section class="my-apps-page">
    <header class="my-apps-header">
        <?= icon_tile('apps', 'lg') ?>
        <div>
            <h1>My Apps</h1>
            <p class="page-subtitle"><?= count($myApps) ?> app<?= count($myApps) === 1 ? '' : 's' ?> in your workspace</p>
        </div>
    </header>

    <?php if ($myApps === []): ?>
        <p class="my-apps-empty">You don't have any apps turned on yet. Find one in AppZone below.</p>
    <?php else: ?>
        <ul class="my-apps-grid" aria-label="My Apps">
            <?php foreach ($myApps as $app): ?>
                <?php
                $launch = (string) ($app['launchHref'] ?? $app['href']);
                $rating = (float) $app['rating'];
                $full = (int) floor($rating);
                $half = ($rating - $full) >= 0.5;
                ?>
                <li class="my-apps-card">
                    <a class="my-apps-cover" href="<?= e($launch) ?>" tabindex="-1" aria-hidden="true">
                        <img src="<?= e($app['image']) ?>" alt="" width="480" height="270" loading="lazy" decoding="async">
                    </a>
                    <div class="my-apps-body">
                        <div class="my-apps-title-row">
                            <?= icon_tile($app['icon'], 'lg') ?>
                            <div class="my-apps-text">
                                <h2><a href="<?= e($launch) ?>"><?= e($app['label']) ?></a></h2>
                                <p class="my-apps-developer"><?= e($app['developer']) ?></p>
                            </div>
                        </div>
                        <p class="my-apps-description"><?= e((string) ($app['description'] ?? '')) ?></p>
                        <div class="my-apps-meta">
                            <span class="my-apps-rating" aria-label="Rated <?= e(number_format($rating, 1)) ?> out of 5">
                                <span class="my-apps-stars" aria-hidden="true"><?php for ($i = 1; $i <= 5; $i++): ?><span class="<?= $i <= $full ? 'star-full' : ($i === $full + 1 && $half ? 'star-half' : 'star-empty') ?>">★</span><?php endfor; ?></span>
                                <strong><?= e(number_format($rating, 1)) ?></strong>
                            </span>
                            <span class="my-apps-dot" aria-hidden="true">·</span>
                            <span class="my-apps-downloads"><?= $myAppsIcon('download') ?><?= e($formatDownloads((int) $app['downloads'])) ?> downloads</span>
                        </div>
                        <div class="my-apps-actions">
                            <a class="my-apps-action" href="/apps/settings?app=<?= e(rawurlencode($app['key'])) ?>"
                               title="<?= e($app['label']) ?> settings" aria-label="<?= e($app['label']) ?> settings"><?= $myAppsIcon('gear') ?></a>
                            <a class="my-apps-go" href="<?= e($launch) ?>" aria-label="Open <?= e($app['label']) ?>">GO</a>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <a class="my-apps-banner" href="/appzone" aria-label="Browse Hundreds of Apps on AppZone. Click Here">
        <div class="my-apps-banner-text">
            <span class="my-apps-banner-eyebrow"><?= icon_tile('appzone', 'sm') ?> AppZone</span>
            <h2>Browse Hundreds of Apps on AppZone</h2>
            <p>Find new tools for writing, planning, money, learning and more.</p>
            <span class="my-apps-banner-button">Click Here <span aria-hidden="true">→</span></span>
        </div>
        <div class="my-apps-banner-collage" aria-hidden="true">
            <?php foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12] as $n): ?>
                <img src="/assets/images/appzone/demo/demo-<?= $n ?>.svg" alt="" width="64" height="64" loading="lazy" decoding="async">
            <?php endforeach; ?>
        </div>
    </a>
</section>
