<?php

/**
 * @file plugins/generic/xmlEditor/controllers/PubreadyCommentsHandler.php
 *
 * @class PubreadyCommentsHandler
 *
 * @brief The pubReady comments page of one submission and its POST actions:
 *  GET  {journal}/xmlEditor/comments/{submissionId}
 *  POST {journal}/xmlEditor/commentAction/{submissionId}  (action, commentId, text, csrfToken)
 *
 * OJS checks the session and that the user has an author or editorial role in
 * the journal; PubreadyCommentsController then checks the user's role on THIS
 * submission before anything goes to pubReady.
 */

namespace APP\plugins\generic\xmlEditor\controllers;

use APP\facades\Repo;
use APP\handler\Handler;
use APP\plugins\generic\xmlEditor\PubreadyCommentsClient;
use APP\plugins\generic\xmlEditor\PubreadyCommentsController;
use APP\plugins\generic\xmlEditor\PubreadyCommentsPage;
use APP\plugins\generic\xmlEditor\PubreadyCommentsView;
use APP\plugins\generic\xmlEditor\XmlEditorPlugin;
use APP\template\TemplateManager;
use Carbon\Carbon;
use PKP\core\PKPString;
use PKP\facades\Locale;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\Role;

class PubreadyCommentsHandler extends Handler
{
    /** Loads the backend scripts and styles (PKPHandler::setupTemplate). */
    public $_isBackendPage = true;

    public function __construct(private XmlEditorPlugin $plugin)
    {
        parent::__construct();
        $this->addRoleAssignment(
            [Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT, Role::ROLE_ID_AUTHOR],
            [PubreadyCommentsPage::OP_COMMENTS, PubreadyCommentsPage::OP_ACTION]
        );
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
        return parent::authorize($request, $args, $roleAssignments);
    }

    public function comments($args, $request)
    {
        $submission = $this->submissionOf($args, $request);
        $controller = $this->plugin->pubreadyCommentsController($request, $submission);
        $this->refuseWithoutAccess($request, $controller);
        // Whitelisted: only these words reach the template.
        $show = $request->getUserVar('show') === 'resolved' ? 'resolved' : 'open';
        $done = in_array($request->getUserVar('done'), PubreadyCommentsController::ACTIONS, true) ? (string) $request->getUserVar('done') : null;
        $this->render($request, $submission, $controller->page((int) $submission->getId()), null, null, $show, $done);
    }

    public function commentAction($args, $request)
    {
        $submission = $this->submissionOf($args, $request);
        $controller = $this->plugin->pubreadyCommentsController($request, $submission);
        // Before the CSRF answer too: that page also prints the submission title.
        $this->refuseWithoutAccess($request, $controller);
        if (!$request->isPost() || !$request->checkCSRF()) {
            http_response_code(400);
            $this->render($request, $submission, ['status' => 400, 'state' => 'unavailable', 'role' => null, 'openCount' => 0, 'comments' => []], 'plugins.generic.xmlEditor.comments.error.expired', null);
            return;
        }
        $action = (string) $request->getUserVar('action');
        $commentId = (string) $request->getUserVar('commentId');
        // Raw POST, not getUserVar(): that trims, and contract §3.3 keeps texts unchanged.
        $text = $_POST['text'] ?? null;
        $text = is_string($text) ? $text : '';

        $result = $controller->act((int) $submission->getId(), $action, $commentId, $text);

        if ($result['state'] === 'done') {
            // Post/redirect/get, so a reload does not send the action twice. The
            // page says what happened (done=); a resolved comment has left the
            // Open tab, so that redirect lands on the notice, not on an anchor.
            $request->redirectUrl(PubreadyCommentsPage::url(
                $request,
                null,
                (int) $submission->getId(),
                PubreadyCommentsPage::OP_COMMENTS,
                $action === 'resolve' ? null : $this->anchor($commentId),
                ['done' => $action]
            ));
            return;
        }

        // Show the page again with the typed text kept in its form.
        $page = $result['state'] === 'forbidden'
            ? ['status' => 403, 'state' => 'forbidden', 'role' => null, 'openCount' => 0, 'comments' => []]
            : $controller->page((int) $submission->getId());
        // The tab the acted-on comment was in, so the kept text is on screen.
        $show = $action === 'reopen' ? 'resolved' : 'open';
        $this->render($request, $submission, $page, $result['messageKey'], ['commentId' => $commentId, 'action' => $action, 'text' => $text], $show);
    }

