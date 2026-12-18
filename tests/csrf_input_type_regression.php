<?php
declare(strict_types=1);

/**
 * Regression coverage for CSRF token generation and malformed request input.
 *
 * Run from the repository root:
 *   php tests/csrf_input_type_regression.php
 *
 * Uses an isolated local PHP session and no external services.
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

    assertCsrfInput(
        getStringInput(['email' => 'person@example.com'], 'email') === 'person@example.com',
        'string form fields are read unchanged'
    );
    assertCsrfInput(
        getStringInput([], 'email') === null,
        'missing form fields return null'
    );
    assertCsrfInput(
        getStringInput(['email' => ['person@example.com']], 'email') === null,
        'array form fields are rejected without a TypeError'
    );
    assertCsrfInput(
        getStringInput(['email' => 123], 'email') === null,
        'numeric form fields are rejected without a TypeError'
    );
    assertCsrfInput(
        getStringInput(['email' => (object) ['value' => 'person@example.com']], 'email') === null,
        'object form fields are rejected without a TypeError'
    );

    $token = generateCsrfToken();
    assertCsrfInput(
        is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) === 1,
        'generated token is a 256-bit hexadecimal string'
    );
    assertCsrfInput(verifyCsrfToken($token), 'valid token is accepted');
    assertCsrfInput(!verifyCsrfToken(null), 'null token is rejected');
    assertCsrfInput(!verifyCsrfToken(''), 'empty token is rejected');
    assertCsrfInput(!verifyCsrfToken(123), 'integer token is rejected without a TypeError');
    assertCsrfInput(!verifyCsrfToken(['token']), 'array token is rejected without a TypeError');
    assertCsrfInput(
        !verifyCsrfToken((object) ['token' => 'value']),
        'object token is rejected without a TypeError'
    );
    assertCsrfInput(
        !verifyCsrfToken(str_repeat('a', 63)),
        'wrong-length string token is rejected'
    );

    $_SESSION['csrf_token'] = ['corrupted'];
    assertCsrfInput(
        !verifyCsrfToken($token),
        'non-string stored session token is rejected'
    );
    $recoveredToken = generateCsrfToken();
    assertCsrfInput(
        is_string($recoveredToken) &&
        preg_match('/^[a-f0-9]{64}$/D', $recoveredToken) === 1,
        'token generation repairs a corrupted session value'
    );
    assertCsrfInput(
        verifyCsrfToken($recoveredToken),
        'repaired session token validates successfully'
    );

    $_SESSION['csrf_token'] = 'weak-token';
    assertCsrfInput(
        !verifyCsrfToken('weak-token'),
        'malformed stored token is rejected even when submitted unchanged'
    );
    $rotatedToken = generateCsrfToken();
    assertCsrfInput(
        $rotatedToken !== 'weak-token' && verifyCsrfToken($rotatedToken),
        'token generation replaces a malformed stored token'
    );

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
