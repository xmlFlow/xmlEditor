<?php

/**
 * @file plugins/generic/xmlEditor/CommentMailRules.php
 *
 * @class CommentMailRules
 *
 * @brief The rules behind the two author-comment e-mails: who receives them,
 * what the comment-notice route accepts, and the template variables.
 *
 * Kept free of PKP classes so it is testable without an OJS bootstrap.
 */

namespace APP\plugins\generic\xmlEditor;

final class CommentMailRules
{
    /** Same values as PKP\security\Role (unchanged from OJS 3.3 to main). */
    public const ROLE_ID_MANAGER = 0x10;
    public const ROLE_ID_SUB_EDITOR = 0x11;
    public const ROLE_ID_AUTHOR = 0x10000;

    public const AUTHOR_ROLE_IDS = [self::ROLE_ID_AUTHOR];
    public const EDITOR_ROLE_IDS = [self::ROLE_ID_MANAGER, self::ROLE_ID_SUB_EDITOR];

    public const ACTIONS = ['replied', 'resolved', 'reopened'];

    public const MIN_COUNT = 1;
    public const MAX_COUNT = 500;

    /** The notice body is two small fields; anything larger is not one. */
    public const MAX_BODY_BYTES = 1024;

    public const MAX_ACTOR_NAME_CHARS = 255;

    /**
     * User ids with a stage assignment in one of $roleIds, deduplicated and
     * sorted. Only assignments on the submission count: with none, nobody is
     * mailed — never every editor of the journal.
     *
     * @param array<int, array{userId:int, roleId:int}> $rows
     * @param int[] $roleIds
     *
     * @return int[]
     */
    public static function selectUserIds(array $rows, array $roleIds): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $userId = (int) ($row['userId'] ?? 0);
            if ($userId > 0 && in_array((int) ($row['roleId'] ?? 0), $roleIds, true)) {
                $ids[$userId] = $userId;
            }
        }
        sort($ids);
        return array_values($ids);
    }

    /**
     * Users that can receive mail: not disabled, with a valid address, once.
     *
     * @param array<int, ?object> $users objects with getId(), getEmail(), getDisabled()
     *
     * @return object[]
     */
    public static function activeRecipients(array $users): array
    {
        $out = [];
        foreach ($users as $user) {
            if (!is_object($user) || $user->getDisabled()) {
                continue;
            }
            if (filter_var((string) $user->getEmail(), FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }
            $out[(int) $user->getId()] ??= $user;
        }
        return array_values($out);
    }

    /**
     * Body of POST submissions/{submissionId}/comment-notice. Unknown extra
     * keys are ignored so pubReady can add fields without breaking old plugins.
     *
     * @return array{ok: true, value: array{kind: string, count: int}}|array{ok: false, status: int, error: string, errorMessage: string}
     */
    public static function parseNoticeBody(mixed $body): array
    {
        if (!is_array($body) || $body === [] || array_is_list($body)) {
            return self::refuse('invalid_body', 'The request body must be a JSON object.');
        }
        if (($body['kind'] ?? null) !== 'shared') {
            return self::refuse('invalid_kind', 'kind must be "shared".');
        }
        $count = $body['count'] ?? null;
        // is_int: a JSON "3", 3.0 or true is refused, not coerced.
        if (!is_int($count) || $count < self::MIN_COUNT || $count > self::MAX_COUNT) {
            return self::refuse('invalid_count', 'count must be a whole number from ' . self::MIN_COUNT . ' to ' . self::MAX_COUNT . '.');
        }
        return ['ok' => true, 'value' => ['kind' => 'shared', 'count' => $count]];
    }

    public static function isAction(string $action): bool
    {
        return in_array($action, self::ACTIONS, true);
    }

    public static function actionLocaleKey(string $action): string
    {
        return 'plugins.generic.xmlEditor.commentMail.action.' . $action;
    }

    /**
     * OJS pastes variable values into the HTML body as they are
     * (Mailer::compileParams), so every value is escaped here.
     *
     * @return array{commentCount: string, commentsUrl: string}
     */
    public static function sharedVariables(int $count, string $commentsUrl): array
    {
        return [
            'commentCount' => (string) $count,
            'commentsUrl' => self::escape($commentsUrl),
        ];
    }

    /**
     * @return array{commentActorName: string, commentAction: string, commentsUrl: string}
     */
    public static function authorActionVariables(string $actorName, string $actionLabel, string $commentsUrl, string $fallbackName): array
    {
        $name = self::plainLine($actorName);
        if ($name === '') {
            $name = self::plainLine($fallbackName);
        }
        return [
            'commentActorName' => self::escape($name),
            'commentAction' => self::escape($actionLabel),
            'commentsUrl' => self::escape($commentsUrl),
        ];
    }

    /**
     * The substitution OJS performs, for tests and previews only; sending
     * always goes through the Mailable.
     *
     * @param array<string, string> $variables
     */
    public static function render(string $template, array $variables): string
    {
        return preg_replace_callback(
            '/\{\$([A-Za-z0-9_]+)\}/',
            fn (array $m) => array_key_exists($m[1], $variables) ? $variables[$m[1]] : $m[0],
            $template
        );
    }

    /**
     * One line of plain text: control characters (line breaks included, so a
     * name can never start a header or a new paragraph) become spaces.
     */
    private static function plainLine(string $text): string
    {
        $text = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        return mb_substr($text, 0, self::MAX_ACTOR_NAME_CHARS);
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @return array{ok: false, status: int, error: string, errorMessage: string} */
    private static function refuse(string $error, string $message): array
    {
        return ['ok' => false, 'status' => 400, 'error' => $error, 'errorMessage' => $message];
    }
}
