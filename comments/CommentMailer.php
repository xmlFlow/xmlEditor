<?php

/**
 * @file plugins/generic/xmlEditor/comments/CommentMailer.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class CommentMailer
 *
 * @brief Sends the two comment e-mails through OJS (design addendum
 *  2026-12-21: pubReady never mails and never sends addresses):
 *  - XMLEDITOR_COMMENTS_SHARED to the submission's assigned authors when the
 *    editors shared comments (called by the comment-notice API route);
 *  - XMLEDITOR_COMMENTS_AUTHOR_ACTION to the submission's assigned editors
 *    when an author replied to / resolved / reopened a comment (called by the
 *    reply/resolve/reopen proxy when pubReady answers notifyEditors=true).
 *
 *  Recipients come only from stage assignments on the submission: with no
 *  assigned editor nobody is mailed, never the whole journal. The public
 *  methods never throw: a mail problem must not fail the comment action.
 *  The OJS calls sit in the small protected methods at the end.
 */

namespace APP\plugins\generic\xmlEditor\comments;

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\generic\xmlEditor\comments\mailables\CommentsAuthorActionMail;
use APP\plugins\generic\xmlEditor\comments\mailables\CommentsSharedMail;
use Illuminate\Support\Facades\Mail;
use PKP\log\SubmissionEmailLogEventType;
use PKP\stageAssignment\StageAssignment;

require_once __DIR__ . '/CommentMailRules.php';

class CommentMailer
{
    public const TEMPLATE_SHARED = 'XMLEDITOR_COMMENTS_SHARED';
    public const TEMPLATE_AUTHOR_ACTION = 'XMLEDITOR_COMMENTS_AUTHOR_ACTION';

    /** @var null|callable(object): string */
    private $commentsUrlBuilder;

    /**
     * @param null|callable(object $submission): string $commentsUrlBuilder
     *  absolute URL of the plugin comments page; the default builds
     *  page `xmlEditor`, op `comments`, path [submissionId] with the dispatcher.
     */
    public function __construct(?callable $commentsUrlBuilder = null)
    {
        $this->commentsUrlBuilder = $commentsUrlBuilder;
    }

    /** @return object[] enabled users with an author stage assignment, once each */
    public function recipientsForShared(object $submission): array
    {
        return $this->assignedUsers($submission, CommentMailRules::AUTHOR_RECIPIENT_ROLES);
    }

    /** @return object[] enabled managers/sub-editors assigned to the submission, once each */
    public function recipientsForAuthorAction(object $submission): array
    {
        return $this->assignedUsers($submission, CommentMailRules::EDITOR_RECIPIENT_ROLES);
    }

    /** @return int number of mails sent */
    public function notifyAuthorsShared(object $submission, int $count): int
    {
        try {
            if ($count < 1 || $count > CommentMailRules::MAX_COUNT) {
                $this->logFailure('xmlEditor comment mail: shared notice for submission ' . $this->idOf($submission) . ' refused, count out of range');
                return 0;
            }
            $variables = CommentMailRules::sharedMailVariables($count, $this->commentsUrl($submission));
            return $this->sendToAll(self::TEMPLATE_SHARED, $submission, $this->recipientsForShared($submission), $variables);
        } catch (\Throwable $e) {
            $this->logFailure('xmlEditor comment mail: shared notice for submission ' . $this->idOf($submission) . ' failed (' . get_class($e) . ')');
            return 0;
        }
    }

    /**
     * @param string $action one of CommentMailRules::ACTIONS ('replied', 'resolved', 'reopened')
     * @return int number of mails sent
     */
    public function notifyEditorsAuthorAction(object $submission, string $actorName, string $action): int
    {
        try {
            if (!CommentMailRules::isAction($action)) {
                $this->logFailure('xmlEditor comment mail: editor notice for submission ' . $this->idOf($submission) . ' refused, unknown action');
                return 0;
            }
            $variables = CommentMailRules::authorActionMailVariables(
                $actorName,
                $this->actionLabel($action, $submission),
                $this->commentsUrl($submission)
            );
            return $this->sendToAll(self::TEMPLATE_AUTHOR_ACTION, $submission, $this->recipientsForAuthorAction($submission), $variables);
        } catch (\Throwable $e) {
            $this->logFailure('xmlEditor comment mail: editor notice for submission ' . $this->idOf($submission) . ' failed (' . get_class($e) . ')');
            return 0;
        }
    }

    /** @param int[] $roleIds */
    private function assignedUsers(object $submission, array $roleIds): array
    {
        $users = array_map(
            fn (int $userId) => $this->loadUser($userId),
            array_values(array_unique(array_map('intval', $this->assignedUserIds((int) $submission->getId(), $roleIds))))
        );
        return CommentMailRules::uniqueActiveUsers($users);
    }

