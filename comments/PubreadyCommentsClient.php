<?php

/**
 * @file plugins/generic/xmlEditor/comments/PubreadyCommentsClient.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PubreadyCommentsClient
 *
 * @brief Signed server-to-server calls to pubReady's OJS comments API
 *  (contract: pubReady docs/ojs-author-comments-contract.md, v1).
 *
 *  The browser never talks to pubReady: the plugin authorises the OJS user
 *  first, then signs and sends the request itself. The secret is only ever
 *  held as raw key bytes in this object and is never logged or returned.
 */

namespace APP\plugins\generic\xmlEditor\comments;

class PubreadyCommentsClient
{
    public const API_PREFIX = '/api/ojs-plugin/v1';
    public const TIMEOUT_SECONDS = 5;
    public const EMPTY_BODY_SHA256 = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    /** Result codes of a call that never got a usable answer from pubReady. */
    public const ERROR_UNREACHABLE = 'unreachable';
    public const ERROR_INVALID_RESPONSE = 'invalid_response';
    public const ERROR_INVALID_REQUEST = 'invalid_request';

    private string $key;

    /** @var callable(): int */
    private $clock;

    /** @var callable(): string */
    private $nonce;

    /**
     * @param object $httpClient a Guzzle client (Application::get()->getHttpClient()):
     *  anything with request(string $method, string $url, array $options) returning a PSR-7 response
     * @param string $key the 32 decoded secret bytes (see decodeSecret())
     * @param ?callable $clock returns unix seconds; tests pin it
     * @param ?callable $nonce returns 32 lowercase hex chars; tests pin it
     */
    public function __construct(
        private object $httpClient,
        private string $baseUrl,
        private string $journalId,
        string $key,
        ?callable $clock = null,
        ?callable $nonce = null,
        private float $timeout = self::TIMEOUT_SECONDS
    ) {
        if (strlen($key) !== 32) {
            throw new \InvalidArgumentException('The pubReady comments key must be 32 bytes.');
        }
        $this->key = $key;
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->clock = $clock ?? fn (): int => time();
        $this->nonce = $nonce ?? fn (): string => bin2hex(random_bytes(16));
    }

