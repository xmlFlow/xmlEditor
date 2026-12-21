<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyCommentsEditorNotice.php
 *
 * @class PubreadyCommentsEditorNotice
 *
 * @brief After an author replied to, resolved or reopened a comment on the
 * comments page, mail the submission's assigned editors — but only when
 * pubReady answered notifyEditors === true (its journal setting and 15-minute
 * throttle) AND the actor the plugin signed was an author. pubReady only
 * answers true for authors; checking the role here too keeps an editor from
 * mailing the editors if pubReady ever got that wrong. The author's action
 * has already succeeded, so a mail failure is logged and never thrown.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyCommentsEditorNotice
{
    /** Page action → the verb CommentMailer expects. */
    private const VERBS = [
        'reply' => 'replied',
        'resolve' => 'resolved',
        'reopen' => 'reopened',
    ];

    /** Whether pubReady's answer to this actor's action asks for the editors' e-mail. */
    public static function shouldNotify(array $result, array $actor): bool
    {
        return ($result['ok'] ?? false) === true
            && is_array($result['data'] ?? null)
            && ($result['data']['notifyEditors'] ?? null) === true
            && ($actor['role'] ?? null) === 'author';
    }

    /**
     * @param callable(string): void $log gets one line without text or address
     *
     * @return bool whether the mailer was asked to send
     */
    public static function afterAction(array $result, array $actor, string $action, object $submission, CommentMailer $mailer, callable $log): bool
    {
        $verb = self::VERBS[$action] ?? null;
        if ($verb === null || !self::shouldNotify($result, $actor)) {
            return false;
        }
        try {
            $mailer->notifyEditorsAuthorAction($submission, (string) $actor['name'], $verb);
        } catch (\Throwable $e) {
            // SMTP errors can carry addresses, so only the class is logged.
            $submissionId = 0;
            try {
                $submissionId = (int) $submission->getId();
            } catch (\Throwable) {
            }
            $log('xmlEditor: editors\' comment e-mail failed for submission ' . $submissionId . ' (' . get_class($e) . ')');
        }
        return true;
    }
}
