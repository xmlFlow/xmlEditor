<?php

/**
 * @file plugins/generic/xmlEditor/CommentMailLogEventType.php
 *
 * @brief Submission e-mail log event types of the author-comment e-mails.
 * Core has none for them; the values sit in core's author (0x2…) and editor
 * (0x3…) ranges, in a block core does not use.
 */

namespace APP\plugins\generic\xmlEditor;

use PKP\log\core\EmailLogEventType;

enum CommentMailLogEventType: int implements EmailLogEventType
{
    case COMMENTS_SHARED = 0x30F00001;
    case COMMENTS_AUTHOR_ACTION = 0x20F00001;
}
