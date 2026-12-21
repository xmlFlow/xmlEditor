<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyCommentsPage.php
 *
 * @class PubreadyCommentsPage
 *
 * @brief The address of the pubReady comments page,
 *  {journal}/xmlEditor/comments/{submissionId}, built in one place for the
 *  page route (XmlEditorPlugin::callbackLoadHandler), the dashboard tab, the
 *  handler's redirect and the link in the comment e-mails.
 */

namespace APP\plugins\generic\xmlEditor;

use APP\core\Application;

final class PubreadyCommentsPage
{
    public const PAGE = 'xmlEditor';
    public const OP_COMMENTS = 'comments';
    public const OP_ACTION = 'commentAction';

    /**
     * Built through the PAGE router, never $request->url(): on an API request
     * (the comment-notice route) the request's own router is the API router.
     *
     * @param string|null $contextPath the journal's path; null = the request's journal
     * @param array<string, string>|null $params query parameters (show, done)
     */
    public static function url($request, ?string $contextPath, int $submissionId, string $op = self::OP_COMMENTS, ?string $anchor = null, ?array $params = null): string
    {
        return (string) Application::get()->getDispatcher()->url(
            $request,
            Application::ROUTE_PAGE,
            $contextPath,
            self::PAGE,
            $op,
            [$submissionId],
            $params,
            $anchor
        );
    }
}
