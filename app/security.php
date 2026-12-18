<?php

function generateCsrfToken(): string
{
    $sessionToken = $_SESSION['csrf_token'] ?? null;

    if (
        !is_string($sessionToken) ||
        preg_match('/^[a-f0-9]{64}$/D', $sessionToken) !== 1
    ) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(mixed $token): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? null;

    if (
        !is_string($sessionToken) ||
        preg_match('/^[a-f0-9]{64}$/D', $sessionToken) !== 1 ||
        !is_string($token) ||
        preg_match('/^[a-f0-9]{64}$/D', $token) !== 1
    ) {
        return false;
    }

    return hash_equals($sessionToken, $token);
}

function getStringInput(array $input, string $key): ?string
{
    $value = $input[$key] ?? null;

    return is_string($value) ? $value : null;
}

function escapeOutput(?string $value): string
{
    return htmlspecialchars(
        $value ?? '',
        ENT_QUOTES,
        'UTF-8'
    );
}
