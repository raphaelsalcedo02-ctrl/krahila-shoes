<?php

require_once __DIR__ . '/../../app/authorization.php';
requireManagementAccess(['admin', 'manager']);
require_once __DIR__ . '/../../app/management_layout.php';
require_once __DIR__ . '/../../app/supabase_client.php';
require_once __DIR__ . '/../../app/security.php';

$user = getCurrentUser();
$accessToken = is_array($user) ? ($user['access_token'] ?? null) : null;
if (!is_string($accessToken) || $accessToken === '') {
    http_response_code(403);
    exit('Your authenticated session could not be verified.');
}

$actionMessage = '';
$actionError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;
    if (!is_string($csrfToken) || !verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        $actionError = 'Invalid security token. Refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'create') {
            $name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
            $description = is_string($_POST['description'] ?? null)
                ? trim($_POST['description'])
                : '';
            if ($name === '' || strlen($name) > 100 || strlen($description) > 500) {
                http_response_code(400);
                $actionError = 'Enter a category name up to 100 characters and description up to 500 characters.';
            } else {
                try {
                    $duplicate = supabaseRequest(
                        'GET',
                        'categories?name=ilike.' . rawurlencode($name) . '&select=id&limit=1',
                        null,
                        $accessToken,
                        10
                    );
                    $duplicateRows = $duplicate['data'] ?? null;
                    if (
                        (int) ($duplicate['status'] ?? 0) < 200 ||
                        (int) ($duplicate['status'] ?? 0) >= 300 ||
                        !is_array($duplicateRows)
                    ) {
                        throw new RuntimeException('Category duplicate check failed.');
                    }
                    if ($duplicateRows !== []) {
                        http_response_code(409);
                        $actionError = 'A category with that name already exists. Review the existing record instead.';
                    } else {
                        $response = supabaseRequest(
                            'POST',
                            'categories?select=id,name,is_active',
                            [
                                'name' => $name,
                                'description' => $description !== '' ? $description : null,
                                'is_active' => false
                            ],
                            $accessToken,
                            10
                        );
                        $rows = $response['data'] ?? null;
                        $status = (int) ($response['status'] ?? 0);
                        if ($status >= 200 && $status < 300 && is_array($rows) &&
                            isset($rows[0]['id'])) {
                            header('Location: category-setup.php?created=1', true, 303);
                            exit;
                        }
                        http_response_code($status >= 400 ? $status : 502);
                        $actionError = 'Supabase did not confirm category creation.';
                    }
                } catch (RuntimeException $exception) {
                    http_response_code(502);
                    $actionError = 'The category could not be saved or verified.';
                }
            }
        } elseif ($action === 'set_status') {
            $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
            $isActive = ($_POST['is_active'] ?? '0') === '1';
            if ($categoryId === false || $categoryId <= 0) {
                http_response_code(400);
                $actionError = 'A valid category ID is required.';
            } else {
                try {
                    $response = supabaseRequest(
                        'PATCH',
                        'categories?id=eq.' . (int) $categoryId . '&select=id',
                        ['is_active' => $isActive],
                        $accessToken,
                        10
                    );
                    $rows = $response['data'] ?? null;
                    $status = (int) ($response['status'] ?? 0);
                    if ($status >= 200 && $status < 300 && is_array($rows) && $rows !== []) {
                        header('Location: category-setup.php?updated=1', true, 303);
                        exit;
                    }
                    http_response_code($status >= 400 ? $status : 502);
                    $actionError = 'The category status could not be confirmed.';
                } catch (RuntimeException $exception) {
                    http_response_code(502);
                    $actionError = 'The category status could not be saved.';
                }
            }
        } else {
            http_response_code(400);
            $actionError = 'Unsupported category action.';
        }
    }
}

if (($_GET['created'] ?? '') === '1') {
    $actionMessage = 'Category created as inactive. Verify the category is a real store category before activating it.';
} elseif (($_GET['updated'] ?? '') === '1') {
    $actionMessage = 'Category status updated.';
}

