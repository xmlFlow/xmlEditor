<?php

/**
 * E-mails about pubReady author comments, sent by OJS (design addendum
 * 2026-12-21): authors hear that comments were shared with them, assigned
 * editors hear that an author replied to, resolved or reopened a comment.
 *
 * The rules (who receives, what goes into the template, input checks) are
 * plain PHP so they run under PHPUnit without OJS. Everything that touches
 * OJS sits in the small protected methods at the bottom; tests replace them.
 *
 * Nothing here ever throws into the caller: a comment action must succeed
 * even when the mail does not. Failures go to error_log without addresses.
 */
class CommentMailer
{
    public const TEMPLATE_SHARED = 'XMLEDITOR_COMMENTS_SHARED';
    public const TEMPLATE_AUTHOR_ACTION = 'XMLEDITOR_COMMENTS_AUTHOR_ACTION';

    /** OJS 3.3 SUBMISSION_EMAIL_EDITOR_NOTIFY_AUTHOR: the journal writes to the author. */
    public const EVENT_SHARED = 0x30000001;
    /** OJS 3.3 SUBMISSION_EMAIL_AUTHOR_NOTIFY_REVISED_VERSION: the closest author-to-editor event. */
    public const EVENT_AUTHOR_ACTION = 0x20000001;

    public const MIN_COUNT = 1;
    public const MAX_COUNT = 500;
    public const MAX_NAME_LENGTH = 255;

    /** Languages the plugin ships e-mail texts for (locale/<code>/emails.po). */
    public const TEMPLATE_LOCALES = ['en_US', 'de_DE'];

    /**
     * Action words inserted into XMLEDITOR_COMMENTS_AUTHOR_ACTION. Kept here
     * rather than in locale.po because the plugin has no German locale.po and
     * OJS 3.3 does not fall back to English for a missing key.
     */
    private const ACTION_LABELS = [
        'en_US' => ['replied' => 'replied to', 'resolved' => 'resolved', 'reopened' => 'reopened'],
        'de_DE' => ['replied' => 'beantwortet', 'resolved' => 'als erledigt markiert', 'reopened' => 'wieder geöffnet'],
    ];

    /** OJS 3.3 ROLE_ID_* values, so the rules need no OJS constants. */
    private const ROLE_GROUPS = [
        'author' => [0x00010000],
        'editor' => [0x00000010, 0x00000011],
    ];

    /** @var object|null PKPRequest; null = the current request */
    protected $request;

    public function __construct($request = null)
    {
        $this->request = $request;
    }

    // --- recipients -----------------------------------------------------------

    /**
     * Authors with a stage assignment on the submission (author role),
     * each once, without disabled users or users without an address.
     *
     * @return array User objects
     */
    public function recipientsForShared($submission)
    {
        return $this->usableUsers($this->assignedUserIds($submission, 'author'));
    }

    /**
     * Managers and section editors with a stage assignment on the submission.
     * None assigned = nobody: never every editor of the journal.
     *
     * @return array User objects
     */
    public function recipientsForAuthorAction($submission)
    {
        return $this->usableUsers($this->assignedUserIds($submission, 'editor'));
    }

    // --- sending --------------------------------------------------------------

    /**
     * @return int number of e-mails sent
     */
    public function notifyAuthorsShared($submission, int $count): int
    {
        if ($count < self::MIN_COUNT || $count > self::MAX_COUNT) {
            error_log('XML Editor comment mail: shared count out of range, nothing sent');
            return 0;
        }
        try {
            $params = [
                'commentCount' => (string) $count,
                'commentsUrl' => self::escape($this->commentsUrl($submission)),
            ];
            return $this->sendToEach(
                self::TEMPLATE_SHARED,
                $submission,
                $this->recipientsForShared($submission),
                $params,
                self::EVENT_SHARED
            );
        } catch (\Throwable $e) {
            self::logFailure('shared notice', $e);
            return 0;
        }
    }

