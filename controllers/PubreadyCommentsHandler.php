<?php

/**
 * @file plugins/generic/xmlEditor/controllers/PubreadyCommentsHandler.php
 *
 * @class PubreadyCommentsHandler
 *
 * @brief The pubReady comments page of one submission
 * ({journal}/xmlEditor/pubreadyComments/{submissionId}) and the open count for
 * the workflow entry ({journal}/xmlEditor/pubreadyCommentsCount/{submissionId}).
 * A server-side proxy: the browser never talks to pubReady, and pubReady is
 * only called after this handler has authorised the user on the submission.
 */

namespace APP\plugins\generic\xmlEditor\controllers;

use APP\core\Application;
use APP\facades\Repo;
use APP\handler\Handler;
use APP\plugins\generic\xmlEditor\CommentMailer;
use APP\plugins\generic\xmlEditor\GuzzlePubreadyTransport;
use APP\plugins\generic\xmlEditor\PubreadyCommentsAccess;
use APP\plugins\generic\xmlEditor\PubreadyCommentsClient;
use APP\plugins\generic\xmlEditor\PubreadyCommentsConfig;
use APP\plugins\generic\xmlEditor\PubreadyCommentsEditorNotice;
use APP\plugins\generic\xmlEditor\PubreadyCommentsInput;
use APP\plugins\generic\xmlEditor\PubreadyCommentsSettings;
use APP\plugins\generic\xmlEditor\PubreadyCommentsView;
use APP\plugins\generic\xmlEditor\XmlEditorPlugin;
use APP\submission\Submission;
use APP\template\TemplateManager;
use Carbon\Carbon;
use PKP\core\JSONMessage;
use PKP\core\PKPRequest;
use PKP\core\PKPString;
use PKP\facades\Locale;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\Role;
use PKP\stageAssignment\StageAssignment;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PubreadyCommentsHandler extends Handler
{
    /** The workflow entry must not hold the page up; on timeout the count is hidden. */
    public const COUNT_TIMEOUT = 2.0;

    /** Success notices after a redirect; only these keys are ever shown. */
    private const DONE_KEYS = [
        'reply' => 'plugins.generic.xmlEditor.pubreadyComments.done.reply',
        'resolve' => 'plugins.generic.xmlEditor.pubreadyComments.done.resolve',
        'reopen' => 'plugins.generic.xmlEditor.pubreadyComments.done.reopen',
    ];

    public $_isBackendPage = true;

    public function __construct(private XmlEditorPlugin $plugin)
    {
        parent::__construct();
        // The per-submission rule (author of it, or its editor) is applied in
        // authorise(); these roles only let the request reach it.
        $this->addRoleAssignment(
            [Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT, Role::ROLE_ID_AUTHOR],
            ['pubreadyComments', 'pubreadyCommentsCount']
        );
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
        return parent::authorize($request, $args, $roleAssignments);
    }

    /** GET shows the comments; POST runs reply / resolve / reopen. */
    public function pubreadyComments(array $args, PKPRequest $request): void
    {
        try {
            [$submission, $actor] = $this->authorise($args, $request);
        } catch (AccessDeniedHttpException) {
            $this->refuse($request);
            return;
        }
        $this->setupTemplate($request);
        $submissionId = (int) $submission->getId();
        $config = $this->config($request);

        $view = ['error' => null, 'keptCommentId' => null, 'keptAction' => null, 'keptText' => null];

        if ($request->isPost()) {
            if (!$request->checkCSRF()) {
                $this->refuse($request);
                return;
            }
            if ($config === null) {
                $view['error'] = 'plugins.generic.xmlEditor.pubreadyComments.unavailable';
            } else {
                // Raw POST, not getUserVar(): that trims, and the contract keeps texts unchanged.
                $post = [
                    'action' => $request->getUserVar('action'),
                    'commentId' => $request->getUserVar('commentId'),
                    'content' => $_POST['content'] ?? null,
                    'note' => $_POST['note'] ?? null,
                ];
                $input = PubreadyCommentsInput::parse($post);
                if ($input['ok']) {
                    $error = $this->runAction($this->client($config), $submission, $actor, $input);
                    if ($error === null) {
                        // A resolved comment has left the Open tab: land on the notice, else on the comment.
                        $anchor = $input['action'] === 'resolve' ? null : 'xpc-comment-' . $input['commentId'];
                        $request->redirectUrl($request->url(null, 'xmlEditor', 'pubreadyComments', [(string) $submissionId], ['done' => $input['action']], $anchor));
                        return;
                    }
                    $view['error'] = $error;
                } else {
                    $view['error'] = $input['errorKey'];
                }
                $view['keptCommentId'] = is_string($post['commentId']) ? $post['commentId'] : null;
                $view['keptAction'] = is_string($post['action']) ? $post['action'] : null;
                $view['keptText'] = is_string($post['content']) ? $post['content'] : (is_string($post['note']) ? $post['note'] : null);
            }
        }

        $list = null;
        $unavailable = false;
        if ($config !== null) {
            $result = $this->client($config)->listComments($submissionId, $actor);
            if ($result['ok']) {
                $list = PubreadyCommentsView::fromList($result['data']);
            } else {
                error_log(PubreadyCommentsClient::logLine('list', $submissionId, $result));
                $unavailable = true;
            }
        }

        $done = $request->getUserVar('done');
        // Whitelisted: only these words reach the template. After a failed
        // reopen the comment is still in the Resolved tab, with the message.
        $show = $request->getUserVar('show') === 'resolved' || ($request->isPost() && $view['keptAction'] === 'reopen') ? 'resolved' : 'open';
        $shown = PubreadyCommentsView::forPage($list['comments'] ?? [], $this->dateFormatter($request));
        $templateMgr = TemplateManager::getManager($request);
        // A <style> in the template would be dropped by the Vue compiler of backend.tpl.
        $templateMgr->addStyleSheet(
            'xmlEditorPubreadyComments',
            $request->getBaseUrl() . '/' . $this->plugin->getPluginPath() . '/css/pubreadyComments.css',
            ['contexts' => 'backend']
        );
        $templateMgr->assign([
            'pageTitle' => __('plugins.generic.xmlEditor.pubreadyComments.title'),
            'submissionId' => $submissionId,
            'submissionTitle' => (string) $submission->getCurrentPublication()?->getLocalizedFullTitle(null, 'text'),
            'configured' => $config !== null,
            'unavailable' => $unavailable,
            'openCount' => $list['openCount'] ?? 0,
            'comments' => $shown['comments'],
            'openTotal' => $shown['openTotal'],
            'resolvedTotal' => $shown['resolvedTotal'],
            'total' => $shown['total'],
            'progressPct' => $shown['progressPct'],
            'show' => $show,
            'backUrl' => $request->url(null, 'dashboard', $actor['role'] === 'editor' ? 'editorial' : 'mySubmissions', null, ['workflowSubmissionId' => $submissionId]),
            'openTabUrl' => $request->url(null, 'xmlEditor', 'pubreadyComments', [(string) $submissionId]),
            'resolvedTabUrl' => $request->url(null, 'xmlEditor', 'pubreadyComments', [(string) $submissionId], ['show' => 'resolved']),
            'actionUrl' => $request->url(null, 'xmlEditor', 'pubreadyComments', [(string) $submissionId]),
            'doneKey' => is_string($done) ? (self::DONE_KEYS[$done] ?? null) : null,
            'errorKey' => $view['error'],
            'keptCommentId' => $view['keptCommentId'],
            'keptAction' => $view['keptAction'],
            'keptText' => $view['keptText'],
            'maxContent' => PubreadyCommentsInput::MAX_CONTENT,
            'maxNote' => PubreadyCommentsInput::MAX_NOTE,
        ]);
        $templateMgr->display($this->plugin->getTemplateResource('pubreadyComments.tpl'));
    }

    /**
     * A "Y-m-d H:i UTC" date in the journal's short date-time format, the
     * user's language and OJS's time zone, as OJS prints its own dates; the
     * UTC text when that cannot be done.
     *
     * @return \Closure(string): string
     */
    private function dateFormatter(PKPRequest $request): \Closure
    {
        try {
            $format = PKPString::convertStrftimeFormat((string) $request->getContext()->getLocalizedDateTimeFormatShort());
            $locale = (string) Locale::getLocale();
        } catch (\Throwable) {
            $format = '';
            $locale = '';
        }
        return function (string $utc) use ($format, $locale): string {
            if ($format !== '') {
                try {
                    $date = Carbon::createFromFormat('Y-m-d H:i \U\T\C', $utc, 'UTC');
                    if ($date) {
                        return $date->setTimezone(date_default_timezone_get())->locale($locale)->translatedFormat($format);
                    }
                } catch (\Throwable) {
                }
            }
            return $utc;
        };
    }

    /**
     * OJS's own "not allowed" page (login first when logged out). An
     * AccessDeniedHttpException is not caught by OJS 3.5 and ends as an empty 500.
     */
    private function refuse(PKPRequest $request): void
    {
        $request->getRouter()->handleAuthorizationFailure($request, 'user.authorization.accessDenied');
    }

    /**
     * {show, openCount} for the workflow entry. Never an error status: no
     * access or no settings = show:false; pubReady down = no count.
     */
    public function pubreadyCommentsCount(array $args, PKPRequest $request): JSONMessage
    {
        try {
            [$submission, $actor] = $this->authorise($args, $request);
        } catch (AccessDeniedHttpException|NotFoundHttpException) {
            return new JSONMessage(true, ['show' => false]);
        }
        $config = $this->config($request);
        if ($config === null) {
            return new JSONMessage(true, ['show' => false]);
        }

        $submissionId = (int) $submission->getId();
        $result = $this->client($config)->listComments($submissionId, $actor, self::COUNT_TIMEOUT);
        if (!$result['ok']) {
            error_log(PubreadyCommentsClient::logLine('count', $submissionId, $result));
        }
        return new JSONMessage(true, [
            'show' => true,
            'openCount' => $result['ok'] ? PubreadyCommentsView::openCount($result['data']) : null,
            'url' => $request->url(null, 'xmlEditor', 'pubreadyComments', [(string) $submissionId]),
        ]);
    }

    /**
     * The submission (in this journal) and the actor, or 404 / 403. Must run
     * before anything is sent to pubReady: pubReady trusts this decision.
     *
     * @return array{0: Submission, 1: array{ojsUserId: int, name: string, role: string}}
     */
    private function authorise(array $args, PKPRequest $request): array
    {
        $submissionId = PubreadyCommentsInput::submissionId($args);
        $context = $request->getContext();
        $user = $request->getUser();
        if ($submissionId === null || !$context || !$user) {
            throw new NotFoundHttpException();
        }
        $submission = Repo::submission()->get($submissionId);
        if (!$submission || (int) $submission->getData('contextId') !== (int) $context->getId()) {
            throw new NotFoundHttpException();
        }

        $contextRoleIds = array_map(fn ($role) => (int) $role->getId(), $user->getRoles((int) $context->getId()));
        $assignedRoleIds = StageAssignment::withSubmissionIds([$submissionId])
            ->withUserId((int) $user->getId())
            ->withRoleIds([Role::ROLE_ID_AUTHOR, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT])
            ->pluck('ug.role_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $role = PubreadyCommentsAccess::roleFor(
            $user->hasRole([Role::ROLE_ID_SITE_ADMIN], Application::SITE_CONTEXT_ID),
            $contextRoleIds,
            $assignedRoleIds
        );
        if ($role === null) {
            throw new AccessDeniedHttpException();
        }
        return [$submission, PubreadyCommentsAccess::actor((int) $user->getId(), $user->getFullName(), $role)];
    }

    /** @return ?string null on success, else the locale key of the message to show. */
    private function runAction(PubreadyCommentsClient $client, Submission $submission, array $actor, array $input): ?string
    {
        $submissionId = (int) $submission->getId();
        $result = match ($input['action']) {
            'reply' => $client->reply($submissionId, $input['commentId'], $actor, $input['text']),
            'resolve' => $client->resolve($submissionId, $input['commentId'], $actor, $input['text']),
            'reopen' => $client->reopen($submissionId, $input['commentId'], $actor),
        };
        if ($result['ok']) {
            // After pubReady has answered: the author's action stands even if the mail fails.
            PubreadyCommentsEditorNotice::afterAction(
                $result,
                $actor,
                $input['action'],
                $submission,
                new CommentMailer($this->plugin),
                'error_log'
            );
            return null;
        }
        error_log(PubreadyCommentsClient::logLine($input['action'], $submissionId, $result));
        return match ($result['error']) {
            'invalid_content' => 'plugins.generic.xmlEditor.pubreadyComments.error.content',
            'invalid_note' => 'plugins.generic.xmlEditor.pubreadyComments.error.note',
            'comment_not_open', 'comment_not_closed' => 'plugins.generic.xmlEditor.pubreadyComments.error.changed',
            'not_found' => 'plugins.generic.xmlEditor.pubreadyComments.error.notFound',
            default => 'plugins.generic.xmlEditor.pubreadyComments.unavailable',
        };
    }

    private function config(PKPRequest $request): ?PubreadyCommentsConfig
    {
        $contextId = (int) $request->getContext()->getId();
        return PubreadyCommentsSettings::config(
            $this->plugin->getSetting($contextId, PubreadyCommentsSettings::BASE_URL),
            $this->plugin->getSetting($contextId, PubreadyCommentsSettings::JOURNAL_ID),
            $this->plugin->getSetting($contextId, PubreadyCommentsSettings::SECRET)
        );
    }

    private function client(PubreadyCommentsConfig $config): PubreadyCommentsClient
    {
        return new PubreadyCommentsClient($config, new GuzzlePubreadyTransport(Application::get()->getHttpClient()));
    }
}
