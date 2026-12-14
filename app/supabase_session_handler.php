<?php

/**
 * PHP session handler backed by the KRAHILA Supabase Edge Function.
 * The edge function uses its platform-provided Supabase secret key, so no
 * database-admin credential is copied into Vercel or exposed to the browser.
 */
final class KrahilaSupabaseSessionHandler implements
    SessionHandlerInterface,
    SessionUpdateTimestampHandlerInterface
{
    private string $endpoint;
    private string $sessionStoreToken;
    private int $lifetime;

    public function __construct(string $supabaseUrl, string $sessionStoreToken, int $lifetime)
    {
        $scheme = parse_url($supabaseUrl, PHP_URL_SCHEME);
        $host = parse_url($supabaseUrl, PHP_URL_HOST);

        if (
            !is_string($scheme) || strtolower($scheme) !== 'https' ||
            !is_string($host) || $host === '' ||
            preg_match('/^[a-f0-9]{64}$/D', $sessionStoreToken) !== 1
        ) {
            throw new InvalidArgumentException(
                'Supabase session storage requires a valid HTTPS URL and 256-bit session-store token.'
            );
        }

        $this->endpoint = rtrim($supabaseUrl, '/') . '/functions/v1/php-session-store';
        $this->sessionStoreToken = $sessionStoreToken;
        $this->lifetime = max(300, $lifetime);
    }

    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }

    public function read(string $id): string|false
    {
        if (!$this->isValidSessionId($id)) return false;
        $result = $this->request('read', ['session_id' => $id]);
        if ($result === false) return false;

        $rows = $result['data'];
        if (!is_array($rows) || $rows === []) return '';

        $payload = $rows[0]['session_data'] ?? null;
        if (!is_string($payload)) return false;

        $decoded = base64_decode($payload, true);
        return $decoded === false ? false : $decoded;
    }

    public function write(string $id, string $data): bool
    {
        if (!$this->isValidSessionId($id)) return false;
        return $this->request('write', [
            'session_id' => $id,
            'session_data' => base64_encode($data),
            'expires_at' => $this->expiresAt(),
            'updated_at' => $this->now(),
        ]) !== false;
    }

    public function destroy(string $id): bool
    {
        if (!$this->isValidSessionId($id)) return false;
        return $this->request('destroy', ['session_id' => $id]) !== false;
    }

    public function gc(int $max_lifetime): int|false
    {
        $result = $this->request('gc');
        if ($result === false || !is_array($result['data'])) return false;
        return count($result['data']);
    }

    public function validateId(string $id): bool
    {
        if (!$this->isValidSessionId($id)) return false;
        $result = $this->request('validate', ['session_id' => $id]);
        return $result !== false && is_array($result['data']) && $result['data'] !== [];
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }

    private function request(string $operation, array $payload = []): array|false
    {
        if (!function_exists('curl_init')) {
            error_log('KRAHILA session store unavailable: PHP cURL extension is missing.');
            return false;
        }

        $encoded = json_encode(array_merge(['operation' => $operation], $payload));
        if ($encoded === false) {
            error_log('KRAHILA session store could not encode the request.');
            return false;
        }

        $curl = curl_init($this->endpoint);
        if ($curl === false) {
            error_log('KRAHILA session store could not initialize an HTTP request.');
            return false;
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-Krahila-Session-Key: ' . $this->sessionStoreToken,
            ],
            CURLOPT_POSTFIELDS => $encoded,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];

        if (!curl_setopt_array($curl, $options)) {
            curl_close($curl);
            error_log('KRAHILA session store could not configure an HTTP request.');
            return false;
        }

        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = $response === false ? curl_errno($curl) : 0;
        curl_close($curl);

        if ($response === false) {
            error_log('KRAHILA session store request failed; cURL error ' . $curlError . '.');
            return false;
        }
        if ($status < 200 || $status >= 300) {
            error_log('KRAHILA session store returned HTTP ' . $status . '.');
            return false;
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded) || !array_key_exists('data', $decoded)) {
            error_log('KRAHILA session store returned an invalid response.');
            return false;
        }
        return $decoded;
    }

    private function isValidSessionId(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9,-]{1,128}$/D', $id) === 1;
    }

    private function now(): string { return gmdate('Y-m-d\\TH:i:s\\Z'); }

    private function expiresAt(): string
    {
        return gmdate('Y-m-d\\TH:i:s\\Z', time() + $this->lifetime);
    }
}
