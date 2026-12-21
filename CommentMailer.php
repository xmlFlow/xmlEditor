<?php

/**
 * @file plugins/generic/xmlEditor/CommentMailer.php
 *
 * @class CommentMailer
 *
 * @brief Sends the two author-comment e-mails through OJS: authors hear that
 * comments were shared with them, assigned editors hear that an author
 * replied to, resolved or reopened one. pubReady never sends these and never
 * learns an address; the recipients are read here.
 *
 * The decisions live in CommentMailRules; the OJS calls sit in the small
 * protected methods at the end, so a test can replace exactly those.
 */

namespace APP\plugins\generic\xmlEditor;

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\generic\xmlEditor\mailables\CommentAuthorActionNotifyEditors;
use APP\plugins\generic\xmlEditor\mailables\CommentsSharedNotifyAuthors;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class CommentMailer
{
    public const TEMPLATE_SHARED = 'XMLEDITOR_COMMENTS_SHARED';
    public const TEMPLATE_AUTHOR_ACTION = 'XMLEDITOR_COMMENTS_AUTHOR_ACTION';


    public function __construct(private XmlEditorPlugin $plugin)
    {
    }

    /** @return object[] the submission's assigned authors that can receive mail */
    public function recipientsForShared(object $submission): array
    {
        return $this->recipients($submission, CommentMailRules::AUTHOR_ROLE_IDS);
    }

    /** @return object[] the managers/section editors assigned to the submission; none = nobody */
    public function recipientsForAuthorAction(object $submission): array
    {
        return $this->recipients($submission, CommentMailRules::EDITOR_ROLE_IDS);
    }

    /** @return int the number of mails sent */
    public function notifyAuthorsShared(object $submission, int $count): int
    {
        if ($count < CommentMailRules::MIN_COUNT || $count > CommentMailRules::MAX_COUNT) {
            return 0;
        }
        try {
            $variables = CommentMailRules::sharedVariables($count, $this->commentsUrl($submission));
            return $this->sendToAll($submission, self::TEMPLATE_SHARED, $this->recipientsForShared($submission), $variables);
        } catch (\Throwable $e) {
            $this->logFailure(self::TEMPLATE_SHARED, $submission, $e);
            return 0;
        }
    }

    /**
     * Called by the reply/resolve/reopen proxy when pubReady answers
     * notifyEditors=true. Keep this signature: the proxy depends on it.
     *
     * @param string $action replied|resolved|reopened
     *
     * @return int the number of mails sent
     */
    public function notifyEditorsAuthorAction(object $submission, string $actorName, string $action): int
    {
        if (!CommentMailRules::isAction($action)) {
            return 0;
        }
        try {
            $variables = CommentMailRules::authorActionVariables(
                $actorName,
                $this->translate($submission, CommentMailRules::actionLocaleKey($action)),
                $this->commentsUrl($submission),
                $this->translate($submission, 'plugins.generic.xmlEditor.commentMail.anAuthor')
            );
            return $this->sendToAll($submission, self::TEMPLATE_AUTHOR_ACTION, $this->recipientsForAuthorAction($submission), $variables);
        } catch (\Throwable $e) {
            $this->logFailure(self::TEMPLATE_AUTHOR_ACTION, $submission, $e);
            return 0;
        }
    }

    /** @param int[] $roleIds */
    private function recipients(object $submission, array $roleIds): array
    {
        $ids = CommentMailRules::selectUserIds($this->stageAssignmentRows((int) $submission->getId()), $roleIds);
        return $ids === [] ? [] : CommentMailRules::activeRecipients($this->loadUsers($ids));
    }

    /**
     * One mail per recipient, so nobody sees another person's address and
     * recipientName greets each one. A failed mail does not stop the rest.
     */
    private function sendToAll(object $submission, string $templateKey, array $recipients, array $variables): int
    {
        $sent = 0;
        foreach ($recipients as $recipient) {
            try {
                $this->deliver($submission, $templateKey, $recipient, $variables);
                $sent++;
            } catch (\Throwable $e) {
                $this->logFailure($templateKey, $submission, $e);
            }
        }
        return $sent;
    }

    /** The exception text may hold an address (SMTP errors do), so only its class is logged. */
    private function logFailure(string $templateKey, object $submission, \Throwable $e): void
    {
        $submissionId = 0;
        try {
            $submissionId = (int) $submission->getId();
        } catch (\Throwable) {
        }
        $this->logError('xmlEditor CommentMailer: ' . $templateKey . ' for submission ' . $submissionId . ' failed (' . get_class($e) . ')');
    }

    // ---- OJS glue -------------------------------------------------------

    /** @return array<int, array{userId:int, roleId:int}> */
    protected function stageAssignmentRows(int $submissionId): array
    {
        return DB::table('stage_assignments as sa')
            ->join('user_groups as ug', 'ug.user_group_id', '=', 'sa.user_group_id')
            ->where('sa.submission_id', '=', $submissionId)
            ->select(['sa.user_id', 'ug.role_id'])
            ->get()
            ->map(fn ($row) => ['userId' => (int) $row->user_id, 'roleId' => (int) $row->role_id])
            ->all();
    }

    /** @param int[] $userIds */
    protected function loadUsers(array $userIds): array
    {
        return array_map(fn (int $id) => Repo::user()->get($id), $userIds);
    }

    /**
     * The plugin's comments page. Assumes the page handler is
     * page 'xmlEditor', op 'comments', path [submissionId].
     */
    protected function commentsUrl(object $submission): string
    {
        $request = Application::get()->getRequest();
        $context = $this->contextOf($submission);
        return $request->getDispatcher()->url(
            $request,
            Application::ROUTE_PAGE,
            $context->getPath(),
            'xmlEditor',
            'comments',
            [(int) $submission->getId()]
        );
    }

    /** Mails go out in the journal's primary locale, so labels are read in it too. */
    protected function translate(object $submission, string $key): string
    {
        return __($key, [], $this->contextOf($submission)->getPrimaryLocale());
    }

    protected function deliver(object $submission, string $templateKey, object $recipient, array $variables): void
    {
        $context = $this->contextOf($submission);
        $this->plugin->ensureCommentMailTemplates();
        $locale = $context->getPrimaryLocale();
        $template = Repo::emailTemplate()->getByKey((int) $context->getId(), $templateKey);
        if (!$template) {
            throw new \RuntimeException('Email template missing');
        }

        $mailable = $templateKey === self::TEMPLATE_SHARED
            ? new CommentsSharedNotifyAuthors($context, $submission)
            : new CommentAuthorActionNotifyEditors($context, $submission);

        $mailable
            ->from($context->getData('contactEmail'), $context->getData('contactName'))
            ->recipients([$recipient], $locale)
            ->subject($template->getLocalizedData('subject', $locale))
            ->body($template->getLocalizedData('body', $locale))
            ->addData($variables);
        $mailable->setLocale($locale);

        Mail::send($mailable);

        Repo::emailLogEntry()->logMailable(
            $templateKey === self::TEMPLATE_SHARED
                ? CommentMailLogEventType::COMMENTS_SHARED
                : CommentMailLogEventType::COMMENTS_AUTHOR_ACTION,
            $mailable,
            $submission
        );
    }

    protected function logError(string $message): void
    {
        error_log($message);
    }

    /** The submission's own journal, never the one in the URL. */
    private function contextOf(object $submission): object
    {
        $context = Application::get()->getRequest()->getContext();
        $contextId = (int) $submission->getData('contextId');
        if ($context && (int) $context->getId() === $contextId) {
            return $context;
        }
        $found = app()->get('context')->get($contextId);
        if (!$found) {
            throw new \RuntimeException('Context not found');
        }
        return $found;
    }
}
