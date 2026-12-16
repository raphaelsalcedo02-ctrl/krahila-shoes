<?php
declare(strict_types=1);

/**
 * CLI regression check for the KRAHILA PHP session + CSRF helpers.
 *
 * Run from the repository root:
 *   php tests/session_csrf_regression.php
 *
 * This uses an isolated temporary PHP session directory and never contacts
 * Supabase or creates a customer/staff account.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This regression check must be run from the CLI.\n");
    exit(1);
}

$sessionDirectory = sys_get_temp_dir()
    . '/krahila-session-csrf-' . bin2hex(random_bytes(6));

if (!mkdir($sessionDirectory, 0700, true) && !is_dir($sessionDirectory)) {
    throw new RuntimeException('Unable to create temporary session directory.');
}

putenv('KRAHILA_SESSION_STORE=files');
putenv('VERCEL');
ini_set('session.save_path', $sessionDirectory);

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
}

try {
    require_once __DIR__ . '/../app/session.php';
    require_once __DIR__ . '/../app/security.php';

    $token = generateCsrfToken();

    check(preg_match('/^[a-f0-9]{64}$/D', $token) === 1, 'CSRF token is 32 random bytes encoded as hex.');
    check(verifyCsrfToken($token), 'A valid token is accepted.');
    check(!verifyCsrfToken(null), 'A missing token is rejected.');
    check(!verifyCsrfToken(''), 'An empty token is rejected.');
    check(!verifyCsrfToken(substr($token, 0, -1) . ($token[-1] === '0' ? '1' : '0')), 'A modified token is rejected.');

    // Simulate the next HTTP request using the same PHP session cookie.
    $sessionId = session_id();
    session_write_close();
    session_id($sessionId);
    check(session_start(), 'The same session can be reopened.');
    check(verifyCsrfToken($token), 'The CSRF token persists across requests.');

    $_SESSION['csrf_token'] = '';
    check(!verifyCsrfToken($token), 'An empty stored token is rejected.');

    session_destroy();
    echo "PASS: KRAHILA session/CSRF regression checks\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }

    foreach (glob($sessionDirectory . '/sess_*') ?: [] as $sessionFile) {
        @unlink($sessionFile);
    }

    @rmdir($sessionDirectory);
}
