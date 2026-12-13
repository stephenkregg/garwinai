<section class="storage-page-heading">
    <h1>Storage</h1>
</section>

<?php if ($flashMessage !== null): ?>
    <div class="admin-alert <?= e($flashMessage['type']) ?>" role="status"><?= e($flashMessage['message']) ?></div>
<?php endif; ?>

<section class="storage-actions" aria-label="Storage actions">
    <?php if ($canWriteDrive): ?>
    <form class="storage-create-folder" method="post" action="/storage/folders">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="drive_id" value="<?= (int) $drive['id'] ?>">
        <label class="visually-hidden" for="new-folder-name">New folder name</label>
        <input id="new-folder-name" type="text" name="name" maxlength="64" pattern="[A-Za-z0-9 _-]+" placeholder="Folder name" required>
        <button class="storage-action-button" type="submit">
            <span class="storage-action-icon storage-folder-action-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M3.5 7.5h7l2 2H20a1.5 1.5 0 0 1 1.5 1.5v7a2 2 0 0 1-2 2h-15a2 2 0 0 1-2-2v-9a1.5 1.5 0 0 1 1.5-1.5Z"/><path d="M3.5 7.5V6a2 2 0 0 1 2-2h4l2 2"/></svg>
                <span class="storage-action-plus">+</span>
            </span>
            <span>New Folder</span>
        </button>
    </form>

    <?php $uploadFolder = $selectedFolder !== '' ? $selectedFolder : 'Documents'; ?>
    <form class="storage-upload-action" method="post" action="/storage/upload" enctype="multipart/form-data">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="drive_id" value="<?= (int) $drive['id'] ?>">
        <input type="hidden" name="folder" value="<?= e($uploadFolder) ?>">
        <input class="storage-upload-input" id="storage-upload-action" type="file" name="upload" required data-storage-auto-upload>
        <label class="storage-action-button" for="storage-upload-action">
            <span class="storage-action-icon storage-upload-action-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M7 2.75h7l5 5v12.5a1 1 0 0 1-1 1H7a2 2 0 0 1-2-2v-14a2.5 2.5 0 0 1 2-2.5Z"/><path d="M14 3v5h5M12 18v-7m0 0-3 3m3-3 3 3"/></svg>
            </span>
            <span>Upload</span>
        </label>
    </form>
    <?php else: ?>
        <p class="page-subtitle">You have read-only access to this drive.</p>
    <?php endif; ?>
</section>

