<?php

/**
 * @file plugins/generic/xmlEditor/comments/CommentsPage.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class CommentsPage
 *
 * @brief The one address of the comments page ({journal}/xmlEditor/comments/
 *  {submissionId}): the page handler is registered for it, the workflow entry
 *  links to it and the comment e-mails link to it.
 */

namespace APP\plugins\generic\xmlEditor\comments;

use APP\core\Application;

class CommentsPage
{
    public const PAGE = 'xmlEditor';
    public const OP = 'comments';

    /**
     * @param ?string $contextPath null = the request's journal
     */
    public static function url($request, ?string $contextPath, int $submissionId): string
    {
        return $request->getDispatcher()->url(
            $request,
            Application::ROUTE_PAGE,
            $contextPath,
            self::PAGE,
            self::OP,
            [(string) $submissionId]
        );
    }
}