    /**
     * Called by the reply/resolve/reopen proxy when pubReady answers
     * notifyEditors=true. Keep this signature: the comments branch calls it.
     *
     * @param string $action 'replied' | 'resolved' | 'reopened'
     * @return int number of e-mails sent
     */
    public function notifyEditorsAuthorAction($submission, string $actorName, string $action): int
    {
        $name = self::cleanName($actorName);
        if ($name === '' || !isset(self::ACTION_LABELS['en_US'][$action])) {
            error_log('XML Editor comment mail: invalid author action notice, nothing sent');
            return 0;
        }
        try {
            $params = [
                'actorName' => self::escape($name),
                'commentAction' => self::escape((string) self::actionLabel($action, $this->mailLocale())),
                'commentsUrl' => self::escape($this->commentsUrl($submission)),
            ];
            return $this->sendToEach(
                self::TEMPLATE_AUTHOR_ACTION,
                $submission,
                $this->recipientsForAuthorAction($submission),
                $params,
                self::EVENT_AUTHOR_ACTION
            );
        } catch (\Throwable $e) {
            self::logFailure('author action notice', $e);
            return 0;
        }
    }

    // --- pure helpers ---------------------------------------------------------

    /**
     * Validates the body of POST submissions/{id}/comment-notice.
     *
     * @param mixed $body decoded JSON
     * @return array ['ok' => true, 'value' => ['kind' => 'shared', 'count' => int]]
     *               or ['ok' => false, 'status' => 400, 'error' => string, 'errorMessage' => string]
     */
    public static function validateNoticeBody($body)
    {
        if (!is_array($body) || empty($body)) {
            return self::refuse('invalid_body', 'The request body must be a JSON object.');
        }
        // Only these keys: a caller must never be able to name recipients.
        if (array_diff(array_keys($body), ['kind', 'count'])) {
            return self::refuse('invalid_body', 'Only "kind" and "count" are accepted.');
        }
        if (($body['kind'] ?? null) !== 'shared') {
            return self::refuse('invalid_kind', 'kind must be "shared".');
        }
        $count = $body['count'] ?? null;
        if (!is_int($count) || $count < self::MIN_COUNT || $count > self::MAX_COUNT) {
            return self::refuse('invalid_count', 'count must be a whole number from 1 to 500.');
        }
        return ['ok' => true, 'value' => ['kind' => 'shared', 'count' => $count]];
    }

    /**
     * @return array OJS role ids for 'author' or 'editor'; [] for anything else
     */
    public static function roleIdsFor($roleGroup)
    {
        return self::ROLE_GROUPS[$roleGroup] ?? [];
    }

    /**
     * @return string|null the action words for the template, English when the
     *                     language has none; null for an unknown action
     */
    public static function actionLabel($action, $locale)
    {
        $labels = self::ACTION_LABELS[$locale] ?? self::ACTION_LABELS['en_US'];
        return $labels[$action] ?? null;
    }

    /**
     * The template language: the journal's language when the plugin ships
     * texts for it, else English (a template row without data would send an
     * empty mail).
     */
    public static function pickLocale($locale)
    {
        return in_array($locale, self::TEMPLATE_LOCALES, true) ? $locale : 'en_US';
    }

