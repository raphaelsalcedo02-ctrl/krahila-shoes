<?php

if (session_status() === PHP_SESSION_NONE) {
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
    }
    $sessionStore = strtolower(trim((string) (getenv('KRAHILA_SESSION_STORE') ?: 'files')));

    if ($sessionStore === 'supabase') {
        require_once __DIR__ . '/supabase_session_handler.php';

        $supabaseConfig = require __DIR__ . '/../config/database.php';
        $supabaseUrl = getenv('SUPABASE_URL')
            ?: (string) ($supabaseConfig['url'] ?? '');
        $sessionStoreToken = (string) (getenv('SUPABASE_SESSION_STORE_TOKEN') ?: '');

        if ($sessionStoreToken === '') {
            throw new RuntimeException(
                'Persistent sessions are enabled but SUPABASE_SESSION_STORE_TOKEN is not configured.'
            );
        }

        $sessionHandler = new KrahilaSupabaseSessionHandler(
            $supabaseUrl,
            $sessionStoreToken,
            (int) ini_get('session.gc_maxlifetime')
        );

        if (!session_set_save_handler($sessionHandler, true)) {
            throw new RuntimeException('Unable to initialize persistent PHP session storage.');
        }
    } elseif ($sessionStore !== 'files') {
        throw new RuntimeException('Unsupported KRAHILA_SESSION_STORE value.');
    } elseif (getenv('VERCEL') === '1') {
        error_log(
            'KRAHILA warning: Vercel requires KRAHILA_SESSION_STORE=supabase for persistent sessions.'
        );
    }

    $httpsValue = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
    $forwardedProto = strtolower(trim(explode(',', (string) (
        $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''
    ))[0]));
    $secureCookie = getenv('VERCEL') === '1' || (
        $httpsValue !== '' &&
        $httpsValue !== 'off' &&
        $httpsValue !== '0'
    ) || $forwardedProto === 'https'
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;

    $cookieParams = session_get_cookie_params();

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $cookieParams['path'] ?: '/',
        'domain' => $cookieParams['domain'],
        'secure' => $secureCookie,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    if (!session_start()) {
        http_response_code(503);
        exit('Session service unavailable. Please try again later.');
    }
}

function authTokenExpiresAt(array $authData): ?int
{
    $expiresAt = null;

    if (isset($authData['expires_at']) && is_numeric($authData['expires_at'])) {
        $expiresAt = (int) $authData['expires_at'];
    } elseif (
        isset($authData['expires_in']) &&
        is_numeric($authData['expires_in']) &&
        (float) $authData['expires_in'] > 0
    ) {
        $expiresAt = time() + (int) ceil((float) $authData['expires_in']);
    }

    return $expiresAt !== null && $expiresAt > time()
        ? $expiresAt
        : null;
}

function storeUserTokenResponse(
    array $authData,
    ?array $existingUser = null
): bool {
    $accessToken = $authData['access_token'] ?? null;
    $expiresAt = authTokenExpiresAt($authData);

    if (!is_string($accessToken) || $accessToken === '' || $expiresAt === null) {
        return false;
    }

    $authUser = is_array($authData['user'] ?? null)
        ? $authData['user']
        : [];
    $refreshToken = $authData['refresh_token']
        ?? ($existingUser['refresh_token'] ?? null);
    $userId = $authUser['id']
        ?? ($authData['id'] ?? ($existingUser['id'] ?? null));
    $email = $authUser['email']
        ?? ($authData['email'] ?? ($existingUser['email'] ?? null));
    $userMetadata = is_array($authUser['user_metadata'] ?? null)
        ? $authUser['user_metadata']
        : [];
    $fullName = $userMetadata['full_name']
        ?? ($existingUser['full_name'] ?? null);

    $_SESSION['user'] = [
        'id' => is_string($userId) ? $userId : null,
        'email' => is_string($email) ? $email : null,
        'full_name' => is_string($fullName) ? $fullName : null,
        'access_token' => $accessToken,
        'refresh_token' => is_string($refreshToken) && $refreshToken !== ''
            ? $refreshToken
            : null,
        'expires_at' => $expiresAt,
        'role' => is_string($existingUser['role'] ?? null)
            ? strtolower(trim((string) $existingUser['role']))
            : null
    ];

    return true;
}