<section class="storage-drive-panel" aria-label="Storage drives">
    <div class="storage-drive-list">
        <?php foreach ($drives as $availableDrive): ?>
            <a class="storage-drive-card <?= (int) $availableDrive['id'] === (int) $drive['id'] ? 'selected' : '' ?>" href="/storage?drive_id=<?= (int) $availableDrive['id'] ?>">
                <svg class="storage-drive-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5.5h16a1.5 1.5 0 0 1 1.5 1.5v10a2 2 0 0 1-2 2h-15a2 2 0 0 1-2-2V7A1.5 1.5 0 0 1 4 5.5Z"/><path d="M2.5 14.5h19M6 17.5h.01M10 17.5h.01"/></svg>
                <span class="storage-drive-card-title"><?= e($availableDrive['title']) ?></span>
                <span class="storage-drive-card-id"><?= e($availableDrive['drive_identifier']) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
    <div class="storage-drive-details">
        <svg class="storage-drive-icon storage-drive-icon-large" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5.5h16a1.5 1.5 0 0 1 1.5 1.5v10a2 2 0 0 1-2 2h-15a2 2 0 0 1-2-2V7A1.5 1.5 0 0 1 4 5.5Z"/><path d="M2.5 14.5h19M6 17.5h.01M10 17.5h.01"/></svg>
        <div class="storage-drive-identity">
            <?php if ($isDriveOwner): ?>
            <form class="storage-drive-rename" method="post" action="/storage/drives/rename">
                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="drive_id" value="<?= (int) $drive['id'] ?>">
                <label class="visually-hidden" for="drive-title">Drive title</label>
                <input id="drive-title" type="text" name="title" value="<?= e($drive['title']) ?>" maxlength="64" required aria-label="Drive title, editable">
                <button class="button button-small button-secondary" type="submit">Rename</button>
            </form>
            <?php else: ?>
                <h2 class="storage-drive-title"><?= e($drive['title']) ?></h2>
            <?php endif; ?>
            <strong class="storage-drive-identifier"><?= e($driveLabel) ?></strong>
            <p class="storage-drive-usage">
                <?= number_format((int) $account['used_bytes'] / 1073741824, 2) ?> GB of
                <?= number_format((int) $account['quota_bytes'] / 1073741824, 2) ?> GB used
                · includes 0.15 GB for System Files
            </p>
            <progress class="meter <?= $storagePercent >= 85 ? 'meter-warning' : '' ?>" max="100" value="<?= $storagePercent ?>" aria-label="Storage used"></progress>
        </div>
        <?php if ($canSplitDrives && count(array_filter($drives, static fn (array $candidate): bool => (int) $candidate['owner_user_id'] === (int) $drive['owner_user_id'])) < 5): ?>
            <form class="storage-split-drive" method="post" action="/storage/drives">
                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="drive_id" value="<?= (int) $drive['id'] ?>">
                <label for="storage-drive-size">Split off</label>
                <input id="storage-drive-size" type="number" name="size_gb" min="1" step="1" value="1" required>
                <span>GB</span>
                <button class="button button-small" type="submit">Add drive</button>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php if ($canManageDrive && $teamAccess !== []): ?>
    <section class="settings-card team-section" aria-label="Drive access">
        <h2>Team drive access</h2>
        <p class="page-subtitle">Choose which team members can view or edit this drive. The Host Member remains its owner.</p>
        <div class="team-member-list">
            <?php foreach ($teamAccess as $memberAccess): ?>
                <form class="team-member-row" method="post" action="/storage/drives/access">
                    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="drive_id" value="<?= (int) $drive['id'] ?>">
                    <input type="hidden" name="member_id" value="<?= (int) $memberAccess['id'] ?>">
                    <div class="team-member-details">
                        <strong><?= e($memberAccess['name']) ?></strong>
                        <span><?= e($memberAccess['email']) ?></span>
                    </div>
                    <label>
                        <span class="visually-hidden">Drive permission for <?= e($memberAccess['name']) ?></span>
                        <select name="permission">
                            <option value="none" <?= $memberAccess['permission'] === 'none' ? 'selected' : '' ?>>No access</option>
                            <option value="read" <?= $memberAccess['permission'] === 'read' ? 'selected' : '' ?>>Read only</option>
                            <option value="write" <?= $memberAccess['permission'] === 'write' ? 'selected' : '' ?>>Can edit</option>
                        </select>
                    </label>
                    <button class="button button-small button-secondary" type="submit">Save access</button>
                </form>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($storagePercent >= 85): ?>
    <dialog class="storage-warning" open aria-labelledby="storage-warning-title">
        <div class="storage-warning-icon" aria-hidden="true">!</div>
        <h2 id="storage-warning-title">You have used <?= $storagePercent ?>% of this drive</h2>
        <p>Free up space or review your plan to add more storage.</p>
        <div class="storage-warning-actions">
            <a class="button button-small" href="/billing">Add more Storage</a>
            <form method="dialog"><button class="button button-small button-secondary" type="submit">Close</button></form>
        </div>
    </dialog>
<?php endif; ?>

