<?php

/**
 * @file plugins/generic/xmlEditor/comments/CommentsHandler.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class CommentsHandler
 *
 * @brief Page handler for {journal}/xmlEditor/comments/{submissionId} (the
 *  comments page), …/commentAction/{submissionId} (POST reply / resolve /
 *  reopen) and …/commentsSummary/{submissionId} (JSON for the workflow entry).
 *
 *  OJS decides who the user is and what they may do; CommentsAccess turns
 *  that into the signed actor, CommentsActions does the rest. The submission
 *  is checked against the user BEFORE any call to pubReady.
 */

namespace APP\plugins\generic\xmlEditor\comments;

use APP\core\Application;
use APP\facades\Repo;
use APP\handler\Handler;
use APP\template\TemplateManager;
use Illuminate\Support\Facades\DB;
use PKP\plugins\Plugin;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\Role;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CommentsHandler extends Handler
{
    public const OPS = [CommentsPage::OP, 'commentAction', 'commentsSummary'];

    /** The summary feeds a page that is already loading: fail fast. */
    private const SUMMARY_TIMEOUT_SECONDS = 2.0;

    private const MESSAGES = [
        'done.reply' => 'plugins.generic.xmlEditor.comments.done.reply',
        'done.resolve' => 'plugins.generic.xmlEditor.comments.done.resolve',
        'done.reopen' => 'plugins.generic.xmlEditor.comments.done.reopen',
        'invalid_content' => 'plugins.generic.xmlEditor.comments.error.content',
        'invalid_note' => 'plugins.generic.xmlEditor.comments.error.note',
        'conflict' => 'plugins.generic.xmlEditor.comments.error.conflict',
        'unavailable' => 'plugins.generic.xmlEditor.comments.unavailable',
    ];

    public function __construct(private Plugin $plugin)
    {
        parent::__construct();
        // Coarse gate only (logged in, some role in this journal); the
        // per-submission rule is CommentsAccess, checked in every op.
        $this->addRoleAssignment(
            [Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT, Role::ROLE_ID_AUTHOR],
            self::OPS
        );
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
        return parent::authorize($request, $args, $roleAssignments);
    }

    /** GET: the comments page. */
    public function comments($args, $request)
    {
        $submissionId = $this->submissionIdFrom($args);
        $actor = $this->actorFor($request, $submissionId);
        if ($actor === null) {
            throw new AccessDeniedHttpException();
        }
        $done = (string) $request->getUserVar('done');
        $message = in_array($done, CommentsActions::ACTIONS, true) ? ['key' => self::MESSAGES['done.' . $done], 'type' => 'success'] : null;
        return $this->renderPage($request, $submissionId, $actor, $message, null);
    }

    /** POST: reply, resolve or reopen, then back to the page. */
    public function commentAction($args, $request)
    {
        $submissionId = $this->submissionIdFrom($args);
        if (!$request->isPost()) {
            $request->redirect(null, 'xmlEditor', 'comments', [(string) $submissionId]);
            return;
        }
        $actor = $this->actorFor($request, $submissionId);
        $action = (string) $request->getUserVar('commentAction');
        $result = $this->actions($request, PubreadyCommentsClient::TIMEOUT_SECONDS, $this->editorNotifier())->act(
            $action,
            $actor,
            $request->checkCSRF(),
            $submissionId,
            $request->getUserVar('commentId'),
            // Raw POST, not getUserVar(): that trims, and contract §3.3 keeps texts unchanged.
            ['content' => $_POST['content'] ?? null, 'note' => $_POST['note'] ?? null]
        );

        switch ($result['state']) {
            case 'forbidden':
                throw new AccessDeniedHttpException();
            case 'done':
                // Post/redirect/get: a reload never sends the reply twice.
                $request->redirect(null, 'xmlEditor', 'comments', [(string) $submissionId], ['done' => $action], 'comment-' . $result['commentId']);
                return;
            case 'invalid':
                $message = ['key' => self::MESSAGES[$result['error']] ?? self::MESSAGES['unavailable'], 'type' => 'error'];
                break;
            case 'conflict':
                $message = ['key' => self::MESSAGES['conflict'], 'type' => 'error'];
                break;
            default:
                $message = ['key' => self::MESSAGES['unavailable'], 'type' => 'error'];
        }
        // The typed text stays in the form of that comment.
        $keep = isset($result['keep']) ? ['commentId' => (string) ($result['commentId'] ?? ''), 'content' => $result['keep']['content'], 'note' => $result['keep']['note']] : null;
        return $this->renderPage($request, $submissionId, $actor, $message, $keep);
    }

    /** GET: {visible, openCount, url} for the workflow header entry. */
    public function commentsSummary($args, $request)
    {
        $submissionId = $this->submissionIdFrom($args);
        $actor = $this->actorFor($request, $submissionId);
        $summary = $this->actions($request, self::SUMMARY_TIMEOUT_SECONDS)->summary($actor, $submissionId);
        if ($summary['visible']) {
            $summary['url'] = CommentsPage::url($request, null, $submissionId);
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($summary, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    private function renderPage($request, int $submissionId, array $actor, ?array $message, ?array $keep)
    {
        $page = $this->actions($request)->page($actor, $submissionId);
        $this->setupTemplate($request);
        $templateMgr = TemplateManager::getManager($request);
        // A <style> in the template would be dropped by the Vue compiler of backend.tpl.
        $templateMgr->addStyleSheet(
            'xmlEditorComments',
            $request->getBaseUrl() . '/' . $this->plugin->getPluginPath() . '/css/comments.css',
            ['contexts' => 'backend']
        );
        $templateMgr->assign([
            'pageTitle' => __('plugins.generic.xmlEditor.comments.title'),
            'submissionId' => $submissionId,
            'submissionTitle' => $this->submissionTitle($submissionId),
            'commentsState' => $page['state'],
            'comments' => $page['comments'] ?? [],
            'openCount' => $page['openCount'] ?? 0,
            'commentsMessage' => $message,
            'keep' => $keep,
            'maxContent' => CommentsInput::MAX_CONTENT,
            'maxNote' => CommentsInput::MAX_NOTE,
            'commentsListTemplate' => $this->plugin->getTemplateResource('commentsList.tpl'),
        ]);
        header('Cache-Control: no-store');
        return $templateMgr->display($this->plugin->getTemplateResource('comments.tpl'));
    }

    private function submissionIdFrom($args): int
    {
        $id = CommentsInput::submissionId(is_array($args) ? ($args[0] ?? null) : null);
        if ($id === null) {
            throw new NotFoundHttpException();
        }
        return $id;
    }

    /** The signed actor, or null when this user may not see the submission's comments. */
    private function actorFor($request, int $submissionId): ?array
    {
        $user = $request->getUser();
        $context = $request->getContext();
        if (!$user || !$context) {
            return null;
        }
        $submission = Repo::submission()->get($submissionId);
        if (!$submission) {
            return null;
        }
        $contextId = (int) $context->getId();
        $role = CommentsAccess::roleFor(
            (int) $submission->getData('contextId') === $contextId,
            $user->hasRole([Role::ROLE_ID_SITE_ADMIN], Application::SITE_CONTEXT_ID),
            $user->hasRole([Role::ROLE_ID_MANAGER], $contextId),
            $this->stageRoleIds($submissionId, (int) $user->getId())
        );
        return $role === null ? null : CommentsAccess::actor((int) $user->getId(), (string) $user->getFullName(), (string) $user->getUsername(), $role);
    }

    /** @return int[] role ids of the user's stage assignments on the submission */
    private function stageRoleIds(int $submissionId, int $userId): array
    {
        return DB::table('stage_assignments as sa')
            ->join('user_groups as ug', 'ug.user_group_id', '=', 'sa.user_group_id')
            ->where('sa.submission_id', '=', $submissionId)
            ->where('sa.user_id', '=', $userId)
            ->pluck('ug.role_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function submissionTitle(int $submissionId): string
    {
        $submission = Repo::submission()->get($submissionId);
        $publication = $submission?->getCurrentPublication();
        return $publication ? (string) $publication->getLocalizedFullTitle() : '';
    }

    /**
     * The editors' e-mail after an author's reply/resolve/reopen. CommentsActions
     * decides whether to call it (notifyEditors === true, role author);
     * CommentMailer never throws.
     */
    private function editorNotifier(): callable
    {
        return function (int $submissionId, string $actorName, string $mailAction): void {
            $submission = Repo::submission()->get($submissionId);
            if ($submission) {
                (new CommentMailer())->notifyEditorsAuthorAction($submission, $actorName, $mailAction);
            }
        };
    }

    private function actions($request, float $timeout = PubreadyCommentsClient::TIMEOUT_SECONDS, ?callable $notifyEditors = null): CommentsActions
    {
        $contextId = (int) $request->getContext()->getId();
        $baseUrl = (string) $this->plugin->getSetting($contextId, CommentsSettings::BASE_URL);
        $journalId = (string) $this->plugin->getSetting($contextId, CommentsSettings::JOURNAL_ID);
        $secret = (string) $this->plugin->getSetting($contextId, CommentsSettings::SECRET);
        $client = null;
        if (CommentsSettings::isConfigured($baseUrl, $journalId, $secret)) {
            $client = new PubreadyCommentsClient(
                Application::get()->getHttpClient(),
                CommentsSettings::normaliseBaseUrl($baseUrl),
                $journalId,
                PubreadyCommentsClient::decodeSecret($secret),
                null,
                null,
                $timeout
            );
        }
        return new CommentsActions($client, fn (string $line) => error_log($line), $notifyEditors);
    }
}
