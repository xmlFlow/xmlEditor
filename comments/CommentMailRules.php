<?php

/**
 * @file plugins/generic/xmlEditor/comments/CommentMailRules.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class CommentMailRules
 *
 * @brief The OJS-independent rules behind the comment e-mails: who may
 *  receive them, what the comment-notice route accepts, and how values are
 *  made safe for an OJS e-mail template. Kept free of OJS classes so the
 *  plain PHPUnit suite can pin every decision.
 */

namespace APP\plugins\generic\xmlEditor\comments;

class CommentMailRules
{
    // PKP\security\Role ids, copied so this class loads without OJS.
    public const ROLE_ID_MANAGER = 16;
    public const ROLE_ID_SUB_EDITOR = 17;
    public const ROLE_ID_ASSISTANT = 4097;
    public const ROLE_ID_AUTHOR = 65536;

    /** Stage-assignment roles that receive the "comments shared" mail. */
    public const AUTHOR_RECIPIENT_ROLES = [self::ROLE_ID_AUTHOR];

    /** Stage-assignment roles that receive the "author replied/resolved" mail. */
    public const EDITOR_RECIPIENT_ROLES = [self::ROLE_ID_MANAGER, self::ROLE_ID_SUB_EDITOR];

    /** API-token roles allowed to call the comment-notice route (as the plugin's write routes). */
    public const NOTICE_CALLER_ROLES = [self::ROLE_ID_MANAGER, self::ROLE_ID_SUB_EDITOR, self::ROLE_ID_ASSISTANT];

    public const ACTIONS = ['replied', 'resolved', 'reopened'];

    public const NOTICE_KIND_SHARED = 'shared';
    public const MAX_COUNT = 500;

    /** The body is a two-key object; anything bigger is not worth decoding. */
    public const MAX_BODY_BYTES = 4096;

    public const MAX_NAME_LENGTH = 255;

    /** Shown when the actor's name is empty after cleaning (pubReady always sends one). */
    public const FALLBACK_ACTOR_NAME = 'An author';

    public static function isAction(string $action): bool
    {
        return in_array($action, self::ACTIONS, true);
    }

    /**
     * Distinct, enabled users in first-seen order. A user can hold several
     * stage assignments (two author groups, editor in two stages): one mail each.
     *
     * @param iterable<?object> $users objects with getId() and getDisabled()
     * @return object[]
     */
    public static function uniqueActiveUsers(iterable $users): array
    {
        $seen = [];
        $out = [];
        foreach ($users as $user) {
            if (!is_object($user) || $user->getDisabled()) {
                continue;
            }
            $id = (int) $user->getId();
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = $user;
        }
        return $out;
    }

    /**
     * Parse the comment-notice body `{kind: "shared", count: 1..500}`.
     *
     * @return array{ok: true, kind: string, count: int}|array{ok: false, status: int, error: string}
     */
    public static function parseNoticeBody(string $raw): array
    {
        if (strlen($raw) > self::MAX_BODY_BYTES) {
            return ['ok' => false, 'status' => 413, 'error' => 'body_too_large'];
        }
        $data = json_decode($raw, true);
        // A JSON list decodes to a PHP array too; only an object is a body.
        if (!is_array($data) || ($data !== [] && array_is_list($data)) || trim($raw)[0] !== '{') {
            return self::badRequest('invalid_json');
        }
        if (array_diff(array_keys($data), ['kind', 'count'])) {
            return self::badRequest('unknown_field');
        }
        if (($data['kind'] ?? null) !== self::NOTICE_KIND_SHARED) {
            return self::badRequest('invalid_kind');
        }
        $count = $data['count'] ?? null;
        if (!is_int($count) || $count < 1 || $count > self::MAX_COUNT) {
            return self::badRequest('invalid_count');
        }
        return ['ok' => true, 'kind' => self::NOTICE_KIND_SHARED, 'count' => $count];
    }

    /**
     * Route decision, in the order the plugin's other write routes use:
     * role (403), then the submission in this journal (404), then the body.
     *
     * @param ?int $submissionContextId null when the submission does not exist
     * @return array{status: int, error: string}|array{status: 200, count: int}
     */
    public static function decideNotice(bool $callerHasRole, ?int $submissionContextId, int $requestContextId, string $rawBody): array
    {
        if (!$callerHasRole) {
            return ['status' => 403, 'error' => 'forbidden'];
        }
        if ($submissionContextId === null || $submissionContextId !== $requestContextId) {
            return ['status' => 404, 'error' => 'submission_not_found'];
        }
        $parsed = self::parseNoticeBody($rawBody);
        if (!$parsed['ok']) {
            return ['status' => $parsed['status'], 'error' => $parsed['error']];
        }
        return ['status' => 200, 'count' => $parsed['count']];
    }

    /** @return array{commentCount: string, commentsUrl: string} */
    public static function sharedMailVariables(int $count, string $commentsUrl): array
    {
        return [
            'commentCount' => (string) $count,
            'commentsUrl' => self::safeUrl($commentsUrl),
        ];
    }

    /** @return array{commentActorName: string, commentAction: string, commentsUrl: string} */
    public static function authorActionMailVariables(string $actorName, string $actionLabel, string $commentsUrl): array
    {
        return [
            'commentActorName' => self::escape(self::cleanName($actorName)),
            'commentAction' => self::escape($actionLabel),
            'commentsUrl' => self::safeUrl($commentsUrl),
        ];
    }

    /** Only an absolute http(s) link goes into a mail; anything else is left out. */
    private static function safeUrl(string $url): string
    {
        if (!preg_match('#^https?://[^/\s]#i', $url)) {
            return '';
        }
        return self::escape($url);
    }

    private static function cleanName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F]+/u', '', $name) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ($name === '') {
            return self::FALLBACK_ACTOR_NAME;
        }
        return mb_substr($name, 0, self::MAX_NAME_LENGTH, 'UTF-8');
    }

    /**
     * HTML-escape for the template body. OJS fills templates with
     * preg_replace, so `$` and `\` would be read as back-references, and a
     * `{$var}` in a value could look like a template variable: encode them too.
     */
    private static function escape(string $value): string
    {
        $escaped = htmlspecialchars($value, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');
        return strtr($escaped, ['$' => '&#36;', '\\' => '&#92;', '{' => '&#123;', '}' => '&#125;']);
    }

    /** @return array{ok: false, status: 400, error: string} */
    private static function badRequest(string $error): array
    {
        return ['ok' => false, 'status' => 400, 'error' => $error];
    }
}
