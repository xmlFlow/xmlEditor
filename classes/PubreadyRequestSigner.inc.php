<?php

/**
 * classes/PubreadyRequestSigner.inc.php
 *
 * HMAC-SHA256 request signing for the pubReady comments API
 * (pubReady docs/ojs-author-comments-contract.md, section 2).
 *
 * Pure: no OJS classes, so the shared test vectors run under plain PHPUnit.
 * Written for the PHP 7.3 that OJS 3.3 still supports.
 */
class PubreadyRequestSigner
{
    /** SHA-256 of the empty string: the body hash of every GET. */
    public const EMPTY_BODY_SHA256 = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    /**
     * The secret as pasted by the admin: 43 chars of unpadded base64url.
     *
     * @param mixed $secret
     * @return string|null the 32 key bytes, or null when it is not a valid secret
     */
    public static function decodeSecret($secret)
    {
        if (!is_string($secret) || !preg_match('/\A[A-Za-z0-9_-]{43}\z/', $secret)) {
            return null;
        }
        $padded = strtr($secret, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
        $bytes = base64_decode($padded, true);
        if ($bytes === false || strlen($bytes) !== 32) {
            return null;
        }
        return $bytes;
    }

    /**
     * X-Pubready-Actor: base64url (no padding) of the compact actor JSON in the
     * contract's key order. pubReady signs the header verbatim, so the order
     * only matters for reproducing the test vectors.
     *
     * @return string|null null when the name is not valid UTF-8
     */
    public static function actorHeader($ojsUserId, $name, $role)
    {
        $json = json_encode(
            ['ojsUserId' => (int) $ojsUserId, 'name' => (string) $name, 'role' => (string) $role],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if ($json === false) {
            return null;
        }
        return self::base64Url($json);
    }

    /** Lowercase hex SHA-256 of the raw body bytes exactly as sent. */
    public static function bodySha256($body)
    {
        return hash('sha256', (string) $body);
    }

    /** The six lines joined with LF, no trailing newline. */
    public static function canonical($method, $path, $timestamp, $nonce, $actorHeader, $bodySha256)
    {
        return implode("\n", [
            strtoupper((string) $method),
            (string) $path,
            (string) $timestamp,
            (string) $nonce,
            (string) $actorHeader,
            (string) $bodySha256,
        ]);
    }

    /** Lowercase hex HMAC-SHA256 keyed with the 32 secret bytes. */
    public static function sign($keyBytes, $canonical)
    {
        return hash_hmac('sha256', (string) $canonical, (string) $keyBytes);
    }

    /** 16 random bytes as 32 lowercase hex chars; a new one for every request. */
    public static function newNonce()
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * The five X-Pubready-* headers of one request.
     *
     * @return array<string, string>
     */
    public static function headers($journalId, $keyBytes, $method, $path, $timestamp, $nonce, $actorHeader, $body)
    {
        $canonical = self::canonical($method, $path, $timestamp, $nonce, $actorHeader, self::bodySha256($body));
        return [
            'X-Pubready-Journal' => (string) $journalId,
            'X-Pubready-Timestamp' => (string) $timestamp,
            'X-Pubready-Nonce' => (string) $nonce,
            'X-Pubready-Actor' => (string) $actorHeader,
            'X-Pubready-Signature' => self::sign($keyBytes, $canonical),
        ];
    }

    private static function base64Url($bytes)
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
