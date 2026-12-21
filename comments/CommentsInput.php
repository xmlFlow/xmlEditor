<?php

/**
 * @file plugins/generic/xmlEditor/comments/CommentsInput.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class CommentsInput
 *
 * @brief Input rules of the pubReady comments contract (§1, §3.3, §3.4),
 *  checked before any call so a bad form value never reaches pubReady.
 */

namespace APP\plugins\generic\xmlEditor\comments;

class CommentsInput
{
    public const MAX_CONTENT = 5000;
    public const MAX_NOTE = 2000;

    // C0 controls except TAB, LF, CR, plus DEL.
    private const FORBIDDEN_CONTROL = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/';

    /** @return array{ok: true, value: string}|array{ok: false, error: string} */
    public static function content(mixed $value): array
    {
        return self::text($value, self::MAX_CONTENT)
            ? ['ok' => true, 'value' => $value]
            : ['ok' => false, 'error' => 'invalid_content'];
    }

    /** @return array{ok: true, value: ?string}|array{ok: false, error: string} */
    public static function note(mixed $value): array
    {
        if ($value === null || $value === '') {
            return ['ok' => true, 'value' => null];
        }
        return self::text($value, self::MAX_NOTE)
            ? ['ok' => true, 'value' => $value]
            : ['ok' => false, 'error' => 'invalid_note'];
    }

    public static function isCommentId(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9-]{1,36}$/D', $value) === 1;
    }

    /** The submission id from a path segment, or null unless canonical decimal 1…2147483647. */
    public static function submissionId(mixed $value): ?int
    {
        if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,9}$/D', $value)) {
            return null;
        }
        $id = (int) $value;
        return $id <= 2147483647 ? $id : null;
    }

    private static function text(mixed $value, int $max): bool
    {
        if (!is_string($value) || $value === '' || !mb_check_encoding($value, 'UTF-8')) {
            return false;
        }
        if (preg_match(self::FORBIDDEN_CONTROL, $value) || mb_strlen($value, 'UTF-8') > $max) {
            return false;
        }
        // At least one character outside the whitespace JavaScript's trim()
        // removes, so the plugin refuses what pubReady refuses.
        return preg_match('/[^\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]/u', $value) === 1;
    }
}
