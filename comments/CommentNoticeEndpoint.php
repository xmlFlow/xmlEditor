<?php

/**
 * @file plugins/generic/xmlEditor/comments/CommentNoticeEndpoint.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @trait CommentNoticeEndpoint
 *
 * @brief `POST {journal}/api/v1/xmlEditor/submissions/{submissionId}/comment-notice`
 *  body `{kind: "shared", count: 1..500}` → `{sent: n}`.
 *
 *  pubReady calls it with the journal's OJS API token after editors shared
 *  comments; the plugin then mails the submission's assigned authors. It is a
 *  trait so the plugin's full API controller (OJS main line with the API
 *  layer) can `use` it and call registerCommentNoticeRoute() in its own
 *  getGroupRoutes(); OJS allows only one controller per handler path.
 */

namespace APP\plugins\generic\xmlEditor\comments;

use APP\facades\Repo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

require_once __DIR__ . '/CommentMailRules.php';
require_once __DIR__ . '/CommentMailer.php';

trait CommentNoticeEndpoint
{
    /** Call inside getGroupRoutes(). Same token roles as the plugin's other write routes. */
    protected function registerCommentNoticeRoute(): void
    {
        Route::middleware([
            self::roleAuthorizer(CommentMailRules::NOTICE_CALLER_ROLES),
        ])->group(function () {
            Route::post('submissions/{submissionId}/comment-notice', $this->postCommentNotice(...))
                ->name('xmlEditor.commentNotice')
                ->whereNumber('submissionId');
        });
    }

    public function postCommentNotice(Request $illuminateRequest): JsonResponse
    {
        $request = $this->getRequest();
        $context = $request->getContext();
        $user = $request->getUser();
        $contextId = $context ? (int) $context->getId() : 0;

        // The route middleware already checks the role; checked again against
        // the request's own context so a token from another journal never passes.
        $hasRole = $user && $context && $user->hasRole(CommentMailRules::NOTICE_CALLER_ROLES, $contextId);

        $submission = Repo::submission()->get((int) $illuminateRequest->route('submissionId'));
        $decision = CommentMailRules::decideNotice(
            (bool) $hasRole,
            $submission ? (int) $submission->getData('contextId') : null,
            $contextId,
            (string) $illuminateRequest->getContent()
        );
        if ($decision['status'] !== 200) {
            return response()->json(['error' => $decision['error']], $decision['status']);
        }

        $sent = $this->commentMailer()->notifyAuthorsShared($submission, $decision['count']);
        return response()->json(['sent' => $sent], 200);
    }

    /** Seam for a URL helper from the comments page branch. */
    protected function commentMailer(): CommentMailer
    {
        return new CommentMailer();
    }
}
