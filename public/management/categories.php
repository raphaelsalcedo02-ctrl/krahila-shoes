<?php

require_once __DIR__ . '/../../app/authorization.php';
requireManagementAccess(['admin', 'manager', 'inventory']);

require_once __DIR__ . '/../../app/management_layout.php';
require_once __DIR__ . '/../../app/demo_catalog.php';
$mappedCategories = array_column(getDemoCatalogCategories(), 'name');
require_once __DIR__ . '/../../app/supabase_client.php';

$user = getCurrentUser();
$accessToken = is_array($user) ? ($user['access_token'] ?? null) : null;
$categories = [];
$loadError = '';

if (is_string($accessToken) && $accessToken !== '') {
    try {
        $response = supabaseRequest(
            'GET',
            'categories?select=id,name,description,is_active,created_at,products!inner(id)&products.is_active=eq.true&order=id.asc',
            null,
            $accessToken,
            15
        );
        $status = (int) ($response['status'] ?? 0);
        $rows = $response['data'] ?? null;

        if ($status >= 200 && $status < 300 && is_array($rows)) {
            foreach ($rows as $row) {
                if (
                    is_array($row) &&
                    isset($row['id'], $row['name']) &&
                    is_scalar($row['id']) &&
                    is_string($row['name']) && in_array($row['name'], $mappedCategories, true)
                ) {
                    $categories[] = $row;
                }
            }
        } else {
            $loadError = 'Category records could not be loaded or are not visible.';
        }
    } catch (RuntimeException $exception) {
        $loadError = 'Category records could not be reached.';
    }
} else {
    $loadError = 'Your authenticated session could not be verified.';
}

renderManagementHeader('Categories', 'categories');

?>
<section class="dashboard-intro" aria-labelledby="categories-heading">
    <div>
        <span class="management-section-kicker">CATALOG</span>
        <h2 id="categories-heading">Category records</h2>
        <p>Categories with active products.</p>
    </div>
    <?php if ($loadError === ''): ?>
        <span class="dashboard-date"><?= count($categories) ?> record<?= count($categories) === 1 ? '' : 's' ?></span>
    <?php endif; ?>
</section>

<section class="data-notice" aria-label="Category data status">
    <span class="data-notice-mark" aria-hidden="true">i</span>
    <p><strong>Live database view.</strong> Counts include active products only. The category flag is managed separately.</p>
</section>

<?php if ($loadError !== ''): ?>
    <p class="management-error" role="alert"><?= escapeOutput($loadError) ?></p>
<?php elseif ($categories === []): ?>
    <div class="management-empty-state"><h3>No category records</h3><p>No visible category records were returned.</p></div>
<?php else: ?>
    <div class="management-table-wrap">
        <table class="management-table">
            <thead><tr><th>ID</th><th>Name</th><th>Description</th><th>Active products</th><th>Category flag</th></tr></thead>
            <tbody>
            <?php foreach ($categories as $category): ?>
                <tr>
                    <td><?= escapeOutput((string) $category['id']) ?></td>
                    <th scope="row"><?= escapeOutput((string) $category['name']) ?></th>
                    <td><?= escapeOutput(is_string($category['description'] ?? null) ? $category['description'] : '') ?></td>
                    <td><?= count($category['products']) ?></td>
                    <td><span class="management-status-badge<?= ($category['is_active'] ?? false) ? ' is-active' : '' ?>"><?= ($category['is_active'] ?? false) ? 'Active' : 'Inactive' ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php renderManagementFooter(); ?>
