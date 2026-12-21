<?php

/**
 * controllers/PubreadyCommentsHandler.inc.php
 *
 * {journal}/xmlEditor/comments/{submissionId}       GET  the shared pubReady comments
 * {journal}/xmlEditor/commentAction/{submissionId}  POST reply | resolve | reopen
 *
 * A server-side proxy: the browser never talks to pubReady. The user is
 * authorised on the submission (PubreadyCommentsService::authorise) before
 * any call to pubReady, and every POST needs the OJS CSRF token.
 */
import('classes.handler.Handler');
import('plugins.generic.xmlEditor.classes.PubreadyCommentsService');
import('plugins.generic.xmlEditor.classes.PubreadyCommentsActions');
import('plugins.generic.xmlEditor.classes.PubreadyCommentsView');
import('plugins.generic.xmlEditor.classes.AgreementStatus');

class PubreadyCommentsHandler extends Handler
{
    /** @var bool the page uses the OJS backend layout */
    public $_isBackendPage = true;

    protected $plugin;

    public function __construct()
    {
        parent::__construct();
        $this->plugin = PluginRegistry::getPlugin('generic', XMLEDITOR_PLUGIN_NAME);
        // A first gate only; the per-submission check is PubreadyCommentsService::authorise.
        $this->addRoleAssignment(
            [ROLE_ID_SITE_ADMIN, ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_AUTHOR],
            ['comments', 'commentAction']
        );
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        import('lib.pkp.classes.security.authorization.ContextAccessPolicy');
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
        return parent::authorize($request, $args, $roleAssignments);
    }

    /** GET: list the comments pubReady shares with the author. */
    public function comments($args, $request)
    {
        $this->setupTemplate($request);
        $service = new PubreadyCommentsService($this->plugin);
        $access = $this->authorised($service, $args, $request);
        if ($access === null) {
            return;
        }
        $this->render($request, $service, $access, null, null);
    }

    /** POST: reply, resolve or reopen one comment, then back to the list. */
    public function commentAction($args, $request)
    {
        $this->setupTemplate($request);
        if (!$request->isPost() || !$request->checkCSRF()) {
            $this->deny(403);
            return;
        }
        $service = new PubreadyCommentsService($this->plugin);
        $access = $this->authorised($service, $args, $request);
        if ($access === null) {
            return;
        }
        $config = $service->config((int) $request->getContext()->getId());
        if ($config === null) {
            $this->render($request, $service, $access, PubreadyCommentsActions::KEY_UNAVAILABLE, null);
            return;
        }

        $submission = $access['submission'];
        $actor = $access['actor'];
        $notifyEditors = function ($action) use ($request, $submission, $actor) {
            import('plugins.generic.xmlEditor.classes.CommentMailer');
            (new CommentMailer($request))->notifyEditorsAuthorAction($submission, (string) $actor['name'], $action);
        };
        $result = PubreadyCommentsActions::perform(
            $service->client($config),
            (int) $access['submission']->getId(),
            [
                'commentAction' => $request->getUserVar('commentAction'),
                'commentId' => $request->getUserVar('commentId'),
                // Raw POST, not getUserVar(): that trims, and contract §3.3 keeps texts unchanged.
                'content' => $_POST['content'] ?? null,
                'note' => $_POST['note'] ?? null,
            ],
            $access['actor'],
            $notifyEditors
        );
        if ($result['ok']) {
            // Post/redirect/get: a reload does not send the reply twice.
            $request->redirectUrl($this->pageUrl($request, (int) $access['submission']->getId()) . '#comment-' . rawurlencode($result['keep']['commentId']));
            return;
        }
        // Failure: render the page again, keeping what the user typed.
        $this->render($request, $service, $access, $result['messageKey'], $result['keep']);
    }

    /** @return array|null the access answer, null when the response is already sent */
    private function authorised($service, $args, $request)
    {
        $submissionId = AgreementStatus::submissionIdFromArgs($args);
        if ($submissionId === null) {
            $this->deny(404);
            return null;
        }
        $access = $service->authorise($request, $submissionId);
        if ($access['status'] !== 200) {
            $this->deny($access['status']);
            return null;
        }
        return $access;
    }

    private function render($request, $service, array $access, $errorKey, $keep)
    {
        $submission = $access['submission'];
        $config = $service->config((int) $request->getContext()->getId());
        $view = ['openCount' => 0, 'comments' => []];
        $unavailable = true;
        if ($config !== null) {
            $result = $service->client($config)->listComments((int) $submission->getId(), $access['actor']);
            if ($result['ok']) {
                $view = PubreadyCommentsView::fromList($result['data']);
                $unavailable = false;
            }
        }

        $isAuthor = $access['actor']['role'] === 'author';
        $templateMgr = TemplateManager::getManager($request);
        // A <style> inside the page would be dropped by the backend's Vue app.
        $templateMgr->addStyleSheet(
            'xmlEditorPubreadyComments',
            $request->getBaseUrl() . '/' . $this->plugin->getPluginPath() . '/css/pubreadyComments.css',
            ['contexts' => 'backend']
        );
        $templateMgr->assign([
            'pageTitle' => __('plugins.generic.xmlEditor.comments.title'),
            'submissionId' => (int) $submission->getId(),
            'submissionTitle' => (string) $submission->getLocalizedTitle(),
            'backUrl' => $isAuthor
                ? $request->url(null, 'authorDashboard', 'submission', [(int) $submission->getId()])
                : $request->url(null, 'workflow', 'access', [(int) $submission->getId()]),
            'unavailable' => $unavailable,
            'openCount' => $view['openCount'],
            'comments' => $view['comments'],
            'errorKey' => $errorKey,
            'keep' => is_array($keep) ? $keep : ['commentId' => '', 'content' => '', 'note' => ''],
        ]);
        $templateMgr->display($this->plugin->getTemplateResource('pubreadyComments.tpl'));
    }

    private function pageUrl($request, $submissionId)
    {
        return $request->url(null, 'xmlEditor', 'comments', [(int) $submissionId]);
    }

    private function deny($status)
    {
        if ($status === 401) {
            Validation::redirectLogin();
            return;
        }
        if ($status === 404) {
            Application::get()->getRequest()->getDispatcher()->handle404();
            return;
        }
        header('HTTP/1.1 403 Forbidden');
        fatalError('403 Forbidden');
    }
}
