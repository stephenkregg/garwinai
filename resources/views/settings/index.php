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

<?php if (($siteUpdate ?? null) !== null): $publish = $siteUpdate['status']; $pending = $publish['changed'] + $publish['added']; ?>
    <section class="settings-card site-update-card" id="site-update" aria-labelledby="site-update-title">
        <div class="site-update-head">
            <div>
                <h2 id="site-update-title" class="ui-h2">Update the live site</h2>
                <p class="field-hint">Copies this site's code to <strong>www.onsloai.com</strong>. The live site's settings, database and member files are never touched, and the previous version is saved first.</p>
            </div>
            <?php if ($publish['enabled'] && $siteUpdate['pinIsSet']): ?>
                <form method="post" action="/admin/publish" data-pin
                      data-confirm="<?= e($pending > 0 ? 'Copy ' . $pending . ' changed file' . ($pending === 1 ? '' : 's') . ' to www.onsloai.com? Members will see the changes right away.' : 'The live site already matches this site. Check again?') ?>">
                    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                    <?= App\View\Ui::button('Update', ['type' => 'submit', 'variant' => 'primary', 'size' => 'lg', 'icon' => 'refresh']) ?>
                </form>
            <?php else: ?>
                <?= App\View\Ui::button('Update', ['variant' => 'primary', 'size' => 'lg', 'icon' => 'refresh', 'attrs' => ['disabled' => true]]) ?>
            <?php endif; ?>
        </div>

        <?php if ($publish['error'] !== null): ?>
            <div class="ui-alert ui-accent-orange"><?= App\View\Ui::icon('alert-triangle') ?><span><?= e($publish['error']) ?></span></div>
        <?php elseif (!$siteUpdate['pinIsSet']): ?>
            <div class="ui-alert ui-accent-orange"><?= App\View\Ui::icon('alert-triangle') ?><span>Create your Admin PIN on the <a class="ui-link" href="/admin?section=terminal">Terminal</a> page first. Update asks for it.</span></div>
        <?php else: ?>
            <div class="site-update-status">
                <?php if ($pending > 0): ?>
                    <?= App\View\Ui::badge($pending . ' file' . ($pending === 1 ? '' : 's') . ' differ from the live site', 'blue', true) ?>
                <?php else: ?>
                    <?= App\View\Ui::badge('Live site matches this site', 'green', true) ?>
                <?php endif; ?>
                <?php if (is_array($publish['live_info']) && isset($publish['live_info']['deployed_at'])): ?>
                    <span class="field-hint">Live site last updated <?= e((string) $publish['live_info']['deployed_at']) ?> UTC.</span>
                <?php endif; ?>
            </div>
            <?php if ($publish['files'] !== []): ?>
                <ul class="ui-list site-update-commits" aria-label="Files that will be copied">
                    <?php foreach (array_slice($publish['files'], 0, 8) as $file): ?>
                        <li><div class="ui-list__item"><span class="ui-list__main"><span class="ui-list__title"><code><?= e($file) ?></code></span></span></div></li>
                    <?php endforeach; ?>
                    <?php if (count($publish['files']) > 8): ?>
                        <li><div class="ui-list__item"><span class="ui-list__meta">and <?= count($publish['files']) - 8 ?> more</span></div></li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>
            <?php if ($publish['backups'] !== []): $last = $publish['backups'][0]; ?>
                <div class="site-update-rollback">
                    <span class="field-hint">Saved before the update on <?= e($last['created']) ?> UTC<?= $last['by'] !== '' ? ' by ' . e($last['by']) : '' ?>.</span>
                    <form method="post" action="/admin/publish/rollback" data-pin data-confirm="Put back the version of www.onsloai.com from before the update on <?= e($last['created']) ?> UTC?">
                        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                        <?= App\View\Ui::button('Roll back', ['type' => 'submit', 'size' => 'sm', 'icon' => 'refresh']) ?>
                    </form>
                </div>
            <?php endif; ?>
        <?php endif; ?>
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
