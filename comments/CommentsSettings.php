<?php

/**
 * @file plugins/generic/xmlEditor/comments/CommentsSettings.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class CommentsSettings
 *
 * @brief Rules for the three per-journal pubReady comments settings
 *  (contract §5). All three empty = the feature is off.
 */

namespace APP\plugins\generic\xmlEditor\comments;

class CommentsSettings
{
    public const BASE_URL = 'pubreadyBaseUrl';
    public const JOURNAL_ID = 'pubreadyJournalId';
    public const SECRET = 'pubreadyCommentsSecret';

    private const LOCAL_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

    /**
     * The pubReady origin without trailing slash, or null. https only; plain
     * http only for a local development install.
     */
    public static function normaliseBaseUrl(string $url): ?string
    {
        $url = trim($url, " \t");
        if (!preg_match('#^(https?)://([A-Za-z0-9.-]+|\[::1\])(?::([0-9]{1,5}))?/?$#iD', $url, $m)) {
            return null;
        }
        $scheme = strtolower($m[1]);
        $host = strtolower($m[2]);
        if ($scheme === 'http' && !in_array($host, self::LOCAL_HOSTS, true)) {
            return null;
        }
        $port = $m[3] ?? '';
        if ($port !== '' && ((int) $port < 1 || (int) $port > 65535)) {
            return null;
        }
        return $scheme . '://' . $host . ($port !== '' ? ':' . $port : '');
    }

    public static function isJournalId(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $id) === 1;
    }

    public static function isConfigured(?string $baseUrl, ?string $journalId, ?string $secret): bool
    {
        return self::normaliseBaseUrl((string) $baseUrl) !== null
            && self::isJournalId((string) $journalId)
            && PubreadyCommentsClient::decodeSecret((string) $secret) !== null;
    }

    /**
     * Names of the invalid fields; [] when the input may be saved.
     *
     * @param bool $hasStoredSecret a blank secret field keeps the stored secret
     * @return string[]
     */
    public static function validate(string $baseUrl, string $journalId, string $secret, bool $hasStoredSecret): array
    {
        $baseUrl = trim($baseUrl);
        $journalId = trim($journalId);
        if ($baseUrl === '' && $journalId === '' && $secret === '') {
            return [];
        }
        $errors = [];
        if (self::normaliseBaseUrl($baseUrl) === null) {
            $errors[] = self::BASE_URL;
        }
        if (!self::isJournalId($journalId)) {
            $errors[] = self::JOURNAL_ID;
        }
        if ($secret === '' ? !$hasStoredSecret : PubreadyCommentsClient::decodeSecret($secret) === null) {
            $errors[] = self::SECRET;
        }
        return $errors;
    }
}