try {
    $response = supabaseRequest(
        'GET',
        'categories?select=id,name,description,is_active,created_at&order=id.asc&limit=250',
        null,
        $accessToken,
        15
    );
    $status = (int) ($response['status'] ?? 0);
    $rows = $response['data'] ?? null;
    $loadOk = $status >= 200 && $status < 300 && is_array($rows);
    $categories = $loadOk ? $rows : [];
} catch (RuntimeException $exception) {
    $loadOk = false;
    $categories = [];
}

if (!$loadOk) {
    http_response_code(503);
}

renderManagementHeader('Category Setup', 'category-setup');

?>
<section class="dashboard-intro" aria-labelledby="category-setup-heading">
    <div>
        <span class="management-section-kicker">LIVE CATALOG</span>
        <h2 id="category-setup-heading">Category setup</h2>
        <p>Create the actual shoe categories used by live product records.</p>
    </div>
</section>

<div class="data-notice" role="note">
    <span class="data-notice-mark" aria-hidden="true">i</span>
    <p>
        The original five categories are fictional demo records and remain inactive.
        Create a category that represents the real store catalogue. New categories
        start inactive and must be reviewed before activation.
    </p>
</div>

<?php if ($actionMessage !== ''): ?>
    <p class="shopping-message shopping-message-success" role="status"><?= escapeOutput($actionMessage) ?></p>
<?php endif; ?>
<?php if ($actionError !== ''): ?>
    <p class="management-error" role="alert"><?= escapeOutput($actionError) ?></p>
<?php endif; ?>

<section class="management-panel">
    <h3>Create a real category</h3>
    <form class="management-filter-form" method="POST" action="category-setup.php">
        <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
        <input type="hidden" name="action" value="create">
        <label>Category name<input name="name" maxlength="100" required placeholder="A genuine store category"></label>
        <label>Description<textarea name="description" maxlength="500" rows="3" placeholder="Describe what belongs in this category"></textarea></label>
        <button class="management-filter-submit" type="submit">Create inactive category</button>
    </form>
</section>

<section class="management-panel">
    <h3>Existing categories</h3>
    <?php if (!$loadOk): ?>
        <p class="management-error" role="alert">Category records could not be loaded from Supabase.</p>
    <?php elseif ($categories === []): ?>
        <p class="account-notice">No category records exist.</p>
    <?php else: ?>
        <div class="management-table-wrap">
            <table class="management-table">
                <thead><tr><th>Category</th><th>Description</th><th>Status</th><th>Update</th></tr></thead>
                <tbody>
                <?php foreach ($categories as $category): ?>
                    <?php
                    $categoryId = (int) ($category['id'] ?? 0);
                    $isDemo = stripos((string) ($category['description'] ?? ''), 'fictional demonstration category') === 0;
                    ?>
                    <tr>
                        <th scope="row"><?= escapeOutput((string) ($category['name'] ?? '')) ?></th>
                        <td><?= escapeOutput((string) ($category['description'] ?? '')) ?></td>
                        <td>
                            <span class="management-status-badge<?= ($category['is_active'] ?? false) ? ' is-active' : '' ?>">
                                <?= ($category['is_active'] ?? false) ? 'Active' : 'Inactive' ?>
                            </span>
                            <?= $isDemo ? '<span class="management-product-brand">Demo record</span>' : '' ?>
                        </td>
                        <td>
                            <form method="POST" action="category-setup.php">
                                <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                                <input type="hidden" name="action" value="set_status">
                                <input type="hidden" name="category_id" value="<?= $categoryId ?>">
                                <input type="hidden" name="is_active" value="<?= ($category['is_active'] ?? false) ? '0' : '1' ?>">
                                <button class="btn btn-secondary" type="submit"
                                    <?= $isDemo ? 'disabled' : '' ?>>
                                    <?= ($category['is_active'] ?? false) ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php renderManagementFooter(); ?>
