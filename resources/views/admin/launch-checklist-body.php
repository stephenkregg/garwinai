<div class="launch-intro">
    <div>
        <p class="eyebrow">PLATFORM READINESS</p>
        <h2>Launch checklist</h2>
        <p>Three things must be ready to launch: Claude for the Assistant, Stripe for subscription payments, and Cloudflare R2 for User Storage Drives. Expand “How to fix” on any item that isn’t ready. Credentials are encrypted before they are stored and are never shown again.</p>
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
$launchProviderKeys = ['claude', 'stripe'];
$otherProviderKeys = array_values(array_diff(array_keys($providerDefinitions), [...$launchProviderKeys, 'cloudflare_r2']));
$renderProviderCards = static function (array $keys) use ($providerDefinitions, $providerStatuses, $csrfToken): void {
?>
<div class="provider-grid">
    <?php foreach ($keys as $providerKey): ?>
        <?php $definition = $providerDefinitions[$providerKey]; ?>
        <?php $status = $providerStatuses[$providerKey]; ?>
        <article class="provider-card">
            <div class="provider-card-heading">
                <div><p class="eyebrow">API INTEGRATION</p><h3><?= e($definition['label']) ?></h3></div>
                <span class="provider-badge <?= $status['verified_at'] !== null ? 'verified' : '' ?>">
                    <?= $status['verified_at'] !== null ? 'Verified' : ($status['configured'] ? 'Test required' : 'Not configured') ?>
                </span>
            </div>
            <?php if ($providerKey === 'stripe'): ?>
                <p class="provider-saved">Configure Stripe webhooks to send <code>customer.subscription.created</code>, <code>customer.subscription.updated</code>, <code>customer.subscription.deleted</code>, <code>checkout.session.completed</code>, <code>checkout.session.async_payment_succeeded</code>, and <code>checkout.session.expired</code>, and <code>invoice.paid</code> (records every payment and renewal in Financial) to <code><?= e(rtrim((string) \App\Support\Env::get('APP_URL', ''), '/') . '/webhooks/stripe') ?></code>. These credentials enable membership and monthly storage-package billing.</p>
            <?php endif; ?>
            <?php if ($providerKey === 'cloudflare_r2'): ?>
                <p class="provider-saved">Enter the R2 account ID, bucket name, and S3 API token access-key pair. The live test verifies read access to the selected bucket; grant object read and write permissions for User Storage Drives. This check does not switch the storage backend or migrate existing files.</p>
            <?php endif; ?>
            <?php if ($providerKey === 'claude'): ?>
                <p class="provider-saved">Enter an Anthropic API key and run the live connection test to verify Claude provider credentials. The current Assistant runtime still uses OpenAI; this checklist does not switch providers.</p>
            <?php endif; ?>
            <?php if ($providerKey === 'openai'): ?>
                <p class="provider-saved">The current Assistant runtime uses OpenAI. Configure and verify this key until Claude is integrated into the Assistant runtime.</p>
            <?php endif; ?>
            <?php if ($providerKey === 'twilio'): ?>
                <p class="provider-saved">Create a Twilio Messaging Service, add a sender, and use its Account SID, Auth Token, and Messaging Service SID for verified team phone invitations.</p>
            <?php endif; ?>
            <?php if ($providerKey === 'openai'): ?>
                <p class="provider-saved">This API powers Assistant requests. Save the API key here and run the live connection test.</p>
            <?php endif; ?>
            <?php if ($status['configured_fields'] !== []): ?>
                <p class="provider-saved">Stored fields: <?= e((string) count($status['configured_fields'])) ?> of <?= e((string) count($definition['fields'])) ?>. Secret values are hidden.</p>
            <?php endif; ?>
            <?php if ($status['last_test_message'] !== null): ?>
                <p class="provider-test-note <?= $status['verified_at'] !== null ? 'success' : 'error' ?>"><?= e($status['last_test_message']) ?></p>
            <?php endif; ?>
            <form method="post" action="/admin/integrations/save" class="provider-form">
                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="provider" value="<?= e($providerKey) ?>">
                <?php foreach ($definition['fields'] as $field => $metadata): ?>
                    <label for="<?= e($providerKey . '-' . $field) ?>"><?= e($metadata['label']) ?>
                        <input
                            id="<?= e($providerKey . '-' . $field) ?>"
                            name="<?= e($field) ?>"
                            type="<?= e($metadata['type']) ?>"
                            maxlength="4096"
                            autocomplete="<?= $metadata['type'] === 'password' ? 'new-password' : 'off' ?>"
                            placeholder="<?= isset($status['configured_fields']) && in_array($field, $status['configured_fields'], true) ? 'Leave blank to keep the stored value' : 'Enter ' . strtolower($metadata['label']) ?>"
                        >
                    </label>
                <?php endforeach; ?>
                <small class="field-hint">Blank fields keep existing credentials. Tests make a live, read-only request to <?= e($definition['label']) ?>.</small>
                <div class="provider-actions">
                    <button class="button button-secondary" type="submit" name="action" value="save">Save credentials</button>
                    <button class="button" type="submit" name="action" value="test">Save &amp; verify</button>
                </div>
            </form>
        </article>
    <?php endforeach; ?>
</div>
<?php
};
$renderProviderCards($launchProviderKeys);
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
    <summary>Other integrations <span>OpenAI, email, SMS · optional</span></summary>
    <?php $renderProviderCards($otherProviderKeys); ?>
</details>
<?php endif; ?>

<div class="launch-action-panel">
    <div>
        <p class="eyebrow">IN-APP STATUS</p>
        <h3><?= $isLaunched ? 'ONSLO AI is marked launch-ready' : 'Ready to mark the platform launch-ready?' ?></h3>
        <p>This does not deploy code, configure DNS, or activate incomplete product integrations.</p>
    </div>
    <form method="post" action="/admin/launch">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
        <button class="button" type="submit" <?= $isLaunched || count(array_filter($requirements, static fn (array $requirement): bool => $requirement['required'] && $requirement['ready'])) !== count(array_filter($requirements, static fn (array $requirement): bool => $requirement['required'])) ? 'disabled' : '' ?>>
            <?= $isLaunched ? 'Already launch-ready' : 'Launch ONSLO AI' ?>
        </button>
    </form>
</div>
