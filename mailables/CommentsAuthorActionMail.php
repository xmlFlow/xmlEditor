<?php

/**
 * @file plugins/generic/xmlEditor/mailables/CommentsAuthorActionMail.php
 *
 * @class CommentsAuthorActionMail
 *
 * @brief To the assigned editors: an author replied to, resolved or reopened
 *  a comment. Listed under Workflow > Emails, so the journal can edit the text.
 */

namespace APP\plugins\generic\xmlEditor\mailables;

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
    protected static array $groupIds = [self::GROUP_PRODUCTION];
    protected static array $fromRoleIds = [self::FROM_SYSTEM];
    protected static array $toRoleIds = [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR];

    /**
     * @param array $variables commentActorName, commentActivity, commentsUrl;
     *  already escaped (CommentMailer::authorActionVariables)
     */
    public function __construct(Context $context, Submission $submission, array $variables = [])
    {
        parent::__construct([$context, $submission]);
        $this->addData($variables);
    }

    public static function getDataDescriptions(): array
    {
        return array_merge(parent::getDataDescriptions(), [
            'commentActorName' => __('plugins.generic.xmlEditor.commentMail.variable.commentActorName'),
            'commentActivity' => __('plugins.generic.xmlEditor.commentMail.variable.commentActivity'),
            'commentsUrl' => __('plugins.generic.xmlEditor.commentMail.variable.commentsUrl'),
        ]);
    }
}
