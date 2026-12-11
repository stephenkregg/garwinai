<section class="page-heading">
    <div>
        <p class="eyebrow">YOUR WORKSPACE</p>
        <h1>Apps</h1>
        <p class="page-subtitle">Open the apps available in your workspace.</p>
    </div>
</section>

<section class="installed-app-grid" aria-label="Your apps">
    <?php foreach ($apps as $app): ?>
        <article class="installed-app-card">
            <?= icon_tile($app['icon'], 'lg') ?>
            <div class="installed-app-copy">
                <h2><?= e($app['label']) ?></h2>
                <p><?= e($app['description']) ?></p>
            </div>
            <a class="button button-small" href="<?= e($app['href']) ?>">Open</a>
        </article>
    <?php endforeach; ?>
</section>
