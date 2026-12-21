<?php

/**
 * @file plugins/generic/xmlEditor/comments/CommentsActions.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class CommentsActions
 *
 * @brief What the comments page does with one request: refuse it, or call
 *  pubReady and turn the answer into a view model. The OJS handler resolves
 *  the user, submission and CSRF token and hands in the results, so every
 *  rule here is testable without OJS.
 *
 *  States: forbidden | unconfigured | not_found | invalid | conflict |
 *  unavailable | ok (page) | done (action).
 */

namespace APP\plugins\generic\xmlEditor\comments;

class CommentsActions
{
    public const ACTIONS = ['reply', 'resolve', 'reopen'];

    private const STATUSES = ['open', 'resolved', 'wont_fix'];

    /** The verb the editors' e-mail uses for each action. */
    private const MAIL_ACTIONS = ['reply' => 'replied', 'resolve' => 'resolved', 'reopen' => 'reopened'];

    /** @var callable(string): void */
    private $log;

    /** @var null|callable(int, string, string): void */
    private $notifyEditors;

    /**
     * @param ?PubreadyCommentsClient $client null when the plugin is not configured
     * @param callable(string): void $log one line for the PHP error log
     * @param null|callable(int $submissionId, string $actorName, string $mailAction): void $notifyEditors
     *  sends XMLEDITOR_COMMENTS_AUTHOR_ACTION (CommentMailer); null = no e-mails
     */
    public function __construct(private ?PubreadyCommentsClient $client, callable $log, ?callable $notifyEditors = null)
    {
        $this->log = $log;
        $this->notifyEditors = $notifyEditors;
    }

    /**
     * @param ?array{ojsUserId: int, name: string, role: string} $actor null = not authorised
     */
    public function page(?array $actor, int $submissionId): array
    {
        if ($actor === null) {
            return ['state' => 'forbidden'];
        }
        if ($this->client === null) {
            return ['state' => 'unconfigured'];
        }
        $result = $this->client->listComments($submissionId, $actor);
        if (!$result['ok']) {
            $this->logFailure('list', $submissionId, $result);
            return ['state' => 'unavailable'];
        }
        $comments = self::comments($result['data']['comments'] ?? null);
        $openCount = count(array_filter($comments, fn (array $c) => $c['isOpen']));
        return ['state' => 'ok', 'openCount' => $openCount, 'comments' => $comments];
    }

    /**
     * The dashboard entry. Visible whenever the user may open the page; the
     * count is left out when pubReady does not answer in time.
     *
     * @return array{visible: bool, openCount: ?int}
     */
    public function summary(?array $actor, int $submissionId): array
    {
        if ($actor === null || $this->client === null) {
            return ['visible' => false, 'openCount' => null];
        }
        $page = $this->page($actor, $submissionId);
        return ['visible' => true, 'openCount' => $page['state'] === 'ok' ? $page['openCount'] : null];
    }

    /**
     * @param bool $csrfValid the OJS CSRF token of the POST checked out
     * @param array $input the posted form fields (content / note)
     */
    public function act(string $action, ?array $actor, bool $csrfValid, int $submissionId, mixed $commentId, array $input): array
    {
        $keep = ['content' => is_string($input['content'] ?? null) ? $input['content'] : '', 'note' => is_string($input['note'] ?? null) ? $input['note'] : ''];
        if ($actor === null || !$csrfValid) {
            return ['state' => 'forbidden'];
        }
        if ($this->client === null) {
            return ['state' => 'unconfigured'];
        }
        if (!in_array($action, self::ACTIONS, true) || !CommentsInput::isCommentId($commentId)) {
            return ['state' => 'not_found'];
        }

        switch ($action) {
            case 'reply':
                $content = CommentsInput::content($input['content'] ?? null);
                if (!$content['ok']) {
                    return ['state' => 'invalid', 'error' => $content['error'], 'commentId' => $commentId, 'keep' => $keep];
                }
                $result = $this->client->reply($submissionId, $commentId, $actor, $content['value']);
                break;
            case 'resolve':
                $note = CommentsInput::note($input['note'] ?? null);
                if (!$note['ok']) {
                    return ['state' => 'invalid', 'error' => $note['error'], 'commentId' => $commentId, 'keep' => $keep];
                }
                $result = $this->client->resolve($submissionId, $commentId, $actor, $note['value']);
                break;
            default:
                $result = $this->client->reopen($submissionId, $commentId, $actor);
        }

        if ($result['ok']) {
            $this->maybeNotifyEditors($action, $actor, $submissionId, $result['data']);
            return ['state' => 'done', 'commentId' => $commentId];
        }
        $this->logFailure($action, $submissionId, $result);
        if ($result['status'] === 409 && in_array($result['error'], ['comment_not_open', 'comment_not_closed'], true)) {
            return ['state' => 'conflict', 'commentId' => $commentId, 'keep' => $keep];
        }
        return ['state' => 'unavailable', 'commentId' => $commentId, 'keep' => $keep];
    }

