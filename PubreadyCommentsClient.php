<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyCommentsClient.php
 *
 * @class PubreadyCommentsClient
 *
 * @brief Signed calls to pubReady's OJS comments API (pubReady contract
 *  docs/ojs-author-comments-contract.md, v1). Free of OJS classes so it is
 *  testable without an OJS bootstrap; the HTTP call goes through a
 *  PubreadyTransport (Guzzle in OJS).
 *
 * The secret and the signature never leave this class except as the request
 * header pubReady needs; nothing here logs.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyCommentsClient
{
    public const API_PREFIX = '/api/ojs-plugin/v1';
    public const DEFAULT_TIMEOUT = 5.0;
    public const MAX_CONTENT = 5000;
    public const MAX_NOTE = 2000;

    private const EMPTY_BODY_SHA256 = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    private const MAX_ID = 2147483647;

    /** @var \Closure(): int */
    private \Closure $clock;

    /** @var \Closure(): string */
    private \Closure $nonce;

    public function __construct(
        private string $baseUrl,
        private string $journalId,
        private string $secret,
        private PubreadyTransport $transport,
        ?\Closure $clock = null,
        ?\Closure $nonce = null,
    ) {
        $this->clock = $clock ?? fn (): int => time();
        $this->nonce = $nonce ?? fn (): string => bin2hex(random_bytes(16));
    }

    public function listComments(int $submissionId, PubreadyActor $actor, float $timeout = self::DEFAULT_TIMEOUT): PubreadyResult
    {
        if (!self::isSubmissionId($submissionId)) {
            return PubreadyResult::failure(0, 'invalid_request');
        }
        return $this->call('GET', '/submissions/' . $submissionId . '/comments/', $actor, '', 200, $timeout);
    }

    public function reply(int $submissionId, string $commentId, PubreadyActor $actor, string $content): PubreadyResult
    {
        if (!self::isSubmissionId($submissionId) || !self::isCommentId($commentId)) {
            return PubreadyResult::failure(0, 'invalid_request');
        }
        if (!self::isValidText($content, self::MAX_CONTENT)) {
            return PubreadyResult::failure(0, 'invalid_content');
        }
        $body = json_encode(['content' => $content], self::JSON_FLAGS);
        return $this->call('POST', self::commentPath($submissionId, $commentId, 'replies'), $actor, $body, 201);
    }

    /** A null or empty note is "no note". */
    public function resolve(int $submissionId, string $commentId, PubreadyActor $actor, ?string $note): PubreadyResult
    {
        if (!self::isSubmissionId($submissionId) || !self::isCommentId($commentId)) {
            return PubreadyResult::failure(0, 'invalid_request');
        }
        if ($note === null || $note === '') {
            $body = '{}';
        } elseif (!self::isValidText($note, self::MAX_NOTE)) {
            return PubreadyResult::failure(0, 'invalid_note');
        } else {
            $body = json_encode(['note' => $note], self::JSON_FLAGS);
        }
        return $this->call('POST', self::commentPath($submissionId, $commentId, 'resolve'), $actor, $body, 200);
    }

    public function reopen(int $submissionId, string $commentId, PubreadyActor $actor): PubreadyResult
    {
        if (!self::isSubmissionId($submissionId) || !self::isCommentId($commentId)) {
            return PubreadyResult::failure(0, 'invalid_request');
        }
        return $this->call('POST', self::commentPath($submissionId, $commentId, 'reopen'), $actor, '{}', 200);
    }

    /**
     * The URL, headers and body of one signed request. $path is the full path
     * from /api/, with its trailing slash; it is signed exactly as sent.
     *
     * @return array{url: string, headers: array<string, string>, body: string}|null null when the settings cannot sign
     */
    public function signedRequest(string $method, string $path, PubreadyActor $actor, string $body): ?array
    {
        $key = self::decodeSecret($this->secret);
        if ($key === null || !preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $this->journalId)) {
            return null;
        }
        $timestamp = (string) ($this->clock)();
        $nonce = ($this->nonce)();
        $actorHeader = $actor->header();
        $canonical = self::canonical($method, $path, $timestamp, $nonce, $actorHeader, self::bodySha256($body));

        $headers = [
            'Accept' => 'application/json',
            'X-Pubready-Journal' => $this->journalId,
            'X-Pubready-Timestamp' => $timestamp,
            'X-Pubready-Nonce' => $nonce,
            'X-Pubready-Actor' => $actorHeader,
            'X-Pubready-Signature' => self::sign($key, $canonical),
        ];
        if ($method === 'POST') {
            $headers['Content-Type'] = 'application/json';
        }
        return ['url' => $this->baseUrl . $path, 'headers' => $headers, 'body' => $body];
    }

    /** The 32 key bytes of a base64url secret without padding; null for anything else. */
    public static function decodeSecret(string $secret): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/D', $secret)) {
            return null;
        }
        $padded = strtr($secret, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
        $bytes = base64_decode($padded, true);
        return $bytes !== false && strlen($bytes) === 32 ? $bytes : null;
    }

    public static function bodySha256(string $body): string
    {
        return $body === '' ? self::EMPTY_BODY_SHA256 : hash('sha256', $body);
    }

    /** Six lines joined with LF, no trailing newline (contract §2.4). */
    public static function canonical(string $method, string $path, string $timestamp, string $nonce, string $actorHeader, string $bodySha256): string
    {
        return implode("\n", [$method, $path, $timestamp, $nonce, $actorHeader, $bodySha256]);
    }

    public static function sign(string $keyBytes, string $canonical): string
    {
        return hash_hmac('sha256', $canonical, $keyBytes);
    }

    /**
     * 1..$max code points, at least one non-blank, no control character but
     * TAB, LF, CR; valid UTF-8. Same rule pubReady applies.
     */
    public static function isValidText(string $text, int $max): bool
    {
        if ($text === '' || !mb_check_encoding($text, 'UTF-8')) {
            return false;
        }
        if (mb_strlen($text, 'UTF-8') > $max) {
            return false;
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text)) {
            return false;
        }
        return preg_match('/\S/u', $text) === 1;
    }

    /**
     * One line for the PHP error log: what, which submission, status, error
     * code and, where it helps the admin, a hint. Never the secret, a
     * signature, a body or comment text.
     */
    public static function logLine(string $action, int $submissionId, PubreadyResult $result): string
    {
        $line = sprintf(
            'XML Editor: pubReady comments %s failed for submission %d (status %d, %s)',
            preg_replace('/[^a-z]/', '', $action),
            $submissionId,
            $result->status,
            $result->error ?? 'unknown'
        );
        if ($result->error === 'timestamp_out_of_window') {
            $line .= ' - check the server clock';
        } elseif ($result->status === 404 && $action === 'list') {
            $line .= ' - check the pubReady journal id and secret';
        } elseif ($result->error === 'not_configured') {
            $line .= ' - check the plugin settings';
        }
        return $line;
    }

    private function call(string $method, string $relativePath, PubreadyActor $actor, string $body, int $expectedStatus, float $timeout = self::DEFAULT_TIMEOUT): PubreadyResult
    {
        $request = $this->signedRequest($method, self::API_PREFIX . $relativePath, $actor, $body);
        if ($request === null) {
            return PubreadyResult::failure(0, 'not_configured');
        }
        try {
            $response = $this->transport->send($method, $request['url'], $request['headers'], $request['body'], [
                'timeout' => $timeout,
                'connect_timeout' => $timeout,
                // pubReady answers a missing trailing slash with a redirect;
                // following one could also carry the signed headers elsewhere.
                'allow_redirects' => false,
                'verify' => true,
                'http_errors' => false,
            ]);
        } catch (\Throwable $e) {
            return PubreadyResult::failure(0, 'unreachable');
        }

        $status = (int) $response['status'];
        $decoded = json_decode((string) $response['body'], true);
        $isObject = is_array($decoded) && ($decoded === [] ? trim((string) $response['body']) === '{}' : array_keys($decoded) !== range(0, count($decoded) - 1));

        if ($status === $expectedStatus) {
            return $isObject ? PubreadyResult::success($status, $decoded) : PubreadyResult::failure($status, 'invalid_response');
        }
        $code = $isObject && is_string($decoded['error'] ?? null) && preg_match('/^[a-z_]{1,64}$/D', $decoded['error'])
            ? $decoded['error']
            : 'http_error';
        return PubreadyResult::failure($status, $code);
    }

    private static function commentPath(int $submissionId, string $commentId, string $action): string
    {
        return '/submissions/' . $submissionId . '/comments/' . $commentId . '/' . $action . '/';
    }

    private static function isSubmissionId(int $id): bool
    {
        return $id >= 1 && $id <= self::MAX_ID;
    }

    private static function isCommentId(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9-]{1,36}$/D', $id) === 1;
    }
}
