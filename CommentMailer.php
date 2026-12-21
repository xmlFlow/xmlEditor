<?php

/**
 * @file plugins/generic/xmlEditor/CommentMailer.php
 *
 * @class CommentMailer
 *
 * @brief OJS e-mails about pubReady author comments: "comments are waiting
 *  for you" to the submission's authors, and "an author replied to /
 *  resolved / reopened a comment" to the editors assigned to it.
 *
 * pubReady never sends addresses: the recipients are read here, from the
 * submission's stage assignments. The rules (recipients, body validation,
 * escaping) are plain PHP so they can be tested without OJS; everything that
 * touches OJS sits in the small protected methods at the end.
 *
 * Never throws into the caller: a mail that fails is logged (without any
 * address) and simply not counted.
 */

namespace APP\plugins\generic\xmlEditor;

use APP\core\Application;
use APP\core\Services;
use APP\facades\Repo;
use APP\plugins\generic\xmlEditor\mailables\CommentsAuthorActionMail;
use APP\plugins\generic\xmlEditor\mailables\CommentsSharedMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PKP\db\DAORegistry;

class CommentMailer
{
    public const TEMPLATE_SHARED = 'XMLEDITOR_COMMENTS_SHARED';
    public const TEMPLATE_AUTHOR_ACTION = 'XMLEDITOR_COMMENTS_AUTHOR_ACTION';

    /** Submission e-mail log event types (plugin-owned, outside the core ranges). */
    public const EVENT_TYPE_COMMENTS_SHARED = 0x10000F02;
    public const EVENT_TYPE_AUTHOR_ACTION = 0x10000F03;

    public const KIND_SHARED = 'shared';
    public const ACTIONS = ['replied', 'resolved', 'reopened'];

    public const MIN_COUNT = 1;
    public const MAX_COUNT = 500;
    public const MAX_ACTOR_NAME_LENGTH = 255;

    /** Locales the plugin ships e-mail texts for (locale/<code>/emails.po). */
    public const TEMPLATE_LOCALES = ['en', 'de'];

    // Role ids as in PKP\security\Role, repeated so the rules need no OJS.
    private const ROLE_MANAGER = 16;
    private const ROLE_SUB_EDITOR = 17;
    private const ROLE_AUTHOR = 65536;

    private const AUTHOR_ROLES = [self::ROLE_AUTHOR];
    // Assistants are left out on purpose: the notice is for the people who
    // decide on the comments, not for everyone on the stage.
    private const EDITOR_ROLES = [self::ROLE_MANAGER, self::ROLE_SUB_EDITOR];

    private static bool $templatesChecked = false;

    // ---------------------------------------------------------------------
    // Rules (no OJS)
    // ---------------------------------------------------------------------

    /**
     * Validate the decoded body of POST submissions/{id}/comment-notice:
     * exactly {kind: 'shared', count: int 1..500}.
     *
     * @param mixed $body
     *
     * @return array ['ok' => true, 'value' => array] or
     *  ['ok' => false, 'status' => 400, 'error' => string]
     */
    public static function validateNotice($body): array
    {
        if (!is_array($body) || ($body !== [] && array_is_list($body))) {
            return self::refuse('invalid_json');
        }
        foreach (array_keys($body) as $key) {
            if (!in_array($key, ['kind', 'count'], true)) {
                return self::refuse('unknown_field');
            }
        }
        if (($body['kind'] ?? null) !== self::KIND_SHARED) {
            return self::refuse('invalid_kind');
        }
        $count = $body['count'] ?? null;
        if (!is_int($count) || $count < self::MIN_COUNT || $count > self::MAX_COUNT) {
            return self::refuse('invalid_count');
        }
        return ['ok' => true, 'value' => ['kind' => self::KIND_SHARED, 'count' => $count]];
    }