    /** The submission of the path, in this journal; else a 404. */
    private function submissionOf(array $args, $request)
    {
        $raw = (string) ($args[0] ?? '');
        $context = $request->getContext();
        $submission = preg_match('/^[1-9][0-9]{0,9}$/D', $raw) && (int) $raw <= 2147483647 ? Repo::submission()->get((int) $raw) : null;
        if (!$submission || !$context || (int) $submission->getData('contextId') !== (int) $context->getId()) {
            $request->getDispatcher()->handle404();
            exit;
        }
        return $submission;
    }

    /**
     * Any role in the journal reaches this handler; without a role on THIS
     * submission nothing is rendered, so another author's unpublished title
     * never shows.
     */
    private function refuseWithoutAccess($request, $controller): void
    {
        if (!$controller->mayAccess()) {
            $request->getRouter()->handleAuthorizationFailure($request, 'user.authorization.accessDenied');
            exit;
        }
    }

    private function anchor(string $commentId): ?string
    {
        return preg_match('/^[A-Za-z0-9-]{1,36}$/D', $commentId) ? 'comment-' . $commentId : null;
    }

    /**
     * A "Y-m-d H:i" UTC date in the journal's short date-time format, the
     * user's language and OJS's time zone, as OJS prints its own dates; the
     * UTC text when that cannot be done.
     *
     * @return \Closure(string): string
     */
    private function dateFormatter($request): \Closure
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
                    $date = Carbon::createFromFormat('Y-m-d H:i', $utc, 'UTC');
                    if ($date) {
                        return $date->setTimezone(date_default_timezone_get())->locale($locale)->translatedFormat($format);
                    }
                } catch (\Throwable) {
                }
            }
            return $utc . ' UTC';
        };
    }

    private function render($request, $submission, array $page, ?string $messageKey, ?array $kept, string $show = 'open', ?string $done = null): void
    {
        if ($page['status'] !== 200) {
            http_response_code($page['status']);
        }
        $submissionId = (int) $submission->getId();
        $backUrl = $page['role'] === 'editor'
            ? $request->url(null, 'workflow', 'access', [$submissionId])
            : $request->url(null, 'authorDashboard', 'submission', [$submissionId]);

        $this->setupTemplate($request);
        $templateMgr = TemplateManager::getManager($request);
        // A <style> in the template would be dropped by the Vue compiler of backend.tpl.
        $templateMgr->addStyleSheet(
            'xmlEditorPubreadyComments',
            $request->getBaseUrl() . '/' . $this->plugin->getPluginPath() . '/css/pubreadyComments.css',
            ['contexts' => 'backend']
        );
        $shown = PubreadyCommentsView::forPage($page['comments'], $this->dateFormatter($request));
        $templateMgr->assign([
            'pageTitle' => __('plugins.generic.xmlEditor.comments.title'),
            'pubreadyState' => $page['state'],
            'pubreadyComments' => $shown['comments'],
            'pubreadyOpenCount' => $page['openCount'],
            'pubreadyOpenTotal' => $shown['openTotal'],
            'pubreadyResolvedTotal' => $shown['resolvedTotal'],
            'pubreadyTotal' => $shown['total'],
            'pubreadyProgressPct' => $shown['progressPct'],
            'pubreadyShow' => $show,
            'pubreadyDone' => $done,
            'pubreadyOpenTabUrl' => PubreadyCommentsPage::url($request, null, $submissionId),
            'pubreadyResolvedTabUrl' => PubreadyCommentsPage::url($request, null, $submissionId, PubreadyCommentsPage::OP_COMMENTS, null, ['show' => 'resolved']),
            'pubreadyMessageKey' => $messageKey,
            'pubreadyKept' => $kept ?? ['commentId' => '', 'action' => '', 'text' => ''],
            'pubreadySubmissionId' => $submissionId,
            'pubreadySubmissionTitle' => $page['state'] === 'forbidden' ? '' : (string) $submission->getCurrentPublication()?->getLocalizedFullTitle(),
            'pubreadyBackUrl' => $backUrl,
            'pubreadyActionUrl' => PubreadyCommentsPage::url($request, null, $submissionId, PubreadyCommentsPage::OP_ACTION),
            'pubreadyMaxContent' => PubreadyCommentsClient::MAX_CONTENT,
            'pubreadyMaxNote' => PubreadyCommentsClient::MAX_NOTE,
        ]);
        $templateMgr->display($this->plugin->getTemplateResource('pubreadyComments.tpl'));
    }
}
