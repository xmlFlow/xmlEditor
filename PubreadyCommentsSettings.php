<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyCommentsSettings.php
 *
 * @class PubreadyCommentsSettings
 *
 * @brief The three plugin settings of the pubReady comments feature
 * (contract §5): validation on save and the connection built from them.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyCommentsSettings
{
    public const BASE_URL = 'pubreadyBaseUrl';
    public const JOURNAL_ID = 'pubreadyJournalId';
    public const SECRET = 'pubreadyCommentsSecret';

    /** https origin without a trailing slash; http only for localhost. */
    public static function normalizeBaseUrl(string $url): ?string
    {
        $url = trim($url, " \t");
        if (preg_match('#^(https?)://([A-Za-z0-9.-]+|\[[0-9A-Fa-f:.]+\])(:[0-9]{1,5})?/?$#D', $url, $m) !== 1) {
            return null;
        }
        [, $scheme, $host] = $m;
        $port = $m[3] ?? '';
        // Plain http only for this machine; the same local hosts on every plugin line.
        if ($scheme === 'http' && !in_array(strtolower($host), ['localhost', '127.0.0.1', '[::1]'], true)) {
            return null;
        }
        return strtolower($scheme) . '://' . strtolower($host) . $port;
    }

    public static function validJournalId(string $journalId): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $journalId) === 1;
    }

    /** The connection, or null when the feature is off or a setting is invalid. */
    public static function config(?string $baseUrl, ?string $journalId, ?string $secret): ?PubreadyCommentsConfig
    {
        $origin = self::normalizeBaseUrl((string) $baseUrl);
        $key = PubreadyCommentsSigner::decodeSecret((string) $secret);
        if ($origin === null || !self::validJournalId((string) $journalId) || $key === null) {
            return null;
        }
        return new PubreadyCommentsConfig($origin, (string) $journalId, $key);
    }

    /**
     * The fields to flag on save. All three empty = the feature is off. A
     * blank secret keeps the stored one, so it is only required when none is.
     *
     * @return list<string>
     */
    public static function saveErrors(string $baseUrl, string $journalId, string $secret, bool $hasStoredSecret): array
    {
        if (trim($baseUrl) === '' && trim($journalId) === '' && $secret === '') {
            return [];
        }
        $errors = [];
        if (self::normalizeBaseUrl($baseUrl) === null) {
            $errors[] = self::BASE_URL;
        }
        if (!self::validJournalId(trim($journalId))) {
            $errors[] = self::JOURNAL_ID;
        }
        if ($secret === '' ? !$hasStoredSecret : PubreadyCommentsSigner::decodeSecret(trim($secret)) === null) {
            $errors[] = self::SECRET;
        }
        return $errors;
    }
}
