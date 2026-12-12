<?php

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/auth.php';

function getAuthenticatedUserId(): ?string
{
    $user = getCurrentUser();
    $userId = is_array($user) ? ($user['id'] ?? null) : null;

    return is_string($userId) && $userId !== '' ? $userId : null;
}

function getAuthenticatedUserRole(): ?string
{
    static $roleCache = [];

    $user = getCurrentUser();

    if (!is_array($user)) {
        return null;
    }

    $userId = $user['id'] ?? null;
    $accessToken = $user['access_token'] ?? null;

    if (!is_string($userId) || !is_string($accessToken)) {
        return null;
    }

    $cacheKey = hash('sha256', $userId . "\0" . $accessToken);
    if (array_key_exists($cacheKey, $roleCache)) {
        $role = $roleCache[$cacheKey];
    } else {
        $role = fetchSupabaseProfileRole($userId, $accessToken);
        $roleCache[$cacheKey] = $role;
    }

    if ($role === null) {
        unset($_SESSION['user']['role']);
        return null;
    }

    $_SESSION['user']['role'] = $role;

    return $role;
}

function canAccessManagementArea(array $allowedRoles): bool
{
    $validAllowedRoles = [];

    foreach ($allowedRoles as $role) {
        if (
            is_string($role) &&
            in_array($role, krahilaRoleNames(), true)
        ) {
            $validAllowedRoles[] = $role;
        }
    }

    if ($validAllowedRoles === []) {
        return false;
    }

    $userRole = getAuthenticatedUserRole();

    return $userRole !== null &&
        in_array($userRole, $validAllowedRoles, true);
}

function requireCustomerAccess(): void
{
    if (!isLoggedIn()) {
        header('Location: login.php', true, 302);
        exit;
    }

    if (getAuthenticatedUserRole() !== 'customer') {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Customer account access could not be verified.');
    }
}

function requireManagementAccess(array $allowedRoles): void
{
    if (!isLoggedIn()) {
        $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        $publicPathMarker = '/public/';
        $publicPathPosition = strpos($scriptName, $publicPathMarker);

        $loginPath = $publicPathPosition === false
            ? '/login.php'
            : substr(
                $scriptName,
                0,
                $publicPathPosition + strlen($publicPathMarker)
            ) . 'login.php';

        header('Location: ' . $loginPath, true, 302);
        exit;
    }

    if (!canAccessManagementArea($allowedRoles)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Access denied.');
    }
}
