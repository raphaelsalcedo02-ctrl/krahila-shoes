<?php

require_once __DIR__ . '/../../app/authorization.php';
requireManagementAccess(['admin']);

require_once __DIR__ . '/../../app/management_layout.php';
require_once __DIR__ . '/../../app/supabase_client.php';

$user = getCurrentUser();
$accessToken = is_array($user) ? ($user['access_token'] ?? null) : null;
$profiles = [];
$loadError = '';

if (is_string($accessToken) && $accessToken !== '') {
    try {
        $response = supabaseRequest(
            'GET',
            'profiles?select=id,role,created_at&order=role.asc',
            null,
            $accessToken,
            15
        );
        $status = (int) ($response['status'] ?? 0);
        $rows = $response['data'] ?? null;

        if ($status >= 200 && $status < 300 && is_array($rows)) {
            foreach ($rows as $row) {
                if (is_array($row) && is_string($row['id'] ?? null) && is_string($row['role'] ?? null)) {
                    $profiles[] = [
                        'id' => $row['id'],
                        'role' => $row['role'],
                        'created_at' => is_string($row['created_at'] ?? null) ? $row['created_at'] : ''
                    ];
                }
            }
        } else {
            $loadError = 'Staff profiles could not be loaded or verified.';
        }
    } catch (RuntimeException $exception) {
        $loadError = 'Staff profiles could not be reached.';
    }
} else {
    $loadError = 'Your authenticated session could not be verified.';
}

renderManagementHeader('Staff', 'staff');

?>
<section class="dashboard-intro" aria-labelledby="staff-heading">
    <div><span class="management-section-kicker">SECURITY</span><h2 id="staff-heading">Staff readiness</h2><p>Read-only role assignment view.</p></div>
</section>

<section class="data-notice" aria-label="Staff security status">
    <span class="data-notice-mark" aria-hidden="true">i</span>
    <p><strong>Secure role assignment required.</strong> Create staff users in Supabase Auth, then assign roles only through an approved server/database procedure. Public registration must remain customer-only.</p>
</section>

<?php if ($loadError !== ''): ?>
    <p class="management-error" role="alert"><?= escapeOutput($loadError) ?></p>
<?php elseif ($profiles === []): ?>
    <div class="management-empty-state"><h3>No profile records</h3><p>No visible staff profile records were returned.</p></div>
<?php else: ?>
    <div class="management-table-wrap">
        <table class="management-table">
            <thead><tr><th>Profile ID</th><th>Role</th><th>Created</th></tr></thead>
            <tbody>
            <?php foreach ($profiles as $profile): ?>
                <tr>
                    <td><?= escapeOutput(substr($profile['id'], 0, 8) . '...') ?></td>
                    <td><span class="management-status-badge<?= $profile['role'] === 'customer' ? '' : ' is-active' ?>"><?= escapeOutput($profile['role']) ?></span></td>
                    <td><?= escapeOutput($profile['created_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php renderManagementFooter(); ?>