    // Keep the key out of var_dump()/print_r() and error pages.
    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->baseUrl, 'journalId' => $this->journalId];
    }

    /**
     * Decode the 43-character base64url secret (no padding) into its 32 key bytes.
     * Returns null for anything else.
     */
    public static function decodeSecret(string $secret): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/D', $secret)) {
            return null;
        }
        $padded = strtr($secret, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
        $bytes = base64_decode($padded, true);
        return ($bytes !== false && strlen($bytes) === 32) ? $bytes : null;
    }

    /**
     * Actor header: base64url without padding of the compact actor JSON, keys in
     * the contract's order.
     *
     * @param array{ojsUserId: int, name: string, role: string} $actor
     */
    public static function actorHeader(array $actor): string
    {
        $json = json_encode(
            ['ojsUserId' => (int) $actor['ojsUserId'], 'name' => (string) $actor['name'], 'role' => (string) $actor['role']],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /** A POST body, encoded once; the same string is hashed and sent. */
    public static function encodeBody(array $body): string
    {
        // (object) keeps an empty body "{}" instead of "[]".
        return json_encode((object) $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function bodySha256(string $body): string
    {
        return hash('sha256', $body);
    }

    /** Six lines joined by LF, no trailing newline (contract §2.4). */
    public static function canonical(string $method, string $path, string $timestamp, string $nonce, string $actorHeader, string $body): string
    {
        return implode("\n", [strtoupper($method), $path, $timestamp, $nonce, $actorHeader, self::bodySha256($body)]);
    }

    public static function sign(string $key, string $canonical): string
    {
        return hash_hmac('sha256', $canonical, $key);
    }

    public static function isValidSubmissionId(mixed $id): bool
    {
        return is_int($id) && $id >= 1 && $id <= 2147483647;
    }

    public static function isValidCommentId(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[A-Za-z0-9-]{1,36}$/D', $id) === 1;
    }

    public static function commentsPath(int $submissionId): string
    {
        return self::API_PREFIX . '/submissions/' . $submissionId . '/comments/';
    }

    public static function commentActionPath(int $submissionId, string $commentId, string $action): string
    {
        return self::commentsPath($submissionId) . $commentId . '/' . $action . '/';
    }

    /** @return array{ok: bool, status: int, data: ?array, error: ?string} */
    public function listComments(int $submissionId, array $actor): array
    {
        if (!self::isValidSubmissionId($submissionId)) {
            return self::refused();
        }
        return $this->send('GET', self::commentsPath($submissionId), $actor, '', [200]);
    }

    /** @return array{ok: bool, status: int, data: ?array, error: ?string} */
    public function reply(int $submissionId, string $commentId, array $actor, string $content): array
    {
        if (!self::isValidSubmissionId($submissionId) || !self::isValidCommentId($commentId)) {
            return self::refused();
        }
        return $this->send('POST', self::commentActionPath($submissionId, $commentId, 'replies'), $actor, self::encodeBody(['content' => $content]), [201]);
    }

    /** @return array{ok: bool, status: int, data: ?array, error: ?string} */
    public function resolve(int $submissionId, string $commentId, array $actor, ?string $note): array
    {
        if (!self::isValidSubmissionId($submissionId) || !self::isValidCommentId($commentId)) {
            return self::refused();
        }
        $body = ($note === null || $note === '') ? [] : ['note' => $note];
        return $this->send('POST', self::commentActionPath($submissionId, $commentId, 'resolve'), $actor, self::encodeBody($body), [200]);
    }

    /** @return array{ok: bool, status: int, data: ?array, error: ?string} */
    public function reopen(int $submissionId, string $commentId, array $actor): array
    {
        if (!self::isValidSubmissionId($submissionId) || !self::isValidCommentId($commentId)) {
            return self::refused();
        }
        return $this->send('POST', self::commentActionPath($submissionId, $commentId, 'reopen'), $actor, self::encodeBody([]), [200]);
    }

    /**
     * @param int[] $okStatuses
     * @return array{ok: bool, status: int, data: ?array, error: ?string}
     */
    private function send(string $method, string $path, array $actor, string $body, array $okStatuses): array
    {
        $timestamp = (string) ($this->clock)();
        $nonce = ($this->nonce)();
        $actorHeader = self::actorHeader($actor);
        $signature = self::sign($this->key, self::canonical($method, $path, $timestamp, $nonce, $actorHeader, $body));

        $headers = [
            'Accept' => 'application/json',
            'X-Pubready-Journal' => $this->journalId,
            'X-Pubready-Timestamp' => $timestamp,
            'X-Pubready-Nonce' => $nonce,
            'X-Pubready-Actor' => $actorHeader,
            'X-Pubready-Signature' => $signature,
        ];
        $options = [
            'headers' => $headers,
            'timeout' => $this->timeout,
            'connect_timeout' => $this->timeout,
            // The plugin never follows a redirect: a 3xx is a misconfigured base URL.
            'allow_redirects' => false,
            'verify' => true,
            'http_errors' => false,
        ];
        if ($method === 'POST') {
            $headers['Content-Type'] = 'application/json';
            $options['headers'] = $headers;
            $options['body'] = $body;
        }

        try {
            $response = $this->httpClient->request($method, $this->baseUrl . $path, $options);
            $status = (int) $response->getStatusCode();
            $raw = (string) $response->getBody();
        } catch (\Throwable $e) {
            // Timeout, DNS or TLS failure. The exception text may carry the URL
            // but never the secret; it is still not passed on to the page.
            return ['ok' => false, 'status' => 0, 'data' => null, 'error' => self::ERROR_UNREACHABLE];
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || array_is_list($data) && $data !== []) {
            $data = null;
        }

        if (!in_array($status, $okStatuses, true)) {
            $error = is_array($data) && is_string($data['error'] ?? null) && preg_match('/^[a-z_]{1,64}$/', $data['error'])
                ? $data['error']
                : self::ERROR_INVALID_RESPONSE;
            return ['ok' => false, 'status' => $status, 'data' => null, 'error' => $error];
        }
        if ($data === null) {
            return ['ok' => false, 'status' => $status, 'data' => null, 'error' => self::ERROR_INVALID_RESPONSE];
        }
        return ['ok' => true, 'status' => $status, 'data' => $data, 'error' => null];
    }

    /** @return array{ok: bool, status: int, data: ?array, error: ?string} */
    private static function refused(): array
    {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => self::ERROR_INVALID_REQUEST];
    }
}
