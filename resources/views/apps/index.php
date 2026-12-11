<section class="page-heading">
    <div>
        <p class="eyebrow">YOUR WORKSPACE</p>
        <h1>Apps</h1>
        <p class="page-subtitle">Browse AppZone and open your installed apps.</p>
    </div>
</section>

<?php if ($flashMessage !== null): ?>
    <div class="admin-alert <?= e($flashMessage['type']) ?>" role="status"><?= e($flashMessage['message']) ?></div>
<?php endif; ?>

<section class="apps-marketplace" aria-label="AppZone marketplace">
    <div class="appzone-section-heading">
        <div><p class="eyebrow">DISCOVER</p><h2>AppZone</h2></div>
        <form class="appzone-sort" method="get" action="/apps">
            <label for="apps-search">Keyword</label>
            <input id="apps-search" type="search" name="q" value="<?= e($search) ?>" maxlength="100" placeholder="Search apps">
            <label for="apps-price">Price</label>
            <select id="apps-price" name="price">
                <option value="all" <?= $priceFilter === 'all' ? 'selected' : '' ?>>All</option>
                <option value="free" <?= $priceFilter === 'free' ? 'selected' : '' ?>>Free</option>
                <option value="paid" <?= $priceFilter === 'paid' ? 'selected' : '' ?>>Paid</option>
            </select>
            <label for="apps-sort">Sort by</label>
            <select id="apps-sort" name="sort">
                <?php foreach (['top' => 'Top rated', 'viewed' => 'Most viewed', 'purchased' => 'Most purchased', 'price-low' => 'Price: low to high', 'price-high' => 'Price: high to low', 'name' => 'Name'] as $sortKey => $sortLabel): ?>
                    <option value="<?= e($sortKey) ?>" <?= $sort === $sortKey ? 'selected' : '' ?>><?= e($sortLabel) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="button button-small" type="submit">Search</button>
        </form>
    </div>
    <?php if ($marketplaceApps === []): ?>
        <section class="appzone-empty">
            <span class="appzone-empty-icon" aria-hidden="true">▦</span>
            <h2>No apps found</h2>
            <p>Try a different keyword or price filter.</p>
        </section>
    <?php else: ?>
        <div class="appzone-grid apps-marketplace-grid">
            <?php foreach ($marketplaceApps as $item): ?>
                <?php $sectionKey = 'apps'; require dirname(__DIR__) . '/appzone/item-card.php'; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
