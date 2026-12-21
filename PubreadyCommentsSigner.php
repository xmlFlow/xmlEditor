<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyCommentsSigner.php
 *
 * @class PubreadyCommentsSigner
 *
 * @brief HMAC request signing for the pubReady author-comments API
 * (pubReady docs/ojs-author-comments-contract.md §2). Pure: no PKP classes,
 * so the shared test vectors run without an OJS bootstrap.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyCommentsSigner
{
    public const SECRET_BYTES = 32;

    /**
     * The 43-character base64url secret (no padding) → the 32 key bytes, or
     * null when it is anything else. The HMAC key is the bytes, never the text.
     */
    public static function decodeSecret(string $secret): ?string
    {
        if (preg_match('/^[A-Za-z0-9_-]{43}$/D', $secret) !== 1) {
            return null;
        }
        $padded = strtr($secret, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
        $bytes = base64_decode($padded, true);
        return is_string($bytes) && strlen($bytes) === self::SECRET_BYTES ? $bytes : null;
    }

    /** Compact JSON in the fixed key order, base64url without padding (§2.3). */
    public static function actorHeader(int $ojsUserId, string $name, string $role): string
    {
        $json = json_encode(
            ['ojsUserId' => $ojsUserId, 'name' => $name, 'role' => $role],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        return self::base64Url($json);
    }

    public static function bodySha256(string $body): string
    {
        return hash('sha256', $body);
    }

    /** Six lines joined by LF, no trailing newline (§2.4). */
    public static function canonical(string $method, string $path, string $timestamp, string $nonce, string $actorHeader, string $body): string
    {
        return implode("\n", [strtoupper($method), $path, $timestamp, $nonce, $actorHeader, self::bodySha256($body)]);
    }

    public static function sign(#[\SensitiveParameter] string $keyBytes, string $canonical): string
    {
        return hash_hmac('sha256', $canonical, $keyBytes);
    }

    /** 16 random bytes as 32 lowercase hex chars; a new one for every request. */
    public static function nonce(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Every header one signed request needs. The body passed here must be the
     * exact string sent on the wire.
     *
     * @param array{ojsUserId: int, name: string, role: string} $actor
     *
     * @return array<string, string>
     */
    public static function headers(
        // Kept out of stack traces, like PubreadyCommentsConfig::$keyBytes.
        #[\SensitiveParameter]
        string $keyBytes,
        string $journalId,
        string $method,
        string $path,
        string $timestamp,
        string $nonce,
        array $actor,
        string $body
    ): array {
        $actorHeader = self::actorHeader((int) $actor['ojsUserId'], (string) $actor['name'], (string) $actor['role']);
        $headers = [
            'Accept' => 'application/json',
            'X-Pubready-Journal' => $journalId,
            'X-Pubready-Timestamp' => $timestamp,
            'X-Pubready-Nonce' => $nonce,
            'X-Pubready-Actor' => $actorHeader,
            'X-Pubready-Signature' => self::sign($keyBytes, self::canonical($method, $path, $timestamp, $nonce, $actorHeader, $body)),
        ];
        if (strtoupper($method) === 'POST') {
            $headers['Content-Type'] = 'application/json';
        }
        return $headers;
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
