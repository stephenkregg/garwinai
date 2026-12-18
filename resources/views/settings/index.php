<section class="page-heading">
    <div>
        <p class="eyebrow">YOUR WORKSPACE</p>
        <h1>Settings</h1>
        <p class="page-subtitle">Choose how your workspace looks and behaves.</p>
    </div>
</section>

<?php if ($flashMessage !== null): ?>
    <div class="admin-alert <?= e($flashMessage['type']) ?>" role="status"><?= e($flashMessage['message']) ?></div>
<?php endif; ?>

<?php if (($siteUpdate ?? null) !== null): $builder = $siteUpdate['builder']; ?>
    <section class="settings-card site-update-card" id="site-update" aria-labelledby="site-update-title">
        <div class="site-update-head">
            <div>
                <h2 id="site-update-title" class="ui-h2">Update the live site</h2>
                <p class="field-hint">Publishes everything built on <strong>builder.onsloai.com</strong> to <strong>www.onsloai.com</strong>, then keeps both sites on the same version.</p>
            </div>
            <?php if ($builder['ready'] && $siteUpdate['pinIsSet']): ?>
                <form method="post" action="/admin/publish" data-pin
                      data-confirm="<?= $builder['ahead'] > 0 ? e('Publish ' . $builder['ahead'] . ' change' . ($builder['ahead'] === 1 ? '' : 's') . ' from builder.onsloai.com to www.onsloai.com? Members will see them in a few minutes.') : 'The live site already matches the builder site. Check again and sync both sites?' ?>">
                    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                    <?= App\View\Ui::button('Update', ['type' => 'submit', 'variant' => 'primary', 'size' => 'lg', 'icon' => 'refresh']) ?>
                </form>
            <?php else: ?>
                <?= App\View\Ui::button('Update', ['variant' => 'primary', 'size' => 'lg', 'icon' => 'refresh', 'attrs' => ['disabled' => true]]) ?>
            <?php endif; ?>
        </div>

        <?php if ($builder['error'] !== null): ?>
            <div class="ui-alert ui-accent-orange"><?= App\View\Ui::icon('alert-triangle') ?><span><?= e($builder['error']) ?></span></div>
        <?php elseif (!$siteUpdate['pinIsSet']): ?>
            <div class="ui-alert ui-accent-orange"><?= App\View\Ui::icon('alert-triangle') ?><span>Create your Admin PIN on the <a class="ui-link" href="/admin?section=terminal">Terminal</a> page first. Update asks for it.</span></div>
        <?php else: ?>
            <div class="site-update-status">
                <?php if ($builder['ahead'] > 0): ?>
                    <?= App\View\Ui::badge($builder['ahead'] . ' change' . ($builder['ahead'] === 1 ? '' : 's') . ' waiting to publish', 'blue', true) ?>
                <?php else: ?>
                    <?= App\View\Ui::badge('Live site matches the builder site', 'green', true) ?>
                <?php endif; ?>
                <?php if ($builder['behind'] > 0): ?>
                    <?= App\View\Ui::badge('Builder is ' . $builder['behind'] . ' behind live; Update will sync it', 'orange') ?>
                <?php endif; ?>
                <?php if ($siteUpdate['lastUpdate'] !== null): ?>
                    <span class="field-hint">This site was last updated <?= e($siteUpdate['lastUpdate']['deployed_at']) ?> UTC (<?= e($siteUpdate['lastUpdate']['commit']) ?>).</span>
                <?php endif; ?>
            </div>
            <?php if ($builder['commits'] !== []): ?>
                <ul class="ui-list site-update-commits" aria-label="Changes waiting to publish">
                    <?php foreach ($builder['commits'] as $commit): ?>
                        <li><div class="ui-list__item">
                            <code class="site-update-sha"><?= e($commit['sha']) ?></code>
                            <span class="ui-list__main"><span class="ui-list__title"><?= e($commit['message']) ?></span><span class="ui-list__meta"><?= e($commit['author']) ?></span></span>
                            <?php if ($commit['date'] !== ''): ?><time class="ui-list__aside" datetime="<?= e($commit['date']) ?>"><?= e(App\View\Ui::ago(gmdate('Y-m-d H:i:s', (int) strtotime($commit['date'])))) ?></time><?php endif; ?>
                        </div></li>
                    <?php endforeach; ?>
                    <?php if ($builder['ahead'] > count($builder['commits'])): ?>
                        <li><div class="ui-list__item"><span class="ui-list__meta">and <?= $builder['ahead'] - count($builder['commits']) ?> more</span></div></li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>
        <?php endif; ?>
        <p class="field-hint">Nothing is overwritten by force: if the two sites conflict, nothing is published and you'll see what to do. Progress: <a class="ui-link" href="https://github.com/stephenkregg/onsloai/actions" target="_blank" rel="noopener">GitHub Actions</a>.</p>
    </section>
<?php endif; ?>

<?php $currentTheme = (new App\Services\ThemeService(app_db()))->forUser((int) $user['id']); ?>
<section class="settings-card theme-settings" aria-labelledby="appearance-title">
    <form class="settings-form" method="post" action="/settings/theme">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="return" value="/settings">
        <fieldset class="theme-choice-group">
            <legend id="appearance-title">Appearance</legend>
            <p class="field-hint">Dark is the ONSLO default. Your choice is saved to your account and applies on every device.</p>
            <div class="theme-choices">
                <?php foreach (['dark' => ['Dark', 'moon'], 'light' => ['Light', 'sun']] as $themeKey => [$themeLabel, $themeIcon]): ?>
                    <label class="theme-choice theme-choice-<?= $themeKey ?>">
                        <input type="radio" name="theme" value="<?= $themeKey ?>" data-theme-choice <?= $currentTheme === $themeKey ? 'checked' : '' ?>>
                        <span class="theme-choice-preview" aria-hidden="true"><i></i><b></b><b></b></span>
                        <span class="theme-choice-label"><?= App\View\Ui::icon($themeIcon) ?><?= $themeLabel ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <noscript><button class="button button-small" type="submit">Save appearance</button></noscript>
        </fieldset>
    </form>
</section>

<section class="settings-card">
    <form class="settings-form" method="post" action="/settings">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
        <label>
            Weather location
            <input type="text" name="weather_location" maxlength="100" value="<?= e((string) ($preferences['weather_location'] ?? '')) ?>" placeholder="City, country">
            <span class="field-hint">Leave blank to show weather for your current location automatically. The city or your approximate location is sent to Open-Meteo to look up weather.</span>
        </label>
        <label>
            Clock format
            <select name="time_format">
                <option value="24" <?= ($preferences['time_format'] ?? '12') === '24' ? 'selected' : '' ?>>24-hour</option>
                <option value="12" <?= ($preferences['time_format'] ?? '12') === '12' ? 'selected' : '' ?>>12-hour</option>
            </select>
        </label>
        <label>
            Storage display
            <select name="storage_view">
                <?php $currentStorageView = ($preferences['storage_view'] ?? 'medium') === 'grid' ? 'medium' : ($preferences['storage_view'] ?? 'medium'); ?>
                <?php foreach (['list' => 'List', 'small' => 'Thumbnail', 'medium' => 'Medium icons', 'large' => 'Large icons', 'jumbo' => 'Jumbo icons'] as $viewKey => $viewName): ?>
                    <option value="<?= $viewKey ?>" <?= $currentStorageView === $viewKey ? 'selected' : '' ?>><?= $viewName ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="button" type="submit">Save settings</button>
    </form>
</section>
