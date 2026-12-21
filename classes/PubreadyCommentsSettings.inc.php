<?php

/**
 * classes/PubreadyCommentsSettings.inc.php
 *
 * Rules for the three pubReady comments settings (contract §5):
 * pubreadyBaseUrl, pubreadyJournalId, pubreadyCommentsSecret.
 *
 * Pure. Needs PubreadyRequestSigner (secret decoding).
 */
class PubreadyCommentsSettings
{
    public const FIELDS = ['pubreadyBaseUrl', 'pubreadyJournalId', 'pubreadyCommentsSecret'];

    /** Plain http is accepted only for a pubReady running on the same machine (development). */
    private const LOCAL_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

    /**
     * @param mixed $value
     * @return string|null scheme://host[:port] without trailing slash, or null
     */
    public static function normaliseBaseUrl($value)
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        // Only an origin, optionally with one trailing slash; no path, query,
        // fragment, user info or whitespace.
        if (!preg_match('#\A(https?)://([A-Za-z0-9.-]+|\[[0-9A-Fa-f:.]+\])(?::([0-9]{1,5}))?/?\z#i', $value, $m)) {
            return null;
        }
        $scheme = strtolower($m[1]);
        $host = strtolower($m[2]);
        $port = isset($m[3]) ? $m[3] : '';
        if ($port !== '' && ((int) $port < 1 || (int) $port > 65535)) {
            return null;
        }
        if ($scheme === 'http' && !in_array($host, self::LOCAL_HOSTS, true)) {
            return null;
        }
        return $scheme . '://' . $host . ($port !== '' ? ':' . $port : '');
    }

    /** @param mixed $value */
    public static function isValidJournalId($value)
    {
        return is_string($value) && (bool) preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $value);
    }

    /**
     * The stored settings, when all three are valid.
     *
     * @return array|null {baseUrl, journalId, secret}; null = the feature is off
     */
    public static function activeConfig($baseUrl, $journalId, $secret)
    {
        $origin = self::normaliseBaseUrl($baseUrl);
        if ($origin === null || !self::isValidJournalId($journalId) || PubreadyRequestSigner::decodeSecret($secret) === null) {
            return null;
        }
        return ['baseUrl' => $origin, 'journalId' => $journalId, 'secret' => $secret];
    }

    /**
     * What a settings save writes.
     *
     * Base URL and journal id both blank turns the feature off and drops the
     * stored secret too. Otherwise a blank secret field keeps the stored one.
     *
     * @param mixed $baseUrl
     * @param mixed $journalId
     * @param mixed $secretInput the password field, '' = keep
     * @param mixed $storedSecret
     * @return array {errors: array<field, localeKey>, values: array<field, string>|null}
     */
    public static function resolveSave($baseUrl, $journalId, $secretInput, $storedSecret)
    {
        $baseUrl = is_string($baseUrl) ? trim($baseUrl) : '';
        $journalId = is_string($journalId) ? trim($journalId) : '';
        $secretInput = is_string($secretInput) ? trim($secretInput) : '';

        if ($baseUrl === '' && $journalId === '') {
            return [
                'errors' => [],
                'values' => ['pubreadyBaseUrl' => '', 'pubreadyJournalId' => '', 'pubreadyCommentsSecret' => ''],
            ];
        }

        $errors = [];
        $origin = self::normaliseBaseUrl($baseUrl);
        if ($origin === null) {
            $errors['pubreadyBaseUrl'] = 'plugins.generic.xmlEditor.settings.pubready.baseUrlInvalid';
        }
        if (!self::isValidJournalId($journalId)) {
            $errors['pubreadyJournalId'] = 'plugins.generic.xmlEditor.settings.pubready.journalIdInvalid';
        }
        $secret = $secretInput !== '' ? $secretInput : $storedSecret;
        if (PubreadyRequestSigner::decodeSecret($secret) === null) {
            $errors['pubreadyCommentsSecret'] = 'plugins.generic.xmlEditor.settings.pubready.secretInvalid';
        }

        if ($errors) {
            return ['errors' => $errors, 'values' => null];
        }
        return [
            'errors' => [],
            'values' => ['pubreadyBaseUrl' => $origin, 'pubreadyJournalId' => $journalId, 'pubreadyCommentsSecret' => $secret],
        ];
    }
}
