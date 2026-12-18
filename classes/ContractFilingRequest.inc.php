<?php

/**
 * Validates the JSON body of POST submissions/{submissionId}/contracts and
 * names the stored file.
 *
 * Deliberately free of any OJS class so it can be tested with plain PHPUnit.
 * Every value is treated as hostile. A refusal never carries the file content.
 */
class ContractFilingRequest
{
    /** Largest accepted PDF: 20 MiB of decoded bytes. */
    public const MAX_BYTES = 20971520;

    public const MAX_FILE_NAME_LENGTH = 120;
    public const MAX_SIGNER_NAME_LENGTH = 200;
    public const MAX_EMAIL_LENGTH = 254;
    public const MAX_LOG_MESSAGE_LENGTH = 500;

    public const PROVIDER = 'docuseal';

    /** Prefix of the stored file name. The name is the idempotency marker. */
    public const SERVER_FILE_PREFIX = 'signed-agreement-';

    /**
     * @param mixed $body the decoded JSON body
     * @return array ['ok' => true, 'value' => array] or
     *               ['ok' => false, 'status' => int, 'error' => string, 'errorMessage' => string]
     */
    public static function validate($body)
    {
        if (!is_array($body) || empty($body)) {
            return self::refuse(400, 'invalid_body', 'The request body must be a JSON object.');
        }

        $fileName = self::safeFileName(self::field($body, 'fileName'));
        if ($fileName === null) {
            return self::refuse(400, 'invalid_file_name', 'fileName must be a file name that ends in .pdf.');
        }

        $sha256 = self::field($body, 'sha256');
        if (!is_string($sha256) || !preg_match('/\A[a-fA-F0-9]{64}\z/', $sha256)) {
            return self::refuse(400, 'invalid_sha256', 'sha256 must be 64 hexadecimal characters.');
        }
        $sha256 = strtolower($sha256);

        $encoded = self::field($body, 'contentBase64');
        if (!is_string($encoded) || $encoded === '') {
            return self::refuse(400, 'invalid_content', 'contentBase64 must be a base64 string.');
        }
        // Checked on the encoded length first, so an oversized body is never decoded.
        if (strlen($encoded) > 4 * (int) ceil(self::MAX_BYTES / 3)) {
            return self::refuse(413, 'file_too_large', 'The file is larger than 20 MiB.');
        }
        if (!self::isStrictBase64($encoded)) {
            return self::refuse(400, 'invalid_content', 'contentBase64 must be a base64 string.');
        }
        $content = base64_decode($encoded, true);
        if ($content === false || $content === '') {
            return self::refuse(400, 'invalid_content', 'contentBase64 must be a base64 string.');
        }
        if (strlen($content) > self::MAX_BYTES) {
            return self::refuse(413, 'file_too_large', 'The file is larger than 20 MiB.');
        }
        if (strncmp($content, '%PDF-', 5) !== 0) {
            return self::refuse(400, 'not_a_pdf', 'The file is not a PDF.');
        }
        if (!hash_equals(hash('sha256', $content), $sha256)) {
            return self::refuse(400, 'sha256_mismatch', 'sha256 does not match the file.');
        }

        $signedAt = self::field($body, 'signedAt');
        if (!self::isIsoDate($signedAt)) {
            return self::refuse(400, 'invalid_signed_at', 'signedAt must be an ISO 8601 date.');
        }

        $signerName = self::plainLine(self::field($body, 'signerName'));
        if ($signerName === null || self::length($signerName) > self::MAX_SIGNER_NAME_LENGTH) {
            return self::refuse(400, 'invalid_signer_name', 'signerName must be 1 to 200 characters.');
        }

        $signerEmail = self::field($body, 'signerEmail');
        if (
            !is_string($signerEmail)
            || strlen($signerEmail) > self::MAX_EMAIL_LENGTH
            || filter_var($signerEmail, FILTER_VALIDATE_EMAIL) === false
        ) {
            return self::refuse(400, 'invalid_signer_email', 'signerEmail must be an e-mail address.');
        }

        if (self::field($body, 'provider') !== self::PROVIDER) {
            return self::refuse(400, 'invalid_provider', 'provider must be docuseal.');
        }

        $providerSubmissionId = self::field($body, 'providerSubmissionId');
        if (!is_int($providerSubmissionId) || $providerSubmissionId < 1) {
            return self::refuse(400, 'invalid_provider_submission_id', 'providerSubmissionId must be a positive integer.');
        }

        $logMessage = self::plainLine(self::field($body, 'logMessage'));
        if ($logMessage === null || self::length($logMessage) > self::MAX_LOG_MESSAGE_LENGTH) {
            return self::refuse(400, 'invalid_log_message', 'logMessage must be 1 to 500 characters of plain text.');
        }

        return [
            'ok' => true,
            'value' => [
                'fileName' => $fileName,
                'content' => $content,
                'sha256' => $sha256,
                'signedAt' => $signedAt,
                'signerName' => $signerName,
                'signerEmail' => $signerEmail,
                'provider' => self::PROVIDER,
                'providerSubmissionId' => $providerSubmissionId,
                'logMessage' => $logMessage,
            ],
        ];
    }

