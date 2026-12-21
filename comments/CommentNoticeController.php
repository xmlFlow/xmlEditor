<?php

/**
 * @file plugins/generic/xmlEditor/comments/CommentNoticeController.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class CommentNoticeController
 *
 * @brief The smallest API controller that serves the comment-notice route on
 *  this line, which has no API controller of its own yet. When the plugin's
 *  full XmlEditorController arrives (same handler path `xmlEditor`), drop
 *  this class and `use CommentNoticeEndpoint` there instead: OJS refuses two
 *  controllers on one handler path.
 */

namespace APP\plugins\generic\xmlEditor\comments;

use PKP\core\PKPBaseController;

require_once __DIR__ . '/CommentNoticeEndpoint.php';

class CommentNoticeController extends PKPBaseController
{
    use CommentNoticeEndpoint;

    public function getHandlerPath(): string
    {
        return 'xmlEditor';
    }

    public function getRouteGroupMiddleware(): array
    {
        return ['has.user'];
    }

    public function getGroupRoutes(): void
    {
        $this->registerCommentNoticeRoute();
    }
}
