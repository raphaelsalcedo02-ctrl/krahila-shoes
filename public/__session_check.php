<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$steps = [];
$sessionId = '';
$readBack = false;
$csrfPersists = false;
$error = null;

try {
    $steps[] = 'before_session_bootstrap';
    require_once __DIR__ . '/../app/session.php';
    $steps[] = 'after_session_bootstrap';

    $sessionId = session_id();
    $steps[] = 'session_started';

    require_once __DIR__ . '/../app/security.php';
    $csrfBefore = generateCsrfToken();
    $_SESSION['__session_probe'] = 'krahila-session-probe';
    $_SESSION['__csrf_probe'] = $csrfBefore;

    $writeClosed = session_write_close();
    $steps[] = 'session_write_closed';

    session_id($sessionId);
    $readStarted = session_start();
    $steps[] = 'session_reopened';

    $readBack = ($_SESSION['__session_probe'] ?? null) === 'krahila-session-probe';
    $csrfPersists = isset($_SESSION['__csrf_probe'])
        && hash_equals($csrfBefore, (string) $_SESSION['__csrf_probe']);

    $_SESSION = [];
    session_destroy();
    $steps[] = 'session_destroyed';

    echo json_encode([
        'ok' => $readBack && $csrfPersists,
        'steps' => $steps,
        'session_started' => $readStarted ?? true,
        'session_write_closed' => $writeClosed,
        'session_id_present' => $sessionId !== '',
        'session_payload_round_trip' => $readBack,
        'csrf_token_round_trip' => $csrfPersists,
    ], JSON_PRETTY_PRINT);
} catch (Throwable $exception) {
    $error = get_class($exception);
    error_log('KRAHILA session diagnostic failed: ' . $error . ': ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'steps' => $steps,
        'error_class' => $error,
        'error_message' => $exception->getMessage(),
    ], JSON_PRETTY_PRINT);
}
