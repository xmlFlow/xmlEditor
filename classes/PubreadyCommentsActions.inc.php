<?php

/**
 * classes/PubreadyCommentsActions.inc.php
 *
 * The POST actions of the comments page (reply, resolve, reopen): picks the
 * pubReady call and turns a failure into a locale key. pubReady's own error
 * code is never shown to the user (contract §5).
 *
 * Pure: the client is injected. The caller has already checked the CSRF
 * token and authorised the user on the submission.
 */
class PubreadyCommentsActions
{
    public const KEY_UNAVAILABLE = 'plugins.generic.xmlEditor.comments.error.unavailable';

    private const ERROR_KEYS = [
        'invalid_content' => 'plugins.generic.xmlEditor.comments.error.content',
        'invalid_note' => 'plugins.generic.xmlEditor.comments.error.note',
        'comment_not_open' => 'plugins.generic.xmlEditor.comments.error.changed',
        'comment_not_closed' => 'plugins.generic.xmlEditor.comments.error.changed',
    ];

    /**
     * @param object $client PubreadyCommentsClient or a stand-in
     * @param int $submissionId
     * @param array $input commentAction, commentId, content, note (raw request values)
     * @param array $actor contract §2.3
     * @return array {ok: bool, messageKey: string|null, keep: {commentId, content, note}}
     */
    public static function perform($client, $submissionId, array $input, array $actor)
    {
        $action = self::stringOf($input, 'commentAction');
        $commentId = self::stringOf($input, 'commentId');
        $content = self::stringOf($input, 'content');
        $note = self::stringOf($input, 'note');
        $keep = ['commentId' => $commentId, 'content' => $content, 'note' => $note];

        if ($commentId === '') {
            return self::failed(self::KEY_UNAVAILABLE, $keep);
        }

        switch ($action) {
            case 'reply':
                $result = $client->reply($submissionId, $commentId, $content, $actor);
                break;
            case 'resolve':
                $result = $client->resolve($submissionId, $commentId, trim($note) === '' ? null : $note, $actor);
                break;
            case 'reopen':
                $result = $client->reopen($submissionId, $commentId, $actor);
                break;
            default:
                return self::failed(self::KEY_UNAVAILABLE, $keep);
        }

        if (!empty($result['ok'])) {
            return ['ok' => true, 'messageKey' => null, 'keep' => $keep];
        }
        $code = isset($result['error']) ? $result['error'] : null;
        $key = is_string($code) && isset(self::ERROR_KEYS[$code]) ? self::ERROR_KEYS[$code] : self::KEY_UNAVAILABLE;
        return self::failed($key, $keep);
    }

    private static function failed($key, array $keep)
    {
        return ['ok' => false, 'messageKey' => $key, 'keep' => $keep];
    }

    private static function stringOf(array $input, $name)
    {
        return isset($input[$name]) && is_string($input[$name]) ? $input[$name] : '';
    }
}