function createUserSession(array $userData): bool
{
    $accessToken = $userData['access_token'] ?? null;

    if (
        !is_string($accessToken) ||
        $accessToken === '' ||
        authTokenExpiresAt($userData) === null
    ) {
        return false;
    }

    if (!session_regenerate_id(true)) {
        return false;
    }

    unset($_SESSION['csrf_token']);

    if (!storeUserTokenResponse($userData)) {
        return false;
    }

    require_once __DIR__ . '/auth.php';

    $userId = $_SESSION['user']['id'];
    $role = is_string($userId)
        ? fetchSupabaseProfileRole($userId, $accessToken)
        : null;

    if ($role === null) {
        unset($_SESSION['user']['role']);
    } else {
        $_SESSION['user']['role'] = $role;
    }

    return true;
}

function refreshCurrentUserSession(): bool
{
    $currentUser = $_SESSION['user'] ?? null;
    $refreshToken = is_array($currentUser)
        ? ($currentUser['refresh_token'] ?? null)
        : null;

    if (!is_string($refreshToken) || $refreshToken === '') {
        clearLocalSession(true);
        return false;
    }

    require_once __DIR__ . '/auth.php';

    try {
        $result = refreshSupabaseSession($refreshToken);
    } catch (RuntimeException $exception) {
        error_log(
            'KRAHILA Supabase token refresh failed: ' . $exception->getMessage()
        );
        return false;
    }

    $status = (int) ($result['status'] ?? 0);
    $authData = $result['data'] ?? null;

    if ($status >= 200 && $status < 300) {
        if (
            is_array($authData) &&
            storeUserTokenResponse($authData, $currentUser)
        ) {
            return true;
        }

        error_log('KRAHILA Supabase token refresh returned an invalid response.');
        clearLocalSession(true);
        return false;
    }

    if ($status === 400 || $status === 401) {
        clearLocalSession(true);
        return false;
    }

    error_log('KRAHILA Supabase token refresh returned HTTP ' . $status . '.');
    return false;
}

function getCurrentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }

    return $_SESSION['user'];
}

function isLoggedIn(): bool
{
    $user = $_SESSION['user'] ?? null;

    if (
        !is_array($user) ||
        !is_string($user['access_token'] ?? null) ||
        $user['access_token'] === ''
    ) {
        return false;
    }

    $expiresAt = $user['expires_at'] ?? null;

    if (is_numeric($expiresAt) && (int) $expiresAt > time() + 60) {
        return true;
    }

    return refreshCurrentUserSession();
}

function clearLocalSession(bool $preserveAnonymousSession = false): void
{
    $_SESSION = [];

    if (
        $preserveAnonymousSession &&
        session_status() === PHP_SESSION_ACTIVE &&
        session_regenerate_id(true)
    ) {
        return;
    }

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();

        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax'
        ]);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function logoutUser(): void
{
    $user = $_SESSION['user'] ?? null;
    $expiresAt = is_array($user) ? ($user['expires_at'] ?? null) : null;
    $refreshToken = is_array($user)
        ? ($user['refresh_token'] ?? null)
        : null;

    if (
        is_string($refreshToken) &&
        $refreshToken !== '' &&
        (!is_numeric($expiresAt) || (int) $expiresAt <= time() + 60)
    ) {
        refreshCurrentUserSession();
        $user = $_SESSION['user'] ?? null;
    }

    $accessToken = is_array($user)
        ? ($user['access_token'] ?? null)
        : null;

    if (is_string($accessToken) && $accessToken !== '') {
        require_once __DIR__ . '/auth.php';

        try {
            $result = revokeSupabaseSession($accessToken);
            $status = (int) ($result['status'] ?? 0);

            if ($status < 200 || $status >= 300) {
                error_log(
                    'KRAHILA Supabase logout returned HTTP ' . $status . '.'
                );
            }
        } catch (RuntimeException $exception) {
            error_log(
                'KRAHILA Supabase logout failed: ' . $exception->getMessage()
            );
        }
    }

    clearLocalSession();
}