    /**
     * Name of the stored file. It carries the submission id and the hash, so
     * the same PDF filed twice for one submission maps to the same name.
     *
     * @param int $submissionId
     * @param string $sha256 64 lower-case hexadecimal characters
     * @return string
     */
    public static function serverFileName($submissionId, $sha256)
    {
        return self::SERVER_FILE_PREFIX . (int) $submissionId . '-' . $sha256 . '.pdf';
    }

    /**
     * @param mixed $serverFileName
     * @param int $submissionId
     * @return string|null the hash when the name marks a contract filed for this submission
     */
    public static function sha256FromServerFileName($serverFileName, $submissionId)
    {
        if (!is_string($serverFileName)) {
            return null;
        }
        $pattern = '/\A' . preg_quote(self::SERVER_FILE_PREFIX, '/') . (int) $submissionId . '-([a-f0-9]{64})\.pdf\z/';
        return preg_match($pattern, $serverFileName, $m) ? $m[1] : null;
    }

    /**
     * @param mixed $signedAt a stored signedAt value
     * @return string|null YYYY-MM-DD, or null when the value is not an ISO date
     */
    public static function displayDate($signedAt)
    {
        return self::isIsoDate($signedAt) ? substr($signedAt, 0, 10) : null;
    }

    /**
     * @param mixed $value
     * @return bool
     */
    public static function isIsoDate($value)
    {
        if (!is_string($value) || strlen($value) > 40) {
            return false;
        }
        $pattern = '/\A(\d{4})-(\d{2})-(\d{2})'
            . '(?:T(\d{2}):(\d{2})(?::(\d{2})(?:\.\d{1,9})?)?(?:Z|[+-]\d{2}:\d{2})?)?\z/';
        if (!preg_match($pattern, $value, $m)) {
            return false;
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return false;
        }
        if (isset($m[4]) && ((int) $m[4] > 23 || (int) $m[5] > 59)) {
            return false;
        }
        if (isset($m[6]) && (int) $m[6] > 59) {
            return false;
        }
        return true;
    }

    /**
     * @param mixed $value
     * @return string|null a basename that ends in .pdf, or null
     */
    private static function safeFileName($value)
    {
        if (!is_string($value)) {
            return null;
        }
        // Any path is ignored, whichever separator the sender used.
        $parts = explode('/', str_replace('\\', '/', $value));
        $name = (string) end($parts);
        $name = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);
        if ($name === null) {
            return null;
        }
        $name = trim(ltrim($name, '.'));
        if (!preg_match('/\A[^.].*\.pdf\z/i', $name)) {
            return null;
        }
        if (strlen($name) > self::MAX_FILE_NAME_LENGTH) {
            return null;
        }
        return $name;
    }

    /**
     * @param string $value
     * @return bool
     */
    private static function isStrictBase64($value)
    {
        $length = strlen($value);
        if ($length % 4 !== 0) {
            return false;
        }
        $data = strspn($value, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/');
        $padding = $length - $data;
        if ($padding > 2) {
            return false;
        }
        return substr($value, $data) === str_repeat('=', $padding);
    }

    /**
     * One line of plain text: no tags, no angle brackets, no control
     * characters, whitespace collapsed.
     *
     * @param mixed $value
     * @return string|null null when nothing is left
     */
    private static function plainLine($value)
    {
        if (!is_string($value)) {
            return null;
        }
        if (function_exists('mb_check_encoding') && !mb_check_encoding($value, 'UTF-8')) {
            return null;
        }
        $text = strip_tags($value);
        $text = str_replace(['<', '>'], ' ', $text);
        $text = preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+/u', ' ', $text);
        if ($text === null) {
            return null;
        }
        $text = preg_replace('/\s+/u', ' ', $text);
        if ($text === null) {
            return null;
        }
        $text = trim($text);
        return $text === '' ? null : $text;
    }

    /**
     * @param string $value
     * @return int length in characters
     */
    private static function length($value)
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    /**
     * @param array $body
     * @param string $key
     * @return mixed
     */
    private static function field($body, $key)
    {
        return array_key_exists($key, $body) ? $body[$key] : null;
    }

    /**
     * @param int $status
     * @param string $error
     * @param string $errorMessage
     * @return array
     */
    private static function refuse($status, $error, $errorMessage)
    {
        return ['ok' => false, 'status' => $status, 'error' => $error, 'errorMessage' => $errorMessage];
    }
}
