<?php

function generateCsrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(mixed $token): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? null;

    if (
        !is_string($sessionToken) ||
        $sessionToken === '' ||
        !is_string($token) ||
        $token === ''
    ) {
        return false;
    }

    return hash_equals($sessionToken, $token);
}

function escapeOutput(?string $value): string
{
    return htmlspecialchars(
        $value ?? '',
        ENT_QUOTES,
        'UTF-8'
    );
}
