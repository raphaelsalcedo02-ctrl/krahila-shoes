

<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Invalid security token. Please return to the homepage.');
}

logoutUser();

header('Location: index.php');
exit;