    /** One mail per recipient, so co-authors never see each other's address. */
    private function sendToAll(string $templateKey, object $submission, array $recipients, array $variables): int
    {
        $sent = 0;
        foreach ($recipients as $recipient) {
            try {
                $this->sendOne($templateKey, $submission, $recipient, $variables);
                $sent++;
            } catch (\Throwable $e) {
                // Transport messages can carry addresses: log the class only.
                $this->logFailure('xmlEditor comment mail: ' . $templateKey . ' for submission ' . $this->idOf($submission)
                    . ' to user ' . (int) $recipient->getId() . ' failed (' . get_class($e) . ')');
            }
        }
        return $sent;
    }

    private function idOf(object $submission): int
    {
        try {
            return (int) $submission->getId();
        } catch (\Throwable) {
            return 0;
        }
    }

    // ------------------------------------------------------------------
    // OJS glue (OJS main / 3.6). Overridden by the unit-test double.
    // ------------------------------------------------------------------

    /**
     * @param int[] $roleIds
     * @return int[]
     */
    protected function assignedUserIds(int $submissionId, array $roleIds): array
    {
        return StageAssignment::withSubmissionIds([$submissionId])
            ->withRoleIds($roleIds)
            ->pluck('stage_assignments.user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** Repo::user()->get() leaves disabled accounts out by default. */
    protected function loadUser(int $userId): ?object
    {
        return Repo::user()->get($userId);
    }

    protected function commentsUrl(object $submission): string
    {
        if ($this->commentsUrlBuilder) {
            return (string) ($this->commentsUrlBuilder)($submission);
        }
        $request = Application::get()->getRequest();
        $context = $this->contextOf($submission);
        return $request->getDispatcher()->url(
            $request,
            Application::ROUTE_PAGE,
            $context->getPath(),
            'xmlEditor',
            'comments',
            [(string) $submission->getId()]
        );
    }

    protected function actionLabel(string $action, object $submission): string
    {
        return __('plugins.generic.xmlEditor.commentMail.action.' . $action, [], $this->contextOf($submission)->getPrimaryLocale());
    }

    /**
     * Send one mail in the journal's primary language and log it on the
     * submission (Workflow → Activity log / the author's e-mail list).
     */
    protected function sendOne(string $templateKey, object $submission, object $recipient, array $variables): void
    {
        $context = $this->contextOf($submission);
        $locale = $context->getPrimaryLocale();
        $template = $this->emailTemplate((int) $context->getId(), $templateKey);
        if (!$template) {
            throw new \RuntimeException('Comment e-mail template is not installed');
        }

        $mailable = $templateKey === self::TEMPLATE_SHARED
            ? new CommentsSharedMail($context, $submission)
            : new CommentsAuthorActionMail($context, $submission);
        $mailable
            ->from($context->getData('contactEmail'), $context->getData('contactName'))
            ->recipients([$recipient], $locale)
            ->subject($template->getLocalizedData('subject', $locale))
            ->body($template->getLocalizedData('body', $locale))
            ->addData($variables);

        Mail::send($mailable);

        // EDITOR_NOTIFY_AUTHOR is one of the types OJS lists in an author's
        // own e-mail log; there is no author-to-editor type, so the editor
        // notice uses the closest core one (plugins cannot add enum cases).
        $eventType = $templateKey === self::TEMPLATE_SHARED
            ? SubmissionEmailLogEventType::EDITOR_NOTIFY_AUTHOR
            : SubmissionEmailLogEventType::AUTHOR_NOTIFY_REVISED_VERSION;
        Repo::emailLogEntry()->logMailable($eventType, $mailable, $submission);
    }

    /**
     * The default templates are installed with the plugin; on an install
     * that predates them (no version bump) they are installed on first use.
     */
    protected function emailTemplate(int $contextId, string $templateKey): ?object
    {
        $template = Repo::emailTemplate()->getByKey($contextId, $templateKey);
        if ($template) {
            return $template;
        }
        Repo::emailTemplate()->dao->installEmailTemplates(dirname(__DIR__) . '/emailTemplates.xml', [], null, true);
        return Repo::emailTemplate()->getByKey($contextId, $templateKey);
    }

    protected function contextOf(object $submission): object
    {
        $context = app()->get('context')->get((int) $submission->getData('contextId'));
        if (!$context) {
            throw new \RuntimeException('Submission has no context');
        }
        return $context;
    }

    protected function logFailure(string $message): void
    {
        error_log($message);
    }
}
