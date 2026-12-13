<?php

/**
 * @file plugins/generic/xmlEditor/ContractFilingRequest.php
 *
 * @class ContractFilingRequest
 *
 * @brief Validated body of POST submissions/{submissionId}/contracts.
 *
 * Kept free of PKP classes so it is testable without an OJS bootstrap.
 * Every value comes from the network and is treated as hostile: a value that
 * fails a check is refused whole, never repaired, except the two free-text
 * fields (signer name, log message), which are reduced to one plain-text line.
 */

namespace APP\plugins\generic\xmlEditor;

final class ContractFilingRequest
{
    /** Largest accepted PDF, in decoded bytes. */
    public const MAX_BYTES = 20 * 1024 * 1024;
    public const MAX_FILE_NAME_CHARS = 150;
    public const MAX_SIGNER_NAME_CHARS = 200;
    public const MAX_EMAIL_CHARS = 254;
    public const MAX_LOG_MESSAGE_CHARS = 500;
    public const PROVIDER = 'docuseal';

    /** Raw free text longer than this is refused before any processing. */
    private const MAX_RAW_TEXT_BYTES = 8192;

    private function __construct(
        public readonly string $fileName,
        public readonly string $content,
        public readonly string $sha256,
        public readonly string $signedAt,
        public readonly string $signerName,
        public readonly string $signerEmail,
        public readonly string $provider,
        public readonly int $providerSubmissionId,
        public readonly string $logMessage,
    ) {
    }

    /**
     * The longest base64 text that can still decode to $maxBytes bytes.
     */
    public static function maxEncodedLength(int $maxBytes = self::MAX_BYTES): int
    {
        return intdiv($maxBytes + 2, 3) * 4;
    }

    /**
     * @param mixed $body The decoded JSON body.
     *
     * @return array{ok: true, value: self}|array{ok: false, status: int, error: string, errorMessage: string}
     */
    public static function parse(mixed $body, int $maxBytes = self::MAX_BYTES): array
    {
        if (!is_array($body) || array_is_list($body)) {
            return self::refuse('invalid_body', 'The request body must be a JSON object.');
        }

        $fileName = $body['fileName'] ?? null;
        if (!self::isSafePdfFileName($fileName)) {
            return self::refuse('invalid_file_name', 'fileName must be a plain file name that ends with .pdf.');
        }

        $encoded = $body['contentBase64'] ?? null;
        if (!is_string($encoded) || $encoded === '') {
            return self::refuse('invalid_content', 'contentBase64 must be a base64 string.');
        }
        if (strlen($encoded) > self::maxEncodedLength($maxBytes)) {
            return self::refuse('file_too_large', "The file is larger than {$maxBytes} bytes.", 413);
        }
        if (strlen($encoded) % 4 !== 0 || preg_match('/^[A-Za-z0-9+\/]+={0,2}$/D', $encoded) !== 1) {
            return self::refuse('invalid_content', 'contentBase64 must be plain base64 without line breaks or a data: prefix.');
        }
        $content = base64_decode($encoded, true);
        if ($content === false || $content === '') {
            return self::refuse('invalid_content', 'contentBase64 could not be decoded.');
        }
        if (strlen($content) > $maxBytes) {
            return self::refuse('file_too_large', "The file is larger than {$maxBytes} bytes.", 413);
        }
        if (!str_starts_with($content, '%PDF-')) {
            return self::refuse('not_a_pdf', 'The file is not a PDF.');
        }

        $sha256 = $body['sha256'] ?? null;
        if (!is_string($sha256) || preg_match('/^[0-9a-fA-F]{64}$/D', $sha256) !== 1) {
            return self::refuse('invalid_sha256', 'sha256 must be 64 hexadecimal characters.');
        }
        $sha256 = strtolower($sha256);
        if (!hash_equals(hash('sha256', $content), $sha256)) {
            return self::refuse('sha256_mismatch', 'sha256 does not match the file content.');
        }

        $signedAt = $body['signedAt'] ?? null;
        if (!self::isIsoDate($signedAt)) {
            return self::refuse('invalid_signed_at', 'signedAt must be an ISO 8601 date or date-time.');
        }

        $signerName = self::plainTextLine($body['signerName'] ?? null);
        if ($signerName === null || $signerName === '' || mb_strlen($signerName, 'UTF-8') > self::MAX_SIGNER_NAME_CHARS) {
            return self::refuse('invalid_signer_name', 'signerName must be 1 to ' . self::MAX_SIGNER_NAME_CHARS . ' characters of text.');
        }

        $signerEmail = $body['signerEmail'] ?? null;
        if (!is_string($signerEmail)
            || strlen($signerEmail) > self::MAX_EMAIL_CHARS
            || preg_match('/[\x00-\x20\x7F]/', $signerEmail) === 1
            || filter_var($signerEmail, FILTER_VALIDATE_EMAIL) === false) {
            return self::refuse('invalid_signer_email', 'signerEmail must be a valid e-mail address.');
        }

        if (($body['provider'] ?? null) !== self::PROVIDER) {
            return self::refuse('invalid_provider', 'provider must be "' . self::PROVIDER . '".');
        }

        $providerSubmissionId = $body['providerSubmissionId'] ?? null;
        if (!is_int($providerSubmissionId) || $providerSubmissionId < 1) {
            return self::refuse('invalid_provider_submission_id', 'providerSubmissionId must be a positive integer.');
        }

        $logMessage = self::plainTextLine($body['logMessage'] ?? null);
        if ($logMessage === null || $logMessage === '' || mb_strlen($logMessage, 'UTF-8') > self::MAX_LOG_MESSAGE_CHARS) {
            return self::refuse('invalid_log_message', 'logMessage must be 1 to ' . self::MAX_LOG_MESSAGE_CHARS . ' characters of plain text.');
        }

        return [
            'ok' => true,
            'value' => new self(
                $fileName,
                $content,
                $sha256,
                $signedAt,
                $signerName,
                $signerEmail,
                self::PROVIDER,
                $providerSubmissionId,
                $logMessage,
            ),
        ];
    }

