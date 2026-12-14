<div class="launch-intro">
    <div>
        <p class="eyebrow">PLATFORM READINESS</p>
        <h2>Launch checklist</h2>
        <p>Everything here must be ready to launch: Claude for the Assistant, Stripe for subscription payments, Resend for email, Cloudflare R2 for User Storage Drives, and a published Terms of Service and Privacy Policy (Settings → Terms &amp; Privacy). Expand “How to fix” on any item that isn’t ready. Credentials are encrypted before they are stored and are never shown again.</p>
    </div>
    <span class="launch-count"><?= e((string) count(array_filter($requirements, static fn (array $requirement): bool => $requirement['required'] && $requirement['ready']))) ?> / <?= e((string) count(array_filter($requirements, static fn (array $requirement): bool => $requirement['required']))) ?> required ready</span>
</div>

<div class="requirements-list">
    <?php foreach ($requirements as $requirement): ?>
        <div class="requirement-row">
            <span class="requirement-icon <?= $requirement['ready'] ? 'ready' : '' ?>"><?= $requirement['ready'] ? '✓' : '•' ?></span>
            <div class="requirement-copy">
                <strong><?= e($requirement['label']) ?></strong>
                <span><?= e($requirement['detail']) ?></span>
                <?php if (!$requirement['ready']): ?>
                    <details class="requirement-fix">
                        <summary>How to fix</summary>
                        <p><?= e($requirement['fix']) ?></p>
                    </details>
                <?php endif; ?>
            </div>
            <span class="requirement-status"><?= !$requirement['required'] ? 'Optional' : ($requirement['ready'] ? 'Ready' : 'Required') ?></span>
        </div>
    <?php endforeach; ?>
</div>

<?php
$launchProviderKeys = ['claude', 'stripe', 'resend'];
$otherProviderKeys = array_values(array_diff(array_keys($providerDefinitions), [...$launchProviderKeys, 'cloudflare_r2']));
$cardKeys = $launchProviderKeys;
require __DIR__ . '/provider-cards.php';
?>

<div class="launch-storage-note">
    <strong>Cloudflare R2</strong>
    <p>R2 keys are kept in the server <code>.env</code> file, not here. Check them in Terminal with <code>php bin/console storage:check-r2</code>.</p>
</div>

<details class="launch-more">
    <summary>Server health <span><?= e((string) count(array_filter($serverChecks ?? [], static fn (array $check): bool => $check['ready']))) ?> / <?= e((string) count($serverChecks ?? [])) ?> OK · does not block launch</span></summary>
    <div class="requirements-list">
        <?php foreach ($serverChecks ?? [] as $check): ?>
            <div class="requirement-row">
                <span class="requirement-icon <?= $check['ready'] ? 'ready' : '' ?>"><?= $check['ready'] ? '✓' : '•' ?></span>
                <div class="requirement-copy">
                    <strong><?= e($check['label']) ?></strong>
                    <span><?= e($check['detail']) ?></span>
                    <?php if (!$check['ready']): ?>
                        <details class="requirement-fix">
                            <summary>How to fix</summary>
                            <p><?= e($check['fix']) ?></p>
                        </details>
                    <?php endif; ?>
                </div>
                <span class="requirement-status"><?= $check['ready'] ? 'OK' : 'Check' ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</details>

<?php if ($otherProviderKeys !== []): ?>
<details class="launch-more">
    <summary>Other integrations <span>OpenAI, SMS · optional</span></summary>
    <?php $cardKeys = $otherProviderKeys; require __DIR__ . '/provider-cards.php'; ?>
</details>
<?php endif; ?>

<div class="launch-action-panel">
    <div>
        <p class="eyebrow">IN-APP STATUS</p>
        <h3><?= $isLaunched ? 'ONSLO AI is marked launch-ready' : 'Ready to mark the platform launch-ready?' ?></h3>
        <p>This does not deploy code, configure DNS, or activate incomplete product integrations.</p>
    </div>
    <form method="post" action="/admin/launch" data-pin data-confirm="Mark ONSLO AI as launched?">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
        <button class="button" type="submit" <?= $isLaunched || count(array_filter($requirements, static fn (array $requirement): bool => $requirement['required'] && $requirement['ready'])) !== count(array_filter($requirements, static fn (array $requirement): bool => $requirement['required'])) ? 'disabled' : '' ?>>
            <?= $isLaunched ? 'Already launch-ready' : 'Launch ONSLO AI' ?>
        </button>
    </form>
</div>
