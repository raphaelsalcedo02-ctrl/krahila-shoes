<?php

/**
 * Stores PHP session payloads in a private Supabase table.
 *
 * This is intended for stateless runtimes such as Vercel Container Functions.
 * The Supabase secret/service-role key must be supplied only through a server-side environment
 * variable. Never expose it to browser JavaScript or commit it to the repository.
 */
final class KrahilaSupabaseSessionHandler implements
    SessionHandlerInterface,
    SessionUpdateTimestampHandlerInterface
{
    private const TABLE = 'php_sessions';

    private string $restEndpoint;
    private string $apiKey;
    private int $lifetime;

    public function __construct(
        string $supabaseUrl,
        string $apiKey,
        int $lifetime
    ) {
        $scheme = parse_url($supabaseUrl, PHP_URL_SCHEME);
        $host = parse_url($supabaseUrl, PHP_URL_HOST);

        if (
            !is_string($scheme) || strtolower($scheme) !== 'https' ||
            !is_string($host) || $host === '' ||
            $apiKey === ''
        ) {
            throw new InvalidArgumentException(
                'Supabase session storage requires a valid HTTPS URL and server key.'
            );
        }

        $this->restEndpoint = rtrim($supabaseUrl, '/')
            . '/rest/v1/' . self::TABLE;
        $this->apiKey = $apiKey;
        $this->lifetime = max(300, $lifetime);
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        if (!$this->isValidSessionId($id)) {
            return false;
        }

        $query = '?session_id=eq.' . rawurlencode($id)
            . '&expires_at=gt.' . rawurlencode($this->now())
            . '&select=session_data&limit=1';
        $result = $this->request('GET', $query);

        if ($result === false) {
            return false;
        }

        $rows = $result['data'];
        if ($rows === []) {
            return '';
        }

        $payload = $rows[0]['session_data'] ?? null;
        if (!is_string($payload)) {
            return false;
        }

        $decodedPayload = base64_decode($payload, true);
        return $decodedPayload === false ? false : $decodedPayload;
    }

    public function write(string $id, string $data): bool
    {
        if (!$this->isValidSessionId($id)) {
            return false;
        }

        $payload = [[
            'session_id' => $id,
            // Base64 keeps arbitrary serialized PHP session bytes valid in JSON/text.
            'session_data' => base64_encode($data),
            'expires_at' => $this->expiresAt(),
            'updated_at' => $this->now()
        ]];

        $result = $this->request(
            'POST',
            '?on_conflict=session_id',
            $payload,
            'resolution=merge-duplicates,return=minimal'
        );

        return $result !== false;
    }

    public function destroy(string $id): bool
    {
        if (!$this->isValidSessionId($id)) {
            return false;
        }

        $result = $this->request(
            'DELETE',
            '?session_id=eq.' . rawurlencode($id)
        );

        return $result !== false;
    }

    public function gc(int $max_lifetime): int|false
    {
        $result = $this->request(
            'DELETE',
            '?expires_at=lt.' . rawurlencode($this->now()),
            null,
            'return=representation'
        );

        if ($result === false) {
            return false;
        }

        return count($result['data']);
    }

    public function validateId(string $id): bool
    {
        if (!$this->isValidSessionId($id)) {
            return false;
        }

        $query = '?session_id=eq.' . rawurlencode($id)
            . '&expires_at=gt.' . rawurlencode($this->now())
            . '&select=session_id&limit=1';
        $result = $this->request('GET', $query);

        return $result !== false && $result['data'] !== [];
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }

    private function request(
        string $method,
        string $query,
        ?array $payload = null,
        ?string $prefer = null
    ): array|false {
        if (!function_exists('curl_init')) {
            error_log('KRAHILA session store unavailable: PHP cURL extension is missing.');
            return false;
        }

        $url = $this->restEndpoint . $query;
        $headers = [
            'apikey: ' . $this->apiKey,
            'Content-Type: application/json',
            'Accept: application/json'
        ];

        // New Supabase secret keys are opaque API keys, not JWTs. Send them
        // only in the apikey header; legacy service_role keys are JWTs and
        // also need the Authorization bearer header to select service_role.
        if (strpos($this->apiKey, 'sb_secret_') !== 0) {
            $headers[] = 'Authorization: Bearer ' . $this->apiKey;
        }

        if ($prefer !== null) {
            $headers[] = 'Prefer: ' . $prefer;
        }

        $curl = curl_init($url);
        if ($curl === false) {
            error_log('KRAHILA session store could not initialize an HTTP request.');
            return false;
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ];

        if ($payload !== null) {
            $encodedPayload = json_encode($payload);
            if ($encodedPayload === false) {
                curl_close($curl);
                error_log('KRAHILA session store could not encode session data.');
                return false;
            }
            $options[CURLOPT_POSTFIELDS] = $encodedPayload;
        }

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

        if ($response === '') {
            return ['status' => $status, 'data' => []];
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            error_log('KRAHILA session store returned an invalid response.');
            return false;
        }

        return ['status' => $status, 'data' => $decoded];
    }

    private function isValidSessionId(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9,-]{1,128}$/D', $id) === 1;
    }

    private function now(): string
    {
        return gmdate('Y-m-d\TH:i:s\Z');
    }

    private function expiresAt(): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', time() + $this->lifetime);
    }
}
