<?php

/**
 * @file plugins/generic/xmlEditor/ContractFilingRequest.php
 *
 * @class ContractFilingRequest
 *
 * @brief Validates the body of POST submissions/{submissionId}/contracts.
 *
 * Deliberately free of any OJS dependency so it can be tested on its own.
 * Every value is treated as hostile: nothing from the body reaches the file
 * system, the database or the activity log before it passed this class.
 */

namespace APP\plugins\generic\xmlEditor;

class ContractFilingRequest
{
    /** Largest signed PDF accepted, in bytes (20 MiB). */
    public const MAX_PDF_BYTES = 20971520;

    public const MAX_FILE_NAME_LENGTH = 255;
    public const MAX_SIGNER_NAME_LENGTH = 255;
    public const MAX_SIGNER_EMAIL_LENGTH = 255;
    public const MAX_LOG_MESSAGE_LENGTH = 500;

    public const PROVIDER = 'docuseal';

    /** library_file_settings names that mark a library file as a filed agreement. */
    public const SETTING_SHA256 = 'xmlEditorContractSha256';
    public const SETTING_SIGNED_DATE = 'xmlEditorContractSignedDate';

    private const BASE64_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';

    /**
     * Validate a decoded JSON body.
     *
     * @param mixed $body
     *
     * @return array ['ok' => true, 'value' => array] or
     *  ['ok' => false, 'status' => int, 'error' => string, 'errorMessage' => string]
     */
    public static function validate($body): array
    {
        if (!is_array($body)) {
            return self::refuse(400, 'invalid_body', 'The request body must be a JSON object.');
        }

        $fileName = self::safeFileName($body['fileName'] ?? null);
        if ($fileName === null) {
            return self::refuse(400, 'invalid_file_name', 'fileName must be a file name that ends in .pdf.');
        }

        $encoded = $body['contentBase64'] ?? null;
        if (!is_string($encoded) || $encoded === '') {
            return self::refuse(400, 'invalid_content', 'contentBase64 must be a base64 string.');
        }
        // Refuse an oversized upload before decoding it.
        if (strlen($encoded) > 4 * (int) ceil(self::MAX_PDF_BYTES / 3)) {
            return self::refuse(413, 'file_too_large', 'The signed PDF is larger than 20 MiB.');
        }
        $content = self::decodeStrictBase64($encoded);
        if ($content === null) {
            return self::refuse(400, 'invalid_content', 'contentBase64 is not valid base64.');
        }
        if (strlen($content) > self::MAX_PDF_BYTES) {
            return self::refuse(413, 'file_too_large', 'The signed PDF is larger than 20 MiB.');
        }
        if (strncmp($content, '%PDF-', 5) !== 0) {
            return self::refuse(400, 'not_a_pdf', 'The content is not a PDF file.');
        }

        $sha256 = $body['sha256'] ?? null;
        if (!is_string($sha256) || strlen($sha256) !== 64 || !ctype_xdigit($sha256)) {
            return self::refuse(400, 'invalid_sha256', 'sha256 must be 64 hexadecimal characters.');
        }
        $sha256 = strtolower($sha256);
        if (!hash_equals(hash('sha256', $content), $sha256)) {
            return self::refuse(400, 'sha256_mismatch', 'sha256 does not match the content.');
        }

        $signedAt = $body['signedAt'] ?? null;
        $signedDate = self::isoDay($signedAt);
        if ($signedDate === null) {
            return self::refuse(400, 'invalid_signed_at', 'signedAt must be an ISO 8601 date.');
        }

        $signerName = self::plainText($body['signerName'] ?? null);
        if ($signerName === null || self::length($signerName) > self::MAX_SIGNER_NAME_LENGTH) {
            return self::refuse(400, 'invalid_signer_name', 'signerName must be 1 to 255 characters of text.');
        }

        $signerEmail = $body['signerEmail'] ?? null;
        if (
            !is_string($signerEmail)
            || strlen($signerEmail) > self::MAX_SIGNER_EMAIL_LENGTH
            || filter_var($signerEmail, FILTER_VALIDATE_EMAIL) === false
        ) {
            return self::refuse(400, 'invalid_signer_email', 'signerEmail must be an e-mail address.');
        }

        if (($body['provider'] ?? null) !== self::PROVIDER) {
            return self::refuse(400, 'invalid_provider', 'provider must be "docuseal".');
        }

        $providerSubmissionId = $body['providerSubmissionId'] ?? null;
        if (!is_int($providerSubmissionId) || $providerSubmissionId < 1) {
            return self::refuse(400, 'invalid_provider_submission_id', 'providerSubmissionId must be a positive integer.');
        }

        $logMessage = self::plainText($body['logMessage'] ?? null);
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
                'signedDate' => $signedDate,
                'signerName' => $signerName,
                'signerEmail' => $signerEmail,
                'provider' => self::PROVIDER,
                'providerSubmissionId' => $providerSubmissionId,
                'logMessage' => $logMessage,
            ],
        ];
    }

    /**
     * The name the file gets on disk. Built from the submission id and the
     * verified hash only, so no client text ever becomes a path. The id keeps
     * two submissions that file the same PDF apart: deleting one library
     * file must not remove the other's.
     */
    public static function serverFileName(int $submissionId, string $sha256): string
    {
        return 'contract-' . $submissionId . '-' . $sha256 . '.pdf';
    }

    private static function refuse(int $status, string $error, string $errorMessage): array
    {
        return ['ok' => false, 'status' => $status, 'error' => $error, 'errorMessage' => $errorMessage];
    }

    /**
     * @param mixed $value
     */
    private static function safeFileName($value): ?string
    {
        if (!is_string($value) || $value === '' || !self::isCleanUtf8($value)) {
            return null;
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $value)) {
            return null;
        }
        $parts = explode('/', str_replace('\\', '/', $value));
        $base = (string) end($parts);
        $base = (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $base);
        if (strlen($base) > self::MAX_FILE_NAME_LENGTH) {
            return null;
        }
        // A stem is required, and it may not start with a dot.
        if (!preg_match('/^[A-Za-z0-9_-][A-Za-z0-9._-]*\.pdf$/i', $base)) {
            return null;
        }
        return $base;
    }

    private static function decodeStrictBase64(string $encoded): ?string
    {
        $length = strlen($encoded);
        if ($length % 4 !== 0) {
            return null;
        }
        $padding = substr($encoded, strspn($encoded, self::BASE64_ALPHABET));
        if ($padding !== '' && $padding !== '=' && $padding !== '==') {
            return null;
        }
        $decoded = base64_decode($encoded, true);
        if ($decoded === false || $decoded === '') {
            return null;
        }
        return $decoded;
    }

    /**
     * @param mixed $value
     *
     * @return string|null The calendar day (Y-m-d) as written, or null.
     */
    private static function isoDay($value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $pattern = '/^(\d{4})-(\d{2})-(\d{2})'
            . '(?:T(\d{2}):(\d{2})(?::(\d{2})(?:\.\d{1,9})?)?(?:Z|[+-]\d{2}:\d{2})?)?$/D';
        if (!preg_match($pattern, $value, $m)) {
            return null;
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        if (isset($m[4]) && ((int) $m[4] > 23 || (int) $m[5] > 59 || (int) ($m[6] ?? 0) > 59)) {
            return null;
        }
        return $m[1] . '-' . $m[2] . '-' . $m[3];
    }

    /**
     * Tags and control characters removed, whitespace collapsed.
     *
     * @param mixed $value
     *
     * @return string|null null when nothing is left.
     */
    private static function plainText($value): ?string
    {
        if (!is_string($value) || !self::isCleanUtf8($value)) {
            return null;
        }
        $text = strip_tags($value);
        $text = (string) preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+/u', ' ', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        return $text === '' ? null : $text;
    }

    private static function isCleanUtf8(string $value): bool
    {
        return preg_match('//u', $value) === 1;
    }

    private static function length(string $value): int
    {
        return (int) preg_match_all('/./us', $value);
    }
}