<section class="storage-browser">
    <nav class="storage-folder-nav" aria-label="Storage folders">
        <a class="storage-folder-link <?= $selectedFolder === '' ? 'selected' : '' ?>" href="/storage?drive_id=<?= (int) $drive['id'] ?>">My Drive</a>
        <?php foreach ($folders as $folder): ?>
            <a class="storage-folder-link <?= $selectedFolder === $folder ? 'selected' : '' ?>" href="/storage?folder=<?= rawurlencode($folder) ?>&amp;drive_id=<?= (int) $drive['id'] ?>"><?= e($folder) ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="pane-resizer" data-pane-resizer data-pane-key="storage-folders" data-pane-property="--storage-nav-width" data-pane-side="left" data-pane-default="190" data-pane-min="150" data-pane-max="320" data-pane-main-min="360" role="separator" aria-orientation="vertical" aria-label="Resize Storage folders pane" aria-valuemin="150" aria-valuemax="320" aria-valuenow="190" tabindex="0" title="Drag to resize"></div>
    <div class="storage-content">
        <div class="storage-toolbar">
            <div class="storage-breadcrumb">
                <a href="/storage?drive_id=<?= (int) $drive['id'] ?>">My Drive</a>
                <?php if ($selectedFolder !== ''): ?><span aria-hidden="true">/</span><strong><?= e($selectedFolder) ?></strong><?php endif; ?>
            </div>
            <?php if ($selectedFolder !== ''): ?>
                <form class="storage-search" method="get" action="/storage">
                    <input type="hidden" name="folder" value="<?= e($selectedFolder) ?>">
                    <input type="hidden" name="drive_id" value="<?= (int) $drive['id'] ?>">
                    <label class="visually-hidden" for="storage-search">Search storage</label>
                    <input id="storage-search" type="search" name="q" value="<?= e($searchQuery) ?>" placeholder="Search in storage">
                    <button class="button button-small" type="submit">Search</button>
                </form>
            <?php endif; ?>
            <div class="storage-view-toggle">Showing <?= e(ucfirst($storageView)) ?> view · <a href="/settings">Change in Settings</a></div>
        </div>

        <?php if ($selectedFolder === ''): ?>
            <?php if ($folders === []): ?>
                <p class="storage-empty">Your Drive is empty.</p>
            <?php else: ?>
                <div class="storage-items <?= $storageView === 'list' ? 'is-list' : 'is-grid' ?>">
                    <?php foreach ($folders as $folder): ?>
                        <a class="storage-item storage-folder-item" href="/storage?folder=<?= rawurlencode($folder) ?>&amp;drive_id=<?= (int) $drive['id'] ?>">
                            <span class="storage-item-icon" aria-hidden="true">▰</span>
                            <span class="storage-item-name"><?= e($folder) ?></span>
                            <span class="storage-item-meta">Folder</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="storage-folder-actions">
                <span>Upload to <?= e($selectedFolder) ?></span>
                <?php if ($canWriteDrive && !in_array($selectedFolder, \App\Services\StorageProvisioner::DEFAULT_FOLDERS, true) && $folderIsEmpty): ?>
                    <form method="post" action="/storage/folders/delete">
                        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="drive_id" value="<?= (int) $drive['id'] ?>">
                        <input type="hidden" name="name" value="<?= e($selectedFolder) ?>">
                        <button class="button button-small button-danger" type="submit">Delete empty folder</button>
                    </form>
                <?php endif; ?>
            </div>
            <?php if ($contents === []): ?>
                <p class="storage-empty"><?= $searchQuery !== '' ? 'No matching items.' : 'This folder is empty.' ?></p>
            <?php else: ?>
                <div class="storage-items <?= $storageView === 'list' ? 'is-list' : 'is-grid' ?>">
                    <?php foreach ($contents as $entry): ?>
                        <?php if ($entry['type'] === 'folder'): ?>
                            <div class="storage-item">
                                <span class="storage-item-icon" aria-hidden="true">▰</span>
                                <span class="storage-item-name"><?= e($entry['name']) ?></span>
                                <span class="storage-item-meta">Folder</span>
                            </div>
                        <?php else: ?>
                            <div class="storage-item">
                                <span class="storage-item-icon" aria-hidden="true">▤</span>
                                <a class="storage-item-name" href="/storage/download?folder=<?= rawurlencode($selectedFolder) ?>&amp;drive_id=<?= (int) $drive['id'] ?>&amp;file=<?= rawurlencode($entry['name']) ?>"><?= e($entry['name']) ?></a>
                                <span class="storage-item-meta"><?= number_format((int) $entry['size']) ?> bytes · <?= e(gmdate('M j, Y', (int) $entry['modified_at'])) ?></span>
                                <?php if ($canWriteDrive): ?>
                                <form method="post" action="/storage/delete" data-confirm="Delete this file?">
                                    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="drive_id" value="<?= (int) $drive['id'] ?>">
                                    <input type="hidden" name="folder" value="<?= e($selectedFolder) ?>">
                                    <input type="hidden" name="file" value="<?= e($entry['name']) ?>">
                                    <button class="icon-button storage-delete-button" type="submit" aria-label="Delete <?= e($entry['name']) ?>" title="Delete file">×</button>
                                </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<script src="/assets/js/storage.js" defer></script>