    /**
     * @return array{ok: false, status: int, error: string, errorMessage: string}
     */
    private static function refuse(string $error, string $errorMessage, int $status = 400): array
    {
        return ['ok' => false, 'status' => $status, 'error' => $error, 'errorMessage' => $errorMessage];
    }

    /**
     * A base name only: no path separator, no "..", no leading dot, no
     * control character, and ".pdf" as the last extension.
     */
    private static function isSafePdfFileName(mixed $name): bool
    {
        if (!is_string($name) || !mb_check_encoding($name, 'UTF-8')) {
            return false;
        }
        if (mb_strlen($name, 'UTF-8') > self::MAX_FILE_NAME_CHARS || str_contains($name, '..')) {
            return false;
        }
        return preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._()\-]*\.pdf$/Diu', $name) === 1;
    }

    /**
     * YYYY-MM-DD, or YYYY-MM-DDTHH:MM:SS with optional fraction and a
     * mandatory zone (Z or an offset). The calendar date must exist.
     */
    private static function isIsoDate(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        $pattern = '/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2}):(\d{2})(?:\.\d{1,9})?(?:Z|[+-](\d{2}):(\d{2})))?$/D';
        if (preg_match($pattern, $value, $m) !== 1) {
            return false;
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return false;
        }
        if (isset($m[4]) && ((int) $m[4] > 23 || (int) $m[5] > 59 || (int) $m[6] > 59)) {
            return false;
        }
        if (isset($m[7]) && ((int) $m[7] > 14 || (int) $m[8] > 59)) {
            return false;
        }
        return true;
    }

    /**
     * Reduce free text to one line of plain text: tags removed, line breaks
     * and tabs turned into spaces, control and bidi-override characters
     * removed, runs of spaces collapsed. Null when the value is not usable
     * text at all (wrong type, invalid UTF-8, absurdly long).
     */
    private static function plainTextLine(mixed $value): ?string
    {
        if (!is_string($value) || strlen($value) > self::MAX_RAW_TEXT_BYTES || !mb_check_encoding($value, 'UTF-8')) {
            return null;
        }
        // Control characters go first: strip_tags would otherwise see "<\0b>" as text.
        $text = preg_replace('/[\r\n\t\x{2028}\x{2029}]+/u', ' ', $value);
        $text = preg_replace('/[\p{Cc}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', (string) $text);
        $text = strip_tags((string) $text);
        $text = preg_replace('/[<>]/', '', $text);
        $text = preg_replace('/ {2,}/', ' ', (string) $text);
        return trim((string) $text);
    }
}
