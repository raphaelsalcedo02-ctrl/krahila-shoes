<?php

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/management_navigation.php';

function renderManagementHeader(string $pageTitle, string $activePage): void
{
    $user = $_SESSION['user'] ?? null;
    $email = is_array($user) && is_string($user['email'] ?? null)
        ? $user['email']
        : 'Authorized staff';
    $role = is_array($user) ? getAuthenticatedUserRole() : null;

    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="color-scheme" content="light">
        <title><?= escapeOutput($pageTitle) ?> | KRAHILA Management</title>
        <link rel="stylesheet" href="../assets/css/management.css">
    </head>
    <body class="management-body">
    <div class="management-shell">
        <aside class="management-sidebar" aria-label="Management navigation">
            <a class="management-brand" href="index.php">
                <span class="management-brand-name">KRAHILA</span>
                <span class="management-brand-caption">Management Portal</span>
            </a>

            <?php $section=null; ?>
            <nav class="management-nav">
                <?php foreach (getManagementNavigationItems($role) as $item):
                    if ($section!==$item['section']): $section=$item['section']; ?>
                    <div class="management-nav-label"><?= escapeOutput($section) ?></div>
                    <?php endif ?>
                    <?php if ($item['href'] !== null): ?>
                        <a
                            class="management-nav-item<?= $item['page'] === $activePage ? ' is-active' : '' ?>"
                            href="<?= escapeOutput($item['href']) ?>"
                            <?= $item['page'] === $activePage ? 'aria-current="page"' : '' ?>
                        >
                            <span><?= escapeOutput($item['label']) ?></span>
                        </a>
                    <?php else: ?>
                        <span
                            class="management-nav-item is-unavailable"
                            aria-disabled="true"
                            title="This area is not available yet."
                        >
                            <span><?= escapeOutput($item['label']) ?></span>
                            <span class="management-nav-status">Planned</span>
                        </span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </nav>

            <div class="management-sidebar-footer">
                <span class="management-status-dot" aria-hidden="true"></span>
                <span>Portal foundation</span>
            </div>
        </aside>

        <div class="management-main">
            <header class="management-topbar">
                <div class="management-topbar-heading">
                    <span class="management-eyebrow">KRAHILA / MANAGEMENT</span>
                    <h1><?= escapeOutput($pageTitle) ?></h1>
                </div>
                <div class="management-account">
                    <span class="management-account-email"><?= escapeOutput($email) ?></span>
                    <a class="management-store-link" href="../index.php">View storefront</a>
                    <form method="POST" action="../logout.php">
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapeOutput(generateCsrfToken()) ?>"
                        >
                        <button class="management-logout" type="submit">Log out</button>
                    </form>
                </div>
            </header>
            <main class="management-content">
    <?php
}

function renderManagementFooter(): void
{
    ?>
            </main>
            <footer class="management-footer">
                <span>&copy; <?= date('Y') ?> KRAHILA</span>
                <span>Management workspace</span>
            </footer>
        </div>
    </div>
    </body>
    </html>
    <?php
}
