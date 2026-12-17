<?php
declare(strict_types=1);

/**
 * Regression coverage for non-string CSRF inputs.
 *
 * Run from the repository root:
 *   php tests/csrf_input_type_regression.php
 *
 * This test uses an isolated local PHP session and no external services.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This regression check must be run from the CLI.\n");
    exit(1);
}

$sessionDirectory = sys_get_temp_dir()
    . '/krahila-csrf-types-' . bin2hex(random_bytes(6));

if (!mkdir($sessionDirectory, 0700, true) && !is_dir($sessionDirectory)) {
    throw new RuntimeException('Unable to create temporary session directory.');
}

ini_set('session.save_path', $sessionDirectory);

function assertCsrfInput(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }

    fwrite(STDOUT, 'PASS: ' . $message . "\n");
}

try {
    session_start();
    require_once __DIR__ . '/../app/security.php';

    $token = generateCsrfToken();
    assertCsrfInput(
        is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) === 1,
        'generated token is a 256-bit hexadecimal string'
    );
    assertCsrfInput(verifyCsrfToken($token), 'valid string token is accepted');
    assertCsrfInput(!verifyCsrfToken(null), 'null token is rejected');
    assertCsrfInput(!verifyCsrfToken(''), 'empty string token is rejected');
    assertCsrfInput(!verifyCsrfToken(123), 'integer token is rejected without a TypeError');
    assertCsrfInput(!verifyCsrfToken(['token']), 'array token is rejected without a TypeError');
    assertCsrfInput(!verifyCsrfToken((object) ['token' => 'value']), 'object token is rejected without a TypeError');

    $_SESSION['csrf_token'] = ['corrupted'];
    assertCsrfInput(!verifyCsrfToken($token), 'non-string stored session token is rejected');

    $_SESSION['csrf_token'] = '';
    assertCsrfInput(!verifyCsrfToken($token), 'empty stored session token is rejected');

    echo "PASS: KRAHILA CSRF input-type regression checks completed.\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }

    foreach (glob($sessionDirectory . '/sess_*') ?: [] as $sessionFile) {
        @unlink($sessionFile);
    }

    @rmdir($sessionDirectory);
}