    /** Template bodies are HTML: every value inserted into them is escaped. */
    public static function escape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** One line, no control characters, at most 255 code points. */
    public static function cleanName($name)
    {
        $name = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $name);
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name));
        return mb_substr($name, 0, self::MAX_NAME_LENGTH, 'UTF-8');
    }

    private static function refuse($error, $message)
    {
        return ['ok' => false, 'status' => 400, 'error' => $error, 'errorMessage' => $message];
    }

    /** Only the exception class: its message may carry addresses or SQL. */
    private static function logFailure($what, \Throwable $e)
    {
        error_log('XML Editor comment mail: ' . $what . ' failed (' . get_class($e) . ')');
    }

    /**
     * @param int[] $userIds
     * @return array users, first occurrence order, deduplicated
     */
    private function usableUsers(array $userIds)
    {
        $users = [];
        foreach ($userIds as $userId) {
            $userId = (int) $userId;
            if ($userId <= 0 || isset($users[$userId])) {
                continue;
            }
            $user = $this->userById($userId);
            if (!$user || $user->getDisabled() || trim((string) $user->getEmail()) === '') {
                continue;
            }
            $users[$userId] = $user;
        }
        return array_values($users);
    }

    /**
     * One e-mail per recipient, so co-authors never see each other's address.
     */
    private function sendToEach($templateKey, $submission, array $recipients, array $params, $eventType)
    {
        $sent = 0;
        foreach ($recipients as $user) {
            try {
                $personal = $params + ['recipientName' => self::escape($user->getFullName())];
                if ($this->sendOne($templateKey, $submission, $user, $personal, $eventType)) {
                    $sent++;
                } else {
                    error_log('XML Editor comment mail: ' . $templateKey . ' not sent to user ' . (int) $user->getId());
                }
            } catch (\Throwable $e) {
                self::logFailure($templateKey . ' to user ' . (int) $user->getId(), $e);
            }
        }
        return $sent;
    }

    // --- OJS glue (replaced in tests) -----------------------------------------

    /**
     * @param string $roleGroup 'author' | 'editor'
     * @return int[] ids of users with a stage assignment in that role group
     */
    protected function assignedUserIds($submission, $roleGroup)
    {
        $stageAssignmentDao = DAORegistry::getDAO('StageAssignmentDAO'); /* @var $stageAssignmentDao StageAssignmentDAO */
        $ids = [];
        foreach (self::roleIdsFor($roleGroup) as $roleId) {
            $assignments = $stageAssignmentDao->getBySubmissionAndRoleId((int) $submission->getId(), $roleId);
            while ($assignment = $assignments->next()) {
                $ids[] = (int) $assignment->getUserId();
            }
        }
        return $ids;
    }

    protected function userById($userId)
    {
        $userDao = DAORegistry::getDAO('UserDAO'); /* @var $userDao UserDAO */
        return $userDao->getById((int) $userId);
    }

    protected function currentRequest()
    {
        return $this->request ?: Application::get()->getRequest();
    }

    protected function submissionContext($submission)
    {
        $request = $this->currentRequest();
        $context = $request->getContext();
        if ($context && (int) $context->getId() === (int) $submission->getData('contextId')) {
            return $context;
        }
        $contextDao = Application::getContextDAO();
        return $contextDao->getById((int) $submission->getData('contextId'));
    }

    /**
     * The plugin's comments page: page 'xmlEditor', op 'comments', arg = the
     * submission id (built on the comments branch).
     */
    protected function commentsUrl($submission)
    {
        $request = $this->currentRequest();
        $context = $this->submissionContext($submission);
        return $request->getDispatcher()->url(
            $request,
            ROUTE_PAGE,
            $context ? $context->getPath() : null,
            'xmlEditor',
            'comments',
            [(int) $submission->getId()]
        );
    }

    protected function mailLocale()
    {
        $context = $this->currentRequest()->getContext();
        return self::pickLocale($context ? $context->getPrimaryLocale() : null);
    }

    /**
     * Installs the plugin's two templates when they are missing. OJS only
     * installs plugin templates at install/upgrade time, so an existing
     * installation would otherwise send empty mails until its next upgrade.
     */
    protected function ensureTemplateInstalled($templateKey)
    {
        $emailTemplateDao = DAORegistry::getDAO('EmailTemplateDAO'); /* @var $emailTemplateDao EmailTemplateDAO */
        if ($emailTemplateDao->defaultTemplateIsInstalled($templateKey)) {
            return;
        }
        $pluginDir = dirname(__DIR__);
        $locales = [];
        foreach (self::TEMPLATE_LOCALES as $locale) {
            $file = $pluginDir . '/locale/' . $locale . '/emails.po';
            if (file_exists($file)) {
                AppLocale::registerLocaleFile($locale, $file);
                $locales[] = $locale;
            }
        }
        $emailTemplateDao->installEmailTemplates($pluginDir . '/emailTemplates.xml', $locales, false, $templateKey, true);
    }

    /**
     * Sends one templated mail and writes it to the submission e-mail log
     * (SubmissionMailTemplate::send logs like every core submission mail).
     *
     * @return bool true when sent
     */
    protected function sendOne($templateKey, $submission, $user, array $params, $eventType)
    {
        $this->ensureTemplateInstalled($templateKey);

        import('lib.pkp.classes.mail.SubmissionMailTemplate');
        $context = $this->submissionContext($submission);
        $mail = new SubmissionMailTemplate($submission, $templateKey, $this->mailLocale(), $context, false);
        if (!$mail->isEnabled() || trim((string) $mail->getBody()) === '') {
            return false;
        }
        // From the journal, not the API user or the author whose action triggered it.
        if ($context && $context->getData('contactEmail')) {
            $mail->setFrom($context->getData('contactEmail'), $context->getData('contactName'));
        }
        $mail->setEventType($eventType);
        $mail->addRecipient($user->getEmail(), $user->getFullName());
        $mail->assignParams($params);
        return (bool) $mail->send($this->currentRequest());
    }
}