    /**
     * User ids of stage assignment rows whose role is one of $roleIds,
     * deduplicated and ascending.
     *
     * @param iterable $rows objects or arrays with user_id and role_id
     *
     * @return int[]
     */
    public static function userIdsWithRoles(iterable $rows, array $roleIds): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $row = (array) $row;
            $userId = (int) ($row['user_id'] ?? 0);
            if ($userId > 0 && in_array((int) ($row['role_id'] ?? 0), $roleIds, true)) {
                $ids[$userId] = $userId;
            }
        }
        sort($ids);
        return array_values($ids);
    }

    /**
     * Users that can receive mail: present, not disabled, with an address,
     * each once.
     */
    public static function activeRecipients(array $users): array
    {
        $recipients = [];
        foreach ($users as $user) {
            if (!is_object($user) || $user->getDisabled() || trim((string) $user->getEmail()) === '') {
                continue;
            }
            $recipients[(int) $user->getId()] ??= $user;
        }
        return array_values($recipients);
    }

    /**
     * Escape a value for an OJS e-mail template. OJS inserts values into the
     * HTML body unescaped, and with preg_replace, where "$1" or "\1" in a
     * value would be read as a back reference (Mailer::compileParams).
     */
    public static function escapeVariable(string $value): string
    {
        $html = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return str_replace(['\\', '$'], ['\\\\', '\\$'], $html);
    }

    /** Variables of XMLEDITOR_COMMENTS_SHARED besides the core ones. */
    public static function sharedVariables(int $count, string $commentsUrl): array
    {
        return [
            'commentCount' => (string) $count,
            'commentsUrl' => self::escapeVariable($commentsUrl),
        ];
    }

    /** Variables of XMLEDITOR_COMMENTS_AUTHOR_ACTION besides the core ones. */
    public static function authorActionVariables(string $actorName, string $activity, string $commentsUrl): array
    {
        return [
            'commentActorName' => self::escapeVariable($actorName),
            'commentActivity' => self::escapeVariable($activity),
            'commentsUrl' => self::escapeVariable($commentsUrl),
        ];
    }

    /**
     * Locales to install the default templates in: installed on the site AND
     * translated by the plugin. Installing any other locale would store an
     * empty subject and body.
     */
    public static function templateLocales(array $installed, array $available): array
    {
        $locales = array_values(array_intersect($available, $installed));
        sort($locales);
        return $locales;
    }

    /** Trimmed name without control characters, or null when nothing is left. */
    public static function cleanActorName(string $name): ?string
    {
        $name = preg_replace('/[\x00-\x1F\x7F]+/u', '', $name) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ($name === '') {
            return null;
        }
        return mb_substr($name, 0, self::MAX_ACTOR_NAME_LENGTH, 'UTF-8');
    }

    private static function refuse(string $error): array
    {
        return ['ok' => false, 'status' => 400, 'error' => $error];
    }

    // ---------------------------------------------------------------------
    // Recipients and sending
    // ---------------------------------------------------------------------

    /** The submission's authors with a stage assignment in the author role. */
    public function recipientsForShared(object $submission): array
    {
        return $this->usersWithRoles($submission, self::AUTHOR_ROLES);
    }

    /**
     * Managers and section editors with a stage assignment on the
     * submission. None assigned = nobody; never every editor of the journal.
     */
    public function recipientsForAuthorAction(object $submission): array
    {
        return $this->usersWithRoles($submission, self::EDITOR_ROLES);
    }

    /** Tell the authors that $count comments were shared with them. Returns mails sent. */
    public function notifyAuthorsShared(object $submission, int $count): int
    {
        if ($count < self::MIN_COUNT || $count > self::MAX_COUNT) {
            return 0;
        }
        try {
            $recipients = $this->recipientsForShared($submission);
            if (!$recipients) {
                return 0;
            }
            $variables = self::sharedVariables($count, $this->commentsUrl($submission));
        } catch (\Throwable $e) {
            $this->logFailure($submission, self::TEMPLATE_SHARED, $e);
            return 0;
        }
        return $this->sendEach(self::TEMPLATE_SHARED, $submission, $recipients, $variables, self::EVENT_TYPE_COMMENTS_SHARED);
    }

    /**
     * Tell the assigned editors that an author replied to, resolved or
     * reopened a comment. Called by the reply/resolve/reopen proxy when
     * pubReady answers notifyEditors=true. Returns mails sent.
     */
    public function notifyEditorsAuthorAction(object $submission, string $actorName, string $action): int
    {
        $name = self::cleanActorName($actorName);
        if ($name === null || !in_array($action, self::ACTIONS, true)) {
            return 0;
        }
        try {
            $recipients = $this->recipientsForAuthorAction($submission);
            if (!$recipients) {
                return 0;
            }
            $activity = $this->translate('plugins.generic.xmlEditor.commentMail.activity.' . $action, $this->mailLocale($submission));
            $variables = self::authorActionVariables($name, $activity, $this->commentsUrl($submission));
        } catch (\Throwable $e) {
            $this->logFailure($submission, self::TEMPLATE_AUTHOR_ACTION, $e);
            return 0;
        }
        return $this->sendEach(self::TEMPLATE_AUTHOR_ACTION, $submission, $recipients, $variables, self::EVENT_TYPE_AUTHOR_ACTION);
    }

    private function usersWithRoles(object $submission, array $roleIds): array
    {
        $users = [];
        foreach (self::userIdsWithRoles($this->stageAssignmentRows((int) $submission->getId()), $roleIds) as $userId) {
            $users[] = $this->findUser($userId);
        }
        return self::activeRecipients($users);
    }

    /** One mail per recipient, so no recipient sees the others' addresses. */
    private function sendEach(string $templateKey, object $submission, array $recipients, array $variables, int $eventType): int
    {
        $sent = 0;
        foreach ($recipients as $recipient) {
            try {
                $this->deliver($templateKey, $submission, $recipient, $variables, $eventType);
                $sent++;
            } catch (\Throwable $e) {
                $this->logFailure($submission, $templateKey, $e);
            }
        }
        return $sent;
    }

    /**
     * The exception text may carry an address (SMTP errors quote it), so
     * only the class is logged.
     */
    private function logFailure(object $submission, string $templateKey, \Throwable $e): void
    {
        $submissionId = 0;
        try {
            $submissionId = (int) $submission->getId();
        } catch (\Throwable $ignored) {
        }
        error_log('xmlEditor comment mail ' . $templateKey . ' (submission ' . $submissionId . '): ' . get_class($e));
    }

    // ---------------------------------------------------------------------
    // OJS glue
    // ---------------------------------------------------------------------

    /** Make sure the default templates exist, so editors can find and edit them. */
    public static function ensureEmailTemplates(): void
    {
        if (self::$templatesChecked) {
            return;
        }
        self::$templatesChecked = true;
        try {
            $dao = Repo::emailTemplate()->dao;
            $file = dirname(__FILE__) . '/emailTemplates.xml';
            $site = DAORegistry::getDAO('SiteDAO')->getSite();
            $locales = self::templateLocales((array) $site->getInstalledLocales(), self::TEMPLATE_LOCALES);
            if (!$locales) {
                return;
            }
            foreach ([self::TEMPLATE_SHARED, self::TEMPLATE_AUTHOR_ACTION] as $key) {
                if (!$dao->defaultTemplateIsInstalled($key)) {
                    $dao->installEmailTemplates($file, $locales, $key, true);
                }
            }
        } catch (\Throwable $e) {
            error_log('xmlEditor comment mail templates could not be installed: ' . get_class($e));
        }
    }

    /** @return iterable rows with user_id and role_id */
    protected function stageAssignmentRows(int $submissionId): iterable
    {
        return DB::table('stage_assignments as sa')
            ->join('user_groups as ug', 'ug.user_group_id', '=', 'sa.user_group_id')
            ->where('sa.submission_id', '=', $submissionId)
            ->select(['sa.user_id', 'ug.role_id'])
            ->get();
    }

    protected function findUser(int $userId): ?object
    {
        return Repo::user()->get($userId);
    }

    /** The journal's primary locale: authors and editors share the journal's language. */
    protected function mailLocale(object $submission): string
    {
        return (string) $this->contextOf($submission)->getPrimaryLocale();
    }

    protected function translate(string $key, string $locale): string
    {
        return (string) __($key, [], $locale);
    }

    /**
     * The plugin's comments page of the submission:
     * {journal}/xmlEditor/comments/{submissionId}.
     */
    protected function commentsUrl(object $submission): string
    {
        $request = Application::get()->getRequest();
        return Application::get()->getDispatcher()->url(
            $request,
            Application::ROUTE_PAGE,
            $this->contextOf($submission)->getPath(),
            'xmlEditor',
            'comments',
            [(int) $submission->getId()]
        );
    }

    protected function deliver(string $templateKey, object $submission, object $recipient, array $variables, int $eventType): void
    {
        self::ensureEmailTemplates();
        $context = $this->contextOf($submission);
        $locale = $this->mailLocale($submission);
        $template = Repo::emailTemplate()->getByKey((int) $context->getId(), $templateKey);
        if (!$template) {
            throw new \RuntimeException('e-mail template missing');
        }

        $mailable = $templateKey === self::TEMPLATE_SHARED
            ? new CommentsSharedMail($context, $submission, $variables)
            : new CommentsAuthorActionMail($context, $submission, $variables);
        $mailable->setLocale($locale);
        $mailable->from($context->getData('contactEmail'), $context->getData('contactName'));
        $mailable->recipients([$recipient], $locale);
        $mailable->subject($template->getLocalizedData('subject', $locale));
        $mailable->body($template->getLocalizedData('body', $locale));

        Mail::send($mailable);

        try {
            $sender = Application::get()->getRequest()->getUser();
            DAORegistry::getDAO('SubmissionEmailLogDAO')->logMailable($eventType, $mailable, $submission, $sender ?: null);
        } catch (\Throwable $e) {
            // Sent already: a missing log line must not count the mail as failed.
            $this->logFailure($submission, $templateKey . ' log', $e);
        }
    }

    private function contextOf(object $submission): object
    {
        $contextId = (int) $submission->getData('contextId');
        $context = Application::get()->getRequest()->getContext();
        if ($context && (int) $context->getId() === $contextId) {
            return $context;
        }
        $context = Services::get('context')->get($contextId);
        if (!$context) {
            throw new \RuntimeException('journal not found');
        }
        return $context;
    }
}
