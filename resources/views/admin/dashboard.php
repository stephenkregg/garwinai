<section class="page-heading">
    <div>
        <p class="eyebrow">ONSLO AI ADMINISTRATION</p>
        <h1>Admin</h1>
        <p class="page-subtitle">Run the platform: health, members, support, money, and storage.</p>
    </div>
    <span class="plan-pill"><?= icon_svg('lock', 'nav-icon') ?> Super Admin</span>
</section>

<?php if ($flashMessage !== null): ?>
    <div class="admin-alert <?= e($flashMessage['type']) ?>" role="status"><?= e($flashMessage['message']) ?></div>
<?php endif; ?>

<div class="admin-console">
    <nav class="admin-menu" aria-label="Admin menu">
        <?php foreach ($sections as $key => [$label, $iconName, $ready]): ?>
            <a href="/admin?section=<?= e($key) ?>" class="admin-menu-item<?= $section === $key ? ' active' : '' ?>"<?= $section === $key ? ' aria-current="page"' : '' ?>>
                <?= icon_svg($iconName, 'nav-icon') ?>
                <span><?= e($label) ?></span>
                <?php if ($key === 'overview' && $health !== null): ?>
                    <span class="health-dot health-<?= e($health['color']) ?>" aria-hidden="true"></span>
                <?php elseif (!$ready): ?>
                    <span class="admin-menu-soon">Soon</span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="admin-console-body">
        <?php if ($section === 'overview' && $health !== null): ?>
            <section class="admin-panel health-panel">
                <div class="health-light-wrap">
                    <span class="health-light health-<?= e($health['color']) ?>" role="img" aria-label="System health: <?= e($health['label']) ?>"></span>
                    <div>
                        <p class="eyebrow">SYSTEM HEALTH</p>
                        <h2><?= e($health['label']) ?></h2>
                        <p><?= e($health['summary']) ?></p>
                        <?php if ($health['issues'] !== []): ?>
                            <a class="button health-fix-button" href="#health-issues">Click here to fix now <span aria-hidden="true">→</span></a>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($health['issues'] !== []): ?>
                    <ul class="health-issues" id="health-issues">
                        <?php foreach ($health['issues'] as $issue): ?>
                            <?php $issueColor = App\Services\SystemHealthService::LEVELS[$issue['level']]['key']; ?>
                            <li>
                                <span class="health-dot health-<?= e($issueColor) ?>" aria-hidden="true"></span>
                                <div>
                                    <strong><?= e($issue['title']) ?></strong>
                                    <span><?= e($issue['detail']) ?></span>
                                </div>
                                <a class="text-link" href="<?= e($issue['fix_url']) ?>"<?= str_starts_with($issue['fix_url'], 'https://') ? ' target="_blank" rel="noopener"' : '' ?>>Fix</a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <details class="health-legend">
                    <summary>What the colours mean</summary>
                    <ul>
                        <li><span class="health-dot health-dark-green"></span><strong>Dark green</strong> Online and running properly.</li>
                        <li><span class="health-dot health-light-green"></span><strong>Light green</strong> Online, but something needs attention: Stripe or the Assistant not set up, or messages unread over 24 hours.</li>
                        <li><span class="health-dot health-yellow"></span><strong>Yellow</strong> Messages unread over 48 hours, the website is slow, or the domain renews within 30 days.</li>
                        <li><span class="health-dot health-orange"></span><strong>Orange</strong> Messages unread over 72 hours.</li>
                        <li><span class="health-dot health-red"></span><strong>Red</strong> Missing website files, database update needed, user storage down, critical errors, or the domain expires within 14 days.</li>
                        <li><span class="health-dot health-black"></span><strong>Black</strong> Website offline. This needs an outside uptime monitor, because a website can't report that it's offline.</li>
                    </ul>
                </details>
            </section>

            <section class="admin-summary-grid">
                <article class="admin-summary-card">
                    <span class="detail-label">Launch checklist</span>
                    <strong><?= e((string) count(array_filter($requirements, static fn (array $requirement): bool => $requirement['ready']))) ?>/<?= e((string) count($requirements)) ?></strong>
                    <a href="/admin/settings?tab=launch">Open launch checklist</a>
                </article>
                <article class="admin-summary-card">
                    <span class="detail-label">Platform status</span>
                    <strong><?= $isLaunched ? 'Launched' : 'Setting up' ?></strong>
                    <span><?= $isLaunched ? 'Marked launch-ready' : 'Finish the launch checklist' ?></span>
                </article>
                <article class="admin-summary-card">
                    <span class="detail-label">Demo users</span>
                    <strong><?= e((string) $demoUserCount) ?></strong>
                    <a href="/admin/settings?tab=demo-users">Manage demo accounts</a>
                </article>
            </section>
        <?php elseif ($section === 'settings'): ?>
            <section class="admin-panel">
                <div>
                    <p class="eyebrow">SETTINGS</p>
                    <h2>Admin settings</h2>
                    <p>Choose a group to manage.</p>
                </div>
            </section>
            <div class="admin-settings-links">
                <?php foreach ([
                    ['/admin/settings?tab=launch', 'Launch Checklist', 'Claude, Stripe, and Cloudflare R2 setup', 'admin'],
                    ['/admin/settings?tab=plans', 'Payment & Plans', 'Membership prices, storage, and team seats', 'billing'],
                    ['/admin/settings?tab=demo-users', 'Demo Users', 'Add or remove test accounts', 'users'],
                    ['/admin/appzone', 'AppZone', 'App catalog and publishing', 'appzone'],
                ] as [$href, $label, $hint, $iconName]): ?>
                    <a class="admin-settings-link" href="<?= e($href) ?>">
                        <?= icon_tile($iconName) ?>
                        <span><strong><?= e($label) ?></strong><small><?= e($hint) ?></small></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <section class="admin-panel admin-coming-soon">
                <?= icon_tile($sections[$section][1]) ?>
                <div>
                    <p class="eyebrow">COMING NEXT</p>
                    <h2><?= e($sections[$section][0]) ?></h2>
                    <p>This section is being built in the next update.</p>
                </div>
            </section>
        <?php endif; ?>
    </div>
</div>
