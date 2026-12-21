<?php

/**
 * @file plugins/generic/xmlEditor/PubreadySettings.php
 *
 * @class PubreadySettings
 *
 * @brief Validation of the three settings that connect an OJS journal to
 *  pubReady comments: the pubReady origin, the pubReady journal id and the
 *  shared secret (pubReady contract §5). Pure, so it is tested without OJS.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadySettings
{
    public const BASE_URL = 'pubreadyBaseUrl';
    public const JOURNAL_ID = 'pubreadyJournalId';
    public const SECRET = 'pubreadyCommentsSecret';

    private const PREFIX = 'plugins.generic.xmlEditor.settings.pubready.';

    /**
     * The origin (scheme, host, optional port) without trailing slash, or
     * null. https only; plain http only for this machine, where nothing
     * crosses a network.
     */
    public static function normaliseBaseUrl(string $value): ?string
    {
        $value = trim($value, " \t");
        if (!preg_match('~^(https?)://([A-Za-z0-9.-]+|\[[0-9A-Fa-f:.]+\])(:[0-9]{1,5})?/?$~iD', $value, $m)) {
            return null;
        }
        $scheme = strtolower($m[1]);
        $host = strtolower($m[2]);
        $port = $m[3] ?? '';
        if ($host === '' || str_starts_with($host, '.') || str_ends_with($host, '.') || str_contains($host, '..')) {
            return null;
        }
        if ($port !== '' && ((int) substr($port, 1) < 1 || (int) substr($port, 1) > 65535)) {
            return null;
        }
        if ($scheme === 'http' && !in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) {
            return null;
        }
        return $scheme . '://' . $host . $port;
    }

    public static function isJournalId(string $value): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $value) === 1;
    }

    /**
     * Check a settings form submission.
     *
     * Base URL and journal id both empty = feature off; the stored secret is
     * cleared with them. A blank secret field keeps the stored secret (it is
     * never shown back), so then 'values' has no secret key.
     *
     * @return array{errors: array<string, string>, values: array<string, string>}
     */
    public static function validate(string $baseUrl, string $journalId, string $newSecret, bool $hasStoredSecret): array
    {
        $baseUrl = trim($baseUrl);
        $journalId = trim($journalId);
        $newSecret = trim($newSecret);

        if ($baseUrl === '' && $journalId === '' && $newSecret === '') {
            return ['errors' => [], 'values' => [self::BASE_URL => '', self::JOURNAL_ID => '', self::SECRET => '']];
        }

        $errors = [];
        $origin = self::normaliseBaseUrl($baseUrl);
        if ($origin === null) {
            $errors[self::BASE_URL] = self::PREFIX . 'baseUrl.invalid';
        }
        if (!self::isJournalId($journalId)) {
            $errors[self::JOURNAL_ID] = self::PREFIX . 'journalId.invalid';
        }
        if ($newSecret === '' ? !$hasStoredSecret : PubreadyCommentsClient::decodeSecret($newSecret) === null) {
            $errors[self::SECRET] = self::PREFIX . 'secret.invalid';
        }

        $values = [self::BASE_URL => (string) $origin, self::JOURNAL_ID => $journalId];
        if ($newSecret !== '') {
            $values[self::SECRET] = $newSecret;
        }
        return ['errors' => $errors, 'values' => $values];
    }

    /** True when the stored settings can sign a request. */
    public static function isConfigured(?string $baseUrl, ?string $journalId, ?string $secret): bool
    {
        return self::normaliseBaseUrl((string) $baseUrl) !== null
            && self::isJournalId((string) $journalId)
            && PubreadyCommentsClient::decodeSecret((string) $secret) !== null;
    }
}
