<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyCommentsController.php
 *
 * @class PubreadyCommentsController
 *
 * @brief The flow behind the pubReady comments page, its three POST actions
 *  and the dashboard count, free of OJS so it can be tested. The OJS handler
 *  supplies the user's role on the submission (PubreadyCommentsAccess) as a
 *  closure; it is asked FIRST, and without a role nothing goes to pubReady.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyCommentsController
{
    public const ACTIONS = ['reply', 'resolve', 'reopen'];

    private const MSG_UNAVAILABLE = 'plugins.generic.xmlEditor.comments.unavailable';
    private const MSG_CONTENT = 'plugins.generic.xmlEditor.comments.error.content';
    private const MSG_NOTE = 'plugins.generic.xmlEditor.comments.error.note';
    private const MSG_CHANGED = 'plugins.generic.xmlEditor.comments.error.changed';
    private const MSG_NOT_FOUND = 'plugins.generic.xmlEditor.comments.error.notFound';

    /** @var \Closure(): ?string */
    private \Closure $role;

    /** @var \Closure(string): void */
    private \Closure $log;

    /** @var (\Closure(string): void)|null */
    private ?\Closure $notifyEditors;

    /** Action => the activity word of XMLEDITOR_COMMENTS_AUTHOR_ACTION (CommentMailer::ACTIONS). */
    private const ACTIVITIES = ['reply' => 'replied', 'resolve' => 'resolved', 'reopen' => 'reopened'];

    /**
     * @param PubreadyCommentsClient|null $client null when the plugin is not set up for pubReady comments
     * @param \Closure(): ?string $role 'author'|'editor' of the current user on the submission, null = no access
     * @param \Closure(string): void|null $log defaults to error_log
     * @param \Closure(string): void|null $notifyEditors e-mails the assigned editors,
     *  given 'replied'|'resolved'|'reopened'; null = no e-mail
     */
    public function __construct(
        private ?PubreadyCommentsClient $client,
        \Closure $role,
        private int $userId,
        private string $userName,
        ?\Closure $log = null,
        ?\Closure $notifyEditors = null,
    ) {
        $this->role = $role;
        $this->notifyEditors = $notifyEditors;
        $this->log = $log ?? function (string $line): void {
            error_log($line);
        };
    }

    /** Whether the user may see this submission's comments at all; never calls pubReady. */
    public function mayAccess(): bool
    {
        return ($this->role)() !== null;
    }

    /** The dashboard tab's text: an author is spoken to, an editor told what the author sees. */
    public function entryTextKey(): string
    {
        return ($this->role)() === 'editor'
            ? 'plugins.generic.xmlEditor.comments.tabTextEditor'
            : 'plugins.generic.xmlEditor.comments.tabText';
    }

    /**
     * @return array{status: int, state: 'ok'|'forbidden'|'off'|'unavailable', role: ?string, openCount: int, comments: list<array>}
     */
    public function page(int $submissionId): array
    {
        $role = ($this->role)();
        if ($role === null) {
            return ['status' => 403, 'state' => 'forbidden', 'role' => null, 'openCount' => 0, 'comments' => []];
        }
        $empty = ['status' => 200, 'role' => $role, 'openCount' => 0, 'comments' => []];
        if ($this->client === null) {
            return ['state' => 'off'] + $empty;
        }
        $actor = PubreadyActor::create($this->userId, $this->userName, $role);
        $result = $actor === null ? PubreadyResult::failure(0, 'invalid_actor') : $this->client->listComments($submissionId, $actor);
        if (!$result->ok) {
            ($this->log)(PubreadyCommentsClient::logLine('list', $submissionId, $result));
            return ['state' => 'unavailable'] + $empty;
        }
        return ['status' => 200, 'state' => 'ok', 'role' => $role] + PubreadyCommentsView::fromList($result->data);
    }

    /** Open comments for the dashboard entry; null hides the count (no access, off, or any failure). */
    public function openCount(int $submissionId, float $timeout): ?int
    {
        $role = ($this->role)();
        if ($role === null || $this->client === null) {
            return null;
        }
        $actor = PubreadyActor::create($this->userId, $this->userName, $role);
        if ($actor === null) {
            return null;
        }
        $result = $this->client->listComments($submissionId, $actor, $timeout);
        if (!$result->ok) {
            ($this->log)(PubreadyCommentsClient::logLine('list', $submissionId, $result));
            return null;
        }
        return PubreadyCommentsView::openCount($result->data);
    }

    /**
     * Reply, resolve or reopen. $text is the reply content or the resolve
     * note ('' = none); reopen ignores it.
     *
     * @return array{state: 'done'|'forbidden'|'off'|'invalid'|'failed', messageKey: ?string}
     */
    public function act(int $submissionId, string $action, string $commentId, string $text): array
    {
        $role = ($this->role)();
        if ($role === null) {
            return ['state' => 'forbidden', 'messageKey' => null];
        }
        if (!in_array($action, self::ACTIONS, true)) {
            return ['state' => 'invalid', 'messageKey' => self::MSG_UNAVAILABLE];
        }
        if ($this->client === null) {
            return ['state' => 'off', 'messageKey' => self::MSG_UNAVAILABLE];
        }
        $actor = PubreadyActor::create($this->userId, $this->userName, $role);
        if ($actor === null) {
            return ['state' => 'failed', 'messageKey' => self::MSG_UNAVAILABLE];
        }

        switch ($action) {
            case 'reply':
                $result = $this->client->reply($submissionId, $commentId, $actor, $text);
                break;
            case 'resolve':
                $result = $this->client->resolve($submissionId, $commentId, $actor, $text === '' ? null : $text);
                break;
            default:
                $result = $this->client->reopen($submissionId, $commentId, $actor);
        }

        if ($result->ok) {
            $this->maybeNotifyEditors($submissionId, $action, $role, $result);
            return ['state' => 'done', 'messageKey' => null];
        }
        if ($result->error === 'invalid_content') {
            return ['state' => 'invalid', 'messageKey' => self::MSG_CONTENT];
        }
        if ($result->error === 'invalid_note') {
            return ['state' => 'invalid', 'messageKey' => self::MSG_NOTE];
        }
        if ($result->error === 'comment_not_open' || $result->error === 'comment_not_closed') {
            return ['state' => 'failed', 'messageKey' => self::MSG_CHANGED];
        }
        ($this->log)(PubreadyCommentsClient::logLine($action, $submissionId, $result));
        if ($result->error === 'not_found') {
            return ['state' => 'failed', 'messageKey' => self::MSG_NOT_FOUND];
        }
        return ['state' => 'failed', 'messageKey' => self::MSG_UNAVAILABLE];
    }

    /**
     * pubReady answers notifyEditors=true only for an author actor; both are
     * checked here so an editor's own action never mails the editors. The
     * author's action is already saved: a failing mail is logged (class
     * only, the text may quote an address) and never changes the result.
     */
    private function maybeNotifyEditors(int $submissionId, string $action, string $role, PubreadyResult $result): void
    {
        if ($this->notifyEditors === null || $role !== PubreadyActor::ROLE_AUTHOR || ($result->data['notifyEditors'] ?? null) !== true) {
            return;
        }
        try {
            ($this->notifyEditors)(self::ACTIVITIES[$action]);
        } catch (\Throwable $e) {
            ($this->log)('xmlEditor pubReady comments: editors e-mail after ' . $action . ' failed (submission ' . $submissionId . '): ' . get_class($e));
        }
    }
}
