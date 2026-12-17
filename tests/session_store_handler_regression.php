<?php
declare(strict_types=1);

/**
 * Safe configuration and input checks for the persistent session handler.
 *
 * Run from the repository root:
 *   php tests/session_store_handler_regression.php
 *
 * No session-store request is made and no database is modified.
 */

require_once __DIR__ . '/../app/supabase_session_handler.php';

function assertSessionHandler(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }

    fwrite(STDOUT, 'PASS: ' . $message . "\n");
}

function expectSessionHandlerConfigurationFailure(
    callable $callback,
    string $message
): void {
    try {
        $callback();
    } catch (InvalidArgumentException $exception) {
        assertSessionHandler(true, $message);
        return;
    }

    assertSessionHandler(false, $message);
}

$validUrl = 'https://wjcughxfejrlaxelqoqh.supabase.co';
$validToken = str_repeat('a', 64);

expectSessionHandlerConfigurationFailure(
    static fn () => new KrahilaSupabaseSessionHandler(
        'http://wjcughxfejrlaxelqoqh.supabase.co',
        $validToken,
        3600
    ),
    'session storage rejects non-HTTPS Supabase endpoints'
);

expectSessionHandlerConfigurationFailure(
    static fn () => new KrahilaSupabaseSessionHandler(
        $validUrl,
        'not-a-64-character-hex-token',
        3600
    ),
    'session storage rejects malformed application tokens'
);

expectSessionHandlerConfigurationFailure(
    static fn () => new KrahilaSupabaseSessionHandler(
        'https://',
        $validToken,
        3600
    ),
    'session storage rejects endpoints without a host'
);

$handler = new KrahilaSupabaseSessionHandler($validUrl, $validToken, 3600);

assertSessionHandler($handler->open('', 'PHPSESSID'), 'session handler opens successfully');
assertSessionHandler($handler->close(), 'session handler closes successfully');
assertSessionHandler(
    $handler->read('../invalid') === false,
    'session handler rejects path-like session identifiers without a network request'
);
assertSessionHandler(
    $handler->write('../invalid', 'payload') === false,
    'session handler rejects writes with invalid session identifiers'
);
assertSessionHandler(
    $handler->destroy('../invalid') === false,
    'session handler rejects destroy requests with invalid session identifiers'
);
assertSessionHandler(
    $handler->validateId('../invalid') === false,
    'session handler rejects validation requests with invalid session identifiers'
);

echo "PASS: KRAHILA session-store handler regression checks completed.\\n";
