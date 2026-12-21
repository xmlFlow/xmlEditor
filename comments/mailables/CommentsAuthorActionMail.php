<?php

/**
 * @file plugins/generic/xmlEditor/comments/mailables/CommentsAuthorActionMail.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class CommentsAuthorActionMail
 *
 * @brief Sent to the editors assigned to a submission when an author replied to, resolved or reopened a comment.
 *  Editable under Workflow → Emails; texts in locale/<code>/emails.po.
 */

namespace APP\plugins\generic\xmlEditor\comments\mailables;

use APP\submission\Submission;
use PKP\context\Context;
use PKP\mail\Mailable;
use PKP\mail\traits\Configurable;
use PKP\mail\traits\Recipient;
use PKP\security\Role;

class CommentsAuthorActionMail extends Mailable
{
    use Configurable;
    use Recipient;

    protected static ?string $name = 'plugins.generic.xmlEditor.commentMail.authorAction.name';
    protected static ?string $description = 'plugins.generic.xmlEditor.commentMail.authorAction.description';
    protected static ?string $emailTemplateKey = 'XMLEDITOR_COMMENTS_AUTHOR_ACTION';
    protected static array $groupIds = [self::GROUP_OTHER];
    protected static array $toRoleIds = [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR];

    /** Values are set by CommentMailer, already escaped (CommentMailRules). */
    private const VARIABLES = ['commentActorName', 'commentAction', 'commentsUrl'];

    public function __construct(Context $context, Submission $submission)
    {
        parent::__construct(func_get_args());
    }

    public static function getDataDescriptions(): array
    {
        $own = [];
        foreach (self::VARIABLES as $variable) {
            $own[$variable] = __('emailTemplate.variable.xmlEditor.' . $variable);
        }
        return array_merge(parent::getDataDescriptions(), $own);
    }
}