    /**
     * Mail the editors only when pubReady answered notifyEditors === true (it
     * holds the per-journal switch and the 15-minute throttle) AND the actor
     * acted as an author: an editor is never mailed about their own action.
     * The action is already done: a mail problem is logged, never raised.
     */
    private function maybeNotifyEditors(string $action, array $actor, int $submissionId, mixed $data): void
    {
        if ($this->notifyEditors === null || ($actor['role'] ?? null) !== 'author'
            || !is_array($data) || ($data['notifyEditors'] ?? null) !== true) {
            return;
        }
        try {
            ($this->notifyEditors)($submissionId, (string) $actor['name'], self::MAIL_ACTIONS[$action]);
        } catch (\Throwable $e) {
            // Mail errors can carry addresses: the class only.
            ($this->log)(sprintf('xmlEditor: editor e-mail after comment %s failed for submission %d (%s)', $action, $submissionId, get_class($e)));
        }
    }

    /** Status and error code only: never the secret, a body or comment text. */
    private function logFailure(string $call, int $submissionId, array $result): void
    {
        $hint = '';
        if ($call === 'list' && $result['status'] === 404) {
            $hint = ' (check the pubReady journal id and secret)';
        } elseif ($result['error'] === 'timestamp_out_of_window') {
            $hint = ' (check the server clock)';
        }
        ($this->log)(sprintf(
            'xmlEditor: pubReady comments %s failed for submission %d: status %d, error %s%s',
            $call,
            $submissionId,
            $result['status'],
            $result['error'],
            $hint
        ));
    }

    /**
     * Keep only well-formed comments and only the contract's fields, as
     * strings. Unknown fields (anything pubReady might add) never reach the
     * template.
     */
    private static function comments(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $comments = [];
        foreach ($raw as $c) {
            if (!is_array($c) || !CommentsInput::isCommentId($c['id'] ?? null) || !in_array($c['status'] ?? null, self::STATUSES, true)
                || !is_string($c['content'] ?? null)) {
                continue;
            }
            $resolved = null;
            if (is_array($c['resolved'] ?? null)) {
                $resolved = [
                    'byName' => self::str($c['resolved']['byName'] ?? null),
                    'at' => self::str($c['resolved']['at'] ?? null),
                    'viaOjs' => ($c['resolved']['via'] ?? null) === 'ojs',
                    'note' => self::str($c['resolved']['note'] ?? null),
                ];
            }
            $replies = [];
            foreach (is_array($c['replies'] ?? null) ? $c['replies'] : [] as $r) {
                if (!is_array($r) || !is_string($r['content'] ?? null)) {
                    continue;
                }
                $replies[] = [
                    'authorName' => self::str($r['authorName'] ?? null) ?? '',
                    'content' => $r['content'],
                    'createdAt' => self::str($r['createdAt'] ?? null) ?? '',
                    'viaOjs' => ($r['via'] ?? null) === 'ojs',
                ];
            }
            $comments[] = [
                'id' => $c['id'],
                'status' => $c['status'],
                'isOpen' => $c['status'] === 'open',
                'quotedText' => self::str($c['quotedText'] ?? null) ?? '',
                'sectionId' => self::str($c['sectionId'] ?? null),
                'content' => $c['content'],
                'authorName' => self::str($c['authorName'] ?? null) ?? '',
                'createdAt' => self::str($c['createdAt'] ?? null) ?? '',
                'resolved' => $resolved,
                'replies' => $replies,
            ];
        }
        return $comments;
    }

    private static function str(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
