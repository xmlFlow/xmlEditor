<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyCommentsInput.php
 *
 * @class PubreadyCommentsInput
 *
 * @brief The comments page's form posts, checked with the contract's rules
 * (§3.3–3.5) before anything is sent. Texts are kept unchanged.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyCommentsInput
{
    public const MAX_CONTENT = 5000;
    public const MAX_NOTE = 2000;

    private const ERROR_REQUEST = 'plugins.generic.xmlEditor.pubreadyComments.error.request';
    private const ERROR_CONTENT = 'plugins.generic.xmlEditor.pubreadyComments.error.content';
    private const ERROR_NOTE = 'plugins.generic.xmlEditor.pubreadyComments.error.note';

    /**
     * @param array<string, mixed> $post
     *
     * @return array{ok: true, action: string, commentId: string, text: ?string}|array{ok: false, errorKey: string}
     */
    public static function parse(array $post): array
    {
        $action = $post['action'] ?? null;
        $commentId = $post['commentId'] ?? null;
        if (!in_array($action, ['reply', 'resolve', 'reopen'], true)
            || !is_string($commentId)
            || preg_match('/^[A-Za-z0-9-]{1,36}$/D', $commentId) !== 1) {
            return ['ok' => false, 'errorKey' => self::ERROR_REQUEST];
        }

        if ($action === 'reply') {
            $content = $post['content'] ?? null;
            if (!self::validText($content, self::MAX_CONTENT)) {
                return ['ok' => false, 'errorKey' => self::ERROR_CONTENT];
            }
            return ['ok' => true, 'action' => $action, 'commentId' => $commentId, 'text' => $content];
        }

        if ($action === 'resolve') {
            $note = $post['note'] ?? null;
            if ($note === null || $note === '') {
                return ['ok' => true, 'action' => $action, 'commentId' => $commentId, 'text' => null];
            }
            if (!self::validText($note, self::MAX_NOTE)) {
                return ['ok' => false, 'errorKey' => self::ERROR_NOTE];
            }
            return ['ok' => true, 'action' => $action, 'commentId' => $commentId, 'text' => $note];
        }

        return ['ok' => true, 'action' => $action, 'commentId' => $commentId, 'text' => null];
    }

    /** The submission id from the page path: decimal, no sign, no leading zero, ≤ 2^31-1. */
    public static function submissionId(array $args): ?int
    {
        $raw = $args[0] ?? null;
        if (!is_string($raw) || preg_match('/^[1-9][0-9]{0,9}$/D', $raw) !== 1 || (int) $raw > 2147483647) {
            return null;
        }
        return (int) $raw;
    }

    private static function validText(mixed $text, int $max): bool
    {
        return is_string($text)
            && mb_check_encoding($text, 'UTF-8')
            && mb_strlen($text, 'UTF-8') <= $max
            && preg_match('/\S/u', $text) === 1
            // TAB, LF and CR are the only control characters allowed.
            && preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text) !== 1;
    }
}
